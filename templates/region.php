<h1><?= htmlspecialchars($regionTitle) ?></h1>
<?php if ($rows && array_sum(array_column($rows, 'file_count')) > 0): ?>
  <p><button class="btn btn-sm" type="button" id="summaryOpen">📊 Сводка по региону</button></p>
<?php endif; ?>
<?php if (!$rows): ?>
  <p class="empty">В регионе пока нет станций.</p>
<?php else: ?>
<div class="cards">
  <?php foreach ($rows as $r): ?>
    <div class="card station-card">
      <a class="station-name" href="/station/<?= $r['serial'] ?>"><?= htmlspecialchars($r['title']) ?></a>
      <div class="station-serial"><code><?= $r['serial'] ?></code></div>
      <div class="station-meta">
        <?php if ($r['first_data_at']): ?>
          <span><?= gmdate('d.m.Y', $r['first_data_at']) ?> — <?= gmdate('d.m.Y', $r['last_data_at']) ?></span>
          <span>файлов: <b><?= (int)$r['file_count'] ?></b></span>
          <?= $r['is_live'] ? '<span class="live">● живая</span>' : '<span class="dead">○ нет обновлений</span>' ?>
        <?php else: ?>
          <span class="dead">данных ещё нет</span>
        <?php endif; ?>
      </div>
      <a class="btn btn-sm js-export" href="/station/<?= $r['serial'] ?>/export">⬇ Скачать CSV (всё)</a>
    </div>
  <?php endforeach; ?>
</div>
<?php if (array_sum(array_column($rows, 'file_count')) == 0): ?>
  <p class="note">В этом регионе пока нет обработанных файлов данных. Возможно, они появятся после очередной синхронизации.</p>
<?php endif; ?>
<?php endif; ?>

<?php if ($rows && array_sum(array_column($rows, 'file_count')) > 0): ?>
<div class="card cmp-card">
  <h2>Сравнительная аналитика станций</h2>
  <p class="hint">Общее окно для всех станций региона: точная полнота по сырым точкам,
    пропуски, уровень и разброс каналов, выбросы (|z| ≥ 4σ окна). По умолчанию —
    последние 30 дней покрытия региона (от последних данных, а не от сегодня).
    Значения CH1/CH2 — сырые отсчёты АЦП.</p>
  <div class="an-controls">
    <label>с <input type="date" id="cmpFrom"></label>
    <label>по <input type="date" id="cmpTo"></label>
    <button class="btn btn-sm" type="button" id="cmpRun">Сравнить</button>
    <a class="btn btn-sm" id="cmpCsv" href="#">⬇ CSV</a>
    <label>график:
      <select id="cmpMetric">
        <option value="completeness">полнота, %</option>
        <option value="std1">σ CH1, отсч.</option>
        <option value="std2">σ CH2, отсч.</option>
        <option value="out">выбросы, шт.</option>
        <option value="gap_hours">макс. пропуск, ч</option>
      </select>
    </label>
  </div>
  <div id="cmpResult"><p class="hint">Нажмите «Сравнить»: расчёт по сырым точкам каждой станции
    (первый раз может занять до минуты, дальше — из кэша на час).</p></div>
