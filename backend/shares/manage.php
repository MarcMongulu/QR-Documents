<?php
require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Méthode non autorisée.');
}
$csrf = $_POST['csrf_token'] ?? '';
if (!is_string($csrf) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
    http_response_code(403);
    exit('Requête non autorisée.');
}
$adminId = (int) $_SESSION['admin_id'];
$action = $_POST['action'] ?? '';
$id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$back = '../../web/admin/shares.php';

try {
    if ($id && $action === 'create') {
        $stmt = $pdo->prepare('SELECT original_name FROM documents WHERE id = ? AND admin_id = ? AND deleted_at IS NULL');
        $stmt->execute([$id, $adminId]);
        $name = $stmt->fetchColumn();
        $days = (int) ($_POST['days'] ?? 0);
        if ($name === false || !in_array($days, [0, 1, 7, 30], true)) {
            header("Location: $back?error=1");
            exit;
        }
        // Un seul lien valide par document : réutiliser celui qui existe
        $stmt = $pdo->prepare('SELECT id FROM shares WHERE admin_id = ? AND document_id = ?
            AND revoked_at IS NULL AND public_token IS NOT NULL
            AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY id DESC LIMIT 1');
        $stmt->execute([$adminId, $id]);
        if ($existing = $stmt->fetchColumn()) {
            header("Location: $back?existing=1&show=" . $existing);
            exit;
        }
        $expires = $days ? "NOW() + INTERVAL $days DAY" : 'NULL';
        $pdo->prepare("INSERT INTO shares (admin_id, document_id, title, public_token, expires_at)
                       VALUES (?, ?, ?, ?, $expires)")
            ->execute([$adminId, $id, mb_substr($name, 0, 150), bin2hex(random_bytes(32))]);
        header("Location: $back?ok=1&show=" . $pdo->lastInsertId());
        exit;
    }
    $sql = [
        'toggle' => 'UPDATE shares SET disabled_at = IF(disabled_at IS NULL, NOW(), NULL)
                     WHERE id = ? AND admin_id = ? AND revoked_at IS NULL',
        'revoke' => 'UPDATE shares SET revoked_at = NOW() WHERE id = ? AND admin_id = ? AND revoked_at IS NULL',
    ][$action] ?? null;
    if ($id && $sql) {
        $pdo->prepare($sql)->execute([$id, $adminId]);
        header("Location: $back?ok=1");
        exit;
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
}
header("Location: $back?error=1");
