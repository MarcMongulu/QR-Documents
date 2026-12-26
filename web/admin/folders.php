<?php

require_once __DIR__ . '/../../backend/auth/auth_check.php';
require_once __DIR__ . '/../../backend/config/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$adminId = $_SESSION['admin_id'];
$adminName = $_SESSION['admin_username'];

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Vérification de l'identifiant du dossier
$currentId = null;

if (isset($_GET['id'])) {
    if (!is_string($_GET['id']) || !ctype_digit($_GET['id'])) {
        http_response_code(400);
        exit('Identifiant de dossier invalide.');
    }

    $currentId = (int) $_GET['id'];

    if ($currentId < 1) {
        http_response_code(400);
        exit('Identifiant de dossier invalide.');
    }
}

$currentFolder = null;
$breadcrumbs = [];

// Vérifier que le dossier appartient à l'administrateur
if ($currentId !== null) {
    $stmt = $pdo->prepare(
        "SELECT id, name, parent_id
         FROM folders
         WHERE id = :id AND admin_id = :admin_id"
    );

    $stmt->execute([
        'id' => $currentId,
        'admin_id' => $adminId
    ]);

    $currentFolder = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$currentFolder) {
        http_response_code(404);
        exit('Dossier introuvable.');
    }

    // Construire le fil d'Ariane
    $parentId = $currentFolder['parent_id'];
    $visited = [$currentId];

    while ($parentId !== null && count($breadcrumbs) < 50) {
        $stmt = $pdo->prepare(
            "SELECT id, name, parent_id
             FROM folders
             WHERE id = :id AND admin_id = :admin_id"
        );

        $stmt->execute([
            'id' => $parentId,
            'admin_id' => $adminId
        ]);

        $parent = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$parent || in_array((int)$parent['id'], $visited, true)) {
            break;
        }

        $visited[] = (int)$parent['id'];
        $breadcrumbs[] = $parent;
        $parentId = $parent['parent_id'];
    }

    $breadcrumbs = array_reverse($breadcrumbs);
}

// Récupérer les sous-dossiers du dossier courant
$stmt = $pdo->prepare(
    "SELECT id, name, created_at
     FROM folders
     WHERE admin_id = :admin_id
     AND parent_id <=> :parent_id
     ORDER BY name ASC"
);

$stmt->execute([
    'admin_id' => $adminId,
    'parent_id' => $currentId ?: null
]);

$folders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Récupérer les documents actifs du dossier courant
$stmt = $pdo->prepare(
    "SELECT id, original_name, stored_name, extension,
            mime_type, file_size, created_at
     FROM documents
     WHERE admin_id = :admin_id
     AND folder_id <=> :folder_id
     AND deleted_at IS NULL
     ORDER BY created_at DESC"
);

$stmt->execute([
    'admin_id' => $adminId,
    'folder_id' => $currentId ?: null
]);

$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter les dossiers de l'administrateur
$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM folders WHERE admin_id = :admin_id"
);
$stmt->execute(['admin_id' => $adminId]);
$totalFolders = (int)$stmt->fetchColumn();

function formatSize($bytes) {
    if ($bytes < 1024) return $bytes . ' octets';
    if ($bytes < 1048576) return round($bytes / 1024, 1) . ' Ko';
    return round($bytes / 1048576, 1) . ' Mo';
}

function getDocumentIcon($extension) {

    $icons = [
        'pdf'  => ['PDF', 'document-pdf'],
        'doc'  => ['DOC', 'document-word'],
        'docx' => ['DOC', 'document-word'],
        'xls'  => ['XLS', 'document-excel'],
        'xlsx' => ['XLS', 'document-excel'],
        'ppt'  => ['PPT', 'document-ppt'],
        'pptx' => ['PPT', 'document-ppt'],
        'txt'  => ['TXT', 'document-text'],
        'csv'  => ['CSV', 'document-excel'],
        'jpg'  => ['IMG', 'document-image'],
        'jpeg' => ['IMG', 'document-image'],
        'png'  => ['IMG', 'document-image']
    ];

    $extension = strtolower((string)$extension);

    return $icons[$extension] ?? ['FILE', 'document'];
}

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8"><link rel="icon" type="image/jpeg" href="../assets/images/favicon.jpg">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Mes dossiers | QR DOCUMENTS</title>

    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="../css/folders.css">
