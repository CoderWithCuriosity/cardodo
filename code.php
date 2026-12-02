<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>My code</title>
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
<body class="site page-code" data-page="code">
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
            <a href="code" class="site-nav-link active">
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
<section class="page-head">
    <p class="eyebrow"><svg class="icon" aria-hidden="true"><use href="assets/icons.svg#key"/></svg><span>Step 2 of 3</span></p>
    <h1>Your <span class="grad">access code</span></h1>
    <p class="lead">Keep it to yourself. It works once, only on this device.</p>
</section>

<section class="code-page" id="codeEmpty">
    <div class="card empty-card">
        <svg class="icon big" aria-hidden="true"><use href="assets/icons.svg#coin"/></svg>
        <h2>No active code</h2>
        <p class="muted">Buy a token package to get a code.</p>
        <a class="btn btn-primary" href="buy"><svg class="icon" aria-hidden="true"><use href="assets/icons.svg#coin"/></svg> Buy tokens</a>
    </div>
</section>

<section class="code-page hidden" id="paymentWait">
    <div class="card ticket">
        <div class="ticket-top">
            <span class="pill pending">Awaiting payment</span>
        </div>
        <p class="ticket-meta"><span id="payPackage"></span> · <span id="payTokens"></span> tokens</p>
        <p class="small muted">Payment in <strong id="payMethod"></strong></p>
        <p class="ref-line">Payment ID <strong id="payRef">PAY-000000</strong></p>
        <p class="notice-box"><strong>No access code yet.</strong> It appears here once the payment is confirmed. The Payment ID is only for your records and any memo field.</p>
        <div class="waiting-steps">
            <p><span class="step-dot done"></span> Payment requested</p>
            <p><span class="step-dot"></span> Payment confirmed by our team</p>
            <p><span class="step-dot"></span> Your access code appears here</p>
        </div>
        <p class="small muted center" id="payNote"></p>
    </div>
</section>

<section class="code-page hidden" id="codeActive">
    <div class="card ticket">
        <div class="ticket-top">
            <span class="pill ok" id="codeStatus">Active</span>
            <span class="timer" id="codeTimer" aria-label="Time left">--:--</span>
        </div>
        <p class="ticket-meta"><span id="codePackage"></span> · <span id="codeTokens"></span> tokens</p>
        <p class="access-label">Access code · type this on the Reveal PIN page</p>
        <div class="code-display" id="codeValue">----</div>
        <div class="ticket-bar"><span id="codeBar"></span></div>
        <div class="code-actions">
            <button class="btn btn-ghost" type="button" id="copyCodeBtn">
                <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#copy"/></svg> Copy code
            </button>
            <a class="btn btn-primary" href="reveal">
                <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#unlock"/></svg> Go to reveal
            </a>
        </div>
    </div>
    <p class="small muted center">Once the timer hits zero the code stops working. Buy again for a new one.</p>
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
