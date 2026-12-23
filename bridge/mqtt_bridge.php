<?php
/**
 * Bridge MQTT -> MySQL (jalur untuk Wokwi versi web).
 *
 * Skrip ini berjalan terus-menerus di laptop, berlangganan (subscribe) topik
 * telemetri di broker MQTT, lalu menyimpan setiap pesan ke tabel sensor_readings
 * memakai fungsi yang sama dengan REST API. Karena laptop yang MEMBUKA koneksi
 * ke broker, ESP32 di Wokwi tidak perlu menjangkau localhost.
 *
 *   ESP32 (Wokwi) --publish--> broker.hivemq.com <--subscribe-- mqtt_bridge.php --> MySQL
 *
 * Cara menjalankan (dari folder iot-api):
 *   composer install
 *   php bridge/mqtt_bridge.php
 * Hentikan dengan Ctrl+C.
 *
 * Syarat: kolom devices.mqtt_topic berisi topik telemetri perangkat,
 * misalnya iotsi/2301010001/ruang1/telemetry (sesuai sketch P07).
 */
if (PHP_SAPI !== 'cli') {
    exit("Jalankan skrip ini dari terminal: php bridge/mqtt_bridge.php\n");
}
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../lib/app.php';

use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\MqttClient;

function log_bridge(string $pesan): void
{
    echo '[' . date('Y-m-d H:i:s') . "] $pesan" . PHP_EOL;
}

function muat_peta_topik(): array
{
    $peta = [];
    $rows = db()->query('SELECT * FROM devices WHERE is_active = 1 AND mqtt_topic IS NOT NULL')->fetchAll();
    foreach ($rows as $d) {
        $peta[$d['mqtt_topic']] = $d;
    }
    return $peta;
}

$m = $config['mqtt'];
$petaTopik = muat_peta_topik();
log_bridge('Perangkat terdaftar: ' . (implode(', ', array_keys($petaTopik)) ?: '(belum ada)'));

// Client ID tetap + sesi persisten (clean session = false): broker mengingat langganan
// bridge, dan fitur auto-reconnect library hanya boleh dipakai dengan sesi persisten.
$clientId = 'iot-bridge-' . substr(md5($m['subscribe_topic']), 0, 10);
$client = new MqttClient($m['host'], $m['port'], $clientId, MqttClient::MQTT_3_1_1);
$settings = (new ConnectionSettings())
    ->setUsername($m['username'])
    ->setPassword($m['password'])
    ->setKeepAliveInterval(30)
    ->setConnectTimeout(10)
    ->setReconnectAutomatically(true)
    ->setMaxReconnectAttempts(100)
    ->setDelayBetweenReconnectAttempts(5000);

log_bridge("Menghubungkan ke broker {$m['host']}:{$m['port']} ...");
$client->connect($settings, false);
log_bridge("Terhubung. Subscribe: {$m['subscribe_topic']}");

$statistik = ['diterima' => 0, 'tersimpan' => 0, 'ditolak' => 0];

$client->subscribe($m['subscribe_topic'], function (string $topik, string $pesan) use (&$petaTopik, &$statistik) {
    $statistik['diterima']++;
    $device = $petaTopik[$topik] ?? null;
    if (!$device) {
        $statistik['ditolak']++;
        log_bridge("ABAIKAN topik tidak terdaftar: $topik");
        return;
    }
    $data = json_decode($pesan, true);
    if (!is_array($data)) {
        $statistik['ditolak']++;
        log_bridge("TOLAK payload bukan JSON dari {$device['device_code']}: $pesan");
        return;
    }
    try {
        $hasil = insert_reading($device, $data, 'mqtt');
        $statistik['tersimpan']++;
        log_bridge("SIMPAN #{$hasil['id']} {$device['device_code']}: $pesan");
        foreach ($hasil['alerts'] as $a) {
            log_bridge("  ALERT: $a");
        }
    } catch (ValidationException $e) {
        $statistik['ditolak']++;
        log_bridge('TOLAK data tidak valid: ' . json_encode($e->errors));
    } catch (PDOException $e) {
        $statistik['ditolak']++;
        log_bridge('ERROR database: ' . $e->getMessage());
    }
}, MqttClient::QOS_AT_LEAST_ONCE);

// Setiap 60 detik: muat ulang daftar perangkat dan tampilkan statistik
$terakhirMuat = time();
$client->registerLoopEventHandler(function (MqttClient $c, float $lama) use (&$petaTopik, &$terakhirMuat, &$statistik) {
    if (time() - $terakhirMuat >= 60) {
        $terakhirMuat = time();
        $petaTopik = muat_peta_topik();
        log_bridge(sprintf('Statistik: diterima %d, tersimpan %d, ditolak %d',
            $statistik['diterima'], $statistik['tersimpan'], $statistik['ditolak']));
    }
    $batas = (int) (getenv('BRIDGE_MAX_SECONDS') ?: 0);    // untuk pengujian otomatis
    if ($batas > 0 && $lama >= $batas) {
        $c->interrupt();
    }
});

$client->loop(true);
$client->disconnect();
log_bridge('Bridge berhenti.');
