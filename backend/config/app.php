<?php
// En ligne, hosting.php (absent sur votre PC) remplace les valeurs locales
if (is_file(__DIR__ . '/hosting.php')) {
    require_once __DIR__ . '/hosting.php';
}
// Réglages de l'application
defined('STORAGE_ROOT') || define('STORAGE_ROOT', 'C:/xampp/private_storage/qr_documents');
defined('BASE_PATH') || define('BASE_PATH', '/dorcas/QR%20Documents');
// Adresse mise dans les QR Codes. Vide = adresse utilisée dans le navigateur.
// Pour un test avec un téléphone : 'http://192.168.x.x' (adresse IP du PC).
defined('PUBLIC_HOST') || define('PUBLIC_HOST', 'http://192.168.1.128');

function share_url(string $token): string
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $host = PUBLIC_HOST !== '' ? PUBLIC_HOST
        : ($https ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'];
    return $host . BASE_PATH . '/web/share.php?t=' . $token;
}
