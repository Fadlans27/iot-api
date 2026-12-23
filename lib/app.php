<?php
/**
 * Fungsi inti aplikasi: koneksi database, validasi, dan penyimpanan data sensor.
 * Dipakai bersama oleh REST API (api/*.php) dan bridge MQTT (bridge/mqtt_bridge.php).
 */

$config = require __DIR__ . '/../config.php';
date_default_timezone_set($config['timezone']);

class ValidationException extends Exception
{
    public array $errors;

    public function __construct(array $errors)
    {
        parent::__construct('Validasi gagal');
        $this->errors = $errors;
    }
}

class DuplicateReadingException extends Exception
{
    public function __construct(string $message = 'Data bacaan duplikat (seq sudah terdaftar untuk perangkat ini)', int $code = 409, ?Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}

function db(): PDO
{
    static $pdo = null;
    global $config;
    if ($pdo === null) {
        $c = $config['db'];
        $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset={$c['charset']}";
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}

function find_device_by_api_key(string $apiKey): ?array
{
    if ($apiKey === '') {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM devices WHERE api_key = ? AND is_active = 1');
    $stmt->execute([$apiKey]);
    return $stmt->fetch() ?: null;
}

function find_device_by_code(string $code): ?array
{
    $stmt = db()->prepare('SELECT * FROM devices WHERE device_code = ?');
    $stmt->execute([$code]);
    return $stmt->fetch() ?: null;
}

/**
 * Menyeragamkan payload dari berbagai sumber. Perangkat boleh memakai
 * nama field Indonesia (suhu, kelembapan, cahaya, ts) atau Inggris.
 */
function normalize_payload(array $data): array
{
    $pick = function (array $keys) use ($data) {
        foreach ($keys as $k) {
            if (array_key_exists($k, $data)) {
                return $data[$k];
            }
        }
        return null;
    };
    return [
        'seq'         => $pick(['seq', 'sequence', 'no_urut']),
        'temperature' => $pick(['temperature', 'suhu']),
        'humidity'    => $pick(['humidity', 'kelembapan']),
        'light'       => $pick(['light', 'cahaya']),
        'recorded_at' => $pick(['recorded_at', 'ts', 'timestamp']),
    ];
}

function validate_reading(array $in): array
{
    $errors = [];
    $out = [];

    if ($in['seq'] === null || $in['seq'] === '') {
        $out['seq'] = null;
    } elseif (
        filter_var($in['seq'], FILTER_VALIDATE_INT) === false
        || (int) $in['seq'] < 0
        || (string) (int) $in['seq'] !== trim((string) $in['seq'])
    ) {
        $errors['seq'] = 'harus bilangan bulat positif atau nol';
    } else {
        $out['seq'] = (int) $in['seq'];
    }

    foreach (['temperature' => [-40, 80], 'humidity' => [0, 100]] as $field => [$min, $max]) {
        $v = $in[$field];
        if ($v === null || $v === '') {
            $errors[$field] = 'wajib diisi';
        } elseif (!is_numeric($v)) {
            $errors[$field] = 'harus berupa angka';
        } elseif ($v < $min || $v > $max) {
            $errors[$field] = "harus di antara $min dan $max";
        } else {
            $out[$field] = round((float) $v, 2);
        }
    }

    if ($in['light'] === null || $in['light'] === '') {
        $out['light'] = null;
    } elseif (!is_numeric($in['light']) || $in['light'] < 0 || $in['light'] > 100) {
        $errors['light'] = 'harus angka 0-100';
    } else {
        $out['light'] = (int) $in['light'];
    }

    // Waktu pengukuran: jika perangkat tidak mengirim, pakai waktu server
    $out['recorded_at'] = date('Y-m-d H:i:s');
    if (!empty($in['recorded_at'])) {
        try {
            $dt = new DateTime((string) $in['recorded_at']);
            $dt->setTimezone(new DateTimeZone(date_default_timezone_get()));
            $selisih = abs(time() - $dt->getTimestamp());
            if ($selisih > 7 * 86400) {
                $errors['recorded_at'] = 'selisih dengan waktu server lebih dari 7 hari';
            } else {
                $out['recorded_at'] = $dt->format('Y-m-d H:i:s');
            }
        } catch (Exception $e) {
            $errors['recorded_at'] = 'format waktu tidak dikenali';
        }
    }

    if ($errors) {
        throw new ValidationException($errors);
    }
    return $out;
}

/**
 * Menyimpan satu bacaan sensor dan membuat alert bila melewati ambang batas.
 * @return array ['id' => int, 'alerts' => string[]]
 */
function insert_reading(array $device, array $payload, string $source): array
{
    global $config;
    $r = validate_reading(normalize_payload($payload));
    $pdo = db();

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO sensor_readings (device_id, seq, temperature, humidity, light, source, recorded_at)
             VALUES (:device_id, :seq, :temperature, :humidity, :light, :source, :recorded_at)'
        );
        $stmt->execute([
            ':device_id'   => $device['id'],
            ':seq'         => $r['seq'],
            ':temperature' => $r['temperature'],
            ':humidity'    => $r['humidity'],
            ':light'       => $r['light'],
            ':source'      => $source,
            ':recorded_at' => $r['recorded_at'],
        ]);
    } catch (PDOException $e) {
        $sqlState = (string) $e->getCode();
        $driverCode = isset($e->errorInfo[1]) ? (int) $e->errorInfo[1] : 0;
        if ($sqlState === '23000' || $driverCode === 1062) {
            throw new DuplicateReadingException(
                'Data duplikat: seq ' . $r['seq'] . ' sudah tercatat untuk perangkat ' . $device['device_code'],
                409,
                $e
            );
        }
        throw $e;
    }

    $readingId = (int) $pdo->lastInsertId();

    $alerts = [];
    $cek = [
        ['temperature', $config['alert']['temperature_max'], 'suhu_tinggi', 'Suhu %.1f °C melebihi batas %.1f °C'],
        ['humidity', $config['alert']['humidity_max'], 'kelembapan_tinggi', 'Kelembapan %.1f %% melebihi batas %.1f %%'],
    ];
    $ins = $pdo->prepare(
        'INSERT INTO alerts (device_id, reading_id, type, message, value) VALUES (?, ?, ?, ?, ?)'
    );
    foreach ($cek as [$field, $batas, $tipe, $format]) {
        if ($r[$field] > $batas) {
            $pesan = sprintf($format, $r[$field], $batas);
            $ins->execute([$device['id'], $readingId, $tipe, $pesan, $r[$field]]);
            $alerts[] = $pesan;
        }
    }
    return ['id' => $readingId, 'alerts' => $alerts];
}