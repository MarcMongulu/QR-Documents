<?php

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Méthode non autorisée.');
}

// Vérification CSRF
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    http_response_code(403);
    exit('Requête non autorisée.');
}

$adminId = $_SESSION['admin_id'];

$folderId = filter_var(
    $_POST['folder_id'] ?? '',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$folderId) {
    http_response_code(400);
    exit('Identifiant de dossier invalide.');
}

// Vérifier que le dossier appartient à l'administrateur
$stmt = $pdo->prepare(
    "SELECT id, parent_id
     FROM folders
     WHERE id = :id AND admin_id = :admin_id"
);

$stmt->execute([
    'id' => $folderId,
    'admin_id' => $adminId
]);

$folder = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$folder) {
    http_response_code(404);
    exit('Dossier introuvable.');
}

// Déterminer où revenir après l'opération
$destination = '../../web/admin/folders.php';

if ($folder['parent_id'] !== null) {
    $destination .= '?id=' . (int)$folder['parent_id'];
}

function redirectFolder($destination, $parameter, $value) {
    $separator = strpos($destination, '?') === false ? '?' : '&';

    header(
        'Location: ' . $destination .
        $separator . $parameter . '=' . urlencode($value)
    );
    exit;
}

// Vérifier les sous-dossiers
$stmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM folders
     WHERE admin_id = :admin_id
     AND parent_id = :folder_id"
);

$stmt->execute([
    'admin_id' => $adminId,
    'folder_id' => $folderId
]);

$subfolderCount = (int)$stmt->fetchColumn();

if ($subfolderCount > 0) {
    redirectFolder($destination, 'error', 'has_subfolders');
}

// Vérifier les documents actifs
$stmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM documents
     WHERE admin_id = :admin_id
     AND folder_id = :folder_id
     AND deleted_at IS NULL"
);

$stmt->execute([
    'admin_id' => $adminId,
    'folder_id' => $folderId
]);

$documentCount = (int)$stmt->fetchColumn();

if ($documentCount > 0) {
    redirectFolder($destination, 'error', 'has_documents');
}

// Supprimer uniquement le dossier vide
$stmt = $pdo->prepare(
    "DELETE FROM folders
     WHERE id = :id AND admin_id = :admin_id"
);

$stmt->execute([
    'id' => $folderId,
    'admin_id' => $adminId
]);

if ($stmt->rowCount() !== 1) {
    redirectFolder($destination, 'error', 'delete_failed');
}

redirectFolder($destination, 'success', 'deleted');
