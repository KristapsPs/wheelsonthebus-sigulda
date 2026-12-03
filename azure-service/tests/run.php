<?php
/**
 * Azure servisa testi (bez ārējām atkarībām). Lietošana: php tests/run.php
 * Izmanto SQLite atmiņā un tests/sample-gtfs.zip (izveido: python3 tests/make_sample_gtfs.py).
 */
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

use SigTr\Admin\Controller;
use SigTr\Config;
use SigTr\Db;
use SigTr\Geo;
use SigTr\Http\Api;
use SigTr\Http\Auth;
use SigTr\Http\Response;
use SigTr\Network\Builder;
use SigTr\Network\Planner;

$fail = 0;
$n = 0;
function ok(bool $c, string $msg): void
{
    global $fail, $n;
    $n++;
    echo ($c ? '  ✓ ' : '  ✗ ') . $msg . "\n";
    if (!$c) {
        $fail++;
    }
}
function api(string $path, array $q = [], array $srv = []): array
{
    Api::handle('GET', $path, $q, $srv + ['HTTP_X_API_KEY' => 'test-key-123']);
    return Response::$captured;
}
function admin(string $m, string $path, array $srv, array $post = [], string $raw = '', array $get = []): array
{
    Controller::handle($m, $path, $get, $post, [], $srv, $raw);
    return Response::$captured;
}
function hdr(array $r, string $name): string
{
    foreach ($r['headers'] as $h) {
        if (stripos($h, $name . ':') === 0) {
            return trim(substr($h, strlen($name) + 1));
        }
    }
    return '';
}

Response::$testMode = true;
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('PRAGMA foreign_keys = ON');
Db::use($pdo);
Db::migrate();
Config::set('API_KEY_SHA256', hash('sha256', 'test-key-123') . ',' . str_repeat('a', 64));
Config::set('APP_SECRET', str_repeat('s', 40));
Config::set('ADMIN_USERS', 'planotajs@sigulda.lv');
Config::set('APP_ENV', 'production');

echo "Ģeometrija\n";
$pts = [[57.15351, 24.85465], [57.15764, 24.85844], [57.16, 24.9]];
ok(Geo::decode(Geo::encode($pts)) == $pts, 'polyline kodēšana un dekodēšana');
ok(Geo::encode([[38.5, -120.2], [40.7, -120.95], [43.252, -126.453]]) === '_p~iF~ps|U_ulLnnqC_mqNvxq`@', 'Google polyline references piemērs');
ok(!Geo::validPolyline('<script>') && !Geo::validPolyline('') && !Geo::validPolyline('_p~iF'), 'nederīgas polyline tiek noraidītas');

echo "GTFS imports\n";
$sample = __DIR__ . '/sample-gtfs.zip';
if (!is_file($sample)) {
    echo "  (nav tests/sample-gtfs.zip - palaidiet python3 tests/make_sample_gtfs.py)\n";
    exit(1);
}
Db::setSetting('route_meta', (string) json_encode((json_decode((string) file_get_contents(dirname(__DIR__) . '/db/seed/route-meta.json'), true))['routes']));
$res = \SigTr\Jobs::importGtfs('test', $sample);
ok($res['ok'], 'imports no parauga: ' . $res['message']);
$snap = json_decode((string) Db::one('SELECT payload FROM gtfs_snapshot ORDER BY id DESC')['payload'], true);
ok(count($snap) === 15, '15 GTFS maršruti (svešais 9999 ignorēts)');
$r3113 = array_values(array_filter($snap, static fn($r) => $r['num'] === '3113'))[0];
ok(count($r3113['dirs']) === 2 && count($r3113['dirs'][0]['stops']) === 23 && $r3113['dirs'][0]['name'] !== $r3113['dirs'][1]['name'], '3113: divi pretēji loki pa 23 pieturām ar atšķirīgiem nosaukumiem');
$withShape = 0;
foreach ($snap as $r) {
    foreach ($r['dirs'] as $d) {
        $withShape += empty($d['shapes']) ? 0 : 1;
        foreach ($d['shapes'] ?? [] as $s) {
            if (!Geo::validPolyline($s)) {
                $withShape = -999;
            }
        }
    }
}
ok($withShape === 33, 'ceļa līnijas no shapes.txt: 33 virzieni (tāpat kā tools/build_data.py), visas derīgas');
$old = array_filter($r3113['dirs'][0]['trips'], static fn($t) => $t['t'][0] === '05:00');
ok(!$old, 'aizstātais serviss (beidzas pēc <7 dienām) izslēgts');

