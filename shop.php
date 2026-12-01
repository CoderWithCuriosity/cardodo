<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Opening…</title>
    <?php require_once __DIR__ . '/includes/bootstrap.php'; ?>
    <link rel="stylesheet" href="<?= asset_url('assets/css/style.css') ?>">
    <?php require_once __DIR__ . '/includes/bootstrap.php'; echo theme_style_tag(get_settings()); ?>
</head>
<body class="site">
    <main class="page">
        <p class="muted center">Opening the site…</p>
    </main>
    <!--
      Tracking link landing page. Share shop?c=CODE. It records the click on the
      backend, remembers the link in this browser, then sends the visitor to the home page.
    -->
    <script src="<?= asset_url('config.js') ?>"></script>
    <script>
    (async () => {
        const code = (new URLSearchParams(location.search).get('c') || '').replace(/[^A-Za-z0-9_-]/g, '');
        const key = 'pd_vid';
        let vid = '';
        try { vid = localStorage.getItem(key) || ''; } catch { /* no storage */ }
        if (!/^[a-f0-9]{32}$/.test(vid)) {
            vid = Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');
            try { localStorage.setItem(key, vid); } catch { /* no storage */ }
        }

        try {
            const res = await fetch(`${window.PD_API}/api.php?a=track`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'fetch',
                    'X-Visitor-Id': vid,
                },
                body: JSON.stringify({ code }),
            });
            const data = await res.json();
            // Remember a valid link so later visits and purchases are credited to it.
            if (data.ok && data.ref) localStorage.setItem('pd_ref', data.ref);
        } catch { /* backend unreachable: still send the visitor to the site */ }

        location.replace('./');
    })();
    </script>
</body>
</html>
