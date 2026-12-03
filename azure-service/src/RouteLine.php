<?php
declare(strict_types=1);

namespace SigTr;

/**
 * Azure Maps Route Directions 2025-01-01 (POST, GeoJSON; v1.0 tiek izbeigta 31.03.2028).
 * - generate(): autobusa ceļa līnija plānotājā caur pieturām (travelMode=driving).
 * - walk(): kājāmgājēja ceļš no lietotāja vietas līdz pieturai (travelMode=walking).
 * Atslēga AZURE_MAPS_KEY tiek sūtīta galvenē (nevis URL), lai tā nenonāktu žurnālos.
 */
final class RouteLine
{
    public const MAX_POINTS = 150;

    /** @param array<int,array{0:float,1:float}> $pts */
    public static function generate(array $pts): string
    {
        if (count($pts) < 2 || count($pts) > self::MAX_POINTS) {
            throw new \RuntimeException('Vajadzīgas 2-' . self::MAX_POINTS . ' pieturas ar koordinātām.');
        }
        $r = self::request($pts, 'driving');
        return Geo::encode(Geo::simplify($r['line'], 12.0));
    }

    /** @return array{shape:string,distance_m:int,duration_s:int} */
    public static function walk(array $from, array $to): array
    {
        $r = self::request([$from, $to], 'walking');
        return [
            'shape' => Geo::encode(Geo::simplify($r['line'], 4.0)),
            'distance_m' => $r['dist'] ?? self::length($r['line']),
            'duration_s' => $r['dur'] ?? (int) round(self::length($r['line']) / 1.25), // ~4,5 km/h
        ];
    }

    /** @return array{line:array,dist:?int,dur:?int} */
    private static function request(array $pts, string $mode): array
    {
        $key = Config::get('AZURE_MAPS_KEY');
        if ($key === '') {
            throw new \RuntimeException('Azure Maps nav konfigurēts (AZURE_MAPS_KEY).');
        }
        $features = [];
        foreach (array_values($pts) as $i => $p) {
            $features[] = ['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [round($p[1], 6), round($p[0], 6)]], 'properties' => ['pointIndex' => $i, 'pointType' => 'waypoint']];
        }
        $body = json_encode(['type' => 'FeatureCollection', 'features' => $features, 'travelMode' => $mode, 'optimizeRoute' => $mode === 'walking' ? 'shortest' : 'fastestWithoutTraffic', 'routeOutputOptions' => ['routePath'], 'maxRouteCount' => 1]);
        $ch = curl_init('https://atlas.microsoft.com/route/directions?api-version=2025-01-01');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $mode === 'walking' ? 8 : 30,
            CURLOPT_HTTPHEADER => ['subscription-key: ' . $key, 'Content-Type: application/geo+json', 'Accept: application/geo+json, application/json'],
        ]);
        $resp = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($code !== 200 || strlen($resp) > 20 * 1048576) {
            throw new \RuntimeException('Azure Maps atbildēja ar HTTP ' . $code . '.');
        }
        $r = self::parse(json_decode($resp, true) ?: []);
        if (count($r['line']) < 2) {
            throw new \RuntimeException('Azure Maps neatgrieza maršrutu.');
        }
        return $r;
    }

    /** Atbildes parsēšana: RoutePath (MultiLineString, [lng, lat]) + attālums un ilgums. */
    public static function parse(array $j): array
    {
        $line = [];
        $dist = null;
        $dur = null;
        foreach ($j['features'] ?? [] as $f) {
            if (($f['properties']['type'] ?? '') !== 'RoutePath' || ($f['geometry']['type'] ?? '') !== 'MultiLineString') {
                continue;
            }
            foreach ($f['geometry']['coordinates'] as $part) {
                foreach ($part as $c) {
                    if (is_array($c) && isset($c[0], $c[1]) && is_numeric($c[0]) && is_numeric($c[1])) {
                        $line[] = [(float) $c[1], (float) $c[0]];
                    }
                }
            }
            $p = $f['properties'];
            $dist = isset($p['distanceInMeters']) && is_numeric($p['distanceInMeters']) ? (int) round((float) $p['distanceInMeters']) : null;
            $dur = isset($p['durationInSeconds']) && is_numeric($p['durationInSeconds']) ? (int) round((float) $p['durationInSeconds']) : null;
            break;
        }
        return ['line' => $line, 'dist' => $dist, 'dur' => $dur];
    }
    private static function length(array $line): int
    {
        $m = 0.0;
        for ($i = 1, $n = count($line); $i < $n; $i++) {
            $m += Geo::dist($line[$i - 1], $line[$i]);
        }
        return (int) round($m);
    }
}
