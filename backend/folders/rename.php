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

$name = trim($_POST['name'] ?? '');

$returnId = filter_var(
    $_POST['return_id'] ?? '',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($returnId === false) {
    $returnId = null;
}

if (!$folderId || $name === '' || mb_strlen($name) > 190) {
    http_response_code(400);
    exit('Informations invalides.');
}

// Vérifier le dossier et récupérer son parent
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

// Vérifier les doublons dans le même emplacement
$stmt = $pdo->prepare(
    "SELECT id
     FROM folders
     WHERE admin_id = :admin_id
     AND parent_id <=> :parent_id
     AND name = :name
     AND id != :folder_id
     LIMIT 1"
);

$stmt->execute([
    'admin_id' => $adminId,
    'parent_id' => $folder['parent_id'],
    'name' => $name,
    'folder_id' => $folderId
]);

if ($stmt->fetch()) {

    $destination = '../../web/admin/folders.php';

    if ($returnId) {
        $destination .= '?id=' . $returnId . '&error=duplicate_rename';
    } else {
        $destination .= '?error=duplicate_rename';
    }

    header('Location: ' . $destination);
    exit;
}

// Renommer
$stmt = $pdo->prepare(
    "UPDATE folders
     SET name = :name
     WHERE id = :id AND admin_id = :admin_id"
);

$stmt->execute([
    'name' => $name,
    'id' => $folderId,
    'admin_id' => $adminId
]);

// Retourner à l'emplacement précédent
$destination = '../../web/admin/folders.php';

if ($returnId) {
    $destination .= '?id=' . $returnId . '&success=renamed';
} else {
    $destination .= '?success=renamed';
}

header('Location: ' . $destination);
exit;
