<?php
declare(strict_types=1);

namespace SigTr\Network;

use SigTr\Db;
use SigTr\Geo;

/**
 * Skolēnu (un ne-GTFS sabiedriskā transporta) maršrutu plānotāja datu slānis.
 * Visa ievade tiek validēta šeit - neatkarīgi no tā, ko pārbauda pārlūks.
 */
final class Planner
{
    public const KINDS = ['school', 'public'];
    public const CATS = ['school', 'city', 'parish', 'regional'];
    public const DAYS = ['X', 'S', 'H'];
    private const TIME_RE = '/^([01]\d|2[0-3]):([0-5]\d|--)$/';

    /* ------------------------------ lasīšana ------------------------------ */

    /** Visi maršruti ar virzieniem, pieturām un reisiem. */
    public static function loadAll(bool $activeOnly = false): array
    {
        $routes = Db::all('SELECT * FROM route WHERE deleted_at IS NULL' . ($activeOnly ? ' AND active = 1' : '') . ' ORDER BY kind, area, sort, num');
        return array_map([self::class, 'hydrate'], $routes);
    }

    public static function load(int $id): ?array
    {
        $r = Db::one('SELECT * FROM route WHERE id = ? AND deleted_at IS NULL', [$id]);
        return $r ? self::hydrate($r) : null;
    }

    private static function hydrate(array $r): array
    {
        $r['id'] = (int) $r['id'];
        $r['active'] = (int) $r['active'];
        $r['sort'] = (int) $r['sort'];
        $r['dirs'] = [];
        foreach (Db::all('SELECT * FROM route_dir WHERE route_id = ? ORDER BY pos', [$r['id']]) as $d) {
            $stops = Db::all('SELECT s.id, s.name, s.lat, s.lng FROM dir_stop ds JOIN stop s ON s.id = ds.stop_id WHERE ds.dir_id = ? ORDER BY ds.seq', [$d['id']]);
            $trips = [];
            foreach (Db::all('SELECT days, mask, label, times FROM trip WHERE dir_id = ? ORDER BY pos', [$d['id']]) as $t) {
                $trips[] = ['days' => $t['days'], 'mask' => $t['mask'], 'label' => $t['label'], 'times' => json_decode((string) $t['times'], true) ?: []];
            }
            $r['dirs'][] = [
                'name' => $d['name'],
                'shape' => (string) ($d['shape'] ?? ''),
                'shape_src' => $d['shape_src'],
                'stops' => array_map(static fn($s) => ['id' => (int) $s['id'], 'name' => $s['name'], 'lat' => $s['lat'] === null ? null : (float) $s['lat'], 'lng' => $s['lng'] === null ? null : (float) $s['lng']], $stops),
                'trips' => $trips,
            ];
        }
        return $r;
    }

    /** Pārveido API formātā (tas pats, ko lieto pārlūka modulis). */
    public static function toPayload(array $r): array
    {
        $dirs = [];
        foreach ($r['dirs'] as $d) {
            $names = array_column($d['stops'], 'name');
            $coords = array_map(static fn($s) => $s['lat'] === null ? null : [round((float) $s['lat'], 5), round((float) $s['lng'], 5)], $d['stops']);
            $trips = [];
            foreach ($d['trips'] as $t) {
                $times = array_map(static fn($v) => $v === '' ? null : $v, $t['times']);
                $trips[] = ['d' => $t['days'], 'm' => $t['mask'], 'lbl' => $t['label'], 't' => $times, 'p' => in_array(null, $times, true)];
            }
            usort($trips, static fn($a, $b) => strcmp(self::firstTime($a['t']), self::firstTime($b['t'])));
            $o = ['name' => $d['name'], 'stops' => $names, 'coords' => $coords, 'trips' => $trips];
            if ($d['shape'] !== '') {
                $o['shapes'] = [$d['shape']];
                $o['shp'] = $d['shape_src'] ?: 'manual';
            }
            $dirs[] = $o;
        }
        $out = ['id' => $r['code'], 'num' => $r['num'], 'name' => $r['name'], 'cat' => $r['cat'], 'kind' => $r['kind'], 'pdf' => $r['pdf'], 'src' => $r['src'], 'note' => $r['note'], 'dirs' => $dirs];
        if ($r['kind'] === 'school') {
            $out['area'] = $r['area'];
            $out['school'] = $r['school'];
        }
        return $out;
    }

    private static function firstTime(array $t): string
    {
        foreach ($t as $v) {
            if ($v) {
                return $v;
            }
        }
        return '99:99';
    }

