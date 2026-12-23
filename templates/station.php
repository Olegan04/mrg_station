<h1><?= htmlspecialchars($station['title']) ?></h1>
<p class="muted">
  <code><?= $station['serial'] ?></code> ·
  регион: <?= htmlspecialchars($station['region_title']) ?> ·
  <?php if ($station['first_data_at']): ?>
    данные: <?= gmdate('d.m.Y H:i', $station['first_data_at']) ?> —
    <?= gmdate('d.m.Y H:i', $station['last_data_at']) ?> (UTC)
  <?php else: ?>данных пока нет<?php endif; ?>
</p>

<?php if ($station['first_data_at']): ?>
<section class="panel">
  <h2>Аналитика</h2>
  <div class="an-kind">
    <button class="btn btn-sm active" data-kind="stats" type="button">Статистика</button>
    <button class="btn btn-sm" data-kind="spectrum" type="button">Спектр</button>
    <button class="btn btn-sm" data-kind="anomalies" type="button">Аномалии</button>
    <button class="btn btn-sm" data-kind="quality" type="button">Качество данных</button>
  </div>
  <div class="an-controls">
    <label>с <input type="date" id="anFrom" min="<?= gmdate('Y-m-d', $from) ?>" max="<?= gmdate('Y-m-d', $to) ?>"></label>
    <label>по <input type="date" id="anTo" min="<?= gmdate('Y-m-d', $from) ?>" max="<?= gmdate('Y-m-d', $to) ?>"></label>
    <span id="anExtra"></span>
    <button class="btn btn-sm" id="anRun" type="button">Рассчитать</button>
    <a class="btn btn-ghost btn-sm" id="anCsv" href="#">⬇ CSV</a>
  </div>
  <div id="anResult"><p class="muted">Нажмите «Рассчитать». По умолчанию — последние 30 дней (качество данных — вся история). Даты пустые = период по умолчанию.</p></div>
</section>
<section class="panel">
  <h2>График (предпросмотр)</h2>
  <div class="chart-btns">
    <button class="btn btn-sm" data-h="24" type="button">сутки</button>
    <button class="btn btn-sm active" data-h="48" type="button">2 суток</button>
    <button class="btn btn-sm" data-h="168" type="button">неделя</button>
    <button class="btn btn-sm" data-h="720" type="button">месяц</button>
    <label class="chk"><input type="checkbox" id="fillToggle"> восстановить пропуски</label>
  </div>
  <canvas id="chart" width="1000" height="280"></canvas>
  <p class="hint">Каналы CH1/CH2 — сырые значения; прореживание до 800 точек (усреднение); время UTC. Пробелы на линии — пропуски данных; чекбокс включает линейную интерполяцию дыр до <?= $maxGap ?> точек (<?= round($maxGap * $cadence / 60, 1) ?> мин).</p>
</section>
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
    <a class="btn btn-ghost btn-sm" href="/station/<?= $station['serial'] ?>/export">все данные</a>
    <p class="hint">Время указывать не обязательно: без него «с» — начало дня (00:00), «по» — конец дня (23:59:59). Примеры: один день с 07:00 до 12:00; с 12:00 одного дня по 16:00 другого. Время — в выбранном часовом поясе. Формат: <code>datetime;ch1;ch2;gap_flag</code> (gap_flag=1 у восстановленных точек), разделитель «;», UTF-8 (BOM для Excel).</p>
  </form>
