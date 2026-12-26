<?php
require_once __DIR__ . '/common.php';
$me = require_admin($pdo);
function q(string $sql, array $p = []): PDOStatement
{
    global $pdo;
    $s = $pdo->prepare($sql);
    $s->execute($p);
    return $s;
}
if (q('SELECT role FROM admins WHERE id = ?', [$me])->fetchColumn() !== 'super') {
    respond(['error' => 'Réservé au super administrateur.'], 403);
}
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    respond([
        'admins' => q('SELECT id, username, email, role FROM admins ORDER BY id')->fetchAll(),
        'documents' => q('SELECT d.id, d.original_name AS name, a.username FROM documents d
            JOIN admins a ON a.id = d.admin_id WHERE d.admin_id <> ? ORDER BY d.created_at DESC LIMIT 200', [$me])->fetchAll(),
    ]);
}
require_method('POST');
$action = $_POST['action'] ?? '';
$id = (int) ($_POST['id'] ?? 0);
if ($action === 'create') {
    $name = trim((string) ($_POST['username'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if ($name === '' || mb_strlen($name) > 50 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10) {
        respond(['error' => 'Nom, e-mail ou mot de passe (10 min.) invalide.'], 422);
    }
    if (q('SELECT 1 FROM admins WHERE username IN (?, ?) OR email IN (?, ?)', [$name, $email, $name, $email])->fetch()) {
        respond(['error' => 'Nom ou e-mail déjà utilisé.'], 422);
    }
    q('INSERT INTO admins (username, email, password_hash) VALUES (?, ?, ?)',
        [$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
    respond(['ok' => true]);
}
if ($action === 'delete_admin' && $id !== $me && q("SELECT 1 FROM admins WHERE id = ? AND role <> 'super'", [$id])->fetch()) {
    $paths = q('SELECT storage_path FROM documents WHERE admin_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $pdo->beginTransaction();
    foreach (['api_tokens', 'shares', 'documents', 'folders'] as $table) {
        q("DELETE FROM $table WHERE admin_id = ?", [$id]);
    }
    q('DELETE FROM admins WHERE id = ?', [$id]);
    $pdo->commit();
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    foreach ($paths as $relative) {
        if ($path = stored_file($relative)) { unlink($path); }
    }
    respond(['ok' => true]);
}
if ($action === 'delete_document') {
    $relative = q('SELECT storage_path FROM documents WHERE id = ?', [$id])->fetchColumn();
    if ($relative !== false) {
        q('DELETE FROM documents WHERE id = ?', [$id]);
        if ($path = stored_file($relative)) { unlink($path); }
        respond(['ok' => true]);
    }
}
respond(['error' => 'Opération impossible.'], 422);
