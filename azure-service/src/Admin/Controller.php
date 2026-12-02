<?php
declare(strict_types=1);

namespace SigTr\Admin;

use SigTr\Config;
use SigTr\Db;
use SigTr\Geo;
use SigTr\Http\Auth;
use SigTr\Http\Response;
use SigTr\Jobs;
use SigTr\Network\Builder;
use SigTr\Network\Planner;
use SigTr\RouteLine;
use SigTr\Settings;

/** Plānotāja (admin) maršrutēšana. Katrs POST: lietotājs + CSRF + Origin; visa ievade validēta Planner klasē. */
final class Controller
{
    private string $user;
    private array $server;
    private array $flash = [];

    public static function handle(string $method, string $path, array $get, array $post, array $files, array $server, string $rawBody = ''): void
    {
        $user = Auth::adminUser($server);
        if ($user === null) {
            Response::html('<!DOCTYPE html><meta charset="utf-8"><title>Piekļuve liegta</title><p>Piekļuve liegta. Plānotājs pieejams tikai pilnvarotiem pašvaldības darbiniekiem.</p>', 403);
            return;
        }
        $c = new self($user, $server);
        if ($method === 'POST') {
            $token = (string) ($post['csrf'] ?? ($server['HTTP_X_CSRF_TOKEN'] ?? ''));
            if (!Auth::csrfValid($user, $token, $server)) {
                Response::error(403, 'Drošības pārbaude neizdevās. Pārlādējiet lapu un mēģiniet vēlreiz.');
                return;
            }
        }
        $c->route($method, $path, $get, $post, $files, $rawBody);
    }

    private function __construct(string $user, array $server)
    {
        $this->user = $user;
        $this->server = $server;
    }

    private function page(string $tpl, string $title, string $nav, array $vars = []): void
    {
        Response::html(View::render($tpl, $vars + ['title' => $title, 'nav' => $nav, 'user' => $this->user, 'csrf' => Auth::csrfToken($this->user), 'flash' => $this->flash]));
    }

