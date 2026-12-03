<?php
/**
 * Vienīgais PHP ieejas punkts. Statiskie faili (assets/) tiek pasniegti tieši no tīmekļa servera.
 * APP_ROLE: api (publiskais lasīšanas API ar atslēgu), admin (plānotājs aiz Entra ID), all (tikai izstrādei).
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use SigTr\Config;
use SigTr\Http\Response;

set_exception_handler(static function (\Throwable $e): void {
    error_log('[sigtr] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    Response::error(500, 'Iekšēja kļūda.');
});

$method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$path = $path === '' ? '/' : rtrim($path, '/');
$path = $path === '' ? '/' : $path;
$role = Config::get('APP_ROLE', 'api');

if (strlen((string) ($_SERVER['REQUEST_URI'] ?? '')) > 2048) {
    Response::error(414, 'Pārāk garš URI.');
    exit;
}
if ($path === '/healthz') {
    Response::json(['ok' => true], 200, ['Cache-Control: no-store']);
    exit;
}
if ($path === '/api/v1/walk' && in_array($role, ['api', 'all'], true)) {
    \SigTr\Http\Walk::handle($method, $_GET, $_SERVER);
    exit;
}
if (str_starts_with($path, '/api/') && in_array($role, ['api', 'all'], true)) {
    \SigTr\Http\Api::handle($method, $path, $_GET, $_SERVER);
    exit;
}
if (($path === '/admin' || str_starts_with($path, '/admin/')) && in_array($role, ['admin', 'all'], true)) {
    $raw = '';
    if ($method === 'POST' && str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        $raw = (string) file_get_contents('php://input', false, null, 0, 2097152);
    }
    \SigTr\Admin\Controller::handle($method, $path, $_GET, $_POST, $_FILES, $_SERVER, $raw);
    exit;
}
if ($path === '/' && $role === 'admin') {
    Response::redirect('/admin');
    exit;
}
Response::error(404, 'Nav atrasts.');
