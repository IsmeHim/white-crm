<?php

declare(strict_types=1);

namespace CRM;

use Generator;
use PDO;
use RuntimeException;
use Throwable;

/**
 * SQLite-backed ACID Storage Layer for White Channel CRM V2.
 *
 * Utilizes SQLite3 with Write-Ahead Logging (WAL) and IMMEDIATE transactions
 * to guarantee ACID compliance, prevent concurrent race conditions,
 * and provide fast cached query retrieval.
 */
final class Store
{
    private string $base;
    private PDO $pdo;

    public function __construct(string $base = CRM_STORAGE)
    {
        $this->base = rtrim($base, '/\\');
        foreach (['locks', 'exports', 'uploads', 'imports/inbox', 'imports/done', 'imports/failed'] as $dir) {
            $this->ensureDirectory($this->base . '/' . $dir);
        }

        $dbFile = $this->base . '/crm.sqlite';
        $seedFile = $this->base . '/crm.sqlite.seed';
        if (!is_file($dbFile) && is_file($seedFile)) {
            @copy($seedFile, $dbFile);
        }

        $this->pdo = $this->connectPdo($dbFile);
        $this->initSchema();

        // Auto-recover empty DB from seed template (e.g. after fresh git pull)
        if (is_file($seedFile)) {
            $userCount = (int)$this->pdo->query("SELECT COUNT(*) FROM records WHERE collection = 'users'")->fetchColumn();
            if ($userCount === 0) {
                $this->pdo = new PDO('sqlite::memory:');
                @unlink($dbFile . '-wal');
                @unlink($dbFile . '-shm');
                @copy($seedFile, $dbFile);
                $this->pdo = $this->connectPdo($dbFile);
                $this->initSchema();
            }
        }
    }

    private function connectPdo(string $dbFile): PDO
    {
        $pdo = new PDO('sqlite:' . $dbFile, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        // Enable Write-Ahead Logging for high concurrency and performance
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA synchronous = NORMAL');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $pdo;
    }

    /**
     * Ensure directory exists with secure permissions.
     */
    private function ensureDirectory(string $path): void
    {
        if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) {
            throw new RuntimeException('Cannot create storage directory: ' . $path);
        }
    }

