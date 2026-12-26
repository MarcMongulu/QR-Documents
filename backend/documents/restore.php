<?php

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Méthode non autorisée.');
}

if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    http_response_code(403);
    exit('Requête non autorisée.');
}

$documentId = filter_input(
    INPUT_POST,
    'document_id',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$documentId) {
    http_response_code(400);
    exit('Document invalide.');
}

$adminId = (int) $_SESSION['admin_id'];

try {

    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "SELECT id, folder_id
         FROM documents
         WHERE id = :id
         AND admin_id = :admin_id
         AND deleted_at IS NOT NULL
         FOR UPDATE"
    );

    $stmt->execute([
        'id' => $documentId,
        'admin_id' => $adminId
    ]);

    $document = $stmt->fetch();

    if (!$document) {
        $pdo->rollBack();
        header('Location: ../../web/admin/trash.php?error=document_not_found');
        exit;
    }

    // Vérifier si le dossier d'origine existe encore
    $folderId = $document['folder_id'];

    if ($folderId !== null) {

        $stmt = $pdo->prepare(
            "SELECT id FROM folders
             WHERE id = :id AND admin_id = :admin_id"
        );

        $stmt->execute([
            'id' => $folderId,
            'admin_id' => $adminId
        ]);

        if (!$stmt->fetch()) {
            $folderId = null;
        }
    }

    // Restaurer le document
    $stmt = $pdo->prepare(
        "UPDATE documents
         SET deleted_at = NULL,
             folder_id = :folder_id
         WHERE id = :id
         AND admin_id = :admin_id"
    );

    $stmt->execute([
        'folder_id' => $folderId,
        'id' => $documentId,
        'admin_id' => $adminId
    ]);

    $pdo->commit();

    header('Location: ../../web/admin/trash.php?success=restored');
    exit;

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    header('Location: ../../web/admin/trash.php?error=restore_failed');
    exit;
}
