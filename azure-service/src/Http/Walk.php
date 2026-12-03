<?php
declare(strict_types=1);

namespace SigTr\Http;

use SigTr\Config;
use SigTr\Db;
use SigTr\Geo;
use SigTr\RouteLine;

/**
 * GET /api/v1/walk?from=lat,lng&to=lat,lng - kājāmgājēja ceļš līdz pieturai (Azure Maps, travelMode=walking).
 * Vienīgais galapunkts, ko izsauc apmeklētāja pārlūks, tāpēc bez API atslēgas, bet ar:
 *  - CORS tikai no PUBLIC_ORIGINS (piem. https://sigulda.lv);
 *  - abiem punktiem Siguldas novada robežās un attālumu līdz 3 km;
 *  - pieprasījumu limitu uz IP (jaucējvērtība, bez IP glabāšanas) un dienas kopējo limitu (izmaksu kontrole);
 *  - koordinātas netiek žurnālētas, kešotas vai saglabātas.
 */
final class Walk
{
    private const BBOX = [56.93, 24.45, 57.40, 25.35];
    private const MAX_M = 3000;
    private const RE = '/^(-?\d{1,2}\.\d{1,7}),(-?\d{1,3}\.\d{1,7})$/';

    public static function handle(string $method, array $q, array $server): void
    {
        $origin = (string) ($server['HTTP_ORIGIN'] ?? '');
        $allowed = array_values(array_filter(array_map('trim', explode(',', Config::get('PUBLIC_ORIGINS')))));
        if ($origin === '' || !in_array($origin, $allowed, true)) {
            Response::error(403, 'Izcelsme nav atļauta.');
            return;
        }
        $cors = ['Access-Control-Allow-Origin: ' . $origin, 'Vary: Origin', 'Cross-Origin-Resource-Policy: cross-origin', 'Cache-Control: no-store'];
        if ($method === 'OPTIONS') {
            Response::json('', 204, array_merge($cors, ['Access-Control-Allow-Methods: GET', 'Access-Control-Max-Age: 86400']));
            return;
        }
        if ($method !== 'GET') {
            Response::error(405, 'Atļauts tikai GET.');
            return;
        }
        if (!preg_match(self::RE, (string) ($q['from'] ?? ''), $a) || !preg_match(self::RE, (string) ($q['to'] ?? ''), $b)) {
            Response::json(['error' => ['code' => 400, 'message' => 'Parametri: from=lat,lng un to=lat,lng.']], 400, $cors);
            return;
        }
        $from = [(float) $a[1], (float) $a[2]];
        $to = [(float) $b[1], (float) $b[2]];
        foreach ([$from, $to] as $p) {
            if ($p[0] < self::BBOX[0] || $p[0] > self::BBOX[2] || $p[1] < self::BBOX[1] || $p[1] > self::BBOX[3]) {
                Response::json(['error' => ['code' => 422, 'message' => 'Punkts ir ārpus Siguldas novada.']], 422, $cors);
                return;
            }
        }
        if (Geo::dist($from, $to) > self::MAX_M) {
            Response::json(['error' => ['code' => 422, 'message' => 'Pietura ir tālāk par 3 km.']], 422, $cors);
            return;
        }
        if (!self::allow(self::clientIp($server))) {
            Response::json(['error' => ['code' => 429, 'message' => 'Pārāk daudz pieprasījumu. Mēģiniet vēlāk.']], 429, array_merge($cors, ['Retry-After: 600']));
            return;
        }
        try {
            Response::json(RouteLine::walk($from, $to), 200, $cors);
        } catch (\RuntimeException $e) {
            error_log('[sigtr] walk route failed: ' . $e->getMessage()); // bez koordinātām
            Response::json(['error' => ['code' => 502, 'message' => 'Ceļu neizdevās aprēķināt.']], 502, $cors);
        }
    }

    /** Klienta IP: App Service priekšgals pievieno to X-Forwarded-For beigās (klienta ierakstītās vērtības ir priekšā). */
    public static function clientIp(array $server): string
    {
        $xff = array_values(array_filter(array_map('trim', explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? '')))));
        $ip = $xff ? end($xff) : (string) ($server['REMOTE_ADDR'] ?? '');
        return (string) preg_replace('/:\d+$/', '', $ip); // App Service pievieno portu IPv4 adresēm
    }

    /** Fiksēta loga limits: WALK_PER_IP (noklusējums 30) uz 10 min katram IP un WALK_DAILY_CAP (5000) dienā kopā. */
    public static function allow(string $ip): bool
    {
        $now = time();
        $perIp = max(1, (int) Config::get('WALK_PER_IP', '30'));
        $cap = max(1, (int) Config::get('WALK_DAILY_CAP', '5000'));
        $keys = [
            [hash_hmac('sha256', 'ip|' . $ip . '|' . intdiv($now, 600), Config::secret()), $perIp, $now - $now % 600 + 600],
            [hash('sha256', 'day|' . date('Y-m-d')), $cap, strtotime('tomorrow')],
        ];
        return (bool) Db::tx(static function () use ($keys, $now) {
            Db::exec('DELETE FROM rate_limit WHERE reset_at < ?', [$now]);
            foreach ($keys as [$k, $limit, $reset]) {
                $row = Db::one('SELECT n FROM rate_limit WHERE k = ?', [$k]);
                if ($row && (int) $row['n'] >= $limit) {
                    return false;
                }
            }
            foreach ($keys as [$k, $limit, $reset]) {
                if (Db::exec('UPDATE rate_limit SET n = n + 1 WHERE k = ?', [$k]) === 0) {
                    Db::exec('INSERT INTO rate_limit (k, n, reset_at) VALUES (?, 1, ?)', [$k, $reset]);
                }
            }
            return true;
        });
    }
}
