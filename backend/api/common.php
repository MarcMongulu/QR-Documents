<?php
ob_start();
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../shares/lib.php';
set_exception_handler(function ($e) {
    error_log($e->getMessage());
    respond(['error' => 'Erreur du serveur.'], 500);
});

function respond(array $data, int $code = 200): void
{
    while (ob_get_level()) { ob_end_clean(); }
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function require_method(string $method): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $method) { respond(['error' => 'Méthode non autorisée.'], 405); }
}
function require_admin(PDO $pdo): int
{
    $token = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? '';
    $stmt = $pdo->prepare('SELECT admin_id FROM api_tokens WHERE token_hash = ? AND expires_at > NOW()');
    $stmt->execute([hash('sha256', $token)]);
    $id = $stmt->fetchColumn();
    if (!$id) { respond(['error' => 'Session expirée. Reconnectez-vous.'], 401); }
    return (int) $id;
}
