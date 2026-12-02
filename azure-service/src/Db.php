<?php
declare(strict_types=1);

namespace SigTr;

use PDO;

/** PDO savienojums (MySQL produkcijā, SQLite testos). Visi vaicājumi ar parametriem - nekad virkņu salīmēšana. */
final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $dsn = Config::get('DB_DSN', 'sqlite:' . dirname(__DIR__) . '/var/dev.sqlite');
            $opt = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            if (str_starts_with($dsn, 'mysql:')) {
                // Azure Database for MySQL pieprasa TLS. CA sertifikāts: DigiCert Global Root G2 / Microsoft RSA Root CA 2017.
                $ca = Config::get('DB_SSL_CA');
                if ($ca !== '') {
                    $opt[PDO::MYSQL_ATTR_SSL_CA] = $ca;
                    $opt[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
                }
            }
            self::$pdo = new PDO($dsn, Config::get('DB_USER') ?: null, Config::get('DB_PASSWORD') ?: null, $opt);
            if (str_starts_with($dsn, 'sqlite:')) {
                self::$pdo->exec('PRAGMA foreign_keys = ON');
            }
        }
        return self::$pdo;
    }

    public static function use(PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    public static function driver(): string
    {
        return (string) self::pdo()->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    public static function migrate(): void
    {
        $file = dirname(__DIR__) . '/db/schema.' . (self::driver() === 'mysql' ? 'mysql' : 'sqlite') . '.sql';
        $sql = (string) preg_replace('/^--.*$/m', '', (string) file_get_contents($file));
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $q) {
            self::pdo()->exec($q);
        }
    }

    public static function all(string $sql, array $p = []): array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($p);
        return $st->fetchAll();
    }

    public static function one(string $sql, array $p = []): ?array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($p);
        $r = $st->fetch();
        return $r === false ? null : $r;
    }

    public static function exec(string $sql, array $p = []): int
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($p);
        return $st->rowCount();
    }

    public static function insert(string $sql, array $p = []): int
    {
        self::exec($sql, $p);
        return (int) self::pdo()->lastInsertId();
    }

    public static function tx(callable $fn)
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $r = $fn();
            $pdo->commit();
            return $r;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    public static function setting(string $k, string $default = ''): string
    {
        $r = self::one('SELECT v FROM settings WHERE k = ?', [$k]);
        return $r ? (string) $r['v'] : $default;
    }

    public static function setSetting(string $k, string $v): void
    {
        if (self::one('SELECT k FROM settings WHERE k = ?', [$k])) {
            self::exec('UPDATE settings SET v = ? WHERE k = ?', [$v, $k]);
        } else {
            self::exec('INSERT INTO settings (k, v) VALUES (?, ?)', [$k, $v]);
        }
    }

    public static function audit(string $user, string $action, string $entity, string $id, array $detail = []): void
    {
        self::exec(
            'INSERT INTO audit (at, user_name, action, entity, entity_id, detail) VALUES (?, ?, ?, ?, ?, ?)',
            [self::now(), mb_substr($user, 0, 190), $action, $entity, mb_substr($id, 0, 60), json_encode($detail, JSON_UNESCAPED_UNICODE)]
        );
    }
}
