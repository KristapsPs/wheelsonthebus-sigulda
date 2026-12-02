<?php /** @var array $stops @var bool $missing */ ?>
<div class="head-row">
  <h1>Pieturas</h1>
  <div class="actions">
    <a class="btn" href="/admin/stops/missing.csv">Lejupielādēt pieturas bez koordinātām (CSV)</a>
    <form method="post" action="/admin/stops/import" enctype="multipart/form-data" class="inline">
      <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
      <label class="btn">Ielādēt aizpildītu CSV <input type="file" name="csv" accept=".csv,text/csv" class="js-autosubmit" hidden></label>
    </form>
  </div>
</div>
<p class="muted">Klikšķiniet uz kartes, lai iestatītu izvēlētās pieturas koordinātas, vai ievadiet tās laukos. Pieturas no ATD (GTFS) šeit netiek rādītas - tās pārvalda ATD.</p>
<div class="stops-layout">
  <div>
    <div class="filter-row">
      <input type="search" id="stop-filter" placeholder="Meklēt pieturu..." aria-label="Meklēt pieturu">
      <a class="btn<?= $missing ? ' primary' : '' ?>" href="/admin/stops<?= $missing ? '' : '?missing=1' ?>"><?= $missing ? 'Rādīt visas' : 'Tikai bez koordinātām' ?></a>
    </div>
    <table class="list" id="stop-table">
      <thead><tr><th>Nosaukums</th><th>Teritorija</th><th>Platums</th><th>Garums</th><th>Lieto</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($stops as $s): ?>
        <tr data-id="<?= (int) $s['id'] ?>" class="<?= $s['lat'] === null ? 'missing' : '' ?>">
          <td><input class="js-f" data-k="name" value="<?= $e($s['name']) ?>" maxlength="120" aria-label="Nosaukums"></td>
          <td><input class="js-f short" data-k="area" value="<?= $e($s['area']) ?>" maxlength="60" aria-label="Teritorija"></td>
          <td><input class="js-f short" data-k="lat" value="<?= $e($s['lat'] ?? '') ?>" inputmode="decimal" aria-label="Platums"></td>
          <td><input class="js-f short" data-k="lng" value="<?= $e($s['lng'] ?? '') ?>" inputmode="decimal" aria-label="Garums"></td>
          <td class="muted"><?= (int) $s['uses'] ?></td>
          <td><button type="button" class="btn small js-pick">Kartē</button> <button type="button" class="btn small primary js-save-stop">Saglabāt</button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <h2>Jauna pietura</h2>
    <form method="post" action="/admin/stops/save" class="grid">
      <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
      <label class="wide">Nosaukums <input name="name" required maxlength="120"></label>
      <label>Teritorija <input name="area" maxlength="60" list="areas"></label>
      <label>Platums <input name="lat" inputmode="decimal" placeholder="57.15351"></label>
      <label>Garums <input name="lng" inputmode="decimal" placeholder="24.85465"></label>
      <label class="wide">Piezīme <input name="note" maxlength="255"></label>
      <button class="btn primary" type="submit">Pievienot</button>
    </form>
  </div>
  <div class="map-col"><div id="stop-map" class="map" aria-label="Pieturu karte"></div><p class="muted small" id="map-hint">Izvēlieties pieturu tabulā (poga "Kartē"), tad klikšķiniet kartē.</p></div>
</div>
<script type="application/json" id="stops-data"><?= \SigTr\Admin\View::json(array_map(static fn($s) => ['id' => $s['id'], 'name' => $s['name'], 'lat' => $s['lat'], 'lng' => $s['lng']], $stops)) ?></script>
<datalist id="areas"><option>Allaži</option><option>Inčukalns</option><option>Krimulda</option><option>Lēdurga</option><option>Mālpils</option><option>Sigulda</option></datalist>
