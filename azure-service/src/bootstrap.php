<?php
/**
 * Sigulda Transports - Azure serviss. Ielāde, konfigurācija, kļūdu apstrāde.
 * Bez ārējām atkarībām (composer nav vajadzīgs): mazāk piegādes ķēdes risku.
 */
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
date_default_timezone_set('Europe/Riga');
mb_internal_encoding('UTF-8');

spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'SigTr\\', 6) !== 0) {
        return;
    }
    $path = __DIR__ . '/' . str_replace('\\', '/', substr($class, 6)) . '.php';
    if (is_file($path)) {
        require $path;
    }
});
