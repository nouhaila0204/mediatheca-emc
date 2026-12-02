<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';
(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
$kernel = new Kernel('dev', true);
$kernel->boot();
$connection = $kernel->getContainer()->get('doctrine')->getConnection();

if ($connection->fetchOne('SELECT DATABASE()') !== 'mediatheca') {
    throw new RuntimeException('Vérification réservée à la base mediatheca.');
}

$counts = [
    'médiathèques' => ['SELECT COUNT(*) FROM library', 2],
    'œuvres' => ['SELECT COUNT(*) FROM catalog_work', 200],
    'éditions' => ['SELECT COUNT(*) FROM edition', 250],
    'exemplaires' => ['SELECT COUNT(*) FROM catalog_copy', 400],
    'contributeurs' => ['SELECT COUNT(*) FROM contributor', 100],
    'contributions aux œuvres' => ['SELECT COUNT(*) FROM work_contribution', 200],
    'contributions aux éditions' => ['SELECT COUNT(*) FROM edition_contribution', 79],
    'formules' => ['SELECT COUNT(*) FROM subscription_plan', 3],
    'abonnements' => ['SELECT COUNT(*) FROM subscription', 50],
    'adhérents' => ["SELECT COUNT(*) FROM app_user WHERE JSON_CONTAINS(roles, JSON_QUOTE('ROLE_ADHERENT'))", 50],
    'bibliothécaires' => ["SELECT COUNT(*) FROM app_user WHERE JSON_CONTAINS(roles, JSON_QUOTE('ROLE_BIBLIOTHECAIRE'))", 2],
    'administrateurs' => ["SELECT COUNT(*) FROM app_user WHERE JSON_CONTAINS(roles, JSON_QUOTE('ROLE_ADMIN'))", 1],
    'prêts actifs' => ["SELECT COUNT(*) FROM loan WHERE status = 'ACTIVE'", 30],
    'prêts historiques' => ["SELECT COUNT(*) FROM loan WHERE status IN ('RETURNED', 'LOST')", 80],
    'réservations' => ['SELECT COUNT(*) FROM reservation', 15],
    'pénalités' => ['SELECT COUNT(*) FROM penalty', 10],
    'transferts' => ['SELECT COUNT(*) FROM copy_transfer', 6],
];

foreach ($counts as $label => [$sql, $expected]) {
    $total = (int) $connection->fetchOne($sql);
    if ($total !== $expected) {
        throw new RuntimeException(sprintf('%s — %d ligne(s) au lieu de %d.', $label, $total, $expected));
    }
    printf("%s — %d\n", $label, $total);
}

$anchor = $connection->fetchOne('SELECT MAX(received_at) FROM copy_transfer');
$scenarios = [
    'types et états du catalogue' => [
        'SELECT COUNT(DISTINCT document_type) * (SELECT COUNT(DISTINCT status) FROM catalog_copy) FROM catalog_work',
        18,
        [],
    ],
    'abonnements expirés à la date de génération' => [
        'SELECT COUNT(*) FROM subscription WHERE ends_at <= ?',
        10,
        [$anchor],
    ],
    'prêts actifs en retard à la date de génération' => [
        "SELECT COUNT(*) FROM loan WHERE status = 'ACTIVE' AND due_at < ?",
        10,
        [$anchor],
    ],
    'ISBN facultatifs des DVD' => [
        "SELECT COUNT(*) FROM edition e JOIN catalog_work w ON w.id = e.work_id WHERE (w.document_type = 'DVD') <> (e.isbn IS NULL)",
        0,
        [],
    ],
    'prêts hors abonnement, états ou dates incohérents' => [<<<'SQL'
        SELECT COUNT(*) FROM loan l
        JOIN subscription s ON s.id = l.subscription_id
        JOIN catalog_copy c ON c.id = l.copy_id
        WHERE l.borrowed_at < s.starts_at OR l.borrowed_at >= s.ends_at
            OR l.due_at <> DATE_ADD(l.borrowed_at, INTERVAL s.loan_duration_days DAY)
            OR (l.status = 'ACTIVE' AND (
                c.status <> 'BORROWED' OR c.library_id <> l.checkout_library_id
                OR l.closed_at IS NOT NULL OR l.return_library_id IS NOT NULL OR s.ends_at <= ?
            ))
            OR (l.status = 'RETURNED' AND (l.return_library_id IS NULL OR l.closed_at IS NULL))
            OR (l.status = 'LOST' AND (c.status <> 'LOST' OR l.closed_at IS NULL))
        SQL, 0, [$anchor]],
    'plafond de prêts ou exemplaire emprunté plusieurs fois' => [<<<'SQL'
        SELECT COUNT(*) FROM (
            SELECT 1 FROM loan l JOIN subscription s ON s.id = l.subscription_id
                WHERE l.status = 'ACTIVE' GROUP BY s.member_id HAVING COUNT(*) > MIN(s.max_concurrent_loans)
            UNION ALL
            SELECT 1 FROM loan WHERE status = 'ACTIVE' GROUP BY copy_id HAVING COUNT(*) > 1
        ) breaches
        SQL, 0, []],
    'réservations actives et historique de mise de côté incohérents' => [<<<'SQL'
        SELECT COUNT(*) FROM reservation r LEFT JOIN catalog_copy c ON c.id = r.assigned_copy_id
        WHERE (c.id IS NOT NULL AND c.edition_id <> r.edition_id)
            OR (r.status = 'READY' AND (
                c.id IS NULL OR c.library_id <> r.pickup_library_id OR c.status <> 'RESERVED'
                OR r.ready_at IS NULL OR r.expires_at <= ?
            ))
            OR (r.status = 'IN_TRANSFER' AND (c.id IS NULL OR c.status <> 'IN_TRANSFER' OR r.ready_at IS NOT NULL))
            OR (r.status = 'WAITING' AND (r.assigned_copy_id IS NOT NULL OR EXISTS (
                SELECT 1 FROM catalog_copy free_copy
                WHERE free_copy.edition_id = r.edition_id AND free_copy.status = 'AVAILABLE'
            )))
            OR (r.status = 'EXPIRED' AND (r.expires_at IS NULL OR r.expires_at > ?))
            OR (r.ready_at IS NOT NULL AND r.expires_at <> DATE_ADD(r.ready_at, INTERVAL 72 HOUR))
        SQL, 0, [$anchor, $anchor]],
    'file FIFO globale' => [<<<'SQL'
        SELECT (COUNT(*) = 5 AND COUNT(DISTINCT edition_id) = 1
            AND COUNT(DISTINCT pickup_library_id) = 2
            AND GROUP_CONCAT(u.email ORDER BY r.created_at, r.id) = CONCAT_WS(',',
                'adherent06@mediatheca.invalid', 'adherent07@mediatheca.invalid', 'adherent08@mediatheca.invalid',
                'adherent09@mediatheca.invalid', 'adherent10@mediatheca.invalid'))
        FROM reservation r JOIN app_user u ON u.id = r.member_id
        WHERE r.status = 'WAITING'
        SQL, 1, []],
    'transferts incohérents' => [<<<'SQL'
        SELECT COUNT(*) FROM copy_transfer t JOIN catalog_copy c ON c.id = t.copy_id
        JOIN app_user u ON u.id = t.requested_by_id
        LEFT JOIN reservation r ON r.id = t.reservation_id
        WHERE t.origin_library_id = t.destination_library_id
            OR NOT JSON_CONTAINS(u.roles, JSON_QUOTE('ROLE_BIBLIOTHECAIRE'))
            OR (r.id IS NOT NULL AND (r.assigned_copy_id <> t.copy_id OR r.pickup_library_id <> t.destination_library_id))
            OR (t.status = 'RECEIVED' AND (t.received_at IS NULL OR c.library_id <> t.destination_library_id))
            OR (t.status IN ('REQUESTED', 'IN_TRANSIT') AND (c.library_id <> t.origin_library_id OR c.status <> 'IN_TRANSFER'))
            OR (t.status = 'IN_TRANSIT' AND t.sent_at IS NULL)
        SQL, 0, []],
    'pénalités incohérentes' => [<<<'SQL'
        SELECT COUNT(*) FROM penalty p JOIN loan l ON l.id = p.loan_id
        JOIN catalog_copy c ON c.id = l.copy_id
        WHERE p.created_at <> l.closed_at
            OR (p.type = 'LATE' AND (l.closed_at <= l.due_at OR p.amount <> 2 * DATEDIFF(l.closed_at, l.due_at)))
            OR (p.type = 'LOSS' AND (p.amount <> 100.00 OR l.status <> 'LOST'))
            OR (p.type = 'DAMAGE' AND (p.amount <> 30.00 OR c.status <> 'DAMAGED'))
        SQL, 0, []],
];

foreach ($scenarios as $label => [$sql, $expected, $parameters]) {
    $result = (int) $connection->fetchOne($sql, $parameters);
    if ($result !== $expected) {
        throw new RuntimeException(sprintf('%s — obtenu %d, attendu %d.', $label, $result, $expected));
    }
    printf("OK — %s\n", $label);
}
