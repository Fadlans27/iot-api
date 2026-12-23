<?php
/**
 * Membuat data sensor tiruan agar latihan analitik (Pertemuan 11) punya cukup data.
 *
 *   php tools/generate_dummy.php                 -> 7 hari, tiap 5 menit, perangkat esp32-ruang1
 *   php tools/generate_dummy.php esp32-node1 3 10 -> perangkat, jumlah hari, interval menit
 *
 * Pola data: suhu mengikuti siklus harian (terpanas sekitar pukul 14.00),
 * kelembapan berlawanan dengan suhu, cahaya hanya ada di siang hari,
 * ditambah derau acak dan beberapa lonjakan (anomali) yang disengaja.
 */
if (PHP_SAPI !== 'cli') {
    exit("Jalankan dari terminal.\n");
}
require __DIR__ . '/../lib/app.php';

$kode    = $argv[1] ?? 'esp32-ruang1';
$hari    = (int) ($argv[2] ?? 7);
$menit   = (int) ($argv[3] ?? 5);
$device  = find_device_by_code($kode);
if (!$device) {
    exit("Perangkat '$kode' tidak ditemukan. Jalankan sql/seed.sql terlebih dahulu.\n");
}

function acak(float $sigma): float
{
    // derau berdistribusi normal (metode Box-Muller)
    $u1 = max(mt_rand() / mt_getrandmax(), 1e-9);
    $u2 = mt_rand() / mt_getrandmax();
    return $sigma * sqrt(-2 * log($u1)) * cos(2 * M_PI * $u2);
}

mt_srand(42 + (int) $device['id']);   // hasil sama setiap dijalankan, berbeda antarperangkat
$pdo = db();
$pdo->prepare("DELETE FROM sensor_readings WHERE device_id = ? AND source = 'dummy'")->execute([$device['id']]);

$stmt = $pdo->prepare(
    "INSERT INTO sensor_readings (device_id, temperature, humidity, light, source, recorded_at)
     VALUES (?, ?, ?, ?, 'dummy', ?)"
);
$dasar = 27.5 + ((int) $device['id'] % 3) * 0.8;   // tiap ruang punya suhu dasar berbeda
$akhir = time() - $menit * 60;          // berakhir satu interval sebelum sekarang
$awal  = $akhir - $hari * 86400;
$n = 0;
$pdo->beginTransaction();             // satu transaksi: jauh lebih cepat untuk ribuan baris
for ($t = $awal; $t <= $akhir; $t += $menit * 60) {
    $jam  = (int) date('G', $t) + (int) date('i', $t) / 60;
    $fase = cos(2 * M_PI * ($jam - 14) / 24);          // 1 pada pukul 14.00, -1 pada 02.00
    $suhu = $dasar + 3.5 * $fase + acak(0.4);
    $lembap = 70 - 12 * $fase + acak(2.0);
    $cahaya = ($jam >= 6 && $jam <= 18) ? max(0, min(100, 90 * sin(M_PI * ($jam - 6) / 12) + acak(5))) : 0;
    if (mt_rand(1, 400) === 1) {
        $suhu += mt_rand(5, 8);                        // anomali: lonjakan suhu
    }
    $stmt->execute([
        $device['id'], round($suhu, 2), round(max(0, min(100, $lembap)), 2),
        (int) round($cahaya), date('Y-m-d H:i:s', $t),
    ]);
    $n++;
}
$pdo->commit();
echo "Selesai: $n baris data dummy untuk $kode ($hari hari, interval $menit menit).\n";
