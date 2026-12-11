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
  <h2>Выгрузка CSV</h2>
  <form class="export" method="get" action="/station/<?= $station['serial'] ?>/export">
    <label>с <input type="date" name="from" value="<?= $from ? gmdate('Y-m-d', $from) : '' ?>"></label>
    <label>время <input type="time" name="from_time" value=""></label>
    <label>по <input type="date" name="to" value="<?= $to ? gmdate('Y-m-d', $to) : '' ?>"></label>
    <label>время <input type="time" name="to_time" value=""></label>
    <button class="btn" type="submit">⬇ Скачать CSV</button>
    <a class="btn btn-ghost btn-sm" href="/station/<?= $station['serial'] ?>/export">все данные</a>
    <p class="hint">Время указывать не обязательно: без него «с» — начало дня (00:00), «по» — конец дня (23:59:59). Можно задать только дату, только время или оба поля. Примеры: один день с 07:00 до 12:00; с 12:00 одного дня по 16:00 другого. Время UTC. Формат: <code>datetime_utc;ch1;ch2</code>, разделитель «;», UTF-8 (BOM для Excel).</p>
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
        (<?= array_sum(array_column($gaps, 'missing_points')) ?> точек)<?php endif; ?>
    </p>
    <?php if ($gaps): ?>
      <details class="params-section">
        <summary>Пропуски (шаг 10 с)</summary>
        <table>
          <tr><th>С (UTC)</th><th>По (UTC)</th><th>Точек нет</th></tr>
          <?php foreach ($gaps as $g): ?>
            <tr><td><?= gmdate('d.m.Y H:i', $g['from']) ?></td><td><?= gmdate('d.m.Y H:i', $g['to']) ?></td><td><?= $g['missing_points'] ?></td></tr>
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