    /**
     * Initialize core SQLite tables and indexes.
     */
    private function initSchema(): void
    {
        $this->pdo->exec('
            CREATE TABLE IF NOT EXISTS records (
                collection TEXT NOT NULL,
                id TEXT NOT NULL,
                version INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL DEFAULT "",
                updated_at TEXT NOT NULL DEFAULT "",
                deleted_at TEXT DEFAULT NULL,
                record_json TEXT NOT NULL,
                summary_json TEXT NOT NULL,
                search_text TEXT NOT NULL DEFAULT "",
                PRIMARY KEY (collection, id)
            );
            CREATE INDEX IF NOT EXISTS idx_records_list ON records (collection, deleted_at, created_at DESC, id DESC);
            CREATE INDEX IF NOT EXISTS idx_records_contact_v2 ON records (collection, json_extract(summary_json, \'$.contact_id\'), created_at DESC, id DESC) WHERE deleted_at IS NULL;

            CREATE TABLE IF NOT EXISTS cache (
                cache_key TEXT PRIMARY KEY,
                version TEXT NOT NULL,
                expires_at INTEGER NOT NULL,
                data_json TEXT NOT NULL
            );

            CREATE TABLE IF NOT EXISTS meta (
                k TEXT PRIMARY KEY,
                v TEXT NOT NULL
            );
        ');
    }

    /**
     * Validate collection name against path/SQL injection.
     */
    private function validateCollection(string $name): string
    {
        if (!preg_match('/^[a-z][a-z0-9_]{1,45}$/D', $name)) {
            throw new RuntimeException('Invalid collection name: ' . $name);
        }
        return $name;
    }

    /**
     * Validate record ID format.
     */
    private function validateId(string $id): string
    {
        if (!preg_match('/^[a-z][a-z0-9_\-]{2,100}$/Di', $id)) {
            throw new RuntimeException('Invalid record ID: ' . $id);
        }
        return $id;
    }

    /**
     * Build unified lowercase search string from summary data.
     */
    private function buildSearchText(array $summary): string
    {
        $base = mb_strtolower(implode(' ', array_map(fn($x) => is_scalar($x) ? (string)$x : '', $summary)), 'UTF-8');
        if (!empty($summary['phone'])) {
            $digits = preg_replace('/\D+/', '', (string)$summary['phone']) ?? '';
            if ($digits !== '' && !str_contains($base, $digits)) {
                $base .= ' ' . $digits;
            }
        }
        return $base;
    }

    /**
     * Access underlying PDO connection.
     */
    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * Read a single record by collection and ID.
     */
    public function read(string $collection, string $id): ?array
    {
        $collection = $this->validateCollection($collection);
        $id = $this->validateId($id);

        $stmt = $this->pdo->prepare('SELECT record_json FROM records WHERE collection = ? AND id = ? LIMIT 1');
        $stmt->execute([$collection, $id]);
        $raw = $stmt->fetchColumn();

        if ($raw === false) {
            return null;
        }

        $obj = json_decode((string)$raw, true);
        if (!is_array($obj)) {
            throw new RuntimeException("Corrupt JSON payload: {$collection}/{$id}");
        }

        return $obj;
    }

    /**
     * Paginated list of summaries matching query and filters (including date_from / date_to).
     */
    public function listing(string $collection, string $query = '', array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $collection = $this->validateCollection($collection);
        $page = max(1, min(100000, $page));
        $perPage = max(1, min(5000, $perPage));
        $query = mb_strtolower(trim($query), 'UTF-8');

        $cacheKey = 'list-sqlite-v3-' . json_encode([$collection, $query, $filters, $page, $perPage], JSON_UNESCAPED_UNICODE);

        return $this->cached($cacheKey, 30, function () use ($collection, $query, $filters, $page, $perPage) {
            $dateFrom = isset($filters['date_from']) && preg_match('/^\d{4}-\d\d-\d\d$/', (string)$filters['date_from']) ? (string)$filters['date_from'] : '';
            $dateTo = isset($filters['date_to']) && preg_match('/^\d{4}-\d\d-\d\d$/', (string)$filters['date_to']) ? (string)$filters['date_to'] : '';
            unset($filters['date_from'], $filters['date_to']);
            $activeFilters = array_filter($filters, fn($v) => $v !== '' && $v !== null);

            // Fast SQLite indexed pagination when no PHP-level filter is needed
            if (!$activeFilters && $dateFrom === '' && $dateTo === '') {
                if ($query === '') {
                    $total = $this->count($collection);
                    $pages = max(1, (int)ceil($total / $perPage));
                    $safePage = min($page, $pages);
                    $offset = ($safePage - 1) * $perPage;
                    $stmt = $this->pdo->prepare('SELECT summary_json FROM records WHERE collection = ? AND deleted_at IS NULL ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?');
                    $stmt->bindValue(1, $collection, PDO::PARAM_STR);
                    $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
                    $stmt->bindValue(3, $offset, PDO::PARAM_INT);
                    $stmt->execute();
                    $pageItems = [];
                    while ($rawJson = $stmt->fetchColumn()) {
                        $decoded = json_decode((string)$rawJson, true);
                        if (is_array($decoded)) $pageItems[] = $decoded;
                    }
                    $out = [
                        'items' => $pageItems,
                        'total' => $total,
                        'page'  => $safePage,
                        'pages' => $pages,
                    ];
                    if ($collection === 'donations') {
                        $sumStmt = $this->pdo->prepare("
                            SELECT
                                COALESCE(SUM(CASE WHEN COALESCE(json_extract(summary_json, '$.status'), 'confirmed') = 'confirmed' THEN CAST(json_extract(summary_json, '$.amount_satang') AS INTEGER) ELSE 0 END), 0) AS sum_confirmed,
                                COALESCE(SUM(CASE WHEN COALESCE(json_extract(summary_json, '$.status'), 'confirmed') != 'cancelled' THEN CAST(json_extract(summary_json, '$.amount_satang') AS INTEGER) ELSE 0 END), 0) AS sum_total
                            FROM records
                            WHERE collection = ? AND deleted_at IS NULL
                        ");
                        $sumStmt->execute([$collection]);
                        $sums = $sumStmt->fetch() ?: [];
                        $out['sum_confirmed_satang'] = (int)($sums['sum_confirmed'] ?? 0);
                        $out['sum_total_satang'] = (int)($sums['sum_total'] ?? 0);
                    }
                    return $out;
                } elseif ($collection !== 'donations') {
                    $escapedLike = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query);
                    $likePat = '%' . $escapedLike . '%';
                    $stmt = $this->pdo->prepare('SELECT summary_json FROM records WHERE collection = ? AND deleted_at IS NULL AND search_text LIKE ? ESCAPE \'\\\' ORDER BY created_at DESC, id DESC');
                    $stmt->execute([$collection, $likePat]);
                    $rawRows = $stmt->fetchAll(PDO::FETCH_COLUMN);
                    $total = count($rawRows);
                    $pages = max(1, (int)ceil($total / $perPage));
                    $safePage = min($page, $pages);
                    $offset = ($safePage - 1) * $perPage;
                    $pageItems = [];
                    foreach (array_slice($rawRows, $offset, $perPage) as $rawJson) {
                        $decoded = json_decode((string)$rawJson, true);
                        if (is_array($decoded)) $pageItems[] = $decoded;
                    }
                    return [
                        'items' => $pageItems,
                        'total' => $total,
                        'page'  => $safePage,
                        'pages' => $pages,
                    ];
                }
            }

            if ($query !== '') {
                $escapedLike = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query);
                $sql = 'SELECT summary_json FROM records WHERE collection = ? AND deleted_at IS NULL AND search_text LIKE ? ESCAPE \'\\\' ORDER BY created_at DESC, id DESC';
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([$collection, '%' . $escapedLike . '%']);
            } else {
                $sql = 'SELECT summary_json FROM records WHERE collection = ? AND deleted_at IS NULL ORDER BY created_at DESC, id DESC';
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([$collection]);
            }

            $pageItems = [];
            $total = 0;
            $offset = ($page - 1) * $perPage;
            $sumConfirmedSatang = 0;
            $sumTotalSatang = 0;

            while ($rawSum = $stmt->fetchColumn()) {
                $a = json_decode((string)$rawSum, true);
                if (!is_array($a) || !empty($a['deleted_at'])) {
                    continue;
                }

                if ($dateFrom !== '' || $dateTo !== '') {
                    $rawDate = match ($collection) {
                        'donations' => ($a['donated_at'] ?? '') !== '' ? $a['donated_at'] : ($a['created_at'] ?? ''),
                        'shipments' => ($a['sent_at'] ?? '') !== '' ? $a['sent_at'] : ($a['created_at'] ?? ''),
                        'tasks'     => ($a['due_date'] ?? '') !== '' ? $a['due_date'] : ($a['created_at'] ?? ''),
                        default     => ($a['created_at'] ?? ''),
                    };
                    $recDate = substr((string)$rawDate, 0, 10);
                    if ($dateFrom !== '' && ($recDate === '' || $recDate < $dateFrom)) {
                        continue;
                    }
                    if ($dateTo !== '' && ($recDate === '' || $recDate > $dateTo)) {
                        continue;
                    }
                }

                $match = true;
                foreach ($activeFilters as $k => $v) {
                    if ((string)($a[$k] ?? '') !== (string)$v) {
                        $match = false;
                        break;
                    }
                }
                if ($match) {
                    if ($total >= $offset && count($pageItems) < $perPage) {
                        $pageItems[] = $a;
                    }
                    $total++;
                    if ($collection === 'donations') {
                        $amt = (int)($a['amount_satang'] ?? 0);
                        if (($a['status'] ?? '') !== 'cancelled') {
                            $sumTotalSatang += $amt;
                        }
                        if (($a['status'] ?? '') === 'confirmed') {
                            $sumConfirmedSatang += $amt;
                        }
                    }
                }
            }

            $pages = max(1, (int)ceil($total / $perPage));
            $out = [
                'items' => $pageItems,
                'total' => $total,
                'page'  => min($page, $pages),
                'pages' => $pages,
            ];
            if ($collection === 'donations') {
                $out['sum_confirmed_satang'] = $sumConfirmedSatang;
                $out['sum_total_satang'] = $sumTotalSatang;
            }
            return $out;
        });
    }

    /**
     * Generator yielding summaries for aggregation (without loading full record payloads).
     */
    public function summaries(string $collection): Generator
    {
        $collection = $this->validateCollection($collection);
        $stmt = $this->pdo->prepare('SELECT summary_json FROM records WHERE collection = ? AND deleted_at IS NULL ORDER BY created_at DESC, id DESC');
        $stmt->execute([$collection]);

        while ($raw = $stmt->fetchColumn()) {
            $a = json_decode((string)$raw, true);
            if (is_array($a) && empty($a['deleted_at'])) {
                yield $a;
            }
        }
    }

    /**
     * Fetch summaries for a specific list of record IDs in chunks (avoids scanning large collections).
     */
    public function summariesByIds(string $collection, array $ids): array
    {
        $collection = $this->validateCollection($collection);
        $cleanIds = array_values(array_unique(array_filter(array_map('strval', $ids), fn($x) => $x !== '')));
        if (!$cleanIds) {
            return [];
        }
        $out = [];
        foreach (array_chunk($cleanIds, 400) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = $this->pdo->prepare("SELECT id, summary_json FROM records WHERE collection = ? AND deleted_at IS NULL AND id IN ({$placeholders})");
            $stmt->execute(array_merge([$collection], $chunk));
            while ($row = $stmt->fetch()) {
                $a = json_decode((string)$row['summary_json'], true);
                if (is_array($a) && empty($a['deleted_at'])) {
                    $out[(string)$row['id']] = $a;
                }
            }
        }
        return $out;
    }

    /**
     * Fetch summaries matching a specific summary_json field value (uses idx_records_contact for contact_id).
     */
    public function summariesByField(string $collection, string $field, string $value): array
    {
        $collection = $this->validateCollection($collection);
        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $field) || $value === '') {
            return [];
        }
        $stmt = $this->pdo->prepare("SELECT summary_json FROM records WHERE collection = ? AND deleted_at IS NULL AND json_extract(summary_json, '$.{$field}') = ? ORDER BY created_at DESC, id DESC");
        $stmt->execute([$collection, $value]);
        $out = [];
        while ($raw = $stmt->fetchColumn()) {
            $a = json_decode((string)$raw, true);
            if (is_array($a) && empty($a['deleted_at'])) {
                $out[] = $a;
            }
        }
        return $out;
    }

