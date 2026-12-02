<?php
declare(strict_types=1);

namespace SigTr\Http;

use SigTr\Db;
use SigTr\Geo;

/**
 * Lasīšanas API (/api/v1). Visi dati nāk no network_cache (iepriekš sagatavota atbilde) - pieprasījums
 * neveic aprēķinus datubāzē un nepieņem brīvu tekstu, tikai stingri pārbaudītus parametrus.
 */
final class Api
{
    public static function handle(string $method, string $path, array $query, array $server): void
    {
        if ($method !== 'GET' && $method !== 'HEAD') {
            Response::error(405, 'Atļauts tikai GET.');
            return;
        }
        if (!Auth::apiKeyValid($server)) {
            Response::error(401, 'Nederīga vai trūkstoša X-Api-Key galvene.');
            return;
        }
        $row = Db::one('SELECT built_at, etag, payload FROM network_cache WHERE id = 1');
        if (!$row) {
            Response::error(503, 'Dati vēl nav sagatavoti.');
            return;
        }
        $etag = '"' . $row['etag'] . '"';
        $cache = ['ETag: ' . $etag, 'Cache-Control: private, max-age=300', 'Last-Modified: ' . gmdate('D, d M Y H:i:s', strtotime($row['built_at'])) . ' GMT'];

        if ($path === '/api/v1/network') {
            $inm = (string) ($server['HTTP_IF_NONE_MATCH'] ?? '');
            if ($inm !== '' && trim($inm) === $etag) {
                Response::json('', 304, $cache);
                return;
            }
            Response::json((string) $row['payload'], 200, $cache);
            return;
        }
        $p = json_decode((string) $row['payload'], true);

        switch (true) {
            case $path === '/api/v1/meta':
                Response::json([
                    'generated' => $p['generated'], 'etag' => $row['etag'], 'version' => $p['version'],
                    'counts' => ['public' => count($p['public']), 'school' => count($p['school']), 'stops' => count($p['stops'])],
                    'meta' => $p['meta'],
                ], 200, $cache);
                return;

            case $path === '/api/v1/routes':
                $kind = (string) ($query['kind'] ?? '');
                if ($kind !== '' && !in_array($kind, ['public', 'school'], true)) {
                    Response::error(400, 'kind: public vai school.');
                    return;
                }
                $out = [];
                foreach (['public', 'school'] as $k) {
                    if ($kind !== '' && $kind !== $k) {
                        continue;
                    }
                    foreach ($p[$k] as $r) {
                        $out[] = ['id' => $r['id'], 'num' => $r['num'], 'name' => $r['name'], 'kind' => $r['kind'], 'cat' => $r['cat'], 'area' => $r['area'] ?? '',
                            'dirs' => array_map(static fn($d) => ['name' => $d['name'], 'stops' => count($d['stops']), 'trips' => count($d['trips'])], $r['dirs'])];
                    }
                }
                Response::json(['routes' => $out], 200, $cache);
                return;

            case (bool) preg_match('#^/api/v1/routes/([^/]{1,180})$#', $path, $m):
                $id = rawurldecode($m[1]);
                foreach (array_merge($p['public'], $p['school']) as $r) {
                    if ($r['id'] === $id) {
                        Response::json($r, 200, $cache);
                        return;
                    }
                }
                Response::error(404, 'Maršruts nav atrasts.');
                return;

            case $path === '/api/v1/stops':
                Response::json(['stops' => $p['stops']], 200, $cache);
                return;

            case $path === '/api/v1/stops/nearest':
                $lat = filter_var($query['lat'] ?? null, FILTER_VALIDATE_FLOAT);
                $lng = filter_var($query['lng'] ?? null, FILTER_VALIDATE_FLOAT);
                $limit = filter_var($query['limit'] ?? 5, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
                $kind = (string) ($query['kind'] ?? '');
                if ($lat === false || $lng === false || abs($lat) > 90 || abs($lng) > 180 || $limit === false || !in_array($kind, ['', 'public', 'school'], true)) {
                    Response::error(400, 'Parametri: lat, lng (skaitļi), limit 1-20, kind public|school.');
                    return;
                }
                $res = [];
                foreach ($p['stops'] as $s) {
                    if ($kind !== '' && strpos($s['k'], $kind[0]) === false) {
                        continue;
                    }
                    $res[] = ['stop' => $s, 'distance_m' => (int) round(Geo::dist([$lat, $lng], [$s['la'], $s['lo']]))];
                }
                usort($res, static fn($a, $b) => $a['distance_m'] - $b['distance_m']);
                // Atrašanās vieta netiek žurnālēta un netiek saglabāta.
                Response::json(['stops' => array_slice($res, 0, $limit)], 200, ['Cache-Control: no-store']);
                return;

            case $path === '/api/v1/departures':
                self::departures($p, $query);
                return;
        }
        Response::error(404, 'Nezināms galapunkts.');
    }

    /** Atiešanas laiki pieturā konkrētā datumā (dienas veids no datuma un skolēnu brīvdienām). */
    private static function departures(array $p, array $q): void
    {
        $sid = filter_var($q['stop'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000]]);
        $date = (string) ($q['date'] ?? date('Y-m-d'));
        $from = (string) ($q['from'] ?? '00:00');
        $limit = filter_var($q['limit'] ?? 20, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($sid === false || !\SigTr\Settings::validDate($date) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $from) || $limit === false) {
            Response::error(400, 'Parametri: stop (ID), date GGGG-MM-DD, from HH:MM, limit 1-100.');
            return;
        }
        $dow = (int) date('N', (int) strtotime($date));
        $hol = false;
        foreach ($p['meta']['holidays'] ?? [] as $h) {
            if ($date >= $h[0] && $date <= $h[1]) {
                $hol = true;
            }
        }
        $out = [];
        foreach (array_merge($p['public'], $p['school']) as $r) {
            foreach ($r['dirs'] as $di => $d) {
                foreach ($d['sid'] as $i => $x) {
                    if ($x !== $sid || $i === count($d['sid']) - 1) {
                        continue;
                    }
                    foreach ($d['trips'] as $t) {
                        $v = $t['t'][$i] ?? null;
                        if (!$v || strpos($t['m'], (string) $dow) === false || ($t['d'] === 'S' && ($hol || $dow > 5)) || ($t['d'] === 'H' && !$hol)) {
                            continue;
                        }
                        if (($t['from'] ?? '') !== '' && str_replace('-', '', $date) < $t['from']) {
                            continue;
                        }
                        if (strcmp(substr($v, 0, 2) . ':' . (str_ends_with($v, '--') ? '00' : substr($v, 3, 2)), $from) < 0) {
                            continue;
                        }
                        $out[] = ['time' => $v, 'approx' => str_ends_with($v, '--'), 'route' => $r['id'], 'num' => $r['num'], 'kind' => $r['kind'], 'dir' => $di, 'towards' => end($d['stops'])];
                    }
                }
            }
        }
        usort($out, static fn($a, $b) => strcmp($a['time'], $b['time']));
        Response::json(['stop' => $sid, 'date' => $date, 'day_type' => $dow > 5 ? 'weekend' : ($hol ? 'holiday' : 'weekday'), 'departures' => array_slice($out, 0, $limit)], 200, ['Cache-Control: private, max-age=60']);
    }
}
