<?php
declare(strict_types=1);

/**
 * Tomas Oppus MDRRMO Emergency Response System
 * GET /api/incidents/list.php
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function mdrrmoIncidentListResponse(int $statusCode, array $payload): never
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET, OPTIONS');
    mdrrmoIncidentListResponse(405, [
        'success' => false,
        'message' => 'Method not allowed. Use GET to retrieve incidents.',
    ]);
}

try {
    require_once dirname(__DIR__, 3) . '/src/db_connection.php';
    $pdo = getDatabaseConnection();

    $idCol = tableHasColumn($pdo, 'emergency_incidents', 'incident_id') ? 'incident_id' : 'id';
    $accCol = tableHasColumn($pdo, 'emergency_incidents', 'gps_accuracy')
        ? 'gps_accuracy'
        : (tableHasColumn($pdo, 'emergency_incidents', 'accuracy') ? 'accuracy AS gps_accuracy' : 'NULL::double precision AS gps_accuracy');
    $timeCol = tableHasColumn($pdo, 'emergency_incidents', 'reported_at')
        ? 'reported_at'
        : 'created_at AS reported_at';
    $orderTime = tableHasColumn($pdo, 'emergency_incidents', 'reported_at') ? 'reported_at' : 'created_at';
    $statusCol = tableHasColumn($pdo, 'emergency_incidents', 'status')
        ? 'status'
        : "'reported'::text AS status";

    $selectCols = [
        $idCol === 'incident_id' ? 'incident_id' : 'id AS incident_id',
        'emergency_type',
        'description',
        'persons_affected',
        'latitude',
        'longitude',
        $accCol,
        $statusCol,
        $timeCol,
    ];

    if (tableHasColumn($pdo, 'emergency_incidents', 'photo_path')) {
        $selectCols[] = 'photo_path';
    } elseif (tableHasColumn($pdo, 'emergency_incidents', 'photo_url')) {
        $selectCols[] = 'photo_url AS photo_path';
    }

    if (tableHasColumn($pdo, 'emergency_incidents', 'updated_at')) {
        $selectCols[] = 'updated_at';
    }

    $sql = 'SELECT ' . implode(', ', $selectCols) . ' FROM public.emergency_incidents WHERE 1 = 1';
    $params = [];

    if (tableHasColumn($pdo, 'emergency_incidents', 'status') && isset($_GET['status']) && trim((string) $_GET['status']) !== '') {
        $sql .= ' AND LOWER(status) = LOWER(:status)';
        $params[':status'] = trim((string) $_GET['status']);
    }

    if (isset($_GET['type']) && trim((string) $_GET['type']) !== '') {
        $sql .= ' AND LOWER(emergency_type) = LOWER(:type)';
        $params[':type'] = trim((string) $_GET['type']);
    }

    $requestedLimit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT);
    if ($requestedLimit === false || $requestedLimit === null) {
        $requestedLimit = 100;
    }
    $limit = max(1, min(500, $requestedLimit));

    $sql .= " ORDER BY {$orderTime} DESC NULLS LAST, {$idCol} DESC LIMIT {$limit}";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $incidents = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($incidents as &$incident) {
        if (isset($incident['incident_id'])) {
            $incident['incident_id'] = (int) $incident['incident_id'];
        }
        if (isset($incident['persons_affected']) && is_numeric($incident['persons_affected'])) {
            $incident['persons_affected'] = (int) $incident['persons_affected'];
        }
        foreach (['latitude', 'longitude', 'gps_accuracy'] as $field) {
            if (isset($incident[$field]) && is_numeric($incident[$field])) {
                $incident[$field] = (float) $incident[$field];
            }
        }
    }
    unset($incident);

    mdrrmoIncidentListResponse(200, [
        'success' => true,
        'message' => 'Emergency reports retrieved successfully.',
        'count' => count($incidents),
        'data' => $incidents,
    ]);
} catch (Throwable $e) {
    error_log('MDRRMO incident list API error: ' . $e->getMessage());
    require_once dirname(__DIR__, 3) . '/src/db_connection.php';
    $code = function_exists('mapDatabaseErrorCode') ? mapDatabaseErrorCode($e) : 'server_error';
    $payload = [
        'success' => false,
        'code' => $code,
        'message' => 'Unable to retrieve incident reports. Check the Render server logs.',
    ];
    if ($code === 'database_url_invalid' && function_exists('resolveDatabaseUrlFromEnv') && function_exists('describeDatabaseUrlShape')) {
        $payload['shape_hint'] = describeDatabaseUrlShape(resolveDatabaseUrlFromEnv());
    }
    mdrrmoIncidentListResponse(500, $payload);
}
