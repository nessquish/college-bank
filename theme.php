<?php
declare(strict_types=1);

// Сохраняет выбор темы в cookie и возвращает на страницу, откуда пришёл пользователь.
$set  = $_GET['set'] ?? '';
$back = $_GET['back'] ?? 'index.php';

if (in_array($set, ['light', 'dark'], true)) {
    setcookie('theme', $set, [
        'expires'  => time() + 365 * 24 * 3600,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => false,   // нужна скрипту, который сбрасывает выбор при смене темы браузера
        'samesite' => 'Lax',
    ]);
}

// Переход только на известные страницы сайта.
$pages = ['index.php', 'login.php', 'register.php', 'dashboard.php', 'dashboard.php?edit=1', 'offers.php', 'requests.php'];
$offerPage = is_string($back) && preg_match(
    '/\Aoffers\.php\?(?:action=(?:mine|create)|(?:action=(?:edit|delete)&)?id=[1-9][0-9]*)\z/',
    $back
);
$catalogPage = is_string($back) && strlen($back) <= 1400 && preg_match(
    '/\Aoffers\.php\?(?:q|type|category|sort|dir|page)=[a-zA-Z0-9._~+%*-]*(?:&(?:q|type|category|sort|dir|page)=[a-zA-Z0-9._~+%*-]*){0,5}\z/',
    $back
);
$requestPage = is_string($back) && preg_match('/\A(?:requests|login|register)\.php\?offer=[1-9][0-9]*\z/', $back);
header('Location: ' . (in_array($back, $pages, true) || $offerPage || $catalogPage || $requestPage ? $back : 'index.php'));
exit;
