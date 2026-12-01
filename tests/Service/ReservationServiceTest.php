<?php

namespace App\Tests\Service;

use App\Entity\Transfer;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Exception\BusinessRuleException;
use App\Tests\Support\DomainTestCase;

/**
 * File d'attente des réservations : premier arrivé, premier servi ; mise de côté de 7 jours ;
 * réservation possible d'un document présent uniquement sur l'autre site (transfert).
 */
final class ReservationServiceTest extends DomainTestCase
{
    public function testReservationsQueueInArrivalOrder(): void
    {
        $edition = $this->edition([$this->siteA]);
        $this->borrow($this->member(), $edition);

        $first = $this->reservations()->reserve($this->member(), $edition, $this->siteA);
        $this->travel(1);
        $second = $this->reservations()->reserve($this->member(), $edition, $this->siteA);

        self::assertSame(ReservationStatus::Waiting, $first->getStatus());
        self::assertSame(1, $this->reservations()->queuePosition($first));
        self::assertSame(2, $this->reservations()->queuePosition($second));
    }

    public function testFirstReserverIsServedWhenTheDocumentComesBack(): void
    {
        $edition = $this->edition([$this->siteA]);
        $loan = $this->borrow($this->member(), $edition);
        $first = $this->reservations()->reserve($this->member(), $edition, $this->siteA);
        $this->travel(1);
        $second = $this->reservations()->reserve($this->member(), $edition, $this->siteA);

        $this->travel(2);
        $this->loans()->return($loan, $this->siteA);

        self::assertSame(ReservationStatus::Ready, $first->getStatus());
        self::assertSame($this->copyOf($edition), $first->getAssignedCopy());
        self::assertSame(CopyStatus::OnHold, $this->copyOf($edition)->getStatus());
        self::assertSame('2026-03-12', $first->getExpiresAt()->format('Y-m-d'), 'Mis de côté 7 jours (retour le 5 mars)');
        self::assertSame(ReservationStatus::Waiting, $second->getStatus());
        self::assertSame(1, $this->reservations()->queuePosition($second), 'Le second avance en tête de file');
    }

    public function testHeldCopyCanOnlyBeBorrowedByItsReserver(): void
    {
        $edition = $this->edition([$this->siteA]);
        $loan = $this->borrow($this->member(), $edition);
        $reserver = $this->member();
        $reservation = $this->reservations()->reserve($reserver, $edition, $this->siteA);
        $this->loans()->return($loan, $this->siteA);

        try {
            $this->borrow($this->member(), $edition);
            self::fail('Un autre adhérent ne doit pas pouvoir emprunter un exemplaire mis de côté.');
        } catch (BusinessRuleException $e) {
            self::assertStringContainsString('mis de côté pour un autre adhérent', $e->getMessage());
        }

        $newLoan = $this->borrow($reserver, $edition);
        self::assertTrue($newLoan->isOpen());
        self::assertSame(ReservationStatus::Fulfilled, $reservation->getStatus());
    }

    public function testAvailableCopyAtPickupSiteIsHeldImmediately(): void
    {
        $edition = $this->edition([$this->siteA]);

        $r = $this->reservations()->reserve($this->member(), $edition, $this->siteA);

        self::assertSame(ReservationStatus::Ready, $r->getStatus());
        self::assertSame(CopyStatus::OnHold, $this->copyOf($edition)->getStatus());
    }

    public function testDocumentOnlyAvailableAtOtherSiteIsTransferred(): void
    {
        $edition = $this->edition([$this->siteB]);
        $member = $this->member(home: $this->siteA);

        $r = $this->reservations()->reserve($member, $edition, $this->siteA);

        $copy = $this->copyOf($edition);
        self::assertSame(ReservationStatus::InTransit, $r->getStatus());
        self::assertSame(CopyStatus::InTransit, $copy->getStatus());
        $transfer = $this->em->getRepository(Transfer::class)->findOneBy(['reservation' => $r]);
        self::assertSame($this->siteB, $transfer->getFromSite());
        self::assertSame($this->siteA, $transfer->getToSite());

        $this->travel(2);
        $this->circulation()->receiveTransfer($transfer);
        $this->em->flush();

        self::assertSame(ReservationStatus::Ready, $r->getStatus());
        self::assertSame(CopyStatus::OnHold, $copy->getStatus());
        self::assertSame($this->siteA, $copy->getCurrentSite());
        $this->loans()->checkout($member, $copy, $this->siteA);
        self::assertSame(ReservationStatus::Fulfilled, $r->getStatus());
    }

