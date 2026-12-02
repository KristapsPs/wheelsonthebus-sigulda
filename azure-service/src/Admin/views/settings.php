<?php /** @var string $routes @var string $holidays @var array $state @var array|null $cache @var string $apiBase */ ?>
<h1>Iestatījumi un dati</h1>
<form method="post" action="/admin/settings" class="grid">
  <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
  <label class="wide">ATD GTFS maršrutu numuri (secībā, kā rādīt) <input name="gtfs_routes" value="<?= $e($routes) ?>"></label>
  <label class="wide">Skolēnu brīvdienas (katrā rindā GGGG-MM-DD - GGGG-MM-DD)
    <textarea name="school_holidays" rows="6" placeholder="2026-12-22 - 2027-01-03"><?= $e($holidays) ?></textarea>
  </label>
  <p class="muted small wide">Brīvdienas nosaka, kuri reisi ir "tikai skolas dienās" vai "tikai brīvdienās", un publiskajā lapā ļauj automātiski noteikt šodienas dienas veidu.</p>
  <button class="btn primary" type="submit">Saglabāt iestatījumus</button>
</form>

<h2>Datu atjaunošana</h2>
<div class="cards">
  <div class="card"><div class="k">GTFS pēdējais veiksmīgais</div><div class="v small"><?= $e($state['last_success'] ?? 'nav') ?></div>
    <?php if (!empty($state['stats'])): ?><div class="muted small"><?= (int) $state['stats']['routes'] ?> maršruti, <?= (int) $state['stats']['trips'] ?> reisi, ceļa līnijas <?= (int) $state['stats']['dirs_with_shape'] ?>/<?= (int) $state['stats']['dirs'] ?></div><?php endif; ?>
    <?php if (!empty($state['last_error'])): ?><div class="err small"><?= $e($state['last_error']) ?></div><?php endif; ?></div>
  <div class="card"><div class="k">API dati (ETag)</div><div class="v small"><?= $e(substr((string) ($cache['etag'] ?? ''), 0, 12) ?: 'nav') ?></div><div class="muted small"><?= $e($cache['built_at'] ?? '') ?></div></div>
</div>
<div class="actions">
  <form method="post" action="/admin/import-gtfs" class="inline"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><button class="btn" type="submit">Importēt ATD GTFS tagad</button></form>
  <form method="post" action="/admin/rebuild" class="inline"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><button class="btn" type="submit">Pārbūvēt API datus</button></form>
</div>
<p class="muted small">Automātiski: GTFS imports katru dienu 03:10 (WebJob), WordPress sinhronizācija 03:40.</p>
