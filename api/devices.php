<?php
/**
 * GET /api/devices.php
 * Daftar perangkat beserta bacaan terakhir dan status online/offline.
 * Kolom api_key sengaja TIDAK ikut dikirim (data rahasia).
 */
require __DIR__ . '/../lib/http.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(['error' => 'Metode tidak didukung'], 405);
}

$sql = 'SELECT d.id, d.device_code, d.name, d.location, d.is_active,
               r.temperature, r.humidity, r.light, r.recorded_at AS last_seen
        FROM devices d
        LEFT JOIN sensor_readings r ON r.id = (
            SELECT r2.id FROM sensor_readings r2
            WHERE r2.device_id = d.id
            ORDER BY r2.recorded_at DESC, r2.id DESC LIMIT 1
        )
        ORDER BY d.id';
$rows = db()->query($sql)->fetchAll();

$batas = $config['online_threshold_seconds'];
foreach ($rows as &$row) {
    $row['id'] = (int) $row['id'];
    $row['is_active'] = (bool) $row['is_active'];
    $row['temperature'] = $row['temperature'] === null ? null : (float) $row['temperature'];
    $row['humidity'] = $row['humidity'] === null ? null : (float) $row['humidity'];
    $row['light'] = $row['light'] === null ? null : (int) $row['light'];
    $row['online'] = $row['last_seen'] !== null && (time() - strtotime($row['last_seen'])) <= $batas;
}
json_response(['count' => count($rows), 'data' => $rows]);
