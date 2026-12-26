<h1><?= htmlspecialchars($station['title']) ?></h1>
<p class="muted">
  <code><?= $station['serial'] ?></code> ·
  регион: <?= htmlspecialchars($station['region_title']) ?> ·
  <?php if ($station['first_data_at']): ?>
    данные: <?= gmdate('d.m.Y H:i', $station['first_data_at']) ?> —
    <?= gmdate('d.m.Y H:i', $station['last_data_at']) ?> (UTC)
  <?php else: ?>данных пока нет<?php endif; ?>
</p>

<?php /* График-предпросмотр убран из UI вместе с маршрутом data.json */ ?>
<?php if ($station['first_data_at']): ?>
<section class="panel">
  <h2>Аналитика</h2>
  <div class="an-kind">
    <button class="btn btn-sm active" data-kind="stats" type="button"
      title="Уровень и разброс сигнала по окнам (час/сутки) + суточный профиль">Статистика</button>
    <button class="btn btn-sm" data-kind="spectrum" type="button"
      title="Доминирующие периоды колебаний (FFT), окно ≤ 14 дней">Спектр</button>
    <button class="btn btn-sm" data-kind="anomalies" type="button"
      title="Всплески и провалы относительно скользящего среднего (порог σ)">Аномалии</button>
    <button class="btn btn-sm" data-kind="quality" type="button"
      title="Полнота по месяцам, пропуски и телеметрия за всю историю">Качество данных</button>
  </div>
  <details class="an-help">
    <summary>Что показывает этот вид аналитики?</summary>
    <p class="hint" id="anHelpText"></p>
  </details>
  <div class="an-controls">
    <label>с <input type="date" id="anFrom" min="<?= gmdate('Y-m-d', $from) ?>" max="<?= gmdate('Y-m-d', $to) ?>"></label>
    <label>по <input type="date" id="anTo" min="<?= gmdate('Y-m-d', $from) ?>" max="<?= gmdate('Y-m-d', $to) ?>"></label>
    <span id="anExtra"></span>
    <button class="btn btn-sm" id="anRun" type="button">Рассчитать</button>
    <a class="btn btn-ghost btn-sm" id="anCsv" href="#">⬇ CSV</a>
  </div>
  <div id="anResult"><p class="muted">Нажмите «Рассчитать». По умолчанию — последние 30 дней (качество данных — вся история). Даты пустые = период по умолчанию.</p></div>
</section>
<?php endif; ?>
<?php /* Панель выгрузки видна и до появления данных: клик показывает окно «дождитесь загрузки» */ ?>
<section class="panel">
  <h2>Выгрузка CSV</h2>
  <form class="export" method="get" action="/station/<?= $station['serial'] ?>/export">
    <label>с <input type="date" name="from" value="<?= $from ? gmdate('Y-m-d', $from) : '' ?>"
      min="<?= $from ? gmdate('Y-m-d', $from) : '' ?>" max="<?= $to ? gmdate('Y-m-d', $to) : '' ?>"></label>
    <label>время <input type="time" name="from_time" value=""></label>
    <label>по <input type="date" name="to" value="<?= $to ? gmdate('Y-m-d', $to) : '' ?>"
      min="<?= $from ? gmdate('Y-m-d', $from) : '' ?>" max="<?= $to ? gmdate('Y-m-d', $to) : '' ?>"></label>
    <label>время <input type="time" name="to_time" value=""></label>
    <label>часовой пояс
      <select name="tz">
        <option value="utc">UTC</option>
        <option value="msk">МСК (+3)</option>
      </select>
    </label>
    <label class="chk"><input type="checkbox" name="fill" value="1"> восстановить пропуски</label>
    <label>макс. пропуск, точек <input type="number" name="max_gap" min="1" max="1000" value="<?= $maxGap ?>" style="width:70px"></label>
    <button class="btn" type="submit">⬇ Скачать CSV</button>
    <a class="btn btn-ghost btn-sm js-export" href="/station/<?= $station['serial'] ?>/export">все данные</a>
    <p class="hint">Время указывать не обязательно: без него «с» — начало дня (00:00), «по» — конец дня (23:59:59). Примеры: один день с 07:00 до 12:00; с 12:00 одного дня по 16:00 другого. Время — в выбранном часовом поясе. Формат: <code>Дата;Время;ch1;ch2;gap_flag</code> (gap_flag=1 у восстановленных точек), разделитель «;», UTF-8 (BOM для Excel).</p>
  </form>
