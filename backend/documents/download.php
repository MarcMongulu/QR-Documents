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

// Vérifier le chemin de stockage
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

// Vérifier le type MIME réel
$finfo = new finfo(FILEINFO_MIME_TYPE);
$actualMime = $finfo->file($filePath);

if (
    $actualMime === false ||
    $actualMime !== $document['mime_type']
) {
    http_response_code(403);
    exit('Type de fichier invalide.');
}

$filename = basename($document['original_name']);

header('Content-Type: application/octet-stream');
header('Content-Length: ' . filesize($filePath));

header(
    'Content-Disposition: attachment; filename="document"; filename*=UTF-8\'\'' .
    rawurlencode($filename)
);

header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, no-cache, must-revalidate');

readfile($filePath);
exit;