</section>
<?php endif; ?>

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
  var canvas = document.getElementById('chart');
  if (!canvas) return;
  var ctx = canvas.getContext('2d');

  function draw(d) {
    var W = canvas.width, H = canvas.height, p = 46;
    ctx.clearRect(0, 0, W, H);
    ctx.font = '12px Segoe UI, sans-serif';
    var has1 = d.c1.some(function (v) { return v !== null; });
    var has2 = d.c2.some(function (v) { return v !== null; });
    if (!has1 && !has2) {
      ctx.fillStyle = '#98a';
      ctx.fillText('нет данных за период', 20, 30);
      return;
    }
    var mn = Infinity, mx = -Infinity;
    [d.c1, d.c2].forEach(function (a) {
      a.forEach(function (v) { if (v !== null) { if (v < mn) mn = v; if (v > mx) mx = v; } });
    });
    if (mx === mn) mx = mn + 1;
    var n = d.t.length;
    function xs(i) { return p + (W - 2 * p) * (n > 1 ? i / (n - 1) : 0); }
    function ys(v) { return H - p - (H - 2 * p) * (v - mn) / (mx - mn); }

    // сетка + подписи Y
    ctx.strokeStyle = '#e3e8ef';
    ctx.fillStyle = '#789';
    for (var g = 0; g <= 4; g++) {
      var vy = mn + (mx - mn) * g / 4, py = ys(vy);
      ctx.beginPath(); ctx.moveTo(p, py); ctx.lineTo(W - p, py); ctx.stroke();
      ctx.fillText(String(Math.round(vy)), 6, py + 4);
    }
    // подписи X
    ctx.fillText(d.from, p, H - 12);
    var endLabel = d.to;
    ctx.fillText(endLabel, W - p - ctx.measureText(endLabel).width, H - 12);

    function series(a, color) {
      ctx.strokeStyle = color;
      ctx.lineWidth = 1.2;
      ctx.beginPath();
      var pen = false;
      a.forEach(function (v, i) {
        if (v === null) { pen = false; return; }
        var px = xs(i), py = ys(v);
        if (pen) ctx.lineTo(px, py); else ctx.moveTo(px, py);
        pen = true;
      });
      ctx.stroke();
    }
    if (has1) series(d.c1, '#1e3a5f');
    if (has2) series(d.c2, '#c0392b');

    // легенда
    ctx.strokeStyle = '#1e3a5f'; ctx.lineWidth = 3;
    ctx.beginPath(); ctx.moveTo(p + 4, 16); ctx.lineTo(p + 28, 16); ctx.stroke();
    ctx.fillStyle = '#1e2430'; ctx.fillText('CH1', p + 34, 20);
    ctx.strokeStyle = '#c0392b';
    ctx.beginPath(); ctx.moveTo(p + 84, 16); ctx.lineTo(p + 108, 16); ctx.stroke();
    ctx.fillStyle = '#1e2430'; ctx.fillText('CH2', p + 114, 20);
  }

  function load(hours) {
    var fill = document.getElementById('fillToggle');
    var url = '/station/' + SERIAL + '/data.json?last=' + hours +
      (fill && fill.checked ? '&fill=1' : '');
    fetch(url)
      .then(function (r) { return r.json(); })
      .then(draw)
      .catch(function () {
        ctx.fillStyle = '#98a';
        ctx.fillText('ошибка загрузки данных', 20, 30);
      });
  }

  var btns = document.querySelectorAll('.chart-btns button');
  btns.forEach(function (b) {
    b.addEventListener('click', function () {
      btns.forEach(function (x) { x.classList.remove('active'); });
      b.classList.add('active');
      load(b.dataset.h);
    });
  });
  var fillToggle = document.getElementById('fillToggle');
  if (fillToggle) {
    fillToggle.addEventListener('change', function () {
      var active = document.querySelector('.chart-btns button.active');
      load(active ? active.dataset.h : 48);
    });
  }
  load(48);
})();

