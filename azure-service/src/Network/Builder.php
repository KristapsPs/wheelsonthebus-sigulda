<?php
declare(strict_types=1);

namespace SigTr\Network;

use SigTr\Db;
use SigTr\Geo;
use SigTr\Settings;

/**
 * Saliek API atbildi no: pēdējā GTFS momentuzņēmuma + plānotāja maršrutiem (skolēnu un ne-GTFS sabiedriskā transporta).
 * Pieturu klasterēšana tāda pati kā importētājā: vienāds normalizēts nosaukums un < 450 m = viena kartes pietura.
 * Rezultāts tiek validēts un saglabāts network_cache (viena rinda) ar ETag.
 */
final class Builder
{
    private const CLUSTER_M = 450;
    private array $clusters = [];

    public static function rebuild(): array
    {
        $b = new self();
        $payload = $b->build();
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $etag = hash('sha256', $json);
        Db::tx(static function () use ($json, $etag) {
            Db::exec('DELETE FROM network_cache WHERE id = 1');
            Db::exec('INSERT INTO network_cache (id, built_at, etag, payload) VALUES (1, ?, ?, ?)', [Db::now(), $etag, $json]);
        });
        return ['etag' => $etag, 'bytes' => strlen($json), 'public' => count($payload['public']), 'school' => count($payload['school']), 'stops' => count($payload['stops'])];
    }

    public function build(): array
    {
        $snap = Db::one('SELECT imported_at, source_sha256, payload FROM gtfs_snapshot ORDER BY id DESC LIMIT 1');
        $gtfs = $snap ? (json_decode((string) $snap['payload'], true) ?: []) : [];
        $today = date('Y-m-d');
        $manual = ['public' => [], 'school' => []];
        foreach (Planner::loadAll(true) as $r) {
            if ($r['valid_from'] && $r['valid_from'] > $today) {
                continue;
            }
            if ($r['valid_to'] && $r['valid_to'] < $today) {
                continue;
            }
            $manual[$r['kind']][] = Planner::toPayload($r);
        }
        // ATD datos dažām reisu grupām nav shape_id: tām izmanto saglabātu līniju (atslēga "numurs|virziena nosaukums").
        $over = json_decode(Db::setting('shape_overrides', '{}'), true) ?: [];
        // Klasterēšanas secība: GTFS → manuālie sabiedriskā transporta → skolēnu (kā tools/build_data.py).
        foreach ($gtfs as &$r) {
            foreach ($r['dirs'] as &$d) {
                $ok = $r['num'] . '|' . $d['name'];
                if (empty($d['shapes']) && isset($over[$ok]) && Geo::validPolyline((string) $over[$ok])) {
                    $d['shapes'] = [(string) $over[$ok]];
                    $d['shp'] = 'osrm';
                }
                $d['sid'] = $this->clusterList($d['stops'], $d['coords'], 'public');
            }
        }
        unset($r, $d);
        foreach (['public', 'school'] as $k) {
            foreach ($manual[$k] as &$r) {
                foreach ($r['dirs'] as &$d) {
                    $d['sid'] = $this->clusterList($d['stops'], $d['coords'], $k);
                }
            }
            unset($r, $d);
        }
        $order = Settings::routes();
        $public = array_merge($gtfs, $manual['public']);
        usort($public, static function ($a, $b) use ($order) {
            $ia = array_search($a['num'], $order, true);
            $ib = array_search($b['num'], $order, true);
            $ia = $ia === false ? 999 : $ia;
            $ib = $ib === false ? 999 : $ib;
            return $ia === $ib ? strcmp($a['num'], $b['num']) : $ia - $ib;
        });
        $stops = [];
        foreach ($this->clusters as $c) {
            $kinds = array_keys($c['kinds']);
            sort($kinds);
            $stops[] = ['id' => $c['id'], 'n' => $c['name'], 'la' => round($c['lat'], 5), 'lo' => round($c['lng'], 5), 'k' => implode('', array_map(static fn($x) => $x[0], $kinds))];
        }
        $payload = [
            'version' => 1,
            'generated' => date('c'),
            'public' => $public,
            'school' => $manual['school'],
            'stops' => $stops,
            'meta' => [
                'holidays' => Settings::holidays(),
                'gtfs' => $snap ? ['imported_at' => $snap['imported_at'], 'sha256' => $snap['source_sha256']] : null,
                'sources' => ['public' => 'ATD atvērtie dati (GTFS), data.gov.lv', 'school' => 'Siguldas novada pašvaldība, plānotājs'],
            ],
        ];
        self::validate($payload);
        return $payload;
    }

    /** Struktūras pārbaude - tā pati, ko pēc tam veic WordPress spraudnis un pārlūka kods. */
    public static function validate(array $p): void
    {
        foreach (['public', 'school', 'stops'] as $k) {
            if (!isset($p[$k]) || !is_array($p[$k])) {
                throw new \RuntimeException('Trūkst ' . $k . '.');
            }
        }
        foreach (array_merge($p['public'], $p['school']) as $r) {
            foreach ($r['dirs'] as $d) {
                $n = count($d['stops']);
                if (count($d['coords']) !== $n || count($d['sid']) !== $n) {
                    throw new \RuntimeException('Nesakrīt pieturu masīvu garumi maršrutā ' . $r['num'] . '.');
                }
                foreach ($d['trips'] as $t) {
                    if (count($t['t']) !== $n) {
                        throw new \RuntimeException('Nesakrīt reisa laiku skaits maršrutā ' . $r['num'] . '.');
                    }
                    foreach ($t['t'] as $v) {
                        if ($v !== null && !preg_match('/^([01]\d|2[0-9]):([0-5]\d|--)$/', $v)) {
                            throw new \RuntimeException('Nederīgs laiks maršrutā ' . $r['num'] . '.');
                        }
                    }
                }
                foreach ($d['shapes'] ?? [] as $s) {
                    if (!Geo::validPolyline($s)) {
                        throw new \RuntimeException('Nederīga ceļa līnija maršrutā ' . $r['num'] . '.');
                    }
                }
            }
        }
    }

    private function clusterList(array $names, array $coords, string $kind): array
    {
        $res = [];
        foreach ($names as $i => $n) {
            $c = $coords[$i] ?? null;
            $res[] = $c ? $this->cluster((string) $n, (float) $c[0], (float) $c[1], $kind) : null;
        }
        return $res;
    }

    private function cluster(string $name, float $lat, float $lng, string $kind): int
    {
        $k = self::norm($name);
        foreach ($this->clusters as &$c) {
            if ($c['k'] === $k && Geo::dist([$c['lat'], $c['lng']], [$lat, $lng]) < self::CLUSTER_M) {
                $c['pts'][] = [$lat, $lng];
                $c['kinds'][$kind] = true;
                $c['lat'] = array_sum(array_column($c['pts'], 0)) / count($c['pts']);
                $c['lng'] = array_sum(array_column($c['pts'], 1)) / count($c['pts']);
                return $c['id'];
            }
        }
        unset($c);
        $id = count($this->clusters);
        $this->clusters[] = ['id' => $id, 'k' => $k, 'name' => $name, 'lat' => $lat, 'lng' => $lng, 'pts' => [[$lat, $lng]], 'kinds' => [$kind => true]];
        return $id;
    }

    public static function norm(string $n): string
    {
        $n = trim((string) preg_replace('/\s*\(.*?\)/u', '', $n));
        $n = mb_strtolower($n, 'UTF-8');
        $n = str_replace('pagr.', 'pagrieziens', $n);
        return class_exists('Normalizer') ? (string) \Normalizer::normalize($n, \Normalizer::FORM_C) : $n;
    }
}
