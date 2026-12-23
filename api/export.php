<?php
/**
 * GET /api/export.php?device=esp32-ruang1&hours=168
 * Mengunduh data sensor sebagai file CSV untuk dianalisis di Excel / Google Sheets.
 */
require __DIR__ . '/../lib/http.php';

$device = find_device_by_code($_GET['device'] ?? '');
if (!$device) {
    json_response(['error' => 'Perangkat tidak ditemukan'], 404);
}
$hours = query_int('hours', 168, 1, 24 * 90);
$sejak = date('Y-m-d H:i:s', time() - $hours * 3600);

$stmt = db()->prepare(
    'SELECT recorded_at, temperature, humidity, light, source
     FROM sensor_readings WHERE device_id = ? AND recorded_at >= ?
     ORDER BY recorded_at'
);
$stmt->execute([$device['id'], $sejak]);

$nama = sprintf('%s_%s.csv', $device['device_code'], date('Ymd_His'));
header('Content-Type: text/csv; charset=utf-8');
header("Content-Disposition: attachment; filename=\"$nama\"");

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");                          // BOM agar Excel membaca UTF-8
fputcsv($out, ['recorded_at', 'temperature', 'humidity', 'light', 'source'], ',', '"', '');
while ($row = $stmt->fetch()) {
    fputcsv($out, $row, ',', '"', '');
}
fclose($out);
