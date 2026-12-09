<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($pageTitle ?? 'Данные станций MGR') ?></title>
<link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<header>
  <a class="brand" href="/">📡 Данные станций MGR</a>
  <?php if (!empty($breadcrumb)): ?>
  <nav class="breadcrumb">
    <a href="/">Регионы</a><?php foreach ($breadcrumb as $label => $url): ?> ›
    <?php if ($url): ?><a href="<?= htmlspecialchars($url) ?>"><?= htmlspecialchars($label) ?></a><?php else: ?><span><?= htmlspecialchars($label) ?></span><?php endif; ?><?php endforeach; ?>
  </nav>
  <?php endif; ?>
</header>
<main>
