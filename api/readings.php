<?php
/**
 * Endpoint data sensor.
 *
 * POST /api/readings.php
 *   Header : Content-Type: application/json, X-API-Key: <api_key perangkat>
 *   Body   : {"seq": 1, "temperature": 28.5, "humidity": 65.2, "light": 70, "recorded_at": "2026-09-25 10:15:00"}
 *            (seq, light, dan recorded_at opsional; nama field Indonesia juga diterima:
 *             suhu, kelembapan, cahaya, ts)
 *   Respons: 201 {"message": "...", "id": 123, "alerts": []}
 *            400 body bukan JSON | 401 API key salah | 409 duplikat (device_id, seq) | 422 data tidak valid
 *
 * GET /api/readings.php?device=esp32-ruang1&limit=50&from=2026-09-25&to=2026-09-25 23:59:59
 *   Respons: 200 {"device": "...", "count": n, "data": [ {...}, ... ]}  (terbaru lebih dulu)
 */
require __DIR__ . '/../lib/http.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    $device = find_device_by_api_key($_SERVER['HTTP_X_API_KEY'] ?? '');
    if (!$device) {
        json_response(['error' => 'API key tidak valid atau perangkat nonaktif'], 401);
    }
    try {
        $hasil = insert_reading($device, request_json(), 'http');
    } catch (DuplicateReadingException $e) {
        json_response(['error' => $e->getMessage()], 409);
    } catch (ValidationException $e) {
        json_response(['error' => 'Data tidak valid', 'detail' => $e->errors], 422);
    }
    json_response([
        'message' => 'Data tersimpan',
        'id'      => $hasil['id'],
        'device'  => $device['device_code'],
        'alerts'  => $hasil['alerts'],
    ], 201);
}

if ($method === 'GET') {
    $kode = $_GET['device'] ?? '';
    $device = find_device_by_code($kode);
    if (!$device) {
        json_response(['error' => "Perangkat '$kode' tidak ditemukan"], 404);
    }
    $limit = query_int('limit', 50, 1, 1000);

    $sql = 'SELECT id, seq, temperature, humidity, light, source, recorded_at, received_at
            FROM sensor_readings WHERE device_id = :device_id';
    $params = [':device_id' => $device['id']];
    foreach (['from' => '>=', 'to' => '<='] as $param => $op) {
        if (!empty($_GET[$param])) {
            $t = strtotime($_GET[$param]);
            if ($t === false) {
                json_response(['error' => "Format parameter '$param' tidak valid"], 400);
            }
            $sql .= " AND recorded_at $op :$param";
            $params[":$param"] = date('Y-m-d H:i:s', $t);
        }
    }
    $sql .= " ORDER BY recorded_at DESC, id DESC LIMIT $limit";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['seq'] = $row['seq'] === null ? null : (int) $row['seq'];
        $row['temperature'] = $row['temperature'] === null ? null : (float) $row['temperature'];
        $row['humidity'] = $row['humidity'] === null ? null : (float) $row['humidity'];
        $row['light'] = $row['light'] === null ? null : (int) $row['light'];
    }
    json_response(['device' => $device['device_code'], 'count' => count($rows), 'data' => $rows]);
}

json_response(['error' => 'Metode tidak didukung'], 405);