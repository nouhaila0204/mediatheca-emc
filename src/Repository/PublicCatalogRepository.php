<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

final class PublicCatalogRepository
{
    public const int PAGE_SIZE = 12;

    public function __construct(private Connection $connection)
    {
    }

    public function search(string $query, string $type, int $site, bool $onlyAvailable, int $page): array
    {
        $conditions = [];
        $params = [];
        if ($query !== '') {
            $conditions[] = "(w.title LIKE :search ESCAPE '!' OR EXISTS (
                SELECT 1 FROM work_contribution wc JOIN contributor a ON a.id = wc.contributor_id
                WHERE wc.work_id = w.id AND a.name LIKE :search ESCAPE '!'
            ) OR EXISTS (
                SELECT 1 FROM edition e WHERE e.work_id = w.id AND (e.title LIKE :search ESCAPE '!' OR e.isbn LIKE :isbn ESCAPE '!')
            ))";
            $params['search'] = '%'.strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $params['isbn'] = str_replace([' ', '-'], '', $params['search']);
        }
        if ($type !== '') {
            $conditions[] = 'w.document_type = :type';
            $params['type'] = $type;
        }
        if ($site !== 0 || $onlyAvailable) {
            $copyFilter = $this->stockCondition($site, $onlyAvailable);
            if ($site !== 0) {
                $params['site'] = $site;
            }
            $conditions[] = "EXISTS (SELECT 1 FROM edition e JOIN catalog_copy c ON c.edition_id = e.id WHERE e.work_id = w.id $copyFilter)";
        }
        $where = $conditions === [] ? '' : ' WHERE '.implode(' AND ', $conditions);
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM catalog_work w'.$where, $params);
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = max(1, min($pages, $page));
        $stockFilter = $this->stockCondition($site, true);

        return [
            'works' => $this->connection->fetchAllAssociative(
                $this->listQuery($stockFilter).$where.' ORDER BY w.title, w.id LIMIT '.self::PAGE_SIZE.' OFFSET '.(($page - 1) * self::PAGE_SIZE),
                $params,
            ),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ];
    }

    public function popular(): array
    {
        return $this->connection->fetchAllAssociative($this->listQuery($this->stockCondition(0, true)).<<<'SQL'
            JOIN (
                SELECT e.work_id, COUNT(*) AS loan_count FROM loan l
                JOIN catalog_copy c ON l.copy_id = c.id JOIN edition e ON c.edition_id = e.id
                GROUP BY e.work_id
            ) totals ON totals.work_id = w.id
            ORDER BY totals.loan_count DESC, w.title, w.id LIMIT 4
            SQL);
    }

    public function detail(int $id): ?array
    {
        $work = $this->connection->fetchAssociative('SELECT id, title, document_type FROM catalog_work WHERE id = ?', [$id]);
        if ($work === false) {
            return null;
        }

        $work['authors'] = $this->connection->fetchFirstColumn(
            'SELECT c.name FROM work_contribution wc JOIN contributor c ON c.id = wc.contributor_id WHERE wc.work_id = ? ORDER BY c.name, c.id', [$id],
        );
        $editions = $this->connection->fetchAllAssociative(
            'SELECT id, title, isbn, publisher, publication_year, cover_url FROM edition WHERE work_id = ? ORDER BY publication_year DESC, id ASC', [$id],
        );
        $available = $this->stockCondition(0, true);
        $stock = $this->connection->fetchAllAssociative(
            "SELECT e.id AS edition_id, s.name, COUNT(c.id) AS total,
                SUM(CASE WHEN 1=1 $available THEN 1 ELSE 0 END) AS available
                FROM edition e CROSS JOIN library s LEFT JOIN catalog_copy c ON c.edition_id = e.id AND c.library_id = s.id
                WHERE e.work_id = ? GROUP BY e.id, s.id, s.name ORDER BY s.name", [$id],
        );
        $contributors = $this->connection->fetchAllAssociative(
            'SELECT e.id AS edition_id, c.name, ec.role FROM edition e JOIN edition_contribution ec ON ec.edition_id = e.id
             JOIN contributor c ON c.id = ec.contributor_id WHERE e.work_id = ? ORDER BY ec.role, c.name, c.id', [$id],
        );
        $byEdition = $credits = [];
        foreach ($stock as $row) {
            $byEdition[$row['edition_id']][] = $row;
        }
        foreach ($contributors as $row) {
            $credits[$row['edition_id']][] = $row;
        }
        foreach ($editions as &$edition) {
            $edition['stock'] = $byEdition[$edition['id']] ?? [];
            $edition['contributors'] = $credits[$edition['id']] ?? [];
        }
        unset($edition);
        $work['editions'] = $editions;

        return $work;
    }

    public function sites(): array
    {
        return $this->connection->fetchAllAssociative('SELECT id, name, address FROM library ORDER BY name, id');
    }

    private function stockCondition(int $site, bool $available): string
    {
        return ($site > 0 ? ' AND c.library_id = :site' : '')
            .($available ? " AND c.status = 'AVAILABLE' AND NOT EXISTS (
                SELECT 1 FROM reservation r WHERE r.edition_id = e.id AND r.status = 'WAITING'
            )" : '');
    }

    private function listQuery(string $stockFilter): string
    {
        return "SELECT w.id, w.title, w.document_type,
            (SELECT GROUP_CONCAT(a.name ORDER BY a.name SEPARATOR ', ') FROM work_contribution wc
             JOIN contributor a ON a.id = wc.contributor_id WHERE wc.work_id = w.id) AS authors,
            (SELECT e.cover_url FROM edition e WHERE e.work_id = w.id AND e.cover_url IS NOT NULL ORDER BY e.id LIMIT 1) AS cover_url,
            (SELECT COUNT(*) FROM edition e JOIN catalog_copy c ON c.edition_id = e.id WHERE e.work_id = w.id $stockFilter) AS available
            FROM catalog_work w ";
    }
}
