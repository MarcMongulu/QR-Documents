<?php

$host = 'localhost';
$dbname = 'qr_documents';
$username = 'root';
$password = '';

require_once __DIR__ . '/app.php';
if (defined('DB_HOST')) {
    [$host, $dbname, $username, $password] = [DB_HOST, DB_NAME, DB_USER, DB_PASSWORD];
}

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

} catch (PDOException $e) {
    error_log($e->getMessage());
    die("Erreur de connexion à la base de données.");
}
