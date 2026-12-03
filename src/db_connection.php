<?php
declare(strict_types=1);

/**
 * Tomas Oppus MDRRMO Emergency Response System
 * PostgreSQL / PostGIS Database Connection Helper
 */

if (!function_exists('resolveDatabaseUrlFromEnv')) {
    function resolveDatabaseUrlFromEnv(): ?string
    {
        $candidates = [
            'DATABASE_URL',
            'INTERNAL_DATABASE_URL',
            'EXTERNAL_DATABASE_URL',
            'POSTGRES_URL',
            'POSTGRESQL_URL',
            'DB_URL',
            'DATABASE_URI',
        ];

        foreach ($candidates as $key) {
            $val = getenv($key);
            if ($val !== false && trim((string) $val) !== '') {
                return trim((string) $val);
            }
            if (isset($_ENV[$key]) && trim((string) $_ENV[$key]) !== '') {
                return trim((string) $_ENV[$key]);
            }
            if (isset($_SERVER[$key]) && trim((string) $_SERVER[$key]) !== '') {
                return trim((string) $_SERVER[$key]);
            }
        }

        $allEnv = getenv();
        if (is_array($allEnv)) {
            foreach ($allEnv as $k => $v) {
                $norm = strtoupper(trim((string) $k));
                if (in_array($norm, $candidates, true) && trim((string) $v) !== '') {
                    return trim((string) $v);
                }
            }
        }

        return null;
    }
}

if (!function_exists('parseDatabaseConfigString')) {
    function parseDatabaseConfigString(string $raw): ?array
    {
        $clean = trim($raw);
        $clean = preg_replace('/^(?:DATABASE_URL|INTERNAL_DATABASE_URL|EXTERNAL_DATABASE_URL|POSTGRES_URL|POSTGRESQL_URL|DB_URL)\s*=\s*/i', '', $clean);
        if (preg_match('/^(?:PG[A-Z_]+=\S+\s+)*psql\s+(.+)$/is', $clean, $m)) {
            $clean = trim($m[1]);
        }
        $clean = preg_replace('/^jdbc:/i', '', $clean);
        $clean = trim($clean, " \t\n\r\0\x0B\"'`<>");
        $cleanNoSpaces = preg_replace('/\s+/', '', $clean);
        if ($clean === '') {
            return null;
        }

        if (preg_match('/-h\s+(\S+)/i', $clean, $hm) && preg_match('/-U\s+(\S+)/i', $clean, $um) && preg_match('/-d\s+(\S+)/i', $clean, $dm)) {
            $passMatch = '';
            if (preg_match('/PGPASSWORD=[\"\']?([^\s\"\']+)/i', $raw, $pm)) {
                $passMatch = $pm[1];
            }
            $portMatch = 5432;
            if (preg_match('/-p\s+(\d+)/i', $clean, $ptm)) {
                $portMatch = (int) $ptm[1];
            }
            return [
                'host' => trim($hm[1], "\"'"),
                'port' => $portMatch,
                'user' => trim($um[1], "\"'"),
                'pass' => $passMatch,
                'dbname' => trim($dm[1], "\"'"),
                'sslmode' => null,
            ];
        }

        foreach ([$clean, $cleanNoSpaces] as $candidate) {
            if (preg_match('/^postgres(?:ql)?:\/\//i', $candidate)) {
                $db = @parse_url($candidate);
                if (
                    is_array($db) &&
                    !empty($db['host']) &&
                    !empty($db['user']) &&
                    isset($db['pass']) &&
                    !empty($db['path']) &&
                    $db['path'] !== '/'
                ) {
                    $query = [];
                    parse_str($db['query'] ?? '', $query);
                    return [
                        'host' => $db['host'],
                        'port' => (int) ($db['port'] ?? 5432),
                        'user' => rawurldecode($db['user']),
                        'pass' => rawurldecode($db['pass']),
                        'dbname' => rawurldecode(ltrim($db['path'], '/')),
                        'sslmode' => $query['sslmode'] ?? null,
                    ];
                }

                if (preg_match('/^postgres(?:ql)?:\/\/([^:]+):(.+)@([^:@\/?#]+)(?::(\d+))?\/([^?#]+)(?:\?(.*))?$/i', $candidate, $u)) {
                    $query = [];
                    if (!empty($u[6])) {
                        parse_str($u[6], $query);
                    }
                    return [
                        'host' => $u[3],
                        'port' => !empty($u[4]) ? (int) $u[4] : 5432,
                        'user' => rawurldecode($u[1]),
                        'pass' => rawurldecode($u[2]),
                        'dbname' => rawurldecode($u[5]),
                        'sslmode' => $query['sslmode'] ?? null,
                    ];
                }
            }
        }

        if (stripos($clean, 'host=') !== false) {
            $cleanKv = preg_replace('/^pgsql:/i', '', $clean);
            $kv = [];
            if (preg_match_all('/\b(host|port|dbname|user|password|sslmode)\s*=\s*([^\s;]+)/i', $cleanKv, $pairs, PREG_SET_ORDER)) {
                foreach ($pairs as $p) {
                    $kv[strtolower($p[1])] = trim($p[2], "\"'");
                }
            }
            if (!empty($kv['host']) && !empty($kv['dbname']) && !empty($kv['user'])) {
                return [
                    'host' => $kv['host'],
                    'port' => (int) ($kv['port'] ?? 5432),
                    'user' => $kv['user'],
                    'pass' => $kv['password'] ?? '',
                    'dbname' => $kv['dbname'],
                    'sslmode' => $kv['sslmode'] ?? null,
                ];
            }
        }

        return null;
    }
}

