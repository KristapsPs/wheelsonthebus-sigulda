<?php
declare(strict_types=1);

namespace SigTr;

/** Domēna iestatījumi datubāzē (rediģējami plānotājā). */
final class Settings
{
    public const DEFAULT_ROUTES = '3111,3112,3113,5087,5591,5607,5610,5612,6251,6255,6261,6321,6645,6876,7175';

    /** @return string[] GTFS maršrutu numuri secībā. */
    public static function routes(): array
    {
        preg_match_all('/\b\d{3,5}\b/', Db::setting('gtfs_routes', self::DEFAULT_ROUTES), $m);
        return array_slice(array_values(array_unique($m[0])), 0, 60);
    }

    /** @return array<int,array{0:string,1:string}> Skolēnu brīvdienas [GGGG-MM-DD, GGGG-MM-DD]. */
    public static function holidays(): array
    {
        $out = [];
        foreach (preg_split('/\R/', Db::setting('school_holidays')) ?: [] as $line) {
            if (preg_match('/^\s*(\d{4}-\d{2}-\d{2})\s*[-–]\s*(\d{4}-\d{2}-\d{2})\s*$/u', $line, $p)
                && self::validDate($p[1]) && self::validDate($p[2]) && $p[1] <= $p[2]) {
                $out[] = [$p[1], $p[2]];
            }
        }
        return array_slice($out, 0, 30);
    }

    /** @return array<string,array{name:string,cat:string,pdf:string}> */
    public static function routeMeta(): array
    {
        $j = json_decode(Db::setting('route_meta', '{}'), true);
        return is_array($j) ? $j : [];
    }

    public static function validDate(string $s): bool
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $s);
        return $d !== false && $d->format('Y-m-d') === $s;
    }

    /** Saglabā iestatījumus pēc stingras validācijas. Atgriež kļūdu sarakstu. */
    public static function save(array $in, string $user): array
    {
        $err = [];
        preg_match_all('/\b\d{3,5}\b/', (string) ($in['gtfs_routes'] ?? ''), $m);
        $routes = array_slice(array_values(array_unique($m[0])), 0, 60);
        if (!$routes) {
            $err[] = 'Norādiet vismaz vienu GTFS maršruta numuru.';
        }
        $hol = [];
        foreach (array_slice(preg_split('/\R/', (string) ($in['school_holidays'] ?? '')) ?: [], 0, 30) as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            if (preg_match('/^\s*(\d{4}-\d{2}-\d{2})\s*[-–]\s*(\d{4}-\d{2}-\d{2})\s*$/u', $line, $p) && self::validDate($p[1]) && self::validDate($p[2]) && $p[1] <= $p[2]) {
                $hol[] = $p[1] . ' - ' . $p[2];
            } else {
                $err[] = 'Brīvdienu rinda ' . ($i + 1) . ' nav formātā GGGG-MM-DD - GGGG-MM-DD.';
            }
        }
        if ($err) {
            return $err;
        }
        Db::setSetting('gtfs_routes', implode(',', $routes));
        Db::setSetting('school_holidays', implode("\n", $hol));
        Db::audit($user, 'settings', 'settings', '-', ['routes' => $routes, 'holidays' => $hol]);
        return [];
    }
}
