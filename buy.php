<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Buy tokens</title>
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
<body class="site page-buy" data-page="buy">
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
            <a href="buy" class="site-nav-link active">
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
<section class="page-head">
    <p class="eyebrow"><svg class="icon" aria-hidden="true"><use href="assets/icons.svg#coin"/></svg><span>Step 1 of 3</span></p>
    <h1>Buy <span class="grad">tokens</span></h1>
    <p class="lead">Choose a package. You will get a one-time code that expires in <strong><span data-code-minutes>5</span> minutes</strong>.</p>
</section>

<!-- Shown only after the buyer clicks Buy: the address and QR appear here, never before -->
<section class="payment-panel hidden" id="paymentPanel" aria-live="polite">
    <div class="card payment-card">
        <div class="payment-top">
            <span class="pill pending" id="paymentStatus">Awaiting payment</span>
            <span class="muted small" id="paymentPkg"></span>
        </div>
        <p class="ref-line">Payment ID <strong id="paymentRef">PAY-000000</strong></p>
        <p class="muted small">Send the exact amount in <strong id="paymentToken"></strong> on the <strong id="paymentNetwork"></strong> network to the address below.</p>
        <p class="notice-box">
            <strong>This is not your access code.</strong> Your access code appears on the <a href="code">My code</a> page only after our team confirms your payment.
        </p>
        <div id="paymentWallet"></div>
    </div>
</section>

<section class="method-section" id="methodPicker" aria-label="Payment method">
    <div class="skeleton"></div>
</section>

<section id="packageList" class="packages-grid" aria-label="Token packages">
    <div class="skeleton"></div>
    <div class="skeleton"></div>
    <div class="skeleton"></div>
</section>

<p class="fine">
    <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#shield"/></svg>
    Send the exact crypto to the address shown, then wait for confirmation.
</p>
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
