<?php
/** @var string $templateFile */
$navItems = [
    ['page' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'bi-grid-1x2-fill', 'url' => url('dashboard')],
    ['page' => 'missing-articles', 'label' => 'Artikel', 'icon' => 'bi-box-seam', 'url' => url('missing-articles')],
    ['page' => 'missing-categories', 'label' => 'Warengruppen', 'icon' => 'bi-diagram-3-fill', 'url' => url('missing-categories')],
    ['page' => 'missing-attributes', 'label' => 'Attribute', 'icon' => 'bi-sliders2', 'url' => url('missing-attributes')],
    ['page' => 'settings', 'label' => 'Settings', 'icon' => 'bi-gear-fill', 'url' => url('settings')],
    ['page' => 'backups', 'label' => 'Backups', 'icon' => 'bi-hdd-stack-fill', 'url' => url('backups')],
];
$currentTitle = $title ?? config('app.name');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($currentTitle) ?> | <?= e(config('app.name')) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(rtrim((string) config('app.base_path', ''), '/')) ?>/assets/css/app.css" rel="stylesheet">
</head>
<body class="app-shell">
<div class="app-frame">
    <aside class="app-sidebar">
        <a class="app-sidebar__brand" href="https://it-evolution.eu" target="_blank" rel="noopener noreferrer" aria-label="IT-Evolution Website öffnen">
            <span class="app-sidebar__logo">
                <img src="<?= e(rtrim((string) config('app.base_path', ''), '/')) ?>/assets/img/it-evolution-logo.png" alt="IT-Evolution">
            </span>
            <div>
                <div class="app-sidebar__title">TranslationTool</div>
                <div class="app-sidebar__subtitle">by IT-Evolution</div>
            </div>
        </a>

        <nav class="sidebar-nav">
            <div class="sidebar-nav__label">Navigation</div>
            <?php foreach ($navItems as $navItem): ?>
                <?php
                $isActive = ($page ?? '') === $navItem['page']
                    || ($navItem['page'] === 'missing-articles' && in_array(($page ?? ''), ['article-edit'], true))
                    || ($navItem['page'] === 'missing-categories' && in_array(($page ?? ''), ['category-edit'], true))
                    || ($navItem['page'] === 'missing-attributes' && in_array(($page ?? ''), ['attribute-edit'], true))
                    || ($navItem['page'] === 'backups' && in_array(($page ?? ''), ['backups-download'], true));
                ?>
                <a class="sidebar-link <?= $isActive ? 'is-active' : '' ?>" href="<?= e($navItem['url']) ?>">
                    <i class="bi <?= e($navItem['icon']) ?>"></i>
                    <span><?= e($navItem['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="app-sidebar__panel">
            <div class="app-sidebar__panel-label">Status</div>
            <div class="app-sidebar__panel-title"><?= !empty($setupIssues) ? 'Setup prüfen' : 'System bereit' ?></div>
            <div class="app-sidebar__panel-text">
                <?= !empty($setupIssues)
                    ? 'Es fehlen noch Tracking-Tabellen für Teile des Dashboards.'
                    : 'Dashboard, KI-Importe und Übersetzungslisten sind aktiv.' ?>
            </div>
        </div>

        <a class="app-sidebar__credit" href="https://it-evolution.eu" target="_blank" rel="noopener noreferrer">
            <span>TranslationTool by</span>
            <strong>IT-Evolution</strong>
            <i class="bi bi-box-arrow-up-right"></i>
        </a>
    </aside>

    <div class="app-main">
        <header class="app-topbar">
            <div>
                <div class="app-topbar__eyebrow">Admin Dashboard</div>
                <h1 class="app-topbar__title"><?= e($currentTitle) ?></h1>
            </div>

            <div class="app-topbar__actions">
                <a class="btn btn-outline-primary" href="<?= e(url('settings')) ?>">
                    <i class="bi bi-gear-fill me-2"></i>Settings
                </a>
                <a class="btn btn-primary" href="<?= e(url('backups')) ?>">
                    <i class="bi bi-hdd-stack-fill me-2"></i>Backups
                </a>
                <div class="app-profile-chip">
                    <div class="app-profile-chip__avatar">A</div>
                    <div>
                        <div class="app-profile-chip__name">Admin</div>
                        <div class="app-profile-chip__role">Workspace Owner</div>
                    </div>
                </div>
            </div>
        </header>

        <main class="app-content">
            <?php if (!empty($flash)): ?>
                <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
                    <?= e($flash['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Schließen"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($setupIssues)): ?>
                <div class="alert alert-warning shadow-sm" role="alert">
                    Es fehlen in der verbundenen Datenbank die Tabellen für fehlende Übersetzungen:
                    <strong><?= e(implode(', ', $setupIssues)) ?></strong>.
                    Das Dashboard und die Listen bleiben deshalb leer.
                </div>
            <?php endif; ?>

            <?php require $templateFile; ?>
        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