</head>

<body>

<div class="admin-layout">

    <?php require_once __DIR__ . '/../includes/layout.php'; sidebar('folders'); ?>

    <main class="main-content">

        <header class="topbar">
            <div>
                <span class="breadcrumb">Administration /</span>
                <strong>Dossiers</strong>
            </div>

            <div class="topbar-right">
                <span class="status-indicator"></span>
                <span>Session active</span>
            </div>
        </header>

        <section class="dashboard-content folders-content">

            <div class="folder-heading">
                <div>
                    <span class="eyebrow">ORGANISATION</span>

                    <h1>
                        <?= $currentFolder
                            ? escape($currentFolder['name'])
                            : 'Mes dossiers'; ?>
                    </h1>

                    <p>
                        <?= $currentFolder
                            ? 'Explorez le contenu de ce dossier.'
                            : 'Organisez vos ressources simplement.'; ?>
                    </p>
                </div>

                <div class="folder-total">
                    <strong><?= $totalFolders; ?></strong>
                    <span>dossier(s) au total</span>
                </div>
            </div>

            <!-- FIL D'ARIANE -->
            <nav class="folder-breadcrumb">

                <a href="folders.php">Mes dossiers</a>

                <?php foreach ($breadcrumbs as $crumb): ?>
                    <span>›</span>
                    <a href="folders.php?id=<?= (int)$crumb['id']; ?>">
                        <?= escape($crumb['name']); ?>
                    </a>
                <?php endforeach; ?>

                <?php if ($currentFolder): ?>
                    <span>›</span>
                    <strong><?= escape($currentFolder['name']); ?></strong>
                <?php endif; ?>

            </nav>

            <!-- MESSAGES -->
            
<?php if (isset($_GET['success'])): ?>
    <div class="message success">

        <?php
        $successMessages = [
            'created' => 'Dossier créé avec succès.',
            'renamed' => 'Dossier renommé avec succès.',
            'deleted' => 'Dossier supprimé avec succès.',
            'uploaded' => 'Document téléversé avec succès.',
            'document_deleted' => 'Document supprimé avec succès.'
        ];

        echo escape(
            $successMessages[$_GET['success']] ?? 'Opération effectuée.'
        );
        ?>

    </div>
<?php endif; ?>


            <?php if (isset($_GET['error'])): ?>
                <div class="message error">
                    <?php
                    $errors = [
    'name' => 'Le nom du dossier est invalide.',
    'parent' => 'Le dossier parent est invalide.',
    'duplicate' => 'Un dossier portant ce nom existe déjà à cet emplacement.',
    'duplicate_rename' => 'Impossible de renommer : un dossier portant déjà ce nom existe à cet emplacement.',
    'has_subfolders' => 'Impossible de supprimer ce dossier : il contient des sous-dossiers.',
'has_documents' => 'Impossible de supprimer ce dossier : il contient des documents actifs.',
'delete_failed' => 'La suppression du dossier a échoué.',
'missing_file' => 'Veuillez sélectionner un document.',
'upload_failed' => 'Le téléversement a échoué.',
'invalid_size' => 'Le fichier dépasse la taille autorisée de 10 Mo.',
'invalid_type' => 'Le format de ce fichier n’est pas autorisé.',
'invalid_folder' => 'Le dossier de destination est invalide.',
'storage_error' => 'Impossible de stocker le document.',
'database_error' => 'Erreur lors de l’enregistrement du document.',
'document_not_found' => 'Document introuvable ou déjà supprimé.',
'document_delete_failed' => 'La suppression du document a échoué.'
];

                    echo escape($errors[$_GET['error']] ?? 'Une erreur est survenue.');
                    ?>
                </div>
            <?php endif; ?>

            <!-- CRÉATION -->
            <section class="create-folder-card">

                <div class="create-heading">
                    <div class="create-icon">+</div>

                    <div>
                        <h2>Créer un dossier</h2>
                        <p>
                            <?= $currentFolder
                                ? 'Créer un sous-dossier ici.'
                                : 'Ajoutez un nouvel espace de rangement.'; ?>
                        </p>
                    </div>
                </div>

                <form action="../../backend/folders/create.php"
                      method="POST"
                      class="folder-form">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= escape($_SESSION['csrf_token']); ?>">

                    <input type="hidden"
                           name="parent_id"
                           value="<?= $currentId ? (int)$currentId : ''; ?>">

                    <div class="form-group">
                        <label for="name">Nom du dossier</label>

                        <input type="text"
                               id="name"
                               name="name"
                               placeholder="Ex : Documents universitaires"
                               maxlength="190"
                               required>
                    </div>

                    <button type="submit" class="create-button">
                        Créer le dossier
                    </button>

                </form>

            </section>

