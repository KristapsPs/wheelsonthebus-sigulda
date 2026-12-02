<?php
declare(strict_types=1);

namespace SigTr;

/**
 * Ceļa līnijas ģenerēšana plānotājā: Azure Maps Route Directions 2025-01-01 caur pieturu koordinātām.
 * Atslēga AZURE_MAPS_KEY tiek sūtīta galvenē (nevis URL), lai tā nenonāktu žurnālos.
 * Ja Azure Maps nav konfigurēts, darbinieks var ielīmēt gatavu Google polyline virkni.
 */
final class RouteLine
{
    public const MAX_POINTS = 150;

    /** @param array<int,array{0:float,1:float}> $pts */
    public static function generate(array $pts): string
    {
        $key = Config::get('AZURE_MAPS_KEY');
        if ($key === '') {
            throw new \RuntimeException('Azure Maps nav konfigurēts (AZURE_MAPS_KEY). Ceļa līniju var ielīmēt manuāli.');
        }
        if (count($pts) < 2 || count($pts) > self::MAX_POINTS) {
            throw new \RuntimeException('Vajadzīgas 2-' . self::MAX_POINTS . ' pieturas ar koordinātām.');
        }
        // Route Directions 2025-01-01 (POST, GeoJSON). v1.0 tiek izbeigta 31.03.2028.
        $features = [];
        foreach (array_values($pts) as $i => $p) {
            $features[] = ['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [round($p[1], 6), round($p[0], 6)]], 'properties' => ['pointIndex' => $i, 'pointType' => 'waypoint']];
        }
        $body = json_encode(['type' => 'FeatureCollection', 'features' => $features, 'travelMode' => 'driving', 'optimizeRoute' => 'fastestWithoutTraffic', 'routeOutputOptions' => ['routePath'], 'maxRouteCount' => 1]);
        $ch = curl_init('https://atlas.microsoft.com/route/directions?api-version=2025-01-01');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['subscription-key: ' . $key, 'Content-Type: application/geo+json', 'Accept: application/geo+json, application/json'],
        ]);
        $resp = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($code !== 200 || strlen($resp) > 20 * 1048576) {
            throw new \RuntimeException('Azure Maps atbildēja ar HTTP ' . $code . '.');
        }
        $j = json_decode($resp, true);
        $line = [];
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
            break;
        }
        if (count($line) < 2) {
            throw new \RuntimeException('Azure Maps neatgrieza maršrutu.');
        }
        return Geo::encode(Geo::simplify($line, 12.0));
    }
}
