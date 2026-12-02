<?php
declare(strict_types=1);

namespace SigTr\Http;

use SigTr\Config;

/**
 * Autentifikācija.
 * - API: galvene X-Api-Key; serverī glabājas tikai atslēgu SHA-256 (API_KEY_SHA256). Salīdzināšana ar hash_equals.
 * - Plānotājs: Azure App Service Authentication (Microsoft Entra ID). Plānotāja lietotne tiek izvietota atsevišķi
 *   ar "Require authentication", tāpēc neautentificēts pieprasījums lietotni nesasniedz; lietotne papildus pārbauda,
 *   vai lietotājs ir ADMIN_USERS sarakstā. Izstrādes režīmā (APP_ENV=development) lietotājs ir DEV_USER, tikai no localhost.
 * - CSRF: HMAC(APP_SECRET, lietotājs|datums) visās POST formās + Origin pārbaude.
 */
final class Auth
{
    public static function apiKeyValid(array $server): bool
    {
        $key = (string) ($server['HTTP_X_API_KEY'] ?? '');
        if ($key === '' || strlen($key) > 200) {
            return false;
        }
        $h = hash('sha256', $key);
        $ok = false;
        foreach (Config::apiKeyHashes() as $want) {
            $ok = hash_equals($want, $h) || $ok; // bez agrīnas izejas
        }
        return $ok;
    }

    /** Atgriež plānotāja lietotāja vārdu vai null, ja piekļuve liegta. */
    public static function adminUser(array $server): ?string
    {
        if (Config::isDev()) {
            $ip = (string) ($server['REMOTE_ADDR'] ?? '');
            if (in_array($ip, ['127.0.0.1', '::1'], true) && Config::get('DEV_USER') !== '') {
                return Config::get('DEV_USER');
            }
            return null;
        }
        if (Config::get('APP_ROLE') !== 'admin') {
            return null; // Plānotājs pieejams tikai lietotnē ar Entra ID autentifikāciju.
        }
        $user = mb_strtolower(trim((string) ($server['HTTP_X_MS_CLIENT_PRINCIPAL_NAME'] ?? '')));
        $idp = (string) ($server['HTTP_X_MS_CLIENT_PRINCIPAL_IDP'] ?? '');
        if ($user === '' || $idp !== 'aad') {
            return null;
        }
        return in_array($user, Config::adminUsers(), true) ? $user : null;
    }

    public static function csrfToken(string $user, int $dayOffset = 0): string
    {
        $day = date('Y-m-d', time() - $dayOffset * 86400);
        return hash_hmac('sha256', $user . '|' . $day, Config::secret());
    }

    public static function csrfValid(string $user, string $token, array $server): bool
    {
        $origin = (string) ($server['HTTP_ORIGIN'] ?? '');
        $host = (string) ($server['HTTP_HOST'] ?? '');
        if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url('https://' . $host, PHP_URL_HOST)) {
            return false;
        }
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return false;
        }
        return hash_equals(self::csrfToken($user), $token) || hash_equals(self::csrfToken($user, 1), $token);
    }
}
