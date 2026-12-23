<?php
/**
 * GET /api/stats.php?device=esp32-ruang1&hours=24
 * Analitik data IoT (Pertemuan 11) yang dihitung langsung dengan SQL:
 *   summary              : statistik deskriptif (jumlah, rata-rata, min, maks, simpangan baku, % nyaman 24 jam)
 *   hourly               : agregasi rata-rata per jam (downsampling untuk grafik tren)
 *   moving_avg           : rata-rata bergerak 5 titik (window function, MySQL 8 / MariaDB 10.2+)
 *   anomalies            : bacaan dengan z-score suhu |z| > 2 (global dalam periode)
 *   contextual_anomalies : bacaan dengan z-score suhu |z| > 2 dibanding jam yang sama (7 hari terakhir)
 *   alerts               : jumlah alert per jenis dalam periode
 */
require __DIR__ . '/../lib/http.php';

$device = find_device_by_code($_GET['device'] ?? '');
if (!$device) {
    json_response(['error' => 'Perangkat tidak ditemukan'], 404);
}
$hours = query_int('hours', 24, 1, 24 * 30);
$sejak = date('Y-m-d H:i:s', time() - $hours * 3600);   // dihitung di PHP agar zona waktu konsisten
$sejak24 = date('Y-m-d H:i:s', time() - 24 * 3600);
$sejak7Hari = date('Y-m-d H:i:s', time() - 7 * 24 * 3600);
$pdo = db();
$p = [':d' => $device['id'], ':sejak' => $sejak];

// 1) Statistik deskriptif
$stmt = $pdo->prepare(
    'SELECT COUNT(*) AS n,
            ROUND(AVG(temperature), 2) AS temp_avg, MIN(temperature) AS temp_min,
            MAX(temperature) AS temp_max, ROUND(STDDEV_POP(temperature), 2) AS temp_std,
            ROUND(AVG(humidity), 2) AS hum_avg, MIN(humidity) AS hum_min,
            MAX(humidity) AS hum_max, ROUND(STDDEV_POP(humidity), 2) AS hum_std,
            MIN(recorded_at) AS first_at, MAX(recorded_at) AS last_at
     FROM sensor_readings WHERE device_id = :d AND recorded_at >= :sejak'
);
$stmt->execute($p);
$summary = array_map(fn($v) => is_numeric($v) ? $v + 0 : $v, $stmt->fetch());

// 1b) % waktu nyaman (24-28 C) dalam 24 jam terakhir
$stmt = $pdo->prepare(
    'SELECT COUNT(*) AS n_24h,
            SUM(CASE WHEN temperature BETWEEN 24 AND 28 THEN 1 ELSE 0 END) AS nyaman_24h,
            ROUND(
                AVG(CASE WHEN temperature BETWEEN 24 AND 28 THEN 100.0 ELSE 0.0 END),
                2
            ) AS comfort_pct_24h
     FROM sensor_readings
     WHERE device_id = :d AND recorded_at >= :sejak24'
);
$stmt->execute([':d' => $device['id'], ':sejak24' => $sejak24]);
$comfortRow = $stmt->fetch() ?: [];
$comfortPct24h = ($comfortRow['n_24h'] ?? 0) > 0 && $comfortRow['comfort_pct_24h'] !== null
    ? (float) $comfortRow['comfort_pct_24h'] + 0
    : null;
$summary['comfort_pct_24h'] = $comfortPct24h;
$summary['comfort_n_24h'] = (int) ($comfortRow['n_24h'] ?? 0);

// 2) Agregasi per jam
$stmt = $pdo->prepare(
    "SELECT DATE_FORMAT(recorded_at, '%Y-%m-%d %H:00') AS jam,
            ROUND(AVG(temperature), 2) AS temp_avg,
            ROUND(AVG(humidity), 2) AS hum_avg,
            ROUND(AVG(light), 1) AS light_avg,
            COUNT(*) AS n
     FROM sensor_readings WHERE device_id = :d AND recorded_at >= :sejak
     GROUP BY jam ORDER BY jam"
);
$stmt->execute($p);
$hourly = $stmt->fetchAll();