</section>

<section class="panel">
  <h2>Описание станции</h2>
  <p class="muted small">Из последнего файла телеметрии <?= $station['serial'] ?>.txt</p>
  <?php if ($params): ?>
    <div class="params-grid">
      <?php foreach ($params as $i => $sec): ?>
        <details class="params-section" <?= $i === 0 ? 'open' : '' ?>>
          <summary><?= htmlspecialchars($sec['title']) ?>
            <span class="orig-name"><?= htmlspecialchars($sec['orig']) ?></span></summary>
          <table class="kv">
            <?php foreach ($sec['rows'] as $row): ?>
              <tr>
                <td title="<?= htmlspecialchars($row['orig']) ?>"><?= htmlspecialchars($row['ru']) ?></td>
                <td><?= htmlspecialchars($row['val']) ?></td>
              </tr>
            <?php endforeach; ?>
          </table>
        </details>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <p class="empty">Файл описания ещё не синхронизирован.</p>
  <?php endif; ?>
</section>

<section class="panel">
  <h2>Наличие данных и пропуски</h2>
  <?php if (!$files): ?>
    <p class="empty">Файлов данных пока нет.</p>
  <?php else: ?>
    <p class="muted">
      Файлов: <?= count($files) ?>
      <?php if ($gaps): ?> · пропусков: <b><?= count($gaps) ?></b>
        (<?= array_sum(array_column($gaps, 'missing_points')) ?> точек) ·
        восстановимо при пороге <?= $maxGap ?> точек: <b><?= $fillableCount ?></b>
        (<?= $fillablePoints ?> точек)<?php endif; ?>
    </p>
    <?php if ($unparsed): ?>
      <p class="note">Идёт перечитывание <?= (int)$unparsed ?> файлов синхронизатором (обновление нормализации времени):
        границы данных и выгрузка CSV обновятся после завершения синка.</p>
    <?php endif; ?>
    <?php if ($gaps): ?>
      <details class="params-section">
        <summary>Пропуски (шаг <?= $cadence ?> с)</summary>
        <table>
          <tr><th>С (UTC)</th><th>По (UTC)</th><th>Точек нет</th><th>Тип</th></tr>
          <?php foreach ($gaps as $g): ?>
            <tr><td><?= gmdate('d.m.Y H:i', $g['from']) ?></td><td><?= gmdate('d.m.Y H:i', $g['to']) ?></td><td><?= $g['missing_points'] ?></td><td><?= $g['type'] === 'inside' ? 'внутри файла' : 'между файлами' ?></td></tr>
          <?php endforeach; ?>
        </table>
      </details>
    <?php endif; ?>
    <details class="params-section">
      <summary>Файлы данных</summary>
      <table>
        <tr><th>Файл</th><th>Начало (UTC)</th><th>Конец (UTC)</th><th>Записей</th></tr>
        <?php foreach (array_reverse(array_slice($files, -200)) as $f): ?>
          <tr>
            <td class="mono"><?= htmlspecialchars(basename($f['remote_path'])) ?></td>
            <td><?= $f['ts_from'] ? gmdate('d.m.Y H:i:s', $f['ts_from']) : '—' ?></td>
            <td><?= $f['ts_to'] ? gmdate('d.m.Y H:i:s', $f['ts_to']) : '—' ?></td>
            <td><?= (int)$f['record_count'] ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
      <?php if (count($files) > 200): ?><p class="muted small">показаны последние 200 из <?= count($files) ?></p><?php endif; ?>
    </details>
  <?php endif; ?>
</section>

