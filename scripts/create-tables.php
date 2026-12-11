<?php
// Creates every table the bot needs. Run once from the command line: php scripts/create-tables.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../webhook/database.php';

$pdo->exec("CREATE TABLE IF NOT EXISTS users (
    userid      BIGINT PRIMARY KEY,
    lang        VARCHAR(10) NOT NULL DEFAULT 'en',
    is_member   TINYINT(1)  NOT NULL DEFAULT 0,
    search_mode VARCHAR(10) NOT NULL DEFAULT 'track',
    `filter`    VARCHAR(10) NOT NULL DEFAULT 'default',
    search      LONGTEXT NULL,
    album       LONGTEXT NULL,
    `user`      LONGTEXT NULL,
    album_menu  LONGTEXT NULL,
    user_info   LONGTEXT NULL,
    search_id   BIGINT NULL,
    usermenu_id BIGINT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS audios (
    id         BIGINT PRIMARY KEY,
    file_id    VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

echo "Tables are ready";
