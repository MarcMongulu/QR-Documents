<?php
require_once __DIR__ . '/../../backend/auth/auth_check.php';
require_once __DIR__ . '/../../backend/shares/lib.php';
require_once __DIR__ . '/../includes/layout.php';

if (empty($_SESSION['is_super'])) {
    http_response_code(403);
    exit('Accès réservé au super administrateur.');
}
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$me = (int) $_SESSION['admin_id'];
function run(string $sql, array $p = []): PDOStatement
{
    global $pdo;
    $s = $pdo->prepare($sql);
    $s->execute($p);
    return $s;
}
function erase(?string $relative): void
{
    if ($relative && ($path = stored_file($relative))) { unlink($path); }
}

// Consulter le document d'un autre administrateur
if (isset($_GET['file'])) {
    $doc = run('SELECT original_name, storage_path, mime_type FROM documents WHERE id = ?', [(int) $_GET['file']])->fetch();
    $path = $doc ? stored_file($doc['storage_path']) : null;
    if (!$path) { http_response_code(404); exit('Document introuvable.'); }
    $inline = in_array($doc['mime_type'], ['application/pdf', 'image/jpeg', 'image/png'], true);
    header('Content-Type: ' . $doc['mime_type']);
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment')
        . "; filename*=UTF-8''" . rawurlencode(basename($doc['original_name'])));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

$message = $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        exit('Requête non autorisée.');
    }
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'create') {
        $name = trim((string) ($_POST['username'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if ($name === '' || mb_strlen($name) > 50 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10) {
            $error = 'Vérifiez le nom, l’e-mail et le mot de passe (10 caractères minimum).';
        } elseif (run('SELECT 1 FROM admins WHERE username IN (?, ?) OR email IN (?, ?)', [$name, $email, $name, $email])->fetch()) {
            $error = 'Ce nom ou cet e-mail est déjà utilisé.';
        } else {
            run('INSERT INTO admins (username, email, password_hash) VALUES (?, ?, ?)',
                [$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $message = 'Administrateur ajouté.';
        }
    } elseif ($action === 'delete_admin' && $id !== $me
        && run("SELECT 1 FROM admins WHERE id = ? AND role <> 'super'", [$id])->fetch()) {
        $paths = run('SELECT storage_path FROM documents WHERE admin_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN);
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $pdo->beginTransaction();
        foreach (['api_tokens', 'shares', 'documents', 'folders'] as $table) {
            run("DELETE FROM $table WHERE admin_id = ?", [$id]);
        }
        run('DELETE FROM admins WHERE id = ?', [$id]);
        $pdo->commit();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        array_map('erase', $paths); // fichiers effacés après la base
        $message = 'Administrateur et contenu supprimés.';
    } elseif ($action === 'delete_document') {
        $relative = run('SELECT storage_path FROM documents WHERE id = ?', [$id])->fetchColumn();
        if ($relative !== false) {
            run('DELETE FROM documents WHERE id = ?', [$id]);
            erase($relative);
            $message = 'Document supprimé définitivement.';
        }
    }
}

$admins = run("SELECT id, username, email, role FROM admins ORDER BY id")->fetchAll();
$documents = run('SELECT d.id, d.original_name, d.file_size, a.username FROM documents d
    JOIN admins a ON a.id = d.admin_id WHERE d.admin_id <> ? ORDER BY d.created_at DESC LIMIT 200', [$me])->fetchAll();
$token = escape($_SESSION['csrf_token']);
function button(string $action, int $id, string $confirm): string
{
    global $token;
    return "<form method=\"post\" onsubmit=\"return confirm('$confirm');\"><input type=\"hidden\" name=\"csrf_token\" value=\"$token\">"
        . "<input type=\"hidden\" name=\"id\" value=\"$id\"><button class=\"document-action\" name=\"action\" value=\"$action\">Supprimer</button></form>";
}

page_start('users', 'Administrateurs');
?>
<div class="folder-heading"><div><h1>Administrateurs</h1><p>Gérez les comptes et contrôlez les documents envoyés.</p></div></div>
<?php if ($message): ?><div class="message success"><?= escape($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="message error"><?= escape($error) ?></div><?php endif; ?>
<form class="filters" method="post" autocomplete="off">
    <input type="hidden" name="csrf_token" value="<?= $token ?>">
    <input name="username" placeholder="Nom d’utilisateur" maxlength="50" required>
    <input type="email" name="email" placeholder="E-mail" required>
    <input type="password" name="password" placeholder="Mot de passe (10 min.)" minlength="10" autocomplete="new-password" required>
    <button class="create-button" name="action" value="create">Ajouter</button>
</form>
<?php foreach ($admins as $a): ?>
<article class="share-card"><div class="share-info"><strong><?= escape($a['username']) ?></strong>
    <small><?= escape($a['email']) ?> · <?= $a['role'] === 'super' ? 'Super administrateur' : 'Administrateur' ?></small></div>
    <?php if ($a['role'] !== 'super' && (int) $a['id'] !== $me): ?><div class="document-actions">
    <?= button('delete_admin', (int) $a['id'], 'Supprimer ce compte et TOUS ses documents ?') ?></div><?php endif; ?>
</article>
<?php endforeach; ?>
<h2>Documents des autres administrateurs</h2>
<?php if (!$documents): ?><p>Aucun document pour le moment.</p><?php endif; ?>
<?php foreach ($documents as $d): ?>
<article class="share-card"><div class="share-info"><strong><?= escape($d['original_name']) ?></strong>
    <small>Envoyé par <?= escape($d['username']) ?> · <?= round($d['file_size'] / 1024) ?> Ko</small></div>
    <div class="document-actions"><a class="document-action" target="_blank" rel="noopener" href="users.php?file=<?= (int) $d['id'] ?>">Consulter</a>
    <?= button('delete_document', (int) $d['id'], 'Supprimer définitivement ce document ?') ?></div>
</article>
<?php endforeach; page_end();