    /* ------------------------------ validācija ------------------------------ */

    /**
     * Pārbauda un normalizē plānotāja ievadi.
     * @return array{0:array,1:string[],2:string[]} [normalizēti dati, kļūdas, brīdinājumi]
     */
    public static function validate(array $in): array
    {
        $e = [];
        $w = [];
        $s = static fn($k, $max) => mb_substr(trim((string) ($in[$k] ?? '')), 0, $max);
        $r = [
            'kind' => in_array($in['kind'] ?? '', self::KINDS, true) ? $in['kind'] : 'school',
            'area' => $s('area', 60), 'num' => $s('num', 20), 'name' => $s('name', 200), 'school' => $s('school', 120),
            'pdf' => $s('pdf', 500), 'src' => $s('src', 60), 'note' => $s('note', 400),
            'active' => empty($in['active']) ? 0 : 1, 'sort' => max(0, min(9999, (int) ($in['sort'] ?? 0))),
            'valid_from' => $s('valid_from', 10) ?: null, 'valid_to' => $s('valid_to', 10) ?: null,
        ];
        $r['cat'] = in_array($in['cat'] ?? '', self::CATS, true) ? $in['cat'] : ($r['kind'] === 'school' ? 'school' : 'parish');
        if ($r['num'] === '' || !preg_match('/^[\p{L}\p{N} ._()\/-]{1,20}$/u', $r['num'])) {
            $e[] = 'Maršruta numurs ir obligāts (burti, cipari, atstarpe, . _ ( ) / -).';
        }
        if ($r['kind'] === 'school' && $r['area'] === '') {
            $e[] = 'Skolēnu maršrutam jānorāda teritorija (piem., Allaži).';
        }
        if ($r['pdf'] !== '' && !preg_match('#^https://[^\s"\'<>]+$#', $r['pdf'])) {
            $e[] = 'PDF saitei jābūt https adresei.';
        }
        foreach (['valid_from', 'valid_to'] as $k) {
            if ($r[$k] !== null && !\SigTr\Settings::validDate($r[$k])) {
                $e[] = 'Datums "' . $k . '" nav formātā GGGG-MM-DD.';
            }
        }
        if ($r['valid_from'] && $r['valid_to'] && $r['valid_from'] > $r['valid_to']) {
            $e[] = 'Spēkā no datums ir pēc spēkā līdz datuma.';
        }
        $code = $s('code', 60);
        if ($code === '') {
            $code = $r['kind'] === 'school' ? 'S-' . $r['area'] . '-' . $r['num'] : $r['num'];
        }
        if (!preg_match('/^[\p{L}\p{N} ._()-]{1,60}$/u', $code)) {
            $e[] = 'Kods drīkst saturēt tikai burtus, ciparus, atstarpes un . _ ( ) -';
        }
        $r['code'] = $code;

        $dirs = is_array($in['dirs'] ?? null) ? array_slice($in['dirs'], 0, 6) : [];
        if (!$dirs) {
            $e[] = 'Maršrutam vajadzīgs vismaz viens virziens.';
        }
        $known = [];
        foreach (Db::all('SELECT id, name FROM stop') as $row) {
            $known[(int) $row['id']] = $row['name'];
        }
        $r['dirs'] = [];
        foreach ($dirs as $di => $d) {
            $label = 'Virziens ' . ($di + 1);
            $ids = array_values(array_map('intval', is_array($d['stops'] ?? null) ? array_slice($d['stops'], 0, 80) : []));
            if (count($ids) < 2) {
                $e[] = $label . ': vajadzīgas vismaz 2 pieturas.';
            }
            foreach ($ids as $id) {
                if (!isset($known[$id])) {
                    $e[] = $label . ': nezināma pietura #' . $id . '.';
                }
            }
            $n = count($ids);
            $name = mb_substr(trim((string) ($d['name'] ?? '')), 0, 200);
            if ($name === '' && $n >= 2 && isset($known[$ids[0]], $known[$ids[$n - 1]])) {
                $name = $known[$ids[0]] . ' → ' . $known[$ids[$n - 1]];
            }
            $shape = trim((string) ($d['shape'] ?? ''));
            if ($shape !== '' && !Geo::validPolyline($shape)) {
                $e[] = $label . ': ceļa līnija nav derīga (Google polyline).';
                $shape = '';
            }
            $src = in_array($d['shape_src'] ?? '', ['azuremaps', 'osrm', 'manual', 'gtfs'], true) ? $d['shape_src'] : ($shape !== '' ? 'manual' : '');
            $trips = [];
            foreach (is_array($d['trips'] ?? null) ? array_slice($d['trips'], 0, 200) : [] as $ti => $t) {
                $tl = $label . ', reiss ' . ($ti + 1);
                $days = in_array($t['days'] ?? '', self::DAYS, true) ? $t['days'] : 'S';
                $digits = array_unique(preg_split('//', (string) preg_replace('/[^1-7]/', '', (string) ($t['mask'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: []);
                sort($digits);
                $mask = implode('', $digits);
                if ($mask === '') {
                    $e[] = $tl . ': atzīmējiet vismaz vienu nedēļas dienu.';
                }
                $times = is_array($t['times'] ?? null) ? array_values($t['times']) : [];
                $times = array_slice(array_pad($times, $n, null), 0, $n);
                $clean = [];
                $count = 0;
                $prev = -1;
                foreach ($times as $si => $v) {
                    $v = $v === null ? '' : trim((string) $v);
                    if (preg_match('/^(\d{1,2})[:.](\d{2})$/', $v, $m)) {
                        $v = sprintf('%02d:%s', (int) $m[1], $m[2]);
                    }
                    if ($v === '') {
                        $clean[] = null;
                        continue;
                    }
                    if (!preg_match(self::TIME_RE, $v)) {
                        $e[] = $tl . ': nederīgs laiks "' . mb_substr($v, 0, 10) . '" (formāts HH:MM vai HH:-- aptuvenam laikam).';
                        $clean[] = null;
                        continue;
                    }
                    $min = (int) substr($v, 0, 2) * 60 + (str_ends_with($v, '--') ? 0 : (int) substr($v, 3, 2));
                    if ($min < $prev && !str_ends_with($v, '--')) {
                        $w[] = $tl . ': laiks ' . $v . ' pieturā "' . ($known[$ids[$si]] ?? '?') . '" ir agrāks par iepriekšējo. Pārbaudiet secību.';
                    }
                    $prev = max($prev, $min);
                    $clean[] = $v;
                    $count++;
                }
                if ($count < 1) {
                    $e[] = $tl . ': ievadiet vismaz vienu laiku.';
                }
                $trips[] = ['days' => $days, 'mask' => $mask, 'label' => mb_substr(trim((string) ($t['label'] ?? '')), 0, 30), 'times' => $clean];
            }
            if (!$trips) {
                $e[] = $label . ': vajadzīgs vismaz viens reiss.';
            }
            $r['dirs'][] = ['name' => $name, 'stops' => $ids, 'shape' => $shape, 'shape_src' => $shape === '' ? '' : $src, 'trips' => $trips];
        }
        return [$r, array_values(array_unique($e)), array_values(array_unique($w))];
    }

    /* ------------------------------ rakstīšana ------------------------------ */

    /** @return array{id:?int,errors:string[],warnings:string[]} */
    public static function save(?int $id, array $in, string $user): array
    {
        [$r, $err, $warn] = self::validate($in);
        $dup = Db::one('SELECT id FROM route WHERE code = ?' . ($id ? ' AND id <> ?' : ''), $id ? [$r['code'], $id] : [$r['code']]);
        if ($dup) {
            $err[] = 'Maršruts ar kodu "' . $r['code'] . '" jau eksistē.';
        }
        if ($id && !Db::one('SELECT id FROM route WHERE id = ? AND deleted_at IS NULL', [$id])) {
            $err[] = 'Maršruts nav atrasts.';
        }
        if ($err) {
            return ['id' => $id, 'errors' => $err, 'warnings' => $warn];
        }
        $id = Db::tx(static function () use ($id, $r, $user) {
            $f = [$r['code'], $r['kind'], $r['area'], $r['num'], $r['name'], $r['school'], $r['cat'], $r['pdf'], $r['src'], $r['note'], $r['active'], $r['valid_from'], $r['valid_to'], $r['sort'], Db::now(), $user];
            if ($id) {
                Db::exec('UPDATE route SET code=?, kind=?, area=?, num=?, name=?, school=?, cat=?, pdf=?, src=?, note=?, active=?, valid_from=?, valid_to=?, sort=?, updated_at=?, updated_by=? WHERE id=?', array_merge($f, [$id]));
                Db::exec('DELETE FROM route_dir WHERE route_id = ?', [$id]);
            } else {
                $id = Db::insert('INSERT INTO route (code, kind, area, num, name, school, cat, pdf, src, note, active, valid_from, valid_to, sort, updated_at, updated_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', $f);
            }
            foreach ($r['dirs'] as $pos => $d) {
                $did = Db::insert('INSERT INTO route_dir (route_id, pos, name, shape, shape_src) VALUES (?,?,?,?,?)', [$id, $pos, $d['name'], $d['shape'] === '' ? null : $d['shape'], $d['shape_src']]);
                foreach ($d['stops'] as $seq => $sid) {
                    Db::exec('INSERT INTO dir_stop (dir_id, seq, stop_id) VALUES (?,?,?)', [$did, $seq, $sid]);
                }
                foreach ($d['trips'] as $tp => $t) {
                    Db::exec('INSERT INTO trip (dir_id, pos, days, mask, label, partial, times) VALUES (?,?,?,?,?,?,?)', [$did, $tp, $t['days'], $t['mask'], $t['label'], in_array(null, $t['times'], true) ? 1 : 0, json_encode($t['times'])]);
                }
            }
            Db::audit($user, 'save', 'route', $r['code'], ['dirs' => count($r['dirs']), 'trips' => array_sum(array_map(static fn($d) => count($d['trips']), $r['dirs']))]);
            return $id;
        });
        return ['id' => (int) $id, 'errors' => [], 'warnings' => $warn];
    }

    public static function delete(int $id, string $user): bool
    {
        $r = Db::one('SELECT code FROM route WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$r) {
            return false;
        }
        // Mīkstā dzēšana: dati paliek atjaunošanai un auditam; kods tiek atbrīvots.
        Db::exec('UPDATE route SET deleted_at = ?, active = 0, code = ? WHERE id = ?', [Db::now(), mb_substr($r['code'] . ' (dzēsts ' . $id . ')', 0, 60), $id]);
        Db::audit($user, 'delete', 'route', $r['code']);
        return true;
    }

    /* ------------------------------ pieturas ------------------------------ */

    public static function stops(bool $missingOnly = false): array
    {
        $rows = Db::all('SELECT s.*, (SELECT COUNT(*) FROM dir_stop ds JOIN route_dir d ON d.id = ds.dir_id JOIN route r ON r.id = d.route_id WHERE ds.stop_id = s.id AND r.deleted_at IS NULL) AS uses FROM stop s'
            . ($missingOnly ? ' WHERE s.lat IS NULL OR s.lng IS NULL' : '') . ' ORDER BY s.area, s.name');
        foreach ($rows as &$s) {
            $s['id'] = (int) $s['id'];
            $s['uses'] = (int) $s['uses'];
            $s['lat'] = $s['lat'] === null ? null : (float) $s['lat'];
            $s['lng'] = $s['lng'] === null ? null : (float) $s['lng'];
        }
        return $rows;
    }

    /** @return array{id:?int,errors:string[]} */
    public static function saveStop(?int $id, array $in, string $user): array
    {
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 120);
        $area = mb_substr(trim((string) ($in['area'] ?? '')), 0, 60);
        $note = mb_substr(trim((string) ($in['note'] ?? '')), 0, 255);
        $err = [];
        if ($name === '') {
            $err[] = 'Pieturas nosaukums ir obligāts.';
        }
        [$lat, $lng, $cerr] = self::coords($in['lat'] ?? '', $in['lng'] ?? '');
        $err = array_merge($err, $cerr);
        if ($id && !Db::one('SELECT id FROM stop WHERE id = ?', [$id])) {
            $err[] = 'Pietura nav atrasta.';
        }
        if ($err) {
            return ['id' => $id, 'errors' => $err];
        }
        if ($id) {
            Db::exec('UPDATE stop SET name=?, area=?, lat=?, lng=?, note=?, updated_at=?, updated_by=? WHERE id=?', [$name, $area, $lat, $lng, $note, Db::now(), $user, $id]);
        } else {
            $id = Db::insert('INSERT INTO stop (name, area, lat, lng, note, updated_at, updated_by) VALUES (?,?,?,?,?,?,?)', [$name, $area, $lat, $lng, $note, Db::now(), $user]);
        }
        Db::audit($user, 'save', 'stop', (string) $id, ['name' => $name, 'lat' => $lat, 'lng' => $lng]);
        return ['id' => (int) $id, 'errors' => []];
    }

    /** Koordinātu pārbaude: abas vai neviena; Latvijas robežās. Pieņem arī komatu kā decimālatdalītāju. */
    public static function coords($lat, $lng): array
    {
        $lat = trim(str_replace(',', '.', (string) $lat));
        $lng = trim(str_replace(',', '.', (string) $lng));
        if ($lat === '' && $lng === '') {
            return [null, null, []];
        }
        if (!is_numeric($lat) || !is_numeric($lng)) {
            return [null, null, ['Koordinātām jābūt skaitļiem (piem., 57.15351 un 24.85465).']];
        }
        $la = round((float) $lat, 5);
        $lo = round((float) $lng, 5);
        if ($la < 55.6 || $la > 58.1 || $lo < 20.9 || $lo > 28.3) {
            return [null, null, ['Koordinātas atrodas ārpus Latvijas. Pārbaudiet, vai nav samainīti platums un garums.']];
        }
        return [$la, $lo, []];
    }

    /** Pieturas bez koordinātām: CSV (UTF-8 ar BOM, atdalītājs ;) - tas pats formāts, ko var ielādēt atpakaļ. */
    public static function missingCsv(): string
    {
        $f = fopen('php://temp', 'w+');
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, ['ID', 'Pieturas nosaukums', 'Teritorija', 'Maršruti', 'Platums (lat)', 'Garums (lng)', 'Piezīmes'], ';', '"', '');
        foreach (self::stops(true) as $s) {
            $routes = Db::all('SELECT DISTINCT r.area, r.num FROM dir_stop ds JOIN route_dir d ON d.id = ds.dir_id JOIN route r ON r.id = d.route_id WHERE ds.stop_id = ? AND r.deleted_at IS NULL', [$s['id']]);
            fputcsv($f, [$s['id'], self::csvSafe($s['name']), self::csvSafe($s['area']), self::csvSafe(implode(', ', array_map(static fn($x) => trim($x['area'] . ' ' . $x['num']), $routes))), '', '', self::csvSafe($s['note'])], ';', '"', '');
        }
        rewind($f);
        return (string) stream_get_contents($f);
    }

    /** Aizsardzība pret CSV/formulu injekciju Excel atvēršanā. */
    private static function csvSafe(string $v): string
    {
        return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
    }

    /**
     * Ielādē aizpildītu CSV: atjauno tikai koordinātas pēc ID. Citas kolonnas tiek ignorētas.
     * @return array{updated:int,errors:string[]}
     */
    public static function importCoordsCsv(string $csv, string $user): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? '';
        if (strlen($csv) > 1048576) {
            return ['updated' => 0, 'errors' => ['Fails ir lielāks par 1 MB.']];
        }
        $lines = preg_split('/\R/', $csv) ?: [];
        $head = str_getcsv((string) array_shift($lines), ';', '"', '');
        $col = static function (array $head, string $prefix) {
            foreach ($head as $i => $h) {
                if (stripos(trim((string) $h), $prefix) === 0) {
                    return $i;
                }
            }
            return null;
        };
        $ci = $col($head, 'ID');
        $cla = $col($head, 'Platums');
        $clo = $col($head, 'Garums');
        if ($ci === null || $cla === null || $clo === null) {
            return ['updated' => 0, 'errors' => ['CSV jābūt kolonnām "ID", "Platums (lat)" un "Garums (lng)" (atdalītājs ;).']];
        }
        $upd = 0;
        $err = [];
        foreach (array_slice($lines, 0, 5000) as $n => $line) {
            if (trim($line) === '') {
                continue;
            }
            $c = str_getcsv($line, ';', '"', '');
            $id = (int) ($c[$ci] ?? 0);
            $la = $c[$cla] ?? '';
            $lo = $c[$clo] ?? '';
            if ($id <= 0 || (trim($la) === '' && trim($lo) === '')) {
                continue;
            }
            [$lat, $lng, $e] = self::coords($la, $lo);
            if ($e || $lat === null) {
                $err[] = 'Rinda ' . ($n + 2) . ': ' . ($e[0] ?? 'nepilnas koordinātas');
                continue;
            }
            if (Db::exec('UPDATE stop SET lat=?, lng=?, updated_at=?, updated_by=? WHERE id=?', [$lat, $lng, Db::now(), $user, $id]) > 0) {
                $upd++;
            } else {
                $err[] = 'Rinda ' . ($n + 2) . ': pietura ID ' . $id . ' nav atrasta.';
            }
        }
        Db::audit($user, 'import-csv', 'stop', '-', ['updated' => $upd, 'errors' => count($err)]);
        return ['updated' => $upd, 'errors' => array_slice($err, 0, 50)];
    }
}
