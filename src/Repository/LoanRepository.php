<?php

namespace App\Repository;

use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Member;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Loan>
 */
class LoanRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Loan::class);
    }

    public function countOpenFor(Member $member): int
    {
        return (int) $this->createQueryBuilder('l')->select('COUNT(l.id)')
            ->andWhere('l.member = :m')->setParameter('m', $member)
            ->andWhere('l.returnedAt IS NULL')
            ->getQuery()->getSingleScalarResult();
    }

    public function hasOpenLoanForEdition(Member $member, Edition $edition): bool
    {
        return (int) $this->createQueryBuilder('l')->select('COUNT(l.id)')
            ->join('l.copy', 'c')
            ->andWhere('l.member = :m')->setParameter('m', $member)
            ->andWhere('c.edition = :e')->setParameter('e', $edition)
            ->andWhere('l.returnedAt IS NULL')
            ->getQuery()->getSingleScalarResult() > 0;
    }

    /** @return list<Loan> */
    public function findOpenForMember(Member $member): array
    {
        return $this->createQueryBuilder('l')
            ->addSelect('c', 'e', 'w')
            ->join('l.copy', 'c')->join('c.edition', 'e')->join('e.work', 'w')
            ->andWhere('l.member = :m')->setParameter('m', $member)
            ->andWhere('l.returnedAt IS NULL')
            ->orderBy('l.dueAt', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return list<Loan> */
    public function findHistoryForMember(Member $member, int $limit = 100): array
    {
        return $this->createQueryBuilder('l')
            ->addSelect('c', 'e', 'w')
            ->join('l.copy', 'c')->join('c.edition', 'e')->join('e.work', 'w')
            ->andWhere('l.member = :m')->setParameter('m', $member)
            ->andWhere('l.returnedAt IS NOT NULL')
            ->orderBy('l.returnedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    public function findOpenForCopyBarcode(string $barcode): ?Loan
    {
        return $this->createQueryBuilder('l')
            ->join('l.copy', 'c')
            ->andWhere('c.barcode = :b')->setParameter('b', $barcode)
            ->andWhere('l.returnedAt IS NULL')
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }

    public function countOverdue(\DateTimeImmutable $now): int
    {
        return (int) $this->createQueryBuilder('l')->select('COUNT(l.id)')
            ->andWhere('l.returnedAt IS NULL')
            ->andWhere('l.dueAt < :now')->setParameter('now', $now)
            ->getQuery()->getSingleScalarResult();
    }

    public function countOpen(): int
    {
        return (int) $this->createQueryBuilder('l')->select('COUNT(l.id)')
            ->andWhere('l.returnedAt IS NULL')
            ->getQuery()->getSingleScalarResult();
    }
}
