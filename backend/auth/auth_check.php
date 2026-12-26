<?php
require_once __DIR__ . '/../config/app.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header('Location: ' . BASE_PATH . '/web/connexion.html');
    exit;
}

// Le compte doit toujours exister ; on lit aussi son rôle
require_once __DIR__ . '/../config/database.php';
$check = $pdo->prepare('SELECT * FROM admins WHERE id = ?');
$check->execute([$_SESSION['admin_id']]);
$account = $check->fetch(PDO::FETCH_ASSOC);
if (!$account) {
    session_destroy();
    header('Location: ' . BASE_PATH . '/web/connexion.html');
    exit;
}
$_SESSION['is_super'] = ($account['role'] ?? '') === 'super';
