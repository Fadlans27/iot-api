<?php
/**
 * Utilitas untuk endpoint HTTP (JSON response, CORS, penanganan error).
 */
require_once __DIR__ . '/app.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, X-API-Key');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {   // preflight CORS
    http_response_code(204);
    exit;
}

function json_response(array $body, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

function request_json(): array
{
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        json_response(['error' => 'Body harus berupa JSON yang valid'], 400);
    }
    return $data;
}

function query_int(string $name, int $default, int $min, int $max): int
{
    $v = filter_input(INPUT_GET, $name, FILTER_VALIDATE_INT);
    if ($v === null || $v === false) {
        return $default;
    }
    return max($min, min($max, $v));
}

// Error tak terduga: catat di log server, jangan bocorkan detail ke klien
set_exception_handler(function (Throwable $e) {
    error_log('[iot-api] ' . $e);
    json_response(['error' => 'Terjadi kesalahan pada server'], 500);
});
