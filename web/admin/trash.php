<?php

require_once __DIR__ . '/../../backend/auth/auth_check.php';
require_once __DIR__ . '/../../backend/config/database.php';

$adminId = (int) $_SESSION['admin_id'];
$adminName = $_SESSION['admin_username'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatSize($bytes) {
    if ($bytes < 1024) return $bytes . ' octets';
    if ($bytes < 1048576) return round($bytes / 1024, 1) . ' Ko';
    return round($bytes / 1048576, 1) . ' Mo';
}

// Récupérer les documents supprimés
$stmt = $pdo->prepare(
    "SELECT d.id, d.original_name, d.file_size,
            d.mime_type, d.deleted_at, f.name AS folder_name
     FROM documents d
     LEFT JOIN folders f
       ON f.id = d.folder_id AND f.admin_id = d.admin_id
     WHERE d.admin_id = :admin_id
       AND d.deleted_at IS NOT NULL
     ORDER BY d.deleted_at DESC"
);

$stmt->execute(['admin_id' => $adminId]);

$documents = $stmt->fetchAll();

$totalDocuments = count($documents);

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8"><link rel="icon" type="image/jpeg" href="../assets/images/favicon.jpg">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Corbeille | QR DOCUMENTS</title>

    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="../css/folders.css">
    <link rel="stylesheet" href="../css/trash.css">
</head>

<body>

<div class="admin-layout">

    <?php require_once __DIR__ . '/../includes/layout.php'; sidebar('trash'); ?>

    <main class="main-content">

        <header class="topbar">
            <div>
                <span class="breadcrumb">Administration /</span>
                <strong>Corbeille</strong>
            </div>

            <div class="topbar-right">
                <span class="status-indicator"></span>
                <span>Session active</span>
            </div>
        </header>

        <section class="dashboard-content folders-content trash-content">

            <div class="folder-heading">

                <div>
                    <span class="eyebrow">GESTION DES DOCUMENTS</span>

                    <h1>Ma corbeille</h1>

                    <p>
                        Retrouvez les documents supprimés et gérez leur restauration.
                    </p>
                </div>

                <div class="folder-total">
                    <strong><?= $totalDocuments; ?></strong>
                    <span>document(s) supprimé(s)</span>
                </div>

            </div>

            <?php if (isset($_GET['success'])): ?>

                <div class="message success">
                    <?php
                    $messages = [
                        'restored' => 'Document restauré avec succès.',
                        'permanently_deleted' => 'Document supprimé définitivement.',
                        'emptied' => 'La corbeille a été vidée.'
                    ];

                    echo escape(
                        $messages[$_GET['success']] ?? 'Opération effectuée.'
                    );
                    ?>
                </div>

            <?php endif; ?>

            <?php if (isset($_GET['error'])): ?>

                <div class="message error">

                    <?php
                    $errors = [
                        'document_not_found' => 'Document introuvable.',
                        'restore_failed' => 'La restauration a échoué.',
                        'delete_failed' => 'La suppression définitive a échoué.',
                        'storage_error' => 'Impossible de supprimer le fichier du stockage.',
                        'empty_failed' => 'Impossible de vider la corbeille.'
                    ];

                    echo escape(
                        $errors[$_GET['error']] ?? 'Une erreur est survenue.'
                    );
                    ?>

                </div>

            <?php endif; ?>

            <div class="trash-warning">
                <strong>À savoir</strong>
                <p>
                    Les documents présents ici ne sont plus accessibles
                    depuis votre bibliothèque. Vous pouvez les restaurer
                    ou les supprimer définitivement.
                </p>
            </div>

            <section class="folder-list-section">

                <div class="list-heading">
                    <div>
                        <span class="eyebrow">ARCHIVES</span>
                        <h2>Documents supprimés</h2>
                    </div>

                    <?php if (!empty($documents)): ?>

                        <form action="../../backend/documents/empty_trash.php"
                              method="POST"
                              onsubmit="return confirm('Attention ! Tous les documents de la corbeille seront supprimés définitivement. Continuer ?');">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?= escape($_SESSION['csrf_token']); ?>">

                            <button type="submit" class="empty-trash-button">
                                Vider la corbeille
                            </button>

                        </form>

                    <?php endif; ?>

                </div>

                <?php if (empty($documents)): ?>

                    <div class="folder-empty">
                        <div>▥</div>
                        <h3>Votre corbeille est vide</h3>
                        <p>
                            Les documents supprimés apparaîtront ici.
                        </p>
                    </div>

                <?php else: ?>

                    <div class="folder-list">

                        <?php foreach ($documents as $document): ?>

                            <article class="folder-item trash-item">

                                <div class="document-icon">DOC</div>

                                <div class="folder-details">

                                    <strong>
                                        <?= escape($document['original_name']); ?>
                                    </strong>

                                    <small>
                                        <?= formatSize((int)$document['file_size']); ?>
                                        ·
                                        Supprimé le
                                        <?= date(
                                            'd/m/Y à H:i',
                                            strtotime($document['deleted_at'])
                                        ); ?>
                                    </small>

                                    <small>
                                        Emplacement :
                                        <?= escape($document['folder_name'] ?? 'Racine / dossier indisponible'); ?>
                                    </small>

                                </div>

                                <div class="trash-actions">

                                    <form action="../../backend/documents/restore.php"
                                          method="POST">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= escape($_SESSION['csrf_token']); ?>">

                                        <input type="hidden"
                                               name="document_id"
                                               value="<?= (int)$document['id']; ?>">

                                        <button type="submit"
                                                class="restore-button">
                                            Restaurer
                                        </button>

                                    </form>

                                    <form action="../../backend/documents/permanent_delete.php"
                                          method="POST"
                                          onsubmit="return confirm('Supprimer définitivement ce document ? Cette action est irréversible.');">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= escape($_SESSION['csrf_token']); ?>">

                                        <input type="hidden"
                                               name="document_id"
                                               value="<?= (int)$document['id']; ?>">

                                        <button type="submit"
                                                class="permanent-delete-button">
                                            Supprimer définitivement
                                        </button>

                                    </form>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </section>

        </section>

    </main>

</div>

</body>
</html>
