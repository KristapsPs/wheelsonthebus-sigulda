<?php
// Izveido tabulas (idempotenti). Lietošana: php bin/migrate.php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
if (PHP_SAPI !== 'cli') { exit(1); }
\SigTr\Db::migrate();
echo "Shēma gatava (" . \SigTr\Db::driver() . ").\n";
