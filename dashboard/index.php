<?php
// Dashboard monitoring & analitik (Pertemuan 11). Data diambil dari REST API di folder ../api
$config = require __DIR__ . '/../config.php';
$batas = $config['alert'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Dashboard IoT - Monitoring Ruang</title>
  <link rel="stylesheet" href="style.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
</head>
<body>
<header>
  <div>
    <h1>Dashboard Monitoring Ruang</h1>
    <p class="sub">Sistem Informasi Berbasis IoT &middot; data diperbarui otomatis tiap 15 detik</p>
  </div>
  <div class="filter">
    <label>Perangkat <select id="pilihDevice"></select></label>
    <label>Periode
      <select id="pilihPeriode">
        <option value="6">6 jam</option>
        <option value="24" selected>24 jam</option>
        <option value="168">7 hari</option>
      </select>
    </label>
    <a id="linkExport" class="tombol sekunder" href="#">Unduh CSV</a>
  </div>
</header>

<main>
  <section class="kpi">
    <div class="kartu"><span class="label">Suhu terkini</span><span class="nilai" id="kpiSuhu">--</span><span class="ket" id="kpiWaktu">&nbsp;</span></div>
    <div class="kartu"><span class="label">Kelembapan terkini</span><span class="nilai" id="kpiLembap">--</span><span class="ket">&nbsp;</span></div>
    <div class="kartu"><span class="label">Rata-rata suhu</span><span class="nilai" id="kpiRata">--</span><span class="ket" id="kpiRentang">&nbsp;</span></div>
    <div class="kartu"><span class="label">Simpangan baku suhu</span><span class="nilai" id="kpiStd">--</span><span class="ket" id="kpiN">&nbsp;</span></div>
    <div class="kartu"><span class="label">% waktu nyaman (24 jam)</span><span class="nilai" id="kpiNyaman24">--</span><span class="ket" id="kpiNyamanKet">zona 24&ndash;28 &deg;C</span></div>
    <div class="kartu"><span class="label">Alert periode ini</span><span class="nilai" id="kpiAlert">--</span><span class="ket">batas suhu <?= $batas['temperature_max'] ?> &deg;C</span></div>
    <div class="kartu"><span class="label">Status perangkat</span><span class="nilai" id="kpiStatus">--</span><span class="ket" id="kpiLokasi">&nbsp;</span></div>
  </section>

  <section class="grid2">
    <div class="panel lebar">
      <h2>Tren suhu &amp; kelembapan</h2>
      <canvas id="grafikTren" height="95"></canvas>
    </div>

    <div class="panel">
      <h2>Rata-rata suhu per jam</h2>
      <canvas id="grafikJam" height="150"></canvas>
    </div>

    <div class="panel">
      <h2>Kendali aktuator</h2>
      <p class="ket">Perintah dikirim: dashboard &rarr; PHP &rarr; broker MQTT &rarr; ESP32</p>
      <div class="kendali">
        <span>Kipas</span>
        <button class="tombol" data-akt="kipas" data-val="ON">ON</button>
        <button class="tombol sekunder" data-akt="kipas" data-val="OFF">OFF</button>
      </div>
      <div class="kendali">
        <span>Lampu</span>
        <button class="tombol" data-akt="lampu" data-val="ON">ON</button>
        <button class="tombol sekunder" data-akt="lampu" data-val="OFF">OFF</button>
      </div>
      <p id="pesanKendali" class="ket"></p>
    </div>

    <div class="panel lebar">
      <h2>Perbandingan suhu dua ruang (esp32-ruang1 vs esp32-node1)</h2>
      <canvas id="grafikPerbandingan" height="95"></canvas>
    </div>

    <div class="panel lebar">
      <h2>Anomali suhu (|z-score| &gt; 2)</h2>
      <div class="tabel-wrap">
        <table>
          <thead><tr><th>Waktu</th><th>Suhu (&deg;C)</th><th>z-score</th></tr></thead>
          <tbody id="tabelAnomali"><tr><td colspan="3">Memuat...</td></tr></tbody>
        </table>
      </div>
    </div>

    <div class="panel lebar">
      <h2>Anomali kontekstual (jam sama &middot; 7 hari terakhir, |z| &gt; 2)</h2>
      <div class="tabel-wrap">
        <table>
          <thead>
            <tr>
              <th>Waktu</th>
              <th>Jam</th>
              <th>Suhu (&deg;C)</th>
              <th>Rata-rata jam</th>
              <th>Std jam</th>
              <th>z-score jam</th>
            </tr>
          </thead>
          <tbody id="tabelAnomaliKontekstual">
            <tr><td colspan="6">Memuat...</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </section>
</main>

<script>
  const BATAS_SUHU = <?= json_encode($batas['temperature_max']) ?>;
</script>
<script src="app.js"></script>
</body>
</html>