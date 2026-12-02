<?php
/**
 * Ģenerē jaunu API atslēgu WordPress spraudnim. Atslēgu ievada WordPress (wp-config.php konstante SIG_TR_API_KEY),
 * bet Azure konfigurācijā (API_KEY_SHA256) ievada TIKAI jaucējvērtību. Atslēga netiek saglabāta nekur citur.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
$key = 'sigtr_' . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
echo "API atslēga (WordPress, wp-config.php):\n  define( 'SIG_TR_API_KEY', '$key' );\n\n";
echo "Jaucējvērtība (Azure App Service → API_KEY_SHA256):\n  " . hash('sha256', $key) . "\n";
