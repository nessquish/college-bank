<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
set_exception_handler(static function (Throwable $error): void {
    error_log((string) $error);
    http_response_code(500);
    echo 'Произошла ошибка. Попробуй позже.';
});

require __DIR__ . '/config.php';
require __DIR__ . '/functions.php';
require __DIR__ . '/layout.php';
