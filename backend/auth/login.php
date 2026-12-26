<?php
ob_start();

session_start();

// Accepter uniquement les requêtes POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Méthode non autorisée.');
}

require_once __DIR__ . '/../config/database.php';

// Récupération des données
$identifier = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

if ($identifier === '' || $password === '') {
    header('Location: ../../web/connexion.html?erreur=1');
    exit;
}

// Limite : 5 essais, puis blocage de 15 minutes (compteur par adresse IP)
require_once __DIR__ . '/../config/app.php';
const MAX_ATTEMPTS = 5;
const LOCK_SECONDS = 900;
$attemptsDir = STORAGE_ROOT . '/login_attempts';
if (!is_dir($attemptsDir)) {
    mkdir($attemptsDir, 0750, true);
}
$attemptsFile = $attemptsDir . '/' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '') . '.json';
$handle = fopen($attemptsFile, 'c+');
if ($handle === false) {
    error_log('Compteur de connexion inaccessible.');
} else {
    flock($handle, LOCK_EX);
    $data = json_decode(stream_get_contents($handle), true);
    if (!is_array($data) || time() - $data['last'] >= LOCK_SECONDS) {
        $data = ['count' => 0, 'last' => 0];
    }
    if ($data['count'] >= MAX_ATTEMPTS) {
        fclose($handle);
        header('Location: ../../web/connexion.html?erreur=2');
        exit;
    }
    $data = ['count' => $data['count'] + 1, 'last' => time()];
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, json_encode($data));
    fclose($handle);
}

// Recherche par nom d'utilisateur ou adresse e-mail
$sql = "SELECT id, username, email, password_hash
        FROM admins
        WHERE username = :username OR email = :email
        LIMIT 1";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    'username' => $identifier,
    'email' => $identifier
]);

$admin = $stmt->fetch();

// Vérification du mot de passe
if (!$admin || !password_verify($password, $admin['password_hash'])) {
    header('Location: ../../web/connexion.html?erreur=1');
    exit;
}

// Connexion réussie : remettre le compteur à zéro
if (is_file($attemptsFile)) {
    unlink($attemptsFile);
}
// Régénérer l'identifiant de session
session_regenerate_id(true);

// Enregistrer les informations de session
$_SESSION['admin_id'] = $admin['id'];
$_SESSION['admin_username'] = $admin['username'];

// Redirection vers le tableau de bord
header('Location: ../../web/admin/dashboard.php');
exit;
