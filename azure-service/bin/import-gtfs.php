<?php
/**
 * Ikdienas GTFS imports + API datu pārbūve. Palaiž Azure WebJob (triggered, CRON "0 10 3 * * *") vai cron.
 * Lietošana: php bin/import-gtfs.php [ceļš/uz/gtfs.zip]   (bez argumenta - lejupielādē no ATD)
 */
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
if (PHP_SAPI !== 'cli') { exit(1); }
\SigTr\Db::migrate();
$res = \SigTr\Jobs::importGtfs('cron', $argv[1] ?? '');
echo $res['message'] . "\n";
exit($res['ok'] ? 0 : 1);
