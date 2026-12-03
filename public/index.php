<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

echo json_encode([
    'success' => true,
    'service' => 'Tomas Oppus MDRRMO Emergency Reporting API',
    'municipality' => 'Municipality of Tomas Oppus, Southern Leyte, Philippines',
    'endpoints' => [
        'POST /api/incidents/create.php',
        'GET /api/incidents/list.php',
        'GET /api/incidents/view.php?id=<incident_id>',
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