if (!function_exists('getDatabaseConnection')) {
    function getDatabaseConnection(): PDO
    {
        static $pdo = null;

        if ($pdo instanceof PDO) {
            return $pdo;
        }

        if (!extension_loaded('pdo_pgsql')) {
            throw new RuntimeException('PostgreSQL PDO extension is not installed.');
        }

        $databaseUrl = resolveDatabaseUrlFromEnv();
        $cfg = $databaseUrl !== null ? parseDatabaseConfigString($databaseUrl) : null;

        if ($databaseUrl !== null && $cfg === null) {
            error_log('MDRRMO: Invalid DATABASE_URL format.');
            throw new RuntimeException('Database configuration is invalid.');
        }

        if ($cfg === null) {
            $host = trim((string) (getenv('DB_HOST') ?: getenv('PGHOST') ?: ''));
            $database = trim((string) (getenv('DB_NAME') ?: getenv('DB_DATABASE') ?: getenv('PGDATABASE') ?: ''));
            $username = trim((string) (getenv('DB_USER') ?: getenv('DB_USERNAME') ?: getenv('PGUSER') ?: ''));
            $password = (string) (getenv('DB_PASSWORD') ?: getenv('DB_PASS') ?: getenv('PGPASSWORD') ?: '');
            $port = (int) (getenv('DB_PORT') ?: getenv('PGPORT') ?: 5432);

            if ($host === '' || $database === '' || $username === '') {
                error_log('MDRRMO: DATABASE_URL is not configured.');
                throw new RuntimeException('Database configuration is unavailable.');
            }

            $cfg = [
                'host' => $host,
                'port' => $port,
                'user' => $username,
                'pass' => $password,
                'dbname' => $database,
                'sslmode' => null,
            ];
        }

        $defaultSslMode = str_contains($cfg['host'], '.') ? 'require' : 'prefer';
        $sslmode = $cfg['sslmode'] ?: (getenv('PGSSLMODE') ?: $defaultSslMode);

        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
            $cfg['host'],
            $cfg['port'],
            $cfg['dbname'],
            $sslmode
        );

        try {
            $conn = new PDO(
                $dsn,
                $cfg['user'],
                $cfg['pass'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_TIMEOUT => 10,
                ]
            );
        } catch (PDOException $e) {
            error_log('MDRRMO PostgreSQL connection failed: ' . $e->getMessage());
            throw new RuntimeException('Database connection failed.', 0, $e);
        }

        ensureEmergencyIncidentsTable($conn);
        $pdo = $conn;
        return $pdo;
    }
}