</div>
<script>
(function () {
  var result = document.getElementById('cmpResult');
  var runBtn = document.getElementById('cmpRun');
  var csv = document.getElementById('cmpCsv');
  var metric = document.getElementById('cmpMetric');
  if (!result || !runBtn) return;
  var CODE = <?= json_encode($regionCode) ?>;
  var rows = null, win = null, sortKey = 'completeness', sortDir = -1;
  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function qs() {
    var p = [];
    var f = document.getElementById('cmpFrom').value;
    var t = document.getElementById('cmpTo').value;
    if (f) p.push('from=' + f);
    if (t) p.push('to=' + t);
    return p.length ? '?' + p.join('&') : '';
  }
  function val(r, key) {
    if (key === 'out') return (r.out1 || 0) + (r.out2 || 0);
    if (key === 'gap_hours') return Math.round((r.max_gap_sec || 0) / 360) / 10;
    return r[key];
  }
  var METRICS = {
    completeness: { unit: '%', title: 'полнота, %' },
    std1: { unit: 'отсч.', title: 'σ CH1, отсчёты АЦП' },
    std2: { unit: 'отсч.', title: 'σ CH2, отсчёты АЦП' },
    out: { unit: 'шт.', title: 'выбросы |z| ≥ 4σ, шт.' },
    gap_hours: { unit: 'ч', title: 'макс. пропуск, ч' }
  };
  // горизонтальные бары: имя станции слева, значение справа — читается и на 50 станциях
  function bars(el, items, m) {
    var wrap = document.createElement('div');
    wrap.className = 'chart-wrap';
    var cv = document.createElement('canvas');
    wrap.appendChild(cv);
    el.appendChild(wrap);
    function draw() {
      var W = Math.max(320, wrap.clientWidth || 640);
      var rowH = 24, T = 30, B = 34, L = 190, R = 80;
      var H = T + B + items.length * rowH;
      var dpr = window.devicePixelRatio || 1;
      cv.width = Math.round(W * dpr);
      cv.height = Math.round(H * dpr);
      cv.style.width = W + 'px';
      cv.style.height = H + 'px';
      var c = cv.getContext('2d');
      c.setTransform(dpr, 0, 0, dpr, 0, 0);
      c.clearRect(0, 0, W, H);
      c.font = '12px Segoe UI, sans-serif';
      var mx = 0;
      items.forEach(function (it) { if (it.v !== null && it.v !== undefined && it.v > mx) mx = it.v; });
      if (mx <= 0) mx = 1;
      var pw = W - L - R;
      c.fillStyle = '#567';
      c.textAlign = 'left';
      c.fillText(m.title, 8, 16);
      items.forEach(function (it, i) {
        var y = T + i * rowH;
        c.fillStyle = '#456';
        c.textAlign = 'right';
        var name = it.label.length > 26 ? it.label.slice(0, 25) + '…' : it.label;
        c.fillText(name, L - 8, y + 15);
        c.fillStyle = '#f0f3f8';
        c.fillRect(L, y + 4, pw, rowH - 10);
        c.textAlign = 'left';
        if (it.v !== null && it.v !== undefined) {
          var w = Math.max(1, pw * it.v / mx);
          c.fillStyle = '#1e3a5f';
          c.fillRect(L, y + 4, w, rowH - 10);
          c.fillStyle = '#456';
          c.fillText((Math.round(it.v * 10) / 10) + ' ' + m.unit, L + w + 6, y + 15);
        } else {
          c.fillStyle = '#9ab';
          c.fillText('нет данных', L + 6, y + 15);
        }
      });
      c.fillStyle = '#789';
      c.textAlign = 'left';
      c.fillText('0', L, H - 12);
      c.textAlign = 'right';
      c.fillText(String(Math.round(mx * 10) / 10), L + pw, H - 12);
      c.strokeStyle = '#e3e8ef';
      c.beginPath(); c.moveTo(L, T); c.lineTo(L, H - B + 6); c.stroke();
    }
    wrap._draw = draw;
    draw();
  }
  function render() {
    result.innerHTML = '';
    if (!rows) return;
    result.insertAdjacentHTML('beforeend',
      '<p class="meta-line">Окно: ' + esc(win.from) + ' — ' + esc(win.to) +
      ' UTC · последние данные региона: ' + esc(win.anchor) +
      ' · CH1/CH2 — сырые отсчёты АЦП</p>');
    var bw = document.createElement('div');
    result.appendChild(bw);
    bars(bw, rows.map(function (r) { return { label: r.title, v: val(r, metric.value) }; }),
      METRICS[metric.value]);
    var cols = [
      ['title', 'Станция'], ['n', 'точек'], ['completeness', 'полнота, %'],
      ['gaps', 'пропусков, шт.'], ['gap_points', 'пропущено точек'],
      ['max_gap_sec', 'макс. пропуск, ч'],
      ['mean1', 'CH1 mean, отсч.'], ['std1', 'CH1 σ, отсч.'],
      ['mean2', 'CH2 mean, отсч.'], ['std2', 'CH2 σ, отсч.'],
      ['out', 'выбросы CH1+CH2, шт.'], ['last', 'последние данные (UTC)']
    ];
    var sorted = rows.slice().sort(function (a, b) {
      var x = val(a, sortKey), y = val(b, sortKey);
      if (sortKey === 'title') return sortDir * String(x).localeCompare(String(y));
      x = (x === null || x === undefined) ? -1 : x;
      y = (y === null || y === undefined) ? -1 : y;
      return sortDir * (x - y);
    });
    var h = '<div class="tbl-wrap"><table><tr>' + cols.map(function (col) {
      return '<th class="sortable" data-key="' + col[0] + '">' + esc(col[1]) +
        (sortKey === col[0] ? (sortDir < 0 ? ' ▼' : ' ▲') : '') + '</th>';
    }).join('') + '</tr>';
    sorted.forEach(function (r) {
      h += '<tr><td><a href="/station/' + esc(r.serial) + '">' + esc(r.title) + '</a><br><code>' +
        esc(r.serial) + '</code> · шаг ' + r.cadence + ' с · ' +
        esc(r.formats.length ? r.formats.map(function (f) { return '.' + f; }).join(' + ') : '—') + '</td>' +
        '<td>' + r.n + '</td>' +
        '<td>' + (r.completeness === null ? '—' : r.completeness) + '</td>' +
        '<td>' + r.gaps + '</td><td>' + r.gap_points + '</td>' +
        '<td>' + (Math.round(r.max_gap_sec / 360) / 10) + '</td>' +
        '<td>' + (r.mean1 === null ? '—' : r.mean1) + '</td>' +
        '<td>' + (r.std1 === null ? '—' : r.std1) + '</td>' +
        '<td>' + (r.mean2 === null ? '—' : r.mean2) + '</td>' +
        '<td>' + (r.std2 === null ? '—' : r.std2) + '</td>' +
        '<td>' + ((r.out1 || 0) + (r.out2 || 0)) + '</td>' +
        '<td>' + (r.last ? new Date(r.last * 1000).toISOString().slice(0, 16).replace('T', ' ') : '—') + '</td></tr>';
    });
    h += '</table></div><p class="hint">Клик по заголовку — сортировка. Полнота — сырые точки / ожидание ' +
      'из покрытия файлов; выбросы — |z| ≥ 4σ окна; пропуски — разрывы ряда больше двух шагов.</p>';
    result.insertAdjacentHTML('beforeend', h);
    result.querySelectorAll('th.sortable').forEach(function (th) {
      th.addEventListener('click', function () {
        var k = th.dataset.key;
        if (sortKey === k) { sortDir = -sortDir; } else { sortKey = k; sortDir = -1; }
        render();
      });
    });
  }
  function run() {
    runBtn.disabled = true;
    result.innerHTML = '<p class="hint">Считаю по сырым точкам каждой станции…</p>';
    csv.href = '/region/' + CODE + '/compare.csv' + qs();
    fetch('/region/' + CODE + '/compare.json' + qs()).then(function (r) {
      return r.text().then(function (t) { return { status: r.status, t: t }; });
    }).then(function (res) {
      var d;
      try { d = JSON.parse(res.t); } catch (e) {
        result.innerHTML = '<p class="empty">ошибка расчёта: HTTP ' + res.status + ': ' +
          esc(res.t.slice(0, 300)) + '</p>';
        return;
      }
      if (d.error) { result.innerHTML = '<p class="empty">' + esc(d.error) + '</p>'; return; }
      rows = d.rows;
      win = d.window;
      win.anchor = d.anchor;
      render();
    }).catch(function (e) {
      result.innerHTML = '<p class="empty">ошибка запроса: ' + esc(e.message) + '</p>';
    }).finally(function () { runBtn.disabled = false; });
  }
  runBtn.addEventListener('click', run);
  metric.addEventListener('change', function () { if (rows) render(); });
  var rt = null;
  window.addEventListener('resize', function () {
    clearTimeout(rt);
    rt = setTimeout(function () {
      document.querySelectorAll('.chart-wrap').forEach(function (w) { if (w._draw) w._draw(); });
    }, 150);
  });
})();
</script>
<?php endif; ?>

