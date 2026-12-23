<?php
/**
 * Konfigurasi aplikasi iot-api.
 *
 * Jangan menulis password asli di file ini jika proyek diunggah ke GitHub.
 * Buat file config.local.php (sudah diabaikan oleh .gitignore) berisi nilai
 * yang ingin ditimpa, contoh:
 *
 *   <?php
 *   return ['db' => ['pass' => 'rahasia'], 'mqtt' => ['subscribe_topic' => 'iotsi/2301010001/+/telemetry']];
 */

$config = [
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'iot_si',
        'user'    => 'root',
        'pass'    => '',            // Laragon/XAMPP bawaan: root tanpa password
        'charset' => 'utf8mb4',
    ],
    'timezone' => 'Asia/Jakarta',

    // Ambang batas untuk membuat alert otomatis
    'alert' => [
        'temperature_max' => 32.0,
        'humidity_max'    => 80.0,
    ],

    // Perangkat dianggap online jika mengirim data dalam N detik terakhir
    'online_threshold_seconds' => 120,

    // Dipakai oleh bridge/mqtt_bridge.php dan api/command.php
    'mqtt' => [
        'host'            => 'broker.hivemq.com',
        'port'            => 1883,
        'username'        => null,
        'password'        => null,
        'subscribe_topic' => 'iotsi/2410020021/+/telemetry',   // ganti NIM
    ],
];

$lokal = getenv('IOT_CONFIG_LOCAL') ?: __DIR__ . '/config.local.php';
if (is_file($lokal)) {
    $config = array_replace_recursive($config, require $lokal);
}

return $config;
