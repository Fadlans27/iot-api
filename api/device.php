<?php
/**
 * GET /api/device.php?code=...
 * Detail satu perangkat beserta jumlah bacaan dan alert 24 jam terakhir.
 */
require __DIR__ . '/../lib/http.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(['error' => 'Metode tidak didukung'], 405);
}

$code = isset($_GET['code']) ? trim((string) $_GET['code']) : '';
if ($code === '') {
    json_response(['error' => 'Parameter code wajib diisi'], 400);
}

try {
    $pdo = db();

    $stmtDevice = $pdo->prepare('
        SELECT id, device_code, name, location, mqtt_topic, is_active, created_at
        FROM devices
        WHERE device_code = :code
        LIMIT 1
    ');
    $stmtDevice->execute([':code' => $code]);
    $device = $stmtDevice->fetch(PDO::FETCH_ASSOC);

    if (!$device) {
        json_response(['error' => 'Perangkat tidak ditemukan'], 404);
    }

    $deviceId = (int) $device['id'];
    $device['id'] = $deviceId;
    $device['is_active'] = (bool) $device['is_active'];

    $stmtReadings = $pdo->prepare('
        SELECT COUNT(*)
        FROM sensor_readings
        WHERE device_id = :device_id
          AND recorded_at >= (NOW() - INTERVAL 24 HOUR)
    ');
    $stmtReadings->execute([':device_id' => $deviceId]);
    $readingsCount = (int) $stmtReadings->fetchColumn();

    $stmtAlerts = $pdo->prepare('
        SELECT COUNT(*)
        FROM alerts a
        LEFT JOIN sensor_readings sr ON a.reading_id = sr.id
        WHERE (a.device_id = :device_id_a OR sr.device_id = :device_id_b)
          AND a.created_at >= (NOW() - INTERVAL 24 HOUR)
    ');
    $stmtAlerts->execute([
        ':device_id_a' => $deviceId,
        ':device_id_b' => $deviceId,
    ]);
    $alertsCount = (int) $stmtAlerts->fetchColumn();

    json_response([
        'device' => $device,
        'last_24h' => [
            'readings_count' => $readingsCount,
            'alerts_count' => $alertsCount,
        ],
    ]);
} catch (Throwable $e) {
    json_response(['error' => 'Gagal mengambil data perangkat'], 500);
}