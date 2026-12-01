<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Home</title>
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
<body class="site page-home" data-page="home">
    <div class="bg-orbs" aria-hidden="true"><span></span><span></span><span></span></div>
    <div class="bg-grid" aria-hidden="true"></div>

    <header class="topbar">
        <a class="brand" href="./">
            <svg class="icon brand-icon" aria-hidden="true"><use href="assets/icons.svg#logo"/></svg>
            <span data-site-name>Cardodo</span>
        </a>
        <nav class="site-nav" aria-label="Main">
            <a href="./" class="site-nav-link active">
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
            <a href="reveal" class="site-nav-link">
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
<section class="hero">
    <p class="eyebrow">
        <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#bolt"/></svg>
        <span data-tagline>Buy tokens. Spend them. Reveal your PIN.</span>
    </p>
    <h1>Unlock your <span class="grad">secret PIN</span> in seconds.</h1>
    <p class="lead">Buy a token pack, get a one-time code, and enter it to reveal your PIN. The code expires fast, so use it right away.</p>
    <div class="cta">
        <a href="buy" class="btn btn-primary">
            <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#coin"/></svg> Buy tokens
        </a>
        <a href="reveal" class="btn btn-ghost">
            <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#unlock"/></svg> Reveal PIN
        </a>
    </div>
</section>

<section class="steps">
    <article class="card step">
        <span class="step-num">1</span>
        <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#coin"/></svg>
        <h3>Buy tokens</h3>
        <p class="muted">Pick a pack. You get a code straight away.</p>
    </article>
    <article class="card step">
        <span class="step-num">2</span>
        <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#key"/></svg>
        <h3>Get your code</h3>
        <p class="muted">The code expires in <span data-code-minutes>5</span> minutes and works once.</p>
    </article>
    <article class="card step">
        <span class="step-num">3</span>
        <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#unlock"/></svg>
        <h3>Reveal PIN</h3>
        <p class="muted">Enter the code on the reveal page to see your PIN.</p>
    </article>
</section>

<section class="fine-wrap">
    <p class="fine">
        <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#shield"/></svg>
        Demo mode: no payment is taken. Real payments can be connected later.
    </p>
</section>
    </main>

    <footer class="footer">
        <span><svg class="icon" aria-hidden="true"><use href="assets/icons.svg#logo"/></svg> <span data-site-name>Cardodo</span></span>
        <span class="muted">Tokens unlock your PIN. Keep it to yourself.</span>
    </footer>

    <div id="toasts" class="toasts" aria-live="polite"></div>
    <script src="<?= asset_url('config.js') ?>"></script>
    <script src="<?= asset_url('assets/js/app.js') ?>" defer></script>
</body>
</html>
