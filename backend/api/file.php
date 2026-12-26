<?php
require_once __DIR__ . '/common.php';
require_method('GET');
$adminId = require_admin($pdo);
$stmt = $pdo->prepare('SELECT storage_path, mime_type FROM documents WHERE id = ?
    AND ((admin_id = ? AND deleted_at IS NULL)
    OR EXISTS (SELECT 1 FROM admins WHERE admins.id = ? AND role = \'super\'))');
$stmt->execute([(int) ($_GET['id'] ?? 0), $adminId, $adminId]);
$doc = $stmt->fetch();
$path = $doc ? stored_file($doc['storage_path']) : null;
if (!$path) { respond(['error' => 'Document introuvable.'], 404); }
while (ob_get_level()) { ob_end_clean(); }
header('Content-Type: ' . $doc['mime_type']);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
