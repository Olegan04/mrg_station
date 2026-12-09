<h1>Регионы</h1>
<?php if (!$regions): ?>
  <p class="empty">Данных пока нет. Запустите синхронизацию: <code>php bin/sync.php</code></p>
<?php else: ?>
<div class="cards">
  <?php foreach ($regions as $r): ?>
    <a class="card region-card" href="/region/<?= urlencode($r['code']) ?>">
      <div class="region-name"><?= htmlspecialchars($r['title']) ?></div>
      <div class="region-meta">
        <span>станций: <b><?= $r['stations'] ?></b></span>
        <?php if ($r['live']): ?><span class="live">● активных: <?= $r['live'] ?></span><?php endif; ?>
      </div>
      <?php if ($r['last_data_at']): ?>
        <div class="region-last">обновлялась <?= gmdate('d.m.Y H:i', $r['last_data_at']) ?> UTC</div>
      <?php endif; ?>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>
