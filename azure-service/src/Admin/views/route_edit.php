<?php /** @var array $route @var array $stops @var array $errors @var array $warnings @var bool $maps */ ?>
<div class="head-row">
  <h1><?= $route['id'] ? 'Maršruts ' . $e($route['num']) : 'Jauns maršruts' ?></h1>
  <?php if ($route['id']): ?>
  <form method="post" action="/admin/routes/<?= (int) $route['id'] ?>/delete" class="inline js-confirm" data-confirm="Dzēst maršrutu <?= $e($route['num']) ?>? Tas pazudīs no publiskā saraksta nākamajā datu atjaunošanā.">
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <button class="btn danger" type="submit">Dzēst</button>
  </form>
  <?php endif; ?>
</div>
<?php if ($errors): ?><div class="notice error"><strong>Nav saglabāts:</strong><ul><?php foreach ($errors as $x): ?><li><?= $e($x) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if ($warnings): ?><div class="notice warn"><strong>Pārbaudiet:</strong><ul><?php foreach ($warnings as $x): ?><li><?= $e($x) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<form method="post" action="/admin/routes/save" id="route-form">
  <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
  <input type="hidden" name="id" value="<?= (int) $route['id'] ?>">
  <input type="hidden" name="payload" id="payload">
  <script type="application/json" id="route-data"><?= \SigTr\Admin\View::json($route) ?></script>
  <script type="application/json" id="stops-data"><?= \SigTr\Admin\View::json(array_map(static fn($s) => ['id' => $s['id'], 'name' => $s['name'], 'area' => $s['area'], 'lat' => $s['lat'], 'lng' => $s['lng']], $stops)) ?></script>

  <fieldset class="grid">
    <legend>Pamatdati</legend>
    <label>Veids <select name="kind" data-f="kind"><option value="school">Skolēnu autobuss</option><option value="public">Sabiedriskais transports (ārpus GTFS)</option></select></label>
    <label>Teritorija <input data-f="area" list="areas" maxlength="60" placeholder="Allaži"></label>
    <label>Nr. <input data-f="num" required maxlength="20" placeholder="1A"></label>
    <label class="wide">Nosaukums <input data-f="name" maxlength="200" placeholder="Tumšupe → Allažu pamatskola"></label>
    <label class="wide">Skola <input data-f="school" maxlength="120"></label>
    <label>Kategorija <select data-f="cat"><option value="school">Skolēnu</option><option value="city">Pilsētas</option><option value="parish">Pagasta</option><option value="regional">Reģionālais</option></select></label>
    <label>Spēkā no <input type="date" data-f="valid_from"></label>
    <label>Spēkā līdz <input type="date" data-f="valid_to"></label>
    <label>Kārtība <input type="number" data-f="sort" min="0" max="9999"></label>
    <label class="wide">PDF saite <input type="url" data-f="pdf" maxlength="500" placeholder="https://sigulda.lv/media/uploads/...pdf"></label>
    <label class="wide">Piezīme <input data-f="note" maxlength="400"></label>
    <label>Avots <input data-f="src" maxlength="60" placeholder="Pašvaldība"></label>
    <label class="check"><input type="checkbox" data-f="active"> Aktīvs (rādīt sarakstā)</label>
  </fieldset>
  <datalist id="areas"><option>Allaži</option><option>Inčukalns</option><option>Krimulda</option><option>Lēdurga</option><option>Mālpils</option><option>Sigulda</option><option>More</option></datalist>

  <section class="dirs">
    <div class="head-row"><h2>Virzieni</h2><button type="button" class="btn" id="add-dir">+ Virziens</button></div>
    <div class="tabs" id="dir-tabs" role="tablist"></div>
    <div id="dir-panel"></div>
  </section>

  <div class="sticky-save">
    <span class="muted small">Pēc saglabāšanas publiskie dati tiek pārbūvēti automātiski; WordPress tos ielasa nākamajā ikdienas sinhronizācijā (vai uzreiz ar pogu spraudņa iestatījumos).</span>
    <button class="btn primary" type="submit">Saglabāt</button>
  </div>
</form>
<template id="tpl-maps"><?= $maps ? '1' : '' ?></template>
