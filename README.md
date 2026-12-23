# iot-api: Backend PHP + MySQL untuk Praktikum Pemrograman IoT

Dipakai pada Pertemuan 10 (basis data & REST API), 11 (analitik & dashboard),
12 (keamanan), dan 14 (integrasi end-to-end).

```
iot-api/
├── config.php               konfigurasi (DB, ambang alert, broker MQTT)
├── lib/app.php              koneksi PDO, validasi, simpan data + alert
├── lib/http.php             helper JSON response, CORS, error handler
├── api/readings.php         POST data sensor (X-API-Key) / GET riwayat
├── api/devices.php          daftar perangkat + status online
├── api/stats.php            analitik SQL: ringkasan, per jam, moving average, z-score
├── api/export.php           unduh CSV
├── api/command.php          kirim perintah aktuator lewat MQTT
├── bridge/mqtt_bridge.php   MQTT -> MySQL (untuk Wokwi versi web)
├── dashboard/               dashboard Chart.js
├── sql/schema.sql, seed.sql skema & data awal
├── tools/generate_dummy.php data tiruan 7 hari untuk latihan analitik
└── latihan_keamanan/        kode rentan untuk latihan Pertemuan 12 (jangan dipakai produksi)
```

## Persiapan (Laragon atau XAMPP)

1. Salin folder ini menjadi `C:\laragon\www\iot-api` (XAMPP: `C:\xampp\htdocs\iot-api`).
2. Jalankan Apache dan MySQL (Laragon: **Start All**).
3. Buat basis data: buka phpMyAdmin/HeidiSQL, jalankan `sql/schema.sql` lalu `sql/seed.sql`.
   Ubah `2301010001` di `seed.sql` menjadi NIM Anda.
4. Pasang library MQTT (sekali saja), dari terminal di folder `iot-api`:
   ```
   composer install
   ```
5. (Opsional) isi data tiruan untuk latihan analitik:
   ```
   php tools/generate_dummy.php
   ```
6. Buka dashboard: http://localhost/iot-api/dashboard/

Kebutuhan: PHP 8.1 atau lebih baru dengan ekstensi `pdo_mysql`, serta MySQL 8 atau MariaDB 10.4+.

## Menguji REST API (Postman / Thunder Client / curl)

```
curl -X POST http://localhost/iot-api/api/readings.php ^
  -H "Content-Type: application/json" ^
  -H "X-API-Key: kunci-rahasia-ruang101" ^
  -d "{\"temperature\": 28.5, \"humidity\": 65, \"light\": 70}"

curl "http://localhost/iot-api/api/readings.php?device=esp32-ruang1&limit=5"
curl "http://localhost/iot-api/api/stats.php?device=esp32-ruang1&hours=24"
```

| Kode | Arti |
|------|------|
| 201 | data tersimpan |
| 400 | body bukan JSON |
| 401 | API key salah |
| 404 | perangkat tidak ditemukan |
| 422 | data tidak valid (lihat field `detail`) |

## Menghubungkan ESP32

| Kondisi | Jalur | Yang dijalankan |
|---|---|---|
| Wokwi versi web (gratis) | MQTT → bridge → MySQL | sketch **P07**, lalu `php bridge/mqtt_bridge.php` |
| ESP32 fisik, satu jaringan WiFi dengan laptop | HTTP langsung | sketch **P10**, `API_URL = http://<IP-laptop>/iot-api/api/readings.php` |
| Wokwi for VS Code | HTTP langsung | sketch **P10**, `API_URL = http://host.wokwi.internal/iot-api/api/readings.php` |

Kedua jalur menyimpan ke tabel yang sama (`sensor_readings`), dengan kolom `source` berisi `mqtt` atau `http`.