echo "Plānotājs: validācija un saglabāšana\n";
$s1 = Planner::saveStop(null, ['name' => 'Skola <b>', 'area' => 'Allaži', 'lat' => '57,05812', 'lng' => '24.84619'], 'tests')['id'];
$s2 = Planner::saveStop(null, ['name' => 'Tumšupe', 'area' => 'Allaži', 'lat' => '57.01881', 'lng' => '24.62331'], 'tests')['id'];
$s3 = Planner::saveStop(null, ['name' => '=HYPERLINK("x")', 'area' => 'Allaži'], 'tests')['id'];
ok(Planner::saveStop(null, ['name' => 'X', 'lat' => '24.8', 'lng' => '57.1'], 'tests')['errors'] !== [], 'samainītas koordinātas (ārpus Latvijas) tiek noraidītas');
ok(Planner::saveStop(null, ['name' => '', 'lat' => '', 'lng' => ''], 'tests')['errors'] !== [], 'tukšs nosaukums tiek noraidīts');
$route = ['kind' => 'school', 'area' => 'Allaži', 'num' => '9', 'name' => '<img src=x onerror=alert(1)>', 'pdf' => 'javascript:alert(1)', 'active' => 1,
    'dirs' => [['name' => '', 'stops' => [$s2, $s3, $s1], 'trips' => [['days' => 'S', 'mask' => '5,3,1,1,9', 'label' => 'Pr', 'times' => ['7.25', '', '08:05']]]]]];
$r = Planner::save(null, $route, 'tests');
ok(in_array('PDF saitei jābūt https adresei.', $r['errors'], true), 'javascript: PDF saite noraidīta');
$route['pdf'] = 'https://sigulda.lv/x.pdf';
$bad = $route;
$bad['dirs'][0]['trips'][0]['times'] = ['25:00', '', '08:05'];
ok((bool) array_filter(Planner::save(null, $bad, 'tests')['errors'], static fn($e) => str_contains($e, 'nederīgs laiks')), 'nederīgs laiks 25:00 noraidīts');
$bad = $route;
$bad['dirs'][0]['stops'] = [$s2, 99999];
ok((bool) array_filter(Planner::save(null, $bad, 'tests')['errors'], static fn($e) => str_contains($e, 'nezināma pietura')), 'nezināma pietura noraidīta');
$bad = $route;
$bad['dirs'][0]['shape'] = 'not a polyline <x>';
ok((bool) array_filter(Planner::save(null, $bad, 'tests')['errors'], static fn($e) => str_contains($e, 'ceļa līnija')), 'nederīga ceļa līnija noraidīta');
$r = Planner::save(null, $route, 'tests');
ok($r['errors'] === [] && $r['id'] > 0, 'derīgs maršruts saglabāts');
$saved = Planner::load($r['id']);
ok($saved['dirs'][0]['trips'][0]['mask'] === '135' && $saved['dirs'][0]['trips'][0]['times'] === ['07:25', null, '08:05'], 'dienu maska un laiki normalizēti (135, 07:25, tukšs → null)');
ok($saved['code'] === 'S-Allaži-9' && Planner::save(null, $route, 'tests')['errors'] !== [], 'kods ģenerēts; dublikāts noraidīts');
$route2 = $route;
$route2['num'] = '10';
$route2['dirs'][0]['trips'][0]['times'] = ['08:30', '', '08:05'];
ok(Planner::save(null, $route2, 'tests')['warnings'] !== [], 'laiku secības kļūda → brīdinājums (nevis bloķēšana)');

