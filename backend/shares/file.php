<?php
ob_start(); // retient tout caractère parasite (ex. BOM ajouté par le Bloc-notes)
// Accès public à un document partagé (par jeton uniquement)
require_once __DIR__ . '/lib.php';
header('X-Robots-Tag: noindex');
$share = find_share($pdo, $_GET['t'] ?? null);
$path = $share ? stored_file($share['storage_path']) : null;
if (!$path || (new finfo(FILEINFO_MIME_TYPE))->file($path) !== $share['mime_type']) {
    http_response_code(404);
    exit('Ce partage n’est pas disponible.');
}
$inline = !isset($_GET['dl'])
    && in_array($share['mime_type'], ['application/pdf', 'image/jpeg', 'image/png'], true);
if (!$inline) {
    $pdo->prepare('UPDATE shares SET download_count = download_count + 1 WHERE id = ?')
        ->execute([$share['id']]);
}
$name = basename($share['original_name']);
// Nom de secours sans accents, avec extension, pour les téléphones
$ascii = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name);
header('Content-Type: ' . $share['mime_type']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment')
    . "; filename=\"$ascii\"; filename*=UTF-8''" . rawurlencode($name));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
while (ob_get_level()) {
    ob_end_clean();
}
readfile($path);