<!-- ZONE DE TELEVERSEMENT -->

<section class="upload-section">

    <div class="upload-heading">
        <div>
            <h3>Ajouter un document</h3>
            <p>Importez vos documents dans votre espace personnel.</p>
        </div>
    </div>

    <form action="../../backend/documents/upload.php"
          method="POST"
          enctype="multipart/form-data"
          class="upload-form">

        <input type="hidden"
               name="csrf_token"
               value="<?= escape($_SESSION['csrf_token']); ?>">

        <input type="hidden"
               name="folder_id"
               value="<?= $currentId ? (int)$currentId : ''; ?>">

        <label for="document" class="upload-dropzone">

            <span class="upload-icon">↑</span>

            <strong>Choisir un document</strong>

            <span>ou déposez votre fichier ici</span>

            <small>PDF, Word, Excel, PowerPoint, TXT et images</small>

            <input type="file"
                   id="document"
                   name="document"
                   accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.jpg,.jpeg,.png"
                   required>

        </label>

        <div class="upload-footer">
            <span id="selected-file">Aucun fichier sélectionné</span>

            <button type="submit" class="upload-button">
                Téléverser le document
            </button>
        </div>

    </form>

</section>

            <!-- SOUS-DOSSIERS -->
            <section class="folder-list-section">

                <div class="list-heading">
                    <div>
                        <span class="eyebrow">BIBLIOTHÈQUE</span>
                        <h2>Sous-dossiers</h2>
                    </div>
                </div>

                <?php if (empty($folders)): ?>

                    <div class="folder-empty">
                        <div>▣</div>
                        <h3>Aucun sous-dossier</h3>
                        <p>Vous pouvez créer un dossier dans cet emplacement.</p>
                    </div>

                <?php else: ?>

                    <div class="folder-list">

                        <?php foreach ($folders as $folder): ?>

                            
<div class="folder-item">

    <a class="folder-main"
       href="folders.php?id=<?= (int)$folder['id']; ?>">

        <div class="folder-symbol">▣</div>

        <div class="folder-details">
            <strong><?= escape($folder['name']); ?></strong>

            <small>
                Créé le
                <?= date('d/m/Y', strtotime($folder['created_at'])); ?>
            </small>
        </div>

        <span class="folder-open">Ouvrir →</span>

    </a>

    <form action="../../backend/folders/rename.php"
          method="POST"
          class="rename-form"
          onsubmit="return confirm('Confirmer le renommage de ce dossier ?');">

        <input type="hidden"
               name="csrf_token"
               value="<?= escape($_SESSION['csrf_token']); ?>">

        <input type="hidden"
               name="folder_id"
               value="<?= (int)$folder['id']; ?>">

        <input type="hidden"
               name="return_id"
               value="<?= $currentId ? (int)$currentId : ''; ?>">

        <input type="text"
               name="name"
               value="<?= escape($folder['name']); ?>"
               maxlength="190"
               required
               aria-label="Nouveau nom du dossier">

        <button type="submit" class="rename-button">
            Renommer
        </button>

    </form>

