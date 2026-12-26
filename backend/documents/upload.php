<?php
require_once __DIR__ . '/../config/app.php';

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';

$adminId = (int) $_SESSION['admin_id'];

// Fonction de retour vers la bibliothèque
function redirectUpload($folderId, $status) {
    $destination = '../../web/admin/folders.php';

    if ($folderId !== null) {
        $destination .= '?id=' . (int)$folderId . '&error=' . urlencode($status);
    } else {
        $destination .= '?error=' . urlencode($status);
    }

    header('Location: ' . $destination);
    exit;
}

// Vérifier la méthode HTTP
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Méthode non autorisée.');
}

// Récupérer le dossier de destination
$folderId = null;

if (isset($_POST['folder_id']) && $_POST['folder_id'] !== '') {
    $folderId = filter_var(
        $_POST['folder_id'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($folderId === false) {
        redirectUpload(null, 'invalid_folder');
    }
}

// Vérification CSRF
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    http_response_code(403);
    exit('Requête non autorisée.');
}

// Vérifier le fichier envoyé
if (!isset($_FILES['document'])) {
    redirectUpload($folderId, 'missing_file');
}

$file = $_FILES['document'];

if ($file['error'] !== UPLOAD_ERR_OK) {
    redirectUpload($folderId, 'upload_failed');
}

// Limite de 10 Mo
$maxSize = 10 * 1024 * 1024;

if ($file['size'] <= 0 || $file['size'] > $maxSize) {
    redirectUpload($folderId, 'invalid_size');
}

// Vérifier le dossier de destination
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
        redirectUpload(null, 'invalid_folder');
    }
}

// Extensions et types MIME autorisés
$allowedTypes = [
    'pdf'  => ['application/pdf'],
    'doc'  => ['application/msword'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
    'xls'  => ['application/vnd.ms-excel'],
    'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
    'ppt'  => ['application/vnd.ms-powerpoint'],
    'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
    'txt'  => ['text/plain'],
    'csv'  => ['text/csv', 'text/plain', 'application/vnd.ms-excel'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png']
];

// Vérifier l'extension
$originalName = basename($file['name']);
$extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

if (!isset($allowedTypes[$extension])) {
    redirectUpload($folderId, 'invalid_type');
}

// Vérifier le véritable type MIME
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mimeType = $finfo->file($file['tmp_name']);

if (!in_array($mimeType, $allowedTypes[$extension], true)) {
    redirectUpload($folderId, 'invalid_type');
}

// Préparer le stockage privé
$storageRoot = STORAGE_ROOT;
$adminDirectory = $storageRoot . '/admin_' . $adminId;

// Créer le dossier de l'administrateur si nécessaire
if (
    !is_dir($adminDirectory) &&
    !mkdir($adminDirectory, 0750, true)
) {
    redirectUpload($folderId, 'storage_error');
}

// Générer un nom de fichier aléatoire
$storedName = bin2hex(random_bytes(24)) . '.' . $extension;

$absolutePath = $adminDirectory . '/' . $storedName;
$relativePath = 'admin_' . $adminId . '/' . $storedName;

// Déplacer le fichier
if (!move_uploaded_file($file['tmp_name'], $absolutePath)) {
    redirectUpload($folderId, 'storage_error');
}

try {

    // Enregistrer les informations dans MySQL
    $stmt = $pdo->prepare(
        "INSERT INTO documents (
            admin_id,
            folder_id,
            original_name,
            stored_name,
            storage_path,
            mime_type,
            extension,
            file_size
        ) VALUES (
            :admin_id,
            :folder_id,
            :original_name,
            :stored_name,
            :storage_path,
            :mime_type,
            :extension,
            :file_size
        )"
    );

    $stmt->execute([
        'admin_id' => $adminId,
        'folder_id' => $folderId,
        'original_name' => $originalName,
        'stored_name' => $storedName,
        'storage_path' => $relativePath,
        'mime_type' => $mimeType,
        'extension' => $extension,
        'file_size' => $file['size']
    ]);

} catch (PDOException $e) {

    // Supprimer le fichier si l'enregistrement échoue
    if (is_file($absolutePath)) {
        unlink($absolutePath);
    }

    error_log($e->getMessage());

    redirectUpload($folderId, 'database_error');
}

// Retourner à la bibliothèque
$destination = '../../web/admin/folders.php';

if ($folderId !== null) {
    $destination .= '?id=' . $folderId . '&success=uploaded';
} else {
    $destination .= '?success=uploaded';
}

header('Location: ' . $destination);
exit;
