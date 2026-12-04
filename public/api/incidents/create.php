<?php
declare(strict_types=1);

/**
 * Tomas Oppus MDRRMO Emergency Reporting API
 * POST /api/incidents/create.php,
 */

$allowedOrigins = [
    'https://tomas-oppus-mdrrmo-k007.hatchable.site',
    'https://tomas-oppus-mdrrmo-i4na.hatchable.site',
];
$envOrigin = trim((string) (getenv('ALLOWED_ORIGIN') ?: ''));
if ($envOrigin !== '') {
    foreach (explode(',', $envOrigin) as $item) {
        $trimmed = trim($item);
        if ($trimmed !== '') {
            $allowedOrigins[] = $trimmed;
        }
    }
}

$requestOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';
$isHatchableSite = is_string($requestOrigin) && preg_match('/^https:\/\/[a-z0-9-]+\.hatchable\.site$/i', $requestOrigin) === 1;
$corsOrigin = (in_array($requestOrigin, $allowedOrigins, true) || $isHatchableSite)
    ? $requestOrigin
    : ($allowedOrigins[0] ?? '*');

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: ' . $corsOrigin);
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Max-Age: 86400');

function respond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST, OPTIONS');
    respond(405, [
        'success' => false,
        'message' => 'Use POST to submit an emergency report.',
    ]);
}

