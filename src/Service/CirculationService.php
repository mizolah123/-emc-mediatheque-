<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\Transfer;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use App\Exception\BusinessRuleException;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Cœur de la circulation des exemplaires : décide de ce que devient un exemplaire
 * qui se libère (retour, réservation expirée/annulée, transfert reçu).
 *
 * Règle : le premier réservant de la file (ordre d'arrivée) est servi.
 *   - exemplaire déjà sur son site de retrait → mis de côté pendant N jours ;
 *   - sinon → transfert vers le site de retrait.
 * Sans réservation : l'exemplaire retourne à son site propriétaire, ou redevient disponible.
 *
 * Ces méthodes ne font pas de flush : elles s'exécutent dans la transaction de l'appelant.
 */
final class CirculationService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ReservationRepository $reservations,
        private readonly LibraryPolicy $policy,
        private readonly ClockInterface $clock,
    ) {
    }

    /** L'exemplaire vient d'être libéré physiquement au site $at. */
    public function allocate(Copy $copy, Site $at): void
    {
        $copy->setCurrentSite($at);

        $next = $this->reservations->findNextWaiting($copy->getEdition());
        if ($next !== null) {
            $this->assignToReservation($copy, $next);

            return;
        }

        if ($copy->getHomeSite()->getId() !== $at->getId()) {
            $this->sendTransfer($copy, $at, $copy->getHomeSite(), null, 'Retour au site propriétaire');

            return;
        }

        $copy->setStatus(CopyStatus::Available);
    }

    /** Attribue un exemplaire libre à une réservation (mise de côté ou transfert). */
    public function assignToReservation(Copy $copy, Reservation $reservation): void
    {
        $reservation->setAssignedCopy($copy);
        $pickup = $reservation->getPickupSite();

        if ($copy->getCurrentSite()->getId() === $pickup->getId()) {
            $this->putOnHold($copy, $reservation);
        } else {
            $reservation->setStatus(ReservationStatus::InTransit);
            $this->sendTransfer($copy, $copy->getCurrentSite(), $pickup, $reservation, 'Réservation');
        }
    }

    public function receiveTransfer(Transfer $transfer): void
    {
        if ($transfer->getStatus() !== TransferStatus::InProgress) {
            throw new BusinessRuleException('Ce transfert est déjà clôturé.');
        }
        $transfer->setStatus(TransferStatus::Received)->setReceivedAt($this->clock->now());
        $copy = $transfer->getCopy();
        $copy->setCurrentSite($transfer->getToSite());

        $reservation = $transfer->getReservation();
        if ($reservation !== null && $reservation->getStatus() === ReservationStatus::InTransit) {
            $this->putOnHold($copy, $reservation);

            return;
        }

        // Réservation annulée entre-temps, ou retour au site propriétaire : on réattribue.
        $this->allocate($copy, $transfer->getToSite());
    }

    /** Transfert manuel (rééquilibrage) d'un exemplaire disponible. */
    public function manualTransfer(Copy $copy, Site $to, ?string $reason = null): Transfer
    {
        if ($copy->getStatus() !== CopyStatus::Available) {
            throw new BusinessRuleException('Seul un exemplaire disponible peut être transféré.');
        }
        if ($copy->getCurrentSite()->getId() === $to->getId()) {
            throw new BusinessRuleException('L\'exemplaire est déjà sur ce site.');
        }

        return $this->sendTransfer($copy, $copy->getCurrentSite(), $to, null, $reason ?? 'Rééquilibrage');
    }

    private function putOnHold(Copy $copy, Reservation $reservation): void
    {
        $now = $this->clock->now();
        $copy->setStatus(CopyStatus::OnHold);
        $reservation->setStatus(ReservationStatus::Ready)
            ->setReadyAt($now)
            ->setExpiresAt($now->modify(sprintf('+%d days', $this->policy->getHoldDays()))->setTime(23, 59, 59));
    }

    private function sendTransfer(Copy $copy, Site $from, Site $to, ?Reservation $reservation, string $reason): Transfer
    {
        $t = (new Transfer())->setCopy($copy)->setFromSite($from)->setToSite($to)
            ->setReservation($reservation)->setReason($reason)->setSentAt($this->clock->now());
        // currentSite désigne la destination tant que l'exemplaire est en transit
        $copy->setStatus(CopyStatus::InTransit)->setCurrentSite($to);
        $this->em->persist($t);

        return $t;
    }
}
