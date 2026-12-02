<?php

declare(strict_types=1);

namespace App\Repository;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;

final class MemberRepository
{
    private const int PAGE_SIZE = 12;

    public function __construct(private Connection $db)
    {
    }

    public function summary(int $id, DateTimeImmutable $now): array
    {
        $date = $now->format('Y-m-d H:i:s');
        $subscription = $this->db->fetchAssociative(
            'SELECT p.name, s.starts_at, s.ends_at, s.max_concurrent_loans, s.loan_duration_days,
                (s.starts_at <= :now AND s.ends_at > :now) AS active
             FROM subscription s JOIN subscription_plan p ON p.id = s.plan_id WHERE s.member_id = :id
             ORDER BY active DESC, s.starts_at DESC, s.id DESC LIMIT 1',
            ['id' => $id, 'now' => $date],
        ) ?: null;
        $counts = $this->db->fetchAssociative(<<<'SQL'
            SELECT
              (SELECT COUNT(*) FROM loan l JOIN subscription s ON s.id = l.subscription_id WHERE s.member_id = :id AND l.status = 'ACTIVE') AS loans,
              (SELECT COUNT(*) FROM loan l JOIN subscription s ON s.id = l.subscription_id WHERE s.member_id = :id AND l.status = 'ACTIVE' AND l.due_at < :now) AS overdue,
              (SELECT COUNT(*) FROM reservation r WHERE r.member_id = :id AND (r.status IN ('WAITING', 'IN_TRANSFER') OR (r.status = 'READY' AND r.expires_at > :now))) AS reservations,
              (SELECT COALESCE(SUM(p.amount), 0) FROM penalty p JOIN loan l ON l.id = p.loan_id JOIN subscription s ON s.id = l.subscription_id WHERE s.member_id = :id AND p.status = 'UNPAID') AS unpaid
            SQL, ['id' => $id, 'now' => $date]);

        return ['subscription' => $subscription, 'counts' => $counts, 'remaining' => $subscription !== null && $subscription['active']
            ? max(0, (int) $subscription['max_concurrent_loans'] - (int) $counts['loans']) : 0];
    }

    public function loans(int $id, bool $history, int $page, bool $lostOnly = false): array
    {
        $status = $lostOnly ? "l.status = 'LOST'" : ($history ? "l.status IN ('RETURNED', 'LOST')" : "l.status = 'ACTIVE'");
        $from = " FROM loan l JOIN subscription s ON s.id = l.subscription_id WHERE s.member_id = ? AND $status";
        $count = (int) $this->db->fetchOne('SELECT COUNT(*)'.$from, [$id]);
        $pages = max(1, (int) ceil($count / self::PAGE_SIZE));
        $page = max(1, min($page, $pages));

        return [
            'items' => $this->db->fetchAllAssociative(
                'SELECT l.id, l.status, l.borrowed_at, l.due_at, l.closed_at, e.title, e.cover_url, e.work_id,
                    dep.name AS checkout_site, ret.name AS return_site
                 FROM loan l JOIN subscription s ON s.id = l.subscription_id JOIN catalog_copy c ON c.id = l.copy_id
                 JOIN edition e ON e.id = c.edition_id JOIN library dep ON dep.id = l.checkout_library_id
                 LEFT JOIN library ret ON ret.id = l.return_library_id
                 WHERE s.member_id = ? AND '.$status
                .' ORDER BY '.($history ? 'l.closed_at DESC' : 'l.due_at ASC').', l.id DESC LIMIT '.self::PAGE_SIZE.' OFFSET '.(($page - 1) * self::PAGE_SIZE),
                [$id],
            ),
            'page' => $page,
            'pages' => $pages,
        ];
    }

    public function reservations(int $id): array
    {
        return $this->db->fetchAllAssociative(<<<'SQL'
            SELECT r.id, r.status, r.created_at, r.ready_at, r.expires_at, e.title, e.work_id, s.name AS site,
                CASE WHEN r.status = 'WAITING' THEN (
                    SELECT COUNT(*) FROM reservation q WHERE q.edition_id = r.edition_id AND q.status = 'WAITING'
                    AND (q.created_at < r.created_at OR (q.created_at = r.created_at AND q.id <= r.id))
                ) END AS position
            FROM reservation r JOIN edition e ON e.id = r.edition_id JOIN library s ON s.id = r.pickup_library_id
            WHERE r.member_id = ?
            ORDER BY (r.status IN ('WAITING', 'READY', 'IN_TRANSFER')) DESC, r.created_at DESC, r.id DESC
            SQL, [$id]);
    }

    public function penalties(int $id): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT p.type, p.amount, p.status, p.created_at, e.title, e.work_id FROM penalty p
             JOIN loan l ON l.id = p.loan_id JOIN subscription s ON s.id = l.subscription_id
             JOIN catalog_copy c ON c.id = l.copy_id JOIN edition e ON e.id = c.edition_id
             WHERE s.member_id = ? ORDER BY p.created_at DESC, p.id DESC', [$id],
        );
    }
}
