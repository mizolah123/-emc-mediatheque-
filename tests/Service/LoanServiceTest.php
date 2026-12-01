<?php

namespace App\Tests\Service;

use App\Enum\CopyStatus;
use App\Enum\PenaltyReason;
use App\Enum\TransferStatus;
use App\Entity\Transfer;
use App\Exception\BusinessRuleException;
use App\Tests\Support\DomainTestCase;

/**
 * Règles du niveau 2 sur les prêts : quotas et durées selon la formule, prolongations,
 * pénalités de retard, pertes et dégradations.
 */
final class LoanServiceTest extends DomainTestCase
{
    public function testCheckoutUsesPlanDurationAndMarksCopyOnLoan(): void
    {
        $member = $this->member($this->plan(maxLoans: 3, days: 14));
        $edition = $this->edition([$this->siteA]);

        $loan = $this->borrow($member, $edition);

        self::assertSame('2026-03-16', $loan->getDueAt()->format('Y-m-d'), 'Échéance = aujourd\'hui + 14 jours (formule)');
        self::assertSame(CopyStatus::OnLoan, $this->copyOf($edition)->getStatus());
        self::assertTrue($loan->isOpen());
    }

    public function testQuotaOfThePlanIsEnforced(): void
    {
        $member = $this->member($this->plan(maxLoans: 2));
        $this->borrow($member, $this->edition([$this->siteA]));
        $this->borrow($member, $this->edition([$this->siteA]));

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessageMatches('/Quota atteint : 2 prêt/');
        $this->borrow($member, $this->edition([$this->siteA]));
    }

    public function testReturnedLoanFreesQuota(): void
    {
        $member = $this->member($this->plan(maxLoans: 1));
        $loan = $this->borrow($member, $this->edition([$this->siteA]));
        $this->loans()->return($loan, $this->siteA);

        $second = $this->borrow($member, $this->edition([$this->siteA]));
        self::assertTrue($second->isOpen());
    }

    public function testExpiredSubscriptionCannotBorrow(): void
    {
        $member = $this->member(endsAt: '-1 day');

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessageMatches('/Abonnement expiré/');
        $this->borrow($member, $this->edition([$this->siteA]));
    }

    public function testUnpaidPenaltiesAboveThresholdBlockBorrowing(): void
    {
        $member = $this->member();
        $this->unpaidPenalty($member, 4999);
        $this->borrow($member, $this->edition([$this->siteA])); // 49,99 DH : encore autorisé

        $this->unpaidPenalty($member, 1);                       // 50,00 DH : bloqué
        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessageMatches('/bloqué/');
        $this->borrow($member, $this->edition([$this->siteA]));
    }

    public function testPaidPenaltiesDoNotBlock(): void
    {
        $member = $this->member();
        $p = $this->unpaidPenalty($member, 9000);
        $this->penalties()->pay($p);

        self::assertFalse($this->penalties()->isBlocked($member));
        $this->borrow($member, $this->edition([$this->siteA]));
        $this->addToAssertionCount(1);
    }

    public function testCopyMustBeAtTheDeskSite(): void
    {
        $edition = $this->edition([$this->siteA]);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessageMatches('/n\'est pas présent sur le site/');
        $this->loans()->checkout($this->member(), $this->copyOf($edition), $this->siteB);
    }

    public function testCopyAlreadyOnLoanCannotBeBorrowedTwice(): void
    {
        $edition = $this->edition([$this->siteA]);
        $this->borrow($this->member(), $edition);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessageMatches('/non empruntable/');
        $this->borrow($this->member(), $edition);
    }

    public function testLostOrDamagedCopyCannotBeBorrowed(): void
    {
        $edition = $this->edition([$this->siteA]);
        $this->copyOf($edition)->setStatus(CopyStatus::Lost);
        $this->em->flush();

        $this->expectException(BusinessRuleException::class);
        $this->borrow($this->member(), $edition);
    }

    public function testOnTimeReturnHasNoPenaltyAndCopyIsAvailable(): void
    {
        $member = $this->member($this->plan(days: 21));
        $edition = $this->edition([$this->siteA]);
        $loan = $this->borrow($member, $edition);

        $this->travel(21); // le jour de l'échéance est encore à l'heure
        $this->loans()->return($loan, $this->siteA);

        self::assertFalse($loan->isOpen());
        self::assertSame([], $this->penaltiesOf($member));
        self::assertSame(CopyStatus::Available, $this->copyOf($edition)->getStatus());
    }

