<?php
declare(strict_types=1);

namespace SigTr;

/**
 * Konfigurācija tikai no vides mainīgajiem (Azure App Service → Configuration → Application settings,
 * noslēpumi ieteicami kā Key Vault atsauces: @Microsoft.KeyVault(SecretUri=...)).
 */
final class Config
{
    /** @var array<string,string> */
    private static array $over = [];

    public static function set(string $k, string $v): void
    {
        self::$over[$k] = $v;
    }

    public static function get(string $k, string $default = ''): string
    {
        if (array_key_exists($k, self::$over)) {
            return self::$over[$k];
        }
        $v = getenv($k);
        return $v === false ? $default : (string) $v;
    }

    /** API atslēgu SHA-256 jaucējvērtības (hex), atdalītas ar komatu. Pašas atslēgas serverī netiek glabātas. */
    public static function apiKeyHashes(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', strtolower(self::get('API_KEY_SHA256')))), static fn($h) => (bool) preg_match('/^[0-9a-f]{64}$/', $h)));
    }

    /** Plānotāja lietotāji (Entra ID UPN / e-pasts), atdalīti ar komatu. */
    public static function adminUsers(): array
    {
        return array_values(array_filter(array_map(static fn($u) => mb_strtolower(trim($u)), explode(',', self::get('ADMIN_USERS')))));
    }

    /** Izstrādes režīms nekad netiek ieslēgts Azure App Service vidē (tur vienmēr ir WEBSITE_SITE_NAME). */
    public static function isDev(): bool
    {
        return self::get('APP_ENV') === 'development' && self::get('WEBSITE_SITE_NAME') === '';
    }

    public static function secret(): string
    {
        $s = self::get('APP_SECRET');
        if (strlen($s) < 32) {
            throw new \RuntimeException('APP_SECRET nav iestatīts (vismaz 32 rakstzīmes).');
        }
        return $s;
    }
}
