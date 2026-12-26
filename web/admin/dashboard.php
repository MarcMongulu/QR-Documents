<?php

require_once __DIR__ . '/../../backend/auth/auth_check.php';
require_once __DIR__ . '/../../backend/config/database.php';

$adminId = $_SESSION['admin_id'];
$adminName = $_SESSION['admin_username'];

// Nombre de documents
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM documents
    WHERE admin_id = ? AND deleted_at IS NULL
");
$stmt->execute([$adminId]);
$totalDocuments = $stmt->fetchColumn();

// Nombre de dossiers
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM folders
    WHERE admin_id = ?
");
$stmt->execute([$adminId]);
$totalFolders = $stmt->fetchColumn();

// Nombre de partages actifs
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM shares
    WHERE admin_id = ?
    AND revoked_at IS NULL
    AND disabled_at IS NULL
    AND (expires_at IS NULL OR expires_at > NOW())
    AND EXISTS (SELECT 1 FROM documents d WHERE d.id = shares.document_id AND d.deleted_at IS NULL)
");
$stmt->execute([$adminId]);
$totalShares = $stmt->fetchColumn();

// Cinq derniers partages
$stmt = $pdo->prepare("
    SELECT title, created_at, expires_at,
        COALESCE(revoked_at, disabled_at, IF(EXISTS (SELECT 1 FROM documents d WHERE d.id = shares.document_id AND d.deleted_at IS NULL), NULL, NOW())) AS revoked_at
    FROM shares
    WHERE admin_id = ?
    ORDER BY created_at DESC
    LIMIT 5
");
$stmt->execute([$adminId]);
$recentShares = $stmt->fetchAll();

require_once __DIR__ . '/../includes/layout.php';

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8"><link rel="icon" type="image/jpeg" href="../assets/images/favicon.jpg">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Tableau de bord | QR DOCUMENTS</title>

    <link rel="stylesheet" href="../css/admin.css">
</head>

<body>

<div class="admin-layout">

    <!-- SIDEBAR -->
    <?php require_once __DIR__ . '/../includes/layout.php'; sidebar('dashboard'); ?>


    <!-- CONTENU PRINCIPAL -->
    <main class="main-content">

        <header class="topbar">

            <div>
                <span class="breadcrumb">Administration /</span>
                <strong>Vue générale</strong>
            </div>

            <div class="topbar-right">
                <span class="status-indicator"></span>
                <span>Session active</span>
            </div>

        </header>


        <section class="dashboard-content">

            <div class="welcome-section">

                <div>
                    <span class="eyebrow">VOTRE ESPACE DE GESTION</span>

                    <h1>Bonjour, <?= escape($adminName); ?>.</h1>

                    <p>
                        Retrouvez ici une vue d'ensemble de vos ressources
                        et de vos partages.
                    </p>
                </div>

                <div class="welcome-decoration">QR.</div>

            </div>


            <!-- STATISTIQUES -->
            <section class="statistics">

                <article class="stat-card">
                    <div class="stat-top">
                        <span>Documents</span>
                        <span class="stat-icon">▤</span>
                    </div>

                    <strong><?= number_format($totalDocuments, 0, ',', ' '); ?></strong>

                    <small>Documents enregistrés</small>
                </article>


                <article class="stat-card">
                    <div class="stat-top">
                        <span>Dossiers</span>
                        <span class="stat-icon">▣</span>
                    </div>

                    <strong><?= number_format($totalFolders, 0, ',', ' '); ?></strong>

                    <small>Dossiers organisés</small>
                </article>


                <article class="stat-card highlight-card">
                    <div class="stat-top">
                        <span>Partages actifs</span>
                        <span class="stat-icon">⌗</span>
                    </div>

                    <strong><?= number_format($totalShares, 0, ',', ' '); ?></strong>

                    <small>Liens actuellement disponibles</small>
                </article>

            </section>


            <!-- ACTIVITÉ -->
            <section class="activity-section">

                <div class="section-heading">
                    <div>
                        <span class="eyebrow">SUIVI</span>
                        <h2>Partages récents</h2>
                    </div>

                    <span class="activity-count">
                        <?= count($recentShares); ?> résultat(s)
                    </span>
                </div>


                <div class="activity-table">

                    <?php if (empty($recentShares)): ?>

                        <div class="empty-state">
                            <div class="empty-icon">⌗</div>

                            <h3>Aucun partage pour le moment</h3>

                            <p>
                                Vos futurs partages apparaîtront ici
                                dès leur création.
                            </p>
                        </div>

                    <?php else: ?>

                        <?php foreach ($recentShares as $share): ?>

                            <?php
                            $isExpired = $share['expires_at'] !== null
                                && strtotime($share['expires_at']) <= time();

                            $isRevoked = $share['revoked_at'] !== null;

                            $status = ($isExpired || $isRevoked)
                                ? 'Inactif'
                                : 'Actif';
                            ?>

                            <div class="activity-row">

                                <div class="document-icon">QR</div>

                                <div class="activity-info">
                                    <strong><?= escape($share['title']); ?></strong>

                                    <small>
                                        Créé le
                                        <?= date('d/m/Y', strtotime($share['created_at'])); ?>
                                    </small>
                                </div>

                                <span class="share-status <?= $status === 'Actif' ? 'active' : 'inactive'; ?>">
                                    <?= $status; ?>
                                </span>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>

            </section>


            <footer class="dashboard-footer">
                <span>QR DOCUMENTS</span>
                <span>Gestion simplifiée de vos ressources.</span>
            </footer>

        </section>

    </main>

</div>

</body>
</html>
