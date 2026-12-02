<?php
/**
 * Vienreizēja sākotnējo datu ielāde no esošā prototipa (db/seed/initial-network.json):
 * skolēnu maršruti (no sigulda.lv PDF) un sabiedriskā transporta maršruti ārpus GTFS (3117, 5624) → plānotāja tabulas.
 * GTFS maršruti netiek ielādēti šeit - tos ielādē bin/import-gtfs.php.
 * Lietošana: php bin/seed.php [--force]
 */
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
if (PHP_SAPI !== 'cli') { exit(1); }

use SigTr\Db;
use SigTr\Geo;
use SigTr\Network\Builder;
use SigTr\Network\Planner;

Db::migrate();
if (Db::one('SELECT id FROM route LIMIT 1') && !in_array('--force', $argv, true)) {
    fwrite(STDERR, "Plānotājā jau ir maršruti. Izmantojiet --force, lai ielādētu vēlreiz (esošie ar tādu pašu kodu tiks pārrakstīti).\n");
    exit(1);
}
$seed = json_decode((string) file_get_contents(dirname(__DIR__) . '/db/seed/initial-network.json'), true);
$meta = json_decode((string) file_get_contents(dirname(__DIR__) . '/db/seed/route-meta.json'), true);
Db::setSetting('route_meta', json_encode($meta['routes'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
if (Db::setting('gtfs_routes') === '') {
    Db::setSetting('gtfs_routes', \SigTr\Settings::DEFAULT_ROUTES);
}

$user = 'seed';
$stopId = static function (string $name, string $area, ?array $c) use ($user): int {
    $key = Builder::norm($name);
    foreach (Db::all('SELECT id, name, lat, lng FROM stop WHERE area = ?', [$area]) as $s) {
        if (Builder::norm($s['name']) !== $key) {
            continue;
        }
        if ($c === null && $s['lat'] === null) {
            return (int) $s['id'];
        }
        if ($c !== null && $s['lat'] !== null && Geo::dist($c, [(float) $s['lat'], (float) $s['lng']]) < 30) {
            return (int) $s['id'];
        }
    }
    return Db::insert('INSERT INTO stop (name, area, lat, lng, note, updated_at, updated_by) VALUES (?,?,?,?,?,?,?)', [$name, $area, $c[0] ?? null, $c[1] ?? null, '', Db::now(), $user]);
};

// Ceļa līnijas GTFS virzieniem, kuriem ATD datos nav shape_id (maršrutētas pa OSM ceļiem prototipā).
$over = [];
foreach ($seed['public'] as $r) {
    if (($r['src'] ?? '') !== 'ATD GTFS') {
        continue;
    }
    foreach ($r['dirs'] as $d) {
        if (($d['shp'] ?? '') === 'osrm' && !empty($d['shapes'][0])) {
            $over[$r['num'] . '|' . $d['name']] = $d['shapes'][0];
        }
    }
}
Db::setSetting('shape_overrides', json_encode($over));
echo count($over) . " GTFS virzieniem saglabātas aizvietotājlīnijas.\n";

$n = 0;
foreach (['public', 'school'] as $kind) {
    foreach ($seed[$kind] as $sort => $r) {
        if ($kind === 'public' && ($r['src'] ?? '') === 'ATD GTFS') {
            continue;
        }
        $area = $kind === 'school' ? (string) ($r['area'] ?? '') : 'Sigulda';
        $in = [
            'code' => $r['id'], 'kind' => $kind, 'area' => $kind === 'school' ? $area : '', 'num' => $r['num'], 'name' => $r['name'], 'school' => $r['school'] ?? '',
            'cat' => $r['cat'], 'pdf' => $r['pdf'] ?? '', 'src' => $r['src'] ?? '', 'note' => $r['note'] ?? '', 'active' => 1, 'sort' => $sort, 'dirs' => [],
        ];
        foreach ($r['dirs'] as $d) {
            $ids = [];
            foreach ($d['stops'] as $i => $name) {
                $ids[] = $stopId($name, $area, $d['coords'][$i] ?? null);
            }
            $in['dirs'][] = [
                'name' => $d['name'], 'stops' => $ids, 'shape' => $d['shapes'][0] ?? '', 'shape_src' => isset($d['shapes'][0]) ? ($d['shp'] ?? 'osrm') : '',
                'trips' => array_map(static fn($t) => ['days' => $t['d'], 'mask' => $t['m'], 'label' => $t['lbl'] ?? '', 'times' => $t['t']], $d['trips']),
            ];
        }
        $existing = Db::one('SELECT id FROM route WHERE code = ?', [$r['id']]);
        $res = Planner::save($existing ? (int) $existing['id'] : null, $in, $user);
        if ($res['errors']) {
            fwrite(STDERR, $r['id'] . ': ' . implode('; ', $res['errors']) . "\n");
            continue;
        }
        foreach ($res['warnings'] as $w) {
            echo '  ! ' . $r['id'] . ': ' . $w . "\n";
        }
        $n++;
    }
}
$miss = Db::one('SELECT COUNT(*) AS n FROM stop WHERE lat IS NULL')['n'];
echo "Ielādēti $n maršruti, " . Db::one('SELECT COUNT(*) AS n FROM stop')['n'] . " pieturas ($miss bez koordinātām).\n";
// Ja GTFS vēl nav importēts, API dati tiks pārbūvēti pēc importa; ja ir - pārbūvē tūlīt.
if (Db::one('SELECT id FROM gtfs_snapshot LIMIT 1')) {
    print_r(Builder::rebuild());
}
