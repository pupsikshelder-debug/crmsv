<?php
define('DB_HOST', 'localhost');
define('DB_NAME', 'ggmgada3gm');
define('DB_USER', 'ggmgada3gm');
define('DB_PASS', 'Q1212qki');

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    die("Ошибка подключения к БД: " . $e->getMessage());
}
?>