<form action="../../backend/folders/delete.php"
      method="POST"
      class="delete-form"
      onsubmit="return confirm('Voulez-vous vraiment supprimer ce dossier ? Cette action est irréversible.');">

    <input type="hidden"
           name="csrf_token"
           value="<?= escape($_SESSION['csrf_token']); ?>">

    <input type="hidden"
           name="folder_id"
           value="<?= (int)$folder['id']; ?>">

    <button type="submit" class="delete-button">
        Supprimer
    </button>

</form>


</div>


                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </section>

<!-- DOCUMENTS -->
<section class="folder-list-section documents-section">

    <div class="list-heading">
        <div>
            <span class="eyebrow">CONTENU</span>
            <h2>Documents</h2>
        </div>

        <span class="activity-count">
            <?= count($documents); ?> document(s)
        </span>
    </div>

    <?php if (empty($documents)): ?>

        <div class="folder-empty">
            <div>▤</div>
            <h3>Aucun document pour le moment</h3>
            <p>Les documents ajoutés à cet emplacement apparaîtront ici.</p>
        </div>

    <?php else: ?>

        <div class="document-list">

            <?php foreach ($documents as $document): ?>

                <?php
                    [$iconLabel, $iconClass] =
                        getDocumentIcon($document['extension']);
                ?>

                <article class="document-item">

                    <div class="document-file-icon <?= escape($iconClass); ?>">
                        <?= escape($iconLabel); ?>
                    </div>

                    <div class="document-details">

                        <strong title="<?= escape($document['original_name']); ?>">
                            <?= escape($document['original_name']); ?>
                        </strong>

                        <div class="document-metadata">
                            <span><?= escape(strtoupper($document['extension'])); ?></span>
                            <span>·</span>
                            <span><?= formatSize((int)$document['file_size']); ?></span>
                            <span>·</span>
                            <span>
                                <?= date('d/m/Y', strtotime($document['created_at'])); ?>
                            </span>
                        </div>

                    </div>

<div class="document-actions">

    <?php if (in_array($document['mime_type'], [
        'application/pdf',
        'image/jpeg',
        'image/png'
    ], true)): ?>

        <a href="../../backend/documents/view.php?id=<?= (int)$document['id']; ?>"
           target="_blank"
           rel="noopener noreferrer"
           class="document-action view-action">
            Consulter
        </a>

    <?php endif; ?>

    <a href="../../backend/documents/download.php?id=<?= (int)$document['id']; ?>"
       class="document-action download-action">
        Télécharger
    </a>
    <a href="shares.php?document=<?= (int)$document['id']; ?>" class="document-action">Partager</a>

<form action="../../backend/documents/delete.php"
      method="POST"
      class="document-delete-form"
      onsubmit="return confirm('Voulez-vous vraiment supprimer ce document ? Il sera déplacé dans la corbeille.');">

    <input type="hidden"
           name="csrf_token"
           value="<?= escape($_SESSION['csrf_token']); ?>">

    <input type="hidden"
           name="document_id"
           value="<?= (int)$document['id']; ?>">

    <button type="submit" class="document-action delete-document-button">
        Supprimer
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

<script>
const documentInput = document.getElementById('document');
const selectedFile = document.getElementById('selected-file');
const uploadForm = document.querySelector('.upload-form');

const MAX_SIZE = 10 * 1024 * 1024;

if (documentInput && selectedFile && uploadForm) {

    documentInput.addEventListener('change', function () {

        const file = this.files[0];

        if (!file) {
            selectedFile.textContent = 'Aucun fichier sélectionné';
            return;
        }

        if (file.size > MAX_SIZE) {
            alert('Le fichier dépasse la limite de 10 Mo.');
            this.value = '';
            selectedFile.textContent = 'Aucun fichier sélectionné';
            return;
        }

        selectedFile.textContent =
            file.name + ' (' +
            (file.size / (1024 * 1024)).toFixed(2) +
            ' Mo)';
    });

    uploadForm.addEventListener('submit', function (event) {

        const file = documentInput.files[0];

        if (!file) {
            event.preventDefault();
            alert('Veuillez sélectionner un document.');
            return;
        }

        if (file.size > MAX_SIZE) {
            event.preventDefault();
            alert('Le fichier dépasse la limite de 10 Mo.');
        }
    });
}
</script>
</body>
</html>