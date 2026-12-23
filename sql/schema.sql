-- ============================================================
-- Skema basis data iot_si (Pertemuan 10 - Manajemen Data IoT)
-- Kompatibel: MySQL 8.x (Laragon) dan MariaDB 10.4+ (XAMPP)
-- Jalankan lewat phpMyAdmin/HeidiSQL, atau:
--   mysql -u root < sql/schema.sql
-- ============================================================
CREATE DATABASE IF NOT EXISTS iot_si
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE iot_si;

DROP TABLE IF EXISTS commands;
DROP TABLE IF EXISTS alerts;
DROP TABLE IF EXISTS sensor_readings;
DROP TABLE IF EXISTS devices;

-- Master data perangkat IoT
CREATE TABLE devices (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  device_code  VARCHAR(50)  NOT NULL UNIQUE,        -- kode unik, mis. esp32-ruang1
  name         VARCHAR(100) NOT NULL,
  location     VARCHAR(100) NULL,
  api_key      VARCHAR(64)  NOT NULL UNIQUE,        -- identitas perangkat untuk REST API
  mqtt_topic   VARCHAR(150) NULL UNIQUE,            -- topik telemetri untuk bridge MQTT
  is_active    TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Data deret waktu (time series) hasil pengukuran sensor
CREATE TABLE sensor_readings (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  device_id    INT UNSIGNED NOT NULL,
  temperature  DECIMAL(5,2) NULL,                   -- derajat Celsius
  humidity     DECIMAL(5,2) NULL,                   -- persen
  light        TINYINT UNSIGNED NULL,               -- intensitas cahaya 0-100 %
  source       ENUM('http','mqtt','dummy') NOT NULL DEFAULT 'http',
  recorded_at  DATETIME  NOT NULL,                  -- waktu diukur perangkat
  received_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,   -- waktu diterima server
  CONSTRAINT fk_readings_device FOREIGN KEY (device_id)
    REFERENCES devices(id) ON DELETE CASCADE,
  INDEX idx_device_time (device_id, recorded_at)    -- mempercepat query per perangkat & rentang waktu
) ENGINE=InnoDB;

-- Kejadian yang melewati ambang batas
CREATE TABLE alerts (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  device_id    INT UNSIGNED NOT NULL,
  reading_id   BIGINT UNSIGNED NULL,
  type         VARCHAR(30)  NOT NULL,               -- suhu_tinggi, kelembapan_tinggi
  message      VARCHAR(255) NOT NULL,
  value        DECIMAL(6,2) NULL,
  created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_alerts_device FOREIGN KEY (device_id)
    REFERENCES devices(id) ON DELETE CASCADE,
  CONSTRAINT fk_alerts_reading FOREIGN KEY (reading_id)
    REFERENCES sensor_readings(id) ON DELETE SET NULL,
  INDEX idx_alert_time (device_id, created_at)
) ENGINE=InnoDB;

-- Log perintah ke aktuator (audit trail)
CREATE TABLE commands (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  device_id    INT UNSIGNED NOT NULL,
  command      VARCHAR(50)  NOT NULL,
  payload      VARCHAR(255) NOT NULL,
  status       ENUM('terkirim','gagal') NOT NULL,
  created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_commands_device FOREIGN KEY (device_id)
    REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB;
