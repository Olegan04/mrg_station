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
