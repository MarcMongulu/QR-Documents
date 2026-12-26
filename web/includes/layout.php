<?php
// Menu et en-tête communs à l'administration
if (!function_exists('escape')) {
    function escape($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
}
function sidebar(string $active): void
{
    $name = $_SESSION['admin_username'] ?? '';
    $links = [
        'dashboard' => ['▦', 'Tableau de bord'], 'folders' => ['▣', 'Dossiers'],
        'documents' => ['▤', 'Documents'], 'shares' => ['⌗', 'Partages QR'],
        'trash' => ['▥', 'Corbeille'],
    ];
    if (!empty($_SESSION['is_super'])) {
        $links['users'] = ['♙', 'Administrateurs'];
    }
    echo '<aside class="sidebar"><div class="brand"><span class="brand-mark">QR</span>'
        . '<div><strong>DOCUMENTS</strong><small>ADMINISTRATION</small></div></div>'
        . '<div class="sidebar-label">MENU PRINCIPAL</div><nav class="navigation">';
    foreach ($links as $page => [$icon, $label]) {
        $class = $page === $active ? 'nav-link active' : 'nav-link';
        echo "<a href=\"$page.php\" class=\"$class\"><span>$icon</span> $label</a>";
    }
    echo '</nav><div class="sidebar-bottom"><div class="admin-profile"><div class="avatar">'
        . escape(mb_strtoupper(mb_substr($name, 0, 1))) . '</div><div class="profile-info"><strong>'
        . escape($name) . '</strong><small>Administrateur</small></div></div>'
        . '<a href="../../backend/auth/logout.php" class="logout-link">↗ Déconnexion</a></div></aside>';
}
function page_start(string $active, string $title): void
{
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><link rel="icon" type="image/jpeg" href="../assets/images/favicon.jpg">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>' . escape($title) . ' | QR DOCUMENTS</title>'
        . '<link rel="stylesheet" href="../css/admin.css"><link rel="stylesheet" href="../css/folders.css">'
        . '<link rel="stylesheet" href="../css/shares.css"></head><body><div class="admin-layout">';
    sidebar($active);
    echo '<main class="main-content"><header class="topbar"><div><span class="breadcrumb">Administration /</span> <strong>'
        . escape($title) . '</strong></div></header><section class="dashboard-content folders-content">';
}
function page_end(): void
{
    echo '</section></main></div></body></html>';
}
