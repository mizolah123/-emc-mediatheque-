<?php

namespace App\Tests\Unit;

use App\Entity\Loan;
use App\Service\LibraryPolicy;
use PHPUnit\Framework\TestCase;

final class LoanAndPolicyTest extends TestCase
{
    public function testDaysLateCountsCalendarDaysAfterDueDate(): void
    {
        $loan = (new Loan())->setDueAt(new \DateTimeImmutable('2026-03-10 23:59:59'));

        self::assertSame(0, $loan->getDaysLate(new \DateTimeImmutable('2026-03-10 23:00')), 'Le jour même : pas de retard');
        self::assertSame(1, $loan->getDaysLate(new \DateTimeImmutable('2026-03-11 08:00')));
        self::assertSame(10, $loan->getDaysLate(new \DateTimeImmutable('2026-03-20 18:00')));
    }

    public function testDaysLateUsesReturnDateWhenReturned(): void
    {
        $loan = (new Loan())->setDueAt(new \DateTimeImmutable('2026-03-10'))
            ->setReturnedAt(new \DateTimeImmutable('2026-03-13 09:00'));

        self::assertSame(3, $loan->getDaysLate(new \DateTimeImmutable('2026-06-01')));
        self::assertFalse($loan->isOpen());
    }

    public function testLateFeeIsPerDayAndCapped(): void
    {
        $policy = new LibraryPolicy(lateFeePerDayCents: 100, lateFeeCapCents: 3000, holdDays: 7, blockingDebtCents: 5000);

        self::assertSame(0, $policy->lateFeeFor(0));
        self::assertSame(100, $policy->lateFeeFor(1));
        self::assertSame(2900, $policy->lateFeeFor(29));
        self::assertSame(3000, $policy->lateFeeFor(30));
        self::assertSame(3000, $policy->lateFeeFor(400));
    }
}
