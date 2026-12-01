<?php

namespace App\Service;

use App\Entity\Edition;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Exception\BusinessRuleException;
use App\Repository\CopyRepository;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Réservations avec file d'attente (premier arrivé, premier servi).
 * Une réservation peut viser un exemplaire de l'autre site : il est alors transféré.
 */
final class ReservationService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Transaction $tx,
        private readonly ReservationRepository $reservations,
        private readonly CopyRepository $copies,
        private readonly LoanRepository $loans,
        private readonly PenaltyService $penalties,
        private readonly CirculationService $circulation,
        private readonly ClockInterface $clock,
    ) {
    }

    public function reserve(Member $member, Edition $edition, Site $pickupSite): Reservation
    {
        return $this->tx->run(function () use ($member, $edition, $pickupSite): Reservation {
            // Sérialise les réservations concurrentes sur une même édition
            $this->em->lock($edition, LockMode::PESSIMISTIC_WRITE);
            $now = $this->clock->now();

            if (!$member->isSubscriptionActive($now)) {
                throw new BusinessRuleException('Abonnement expiré : impossible de réserver.');
            }
            if ($this->penalties->isBlocked($member)) {
                throw new BusinessRuleException('Réservation bloquée : pénalités impayées.');
            }
            if ($this->reservations->findActiveFor($member, $edition) !== null) {
                throw new BusinessRuleException('Vous avez déjà une réservation en cours pour ce document.');
            }
            if ($this->loans->hasOpenLoanForEdition($member, $edition)) {
                throw new BusinessRuleException('Vous avez déjà ce document en prêt.');
            }
            if ($this->copies->countCirculating($edition) === 0) {
                throw new BusinessRuleException('Aucun exemplaire de ce document n\'est en circulation.');
            }
            $max = $member->getPlan()->getMaxLoans();
            if ($this->reservations->countActiveFor($member) >= $max) {
                throw new BusinessRuleException(sprintf('Nombre maximal de réservations simultanées atteint (%d).', $max));
            }

            $reservation = (new Reservation())->setMember($member)->setEdition($edition)
                ->setPickupSite($pickupSite)->setCreatedAt($now);
            $member->getReservations()->add($reservation);
            $this->em->persist($reservation);

            // Un exemplaire est libre : on le prend tout de suite, de préférence sur le site de retrait.
            $copy = $this->copies->findFirstAvailable($edition, $pickupSite);
            if ($copy !== null) {
                $this->em->lock($copy, LockMode::PESSIMISTIC_WRITE);
                $this->circulation->assignToReservation($copy, $reservation);
            }

            $this->em->flush();

            return $reservation;
        });
    }

    public function cancel(Reservation $reservation): void
    {
        $this->tx->run(function () use ($reservation): void {
            if (!$reservation->isActive()) {
                throw new BusinessRuleException('Cette réservation n\'est plus active.');
            }
            $previous = $reservation->getStatus();
            $reservation->setStatus(ReservationStatus::Cancelled)->setClosedAt($this->clock->now());

            // Exemplaire mis de côté : il passe au suivant de la file.
            // En transit : il sera réattribué à sa réception (CirculationService::receiveTransfer).
            $copy = $reservation->getAssignedCopy();
            if ($previous === ReservationStatus::Ready && $copy !== null && $copy->getStatus() === CopyStatus::OnHold) {
                $this->em->lock($copy, LockMode::PESSIMISTIC_WRITE);
                $this->circulation->allocate($copy, $copy->getCurrentSite());
            }

            $this->em->flush();
        });
    }

    /** Expire les mises de côté dont le délai de retrait est dépassé. Retourne le nombre expiré. */
    public function expireOverdueHolds(): int
    {
        $count = 0;
        foreach ($this->reservations->findExpiredHolds($this->clock->now()) as $reservation) {
            $this->tx->run(function () use ($reservation): void {
                $reservation->setStatus(ReservationStatus::Expired)->setClosedAt($this->clock->now());
                $copy = $reservation->getAssignedCopy();
                if ($copy !== null && $copy->getStatus() === CopyStatus::OnHold) {
                    $this->em->lock($copy, LockMode::PESSIMISTIC_WRITE);
                    $this->circulation->allocate($copy, $copy->getCurrentSite());
                }
                $this->em->flush();
            });
            ++$count;
        }

        return $count;
    }

    /** Position (1-based) dans la file d'attente, ou null si la réservation n'attend plus. */
    public function queuePosition(Reservation $reservation): ?int
    {
        if ($reservation->getStatus() !== ReservationStatus::Waiting) {
            return null;
        }

        return $this->reservations->countWaitingBefore($reservation) + 1;
    }
}
