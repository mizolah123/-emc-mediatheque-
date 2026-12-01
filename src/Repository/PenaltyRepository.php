<?php

namespace App\Repository;

use App\Entity\Member;
use App\Entity\Penalty;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Penalty>
 */
class PenaltyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Penalty::class);
    }

    public function unpaidTotalCents(Member $member): int
    {
        return (int) $this->createQueryBuilder('p')->select('COALESCE(SUM(p.amountCents), 0)')
            ->andWhere('p.member = :m')->setParameter('m', $member)
            ->andWhere('p.paidAt IS NULL')
            ->getQuery()->getSingleScalarResult();
    }

    public function totalUnpaidCents(): int
    {
        return (int) $this->createQueryBuilder('p')->select('COALESCE(SUM(p.amountCents), 0)')
            ->andWhere('p.paidAt IS NULL')
            ->getQuery()->getSingleScalarResult();
    }
}
