<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Site;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Exception\BusinessRuleException;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Prêts, retours, prolongations, pertes et dégradations.
 * Chaque opération est atomique (transaction) et verrouille l'exemplaire concerné
 * pour empêcher deux prêts simultanés du même document.
 */
final class LoanService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LoanRepository $loans,
        private readonly ReservationRepository $reservations,
        private readonly PenaltyService $penalties,
        private readonly CirculationService $circulation,
        private readonly ClockInterface $clock,
    ) {
    }

    public function checkout(Member $member, Copy $copy, Site $site): Loan
    {
        return $this->em->wrapInTransaction(function () use ($member, $copy, $site): Loan {
            $this->em->lock($copy, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($copy);
            $now = $this->clock->now();

            $this->assertMemberCanBorrow($member);

            if ($copy->getCurrentSite()->getId() !== $site->getId()) {
                throw new BusinessRuleException(sprintf('L\'exemplaire %s n\'est pas présent sur le site %s.', $copy->getBarcode(), $site->getName()));
            }

            $holdFor = null;
            switch ($copy->getStatus()) {
                case CopyStatus::Available:
                    break;
                case CopyStatus::OnHold:
                    $holdFor = $this->reservations->findReadyForCopy($copy);
                    if ($holdFor === null || $holdFor->getMember()->getId() !== $member->getId()) {
                        throw new BusinessRuleException('Cet exemplaire est mis de côté pour un autre adhérent.');
                    }
                    break;
                default:
                    throw new BusinessRuleException(sprintf('Exemplaire non empruntable (état : %s).', $copy->getStatus()->label()));
            }

            $plan = $member->getPlan();
            $loan = (new Loan())->setCopy($copy)->setMember($member)->setSite($site)
                ->setLoanedAt($now)
                ->setDueAt($now->modify(sprintf('+%d days', $plan->getLoanDurationDays()))->setTime(23, 59, 59));
            $copy->setStatus(CopyStatus::OnLoan);
            $member->getLoans()->add($loan);
            $this->em->persist($loan);

            // Le prêt honore la réservation de l'adhérent sur cette édition, s'il en avait une.
            $reservation = $holdFor ?? $this->reservations->findActiveFor($member, $copy->getEdition());
            if ($reservation !== null) {
                $other = $reservation->getAssignedCopy();
                $reservation->setStatus(ReservationStatus::Fulfilled)->setClosedAt($now);
                // S'il avait un autre exemplaire réservé (mis de côté), on le libère pour le suivant.
                if ($other !== null && $other !== $copy && $other->getStatus() === CopyStatus::OnHold) {
                    $reservation->setAssignedCopy($copy);
                    $this->circulation->allocate($other, $other->getCurrentSite());
                }
            }

            $this->em->flush();

            return $loan;
        });
    }

    /**
     * Retour d'un document. Applique la pénalité de retard, puis sert la file d'attente.
     * $damageCents > 0 : l'exemplaire est rendu abîmé et sort de la circulation.
     */
    public function return(Loan $loan, Site $site, int $damageCents = 0, ?string $damageNote = null): Loan
    {
        return $this->em->wrapInTransaction(function () use ($loan, $site, $damageCents, $damageNote): Loan {
            $copy = $loan->getCopy();
            $this->em->lock($copy, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($loan);

            if (!$loan->isOpen()) {
                throw new BusinessRuleException('Ce prêt est déjà clôturé.');
            }

            $loan->setReturnedAt($this->clock->now());
            $this->penalties->applyLateFee($loan);

            if ($damageCents > 0) {
                $this->penalties->applyDamageFee($loan->getMember(), $copy, $damageCents, $loan, $damageNote);
                $copy->setStatus(CopyStatus::Damaged)->setCurrentSite($site)->setNote($damageNote);
            } else {
                $this->circulation->allocate($copy, $site);
            }

            $this->em->flush();

            return $loan;
        });
    }

    public function renew(Loan $loan): Loan
    {
        return $this->em->wrapInTransaction(function () use ($loan): Loan {
            $this->em->lock($loan, LockMode::PESSIMISTIC_WRITE);
            $now = $this->clock->now();
            $plan = $loan->getMember()->getPlan();

            if (!$loan->isOpen()) {
                throw new BusinessRuleException('Ce prêt est déjà clôturé.');
            }
            if ($loan->isOverdue($now)) {
                throw new BusinessRuleException('Un prêt en retard ne peut pas être prolongé.');
            }
            if ($loan->getRenewals() >= $plan->getMaxRenewals()) {
                throw new BusinessRuleException(sprintf('Nombre maximal de prolongations atteint (%d pour la formule %s).', $plan->getMaxRenewals(), $plan->getName()));
            }
            if ($this->reservations->countWaiting($loan->getCopy()->getEdition()) > 0) {
                throw new BusinessRuleException('Prolongation impossible : d\'autres adhérents attendent ce document.');
            }

            $loan->setDueAt($loan->getDueAt()->modify(sprintf('+%d days', $plan->getLoanDurationDays())))
                ->setRenewals($loan->getRenewals() + 1);
            $this->em->flush();

            return $loan;
        });
    }

    /** L'adhérent déclare avoir perdu le document : facturation du prix de remplacement (+ retard éventuel). */
    public function declareLost(Loan $loan): Loan
    {
        return $this->em->wrapInTransaction(function () use ($loan): Loan {
            $copy = $loan->getCopy();
            $this->em->lock($copy, LockMode::PESSIMISTIC_WRITE);
            if (!$loan->isOpen()) {
                throw new BusinessRuleException('Ce prêt est déjà clôturé.');
            }

            $loan->setReturnedAt($this->clock->now());
            $this->penalties->applyLateFee($loan);
            $this->penalties->applyLossFee($loan);
            $copy->setStatus(CopyStatus::Lost)->setNote('Déclaré perdu par l\'adhérent');

            $this->em->flush();

            return $loan;
        });
    }

    /** Signalement d'un exemplaire abîmé hors prêt (inventaire) : sort de la circulation. */
    public function markDamaged(Copy $copy, ?string $note = null): void
    {
        $this->em->wrapInTransaction(function () use ($copy, $note): void {
            $this->em->lock($copy, LockMode::PESSIMISTIC_WRITE);
            if ($copy->getStatus() === CopyStatus::OnLoan) {
                throw new BusinessRuleException('Exemplaire en prêt : enregistrez le retour avec dégradation.');
            }
            $copy->setStatus(CopyStatus::Damaged)->setNote($note);
            $this->em->flush();
        });
    }

    private function assertMemberCanBorrow(Member $member): void
    {
        $now = $this->clock->now();
        if (!$member->isSubscriptionActive($now)) {
            throw new BusinessRuleException('Abonnement expiré : renouvelez l\'adhésion avant d\'emprunter.');
        }
        if ($this->penalties->isBlocked($member)) {
            throw new BusinessRuleException(sprintf('Emprunt bloqué : %.2f DH de pénalités impayées.', $this->penalties->unpaidTotalCents($member) / 100));
        }
        $open = $this->loans->countOpenFor($member);
        $max = $member->getPlan()->getMaxLoans();
        if ($open >= $max) {
            throw new BusinessRuleException(sprintf('Quota atteint : %d prêt(s) en cours sur %d autorisé(s) par la formule %s.', $open, $max, $member->getPlan()->getName()));
        }
    }
}