echo "API\n";
Builder::rebuild();
$a = api('/api/v1/network', [], ['HTTP_X_API_KEY' => '']);
ok($a['code'] === 401, 'bez atslēgas → 401');
$a = api('/api/v1/network', [], ['HTTP_X_API_KEY' => 'wrong']);
ok($a['code'] === 401, 'nepareiza atslēga → 401');
$a = api('/api/v1/network');
$p = json_decode($a['body'], true);
ok($a['code'] === 200 && count($p['public']) === 15 && count($p['school']) === 2, 'tīkls: 15 sabiedriskā transporta + 2 plānotāja maršruti');
ok(hdr($a, 'X-Content-Type-Options') === 'nosniff' && str_contains(hdr($a, 'Content-Type'), 'application/json'), 'drošības galvenes un JSON tips');
$sch = array_values(array_filter($p['school'], static fn($r) => $r['id'] === 'S-Allaži-9'))[0];
ok($sch['dirs'][0]['coords'][1] === null && $sch['dirs'][0]['sid'][1] === null && $sch['dirs'][0]['trips'][0]['p'] === true, 'pietura bez koordinātām: coords/sid null, reiss daļējs');
$etag = hdr($a, 'ETag');
$a = api('/api/v1/network', [], ['HTTP_IF_NONE_MATCH' => $etag]);
ok($a['code'] === 304 && $a['body'] === '', 'If-None-Match → 304 bez satura');
ok(api('/api/v1/routes', ['kind' => 'school'])['code'] === 200 && api('/api/v1/routes', ['kind' => 'x'])['code'] === 400, 'routes?kind validācija');
ok(api('/api/v1/routes/' . rawurlencode('S-Allaži-9'))['code'] === 200 && api('/api/v1/routes/nav')['code'] === 404, 'routes/{id}');
$a = api('/api/v1/stops/nearest', ['lat' => '57.153', 'lng' => '24.86', 'limit' => '3']);
$j = json_decode($a['body'], true);
ok($a['code'] === 200 && count($j['stops']) === 3 && $j['stops'][0]['distance_m'] <= $j['stops'][2]['distance_m'], 'tuvākās pieturas sakārtotas pēc attāluma');
ok(api('/api/v1/stops/nearest', ['lat' => 'abc', 'lng' => '1'])['code'] === 400 && api('/api/v1/stops/nearest', ['lat' => '57', 'lng' => '24', 'limit' => '500'])['code'] === 400, 'nearest parametru validācija');
$a = api('/api/v1/departures', ['stop' => '0', 'date' => '2027-02-03', 'from' => '07:00']);
$j = json_decode($a['body'], true);
ok($a['code'] === 200 && $j['day_type'] === 'weekday' && count($j['departures']) > 0, 'atiešanas laiki Siguldas AO darba dienā');
ok(api('/api/v1/departures', ['stop' => '0', 'date' => '2027-02-30'])['code'] === 400, 'nederīgs datums → 400');
Api::handle('POST', '/api/v1/network', [], ['HTTP_X_API_KEY' => 'test-key-123']);
ok(Response::$captured['code'] === 405, 'POST uz API → 405');

