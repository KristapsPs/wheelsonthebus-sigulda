<?php /** @var string $content @var string $title @var string $user @var string $csrf @var string $nav */ ?><!DOCTYPE html>
<html lang="lv">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $e($title) ?> - Siguldas transporta plānotājs</title>
<link rel="stylesheet" href="/assets/admin.css">
<?php if (!empty($leaflet)): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js" integrity="sha512-puJW3E/qXDqYp9IfhAI54BJEaWIfloJ7JWs7OeD5i6ruC9JZL1gERT1wjtwXFlh7CjE7ZJ+/vcRZRkIYIb6p4g==" crossorigin="anonymous" referrerpolicy="no-referrer" defer></script>
<?php endif; ?>
<script src="/assets/admin.js" defer></script>
</head>
<body data-csrf="<?= $e($csrf) ?>">
<header class="top">
  <a class="brand" href="/admin">Siguldas transporta plānotājs</a>
  <nav>
    <?php foreach (['/admin' => 'Maršruti', '/admin/stops' => 'Pieturas', '/admin/settings' => 'Iestatījumi un dati', '/admin/audit' => 'Izmaiņu žurnāls'] as $href => $label): ?>
      <a href="<?= $e($href) ?>"<?= $nav === $href ? ' aria-current="page"' : '' ?>><?= $e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <span class="user"><?= $e($user) ?> · <a href="/.auth/logout">Iziet</a></span>
</header>
<main>
<?php foreach ($flash ?? [] as $f): ?>
  <div class="notice <?= $e($f[0]) ?>" role="status"><?= $e($f[1]) ?></div>
<?php endforeach; ?>
<?= $content ?>
</main>
</body>
</html>
