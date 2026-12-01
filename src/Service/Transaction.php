<?php

namespace App\Service;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Exécute une opération métier dans une transaction.
 *
 * Pourquoi pas EntityManager::wrapInTransaction() ? Celle-ci FERME l'EntityManager à la
 * moindre exception. Or un refus métier (quota atteint, exemplaire réservé…) est un cas
 * normal : au guichet, on enchaîne plusieurs codes-barres dans la même requête et un refus
 * ne doit pas empêcher les suivants. Les services lèvent leurs BusinessRuleException avant
 * toute modification des entités, donc un simple rollback suffit.
 * (Bug détecté par ReservationServiceTest::testHeldCopyCanOnlyBeBorrowedByItsReserver.)
 */
final class Transaction
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public function run(callable $operation): mixed
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $result = $operation();
            $this->em->flush();
            $connection->commit();

            return $result;
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }
}
