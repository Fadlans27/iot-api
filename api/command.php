<?php
/**
 * POST /api/command.php
 * Mengirim perintah ke aktuator perangkat melalui MQTT (dashboard -> PHP -> broker -> ESP32).
 *   Body   : {"device": "esp32-ruang1", "actuator": "kipas", "value": "ON"}
 *   Topik  : <basis topik perangkat>/cmd/<actuator>, contoh iotsi/2301010001/ruang1/cmd/kipas
 * Membutuhkan library php-mqtt/client (jalankan: composer install).
 */
require __DIR__ . '/../lib/http.php';

use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\MqttClient;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'Metode tidak didukung'], 405);
}
$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    json_response(['error' => 'Library MQTT belum terpasang. Jalankan "composer install" di folder iot-api.'], 500);
}
require $autoload;

$in = request_json();
$device = find_device_by_code((string) ($in['device'] ?? ''));
if (!$device || empty($device['mqtt_topic'])) {
    json_response(['error' => 'Perangkat tidak ditemukan atau belum memiliki mqtt_topic'], 404);
}
$aktuator = (string) ($in['actuator'] ?? '');
$nilai = strtoupper((string) ($in['value'] ?? ''));
if (!in_array($aktuator, ['kipas', 'lampu'], true) || !in_array($nilai, ['ON', 'OFF'], true)) {
    json_response(['error' => 'actuator harus kipas/lampu dan value harus ON/OFF'], 422);
}

// iotsi/<NIM>/ruang1/telemetry -> iotsi/<NIM>/ruang1/cmd/kipas
$basis = preg_replace('#/telemetry$#', '', $device['mqtt_topic']);
$topik = "$basis/cmd/$aktuator";

$status = 'terkirim';
try {
    $m = $config['mqtt'];
    $client = new MqttClient($m['host'], $m['port'], 'iot-api-' . bin2hex(random_bytes(4)));
    $settings = (new ConnectionSettings())
        ->setUsername($m['username'])
        ->setPassword($m['password'])
        ->setConnectTimeout(5);
    $client->connect($settings, true);
    $client->publish($topik, $nilai, MqttClient::QOS_AT_LEAST_ONCE);
    $client->loop(true, true);        // tunggu sampai QoS 1 dikonfirmasi broker
    $client->disconnect();
} catch (Throwable $e) {
    $status = 'gagal';
    error_log('[iot-api] publish gagal: ' . $e->getMessage());
}

db()->prepare('INSERT INTO commands (device_id, command, payload, status) VALUES (?, ?, ?, ?)')
    ->execute([$device['id'], $aktuator, $nilai, $status]);

if ($status === 'gagal') {
    json_response(['error' => 'Gagal mengirim perintah ke broker MQTT'], 502);
}
json_response(['message' => 'Perintah terkirim', 'topic' => $topik, 'value' => $nilai]);