    /**
     * Count active records in a collection.
     */
    public function count(string $collection): int
    {
        $collection = $this->validateCollection($collection);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM records WHERE collection = ? AND deleted_at IS NULL');
        $stmt->execute([$collection]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Apply a set of record and summary changes as one atomic SQLite transaction.
     */
    public function transact(array $changes): void
    {
        $this->pdo->exec('BEGIN IMMEDIATE TRANSACTION');
        try {
            $checkStmt = $this->pdo->prepare('SELECT version FROM records WHERE collection = ? AND id = ? LIMIT 1');
            $upsertStmt = $this->pdo->prepare('
                INSERT INTO records (collection, id, version, created_at, updated_at, deleted_at, record_json, summary_json, search_text)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON CONFLICT(collection, id) DO UPDATE SET
                    version      = excluded.version,
                    created_at   = excluded.created_at,
                    updated_at   = excluded.updated_at,
                    deleted_at   = excluded.deleted_at,
                    record_json  = excluded.record_json,
                    summary_json = excluded.summary_json,
                    search_text  = excluded.search_text
            ');

            foreach ($changes as $change) {
                if (empty($change) || empty($change['collection'])) {
                    continue;
                }
                $collection = $this->validateCollection((string)$change['collection']);
                $id = $this->validateId((string)$change['id']);
                $record = $change['record'];
                $summary = $change['summary'];

                if (array_key_exists('expected_version', $change)) {
                    $checkStmt->execute([$collection, $id]);
                    $oldVersion = $checkStmt->fetchColumn();
                    if ($oldVersion === false || (int)$oldVersion !== (int)$change['expected_version']) {
                        throw new RuntimeException('Conflict: record changed concurrently, reload and retry');
                    }
                }

                $version = (int)($record['version'] ?? 1);
                $createdAt = (string)($record['created_at'] ?? '');
                $updatedAt = (string)($record['updated_at'] ?? $createdAt);
                $deletedAt = !empty($record['deleted_at']) ? (string)$record['deleted_at'] : null;
                $recJson = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                $sumJson = json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                $searchText = $this->buildSearchText($summary);

                $upsertStmt->execute([$collection, $id, $version, $createdAt, $updatedAt, $deletedAt, $recJson, $sumJson, $searchText]);
            }

            $this->bumpCacheVersion();
            $this->pdo->exec('COMMIT');
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->exec('ROLLBACK');
            }
            throw $e;
        }
    }

    /**
     * Insert a new unique record into the database.
     */
    public function insert(string $collection, array $record, array $summary): void
    {
        if ($this->read($collection, (string)$record['id']) !== null) {
            throw new RuntimeException('Record already exists');
        }
        $this->transact([[
            'collection' => $collection,
            'id'         => $record['id'],
            'record'     => $record,
            'summary'    => $summary,
        ]]);
    }

    /**
     * Update an existing record with optimistic version concurrency check.
     */
    public function update(string $collection, array $record, array $summary, int $expectedVersion): void
    {
        $this->transact([[
            'collection'       => $collection,
            'id'               => $record['id'],
            'record'           => $record,
            'summary'          => $summary,
            'expected_version' => $expectedVersion,
        ]]);
    }

    /**
     * Get global cache invalidation version token.
     */
    private function getCacheVersion(): string
    {
        $stmt = $this->pdo->prepare('SELECT v FROM meta WHERE k = ? LIMIT 1');
        $stmt->execute(['cache_version']);
        $v = $stmt->fetchColumn();
        return $v !== false ? (string)$v : 'initial';
    }

    /**
     * Invalidate entire application query cache.
     */
    private function bumpCacheVersion(): void
    {
        $v = bin2hex(random_bytes(8));
        $stmt = $this->pdo->prepare('INSERT INTO meta (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v');
        $stmt->execute(['cache_version', $v]);
        $this->pdo->exec('DELETE FROM cache');
    }

    /**
     * Cached query resolver with TTL and automatic invalidation.
     */
    public function cached(string $key, int $ttl, callable $resolve): mixed
    {
        $hashKey = hash('sha256', $key);
        $version = $this->getCacheVersion();
        $now = time();

        $stmt = $this->pdo->prepare('SELECT version, expires_at, data_json FROM cache WHERE cache_key = ? LIMIT 1');
        $stmt->execute([$hashKey]);
        $row = $stmt->fetch();

        if ($row && $row['version'] === $version && (int)$row['expires_at'] > $now) {
            return json_decode((string)$row['data_json'], true);
        }

        $data = $resolve();
        $saveStmt = $this->pdo->prepare('
            INSERT INTO cache (cache_key, version, expires_at, data_json)
            VALUES (?, ?, ?, ?)
            ON CONFLICT(cache_key) DO UPDATE SET
                version    = excluded.version,
                expires_at = excluded.expires_at,
                data_json  = excluded.data_json
        ');
        $saveStmt->execute([$hashKey, $version, $now + $ttl, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        return $data;
    }

    /**
     * Calculate disk usage of the SQLite database and its WAL files.
     */
    public function diskUsage(): int
    {
        $total = 0;
        foreach (['crm.sqlite', 'crm.sqlite-wal', 'crm.sqlite-shm'] as $file) {
            $path = $this->base . '/' . $file;
            if (is_file($path)) {
                $total += (int)filesize($path);
            }
        }
        return $total;
    }

    public function basePath(): string
    {
        return $this->base;
    }
}
