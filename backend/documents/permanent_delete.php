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
        "SELECT id, storage_path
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

    // Supprimer son enregistrement
    $stmt = $pdo->prepare(
        "DELETE FROM documents WHERE id = :id AND admin_id = :admin_id AND deleted_at IS NOT NULL"
    );
    $stmt->execute(['id' => $documentId, 'admin_id' => $adminId]);
    $pdo->commit();
    // Le fichier n'est effacé qu'après l'enregistrement
    require_once __DIR__ . '/../shares/lib.php';
    foreach ([$document] as $item) {
        $filePath = stored_file($item['storage_path']);
        if ($filePath !== null && !unlink($filePath)) {
            error_log('Fichier non supprimé : ' . $item['storage_path']);
        }
    }
    header('Location: ../../web/admin/trash.php?success=permanently_deleted');
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    header('Location: ../../web/admin/trash.php?error=delete_failed');
    exit;
}
