<?php
/**
 * ==========================================================================
 *  LATIHAN KEAMANAN (Pertemuan 12) - KODE INI SENGAJA DIBUAT RENTAN
 *  JANGAN dipakai di sistem nyata dan JANGAN diunggah ke server publik.
 * ==========================================================================
 *
 * Endpoint ini melakukan hal yang sama dengan api/readings.php, tetapi ditulis
 * dengan kebiasaan buruk yang sering ditemukan pada proyek IoT. Tugas Anda
 * (tinjauan kode, lihat Modul 12 Bagian B):
 *   1. Temukan minimal 6 praktik tidak aman (petunjuk: OWASP Top 10 & OWASP IoT Top 10)
 *   2. Jelaskan dampaknya bagi organisasi pemilik sistem
 *   3. Bandingkan dengan api/readings.php: kontrol apa yang mencegah masing-masing masalah?
 *   4. Tulis versi perbaikan dan uji dengan skenario uji Pertemuan 10
 */
mysqli_report(MYSQLI_REPORT_OFF);                      // error disembunyikan dari log, lalu dikirim ke klien
$db = new mysqli('127.0.0.1', 'root', '', 'iot_si');   // kredensial ditulis langsung di kode
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // tidak ada pemeriksaan API key: siapa pun dapat mengirim data palsu
    $d = json_decode(file_get_contents('php://input'), true);
    $sql = "INSERT INTO sensor_readings (device_id, temperature, humidity, source, recorded_at)
            VALUES ({$d['device_id']}, {$d['temperature']}, {$d['humidity']}, 'http', NOW())";
    if (!$db->query($sql)) {
        echo json_encode(['error' => $db->error, 'sql' => $sql]);   // membocorkan detail internal
        exit;
    }
    echo json_encode(['ok' => true]);
    exit;
}

// GET: nilai parameter langsung digabung ke query (SQL injection)
$device = $_GET['device'] ?? 'esp32-ruang1';
$limit  = $_GET['limit'] ?? 20;
$sql = "SELECT r.*, d.api_key FROM sensor_readings r
        JOIN devices d ON d.id = r.device_id
        WHERE d.device_code = '$device'
        ORDER BY r.recorded_at DESC LIMIT $limit";
$res = $db->query($sql);
if (!$res) {
    echo json_encode(['error' => $db->error, 'sql' => $sql]);
    exit;
}
echo json_encode($res->fetch_all(MYSQLI_ASSOC));          // api_key ikut terkirim ke klien
