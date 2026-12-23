// Logika dashboard: mengambil data dari REST API lalu menggambar KPI, grafik, dan tabel.
const API = '../api';
const $ = id => document.getElementById(id);
let grafikTren = null, grafikJam = null, grafikPerbandingan = null;

async function ambil(url, opsi) {
  const r = await fetch(url, opsi);
  const body = await r.json();
  if (!r.ok) throw new Error(body.error || r.statusText);
  return body;
}

function fmt(v, digit = 1, satuan = '') {
  return v === null || v === undefined ? '--' : Number(v).toFixed(digit) + satuan;
}

async function muatDaftarDevice() {
  const res = await ambil(`${API}/devices.php`);
  $('pilihDevice').innerHTML = res.data
    .map(d => `<option value="${d.device_code}">${d.name} (${d.device_code})</option>`).join('');
  return res.data;
}

async function muatDashboard() {
  const kode = $('pilihDevice').value;
  const jam = $('pilihPeriode').value;
  if (!kode) return;
  $('linkExport').href = `${API}/export.php?device=${encodeURIComponent(kode)}&hours=${jam}`;

  const [devices, stats, bacaan, statsRuang1, statsNode1] = await Promise.all([
    ambil(`${API}/devices.php`),
    ambil(`${API}/stats.php?device=${encodeURIComponent(kode)}&hours=${jam}`),
    ambil(`${API}/readings.php?device=${encodeURIComponent(kode)}&limit=200&from=${encodeURIComponent(sejak(jam))}`),
    ambil(`${API}/stats.php?device=${encodeURIComponent('esp32-ruang1')}&hours=${jam}`).catch(() => ({ hourly: [] })),
    ambil(`${API}/stats.php?device=${encodeURIComponent('esp32-node1')}&hours=${jam}`).catch(() => ({ hourly: [] })),
  ]);

  // --- KPI ---
  const dev = devices.data.find(d => d.device_code === kode) || {};
  const s = stats.summary || {};
  $('kpiSuhu').textContent = fmt(dev.temperature, 1, ' °C');
  $('kpiLembap').textContent = fmt(dev.humidity, 1, ' %');
  $('kpiWaktu').textContent = dev.last_seen ? `terakhir ${dev.last_seen}` : 'belum ada data';
  $('kpiRata').textContent = fmt(s.temp_avg, 2, ' °C');
  $('kpiRentang').textContent = s.n ? `min ${fmt(s.temp_min)} / maks ${fmt(s.temp_max)}` : '';
  $('kpiStd').textContent = fmt(s.temp_std, 2, ' °C');
  $('kpiN').textContent = `${s.n} bacaan`;

  const pct24 = stats.comfort_pct_24h ?? s.comfort_pct_24h;
  if ($('kpiNyaman24')) {
    $('kpiNyaman24').textContent =
      pct24 === null || pct24 === undefined ? '--' : `${Number(pct24).toFixed(2)}%`;
  }

  $('kpiAlert').textContent = (stats.alerts || []).reduce((a, x) => a + x.jumlah, 0);
  $('kpiStatus').textContent = dev.online ? 'ONLINE' : 'OFFLINE';
  $('kpiStatus').className = 'nilai ' + (dev.online ? 'ok' : 'mati');
  $('kpiLokasi').textContent = dev.location || '';

  // --- Grafik tren (data terbaru di kanan) ---
  const data = bacaan.data.slice().reverse();
  const label = data.map(d => d.recorded_at.slice(5, 16));
  const setTren = {
    labels: label,
    datasets: [
      { label: 'Suhu (°C)', data: data.map(d => d.temperature), borderColor: '#dc2626', yAxisID: 'y', tension: .3, pointRadius: 0 },
      { label: 'Kelembapan (%)', data: data.map(d => d.humidity), borderColor: '#2563eb', yAxisID: 'y1', tension: .3, pointRadius: 0 },
      { label: 'Batas suhu', data: data.map(() => BATAS_SUHU), borderColor: '#f59e0b', borderDash: [6, 4], yAxisID: 'y', pointRadius: 0 },
    ],
  };
  if (!grafikTren) {
    grafikTren = new Chart($('grafikTren'), {
      type: 'line', data: setTren,
      options: {
        animation: false, interaction: { mode: 'index', intersect: false },
        scales: {
          y: { position: 'left', title: { display: true, text: '°C' } },
          y1: { position: 'right', title: { display: true, text: '%' }, grid: { drawOnChartArea: false } },
          x: { ticks: { maxTicksLimit: 10 } },
        },
      },
    });
  } else {
    grafikTren.data = setTren;
    grafikTren.update();
  }

  // --- Grafik rata-rata per jam ---
  const setJam = {
    labels: (stats.hourly || []).map(h => h.jam.slice(5)),
    datasets: [{ label: 'Rata-rata suhu (°C)', data: (stats.hourly || []).map(h => h.temp_avg), backgroundColor: '#0f766e' }],
  };
  if (!grafikJam) {
    grafikJam = new Chart($('grafikJam'), {
      type: 'bar', data: setJam,
      options: { animation: false, plugins: { legend: { display: false } }, scales: { x: { ticks: { maxTicksLimit: 8 } } } },
    });
  } else {
    grafikJam.data = setJam;
    grafikJam.update();
  }

  // --- Grafik perbandingan dua ruang ---
  if ($('grafikPerbandingan')) {
    const jamSet = new Set([
      ...(statsRuang1.hourly || []).map(h => h.jam),
      ...(statsNode1.hourly || []).map(h => h.jam),
    ]);
    const labelJam = Array.from(jamSet).sort();
    const mapRuang1 = new Map((statsRuang1.hourly || []).map(h => [h.jam, h.temp_avg]));
    const mapNode1 = new Map((statsNode1.hourly || []).map(h => [h.jam, h.temp_avg]));

    const setBanding = {
      labels: labelJam.map(j => j.slice(5)),
      datasets: [
        {
          label: 'esp32-ruang1 (°C)',
          data: labelJam.map(j => mapRuang1.get(j) ?? null),
          borderColor: '#dc2626',
          backgroundColor: 'rgba(220, 38, 38, 0.12)',
          tension: 0.3,
          spanGaps: true,
        },
        {
          label: 'esp32-node1 (°C)',
          data: labelJam.map(j => mapNode1.get(j) ?? null),
          borderColor: '#2563eb',
          backgroundColor: 'rgba(37, 99, 235, 0.12)',
          tension: 0.3,
          spanGaps: true,
        },
      ],
    };

    if (!grafikPerbandingan) {
      grafikPerbandingan = new Chart($('grafikPerbandingan'), {
        type: 'line',
        data: setBanding,
        options: {
          animation: false,
          interaction: { mode: 'index', intersect: false },
          scales: {
            y: { title: { display: true, text: '°C' } },
            x: { ticks: { maxTicksLimit: 10 } },
          },
        },
      });
    } else {
      grafikPerbandingan.data = setBanding;
      grafikPerbandingan.update();
    }
  }

  // --- Tabel anomali global ---
  const anomalies = stats.anomalies || [];
  $('tabelAnomali').innerHTML = anomalies.length
    ? anomalies.map(a => `<tr><td>${a.recorded_at}</td><td>${fmt(a.temperature, 2)}</td><td>${fmt(a.z_score, 2)}</td></tr>`).join('')
    : '<tr><td colspan="3">Tidak ada anomali pada periode ini</td></tr>';

  // --- Tabel anomali kontekstual (jam sama, 7 hari terakhir) ---
  const tbodyCtx = $('tabelAnomaliKontekstual');
  if (tbodyCtx) {
    const rows = Array.isArray(stats.contextual_anomalies) ? stats.contextual_anomalies : [];
    tbodyCtx.innerHTML = rows.length
      ? rows.map(r => `
          <tr>
            <td>${r.recorded_at}</td>
            <td>${String(r.jam_ke).padStart(2, '0')}:00</td>
            <td>${fmt(r.temperature, 2)}</td>
            <td>${fmt(r.jam_avg, 2)}</td>
            <td>${fmt(r.jam_std, 2)}</td>
            <td>${fmt(r.z_score_jam, 2)}</td>
          </tr>
        `).join('')
      : '<tr><td colspan="6">Tidak ada anomali kontekstual pada periode 7 hari.</td></tr>';
  }
}

function sejak(jam) {
  const d = new Date(Date.now() - jam * 3600 * 1000);
  const p = n => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}:00`;
}

async function kirimPerintah(aktuator, nilai) {
  $('pesanKendali').textContent = 'Mengirim...';
  try {
    const res = await ambil(`${API}/command.php`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ device: $('pilihDevice').value, actuator: aktuator, value: nilai }),
    });
    $('pesanKendali').textContent = `Terkirim: ${res.topic} = ${res.value}`;
  } catch (e) {
    $('pesanKendali').textContent = `Gagal: ${e.message}`;
  }
}

document.querySelectorAll('[data-akt]').forEach(b =>
  b.addEventListener('click', () => kirimPerintah(b.dataset.akt, b.dataset.val)));
$('pilihDevice').addEventListener('change', muatDashboard);
$('pilihPeriode').addEventListener('change', muatDashboard);

(async () => {
  try {
    await muatDaftarDevice();
    await muatDashboard();
    setInterval(() => muatDashboard().catch(console.error), 15000);
  } catch (e) {
    document.querySelector('main').insertAdjacentHTML('afterbegin',
      `<p class="galat">Gagal memuat data: ${e.message}. Pastikan MySQL berjalan dan skema sudah dibuat.</p>`);
  }
})();