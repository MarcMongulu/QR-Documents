<?php
require_once __DIR__ . '/../../backend/auth/auth_check.php';
require_once __DIR__ . '/../../backend/config/database.php';
require_once __DIR__ . '/../includes/layout.php';

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$adminId = (int) $_SESSION['admin_id'];
$get = fn($k) => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
$types = [
    'pdf' => ['pdf'], 'word' => ['doc', 'docx'], 'excel' => ['xls', 'xlsx', 'csv'],
    'powerpoint' => ['ppt', 'pptx'], 'texte' => ['txt'], 'images' => ['jpg', 'jpeg', 'png'],
];
$sorts = [
    'recent' => ['d.created_at DESC', 'Plus récents'], 'ancien' => ['d.created_at ASC', 'Plus anciens'],
    'nom' => ['d.original_name ASC', 'Nom'], 'taille' => ['d.file_size DESC', 'Taille'],
];
$q = $get('q');
$type = isset($types[$get('type')]) ? $get('type') : '';
$sort = isset($sorts[$get('sort')]) ? $get('sort') : 'recent';

$where = 'd.admin_id = ? AND d.deleted_at IS NULL';
$params = [$adminId];
if ($q !== '') {
    $where .= ' AND d.original_name LIKE ?';
    $params[] = '%' . addcslashes($q, '%_\\') . '%';
}
if ($type) {
    $where .= ' AND d.extension IN (' . implode(',', array_fill(0, count($types[$type]), '?')) . ')';
    array_push($params, ...$types[$type]);
}
$stmt = $pdo->prepare("SELECT COUNT(*) FROM documents d WHERE $where");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($total / 20));
$page = min($pages, max(1, (int) $get('page')));
$offset = ($page - 1) * 20;
$stmt = $pdo->prepare("SELECT d.id, d.original_name, d.extension, d.mime_type, d.file_size,
    d.created_at, d.folder_id, f.name AS folder_name
    FROM documents d LEFT JOIN folders f ON f.id = d.folder_id AND f.admin_id = d.admin_id
    WHERE $where ORDER BY {$sorts[$sort][0]}, d.id DESC LIMIT 20 OFFSET $offset");
$stmt->execute($params);
$documents = $stmt->fetchAll();

page_start('documents', 'Documents');
?>
<div class="folder-heading"><div><h1>Mes documents</h1><p>Tous vos documents, quel que soit leur dossier.</p></div>
<div class="folder-total"><strong><?= $total ?></strong><span>document(s)</span></div></div>
<?php if ($get('success') === 'document_deleted'): ?><div class="message success">Document déplacé dans la corbeille.</div><?php endif; ?>
<form class="filters" method="get">
    <input type="search" name="q" value="<?= escape($q) ?>" placeholder="Rechercher par nom" aria-label="Rechercher">
    <select name="type" aria-label="Type"><option value="">Tous les types</option>
    <?php foreach ($types as $key => $x): ?><option value="<?= $key ?>" <?= $key === $type ? 'selected' : '' ?>><?= ucfirst($key) ?></option><?php endforeach; ?></select>
    <select name="sort" aria-label="Tri">
    <?php foreach ($sorts as $key => $s): ?><option value="<?= $key ?>" <?= $key === $sort ? 'selected' : '' ?>><?= $s[1] ?></option><?php endforeach; ?></select>
    <button class="create-button">Appliquer</button>
</form>
<?php if (!$documents): ?>
<div class="folder-empty"><div>▤</div><h3>Aucun document trouvé</h3><p>Modifiez la recherche ou ajoutez un document depuis <a href="folders.php">Dossiers</a>.</p></div>
<?php else: ?><div class="document-list">
<?php foreach ($documents as $d): $id = (int) $d['id']; ?>
<article class="document-item">
    <div class="document-file-icon"><?= escape(strtoupper($d['extension'])) ?></div>
    <div class="document-details"><strong><?= escape($d['original_name']) ?></strong>
        <div class="document-metadata"><span><?= round($d['file_size'] / 1024, 1) ?> Ko</span>
        <span><?= date('d/m/Y', strtotime($d['created_at'])) ?></span>
        <a href="folders.php<?= $d['folder_id'] ? '?id=' . (int) $d['folder_id'] : '' ?>">▣ <?= escape($d['folder_name'] ?? 'Racine') ?></a></div></div>
    <div class="document-actions">
        <?php if (in_array($d['mime_type'], ['application/pdf', 'image/jpeg', 'image/png'], true)): ?>
        <a class="document-action view-action" target="_blank" rel="noopener" href="../../backend/documents/view.php?id=<?= $id ?>">Consulter</a><?php endif; ?>
        <a class="document-action download-action" href="../../backend/documents/download.php?id=<?= $id ?>">Télécharger</a>
        <a class="document-action" href="shares.php?document=<?= $id ?>">Partager</a>
        <form action="../../backend/documents/delete.php" method="post" class="document-delete-form" onsubmit="return confirm('Déplacer ce document dans la corbeille ?');">
            <input type="hidden" name="csrf_token" value="<?= escape($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="document_id" value="<?= $id ?>">
            <input type="hidden" name="return" value="documents">
            <button class="document-action delete-document-button">Supprimer</button></form>
    </div>
</article>
<?php endforeach; ?></div><?php endif; ?>
<?php if ($pages > 1): ?><nav class="pages">
<?php for ($i = 1; $i <= $pages; $i++): ?><a class="<?= $i === $page ? 'current' : '' ?>" href="?<?= escape(http_build_query(['q' => $q, 'type' => $type, 'sort' => $sort, 'page' => $i])) ?>"><?= $i ?></a><?php endfor; ?></nav><?php endif;
page_end();
