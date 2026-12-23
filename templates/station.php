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
<?php /* Блок аналитики временно убран из UI: дорабатывается в feature/analytics */ ?>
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

</script>