try {
    require_once dirname(__DIR__, 3) . '/src/db_connection.php';

    $input = $_POST;
    if (empty($input)) {
        $rawBody = file_get_contents('php://input');
        if (is_string($rawBody) && trim($rawBody) !== '') {
            $decoded = json_decode($rawBody, true);
            if (is_array($decoded)) {
                $input = $decoded;
            }
        }
    }

    $emergencyType = trim((string) ($input['emergency_type'] ?? ''));
    $description = trim((string) ($input['description'] ?? ''));
    $personsRaw = $input['persons_affected'] ?? null;
    $latitudeRaw = $input['latitude'] ?? null;
    $longitudeRaw = $input['longitude'] ?? null;
    $accuracyRaw = $input['gps_accuracy'] ?? ($input['accuracy'] ?? null);

    $allowedTypes = [
        'Flood',
        'Fire',
        'Landslide',
        'Road Accident',
        'Vehicular Accident',
        'Medical Emergency',
        'Storm/Typhoon',
        'Storm / Typhoon',
        'Earthquake',
        'Other',
    ];

    if (!in_array($emergencyType, $allowedTypes, true)) {
        respond(422, [
            'success' => false,
            'message' => 'Please select a valid emergency type.',
        ]);
    }

    if ($description === '') {
        respond(422, [
            'success' => false,
            'message' => 'Please describe the emergency.',
        ]);
    }

    if (strlen($description) > 5000) {
        respond(422, [
            'success' => false,
            'message' => 'The description must not exceed 5000 characters.',
        ]);
    }

    if (
        $personsRaw === null ||
        filter_var($personsRaw, FILTER_VALIDATE_INT) === false ||
        (int) $personsRaw < 0
    ) {
        respond(422, [
            'success' => false,
            'message' => 'Enter a valid number of persons affected.',
        ]);
    }

    if (!is_numeric($latitudeRaw) || !is_numeric($longitudeRaw)) {
        respond(422, [
            'success' => false,
            'message' => 'Valid GPS latitude and longitude are required.',
        ]);
    }

    $latitude = (float) $latitudeRaw;
    $longitude = (float) $longitudeRaw;
    $personsAffected = (int) $personsRaw;

    if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
        respond(422, [
            'success' => false,
            'message' => 'GPS coordinates are outside the valid range.',
        ]);
    }

    $accuracy = null;
    if ($accuracyRaw !== null && $accuracyRaw !== '') {
        if (!is_numeric($accuracyRaw) || (float) $accuracyRaw < 0) {
            respond(422, [
                'success' => false,
                'message' => 'GPS accuracy must be a non-negative number.',
            ]);
        }
        $accuracy = (float) $accuracyRaw;
    }

    $photoPath = null;
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
            respond(422, [
                'success' => false,
                'message' => 'The photo upload failed. Please try again.',
            ]);
        }

        if ((int) $_FILES['photo']['size'] > 5 * 1024 * 1024) {
            respond(422, [
                'success' => false,
                'message' => 'The photo must not exceed 5 MB.',
            ]);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($_FILES['photo']['tmp_name']);
        $mimeToExt = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];

        if (!isset($mimeToExt[$mime])) {
            respond(422, [
                'success' => false,
                'message' => 'Upload a JPEG, PNG, WEBP, or GIF image.',
            ]);
        }

        $uploadDir = dirname(__DIR__, 2) . '/uploads/incidents';
        if (is_dir($uploadDir) || @mkdir($uploadDir, 0775, true)) {
            $fileName = 'inc_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $mimeToExt[$mime];
            $destPath = $uploadDir . '/' . $fileName;
            if (@move_uploaded_file($_FILES['photo']['tmp_name'], $destPath)) {
                $photoPath = 'uploads/incidents/' . $fileName;
            }
        }
    }

    $pdo = getDatabaseConnection();

    $idCol = tableHasColumn($pdo, 'emergency_incidents', 'incident_id') ? 'incident_id' : 'id';
    $accCol = tableHasColumn($pdo, 'emergency_incidents', 'gps_accuracy')
        ? 'gps_accuracy'
        : (tableHasColumn($pdo, 'emergency_incidents', 'accuracy') ? 'accuracy' : null);
    $photoCol = tableHasColumn($pdo, 'emergency_incidents', 'photo_path')
        ? 'photo_path'
        : (tableHasColumn($pdo, 'emergency_incidents', 'photo_url') ? 'photo_url' : null);
    $timeCol = tableHasColumn($pdo, 'emergency_incidents', 'reported_at') ? 'reported_at' : 'created_at';
    $hasStatus = tableHasColumn($pdo, 'emergency_incidents', 'status');
    $hasGeom = tableHasColumn($pdo, 'emergency_incidents', 'geom');
    $hasUpdatedAt = tableHasColumn($pdo, 'emergency_incidents', 'updated_at');

    $columns = ['emergency_type', 'latitude', 'longitude', 'description', 'persons_affected'];
    $values = [':emergency_type', ':latitude', ':longitude', ':description', ':persons_affected'];
    $params = [
        ':emergency_type' => $emergencyType,
        ':latitude' => $latitude,
        ':longitude' => $longitude,
        ':description' => $description,
        ':persons_affected' => $personsAffected,
    ];

    if ($accCol !== null) {
        $columns[] = $accCol;
        $values[] = ':gps_accuracy';
        $params[':gps_accuracy'] = $accuracy;
    }

    if ($hasStatus) {
        $columns[] = 'status';
        $values[] = "'reported'";
    }

    $columns[] = $timeCol;
    $values[] = 'CURRENT_TIMESTAMP';

    if ($hasGeom) {
        $columns[] = 'geom';
        $values[] = 'ST_SetSRID(ST_MakePoint(:geom_longitude, :geom_latitude), 4326)';
        $params[':geom_longitude'] = $longitude;
        $params[':geom_latitude'] = $latitude;
    }

    if ($photoCol !== null) {
        $columns[] = $photoCol;
        $values[] = ':photo_path';
        $params[':photo_path'] = $photoPath;
    }

    if ($hasUpdatedAt) {
        $columns[] = 'updated_at';
        $values[] = 'CURRENT_TIMESTAMP';
    }

    $sql = sprintf(
        'INSERT INTO public.emergency_incidents (%s) VALUES (%s) RETURNING %s AS incident_id, %s AS reported_at',
        implode(', ', $columns),
        implode(', ', $values),
        $idCol,
        $timeCol
    );

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $incident = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$incident) {
        throw new RuntimeException('The database did not return the newly created incident.');
    }

    respond(201, [
        'success' => true,
        'message' => 'Emergency report submitted successfully.',
        'incident_id' => (int) $incident['incident_id'],
        'reported_at' => $incident['reported_at'],
        'photo_path' => $photoPath,
    ]);
} catch (Throwable $e) {
    error_log('MDRRMO create incident API error: ' . get_class($e) . ': ' . $e->getMessage());
    require_once dirname(__DIR__, 3) . '/src/db_connection.php';
    respond(500, [
        'success' => false,
        'code' => function_exists('mapDatabaseErrorCode') ? mapDatabaseErrorCode($e) : 'server_error',
        'message' => 'Unable to save the emergency report. Check the Render server logs.',
    ]);
}
