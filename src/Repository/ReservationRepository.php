<?php

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Reservation>
 */
class ReservationRepository extends ServiceEntityRepository
{
    private const ACTIVE = [ReservationStatus::Waiting, ReservationStatus::InTransit, ReservationStatus::Ready];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    /** Premier de la file d'attente pour une édition. */
    public function findNextWaiting(Edition $edition): ?Reservation
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.edition = :e')->setParameter('e', $edition)
            ->andWhere('r.status = :s')->setParameter('s', ReservationStatus::Waiting)
            ->orderBy('r.createdAt', 'ASC')->addOrderBy('r.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }

    public function countWaiting(Edition $edition): int
    {
        return (int) $this->createQueryBuilder('r')->select('COUNT(r.id)')
            ->andWhere('r.edition = :e')->setParameter('e', $edition)
            ->andWhere('r.status = :s')->setParameter('s', ReservationStatus::Waiting)
            ->getQuery()->getSingleScalarResult();
    }

    public function countWaitingBefore(Reservation $reservation): int
    {
        return (int) $this->createQueryBuilder('r')->select('COUNT(r.id)')
            ->andWhere('r.edition = :e')->setParameter('e', $reservation->getEdition())
            ->andWhere('r.status = :s')->setParameter('s', ReservationStatus::Waiting)
            ->andWhere('r.createdAt < :c OR (r.createdAt = :c AND r.id < :id)')
            ->setParameter('c', $reservation->getCreatedAt())
            ->setParameter('id', $reservation->getId())
            ->getQuery()->getSingleScalarResult();
    }

    public function findReadyForCopy(Copy $copy): ?Reservation
    {
        return $this->findOneBy(['assignedCopy' => $copy, 'status' => ReservationStatus::Ready]);
    }

    public function findActiveFor(Member $member, Edition $edition): ?Reservation
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.member = :m')->setParameter('m', $member)
            ->andWhere('r.edition = :e')->setParameter('e', $edition)
            ->andWhere('r.status IN (:s)')->setParameter('s', self::ACTIVE)
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }

    public function countActiveFor(Member $member): int
    {
        return (int) $this->createQueryBuilder('r')->select('COUNT(r.id)')
            ->andWhere('r.member = :m')->setParameter('m', $member)
            ->andWhere('r.status IN (:s)')->setParameter('s', self::ACTIVE)
            ->getQuery()->getSingleScalarResult();
    }

    /** @return list<Reservation> */
    public function findActiveForMember(Member $member): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.member = :m')->setParameter('m', $member)
            ->andWhere('r.status IN (:s)')->setParameter('s', self::ACTIVE)
            ->orderBy('r.createdAt', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return list<Reservation> */
    public function findExpiredHolds(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.status = :s')->setParameter('s', ReservationStatus::Ready)
            ->andWhere('r.expiresAt < :now')->setParameter('now', $now)
            ->getQuery()->getResult();
    }
}
