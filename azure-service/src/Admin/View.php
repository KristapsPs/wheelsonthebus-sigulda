<?php
declare(strict_types=1);

namespace SigTr\Admin;

/** Minimāla veidņu sistēma. Visa izvade caur e() (htmlspecialchars), JSON datiem - json() ar HEX aizsardzību. */
final class View
{
    public static function e($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function json($v): string
    {
        return (string) json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    }

    public static function render(string $tpl, array $vars): string
    {
        $e = [self::class, 'e'];
        extract($vars, EXTR_SKIP);
        ob_start();
        include __DIR__ . '/views/' . basename($tpl) . '.php';
        $content = (string) ob_get_clean();
        ob_start();
        include __DIR__ . '/views/layout.php';
        return (string) ob_get_clean();
    }
}