if (!function_exists('ensureEmergencyIncidentsTable')) {
    function ensureEmergencyIncidentsTable(PDO $pdo): void
    {
        static $ensured = false;
        if ($ensured) {
            return;
        }

        $existsStmt = $pdo->query("SELECT to_regclass('public.emergency_incidents')");
        $regclass = $existsStmt !== false ? $existsStmt->fetchColumn() : null;
        if (is_string($regclass) && $regclass !== '') {
            $ensured = true;
            return;
        }

        try {
            $pdo->exec('CREATE EXTENSION IF NOT EXISTS postgis');
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS public.emergency_incidents (
                    incident_id SERIAL PRIMARY KEY,
                    emergency_type VARCHAR(64) NOT NULL,
                    description TEXT NOT NULL,
                    persons_affected INTEGER NOT NULL DEFAULT 0,
                    latitude DOUBLE PRECISION NOT NULL,
                    longitude DOUBLE PRECISION NOT NULL,
                    gps_accuracy DOUBLE PRECISION NULL,
                    geom geometry(Point, 4326) NOT NULL,
                    photo_path TEXT NULL,
                    status VARCHAR(32) NOT NULL DEFAULT 'reported',
                    reported_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
                )
            ");
        } catch (PDOException $postgisEx) {
            // Render's standard PostgreSQL instances may omit PostGIS; fall back to standard DOUBLE PRECISION lat/lng columns.
            error_log('MDRRMO: PostGIS unavailable, using standard PostgreSQL table: ' . $postgisEx->getMessage());
            try {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS public.emergency_incidents (
                        incident_id SERIAL PRIMARY KEY,
                        emergency_type VARCHAR(64) NOT NULL,
                        description TEXT NOT NULL,
                        persons_affected INTEGER NOT NULL DEFAULT 0,
                        latitude DOUBLE PRECISION NOT NULL,
                        longitude DOUBLE PRECISION NOT NULL,
                        gps_accuracy DOUBLE PRECISION NULL,
                        photo_path TEXT NULL,
                        status VARCHAR(32) NOT NULL DEFAULT 'reported',
                        reported_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
                    )
                ");
            } catch (PDOException $raceEx) {
                $checkAgain = $pdo->query("SELECT to_regclass('public.emergency_incidents')");
                $existsNow = $checkAgain !== false ? $checkAgain->fetchColumn() : null;
                if (!is_string($existsNow) || $existsNow === '') {
                    throw $raceEx;
                }
            }
        }

        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_emergency_incidents_reported_at ON public.emergency_incidents (reported_at DESC, incident_id DESC)');
        $ensured = true;
    }
}

if (!function_exists('tableHasColumn')) {
    function tableHasColumn(PDO $pdo, string $tableName, string $columnName): bool
    {
        static $cache = [];
        $key = $tableName . '.' . $columnName;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        $stmt = $pdo->prepare(
            "SELECT 1
             FROM information_schema.columns
             WHERE table_schema = 'public'
               AND table_name = :table_name
               AND column_name = :column_name
             LIMIT 1"
        );
        $stmt->execute([
            ':table_name' => $tableName,
            ':column_name' => $columnName,
        ]);

        $cache[$key] = (bool) $stmt->fetchColumn();
        return $cache[$key];
    }
}

if (!function_exists('describeDatabaseUrlShape')) {
    function describeDatabaseUrlShape(?string $raw): string
    {
        if ($raw === null || trim($raw) === '') {
            return 'empty';
        }
        $clean = trim($raw, " \t\n\r\0\x0B\"'");
        if (preg_match('/^(postgres(?:ql)?):\/\//i', $clean)) {
            if (!str_contains($clean, '@')) {
                return 'has_scheme_but_missing_at_user_host_separator';
            }
            $parsed = @parse_url($clean);
            if ($parsed === false) {
                return 'has_scheme_but_parse_url_failed_check_special_chars_or_newlines';
            }
            $missing = [];
            if (empty($parsed['host'])) $missing[] = 'host';
            if (empty($parsed['user'])) $missing[] = 'user';
            if (!isset($parsed['pass'])) $missing[] = 'pass';
            if (empty($parsed['path']) || $parsed['path'] === '/') $missing[] = 'dbname';
            return 'parsed_missing_' . implode('_', $missing ?: ['unknown']);
        }
        if (preg_match('/^https?:\/\//i', $clean)) {
            return 'wrong_scheme_http_instead_of_postgresql';
        }
        if (str_contains($clean, 'host=')) {
            return 'libpq_missing_required_fields';
        }
        return 'missing_postgresql_scheme';
    }
}

if (!function_exists('mapDatabaseErrorCode')) {
    function mapDatabaseErrorCode(Throwable $e): string
    {
        $msg = $e->getMessage();
        if (str_contains($msg, 'Database configuration is unavailable')) {
            return 'database_url_missing';
        }
        if (str_contains($msg, 'Database configuration is invalid')) {
            return 'database_url_invalid';
        }
        if (str_contains($msg, 'Database connection failed')) {
            return 'database_connection_failed';
        }
        if (str_contains($msg, '42P01') || str_contains(strtolower($msg), 'does not exist')) {
            return 'schema_missing';
        }
        return 'server_error';
    }
}