    public function testLateReturnCreatesPenaltyPerDay(): void
    {
        $member = $this->member($this->plan(days: 21));
        $loan = $this->borrow($member, $this->edition([$this->siteA]));

        $this->travel(26); // 5 jours de retard
        $this->loans()->return($loan, $this->siteA);

        $penalties = $this->penaltiesOf($member);
        self::assertCount(1, $penalties);
        self::assertSame(PenaltyReason::Late, $penalties[0]->getReason());
        self::assertSame(500, $penalties[0]->getAmountCents(), '5 jours × 1 DH');
    }

    public function testLatePenaltyIsCapped(): void
    {
        $member = $this->member($this->plan(days: 21));
        $loan = $this->borrow($member, $this->edition([$this->siteA]));

        $this->travel(21 + 90);
        $this->loans()->return($loan, $this->siteA);

        self::assertSame(3000, $this->penaltiesOf($member)[0]->getAmountCents(), 'Plafond de 30 DH par prêt');
    }

    public function testReturnAtAnotherSiteSendsCopyBackHome(): void
    {
        $edition = $this->edition([$this->siteA]);
        $loan = $this->borrow($this->member(), $edition);

        $this->loans()->return($loan, $this->siteB);

        $copy = $this->copyOf($edition);
        self::assertSame(CopyStatus::InTransit, $copy->getStatus());
        $transfer = $this->em->getRepository(Transfer::class)->findOneBy(['copy' => $copy]);
        self::assertSame($this->siteB, $transfer->getFromSite());
        self::assertSame($this->siteA, $transfer->getToSite());

        $this->circulation()->receiveTransfer($transfer);
        $this->em->flush();
        self::assertSame(TransferStatus::Received, $transfer->getStatus());
        self::assertSame(CopyStatus::Available, $copy->getStatus());
        self::assertSame($this->siteA, $copy->getCurrentSite());
    }

    public function testCannotReturnTwice(): void
    {
        $loan = $this->borrow($this->member(), $this->edition([$this->siteA]));
        $this->loans()->return($loan, $this->siteA);

        $this->expectException(BusinessRuleException::class);
        $this->loans()->return($loan, $this->siteA);
    }

    public function testRenewExtendsDueDateUpToPlanLimit(): void
    {
        $member = $this->member($this->plan(days: 21, renewals: 1));
        $loan = $this->borrow($member, $this->edition([$this->siteA]));

        $this->loans()->renew($loan);
        self::assertSame('2026-04-13', $loan->getDueAt()->format('Y-m-d'), '23 mars + 21 jours');
        self::assertSame(1, $loan->getRenewals());

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessageMatches('/maximal de prolongations/');
        $this->loans()->renew($loan);
    }

    public function testRenewRefusedWhenSomeoneIsWaiting(): void
    {
        $edition = $this->edition([$this->siteA]);
        $loan = $this->borrow($this->member(), $edition);
        $this->reservations()->reserve($this->member(), $edition, $this->siteA);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessageMatches('/attendent ce document/');
        $this->loans()->renew($loan);
    }

    public function testRenewRefusedWhenOverdue(): void
    {
        $member = $this->member($this->plan(days: 14, renewals: 3));
        $loan = $this->borrow($member, $this->edition([$this->siteA]));
        $this->travel(15);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessageMatches('/en retard/');
        $this->loans()->renew($loan);
    }

    public function testDeclaredLostBillsReplacementPriceAndRemovesCopy(): void
    {
        $member = $this->member($this->plan(days: 21));
        $edition = $this->edition([$this->siteA], replacementPriceCents: 12500);
        $loan = $this->borrow($member, $edition);

        $this->travel(24); // 3 jours de retard au moment de la déclaration
        $this->loans()->declareLost($loan);

        self::assertSame(CopyStatus::Lost, $this->copyOf($edition)->getStatus());
        $byReason = [];
        foreach ($this->penaltiesOf($member) as $p) {
            $byReason[$p->getReason()->value] = $p->getAmountCents();
        }
        self::assertSame(['retard' => 300, 'perte' => 12500], $byReason);
    }

    public function testDamagedReturnCreatesPenaltyAndRemovesCopyFromCirculation(): void
    {
        $member = $this->member();
        $edition = $this->edition([$this->siteA]);
        $loan = $this->borrow($member, $edition);

        $this->loans()->return($loan, $this->siteA, 4000, 'Pages arrachées');

        self::assertSame(CopyStatus::Damaged, $this->copyOf($edition)->getStatus());
        $p = $this->penaltiesOf($member)[0];
        self::assertSame(PenaltyReason::Damaged, $p->getReason());
        self::assertSame(4000, $p->getAmountCents());
    }
}