<?php if ($rows && array_sum(array_column($rows, 'file_count')) > 0): ?>
<div class="modal-backdrop" id="summaryModal" hidden>
  <div class="modal modal-wide" role="dialog" aria-modal="true">
    <h2>Сводка по региону</h2>
    <p class="hint">Операционная картина региона: свежесть данных, полнота и пропуски последних 30 дней (от сегодня),
      покрытие по месяцам за год. Полнота — оценка по метаданным файлов; точная — в аналитике станции.</p>
    <?php if (!array_filter(array_column($summary, 'last'))): ?>
      <p class="note">Границы файлов ещё перечитываются синхронизатором — сводка заполнится после завершения синка.</p>
    <?php endif; ?>
    <table>
      <tr><th>Станция</th><th>Последние данные (UTC)</th><th>Дней назад</th><th>Полнота 30 дней, %</th><th>Пропусков 30 дней (точек)</th><th>Статус</th></tr>
      <?php foreach ($rows as $r): $s = $summary[$r['serial']]; ?>
        <tr>
          <td><a href="/station/<?= $r['serial'] ?>"><?= htmlspecialchars($r['title']) ?></a></td>
          <td><?= $s['last'] !== null ? gmdate('d.m.Y H:i', $s['last']) : '—' ?></td>
          <td><?= $s['days_ago'] ?? '—' ?></td>
          <td><?= $s['pct30'] === null ? '—' : ($s['pct30'] == 0 ? '0 · нет свежих данных' : $s['pct30']) ?></td>
          <td><?= $s['gaps30'] ?> (<?= $s['gap_points30'] ?>)</td>
          <td><?= $r['is_live'] ? '<span class="live">● живая</span>' : '<span class="dead">○ нет обновлений</span>' ?></td>
        </tr>
      <?php endforeach; ?>
    </table>
    <?php if ($buckets): ?>
    <p><b>Покрытие по времени</b> (<?= strlen($buckets[0]['label']) === 4 ? 'годы' : 'месяцы' ?> покрытия региона):</p>
    <div class="tbl-wrap">
      <table class="tl">
        <tr><th>Станция</th><?php foreach ($buckets as $b): ?><th><?= htmlspecialchars($b['label']) ?></th><?php endforeach; ?></tr>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><a href="/station/<?= $r['serial'] ?>"><?= htmlspecialchars($r['title']) ?></a></td>
            <?php foreach ($coverage[$r['serial']] as $i => $pct): ?>
              <?php if ($pct === null): ?>
                <td class="cell" style="background:#f2f5f9;color:#9ab" title="<?= htmlspecialchars($buckets[$i]['label']) ?>: нет данных">·</td>
              <?php else: ?>
                <td class="cell" style="background:rgba(30,58,95,<?= round(0.15 + 0.85 * $pct / 100, 2) ?>);color:<?= $pct >= 50 ? '#fff' : '#1e3a5f' ?>"
                    title="<?= htmlspecialchars($buckets[$i]['label']) ?>: <?= $pct ?>%"><?= (int)round($pct) ?></td>
              <?php endif; ?>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
    <?php endif; ?>
    <p class="hint">Окно строится от покрытия региона, а не от сегодня: годы, если данные старше двух лет,
      иначе последние 12 месяцев покрытия — поэтому видны и замороженные парки. Ячейка — полнота корзины, %
      (оценка): чем темнее, тем полнее; «·» — данных в корзине нет. Клик по станции — её аналитика и графики.</p>
    <p><button class="btn" type="button" id="summaryClose">Закрыть</button></p>
  </div>
</div>
<script>
(function () {
  var modal = document.getElementById('summaryModal');
  var open = document.getElementById('summaryOpen');
  if (!modal || !open) return;
  function hide() { modal.hidden = true; }
  open.addEventListener('click', function () { modal.hidden = false; });
  document.getElementById('summaryClose').addEventListener('click', hide);
  modal.addEventListener('click', function (e) { if (e.target === modal) hide(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') hide(); });
})();
</script>
<?php endif; ?>
