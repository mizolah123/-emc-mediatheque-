<?php

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Site;
use App\Enum\CopyStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Copy>
 */
class CopyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Copy::class);
    }

    /** Un exemplaire disponible, en priorité sur le site donné. */
    public function findFirstAvailable(Edition $edition, Site $preferred): ?Copy
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.edition = :e')->setParameter('e', $edition)
            ->andWhere('c.status = :s')->setParameter('s', CopyStatus::Available)
            ->addSelect('CASE WHEN c.currentSite = :p THEN 0 ELSE 1 END AS HIDDEN prio')
            ->setParameter('p', $preferred)
            ->orderBy('prio', 'ASC')->addOrderBy('c.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }

    public function countCirculating(Edition $edition): int
    {
        return (int) $this->createQueryBuilder('c')->select('COUNT(c.id)')
            ->andWhere('c.edition = :e')->setParameter('e', $edition)
            ->andWhere('c.status NOT IN (:out)')
            ->setParameter('out', [CopyStatus::Lost, CopyStatus::Damaged, CopyStatus::Withdrawn])
            ->getQuery()->getSingleScalarResult();
    }

    /**
     * Disponibilité par site pour une liste d'éditions.
     *
     * @param list<int> $editionIds
     *
     * @return array<int, array<string, array{total: int, available: int}>> [editionId][siteName]
     */
    public function availabilityByEdition(array $editionIds): array
    {
        if ($editionIds === []) {
            return [];
        }
        $rows = $this->createQueryBuilder('c')
            ->select('IDENTITY(c.edition) AS edition', 's.name AS site', 'COUNT(c.id) AS total',
                'SUM(CASE WHEN c.status = :av THEN 1 ELSE 0 END) AS available')
            ->join('c.currentSite', 's')
            ->andWhere('c.edition IN (:ids)')->setParameter('ids', $editionIds)
            ->andWhere('c.status NOT IN (:out)')
            ->setParameter('out', [CopyStatus::Lost, CopyStatus::Damaged, CopyStatus::Withdrawn])
            ->setParameter('av', CopyStatus::Available)
            ->groupBy('edition', 's.name')
            ->getQuery()->getArrayResult();

        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['edition']][$r['site']] = ['total' => (int) $r['total'], 'available' => (int) $r['available']];
        }

        return $out;
    }
}
