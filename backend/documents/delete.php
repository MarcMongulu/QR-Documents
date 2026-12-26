<?php

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Méthode non autorisée.');
}

// Vérification CSRF
$csrfToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrfToken) ||
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $csrfToken)
) {
    http_response_code(403);
    exit('Requête non autorisée.');
}

// Vérification de l'identifiant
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

    // Vérifier que le document appartient à cet administrateur
    $stmt = $pdo->prepare(
        "SELECT id, folder_id
         FROM documents
         WHERE id = :id
         AND admin_id = :admin_id
         AND deleted_at IS NULL"
    );

    $stmt->execute([
        'id' => $documentId,
        'admin_id' => $adminId
    ]);

    $document = $stmt->fetch();

    if (!$document) {
        header('Location: ../../web/admin/folders.php?error=document_not_found');
        exit;
    }

    // Suppression logique
    $stmt = $pdo->prepare(
        "UPDATE documents
         SET deleted_at = CURRENT_TIMESTAMP
         WHERE id = :id
         AND admin_id = :admin_id
         AND deleted_at IS NULL"
    );

    $stmt->execute([
        'id' => $documentId,
        'admin_id' => $adminId
    ]);

    // Retourner dans le dossier d'origine
    $destination = '../../web/admin/folders.php';

    if ($document['folder_id'] !== null) {
        $destination .= '?id=' . (int) $document['folder_id'];
    }

    $separator = strpos($destination, '?') !== false ? '&' : '?';

    if (($_POST['return'] ?? '') === 'documents') {
        $destination = '../../web/admin/documents.php';
        $separator = '?';
    }
    header('Location: ' . $destination . $separator . 'success=document_deleted');
    exit;

} catch (PDOException $e) {

    error_log($e->getMessage());

    header('Location: ../../web/admin/folders.php?error=document_delete_failed');
    exit;
}
