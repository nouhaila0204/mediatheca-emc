<?php

declare(strict_types=1);

namespace App\Repository;

use App\Enum\CopyStatus;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;

final class DashboardRepository
{
    public function __construct(private Connection $db)
    {
    }

    public function overview(DateTimeImmutable $now, string $period): array
    {
        $months = $period === '12m';
        $days = $period === '7j' ? 7 : 30;
        $first = $months ? $now->modify('first day of this month -11 months')->setTime(0, 0)
            : $now->setTime(0, 0)->modify(sprintf('-%d days', $days - 1));
        $bounds = ['start' => $first->format('Y-m-d H:i:s'), 'end' => $now->format('Y-m-d H:i:s')];
        $metrics = $this->db->fetchAssociative(<<<'SQL'
            SELECT
                (SELECT COUNT(*) FROM catalog_work) AS works,
                (SELECT COUNT(*) FROM edition) AS editions,
                (SELECT COUNT(*) FROM catalog_copy) AS copies,
                (SELECT COUNT(*) FROM app_user WHERE JSON_CONTAINS(roles, JSON_QUOTE('ROLE_ADHERENT'))) AS members,
                (SELECT COUNT(*) FROM subscription WHERE starts_at <= :now AND ends_at > :now) AS subscriptions,
                (SELECT COUNT(*) FROM loan WHERE status = 'ACTIVE') AS loans,
                (SELECT COUNT(*) FROM loan WHERE status = 'ACTIVE' AND due_at < :now) AS overdue,
                (SELECT COUNT(*) FROM reservation WHERE status = 'WAITING') AS reservations,
                (SELECT COUNT(*) FROM copy_transfer WHERE status IN ('REQUESTED', 'IN_TRANSIT')) AS transfers,
                (SELECT COALESCE(SUM(amount), 0.00) FROM penalty WHERE status = 'UNPAID') AS unpaid
            SQL, ['now' => $bounds['end']]);

        $group = $months ? "DATE_FORMAT(borrowed_at, '%Y-%m')" : 'DATE(borrowed_at)';
        $byBucket = $this->db->fetchAllKeyValue(
            "SELECT $group, COUNT(*) FROM loan WHERE borrowed_at BETWEEN :start AND :end GROUP BY $group",
            $bounds,
        );
        $activity = [];
        for ($day = $first; $day <= $now; $day = $day->modify($months ? '+1 month' : '+1 day')) {
            $activity[] = [
                'label' => $day->format($months ? 'm/Y' : 'd/m'),
                'count' => (int) ($byBucket[$day->format($months ? 'Y-m' : 'Y-m-d')] ?? 0),
            ];
        }

        $counts = $this->db->fetchAllKeyValue('SELECT status, COUNT(*) FROM catalog_copy GROUP BY status');
        $distribution = $this->distribution($counts, (int) $metrics['copies']);
        $popular = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT w.id, w.title, COUNT(*) AS count FROM loan l
            JOIN catalog_copy c ON c.id = l.copy_id JOIN edition e ON e.id = c.edition_id JOIN catalog_work w ON w.id = e.work_id
            WHERE l.borrowed_at BETWEEN :start AND :end
            GROUP BY w.id, w.title ORDER BY count DESC, w.title, w.id LIMIT 5
            SQL, $bounds);
        $sites = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT s.name,
                (SELECT COUNT(*) FROM catalog_copy c WHERE c.library_id = s.id) AS copies,
                (SELECT COUNT(*) FROM loan l WHERE l.checkout_library_id = s.id AND l.borrowed_at BETWEEN :start AND :end) AS loans,
                (SELECT COUNT(*) FROM loan l WHERE l.return_library_id = s.id AND l.closed_at BETWEEN :start AND :end AND l.status = 'RETURNED') AS returns,
                (SELECT COUNT(*) FROM reservation r WHERE r.pickup_library_id = s.id AND r.created_at BETWEEN :start AND :end) AS reservations
            FROM library s ORDER BY s.name, s.id
            SQL, $bounds);
        $neverQuery = ' FROM catalog_work w WHERE NOT EXISTS (
            SELECT 1 FROM edition e JOIN catalog_copy c ON c.edition_id = e.id JOIN loan l ON l.copy_id = c.id WHERE e.work_id = w.id
        )';
        $loansInPeriod = array_sum(array_column($activity, 'count'));

        return [
            'metrics' => $metrics,
            'activity' => $activity,
            'distribution' => $distribution,
            'availability' => (int) $metrics['copies'] > 0 ? 100 * ($counts['AVAILABLE'] ?? 0) / (int) $metrics['copies'] : 0,
            'popular' => $popular,
            'sites' => $sites,
            'rotation' => (int) $metrics['copies'] > 0 ? $loansInPeriod / (int) $metrics['copies'] : null,
            'periodLoans' => $loansInPeriod,
            'periodStart' => $first,
            'periodEnd' => $now,
            'never' => $this->db->fetchAllAssociative('SELECT w.id, w.title'.$neverQuery.' ORDER BY w.title, w.id LIMIT 6'),
            'neverCount' => (int) $this->db->fetchOne('SELECT COUNT(*)'.$neverQuery),
        ];
    }

    public function dailyOperations(DateTimeImmutable $now): array
    {
        $zone = new \DateTimeZone('Africa/Casablanca');
        $start = $now->setTimezone($zone)->setTime(0, 0);
        $utc = new \DateTimeZone('UTC');

        return $this->db->fetchAssociative(<<<'SQL'
            SELECT
                (SELECT COUNT(*) FROM loan WHERE borrowed_at >= :start AND borrowed_at < :end) AS todayLoans,
                (SELECT COUNT(*) FROM loan WHERE status = 'ACTIVE' AND due_at >= :now AND due_at < :end) AS expectedReturns,
                (SELECT COUNT(*) FROM loan WHERE status = 'ACTIVE' AND due_at < :now) AS late,
                (SELECT COUNT(*) FROM reservation WHERE status = 'WAITING' OR (status = 'READY' AND expires_at <= :now)) AS pending,
                (SELECT COUNT(*) FROM copy_transfer WHERE status = 'REQUESTED') AS shipments,
                (SELECT COUNT(*) FROM copy_transfer WHERE status = 'IN_TRANSIT') AS incoming,
                (SELECT COUNT(*) FROM catalog_copy WHERE status IN ('LOST', 'DAMAGED')) AS incidents
            SQL, [
                'start' => $start->setTimezone($utc)->format('Y-m-d H:i:s'),
                'end' => $start->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'),
                'now' => $now->setTimezone($utc)->format('Y-m-d H:i:s'),
            ]);
    }

    private function distribution(array $counts, int $total): array
    {
        $colors = ['#173d32', '#52796f', '#d4a574', '#51678f', '#984c47', '#7b5b83'];
        $offset = 0.0;
        $result = [];
        foreach (CopyStatus::cases() as $index => $status) {
            $count = (int) ($counts[$status->value] ?? 0);
            $size = $total > 0 ? 100 * $count / $total : 0;
            $result[] = ['label' => $status->label(), 'count' => $count, 'color' => $colors[$index], 'start' => $offset, 'size' => $size];
            $offset += $size;
        }

        return $result;
    }
}
