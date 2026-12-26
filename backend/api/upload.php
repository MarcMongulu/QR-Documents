<?php
require_once __DIR__ . '/common.php';
require_method('POST');
$adminId = require_admin($pdo);
$file = $_FILES['document'] ?? null;
if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] <= 0 || $file['size'] > 10 * 1024 * 1024) {
    respond(['error' => 'Fichier absent ou supérieur à 10 Mo.'], 422);
}
$office = 'application/vnd.openxmlformats-officedocument.';
$allowed = ['pdf' => ['application/pdf'], 'doc' => ['application/msword'],
    'docx' => [$office . 'wordprocessingml.document'], 'xls' => ['application/vnd.ms-excel'],
    'xlsx' => [$office . 'spreadsheetml.sheet'], 'ppt' => ['application/vnd.ms-powerpoint'],
    'pptx' => [$office . 'presentationml.presentation'], 'txt' => ['text/plain'],
    'csv' => ['text/csv', 'text/plain', 'application/vnd.ms-excel'],
    'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png']];
$name = basename($file['name']);
$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
if (!in_array($mime, $allowed[$ext] ?? [], true)) { respond(['error' => 'Format non autorisé.'], 422); }
$folder = (int) ($_POST['folder_id'] ?? 0) ?: null;
if ($folder) {
    $check = $pdo->prepare('SELECT 1 FROM folders WHERE id = ? AND admin_id = ?');
    $check->execute([$folder, $adminId]);
    if (!$check->fetchColumn()) { respond(['error' => 'Dossier introuvable.'], 404); }
}
$dir = STORAGE_ROOT . '/admin_' . $adminId;
if (!is_dir($dir)) { mkdir($dir, 0750, true); }
$stored = bin2hex(random_bytes(24)) . '.' . $ext;
if (!move_uploaded_file($file['tmp_name'], "$dir/$stored")) { respond(['error' => 'Stockage impossible.'], 500); }
try {
    $pdo->prepare('INSERT INTO documents (admin_id, folder_id, original_name, stored_name, storage_path, mime_type, extension, file_size)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$adminId, $folder, $name, $stored, "admin_$adminId/$stored", $mime, $ext, $file['size']]);
} catch (PDOException $e) {
    unlink("$dir/$stored");
    throw $e;
}
respond(['ok' => true], 201);
