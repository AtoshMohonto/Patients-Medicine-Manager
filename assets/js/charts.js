/* Shows the exact values of the nearest reading when a chart is touched, hovered or focused. */
(function () {
  'use strict';

  document.querySelectorAll('.mm-chart').forEach(function (chart) {
    var points = JSON.parse(chart.getAttribute('data-chart'));
    var plot = chart.querySelector('.mm-chart-plot');
    var cross = chart.querySelector('.mm-chart-cross');
    var tip = chart.querySelector('.mm-chart-tip');
    var current = -1;

    function line(text, series) {
      var row = document.createElement('span');
      row.className = 'mm-chart-tip-row';
      if (series) {
        var key = document.createElement('i');
        key.style.background = 'var(--chart-' + series + ')';
        row.appendChild(key);
      }
      text.forEach(function (part) {
        var el = document.createElement('span');
        el.textContent = part;
        row.appendChild(el);
      });
      tip.appendChild(row);
    }

    function show(index) {
      current = Math.max(0, Math.min(points.length - 1, index));
      var p = points[current];
      tip.textContent = '';
      line([p.t]);
      p.v.forEach(function (v) { line([v[0], String(v[1])], v[2]); });
      if (p.n) line([p.n]);
      cross.style.left = p.x + '%';
      cross.hidden = tip.hidden = false;
      var room = plot.clientWidth - tip.offsetWidth;
      tip.style.left = Math.max(0, Math.min(room, plot.clientWidth * p.x / 100 - tip.offsetWidth / 2)) + 'px';
    }
    function hide() { cross.hidden = tip.hidden = true; }

    chart.addEventListener('pointermove', function (e) {
      var box = plot.getBoundingClientRect();
      var x = (e.clientX - box.left) / box.width * 100;
      var best = 0;
      points.forEach(function (p, i) { if (Math.abs(p.x - x) < Math.abs(points[best].x - x)) best = i; });
      show(best);
    });
    chart.addEventListener('pointerdown', function (e) { chart.dispatchEvent(new PointerEvent('pointermove', { clientX: e.clientX })); });
    chart.addEventListener('pointerleave', hide);
    chart.addEventListener('blur', hide);
    chart.addEventListener('focus', function () { if (current < 0) show(points.length - 1); });
    chart.addEventListener('keydown', function (e) {
      if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
      e.preventDefault();
      show((current < 0 ? points.length : current) + (e.key === 'ArrowLeft' ? -1 : 1));
    });
  });
})();
