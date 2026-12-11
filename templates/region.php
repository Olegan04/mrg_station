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
      <?php if ($r['first_data_at']): ?>
        <a class="btn btn-sm" href="/station/<?= $r['serial'] ?>/export">⬇ Скачать CSV (всё)</a>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
<?php if (array_sum(array_column($rows, 'file_count')) == 0): ?>
  <p class="note">В этом регионе нет обработанных файлов данных: станции старого парка могли записывать данные в формате .gr1, который пока не поддерживается.</p>
<?php endif; ?>
<?php endif; ?>
