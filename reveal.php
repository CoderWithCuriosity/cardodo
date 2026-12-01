<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Reveal PIN</title>
    <meta name="description" content="Buy tokens. Spend them. Reveal your PIN.">
    <meta name="theme-color" content="#ffffff">
    <link rel="icon" href="assets/icons.svg#logo">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <?php require_once __DIR__ . '/includes/bootstrap.php'; ?>
    <link rel="stylesheet" href="<?= asset_url('assets/css/style.css') ?>">
    <?php require_once __DIR__ . '/includes/bootstrap.php'; echo theme_style_tag(get_settings()); ?>
</head>
<body class="site page-reveal" data-page="reveal">
    <div class="bg-orbs" aria-hidden="true"><span></span><span></span><span></span></div>
    <div class="bg-grid" aria-hidden="true"></div>

    <header class="topbar">
        <a class="brand" href="./">
            <svg class="icon brand-icon" aria-hidden="true"><use href="assets/icons.svg#logo"/></svg>
            <span data-site-name>Cardcode</span>
        </a>
        <nav class="site-nav" aria-label="Main">
            <a href="./" class="site-nav-link">
                <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#grid"/></svg>
                <span>Home</span>
            </a>
            <a href="buy" class="site-nav-link">
                <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#coin"/></svg>
                <span>Buy tokens</span>
            </a>
            <a href="code" class="site-nav-link">
                <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#key"/></svg>
                <span>My code</span>
            </a>
            <a href="reveal" class="site-nav-link active">
                <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#unlock"/></svg>
                <span>Reveal PIN</span>
            </a>
        </nav>
        <div class="balance" id="balancePill" aria-live="polite" title="Leftover tokens you can use to reveal">
            <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#coin"/></svg>
            <strong id="balance">0</strong>
            <small>tokens</small>
        </div>
    </header>

    <main class="page">
<section class="page-head">
    <p class="eyebrow"><svg class="icon" aria-hidden="true"><use href="assets/icons.svg#unlock"/></svg><span>Step 3 of 3</span></p>
    <h1 id="revealTitle">Your secret PIN</h1>
    <p class="lead" id="revealNote">Keep this PIN private. Every reveal spends tokens.</p>
</section>

<section class="reveal-page">
    <div class="card vault" id="vaultCard">
        <div class="pin-slots" id="pinLocked" aria-hidden="true">
            <span class="slot ghost">•</span><span class="slot ghost">•</span><span class="slot ghost">•</span><span class="slot ghost">•</span>
        </div>
        <div class="pin-slots hidden" id="pinOpen" aria-live="polite"></div>

        <form class="code-form" id="revealForm" autocomplete="off">
            <label class="field">
                <span>Enter your access code</span>
                <input id="codeInput" name="code" type="text" autocapitalize="characters" spellcheck="false"
                       maxlength="9" placeholder="XXXX-XXXX" required>
            </label>
            <button class="btn btn-primary btn-lg btn-block" id="revealBtn" type="submit" disabled>
                <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#unlock"/></svg> Reveal PIN
            </button>
        </form>

        <div class="no-code-help">
            <p class="small muted">Don't have a code yet? Your code is on the My code page after your payment is confirmed.</p>
            <div class="no-code-actions">
                <a class="btn btn-ghost btn-sm" href="code">
                    <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#key"/></svg> Go to My code
                </a>
                <a class="btn btn-ghost btn-sm" href="buy">
                    <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#coin"/></svg> Buy tokens
                </a>
            </div>
        </div>

        <div class="balance-use hidden" id="balanceUse">
            <p class="muted small" id="balanceText"></p>
            <button class="btn btn-ghost" id="useBalanceBtn" type="button">
                <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#coin"/></svg> Use leftover tokens
            </button>
        </div>

        <div class="reveal-actions hidden" id="revealActions">
            <button class="btn btn-ghost" id="copyBtn" type="button">
                <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#copy"/></svg> Copy PIN
            </button>
        </div>
        <p class="muted small center" id="revealCost"></p>
    </div>
</section>
    </main>

    <footer class="footer">
        <span><svg class="icon" aria-hidden="true"><use href="assets/icons.svg#logo"/></svg> <span data-site-name>Cardcode</span></span>
        <span class="muted">Tokens unlock your PIN. Keep it to yourself.</span>
    </footer>

    <div id="toasts" class="toasts" aria-live="polite"></div>
    <script src="<?= asset_url('config.js') ?>"></script>
    <script src="<?= asset_url('assets/js/app.js') ?>" defer></script>
</body>
</html>
