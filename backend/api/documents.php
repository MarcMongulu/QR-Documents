<?php
require_once __DIR__ . '/common.php';
require_method('GET');
$adminId = require_admin($pdo);
$types = ['pdf' => ['pdf'], 'word' => ['doc', 'docx'], 'excel' => ['xls', 'xlsx', 'csv'],
    'powerpoint' => ['ppt', 'pptx'], 'texte' => ['txt'], 'images' => ['jpg', 'jpeg', 'png']];
$where = 'd.admin_id = ? AND d.deleted_at IS NULL';
$params = [$adminId];
$q = trim((string) ($_GET['q'] ?? ''));
if ($q !== '') { $where .= ' AND d.original_name LIKE ?'; $params[] = '%' . addcslashes($q, '%_\\') . '%'; }
$type = (string) ($_GET['type'] ?? '');
if (isset($types[$type])) {
    $where .= ' AND d.extension IN (' . implode(',', array_fill(0, count($types[$type]), '?')) . ')';
    array_push($params, ...$types[$type]);
}
$offset = (max(1, min(10000, (int) ($_GET['page'] ?? 1))) - 1) * 20;
$stmt = $pdo->prepare("SELECT d.id, d.original_name AS name, d.extension, d.file_size AS size,
    d.created_at, f.name AS folder
    FROM documents d LEFT JOIN folders f ON f.id = d.folder_id AND f.admin_id = d.admin_id
    WHERE $where ORDER BY d.created_at DESC, d.id DESC LIMIT 21 OFFSET $offset");
$stmt->execute($params);
$rows = $stmt->fetchAll();
respond(['documents' => array_slice($rows, 0, 20), 'more' => count($rows) > 20]);
