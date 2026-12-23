<h1><?= htmlspecialchars($regionTitle) ?></h1>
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
<?php if ($months): ?>
<section class="panel">
  <h2>Сводка по региону</h2>
  <canvas id="regionChart" width="1000" height="220"></canvas>
  <p class="hint">Полнота региона по месяцам, % — оценка по метаданным файлов: ожидание из покрытия файлов,
    точки внутри файла пропорционально перекрытию месяца. Точная полнота по сырым точкам — в аналитике станции.</p>
  <table>
    <tr><th>Станция</th><th>Период данных (UTC)</th><th>Файлов</th><th>Пропусков (точек)</th><th>Полнота посл. месяца, %</th><th>Статус</th></tr>
    <?php foreach ($rows as $r): $s = $summary[$r['serial']]; ?>
      <tr>
        <td><a href="/station/<?= $r['serial'] ?>"><?= htmlspecialchars($r['title']) ?></a></td>
        <td><?= $r['first_data_at'] ? gmdate('d.m.Y', $r['first_data_at']) . ' — ' . gmdate('d.m.Y', $r['last_data_at']) : '—' ?></td>
        <td><?= (int)$r['file_count'] ?></td>
        <td><?= $s['gaps'] ?> (<?= $s['gap_points'] ?>)</td>
        <td><?= $s['completeness'] ?? '—' ?></td>
        <td><?= $r['is_live'] ? '<span class="live">● живая</span>' : '<span class="dead">○ нет обновлений</span>' ?></td>
      </tr>
    <?php endforeach; ?>
  </table>
  <p class="hint">«Полнота посл. месяца» — последние 30 дней покрытия станции. Клик по станции — её аналитика и графики.</p>
</section>
<script>
(function () {
  var months = <?= json_encode($months) ?>;
  var cv = document.getElementById('regionChart');
  if (!cv || !months.length) return;
  var c = cv.getContext('2d');
  var W = cv.width, H = cv.height, p = 40;
  c.font = '12px Segoe UI, sans-serif';
  c.strokeStyle = '#e3e8ef'; c.fillStyle = '#789';
  for (var g = 0; g <= 4; g++) {
    var py = H - p - (H - 2 * p) * g / 4;
    c.beginPath(); c.moveTo(p, py); c.lineTo(W - p, py); c.stroke();
    c.fillText(String(g * 25), 8, py + 4);
  }
  var n = months.length;
  var bw = (W - 2 * p) / n;
  months.forEach(function (m, i) {
    var x = p + i * bw;
    if (m.pct !== null) {
      var h = (H - 2 * p) * m.pct / 100;
      c.fillStyle = '#1e3a5f';
      c.fillRect(x + bw * 0.15, H - p - h, bw * 0.7, h);
    }
    c.fillStyle = '#789';
    c.fillText(m.month.slice(2), x + bw * 0.15, H - 12);
  });
})();
</script>
<?php endif; ?>
<?php if (array_sum(array_column($rows, 'file_count')) == 0): ?>
  <p class="note">В этом регионе пока нет обработанных файлов данных. Возможно, они появятся после очередной синхронизации.</p>
<?php endif; ?>
<?php endif; ?>