echo "Kājāmgājēja ceļš (/api/v1/walk)\n";
Config::set('PUBLIC_ORIGINS', 'https://sigulda.lv');
Config::set('WALK_PER_IP', '2');
$W = static function (array $q, array $srv = []) {
    \SigTr\Http\Walk::handle('GET', $q, $srv + ['HTTP_ORIGIN' => 'https://sigulda.lv', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4, 10.0.0.9:51234']);
    return Response::$captured;
};
$okq = ['from' => '57.15500,24.85800', 'to' => '57.15351,24.85465'];
ok($W($okq, ['HTTP_ORIGIN' => 'https://evil.example'])['code'] === 403, 'sveša izcelsme → 403');
ok($W(['from' => '57.1;DROP', 'to' => '1,2'])['code'] === 400, 'nederīgas koordinātas → 400');
ok($W(['from' => '56.95000,24.10000', 'to' => '57.15351,24.85465'])['code'] === 422, 'punkts ārpus novada (Rīga) → 422');
ok($W(['from' => '57.25000,24.85800', 'to' => '57.15351,24.85465'])['code'] === 422, 'tālāk par 3 km → 422');
$r1 = $W($okq);
ok($r1['code'] === 502 && hdr($r1, 'Access-Control-Allow-Origin') === 'https://sigulda.lv' && hdr($r1, 'Cache-Control') === 'no-store', 'bez Azure Maps atslēgas → 502 ar CORS galvenēm (front-end rāda taisnu līniju)');
$W($okq);
ok($W($okq)['code'] === 429, 'limits uz IP: 3. pieprasījums 10 min logā → 429');
ok($W($okq, ['HTTP_X_FORWARDED_FOR' => '5.6.7.8'])['code'] === 502, 'cits IP netiek bloķēts');
ok(!Db::one("SELECT k FROM rate_limit WHERE k LIKE '%1.2.3.4%'"), 'IP adrese netiek glabāta (tikai HMAC)');
$parsed = \SigTr\RouteLine::parse(['type' => 'FeatureCollection', 'features' => [
    ['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [24.858, 57.155]], 'properties' => ['type' => 'Waypoint']],
    ['type' => 'Feature', 'geometry' => ['type' => 'MultiLineString', 'coordinates' => [[[24.858, 57.155], [24.857, 57.1545], [24.85465, 57.15351]]]], 'properties' => ['type' => 'RoutePath', 'distanceInMeters' => 312, 'durationInSeconds' => 251]],
]]);
ok(count($parsed['line']) === 3 && $parsed['line'][0] === [57.155, 24.858] && $parsed['dist'] === 312 && $parsed['dur'] === 251, 'Azure Maps atbildes parsēšana (lng/lat → lat/lng, attālums, ilgums)');
ok(\SigTr\Http\Walk::clientIp(['HTTP_X_FORWARDED_FOR' => '6.6.6.6, 9.9.9.9:443']) === '9.9.9.9', 'klienta IP - pēdējais X-Forwarded-For ieraksts (klienta viltotais ignorēts)');

echo "Plānotāja piekļuve\n";
Config::set('APP_ROLE', 'api');
ok(admin('GET', '/admin', ['HTTP_X_MS_CLIENT_PRINCIPAL_NAME' => 'planotajs@sigulda.lv', 'HTTP_X_MS_CLIENT_PRINCIPAL_IDP' => 'aad'])['code'] === 403, 'API lietotnē viltotas Easy Auth galvenes neko nedod (403)');
Config::set('APP_ROLE', 'admin');
ok(admin('GET', '/admin', [])['code'] === 403, 'bez lietotāja → 403');
ok(admin('GET', '/admin', ['HTTP_X_MS_CLIENT_PRINCIPAL_NAME' => 'cits@sigulda.lv', 'HTTP_X_MS_CLIENT_PRINCIPAL_IDP' => 'aad'])['code'] === 403, 'lietotājs nav sarakstā → 403');
$U = ['HTTP_X_MS_CLIENT_PRINCIPAL_NAME' => 'Planotajs@Sigulda.lv', 'HTTP_X_MS_CLIENT_PRINCIPAL_IDP' => 'aad', 'HTTP_HOST' => 'sigtr-admin.azurewebsites.net'];
$a = admin('GET', '/admin', $U);
ok($a['code'] === 200 && str_contains(hdr($a, 'Content-Security-Policy'), "frame-ancestors 'none'"), 'atļauts lietotājs → 200 ar CSP');
ok(!str_contains($a['body'], '<img src=x') && str_contains($a['body'], '&lt;img src=x'), 'maršruta nosaukums HTML tiek escapēts (XSS)');
$a = admin('GET', '/admin/routes/' . $r['id'], $U);
ok($a['code'] === 200 && !str_contains($a['body'], '<img src=x') && !str_contains($a['body'], '</script><'), 'redaktora JSON dati drošā formā (bez </script>)');
ok(admin('POST', '/admin/rebuild', $U, [])['code'] === 403, 'POST bez CSRF → 403');
$tok = Auth::csrfToken('planotajs@sigulda.lv');
ok(admin('POST', '/admin/rebuild', $U + ['HTTP_ORIGIN' => 'https://evil.example'], ['csrf' => $tok])['code'] === 403, 'POST no svešas izcelsmes → 403');
ok(admin('POST', '/admin/rebuild', $U + ['HTTP_ORIGIN' => 'https://sigtr-admin.azurewebsites.net'], ['csrf' => $tok])['code'] === 200, 'POST ar CSRF un savu izcelsmi → 200');
$a = admin('POST', '/admin/stops/save', $U + ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $tok], [], (string) json_encode(['id' => $s3, 'name' => '=HYPERLINK("x")', 'area' => 'Allaži', 'lat' => '', 'lng' => '']));
ok($a['code'] === 200, 'pietura saglabāta caur AJAX');
$a = admin('GET', '/admin/stops/missing.csv', $U);
ok(str_contains($a['body'], "'=HYPERLINK") && str_starts_with($a['body'], "\xEF\xBB\xBF"), 'CSV eksports: BOM un aizsardzība pret formulām');
$csv = "\xEF\xBB\xBFID;Pieturas nosaukums;Teritorija;Maršruti;Platums (lat);Garums (lng);Piezīmes\n$s3;x;y;z;57,1;24,9;\n999;a;b;c;57;24;\n";
$imp = Planner::importCoordsCsv($csv, 'tests');
ok($imp['updated'] === 1 && count($imp['errors']) === 1, 'CSV imports: 1 atjaunota, nezināms ID ziņots');
ok(admin('POST', '/admin/routes/' . $r['id'] . '/delete', $U + ['HTTP_ORIGIN' => 'https://sigtr-admin.azurewebsites.net'], ['csrf' => $tok])['code'] === 303, 'dzēšana → pāradresācija');
$p = json_decode(api('/api/v1/network')['body'], true);
ok(!array_filter($p['school'], static fn($x) => $x['id'] === 'S-Allaži-9'), 'dzēstais maršruts vairs nav API datos');
Response::redirect('//evil.example/x');
ok(hdr(Response::$captured, 'Location') === '/admin', 'atvērtā pāradresācija bloķēta');

echo "\n" . ($fail ? "NEIZDEVĀS: $fail no $n" : "Visi $n testi izdevās") . "\n";
exit($fail ? 1 : 0);
