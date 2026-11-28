/* TIMEPULSE chart helpers (Chart.js) */
(function () {
  'use strict';

  function loadChartJs(cb) {
    if (window.Chart) { cb(); return; }
    var s = document.createElement('script');
    s.src = TP.baseUrl + '/assets/js/vendor/chart.umd.min.js';
    s.onload = cb;
    document.head.appendChild(s);
  }

  function baseOpts() {
    return {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { grid: { display: false }, ticks: { color: '#64748b', font: { size: 11 } } },
        y: { beginAtZero: true, ticks: { precision: 0, color: '#64748b', font: { size: 11 } }, grid: { color: '#f1f5f9' } },
      },
    };
  }

  window.TPCharts = {
    signups: function (canvasId, rows) {
      loadChartJs(function () {
        var labels = rows.map(function (r) { return r.d ? r.d.slice(5) : ''; });
        var data = rows.map(function (r) { return Number(r.c); });
        new window.Chart(document.getElementById(canvasId), {
          type: 'bar',
          data: { labels: labels, datasets: [{ label: 'Registrations', data: data, backgroundColor: '#6366f1', borderRadius: 6, maxBarThickness: 28 }] },
          options: baseOpts(),
        });
      });
    },

    line: function (canvasId, labels, datasets) {
      loadChartJs(function () {
        new window.Chart(document.getElementById(canvasId), {
          type: 'line',
          data: { labels: labels, datasets: datasets },
          options: baseOpts(),
        });
      });
    },

    doughnut: function (canvasId, labels, data, colors) {
      loadChartJs(function () {
        new window.Chart(document.getElementById(canvasId), {
          type: 'doughnut',
          data: { labels: labels, datasets: [{ data: data, backgroundColor: colors, borderWidth: 2, borderColor: '#fff' }] },
          options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom', labels: { color: '#475569', font: { size: 11 }, boxWidth: 12 } } },
            cutout: '62%',
          },
        });
      });
    },

    bar: function (canvasId, labels, datasets) {
      loadChartJs(function () {
        new window.Chart(document.getElementById(canvasId), {
          type: 'bar',
          data: { labels: labels, datasets: datasets },
          options: baseOpts(),
        });
      });
    },
  };
})();
