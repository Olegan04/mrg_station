<h1>Регионы</h1>
<form class="search-form" method="get" action="/">
  <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="поиск станции по серийному номеру или региону">
  <button class="btn" type="submit">Найти</button>
  <?php if ($q !== ''): ?><a class="btn btn-ghost" href="/">сброс</a><?php endif; ?>
</form>
<?php if ($direct): ?>
  <p class="direct-hit">Точное совпадение: <a href="/station/<?= $direct ?>"><code><?= $direct ?></code></a></p>
<?php endif; ?>
<?php if (!$regions): ?>
  <p class="empty"><?php if ($q !== ''): ?>Ничего не найдено по запросу «<?= htmlspecialchars($q) ?>».<?php else: ?>Данных пока нет. Запустите синхронизацию: <code>php bin/sync.php</code><?php endif; ?></p>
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
