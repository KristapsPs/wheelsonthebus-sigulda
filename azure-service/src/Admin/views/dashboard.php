<?php /** @var array $routes @var array $state @var int $missing @var array|null $cache */ ?>
<div class="head-row">
  <h1>Maršruti</h1>
  <a class="btn primary" href="/admin/routes/new">+ Jauns maršruts</a>
</div>
<div class="cards">
  <div class="card"><div class="k">Plānotāja maršruti</div><div class="v"><?= count($routes) ?></div></div>
  <div class="card<?= $missing ? ' warn' : '' ?>"><div class="k">Pieturas bez koordinātām</div><div class="v"><?= (int) $missing ?></div><?php if ($missing): ?><a href="/admin/stops?missing=1">Aizpildīt ›</a><?php endif; ?></div>
  <div class="card"><div class="k">Pēdējais GTFS imports</div><div class="v small"><?= $e($state['last_success'] ?? 'nav') ?></div><?php if (!empty($state['last_error'])): ?><div class="err small"><?= $e($state['last_error']) ?></div><?php endif; ?></div>
  <div class="card"><div class="k">API dati sagatavoti</div><div class="v small"><?= $e($cache['built_at'] ?? 'nav') ?></div></div>
</div>
<?php
$groups = [];
foreach ($routes as $r) {
    $groups[$r['kind'] === 'school' ? 'Skolēnu autobusi · ' . ($r['area'] ?: '-') : 'Sabiedriskais transports (ārpus GTFS)'][] = $r;
}
ksort($groups);
foreach ($groups as $g => $list): ?>
<section class="group">
  <h2><?= $e($g) ?></h2>
  <table class="list">
    <thead><tr><th>Nr.</th><th>Nosaukums</th><th>Virzieni / reisi</th><th>Bez koord.</th><th>Ceļa līnija</th><th>Statuss</th><th>Labots</th></tr></thead>
    <tbody>
    <?php foreach ($list as $r):
        $trips = 0; $miss = 0; $shape = 0;
        foreach ($r['dirs'] as $d) { $trips += count($d['trips']); $shape += $d['shape'] !== '' ? 1 : 0; foreach ($d['stops'] as $s) { $miss += $s['lat'] === null ? 1 : 0; } }
    ?>
      <tr>
        <td><a href="/admin/routes/<?= (int) $r['id'] ?>"><strong><?= $e($r['num']) ?></strong></a></td>
        <td><?= $e($r['name']) ?><?= $r['school'] ? '<div class="muted small">' . $e($r['school']) . '</div>' : '' ?></td>
        <td><?= count($r['dirs']) ?> / <?= $trips ?></td>
        <td><?= $miss ? '<span class="tag warn">' . $miss . '</span>' : '<span class="tag ok">0</span>' ?></td>
        <td><?= $shape === count($r['dirs']) ? '<span class="tag ok">ir</span>' : '<span class="tag warn">' . $shape . '/' . count($r['dirs']) . '</span>' ?></td>
        <td><?= $r['active'] ? '<span class="tag ok">aktīvs</span>' : '<span class="tag">izslēgts</span>' ?><?= $r['valid_to'] ? '<div class="muted small">līdz ' . $e($r['valid_to']) . '</div>' : '' ?></td>
        <td class="muted small"><?= $e($r['updated_at']) ?><br><?= $e($r['updated_by']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endforeach; ?>
<?php if (!$routes): ?><p>Maršrutu vēl nav. Sāciet ar "Jauns maršruts" vai importējiet esošos datus (bin/seed.php).</p><?php endif; ?>