// 3) Rata-rata bergerak (5 titik) untuk 100 bacaan terakhir
$stmt = $pdo->prepare(
    'SELECT recorded_at, temperature,
            ROUND(AVG(temperature) OVER (ORDER BY recorded_at ROWS BETWEEN 4 PRECEDING AND CURRENT ROW), 2) AS temp_ma5
     FROM (SELECT recorded_at, temperature FROM sensor_readings
           WHERE device_id = :d AND recorded_at >= :sejak
           ORDER BY recorded_at DESC LIMIT 100) terakhir
     ORDER BY recorded_at'
);
$stmt->execute($p);
$movingAvg = $stmt->fetchAll();

// 4) Deteksi anomali dengan z-score global
$anomalies = [];
if ($summary['n'] > 2 && $summary['temp_std'] > 0) {
    $stmt = $pdo->prepare(
        'SELECT recorded_at, temperature,
                ROUND((temperature - :avg) / :std, 2) AS z_score
         FROM sensor_readings
         WHERE device_id = :d AND recorded_at >= :sejak
           AND ABS(temperature - :avg2) / :std2 > 2
         ORDER BY recorded_at DESC LIMIT 50'
    );
    $stmt->execute($p + [
        ':avg' => $summary['temp_avg'], ':std' => $summary['temp_std'],
        ':avg2' => $summary['temp_avg'], ':std2' => $summary['temp_std'],
    ]);
    $anomalies = $stmt->fetchAll();
}

// 4b) Deteksi anomali kontekstual (jam yang sama, 7 hari terakhir)
$stmt = $pdo->prepare(
    'SELECT recorded_at,
            jam_ke,
            temperature,
            ROUND(jam_avg, 2) AS jam_avg,
            ROUND(jam_std, 2) AS jam_std,
            ROUND((temperature - jam_avg) / jam_std, 2) AS z_score_jam
     FROM (
         SELECT recorded_at,
                HOUR(recorded_at) AS jam_ke,
                temperature,
                AVG(temperature) OVER (PARTITION BY HOUR(recorded_at)) AS jam_avg,
                STDDEV_POP(temperature) OVER (PARTITION BY HOUR(recorded_at)) AS jam_std
         FROM sensor_readings
         WHERE device_id = :d AND recorded_at >= :sejak7
     ) t
     WHERE jam_std > 0
       AND ABS(temperature - jam_avg) / jam_std > 2
     ORDER BY recorded_at DESC LIMIT 50'
);
$stmt->execute([':d' => $device['id'], ':sejak7' => $sejak7Hari]);
$contextualAnomalies = $stmt->fetchAll();

// 5) Rekap alert
$stmt = $pdo->prepare(
    'SELECT type, COUNT(*) AS jumlah, MAX(created_at) AS terakhir
     FROM alerts WHERE device_id = :d AND created_at >= :sejak
     GROUP BY type'
);
$stmt->execute($p);
$alerts = $stmt->fetchAll();

$angka = function (array $rows): array {
    return array_map(fn($r) => array_map(fn($v) => is_numeric($v) ? $v + 0 : $v, $r), $rows);
};

json_response([
    'device'               => $device['device_code'],
    'hours'                => $hours,
    'since'                => $sejak,
    'since_24h'            => $sejak24,
    'since_7d'             => $sejak7Hari,
    'comfort_pct_24h'      => $comfortPct24h,
    'summary'              => $summary,
    'hourly'               => $angka($hourly),
    'moving_avg'           => $angka($movingAvg),
    'anomalies'            => $angka($anomalies),
    'contextual_anomalies' => $angka($contextualAnomalies),
    'alerts'               => $angka($alerts),
]);