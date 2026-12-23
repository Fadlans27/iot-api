-- Data awal perangkat. GANTI 2301010001 dengan NIM Anda agar sesuai topik di sketch P07/P14.
USE iot_si;

INSERT INTO devices (device_code, name, location, api_key, mqtt_topic) VALUES
  ('esp32-ruang1', 'Node Ruang Kelas 1', 'Gedung A - R.101', 'kunci-rahasia-ruang101',
   'iotsi/2410020021/ruang1/telemetry'),
  ('esp32-node1',  'Node IoT Lengkap',   'Gedung A - R.102', 'kunci-rahasia-node1',
   'iotsi/2410020021/node1/telemetry');
