<?php
require_once __DIR__ . '/common.php';
require_method('POST');
$identifier = trim((string) ($_POST['email'] ?? ''));
$password = (string) ($_POST['password'] ?? '');

// Même compteur que le site : 5 essais puis 15 minutes
$dir = STORAGE_ROOT . '/login_attempts';
if (!is_dir($dir)) { mkdir($dir, 0750, true); }
$file = $dir . '/' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '') . '.json';
$handle = fopen($file, 'c+');
if ($handle) {
    flock($handle, LOCK_EX);
    $data = json_decode(stream_get_contents($handle), true);
    if (!is_array($data) || time() - $data['last'] >= 900) { $data = ['count' => 0, 'last' => 0]; }
    if ($data['count'] >= 5) { respond(['error' => 'Trop d’essais. Réessayez dans 15 minutes.'], 429); }
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, json_encode(['count' => $data['count'] + 1, 'last' => time()]));
    fclose($handle);
}
$stmt = $pdo->prepare('SELECT id, username, password_hash FROM admins WHERE username = ? OR email = ? LIMIT 1');
$stmt->execute([$identifier, $identifier]);
$admin = $stmt->fetch();
if (!$admin || !password_verify($password, $admin['password_hash'])) {
    respond(['error' => 'Identifiant ou mot de passe incorrect.'], 401);
}
if (is_file($file)) { unlink($file); }
$token = bin2hex(random_bytes(32));
$pdo->prepare('INSERT INTO api_tokens VALUES (?, ?, NOW() + INTERVAL 30 DAY)')
    ->execute([hash('sha256', $token), $admin['id']]);
respond(['token' => $token, 'username' => $admin['username']]);
