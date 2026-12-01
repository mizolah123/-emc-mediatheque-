<?php

namespace App\Repository;

use App\Entity\Work;
use App\Enum\DocumentType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Work>
 */
class WorkRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Work::class);
    }

    /**
     * Recherche publique : titre, contributeur (auteur, traducteur…), éditeur ou ISBN.
     *
     * @return Paginator<Work>
     */
    public function search(?string $q, ?DocumentType $type, ?int $siteId, int $page = 1, int $perPage = 20): Paginator
    {
        $qb = $this->createQueryBuilder('w')
            ->distinct()
            ->leftJoin('w.editions', 'e')
            ->leftJoin('w.contributions', 'wc')->leftJoin('wc.contributor', 'wp')
            ->leftJoin('e.contributions', 'ec')->leftJoin('ec.contributor', 'ep')
            ->orderBy('w.title', 'ASC');

        $q = trim((string) $q);
        if ($q !== '') {
            $digits = preg_replace('/[^0-9X]/i', '', $q);
            $or = 'w.title LIKE :q OR wp.name LIKE :q OR ep.name LIKE :q OR e.publisher LIKE :q';
            if (strlen($digits) >= 10) {
                $or .= ' OR e.isbn = :isbn';
                $qb->setParameter('isbn', strtoupper($digits));
            }
            $qb->andWhere($or)->setParameter('q', '%'.addcslashes($q, '%_').'%');
        }
        if ($type !== null) {
            $qb->andWhere('w.type = :type')->setParameter('type', $type);
        }
        if ($siteId) {
            $qb->andWhere('EXISTS (SELECT 1 FROM App\Entity\Copy c2 JOIN c2.edition e2 WHERE e2.work = w AND c2.currentSite = :site AND c2.status = :available)')
                ->setParameter('site', $siteId)->setParameter('available', \App\Enum\CopyStatus::Available);
        }

        $qb->setFirstResult(max(0, $page - 1) * $perPage)->setMaxResults($perPage);

        return new Paginator($qb->getQuery(), fetchJoinCollection: true);
    }
}
