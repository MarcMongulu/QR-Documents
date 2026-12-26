<?php
require_once __DIR__ . '/../backend/shares/lib.php';
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$token = $_GET['t'] ?? null;
$share = find_share($pdo, $token);
if ($share) {
    $pdo->prepare('UPDATE shares SET view_count = view_count + 1 WHERE id = ?')->execute([$share['id']]);
} else {
    http_response_code(404);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8"><link rel="icon" type="image/jpeg" href="assets/images/favicon.jpg"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Document partagé | QR DOCUMENTS</title>
<link rel="stylesheet" href="css/shares.css">
</head>
<body class="public">
<main>
<p class="public-brand">QR DOCUMENTS</p>
<?php if (!$share): ?>
<h1>Partage indisponible</h1><p>Ce lien a expiré, a été désactivé ou n’existe pas. Demandez un nouveau lien à la personne qui vous l’a envoyé.</p>
<?php else: $file = '../backend/shares/file.php?t=' . $e($token); ?>
<h1><?= $e($share['original_name']) ?></h1>
<p><?= $e(strtoupper($share['extension'])) ?>, <?= round($share['file_size'] / 1024, 1) ?> Ko</p>
<a class="public-button" href="<?= $file ?>&amp;dl=1">Télécharger</a>
<?php if ($share['mime_type'] === 'application/pdf'): ?>
<a class="public-link" href="<?= $file ?>">Ouvrir le PDF</a>
<iframe src="<?= $file ?>" title="Aperçu du document"></iframe>
<?php elseif (str_starts_with($share['mime_type'], 'image/')): ?>
<img src="<?= $file ?>" alt="<?= $e($share['original_name']) ?>">
<?php endif; endif; ?>
</main>
</body>
</html>
