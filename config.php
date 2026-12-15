<?php
declare(strict_types=1);

// Часовой пояс отображения дат (в базе время хранится в UTC).
date_default_timezone_set('Asia/Novosibirsk');

// ---------- Сессия ----------
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');

session_set_cookie_params([
    'lifetime' => 0,          // cookie живёт до закрытия браузера
    'path'     => '/',
    'secure'   => $isHttps,   // Secure при HTTPS
    'httponly' => true,       // недоступна из JavaScript
    'samesite' => 'Lax',
]);
session_start();

// ---------- База данных SQLite ----------
require_once __DIR__ . '/config/database.php';
$pdo = getPdo();

// Схема БД по заданию: users, categories, offers, requests.
$pdo->exec('
    CREATE TABLE IF NOT EXISTS users (
        id            INTEGER PRIMARY KEY AUTOINCREMENT,
        name          TEXT NOT NULL,
        email         TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        bio           TEXT NOT NULL DEFAULT \'\',
        skills        TEXT NOT NULL DEFAULT \'\',
        created_at    TEXT NOT NULL DEFAULT (datetime(\'now\'))
    );
    CREATE TABLE IF NOT EXISTS categories (
        id   INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE
    );
    CREATE TABLE IF NOT EXISTS offers (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        category_id INTEGER REFERENCES categories(id),
        title       TEXT NOT NULL,
        description TEXT NOT NULL DEFAULT \'\',
        status      TEXT NOT NULL DEFAULT \'active\',
        type        TEXT NOT NULL DEFAULT \'help\',
        created_at  TEXT,
        updated_at  TEXT
    );
    CREATE TABLE IF NOT EXISTS requests (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        offer_id   INTEGER NOT NULL REFERENCES offers(id) ON DELETE CASCADE,
        sender_id  INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        receiver_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        message    TEXT NOT NULL DEFAULT \'\',
        status     TEXT NOT NULL DEFAULT \'pending\',
        created_at TEXT NOT NULL DEFAULT (datetime(\'now\')),
        updated_at TEXT
    );
');

// Переносим существующие базы на актуальную схему без пересоздания таблиц.
$requiredColumns = [
    'users' => ['bio' => "TEXT NOT NULL DEFAULT ''", 'skills' => "TEXT NOT NULL DEFAULT ''"],
    'offers' => ['type' => "TEXT NOT NULL DEFAULT 'help'", 'created_at' => 'TEXT', 'updated_at' => 'TEXT'],
];
foreach ($requiredColumns as $table => $definitions) {
    $columns = $pdo->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!array_diff_key($definitions, array_flip($columns))) {
        continue;
    }

    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $columns = $pdo->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_COLUMN, 1);
        foreach (array_diff_key($definitions, array_flip($columns)) as $column => $definition) {
            $pdo->exec("ALTER TABLE $table ADD COLUMN $column $definition");
        }
        $pdo->exec('COMMIT');
    } catch (Throwable $error) {
        $pdo->exec('ROLLBACK');
        throw $error;
    }
}

// В старой схеме user_id обозначал отправителя, а получатель хранится в offers.
$requestColumns = $pdo->query('PRAGMA table_info(requests)')->fetchAll(PDO::FETCH_COLUMN, 1);
if (in_array('user_id', $requestColumns, true)) {
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $requestColumns = $pdo->query('PRAGMA table_info(requests)')->fetchAll(PDO::FETCH_COLUMN, 1);
        if (in_array('user_id', $requestColumns, true)) {
            $pdo->exec('ALTER TABLE requests RENAME COLUMN user_id TO sender_id');
            $pdo->exec('ALTER TABLE requests ADD COLUMN receiver_id INTEGER REFERENCES users(id) ON DELETE CASCADE');
            $pdo->exec('ALTER TABLE requests ADD COLUMN updated_at TEXT');
            $pdo->exec('UPDATE requests SET receiver_id = (SELECT user_id FROM offers WHERE id = requests.offer_id)');
            $pdo->exec("UPDATE requests SET status = 'pending' WHERE status = 'new'");
        }
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_requests_offer_sender ON requests(offer_id, sender_id)');
        $pdo->exec('COMMIT');
    } catch (Throwable $error) {
        $pdo->exec('ROLLBACK');
        throw $error;
    }
}
$pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_requests_offer_sender ON requests(offer_id, sender_id)');
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_offers_catalog ON offers(status, created_at DESC, id DESC)');
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_offers_owner ON offers(user_id, created_at DESC, id DESC)');
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_requests_sender ON requests(sender_id)');
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_requests_receiver ON requests(receiver_id)');

// Начальные категории (добавляются один раз).
if ((int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn() === 0) {
    $ins = $pdo->prepare('INSERT INTO categories (name) VALUES (:name)');
    foreach (['Программирование', 'Дизайн', 'Математика', 'Языки', 'Другое'] as $c) {
        $ins->execute([':name' => $c]);
    }
}
