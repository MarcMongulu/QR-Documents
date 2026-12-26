<?php

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';

// Accepter uniquement POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Méthode non autorisée.');
}

// Vérifier le jeton CSRF
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    http_response_code(403);
    exit('Requête non autorisée.');
}

$adminId = $_SESSION['admin_id'];
$name = trim($_POST['name'] ?? '');
$parentId = $_POST['parent_id'] ?? '';

// Vérifier le nom
if ($name === '' || mb_strlen($name) > 190) {
    header('Location: ../../web/admin/folders.php?error=name');
    exit;
}

// Vérifier le dossier parent
$parentId = $parentId === '' ? null : filter_var(
    $parentId,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($parentId === false) {
    header('Location: ../../web/admin/folders.php?error=parent');
    exit;
}

if ($parentId !== null) {
    $checkParent = $pdo->prepare(
        "SELECT id FROM folders
         WHERE id = :id AND admin_id = :admin_id"
    );

    $checkParent->execute([
        'id' => $parentId,
        'admin_id' => $adminId
    ]);

    if (!$checkParent->fetch()) {
        header('Location: ../../web/admin/folders.php?error=parent');
        exit;
    }
}

// Éviter les doublons dans un même emplacement
$checkName = $pdo->prepare(
    "SELECT id FROM folders
     WHERE admin_id = :admin_id
     AND parent_id <=> :parent_id
     AND name = :name
     LIMIT 1"
);

$checkName->execute([
    'admin_id' => $adminId,
    'parent_id' => $parentId,
    'name' => $name
]);

if ($checkName->fetch()) {
    header('Location: ../../web/admin/folders.php?error=duplicate');
    exit;
}

// Créer le dossier
$insert = $pdo->prepare(
    "INSERT INTO folders (admin_id, parent_id, name)
     VALUES (:admin_id, :parent_id, :name)"
);

$insert->execute([
    'admin_id' => $adminId,
    'parent_id' => $parentId,
    'name' => $name
]);

$destination = '../../web/admin/folders.php';

if ($parentId !== null) {
    $destination .= '?id=' . $parentId . '&success=created';
} else {
    $destination .= '?success=created';
}

header('Location: ' . $destination);
exit;