    public function testCopyReturnedAtAnotherSiteTravelsToPickupSite(): void
    {
        $edition = $this->edition([$this->siteA]);
        $loan = $this->borrow($this->member(), $edition);
        $r = $this->reservations()->reserve($this->member(home: $this->siteB), $edition, $this->siteB);

        $this->loans()->return($loan, $this->siteA);

        self::assertSame(ReservationStatus::InTransit, $r->getStatus());
        self::assertSame($this->siteB, $this->copyOf($edition)->getCurrentSite(), 'Destination du transit');
    }

    public function testExpiredHoldPassesToNextInQueue(): void
    {
        $edition = $this->edition([$this->siteA]);
        $loan = $this->borrow($this->member(), $edition);
        $first = $this->reservations()->reserve($this->member(), $edition, $this->siteA);
        $this->travel(1);
        $second = $this->reservations()->reserve($this->member(), $edition, $this->siteA);
        $this->loans()->return($loan, $this->siteA);

        $this->travel(7);
        self::assertSame(0, $this->reservations()->expireOverdueHolds(), 'Le 7e jour, la mise de côté court encore');

        $this->travel(1);
        self::assertSame(1, $this->reservations()->expireOverdueHolds());
        self::assertSame(ReservationStatus::Expired, $first->getStatus());
        self::assertSame(ReservationStatus::Ready, $second->getStatus());
        self::assertSame(CopyStatus::OnHold, $this->copyOf($edition)->getStatus());
    }

    public function testExpiredHoldWithoutQueueMakesCopyAvailable(): void
    {
        $edition = $this->edition([$this->siteA]);
        $r = $this->reservations()->reserve($this->member(), $edition, $this->siteA);

        $this->travel(8);
        $this->reservations()->expireOverdueHolds();

        self::assertSame(ReservationStatus::Expired, $r->getStatus());
        self::assertSame(CopyStatus::Available, $this->copyOf($edition)->getStatus());
    }

    public function testCancellingAHeldReservationServesTheNextOne(): void
    {
        $edition = $this->edition([$this->siteA]);
        $loan = $this->borrow($this->member(), $edition);
        $first = $this->reservations()->reserve($this->member(), $edition, $this->siteA);
        $this->travel(1);
        $second = $this->reservations()->reserve($this->member(), $edition, $this->siteA);
        $this->loans()->return($loan, $this->siteA);

        $this->reservations()->cancel($first);

        self::assertSame(ReservationStatus::Cancelled, $first->getStatus());
        self::assertSame(ReservationStatus::Ready, $second->getStatus());
    }

    public function testCannotReserveTwiceTheSameDocument(): void
    {
        $edition = $this->edition([$this->siteA]);
        $this->borrow($this->member(), $edition);
        $member = $this->member();
        $this->reservations()->reserve($member, $edition, $this->siteA);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessageMatches('/déjà une réservation/');
        $this->reservations()->reserve($member, $edition, $this->siteA);
    }

    public function testCannotReserveADocumentAlreadyBorrowed(): void
    {
        $edition = $this->edition([$this->siteA, $this->siteA]);
        $member = $this->member();
        $this->borrow($member, $edition);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessageMatches('/déjà ce document en prêt/');
        $this->reservations()->reserve($member, $edition, $this->siteA);
    }

    public function testCannotReserveWhenNoCopyCirculates(): void
    {
        $edition = $this->edition([$this->siteA]);
        $this->copyOf($edition)->setStatus(CopyStatus::Lost);
        $this->em->flush();

        $this->expectException(BusinessRuleException::class);
        $this->reservations()->reserve($this->member(), $edition, $this->siteA);
    }

    public function testBlockedMemberCannotReserve(): void
    {
        $member = $this->member();
        $this->unpaidPenalty($member, 6000);

        $this->expectException(BusinessRuleException::class);
        $this->reservations()->reserve($member, $this->edition([$this->siteA]), $this->siteA);
    }
}
