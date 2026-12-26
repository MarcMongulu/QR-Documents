<?php
require_once __DIR__ . '/../config/app.php';

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';

$adminId = (int) $_SESSION['admin_id'];

$documentId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$documentId) {
    http_response_code(400);
    exit('Document invalide.');
}

// Récupérer uniquement un document appartenant à l'administrateur
$stmt = $pdo->prepare(
    "SELECT original_name, storage_path, mime_type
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
    http_response_code(404);
    exit('Document introuvable.');
}

// Seuls les PDF et les images peuvent être consultés
$allowedInlineTypes = [
    'application/pdf',
    'image/jpeg',
    'image/png'
];

$storageRoot = realpath(STORAGE_ROOT);

if ($storageRoot === false) {
    http_response_code(500);
    exit('Stockage indisponible.');
}

$relativePath = str_replace(
    ['/', '\\'],
    DIRECTORY_SEPARATOR,
    $document['storage_path']
);

if (
    str_contains($relativePath, '..') ||
    str_starts_with($relativePath, DIRECTORY_SEPARATOR)
) {
    http_response_code(403);
    exit('Chemin non autorisé.');
}

$filePath = realpath(
    $storageRoot . DIRECTORY_SEPARATOR . $relativePath
);

$prefix = $storageRoot . DIRECTORY_SEPARATOR;

if (
    $filePath === false ||
    strncasecmp($filePath, $prefix, strlen($prefix)) !== 0 ||
    !is_file($filePath) ||
    !is_readable($filePath)
) {
    http_response_code(404);
    exit('Fichier introuvable.');
}

// Vérifier le véritable type MIME
$finfo = new finfo(FILEINFO_MIME_TYPE);
$actualMime = $finfo->file($filePath);

if (
    !in_array($actualMime, $allowedInlineTypes, true) ||
    $actualMime !== $document['mime_type']
) {
    http_response_code(403);
    exit('Consultation non autorisée pour ce format.');
}

$filename = basename($document['original_name']);

header('Content-Type: ' . $actualMime);
header('Content-Length: ' . filesize($filePath));
header(
    'Content-Disposition: inline; filename="document"; filename*=UTF-8\'\'' .
    rawurlencode($filename)
);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, no-cache, must-revalidate');

readfile($filePath);
exit;
