<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin</title>
    <meta name="theme-color" content="#ffffff">
    <link rel="icon" href="../assets/icons.svg#logo">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <?php require_once __DIR__ . '/../includes/bootstrap.php'; ?>
    <link rel="stylesheet" href="<?= asset_url('assets/css/style.css', '../') ?>">
    <?php require_once __DIR__ . '/../includes/bootstrap.php'; echo theme_style_tag(get_settings()); ?>
</head>
<body class="admin-login">
<div class="bg-orbs" aria-hidden="true"><span></span><span></span><span></span></div>
<div class="bg-grid" aria-hidden="true"></div>

<!-- Login or first-run setup form. admin.js fills this in. -->
<main class="login-wrap hidden" id="loginView"></main>

<!-- Dashboard. Shown by admin.js after a valid login. -->
<div id="shell" class="hidden">
    <div class="admin-shell">
        <!-- Desktop sidebar -->
        <aside class="sidebar" aria-label="Admin navigation">
            <a class="brand" href="../">
                <svg class="icon brand-icon" aria-hidden="true"><use href="../assets/icons.svg#logo"/></svg>
                <span><span data-site-name>Cardcode</span> <em>admin</em></span>
            </a>
            <nav class="nav" id="nav" aria-label="Sections"></nav>
            <button class="nav-item logout" id="logoutBtn" type="button">
                <svg class="icon" aria-hidden="true"><use href="../assets/icons.svg#logout"/></svg>
                <span>Sign out</span>
            </button>
        </aside>

        <div class="admin-col">
            <!-- Phone top bar -->
            <header class="app-bar">
                <a class="brand brand-sm" href="../">
                    <svg class="icon brand-icon" aria-hidden="true"><use href="../assets/icons.svg#logo"/></svg>
                </a>
                <h1 class="app-title" id="appTitle">Overview</h1>
                <a class="btn btn-ghost btn-sm" href="../" target="_blank" rel="noopener">
                    <svg class="icon" aria-hidden="true"><use href="../assets/icons.svg#eye"/></svg> Site
                </a>
            </header>

            <main class="main">
                <div id="view" class="view">
                    <div class="skeleton tall"></div>
                </div>
            </main>
        </div>
    </div>

    <!-- Phone bottom bar -->
    <nav class="bottom-nav" id="bottomNav" aria-label="Quick navigation">
        <button type="button" class="bn-item" data-tab="overview">
            <svg class="icon" aria-hidden="true"><use href="../assets/icons.svg#grid"/></svg><span>Home</span>
        </button>
        <button type="button" class="bn-item" data-tab="payments">
            <svg class="icon" aria-hidden="true"><use href="../assets/icons.svg#coin"/></svg><span>Payments</span>
            <b class="badge" id="pendingBadge" hidden></b>
        </button>
        <button type="button" class="bn-item" data-tab="links">
            <svg class="icon" aria-hidden="true"><use href="../assets/icons.svg#link"/></svg><span>Links</span>
        </button>
        <button type="button" class="bn-item" id="moreBtn" aria-expanded="false" aria-controls="moreSheet">
            <svg class="icon" aria-hidden="true"><use href="../assets/icons.svg#sliders"/></svg><span>More</span>
        </button>
    </nav>

    <!-- "More" drop-up menu on phones -->
    <div class="more-sheet hidden" id="moreSheet" role="menu">
        <div class="more-list" id="moreList"></div>
        <button type="button" class="more-item danger" id="moreLogout" role="menuitem">
            <svg class="icon" aria-hidden="true"><use href="../assets/icons.svg#logout"/></svg> Sign out
        </button>
    </div>
</div>

<div id="modalRoot"></div>
<div id="toasts" class="toasts" aria-live="polite"></div>
<script src="<?= asset_url('config.js', '../') ?>"></script>
<script src="<?= asset_url('assets/js/admin.js', '../') ?>" defer></script>
</body>
</html>
