<?php

namespace App\Service;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Indicateurs du tableau de bord. Requêtes SQL agrégées (plus lisibles et plus rapides
 * que l'hydratation d'entités pour ce type de calcul).
 *
 * Taux de rotation = nombre de prêts sur 12 mois / nombre d'exemplaires en circulation.
 */
final class StatisticsService
{
    private const OUT = "('perdu','abime','retire')";

    public function __construct(
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array<string, int|float> */
    public function kpis(): array
    {
        $now = $this->now();

        return [
            'works' => (int) $this->db->fetchOne('SELECT COUNT(*) FROM work'),
            'copies' => (int) $this->db->fetchOne('SELECT COUNT(*) FROM copy_item WHERE status NOT IN '.self::OUT),
            'activeMembers' => (int) $this->db->fetchOne('SELECT COUNT(*) FROM member WHERE subscription_ends_at >= ?', [substr($now, 0, 10)]),
            'openLoans' => (int) $this->db->fetchOne('SELECT COUNT(*) FROM loan WHERE returned_at IS NULL'),
            'overdueLoans' => (int) $this->db->fetchOne('SELECT COUNT(*) FROM loan WHERE returned_at IS NULL AND due_at < ?', [$now]),
            'waitingReservations' => (int) $this->db->fetchOne("SELECT COUNT(*) FROM reservation WHERE status = 'en_attente'"),
            'readyReservations' => (int) $this->db->fetchOne("SELECT COUNT(*) FROM reservation WHERE status = 'a_retirer'"),
            'transfersInProgress' => (int) $this->db->fetchOne("SELECT COUNT(*) FROM transfer WHERE status = 'en_cours'"),
            'unpaidPenalties' => (int) $this->db->fetchOne('SELECT COALESCE(SUM(amount_cents),0) FROM penalty WHERE paid_at IS NULL') / 100,
            'loans12m' => (int) $this->db->fetchOne('SELECT COUNT(*) FROM loan WHERE loaned_at >= ?', [$this->yearAgo()]),
        ];
    }

    /**
     * @return list<array{type: string, copies: int, loans: int, rotation: float}>
     */
    public function rotationByType(): array
    {
        $rows = $this->db->fetchAllAssociative('
            SELECT w.type,
                   COUNT(DISTINCT c.id) AS copies,
                   (SELECT COUNT(*) FROM loan l2 JOIN copy_item c2 ON c2.id = l2.copy_id
                     JOIN edition e2 ON e2.id = c2.edition_id JOIN work w2 ON w2.id = e2.work_id
                     WHERE w2.type = w.type AND l2.loaned_at >= :since) AS loans
            FROM copy_item c
            JOIN edition e ON e.id = c.edition_id
            JOIN work w ON w.id = e.work_id
            WHERE c.status NOT IN '.self::OUT.'
            GROUP BY w.type
            ORDER BY w.type', ['since' => $this->yearAgo()]);

        $total = ['type' => 'Ensemble', 'copies' => 0, 'loans' => 0, 'rotation' => 0.0];
        $out = [];
        foreach ($rows as $r) {
            $copies = (int) $r['copies'];
            $loans = (int) $r['loans'];
            $out[] = ['type' => $this->typeLabel($r['type']), 'copies' => $copies, 'loans' => $loans,
                'rotation' => $copies > 0 ? round($loans / $copies, 2) : 0.0];
            $total['copies'] += $copies;
            $total['loans'] += $loans;
        }
        $total['rotation'] = $total['copies'] > 0 ? round($total['loans'] / $total['copies'], 2) : 0.0;
        $out[] = $total;

        return $out;
    }

    /** @return list<array{id: int, title: string, type: string, loans: int}> */
    public function mostBorrowed(int $limit = 10, bool $last12Months = true): array
    {
        $rows = $this->db->fetchAllAssociative('
            SELECT w.id, w.title, w.type, COUNT(l.id) AS loans
            FROM loan l
            JOIN copy_item c ON c.id = l.copy_id
            JOIN edition e ON e.id = c.edition_id
            JOIN work w ON w.id = e.work_id
            WHERE l.loaned_at >= :since
            GROUP BY w.id, w.title, w.type
            ORDER BY loans DESC, w.title ASC
            LIMIT '.(int) $limit, ['since' => $last12Months ? $this->yearAgo() : '1970-01-01']);

        return array_map(fn ($r) => ['id' => (int) $r['id'], 'title' => $r['title'], 'type' => $this->typeLabel($r['type']), 'loans' => (int) $r['loans']], $rows);
    }

    /**
     * Documents (œuvres) dont aucun exemplaire n'a jamais été emprunté.
     *
     * @return list<array{id: int, title: string, type: string, copies: int, acquired: string}>
     */
    public function neverBorrowed(int $limit = 10): array
    {
        $rows = $this->db->fetchAllAssociative('
            SELECT w.id, w.title, w.type, COUNT(c.id) AS copies, MIN(c.acquired_at) AS acquired
            FROM work w
            JOIN edition e ON e.work_id = w.id
            JOIN copy_item c ON c.edition_id = e.id
            WHERE NOT EXISTS (
                SELECT 1 FROM loan l JOIN copy_item c3 ON c3.id = l.copy_id
                JOIN edition e3 ON e3.id = c3.edition_id WHERE e3.work_id = w.id)
            GROUP BY w.id, w.title, w.type
            ORDER BY acquired ASC
            LIMIT '.(int) $limit);

        return array_map(fn ($r) => ['id' => (int) $r['id'], 'title' => $r['title'], 'type' => $this->typeLabel($r['type']), 'copies' => (int) $r['copies'], 'acquired' => (string) $r['acquired']], $rows);
    }

    public function countNeverBorrowed(): int
    {
        return (int) $this->db->fetchOne('
            SELECT COUNT(*) FROM work w WHERE NOT EXISTS (
                SELECT 1 FROM loan l JOIN copy_item c ON c.id = l.copy_id
                JOIN edition e ON e.id = c.edition_id WHERE e.work_id = w.id)');
    }

    /** @return list<array{site: string, loans: int}> */
    public function loansBySiteLast12Months(): array
    {
        $rows = $this->db->fetchAllAssociative('
            SELECT s.name AS site, COUNT(l.id) AS loans FROM site s
            LEFT JOIN loan l ON l.site_id = s.id AND l.loaned_at >= :since
            GROUP BY s.id, s.name ORDER BY s.name', ['since' => $this->yearAgo()]);

        return array_map(fn ($r) => ['site' => $r['site'], 'loans' => (int) $r['loans']], $rows);
    }

    /** @return list<array{month: string, loans: int}> */
    public function loansPerMonth(int $months = 12): array
    {
        $since = $this->clock->now()->modify(sprintf('first day of -%d months', $months - 1))->setTime(0, 0);
        $rows = $this->db->fetchAllKeyValue("
            SELECT DATE_FORMAT(loaned_at, '%Y-%m') AS m, COUNT(*) FROM loan
            WHERE loaned_at >= :since GROUP BY m ORDER BY m", ['since' => $since->format('Y-m-d H:i:s')]);

        $out = [];
        for ($i = 0; $i < $months; ++$i) {
            $key = $since->modify("+$i months")->format('Y-m');
            $out[] = ['month' => $key, 'loans' => (int) ($rows[$key] ?? 0)];
        }

        return $out;
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }

    private function yearAgo(): string
    {
        return $this->clock->now()->modify('-12 months')->format('Y-m-d H:i:s');
    }

    private function typeLabel(string $type): string
    {
        return \App\Enum\DocumentType::tryFrom($type)?->label() ?? $type;
    }
}
