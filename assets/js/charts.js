/* PKLynk Helpdesk - grafik dashboard (Chart.js 4) */
(() => {
  'use strict';

  const dataEl = document.getElementById('dashboard-data');
  if (!dataEl) return;

  let d;
  try { d = JSON.parse(dataEl.textContent); } catch (e) { return; }

  const note = (box, text) => { box.innerHTML = '<p class="chart-empty">' + text + '</p>'; };

  if (typeof Chart === 'undefined') {           // CDN tidak terjangkau (offline)
    document.querySelectorAll('.chart-box').forEach((b) => note(b, 'Grafik tidak dapat dimuat. Periksa koneksi internet.'));
    return;
  }

  Chart.defaults.font.family = "'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif";
  Chart.defaults.font.size = 12;
  Chart.defaults.color = '#64748b';
  Chart.defaults.borderColor = '#e2e8f0';

  const C = {
    status:   ['#3b82f6', '#f59e0b', '#16a34a', '#94a3b8'],
    priority: ['#94a3b8', '#3b82f6', '#ea580c', '#dc2626'],
    blue: '#2563eb', green: '#16a34a',
  };
  const intAxis = { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#eef2f7' } };

  const mount = (id, values, config) => {
    const canvas = document.getElementById(id);
    if (!canvas) return;
    if (!values.some((v) => v > 0)) { note(canvas.parentElement, 'Belum ada data.'); return; }
    new Chart(canvas, config);
  };

  // Tren 14 hari
  mount('chartTrend', [...d.trend.created, ...d.trend.resolved], {
    type: 'line',
    data: {
      labels: d.trend.labels,
      datasets: [
        { label: 'Dibuat', data: d.trend.created, borderColor: C.blue, backgroundColor: 'rgba(37,99,235,.12)', fill: true, tension: .35, pointRadius: 3, borderWidth: 2 },
        { label: 'Diselesaikan', data: d.trend.resolved, borderColor: C.green, backgroundColor: 'rgba(22,163,74,.08)', fill: false, tension: .35, pointRadius: 3, borderWidth: 2 },
      ],
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } } },
      scales: { y: intAxis, x: { grid: { display: false } } },
    },
  });

  // Status (donat)
  mount('chartStatus', d.status.values, {
    type: 'doughnut',
    data: { labels: d.status.labels, datasets: [{ data: d.status.values, backgroundColor: C.status, borderColor: '#fff', borderWidth: 3 }] },
    options: {
      responsive: true, maintainAspectRatio: false, cutout: '66%',
      plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } } },
    },
  });

  // Prioritas (batang)
  mount('chartPriority', d.priority.values, {
    type: 'bar',
    data: { labels: d.priority.labels, datasets: [{ data: d.priority.values, backgroundColor: C.priority, borderRadius: 8, maxBarThickness: 48 }] },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: { y: intAxis, x: { grid: { display: false } } },
    },
  });

  // Kategori (batang horizontal)
  mount('chartCategory', d.category.values, {
    type: 'bar',
    data: { labels: d.category.labels, datasets: [{ data: d.category.values, backgroundColor: C.blue, borderRadius: 8, maxBarThickness: 26 }] },
    options: {
      indexAxis: 'y', responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: { x: intAxis, y: { grid: { display: false } } },
    },
  });
})();