(function () {
  var SERIAL = <?= json_encode($station['serial']) ?>;
  var kind = 'stats';
  var kindBtns = document.querySelectorAll('.an-kind button');
  var extra = document.getElementById('anExtra');
  var result = document.getElementById('anResult');
  var runBtn = document.getElementById('anRun');
  var csvLink = document.getElementById('anCsv');
  if (!result) return;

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

  function line(el, data, opts) {
    var W = 1000, H = opts.h || 200, p = 46;
    var cv = document.createElement('canvas');
    cv.width = W; cv.height = H;
    el.appendChild(cv);
    var c = cv.getContext('2d');
    c.font = '12px Segoe UI, sans-serif';
    var mn = Infinity, mx = -Infinity;
    data.forEach(function (d) {
      [d.a, d.b].forEach(function (v) {
        if (v !== null && v !== undefined) { if (v < mn) mn = v; if (v > mx) mx = v; }
      });
    });
    if (!isFinite(mn)) { c.fillStyle = '#98a'; c.fillText('нет данных', 20, 30); return; }
    if (mx === mn) mx = mn + 1;
    var n = data.length;
    data.forEach(function (d) {
      d.x = p + (W - 2 * p) * (n > 1 ? d.i / (n - 1) : 0);
      d.pa = (d.a === null || d.a === undefined) ? null : H - p - (H - 2 * p) * (d.a - mn) / (mx - mn);
      d.pb = (d.b === null || d.b === undefined) ? null : H - p - (H - 2 * p) * (d.b - mn) / (mx - mn);
    });
    c.strokeStyle = '#e3e8ef'; c.fillStyle = '#789';
    for (var g = 0; g <= 4; g++) {
      var py = H - p - (H - 2 * p) * g / 4;
      c.beginPath(); c.moveTo(p, py); c.lineTo(W - p, py); c.stroke();
      c.fillText(String(Math.round(mn + (mx - mn) * g / 4)), 6, py + 4);
    }
    if (opts.logX) {
      for (var k = 0; k < 6; k++) {
        var d2 = data[Math.floor(k * (n - 1) / 5)];
        if (d2) c.fillText(d2.label, Math.min(d2.x, W - 60), H - 12);
      }
    } else {
      c.fillText(data[0].label, p, H - 12);
      var last = data[n - 1].label;
      c.fillText(last, W - p - c.measureText(last).width, H - 12);
    }
    [['pa', '#1e3a5f'], ['pb', '#c0392b']].forEach(function (s) {
      c.strokeStyle = s[1]; c.lineWidth = 1.2; c.beginPath();
      var pen = false;
      data.forEach(function (d) {
        if (d[s[0]] === null) { pen = false; return; }
        if (pen) c.lineTo(d.x, d[s[0]]); else c.moveTo(d.x, d[s[0]]);
        pen = true;
      });
      c.stroke();
    });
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
    if (kind === 'stats') {
      var info = document.createElement('p');
      info.className = 'muted';
      info.textContent = 'Итог за период: CH1 ' + d.summary.mean1 + ' ± ' + d.summary.std1 +
        ' (min ' + d.summary.min1 + ', max ' + d.summary.max1 + '); CH2 ' +
        d.summary.mean2 + ' ± ' + d.summary.std2 + '.';
      result.appendChild(info);
      var wrap = document.createElement('div');
      result.appendChild(wrap);
      line(wrap, d.rows.map(function (r, i) {
        return { i: i, label: (r.from || '').slice(5, 13), a: r.mean1, b: r.mean2 };
      }), { h: 160 });
      result.insertAdjacentHTML('beforeend', '<p><b>Суточный профиль</b> (среднее по часам UTC):</p>');
      var wrap2 = document.createElement('div');
      result.appendChild(wrap2);
      line(wrap2, d.profile.map(function (r, i) {
        return { i: i, label: r.hour + 'ч', a: r.mean1, b: r.mean2 };
      }), { h: 160 });
      result.insertAdjacentHTML('beforeend', '<p><b>По окнам</b> (последние 100):</p>');
      result.insertAdjacentHTML('beforeend',
        table(['с', 'по', 'n', 'CH1 min/mean/max/σ', 'CH2 min/mean/max/σ'],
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
      }), { h: 200, logX: true });
      result.insertAdjacentHTML('beforeend', '<p class="hint">Ось X — период (лог. шкала от 20 с до длины окна), ось Y — нормированная амплитуда. Синяя — CH1, красная — CH2.</p>');
    } else if (kind === 'anomalies') {
      result.insertAdjacentHTML('beforeend', '<p class="muted">Окно ' + d.window_points +
        ' точек, порог |z| ≥ ' + d.k + '. Событий: ' + d.total +
        ' (CH1: ' + d.by_ch[1] + ', CH2: ' + d.by_ch[2] + ')' +
        (d.total > 300 ? '; показаны первые 300 по |z|' : '') + '</p>');
      result.insertAdjacentHTML('beforeend',
        table(['с', 'по', 'канал', 'z', 'значение', 'фон', 'точек'],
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
        return { i: i, label: c.month.slice(2), a: c.pct, b: null };
      }), { h: 160 });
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
      .then(function (r) { return r.json(); })
      .then(render)
      .catch(function () { result.innerHTML = '<p class="empty">ошибка расчёта</p>'; });
  }

  kindBtns.forEach(function (b) {
    b.addEventListener('click', function () {
      kindBtns.forEach(function (x) { x.classList.remove('active'); });
      b.classList.add('active');
      kind = b.dataset.kind;
      controls();
    });
  });
  runBtn.addEventListener('click', run);
  controls();
})();
</script>
