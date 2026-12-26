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

$adminId = (int) $_SESSION['admin_id'];

try {

    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "SELECT id, storage_path
         FROM documents
         WHERE admin_id = :admin_id
         AND deleted_at IS NOT NULL
         FOR UPDATE"
    );

    $stmt->execute(['admin_id' => $adminId]);

    $documents = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        "DELETE FROM documents WHERE admin_id = :admin_id AND deleted_at IS NOT NULL"
    );
    $stmt->execute(['admin_id' => $adminId]);
    $pdo->commit();
    // Le fichier n'est effacé qu'après l'enregistrement
    require_once __DIR__ . '/../shares/lib.php';
    foreach ($documents as $item) {
        $filePath = stored_file($item['storage_path']);
        if ($filePath !== null && !unlink($filePath)) {
            error_log('Fichier non supprimé : ' . $item['storage_path']);
        }
    }
    header('Location: ../../web/admin/trash.php?success=emptied');
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    header('Location: ../../web/admin/trash.php?error=empty_failed');
    exit;
}
