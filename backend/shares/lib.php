<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

// Renvoie le partage valide (actif, non expiré, document présent) ou null
function find_share(PDO $pdo, $token): ?array
{
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $stmt = $pdo->prepare(
        "SELECT s.id, d.original_name, d.storage_path, d.mime_type, d.file_size, d.extension
         FROM shares s
         JOIN documents d ON d.id = s.document_id AND d.admin_id = s.admin_id
         WHERE s.public_token = ? AND s.revoked_at IS NULL AND s.disabled_at IS NULL
         AND (s.expires_at IS NULL OR s.expires_at > NOW())
         AND d.deleted_at IS NULL"
    );
    $stmt->execute([$token]);
    return $stmt->fetch() ?: null;
}

// Chemin réel du fichier, uniquement s'il est bien dans le stockage privé
function stored_file(string $relative): ?string
{
    $root = realpath(STORAGE_ROOT);
    if ($root === false || str_contains($relative, '..')) {
        return null;
    }
    $path = realpath($root . '/' . $relative);
    if ($path === false || !is_file($path)
        || strncasecmp($path, $root . DIRECTORY_SEPARATOR, strlen($root) + 1) !== 0) {
        return null;
    }
    return $path;
}
