<?php
require_once __DIR__ . '/common.php';
require_method('POST');
$pdo->prepare('DELETE FROM api_tokens WHERE token_hash = ?')
    ->execute([hash('sha256', $_SERVER['HTTP_X_AUTH_TOKEN'] ?? '')]);
respond(['ok' => true]);
