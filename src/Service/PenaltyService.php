<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Penalty;
use App\Enum\PenaltyReason;
use App\Exception\BusinessRuleException;
use App\Repository\PenaltyRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final class PenaltyService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PenaltyRepository $penalties,
        private readonly LibraryPolicy $policy,
        private readonly ClockInterface $clock,
    ) {
    }

    public function unpaidTotalCents(Member $member): int
    {
        return $this->penalties->unpaidTotalCents($member);
    }

    public function isBlocked(Member $member): bool
    {
        return $this->unpaidTotalCents($member) >= $this->policy->getBlockingDebtCents();
    }

    /** Crée la pénalité de retard d'un prêt rendu (ou déclaré perdu). Retourne null si à l'heure. */
    public function applyLateFee(Loan $loan): ?Penalty
    {
        $days = $loan->getDaysLate($this->clock->now());
        $amount = $this->policy->lateFeeFor($days);
        if ($amount === 0) {
            return null;
        }

        return $this->create($loan->getMember(), PenaltyReason::Late, $amount, $loan, sprintf('Retard de %d jour(s)', $days));
    }

    public function applyLossFee(Loan $loan): Penalty
    {
        $copy = $loan->getCopy();

        return $this->create($loan->getMember(), PenaltyReason::Lost, $copy->getEdition()->getReplacementPriceCents(), $loan,
            sprintf('Exemplaire %s perdu (prix de remplacement)', $copy->getBarcode()));
    }

    public function applyDamageFee(Member $member, Copy $copy, int $amountCents, ?Loan $loan = null, ?string $note = null): Penalty
    {
        if ($amountCents < 0) {
            throw new BusinessRuleException('Le montant d\'une pénalité ne peut pas être négatif.');
        }

        return $this->create($member, PenaltyReason::Damaged, $amountCents, $loan,
            $note ?? sprintf('Exemplaire %s abîmé', $copy->getBarcode()));
    }

    public function pay(Penalty $penalty): void
    {
        if ($penalty->isPaid()) {
            throw new BusinessRuleException('Cette pénalité est déjà réglée.');
        }
        $penalty->setPaidAt($this->clock->now());
        $this->em->flush();
    }

    private function create(Member $member, PenaltyReason $reason, int $amount, ?Loan $loan, string $note): Penalty
    {
        $p = (new Penalty())->setMember($member)->setReason($reason)->setAmountCents($amount)
            ->setLoan($loan)->setNote($note)->setCreatedAt($this->clock->now());
        $member->getPenalties()->add($p);
        $this->em->persist($p);

        return $p;
    }
}
