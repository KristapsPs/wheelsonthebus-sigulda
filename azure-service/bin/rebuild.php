<?php
// Pārbūvē API atbildi (network_cache) no GTFS momentuzņēmuma un plānotāja datiem.
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
if (PHP_SAPI !== 'cli') { exit(1); }
print_r(\SigTr\Network\Builder::rebuild());
