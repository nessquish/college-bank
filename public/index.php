<?php
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$pages = [
    '/' => 'index.php',
    '/index.php' => 'index.php',
    '/login.php' => 'login.php',
    '/register.php' => 'register.php',
    '/logout.php' => 'logout.php',
    '/dashboard.php' => 'dashboard.php',
    '/offers.php' => 'offers.php',
    '/requests.php' => 'requests.php',
    '/theme.php' => 'theme.php',
];
$project = dirname(__DIR__);

if (is_string($path) && isset($pages[$path])) {
    require $project . '/' . $pages[$path];
} elseif ($path === '/style.css') {
    header('Content-Type: text/css; charset=UTF-8');
    readfile($project . '/style.css');
} else {
    http_response_code(404);
    echo 'Страница не найдена.';
}
