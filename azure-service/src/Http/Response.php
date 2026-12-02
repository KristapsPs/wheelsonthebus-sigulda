<?php
declare(strict_types=1);

namespace SigTr\Http;

/** Atbilžu palīgfunkcijas ar drošības galvenēm. */
final class Response
{
    public static bool $testMode = false;
    public static array $captured = [];

    public static function securityHeaders(bool $html): void
    {
        self::header('X-Content-Type-Options: nosniff');
        // same-origin (nevis no-referrer): citādi pārlūks sūta "Origin: null" un CSRF izcelsmes pārbaude nevar strādāt.
        self::header('Referrer-Policy: ' . ($html ? 'same-origin' : 'no-referrer'));
        self::header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        self::header('Cross-Origin-Resource-Policy: same-origin');
        self::header('Permissions-Policy: geolocation=(), camera=(), microphone=()');
        if ($html) {
            // Plānotājam: tikai savi skripti + Leaflet JS no cdnjs (ar SRI; Leaflet CSS iebūvēts admin.css), kartes flīzes no OSM.
            self::header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdnjs.cloudflare.com; style-src 'self'; img-src 'self' data: https://tile.openstreetmap.org; connect-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'; object-src 'none'");
            self::header('X-Frame-Options: DENY');
            self::header('Cache-Control: no-store');
        } else {
            self::header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
        }
    }

    public static function json($data, int $code = 200, array $headers = []): void
    {
        self::status($code);
        self::securityHeaders(false);
        self::header('Content-Type: application/json; charset=utf-8');
        foreach ($headers as $h) {
            self::header($h);
        }
        self::body(is_string($data) ? $data : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public static function error(int $code, string $msg): void
    {
        self::json(['error' => ['code' => $code, 'message' => $msg]], $code, ['Cache-Control: no-store']);
    }

    public static function html(string $html, int $code = 200): void
    {
        self::status($code);
        self::securityHeaders(true);
        self::header('Content-Type: text/html; charset=utf-8');
        self::body($html);
    }

    public static function redirect(string $path): void
    {
        // Tikai relatīvi ceļi (aizsardzība pret atvērto pāradresāciju).
        if (!preg_match('#^/[A-Za-z0-9/_\-?=&.%]*$#', $path) || str_starts_with($path, '//')) {
            $path = '/admin';
        }
        self::status(303);
        self::securityHeaders(true);
        self::header('Location: ' . $path);
        self::body('');
    }

    public static function download(string $name, string $type, string $body): void
    {
        self::status(200);
        self::securityHeaders(false);
        self::header('Content-Type: ' . $type);
        self::header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $name) . '"');
        self::header('Cache-Control: no-store');
        self::body($body);
    }

    private static function status(int $code): void
    {
        if (self::$testMode) {
            self::$captured = ['code' => $code, 'headers' => [], 'body' => ''];
            return;
        }
        http_response_code($code);
    }

    private static function header(string $h): void
    {
        if (self::$testMode) {
            self::$captured['headers'][] = $h;
            return;
        }
        header($h);
    }

    private static function body(string $b): void
    {
        if (self::$testMode) {
            self::$captured['body'] = $b;
            return;
        }
        echo $b;
    }
}
