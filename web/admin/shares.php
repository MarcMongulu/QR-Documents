<?php
require_once __DIR__ . '/../../backend/auth/auth_check.php';
require_once __DIR__ . '/../../backend/config/database.php';
require_once __DIR__ . '/../../backend/config/app.php';
require_once __DIR__ . '/../includes/layout.php';

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$adminId = (int) $_SESSION['admin_id'];
$token = escape($_SESSION['csrf_token']);

$selected = null;
if ($docId = filter_input(INPUT_GET, 'document', FILTER_VALIDATE_INT)) {
    $stmt = $pdo->prepare('SELECT id, original_name FROM documents WHERE id = ? AND admin_id = ? AND deleted_at IS NULL');
    $stmt->execute([$docId, $adminId]);
    $selected = $stmt->fetch();
}
$stmt = $pdo->prepare("SELECT s.*, d.original_name, d.deleted_at,
    (s.expires_at IS NOT NULL AND s.expires_at <= NOW()) AS expired
    FROM shares s LEFT JOIN documents d ON d.id = s.document_id AND d.admin_id = s.admin_id
    WHERE s.admin_id = ? AND s.public_token IS NOT NULL ORDER BY s.created_at DESC, s.id DESC");
$stmt->execute([$adminId]);
$shares = $stmt->fetchAll();
$show = filter_input(INPUT_GET, 'show', FILTER_VALIDATE_INT);

page_start('shares', 'Partages QR');
?>
<div class="folder-heading"><div><h1>Partages QR</h1><p>Seuls les documents partagés ici sont accessibles au public.</p></div></div>
<?php if (isset($_GET['ok'])): ?><div class="message success">Partage mis à jour.</div><?php endif; ?>
<?php if (isset($_GET['existing'])): ?><div class="message success">Ce document a déjà un lien. Pour en créer un nouveau, révoquez d’abord l’ancien.</div><?php endif; ?>
<?php if (isset($_GET['error'])): ?><div class="message error">L’opération a échoué. Réessayez.</div><?php endif; ?>
<?php if (preg_match('/\/\/(localhost|127\.)/', share_url(''))): ?>
<div class="message error">Ces QR Codes pointent vers « localhost » : un téléphone ne pourra pas les ouvrir. Renseignez PUBLIC_HOST dans backend/config/app.php.</div><?php endif; ?>
<?php if ($selected): ?>
<form class="filters" method="post" action="../../backend/shares/manage.php">
    <input type="hidden" name="csrf_token" value="<?= $token ?>"><input type="hidden" name="action" value="create">
    <input type="hidden" name="id" value="<?= (int) $selected['id'] ?>">
    <strong><?= escape($selected['original_name']) ?></strong>
    <select name="days" aria-label="Durée"><option value="0">Sans expiration</option><option value="1">1 jour</option><option value="7" selected>7 jours</option><option value="30">30 jours</option></select>
    <button class="create-button">Créer le QR Code</button>
</form>
<?php endif; ?>
<?php if (!$shares): ?>
<div class="folder-empty"><div>⌗</div><h3>Aucun partage</h3><p>Choisissez « Partager » sur un document dans <a href="documents.php">Documents</a>.</p></div>
<?php else: foreach ($shares as $s):
    $status = $s['revoked_at'] ? 'Révoqué' : ($s['deleted_at'] || !$s['original_name'] ? 'Document supprimé'
        : ($s['expired'] ? 'Expiré' : ($s['disabled_at'] ? 'Désactivé' : 'Actif')));
    $url = share_url($s['public_token']); ?>
<article class="share-card">
    <div class="share-info"><strong><?= escape($s['original_name'] ?? $s['title']) ?></strong>
        <small><?= $status ?>. <?= $s['expires_at'] ? 'Expire le ' . date('d/m/Y à H:i', strtotime($s['expires_at'])) : 'Sans expiration' ?>.
        <?= (int) $s['view_count'] ?> consultation(s), <?= (int) $s['download_count'] ?> téléchargement(s).</small></div>
    <?php if (!$s['revoked_at']): ?>
    <?php if ($status === 'Actif'): ?>
    <details <?= $show === (int) $s['id'] ? 'open' : '' ?>><summary>Afficher le QR Code</summary>
        <div class="qr" data-url="<?= escape($url) ?>"></div>
        <a class="document-action qr-download" download="qr-document-<?= (int) $s['id'] ?>.png">Télécharger le QR Code</a>
        <input readonly value="<?= escape($url) ?>" aria-label="Lien public" onclick="this.select()"></details>
    <?php endif; ?>
    <div class="document-actions"><?php foreach (['toggle' => $s['disabled_at'] ? 'Réactiver' : 'Désactiver', 'revoke' => 'Révoquer'] as $action => $label): ?>
        <form method="post" action="../../backend/shares/manage.php" <?= $action === 'revoke' ? 'onsubmit="return confirm(\'Révoquer définitivement ce lien ?\');"' : '' ?>>
            <input type="hidden" name="csrf_token" value="<?= $token ?>"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
            <button class="document-action" name="action" value="<?= $action ?>"><?= $label ?></button></form>
    <?php endforeach; ?></div>
    <?php endif; ?>
</article>
<?php endforeach; endif; ?>
<script src="../js/qrcode.js"></script>
<script>
document.querySelectorAll('.qr').forEach(box => {
    if (typeof qrcode !== 'function') {
        box.textContent = 'QR Code impossible : le fichier web/js/qrcode.js est introuvable.';
        return;
    }
    const qr = qrcode(0, 'M');
    qr.addData(box.dataset.url);
    qr.make();
    const n = qr.getModuleCount(), size = 8, margin = 32;
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = n * size + margin * 2;
    const c = canvas.getContext('2d');
    c.fillStyle = '#FFFFFF';
    c.fillRect(0, 0, canvas.width, canvas.height);
    c.fillStyle = '#312023';
    for (let r = 0; r < n; r++)
        for (let k = 0; k < n; k++)
            if (qr.isDark(r, k)) c.fillRect(margin + k * size, margin + r * size, size, size);
    box.appendChild(canvas);
    box.parentElement.querySelector('.qr-download').href = canvas.toDataURL('image/png');
});
</script>
<?php page_end();
