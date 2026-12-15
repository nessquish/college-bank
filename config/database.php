<?php
declare(strict_types=1);

function getPdo(): PDO
{
    $dataDir = dirname(__DIR__) . '/data';
    if (!is_dir($dataDir)) {
        mkdir($dataDir, 0775, true);
    }

    $dsn = 'sqlite:' . $dataDir . '/college_bank.sqlite';
    $pdo = class_exists(\Pdo\Sqlite::class) ? new \Pdo\Sqlite($dsn) : new PDO($dsn);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}
