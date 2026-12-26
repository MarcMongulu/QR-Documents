<?php
require_once __DIR__ . '/common.php';
$adminId = require_admin($pdo);
function q(string $sql, array $p = []): PDOStatement
{
    global $pdo;
    $s = $pdo->prepare($sql);
    $s->execute($p);
    return $s;
}
$cols = 'id, original_name AS name, extension, file_size AS size';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $view = $_GET['view'] ?? 'home';
    if ($view === 'home') {
        $count = fn($sql) => (int) q($sql, [$adminId])->fetchColumn();
        $recent = q("SELECT title, DATE_FORMAT(created_at, '%d/%m/%Y') AS date,
            (revoked_at IS NULL AND disabled_at IS NULL AND (expires_at IS NULL OR expires_at > NOW())
            AND EXISTS (SELECT 1 FROM documents d WHERE d.id = shares.document_id AND d.deleted_at IS NULL)) AS active
            FROM shares WHERE admin_id = ? ORDER BY created_at DESC, id DESC LIMIT 5", [$adminId])->fetchAll();
        respond([
            'recent' => $recent,
            'super' => q("SELECT 1 FROM admins WHERE id = ? AND role = 'super'", [$adminId])->fetchColumn() !== false,
            'documents' => $count('SELECT COUNT(*) FROM documents WHERE admin_id = ? AND deleted_at IS NULL'),
            'folders' => $count('SELECT COUNT(*) FROM folders WHERE admin_id = ?'),
            'shares' => $count('SELECT COUNT(*) FROM shares WHERE admin_id = ? AND public_token IS NOT NULL AND revoked_at IS NULL AND disabled_at IS NULL AND (expires_at IS NULL OR expires_at > NOW()) AND EXISTS (SELECT 1 FROM documents d WHERE d.id = shares.document_id AND d.deleted_at IS NULL)'),
            'trash' => $count('SELECT COUNT(*) FROM documents WHERE admin_id = ? AND deleted_at IS NOT NULL'),
        ]);
    }
    if ($view === 'folders') {
        $id = (int) ($_GET['id'] ?? 0) ?: null;
        respond([
            'folders' => q('SELECT id, name FROM folders WHERE admin_id = ? AND parent_id <=> ? ORDER BY name', [$adminId, $id])->fetchAll(),
            'documents' => q("SELECT $cols FROM documents WHERE admin_id = ? AND folder_id <=> ? AND deleted_at IS NULL ORDER BY original_name", [$adminId, $id])->fetchAll(),
        ]);
    }
    if ($view === 'trash') {
        respond(['documents' => q("SELECT $cols FROM documents WHERE admin_id = ? AND deleted_at IS NOT NULL ORDER BY deleted_at DESC", [$adminId])->fetchAll()]);
    }
    if ($view === 'shares') {
        $rows = q('SELECT s.id, s.title, s.public_token, s.disabled_at IS NOT NULL AS disabled,
            (s.expires_at IS NOT NULL AND s.expires_at <= NOW()) AS expired, s.view_count, s.download_count
            FROM shares s JOIN documents d ON d.id = s.document_id AND d.deleted_at IS NULL
            WHERE s.admin_id = ? AND s.public_token IS NOT NULL AND s.revoked_at IS NULL ORDER BY s.id DESC', [$adminId])->fetchAll();
        foreach ($rows as &$r) {
            $r['url'] = share_url($r['public_token']);
            unset($r['public_token']);
        }
        respond(['shares' => $rows]);
    }
    respond(['error' => 'Demande inconnue.'], 404);
}

require_method('POST');
$action = $_POST['action'] ?? '';
$id = (int) ($_POST['id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$validName = $name !== '' && mb_strlen($name) <= 150 && !preg_match('#[/\\\\]#', $name);
$ownsFolder = fn($f) => (bool) q('SELECT 1 FROM folders WHERE id = ? AND admin_id = ?', [$f, $adminId])->fetchColumn();
$done = function (PDOStatement $s) {
    $s->rowCount() ? respond(['ok' => true]) : respond(['error' => 'Opération impossible.'], 422);
};

switch ($action) {
    case 'folder_create':
        if (!$validName || ($id && !$ownsFolder($id))) { respond(['error' => 'Nom invalide.'], 422); }
        $done(q('INSERT INTO folders (admin_id, parent_id, name) VALUES (?, ?, ?)', [$adminId, $id ?: null, $name]));
    case 'folder_rename':
        if (!$validName) { respond(['error' => 'Nom invalide.'], 422); }
        $done(q('UPDATE folders SET name = ? WHERE id = ? AND admin_id = ?', [$name, $id, $adminId]));
    case 'folder_delete':
        $used = q('SELECT (SELECT COUNT(*) FROM folders WHERE parent_id = ? AND admin_id = ?)
            + (SELECT COUNT(*) FROM documents WHERE folder_id = ? AND admin_id = ? AND deleted_at IS NULL)',
            [$id, $adminId, $id, $adminId])->fetchColumn();
        if ($used) { respond(['error' => 'Ce dossier n’est pas vide.'], 422); }
        $done(q('DELETE FROM folders WHERE id = ? AND admin_id = ?', [$id, $adminId]));
    case 'trash':
        $done(q('UPDATE documents SET deleted_at = NOW() WHERE id = ? AND admin_id = ? AND deleted_at IS NULL', [$id, $adminId]));
    case 'restore':
        $done(q('UPDATE documents d LEFT JOIN folders f ON f.id = d.folder_id AND f.admin_id = d.admin_id
            SET d.deleted_at = NULL, d.folder_id = f.id WHERE d.id = ? AND d.admin_id = ? AND d.deleted_at IS NOT NULL', [$id, $adminId]));
    case 'delete':
        $relative = q('SELECT storage_path FROM documents WHERE id = ? AND admin_id = ? AND deleted_at IS NOT NULL', [$id, $adminId])->fetchColumn();
        $s = q('DELETE FROM documents WHERE id = ? AND admin_id = ? AND deleted_at IS NOT NULL', [$id, $adminId]);
        if ($s->rowCount() && ($path = stored_file($relative))) { unlink($path); }
        $done($s);
    case 'share':
        $doc = q('SELECT original_name FROM documents WHERE id = ? AND admin_id = ? AND deleted_at IS NULL', [$id, $adminId])->fetchColumn();
        if ($doc === false) { respond(['error' => 'Document introuvable.'], 404); }
        $token = q('SELECT public_token FROM shares WHERE admin_id = ? AND document_id = ? AND revoked_at IS NULL
            AND public_token IS NOT NULL AND (expires_at IS NULL OR expires_at > NOW()) LIMIT 1', [$adminId, $id])->fetchColumn();
        $days = in_array($name, ['0', '1', '7', '30'], true) ? (int) $name : 7;
        if (!$token) {
            $token = bin2hex(random_bytes(32));
            q("INSERT INTO shares (admin_id, document_id, title, public_token, expires_at)
                VALUES (?, ?, ?, ?, " . ($days ? "NOW() + INTERVAL $days DAY" : 'NULL') . ")", [$adminId, $id, mb_substr($doc, 0, 150), $token]);
        }
        respond(['url' => share_url($token)]);
    case 'toggle':
        $done(q('UPDATE shares SET disabled_at = IF(disabled_at IS NULL, NOW(), NULL) WHERE id = ? AND admin_id = ? AND revoked_at IS NULL', [$id, $adminId]));
    case 'revoke':
        $done(q('UPDATE shares SET revoked_at = NOW() WHERE id = ? AND admin_id = ? AND revoked_at IS NULL', [$id, $adminId]));
}
respond(['error' => 'Action inconnue.'], 404);
