<?php
declare(strict_types=1);

/**
 * Tomas Oppus MDRRMO Emergency Response System
 * GET /api/incidents/view.php?id=<incident_id>
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function mdrrmoIncidentViewResponse(int $statusCode, array $payload): never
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
    mdrrmoIncidentViewResponse(405, [
        'success' => false,
        'message' => 'Method not allowed. Use GET to retrieve an incident.',
    ]);
}

try {
    $rawId = $_GET['id'] ?? ($_GET['incident_id'] ?? null);
    if ($rawId === null || filter_var($rawId, FILTER_VALIDATE_INT) === false || (int) $rawId < 1) {
        mdrrmoIncidentViewResponse(400, [
            'success' => false,
            'message' => 'A valid numeric Incident ID is required.',
        ]);
    }

    $incidentId = (int) $rawId;
    require_once dirname(__DIR__, 3) . '/src/db_connection.php';
    $pdo = getDatabaseConnection();

    $idCol = tableHasColumn($pdo, 'emergency_incidents', 'incident_id') ? 'incident_id' : 'id';
    $accCol = tableHasColumn($pdo, 'emergency_incidents', 'gps_accuracy')
        ? 'gps_accuracy'
        : (tableHasColumn($pdo, 'emergency_incidents', 'accuracy') ? 'accuracy AS gps_accuracy' : 'NULL::double precision AS gps_accuracy');
    $timeCol = tableHasColumn($pdo, 'emergency_incidents', 'reported_at')
        ? 'reported_at'
        : 'created_at AS reported_at';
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

    $sql = "SELECT " . implode(', ', $selectCols) . " FROM public.emergency_incidents WHERE {$idCol} = :incident_id LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':incident_id' => $incidentId]);
    $incident = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$incident) {
        mdrrmoIncidentViewResponse(404, [
            'success' => false,
            'message' => 'Incident not found.',
        ]);
    }

    $incident['incident_id'] = (int) $incident['incident_id'];
    if (isset($incident['persons_affected']) && is_numeric($incident['persons_affected'])) {
        $incident['persons_affected'] = (int) $incident['persons_affected'];
    }
    foreach (['latitude', 'longitude', 'gps_accuracy'] as $field) {
        if (isset($incident[$field]) && is_numeric($incident[$field])) {
            $incident[$field] = (float) $incident[$field];
        }
    }

    mdrrmoIncidentViewResponse(200, [
        'success' => true,
        'message' => 'Emergency report retrieved successfully.',
        'data' => $incident,
    ]);
} catch (Throwable $e) {
    error_log('MDRRMO incident view API error: ' . $e->getMessage());
    require_once dirname(__DIR__, 3) . '/src/db_connection.php';
    mdrrmoIncidentViewResponse(500, [
        'success' => false,
        'code' => function_exists('mapDatabaseErrorCode') ? mapDatabaseErrorCode($e) : 'server_error',
        'message' => 'Unable to retrieve the incident report. Check the Render server logs.',
    ]);
}