<script>
(function () {
  var SERIAL = <?= json_encode($station['serial']) ?>;
  var kind = 'stats';
  var kindBtns = document.querySelectorAll('.an-kind button');
  var extra = document.getElementById('anExtra');
  var result = document.getElementById('anResult');
  var runBtn = document.getElementById('anRun');
  var csvLink = document.getElementById('anCsv');
  if (!result) return;

  var HELP = {
    stats: 'Статистика по окнам (час или сутки): минимум, среднее, максимум и σ значений каналов, число точек и суточный профиль (среднее по часам UTC). Показывает уровень сигнала, его разброс и суточный ход. Значения — сырые отсчёты АЦП; график агрегирует точки по пикселям, точные значения — по наведению курсора.',
    spectrum: 'Периодограмма (FFT с окном Ханна): какие периоды колебаний есть в сигнале и насколько они сильны. Пики — доминирующие ритмы (например, суточный ≈ 1440 мин). Окно — не больше 14 дней; ось X — период в лог. шкале, ось Y — амплитуда относительно максимума (0–1).',
    anomalies: 'Отклонения от скользящего среднего: точки, где значение отличается от локального фона на |z| ≥ порога σ (окно N минут). Показывает всплески и провалы; подряд идущие точки склеиваются в одно событие. z измеряется в σ окна, значение и фон — в отсчётах АЦП.',
    quality: 'Полнота данных по месяцам: фактические точки против ожидания из покрытия файлов; гистограмма длин пропусков и история телеметрии (напряжение, температура, GSM). Показывает, насколько ряд непрерывен и где дыры. Считается по всей истории станции.'
  };
  var helpText = document.getElementById('anHelpText');
  function setHelp() { if (helpText) helpText.textContent = HELP[kind] || ''; }
  setHelp();

  var resizeTimer = null;
  window.addEventListener('resize', function () {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function () {
      document.querySelectorAll('.chart-wrap').forEach(function (w) { if (w._draw) w._draw(); });
    }, 150);
  });

  function esc(s) {
    return String(s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }
  function controls() {
    var html = '';
    if (kind === 'stats') {
      html = '<label>окно <select id="anBucket"><option value="hour">час</option><option value="day">сутки</option></select></label>';
    } else if (kind === 'anomalies') {
      html = '<label>окно, мин <input type="number" id="anWin" value="60" min="1" max="1440" style="width:64px"></label>' +
             '<label>порог σ <input type="number" id="anK" value="4" min="1" max="10" step="0.5" style="width:56px"></label>';
    }
    extra.innerHTML = html;
  }
  function params() {
    var p = [];
    var f = document.getElementById('anFrom').value, t = document.getElementById('anTo').value;
    if (f) p.push('from=' + f);
    if (t) p.push('to=' + t);
    if (kind === 'stats') p.push('bucket=' + document.getElementById('anBucket').value);
    if (kind === 'anomalies') {
      p.push('win_min=' + document.getElementById('anWin').value);
      p.push('k=' + document.getElementById('anK').value);
    }
    p.push('kind=' + kind);
    return p.join('&');
  }

  function table(headers, rows) {
    var h = headers.map(function (x) { return '<th>' + esc(x) + '</th>'; }).join('');
    var b = rows.map(function (r) {
      return '<tr>' + r.map(function (c) { return '<td>' + (c === null || c === undefined ? '—' : esc(c)) + '</td>'; }).join('') + '</tr>';
    }).join('');
    return '<div class="tbl-wrap"><table><tr>' + h + '</tr>' + b + '</table></div>';
  }

  // График: canvas с учётом devicePixelRatio (чёткость на HiDPI), агрегация
  // точек по пиксельным колонкам (плотные ряды не слипаются), подписи осей
  // и единиц, легенда, точные значения по наведению курсора.
  function line(el, data, opts) {
    opts = opts || {};
    var names = opts.names || ['CH1', 'CH2'];
    var wrap = document.createElement('div');
    wrap.className = 'chart-wrap';
    var cv = document.createElement('canvas');
    var tip = document.createElement('div');
    tip.className = 'chart-tip';
    wrap.appendChild(cv);
    wrap.appendChild(tip);
    el.appendChild(wrap);

    function fmtY(v) {
      if (opts.yFmt) return opts.yFmt(v);
      if (Math.abs(v) >= 10000) return Math.round(v).toLocaleString('ru-RU');
      if (Math.abs(v) >= 100) return String(Math.round(v));
      return String(Math.round(v * 100) / 100);
    }
    function niceStep(x) {
      var p = Math.pow(10, Math.floor(Math.log10(x)));
      var f = x / p;
      return (f <= 1 ? 1 : f <= 2 ? 2 : f <= 5 ? 5 : 10) * p;
    }

    var cols = [];
    var geom = null;

    function draw(crossIdx) {
      var W = Math.max(320, wrap.clientWidth || 640);
      var H = opts.h || 240;
      var dpr = window.devicePixelRatio || 1;
      cv.width = Math.round(W * dpr);
      cv.height = Math.round(H * dpr);
      cv.style.width = W + 'px';
      cv.style.height = H + 'px';
      var c = cv.getContext('2d');
      c.setTransform(dpr, 0, 0, dpr, 0, 0);
      c.clearRect(0, 0, W, H);
      c.font = '12px Segoe UI, sans-serif';
      var L = 64, R = 14, T = 26, B = 46;
      var pw = W - L - R, ph = H - T - B;
      geom = null;
      if (!data.length || pw < 40 || ph < 40) {
        c.fillStyle = '#98a';
        c.fillText('нет данных', L, T + 20);
        return;
      }
      // колонка на 2 px: среднее точек колонки; подпись — последняя точка
      var nCols = Math.max(2, Math.min(data.length, Math.floor(pw / 2)));
      var acc = [];
      for (var k = 0; k < nCols; k++) acc.push({ n1: 0, s1: 0, n2: 0, s2: 0, i: -1 });
      data.forEach(function (d, i) {
        var x = data.length > 1 ? i / (data.length - 1) : 0;
        var a = acc[Math.min(nCols - 1, Math.floor(x * nCols))];
        if (d.a !== null && d.a !== undefined) { a.n1++; a.s1 += d.a; }
        if (d.b !== null && d.b !== undefined) { a.n2++; a.s2 += d.b; }
        a.i = i;
      });
      cols = acc.map(function (a) {
        return a.i < 0 ? null : {
          label: data[a.i].label, i: a.i,
          a: a.n1 ? a.s1 / a.n1 : null,
          b: a.n2 ? a.s2 / a.n2 : null
        };
      });
      var mn = Infinity, mx = -Infinity;
      cols.forEach(function (d) {
        if (!d) return;
        [d.a, d.b].forEach(function (v) {
          if (v !== null) { if (v < mn) mn = v; if (v > mx) mx = v; }
        });
      });
      if (!isFinite(mn)) {
        c.fillStyle = '#98a';
        c.fillText('нет данных', L, T + 20);
        return;
      }
      var pad = (mx - mn || 1) * 0.06;
      mn -= pad; mx += pad;
      function X(i) { return L + pw * (nCols > 1 ? i / (nCols - 1) : 0); }
      function Y(v) { return T + ph - ph * (v - mn) / (mx - mn); }
      // сетка и подписи Y
      var step = niceStep((mx - mn) / 4);
      c.textAlign = 'right';
      for (var v = Math.ceil(mn / step) * step; v <= mx; v += step) {
        var py = Y(v);
        c.strokeStyle = '#e3e8ef';
        c.beginPath(); c.moveTo(L, py); c.lineTo(W - R, py); c.stroke();
        c.fillStyle = '#789';
        c.fillText(fmtY(v), L - 8, py + 4);
      }
      // подписи X: не больше 8, без наложений
      c.textAlign = 'center';
      var want = Math.min(8, cols.length), lastRight = -Infinity;
      for (var j = 0; j < want; j++) {
        var ci = Math.round(j * (cols.length - 1) / Math.max(1, want - 1));
        var d = cols[ci];
        if (!d) continue;
        var label = opts.xFmt ? opts.xFmt(d.label) : String(d.label);
        var tw = c.measureText(label).width, tx = X(ci);
        if (tx - tw / 2 < lastRight + 10) continue;
        lastRight = tx + tw / 2;
        c.strokeStyle = '#c9d4e0';
        c.beginPath(); c.moveTo(tx, T + ph); c.lineTo(tx, T + ph + 4); c.stroke();
        c.fillStyle = '#789';
        c.fillText(label, tx, T + ph + 18);
      }
      // названия осей
      c.fillStyle = '#567';
      if (opts.xTitle) c.fillText(opts.xTitle, L + pw / 2, H - 8);
      c.textAlign = 'left';
      if (opts.yTitle) c.fillText(opts.yTitle, 8, 14);
      // легенда справа сверху
      var hasB = cols.some(function (d) { return d && d.b !== null; });
      var lx = W - R;
      var series = hasB ? [0, 1] : [0];
      for (var s = series.length - 1; s >= 0; s--) {
        var nm = names[s];
        var nw = c.measureText(nm).width;
        lx -= nw;
        c.fillStyle = '#456';
        c.fillText(nm, lx, 14);
        lx -= 24;
        c.strokeStyle = s === 0 ? '#1e3a5f' : '#c0392b';
        c.lineWidth = 2;
        c.beginPath(); c.moveTo(lx, 10); c.lineTo(lx + 18, 10); c.stroke();
        lx -= 14;
      }
      // ряды
      [['a', '#1e3a5f'], ['b', '#c0392b']].forEach(function (sr) {
        c.strokeStyle = sr[1];
        c.lineWidth = 1.6;
        c.beginPath();
        var pen = false;
        cols.forEach(function (d, i) {
          if (!d || d[sr[0]] === null) { pen = false; return; }
          var x = X(i), y = Y(d[sr[0]]);
          if (pen) c.lineTo(x, y); else c.moveTo(x, y);
          pen = true;
        });
        c.stroke();
      });
      c.lineWidth = 1;
      geom = { L: L, pw: pw, T: T, ph: ph, nCols: nCols };
      if (crossIdx !== undefined && cols[crossIdx]) {
        var cx = X(crossIdx);
        c.strokeStyle = '#9ab';
        c.setLineDash([4, 3]);
        c.beginPath(); c.moveTo(cx, T); c.lineTo(cx, T + ph); c.stroke();
        c.setLineDash([]);
      }
    }

    cv.addEventListener('mousemove', function (e) {
      if (!geom) return;
      var r = cv.getBoundingClientRect();
      var px = e.clientX - r.left;
      var ci = Math.max(0, Math.min(geom.nCols - 1,
        Math.round((px - geom.L) / geom.pw * (geom.nCols - 1))));
      var d = cols[ci];
      if (!d) { tip.style.display = 'none'; return; }
      var unit = opts.yUnit ? ' ' + opts.yUnit : '';
      var html = '<b>' + esc(d.label) + '</b>';
      if (d.a !== null) html += '<br>' + esc(names[0]) + ': ' + fmtY(d.a) + unit;
      if (d.b !== null) html += '<br>' + esc(names[1]) + ': ' + fmtY(d.b) + unit;
      tip.innerHTML = html;
      tip.style.display = 'block';
      var tw = tip.offsetWidth;
      tip.style.left = Math.max(4, Math.min(px + 14, r.width - tw - 4)) + 'px';
      tip.style.top = Math.max(4, e.clientY - r.top - 14) + 'px';
      draw(ci);
    });
    cv.addEventListener('mouseleave', function () {
      tip.style.display = 'none';
      draw();
    });
    wrap._draw = draw;
    draw();
  }

  function fmtPeriod(min) {
    if (min >= 1440) return Math.round(min / 1440) + 'д';
    if (min >= 60) return Math.round(min / 60) + 'ч';
    if (min < 1) return Math.round(min * 60) + 'с';
    return (Math.round(min * 10) / 10) + 'м';
  }

  function render(d) {
    result.innerHTML = '';
    if (d.error) {
      result.innerHTML = '<p class="empty">' + esc(d.error) + '</p>';
      return;
    }
    if (d.meta) {
      var fmts = (d.meta.formats || []).map(function (f) { return '.' + f; }).join(' + ');
      var mixed = (d.meta.formats || []).length > 1 ? ' (смешанные форматы)' : '';
      var win = d.meta.from ? d.meta.from + ' — ' + d.meta.to + ' UTC' : 'вся история';
      result.insertAdjacentHTML('beforeend',
        '<p class="meta-line">Данные: <b>' + esc(fmts) + '</b>' + mixed +
        ' · шаг ' + d.meta.cadence + ' с · окно: ' + esc(win) +
        ' · CH1/CH2 — сырые отсчёты АЦП (без физической калибровки)</p>');
    }
    if (kind === 'stats') {
      if (!d.summary || d.summary.n === 0) {
        result.innerHTML = '<p class="empty">Нет данных за выбранный период.</p>';
        return;
      }
      var info = document.createElement('p');
      info.className = 'muted';
      info.textContent = 'Итог за период: CH1 ' + d.summary.mean1 + ' ± ' + d.summary.std1 +
        ' (min ' + d.summary.min1 + ', max ' + d.summary.max1 + '); CH2 ' +
        d.summary.mean2 + ' ± ' + d.summary.std2 + '.';
      result.appendChild(info);
      var wrap = document.createElement('div');
      result.appendChild(wrap);
      var dayBucket = d.bucket_sec === 86400;
      line(wrap, d.rows.map(function (r, i) {
        return { i: i, label: (r.from || '').slice(5, dayBucket ? 10 : 16), a: r.mean1, b: r.mean2 };
      }), { h: 240, names: ['CH1', 'CH2'], yUnit: 'отсч.',
            yTitle: 'среднее, отсчёты АЦП',
            xTitle: dayBucket ? 'дата (UTC), окно сутки' : 'дата и час (UTC), окно час' });
      result.insertAdjacentHTML('beforeend', '<p><b>Суточный профиль</b> (среднее по часам UTC):</p>');
      var wrap2 = document.createElement('div');
      result.appendChild(wrap2);
      line(wrap2, d.profile.map(function (r, i) {
        return { i: i, label: r.hour + 'ч', a: r.mean1, b: r.mean2 };
      }), { h: 220, names: ['CH1', 'CH2'], yUnit: 'отсч.',
            yTitle: 'среднее, отсчёты АЦП', xTitle: 'час UTC' });
      result.insertAdjacentHTML('beforeend', '<p><b>По окнам</b> (последние 100):</p>');
      result.insertAdjacentHTML('beforeend',
        table(['с (UTC)', 'по (UTC)', 'n', 'CH1 min/mean/max/σ, отсч.', 'CH2 min/mean/max/σ, отсч.'],
          d.rows.slice(-100).map(function (r) {
            return [r.from, r.to, r.n,
              r.min1 + ' / ' + r.mean1 + ' / ' + r.max1 + ' / ' + r.std1,
              r.min2 + ' / ' + r.mean2 + ' / ' + r.max2 + ' / ' + r.std2];
          })));
    } else if (kind === 'spectrum') {
      result.insertAdjacentHTML('beforeend', '<p class="muted">Точек: ' + d.n_points +
        '. Доминирующие периоды (мин): ' + d.peaks.map(function (p) {
          return p.period_min + ' (CH' + (p.amp1 >= p.amp2 ? '1' : '2') + ')';
        }).join(', ') + '</p>');
      var w3 = document.createElement('div');
      result.appendChild(w3);
      line(w3, d.series.map(function (s, i) {
        return { i: i, label: fmtPeriod(s.period_min), a: s.a1, b: s.a2 };
      }), { h: 240, names: ['CH1', 'CH2'], yTitle: 'норм. амплитуда (0–1)',
            xTitle: 'период (лог. шкала)', yFmt: function (v) { return v.toFixed(2); } });
      result.insertAdjacentHTML('beforeend', '<p class="hint">Ось X — период колебаний (лог. шкала от 20 с до длины окна), ось Y — амплитуда относительно максимума (0–1). Синяя — CH1, красная — CH2. Наведите курсор на график для точных значений.</p>');
    } else if (kind === 'anomalies') {
      result.insertAdjacentHTML('beforeend', '<p class="muted">Окно ' + d.window_points +
        ' точек, порог |z| ≥ ' + d.k + '. Событий: ' + d.total +
        ' (CH1: ' + d.by_ch[1] + ', CH2: ' + d.by_ch[2] + ')' +
        (d.total > 300 ? '; показаны первые 300 по |z|' : '') + '</p>');
      result.insertAdjacentHTML('beforeend',
        table(['с (UTC)', 'по (UTC)', 'канал', 'z, σ', 'значение, отсч.', 'фон, отсч.', 'точек'],
          d.events.map(function (e) {
            return [e.from, e.to, 'CH' + e.ch, e.max_z, e.value, e.baseline, e.points];
          })));
    } else if (kind === 'quality') {
      result.insertAdjacentHTML('beforeend', '<p class="muted">Пропусков: ' + d.gaps_total +
        ' (суммарно ' + d.gaps_missing_points + ' точек). Распределение: ' +
        Object.keys(d.gap_histogram).map(function (k) {
          return k + ' точек: ' + d.gap_histogram[k];
        }).join(', ') + '</p>');
      var wq = document.createElement('div');
      result.appendChild(wq);
      line(wq, d.completeness.map(function (c, i) {
        return { i: i, label: c.month, a: c.pct, b: null };
      }), { h: 220, names: ['полнота'], yTitle: 'полнота, %',
            xTitle: 'месяц', yFmt: function (v) { return Math.round(v) + '%'; } });
      result.insertAdjacentHTML('beforeend', '<p><b>Полнота по месяцам</b> (%, ожидание из покрытия файлов):</p>');
      result.insertAdjacentHTML('beforeend',
        table(['месяц', 'точек', 'ожидается', 'полнота, %'],
          d.completeness.map(function (c) { return [c.month, c.points, c.expected, c.pct]; })));
      if (d.telemetry && d.telemetry.length) {
        result.insertAdjacentHTML('beforeend', '<p><b>История телеметрии</b> (последние ' + d.telemetry.length + '):</p>');
        result.insertAdjacentHTML('beforeend',
          table(['дата (UTC)', 'напряжение, В', 'температура, °C', 'GSM'],
            d.telemetry.map(function (t) {
              return [t.at, t.voltage, t.temperature, t.gsm];
            })));
      }
    }
  }

  function run() {
    result.innerHTML = '<p class="muted">Считаю…</p>';
    var qs = params();
    csvLink.href = '/station/' + SERIAL + '/analytics.csv?' + qs;
    csvLink.style.display = (kind === 'spectrum') ? 'none' : '';
    fetch('/station/' + SERIAL + '/analytics.json?' + qs)
      .then(function (r) {
        return r.text().then(function (t) {
          try { return JSON.parse(t); }
          catch (e) { throw new Error('HTTP ' + r.status + ': ' + t.slice(0, 300)); }
        });
      })
      .then(render)
      .catch(function (e) {
        // показываем реальный ответ сервера, а не общую «ошибка расчёта»:
        // иначе причина (500/предупреждение PHP) не видна в интерфейсе
        result.innerHTML = '<p class="empty">ошибка расчёта: ' + esc(e && e.message ? e.message : e) + '</p>';
      });
  }

  kindBtns.forEach(function (b) {
    b.addEventListener('click', function () {
      kindBtns.forEach(function (x) { x.classList.remove('active'); });
      b.classList.add('active');
      kind = b.dataset.kind;
      controls();
      setHelp();
    });
  });
  runBtn.addEventListener('click', run);
  controls();
})();
</script>