    private function route(string $m, string $path, array $get, array $post, array $files, string $raw): void
    {
        switch (true) {
            case $m === 'GET' && $path === '/admin':
                $this->dashboard();
                return;
            case $m === 'GET' && $path === '/admin/routes/new':
                $this->edit(['id' => 0, 'code' => '', 'kind' => 'school', 'area' => '', 'num' => '', 'name' => '', 'school' => '', 'cat' => 'school', 'pdf' => '', 'src' => 'Siguldas novada pašvaldība', 'note' => '', 'active' => 1, 'valid_from' => null, 'valid_to' => null, 'sort' => 0, 'dirs' => []]);
                return;
            case $m === 'GET' && (bool) preg_match('#^/admin/routes/(\d{1,9})$#', $path, $x):
                $r = Planner::load((int) $x[1]);
                $r ? $this->edit($r) : Response::html('Nav atrasts', 404);
                return;
            case $m === 'POST' && $path === '/admin/routes/save':
                $this->save($post);
                return;
            case $m === 'POST' && (bool) preg_match('#^/admin/routes/(\d{1,9})/delete$#', $path, $x):
                Planner::delete((int) $x[1], $this->user);
                Builder::rebuild();
                Response::redirect('/admin');
                return;
            case $m === 'POST' && $path === '/admin/routes/shape':
                $this->shape($raw);
                return;
            case $m === 'GET' && $path === '/admin/stops':
                $missing = !empty($get['missing']);
                $this->page('stops', 'Pieturas', '/admin/stops', ['stops' => Planner::stops($missing), 'missing' => $missing, 'leaflet' => true]);
                return;
            case $m === 'POST' && $path === '/admin/stops/save':
                $this->saveStop($post, $raw);
                return;
            case $m === 'GET' && $path === '/admin/stops/missing.csv':
                Response::download('pieturas_bez_koordinatam.csv', 'text/csv; charset=utf-8', Planner::missingCsv());
                return;
            case $m === 'POST' && $path === '/admin/stops/import':
                $f = $files['csv'] ?? null;
                if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || ($f['size'] ?? 0) > 1048576 || !is_uploaded_file((string) $f['tmp_name'])) {
                    $this->flash[] = ['error', 'Fails nav saņemts vai ir lielāks par 1 MB.'];
                } else {
                    $res = Planner::importCoordsCsv((string) file_get_contents((string) $f['tmp_name']), $this->user);
                    $this->flash[] = ['ok', 'Atjaunotas koordinātas: ' . $res['updated'] . '.'];
                    foreach ($res['errors'] as $er) {
                        $this->flash[] = ['warn', $er];
                    }
                    if ($res['updated']) {
                        Builder::rebuild();
                    }
                }
                $this->page('stops', 'Pieturas', '/admin/stops', ['stops' => Planner::stops(false), 'missing' => false, 'leaflet' => true]);
                return;
            case $path === '/admin/settings':
                if ($m === 'POST') {
                    $errs = Settings::save($post, $this->user);
                    foreach ($errs as $er) {
                        $this->flash[] = ['error', $er];
                    }
                    if (!$errs) {
                        Builder::rebuild();
                        $this->flash[] = ['ok', 'Saglabāts. GTFS klasifikācija pēc brīvdienām stāsies spēkā nākamajā importā.'];
                    }
                }
                $this->page('settings', 'Iestatījumi', '/admin/settings', [
                    'routes' => implode(',', Settings::routes()), 'holidays' => Db::setting('school_holidays'),
                    'state' => json_decode(Db::setting('import_state', '{}'), true) ?: [], 'cache' => Db::one('SELECT built_at, etag FROM network_cache WHERE id = 1'), 'apiBase' => '',
                ]);
                return;
            case $m === 'POST' && $path === '/admin/import-gtfs':
                $res = Jobs::importGtfs('manual');
                $this->flash[] = [$res['ok'] ? 'ok' : 'error', $res['message']];
                $this->route('GET', '/admin/settings', [], [], [], '');
                return;
            case $m === 'POST' && $path === '/admin/rebuild':
                $b = Builder::rebuild();
                Db::audit($this->user, 'rebuild', 'network', '1', $b);
                $this->flash[] = ['ok', 'API dati pārbūvēti (' . round($b['bytes'] / 1024) . ' KB).'];
                $this->route('GET', '/admin/settings', [], [], [], '');
                return;
            case $m === 'GET' && $path === '/admin/audit':
                $this->page('audit', 'Izmaiņu žurnāls', '/admin/audit', ['rows' => Db::all('SELECT * FROM audit ORDER BY id DESC LIMIT 300')]);
                return;
        }
        Response::html('<!DOCTYPE html><meta charset="utf-8"><title>Nav atrasts</title><p>Lapa nav atrasta. <a href="/admin">Uz sākumu</a></p>', 404);
    }

    private function dashboard(): void
    {
        $this->page('dashboard', 'Maršruti', '/admin', [
            'routes' => Planner::loadAll(false),
            'missing' => (int) (Db::one('SELECT COUNT(*) AS n FROM stop WHERE lat IS NULL OR lng IS NULL')['n'] ?? 0),
            'state' => json_decode(Db::setting('import_state', '{}'), true) ?: [],
            'cache' => Db::one('SELECT built_at FROM network_cache WHERE id = 1'),
        ]);
    }

    private function edit(array $route, array $errors = [], array $warnings = []): void
    {
        $this->page('route_edit', $route['id'] ? 'Maršruts ' . $route['num'] : 'Jauns maršruts', '/admin', [
            'route' => $route, 'stops' => Planner::stops(false), 'errors' => $errors, 'warnings' => $warnings,
            'maps' => Config::get('AZURE_MAPS_KEY') !== '', 'leaflet' => true,
        ]);
    }

    private function save(array $post): void
    {
        $id = (int) ($post['id'] ?? 0) ?: null;
        $raw = (string) ($post['payload'] ?? '');
        $in = strlen($raw) <= 2097152 ? json_decode($raw, true) : null;
        if (!is_array($in)) {
            $this->edit(Planner::load((int) $id) ?? ['id' => 0, 'dirs' => []], ['Neizdevās nolasīt formas datus.']);
            return;
        }
        $res = Planner::save($id, $in, $this->user);
        if ($res['errors']) {
            // Atgriež lietotāja ievadīto (bez saglabāšanas), lai nekas nepazūd.
            $back = $in + ['id' => (int) $id];
            $names = [];
            foreach (Planner::stops(false) as $s) {
                $names[$s['id']] = $s;
            }
            foreach ($back['dirs'] ?? [] as &$d) {
                $d['stops'] = array_values(array_filter(array_map(static fn($sid) => $names[(int) $sid] ?? null, (array) ($d['stops'] ?? []))));
            }
            unset($d);
            $this->edit($back, $res['errors'], $res['warnings']);
            return;
        }
        $b = Builder::rebuild();
        $this->flash[] = ['ok', 'Saglabāts. Publiskie dati pārbūvēti (' . round($b['bytes'] / 1024) . ' KB).'];
        foreach ($res['warnings'] as $w) {
            $this->flash[] = ['warn', $w];
        }
        $this->edit(Planner::load((int) $res['id']));
    }

    /** AJAX: ceļa līnija caur pieturām (Azure Maps). Ievade: {"points":[[lat,lng],...]} */
    private function shape(string $raw): void
    {
        $in = strlen($raw) <= 65536 ? json_decode($raw, true) : null;
        $pts = [];
        foreach ((array) ($in['points'] ?? []) as $p) {
            [$la, $lo, $err] = Planner::coords($p[0] ?? '', $p[1] ?? '');
            if ($err || $la === null) {
                Response::error(400, 'Nederīgas koordinātas.');
                return;
            }
            $pts[] = [$la, $lo];
        }
        try {
            $line = RouteLine::generate($pts);
            Response::json(['shape' => $line, 'points' => count(Geo::decode($line))], 200, ['Cache-Control: no-store']);
        } catch (\RuntimeException $e) {
            Response::error(422, $e->getMessage());
        }
    }

    private function saveStop(array $post, string $raw): void
    {
        $ajax = str_contains((string) ($this->server['CONTENT_TYPE'] ?? ''), 'application/json');
        $in = $ajax ? (json_decode(strlen($raw) <= 8192 ? $raw : '', true) ?: []) : $post;
        $id = (int) ($in['id'] ?? 0) ?: null;
        $res = Planner::saveStop($id, $in, $this->user);
        if (!$res['errors']) {
            Builder::rebuild();
        }
        if ($ajax) {
            Response::json($res, $res['errors'] ? 422 : 200, ['Cache-Control: no-store']);
            return;
        }
        $this->flash[] = $res['errors'] ? ['error', implode(' ', $res['errors'])] : ['ok', 'Pietura saglabāta.'];
        $this->page('stops', 'Pieturas', '/admin/stops', ['stops' => Planner::stops(false), 'missing' => false, 'leaflet' => true]);
    }
}
