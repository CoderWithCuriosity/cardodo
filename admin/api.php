<?php
/*
 * Admin JSON API. Every action except status/login/setup needs a valid
 * X-Admin-Token header (returned at login). save_wallet is multipart/form-data
 * because it can include a QR image.
 */
require __DIR__ . '/../includes/bootstrap.php';

send_cors();
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$action = (string) ($_GET['a'] ?? '');

if ($action === 'status') {
    json_out([
        'ok'         => true,
        'loggedIn'   => admin_is_logged_in(),
        'needsSetup' => get_settings()['admin_hash'] === '',
    ]);
}

if ($action === 'logout') {
    admin_end_session();
    json_out(['ok' => true]);
}

if ($action === 'login' || $action === 'setup') {
    require_json_post();
    $body     = json_body();
    $password = (string) ($body['password'] ?? '');

    if ($action === 'setup') {
        if (strlen($password) < 8) {
            json_out(['ok' => false, 'error' => 'Use at least 8 characters'], 422);
        }
        $created = store_update('settings', function (array &$s) use ($password) {
            if (!empty($s['admin_hash'])) {
                return false;
            }
            $s['admin_hash'] = password_hash($password, PASSWORD_DEFAULT);
            return true;
        });
        if (!$created) {
            json_out(['ok' => false, 'error' => 'Admin is already set up'], 409);
        }
    } else {
        $hash = get_settings()['admin_hash'];
        if ($hash === '') {
            json_out(['ok' => false, 'error' => 'Create an admin password first'], 409);
        }
        if (!password_verify($password, $hash)) {
            usleep(800000); // slow down password guessing
            json_out(['ok' => false, 'error' => 'Wrong password'], 401);
        }
    }

    json_out(['ok' => true, 'token' => admin_create_session()]);
}

if (!admin_is_logged_in()) {
    json_out(['ok' => false, 'error' => 'Please log in first'], 401);
}

$isMultipart = stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data') !== false;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    if ($isMultipart) {
        // Form uploads: POST plus the custom header, same protection as JSON requests.
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            json_out(['ok' => false, 'error' => 'Invalid request'], 400);
        }
    } else {
        require_json_post();
    }
}

$body = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
    ? []
    : ($isMultipart ? $_POST : json_body());

switch ($action) {
    case 'bootstrap':
        json_out(admin_bootstrap());
        break;

    case 'save_package':
        $name = clean_text($body['name'] ?? '', 60);
        if ($name === '') {
            json_out(['ok' => false, 'error' => 'Package name is required'], 422);
        }
        $pkg = [
            'name'        => $name,
            'tokens'      => max(1, min(100000, (int) ($body['tokens'] ?? 0))),
            'price_label' => clean_text($body['price_label'] ?? '', 40),
            'badge'       => clean_text($body['badge'] ?? '', 20),
            'description' => clean_text($body['description'] ?? '', 200),
            'active'      => !empty($body['active']),
            'sort'        => (int) ($body['sort'] ?? 0),
        ];
        $id = preg_replace('/[^a-z0-9_-]/', '', strtolower((string) ($body['id'] ?? '')));

        $id = store_update('packages', function (array &$list) use ($id, $pkg) {
            if ($id === '') {
                $id = 'pkg_' . bin2hex(random_bytes(4));
            }
            foreach ($list as $i => $existing) {
                if (($existing['id'] ?? '') === $id) {
                    $list[$i] = ['id' => $id] + $pkg;
                    return $id;
                }
            }
            $list[] = ['id' => $id] + $pkg;
            return $id;
        });
        json_out(['ok' => true, 'id' => $id]);
        break;

    case 'delete_package':
        $id = (string) ($body['id'] ?? '');
        store_update('packages', function (array &$list) use ($id) {
            $list = array_values(array_filter($list, fn($p) => ($p['id'] ?? '') !== $id));
        });
        json_out(['ok' => true]);
        break;

    case 'save_settings':
        // Only the fields that were sent are changed, so each form can save on its own.
        $updates = [];
        if (array_key_exists('site_name', $body)) {
            $siteName = clean_text($body['site_name'], 60);
            if ($siteName === '') {
                json_out(['ok' => false, 'error' => 'Site name is required'], 422);
            }
            $updates['site_name'] = $siteName;
        }
        if (array_key_exists('tagline', $body))      $updates['tagline']      = clean_text($body['tagline'], 140);
        if (array_key_exists('reveal_title', $body)) $updates['reveal_title'] = clean_text($body['reveal_title'], 60);
        if (array_key_exists('reveal_note', $body))  $updates['reveal_note']  = clean_text($body['reveal_note'], 200);
        if (array_key_exists('reveal_pin', $body)) {
            $updates['reveal_pin'] = substr(preg_replace('/[^A-Za-z0-9-]/', '', (string) $body['reveal_pin']), 0, 32);
        }
        if (array_key_exists('reveal_cost', $body)) {
            $updates['reveal_cost'] = max(0, min(1000, (int) $body['reveal_cost']));
        }
        if (array_key_exists('code_minutes', $body)) {
            $updates['code_minutes'] = max(1, min(120, (int) $body['code_minutes']));
        }
        if (array_key_exists('notify_email', $body)) {
            $email = trim((string) $body['notify_email']);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                json_out(['ok' => false, 'error' => 'Enter a valid email address, or leave it empty to turn email alerts off'], 422);
            }
            $updates['notify_email'] = $email;
        }

        // Colour theme: a preset, or 'custom' with a background and an accent colour.
        if (array_key_exists('theme', $body)) {
            $theme = (string) $body['theme'];
            $updates['theme'] = ($theme === 'custom' || isset(THEME_PRESETS[$theme])) ? $theme : THEME_DEFAULT;
        }
        foreach (['custom_bg' => 'Custom background', 'custom_accent' => 'Custom accent colour'] as $key => $label) {
            if (array_key_exists($key, $body)) {
                $hex = strtolower(trim((string) $body[$key]));
                if (!theme_is_hex($hex)) {
                    json_out(['ok' => false, 'error' => $label . ' must be a colour'], 422);
                }
                $updates[$key] = $hex;
            }
        }

        // SMTP. The password is only changed when a new one is typed, so the form can save without it.
        if (array_key_exists('smtp_host', $body)) $updates['smtp_host'] = substr(trim((string) $body['smtp_host']), 0, 120);
        if (array_key_exists('smtp_port', $body)) $updates['smtp_port'] = max(1, min(65535, (int) $body['smtp_port'] ?: 587));
        if (array_key_exists('smtp_secure', $body)) {
            $updates['smtp_secure'] = in_array($body['smtp_secure'], ['tls', 'ssl', ''], true) ? (string) $body['smtp_secure'] : 'tls';
        }
        if (array_key_exists('smtp_user', $body)) $updates['smtp_user'] = substr(trim((string) $body['smtp_user']), 0, 120);
        if (array_key_exists('smtp_pass', $body) && (string) $body['smtp_pass'] !== '') {
            $updates['smtp_pass'] = (string) $body['smtp_pass'];
        }
        if (array_key_exists('smtp_from', $body)) {
            $from = trim((string) $body['smtp_from']);
            if ($from !== '' && filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
                json_out(['ok' => false, 'error' => 'The "send from" address is not a valid email'], 422);
            }
            $updates['smtp_from'] = $from;
        }

        store_update('settings', function (array &$s) use ($updates) {
            $s = array_merge($s, $updates);
        });
        json_out(['ok' => true]);
        break;

    case 'test_email':
        // Sends one test email to the alert address, so the admin can check the SMTP details.
        $to = trim((string) get_settings()['notify_email']);
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            json_out(['ok' => false, 'error' => 'Save a payment alert email first'], 422);
        }
        $result = send_mail($to, 'Test email from ' . get_settings()['site_name'], "This is a test. Your SMTP settings work.\n");
        if ($result !== true) {
            json_out(['ok' => false, 'error' => $result], 502);
        }
        json_out(['ok' => true]);
        break;

    case 'save_wallet':
        // Token: a preset, or "OTHER" with a typed name.
        $token = $body['token'] ?? '';
        if ($token === 'OTHER') {
            $token = $body['token_other'] ?? '';
        }
        $token = strtoupper(clean_text($token, 12));

        // Network: a preset for that token, or "OTHER" with a typed name.
        $network = (string) ($body['network'] ?? '');
        $network = $network === 'OTHER'
            ? clean_text($body['network_other'] ?? '', 30)
            : clean_text($network, 30);

        $address = preg_replace('/\s+/', '', (string) ($body['address'] ?? ''));

        if ($token === '' || $network === '') {
            json_out(['ok' => false, 'error' => 'Choose a token and a network'], 422);
        }
        if ($address !== '' && !preg_match('/^[A-Za-z0-9]{10,120}$/', $address)) {
            json_out(['ok' => false, 'error' => 'That wallet address does not look valid'], 422);
        }

        // Optional QR image upload.
        $newQr = null;
        if (isset($_FILES['qr']) && ($_FILES['qr']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $newQr = save_qr_upload($_FILES['qr']);
            } catch (RuntimeException $ex) {
                json_out(['ok' => false, 'error' => $ex->getMessage()], 422);
            }
        }

        $id = preg_replace('/[^a-z0-9_-]/', '', strtolower((string) ($body['id'] ?? '')));
        if ($id === '') {
            $id = 'w_' . bin2hex(random_bytes(4));
        }

        $result = store_update('settings', function (array &$s) use ($id, $token, $network, $address, $newQr) {
            $list   = $s['crypto_wallets'] ?? [];
            $oldQr  = '';
            $found  = false;
            foreach ($list as $w) {
                if (($w['id'] ?? '') === $id) {
                    $oldQr = (string) ($w['qr'] ?? '');
                    $found = true;
                    break;
                }
            }

            $qr = $newQr ?? ($found ? $oldQr : '');
            if ($address === '' && $qr === '') {
                return ['error' => 'Add a wallet address, a QR image, or both'];
            }

            $row = ['id' => $id, 'token' => $token, 'network' => $network, 'address' => $address, 'qr' => $qr];
            if ($found) {
                foreach ($list as $i => $w) {
                    if (($w['id'] ?? '') === $id) {
                        $list[$i] = $row;
                    }
                }
            } else {
                $list[] = $row;
            }
            $s['crypto_wallets'] = array_values($list);

            // Replaced QR image: the old file is no longer needed.
            return ['ok' => true, 'old_qr' => ($newQr !== null && $oldQr !== '') ? $oldQr : null];
        });

        if (isset($result['error'])) {
            if ($newQr !== null) {
                delete_qr($newQr);
            }
            json_out(['ok' => false, 'error' => $result['error']], 422);
        }
        if ($result['old_qr'] ?? null) {
            delete_qr($result['old_qr']);
        }
        json_out(['ok' => true, 'id' => $id]);
        break;

    case 'delete_wallet':
        $id = (string) ($body['id'] ?? '');
        $removedQr = store_update('settings', function (array &$s) use ($id) {
            $qr = null;
            $s['crypto_wallets'] = array_values(array_filter($s['crypto_wallets'] ?? [], function ($w) use ($id, &$qr) {
                if (($w['id'] ?? '') === $id) {
                    $qr = $w['qr'] ?? null;
                    return false;
                }
                return true;
            }));
            return $qr;
        });
        if (!empty($removedQr)) {
            delete_qr((string) $removedQr);
        }
        json_out(['ok' => true]);
        break;

    case 'approve_payment':
        $id = (string) ($body['id'] ?? '');

        // Mark the payment approved first, so a double click cannot issue two codes.
        $payment = store_update('payments', function (array &$list) use ($id) {
            foreach ($list as $i => $p) {
                if (($p['id'] ?? '') !== $id) {
                    continue;
                }
                if (($p['status'] ?? '') !== 'pending') {
                    return ['error' => 'This payment was already decided'];
                }
                $list[$i]['status']     = 'approved';
                $list[$i]['decided_at'] = gmdate('c');
                return ['row' => $list[$i]];
            }
            return ['error' => 'Payment not found'];
        });
        if (isset($payment['error'])) {
            json_out(['ok' => false, 'error' => $payment['error']], 409);
        }

        $p   = $payment['row'];
        $row = issue_code($p['vid'], $p['package'], (int) $p['tokens'], $p['ref'] ?? null);

        store_update('payments', function (array &$list) use ($id, $row) {
            foreach ($list as $i => $p) {
                if (($p['id'] ?? '') === $id) {
                    $list[$i]['code'] = $row['code'];
                }
            }
        });

        log_event('buy', [
            'vid'     => $p['vid'],
            'ref'     => $p['ref'] ?? null,
            'package' => $p['package'],
            'tokens'  => (int) $p['tokens'],
            'code'    => $row['code'],
            'source'  => 'crypto',
        ]);
        json_out(['ok' => true, 'code' => $row['code']]);
        break;

    case 'reject_payment':
        $id = (string) ($body['id'] ?? '');
        $result = store_update('payments', function (array &$list) use ($id) {
            foreach ($list as $i => $p) {
                if (($p['id'] ?? '') !== $id) {
                    continue;
                }
                if (($p['status'] ?? '') !== 'pending') {
                    return ['error' => 'This payment was already decided'];
                }
                $list[$i]['status']     = 'rejected';
                $list[$i]['decided_at'] = gmdate('c');
                return ['ok' => true];
            }
            return ['error' => 'Payment not found'];
        });
        if (isset($result['error'])) {
            json_out(['ok' => false, 'error' => $result['error']], 409);
        }
        json_out(['ok' => true]);
        break;

    case 'change_password':
        $current = (string) ($body['current'] ?? '');
        $new     = (string) ($body['new'] ?? '');
        if (!password_verify($current, get_settings()['admin_hash'])) {
            json_out(['ok' => false, 'error' => 'Current password is wrong'], 401);
        }
        if (strlen($new) < 8) {
            json_out(['ok' => false, 'error' => 'New password needs at least 8 characters'], 422);
        }
        store_update('settings', function (array &$s) use ($new) {
            $s['admin_hash'] = password_hash($new, PASSWORD_DEFAULT);
        });
        // Sign out every other session. This one gets a fresh token.
        admin_end_session(true);
        json_out(['ok' => true, 'token' => admin_create_session()]);
        break;

    case 'create_link':
        $name = clean_text($body['name'] ?? '', 60);
        if ($name === '') {
            json_out(['ok' => false, 'error' => 'Give the link a name'], 422);
        }
        $code = random_code(8);
        store_update('links', function (array &$links) use ($name, $code) {
            $links[] = ['code' => $code, 'name' => $name, 'created_at' => gmdate('c')];
        });
        json_out(['ok' => true, 'code' => $code]);
        break;

    case 'delete_link':
        $code = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($body['code'] ?? ''));
        store_update('links', function (array &$links) use ($code) {
            $links = array_values(array_filter($links, fn($l) => ($l['code'] ?? '') !== $code));
        });
        json_out(['ok' => true]);
        break;

    case 'grant_tokens':
        $vid   = preg_replace('/[^a-f0-9]/', '', (string) ($body['vid'] ?? ''));
        $delta = max(-100000, min(100000, (int) ($body['tokens'] ?? 0)));
        if ($delta === 0) {
            json_out(['ok' => false, 'error' => 'Enter a number other than 0'], 422);
        }
        $balance = store_update('users', function (array &$users) use ($vid, $delta) {
            if (!isset($users[$vid])) {
                return null;
            }
            $users[$vid]['balance'] = max(0, (int) ($users[$vid]['balance'] ?? 0) + $delta);
            return $users[$vid]['balance'];
        });
        if ($balance === null) {
            json_out(['ok' => false, 'error' => 'User not found'], 404);
        }
        log_event('grant', ['vid' => $vid, 'tokens' => $delta, 'by' => 'admin']);
        json_out(['ok' => true, 'balance' => $balance]);
        break;

    case 'clear_visits':
        // Removes visit and click records and resets visit counts. Users and tokens stay.
        store_update('events', function (array &$events) {
            $events = array_values(array_filter($events, fn($e) => !in_array($e['type'] ?? '', ['visit', 'click'], true)));
        });
        store_update('users', function (array &$users) {
            foreach ($users as $vid => $u) {
                $users[$vid]['visits'] = 0;
            }
        });
        json_out(['ok' => true]);
        break;

    case 'clear_users':
        // Removes every visitor, their balance, and every issued access code (the tokens in use).
        // Payment requests stay, so the sales history is kept.
        store_update('users', function (array &$users) {
            $users = [];
        });
        store_update('codes', function (array &$codes) {
            $codes = [];
        });
        json_out(['ok' => true]);
        break;

    default:
        json_out(['ok' => false, 'error' => 'Unknown action'], 404);
}

function random_code(int $length): string
{
    $alphabet = 'abcdefghijkmnopqrstuvwxyz23456789';
    $code = '';
    for ($i = 0; $i < $length; $i++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $code;
}

/** Everything the dashboard needs in one request. */
function admin_bootstrap(): array
{
    $settings = get_settings();
    unset($settings['admin_hash']);
    // Never send the SMTP password back to the browser. Only say whether one is saved.
    $settings['smtp_pass_set'] = $settings['smtp_pass'] !== '';
    unset($settings['smtp_pass']);

    $events   = store_read('events');
    $users    = store_read('users');
    $links    = store_read('links');
    $codes    = store_read('codes');
    $payments = store_read('payments');

    $counterFor = ['visit' => 'visits', 'click' => 'clicks', 'buy' => 'buys', 'reveal' => 'reveals'];
    $totals = ['visits' => 0, 'clicks' => 0, 'buys' => 0, 'reveals' => 0, 'tokens_sold' => 0, 'tokens_spent' => 0];

    $daily = [];
    for ($i = 13; $i >= 0; $i--) {
        $daily[gmdate('Y-m-d', time() - $i * 86400)] = ['visit' => 0, 'click' => 0];
    }

    $perLink = [];
    foreach ($events as $e) {
        $type = (string) ($e['type'] ?? '');
        if (!isset($counterFor[$type])) {
            continue;
        }
        $ref = (string) ($e['ref'] ?? '');
        $vid = (string) ($e['vid'] ?? '');
        $day = substr((string) ($e['at'] ?? ''), 0, 10);

        if (isset($daily[$day][$type])) {
            $daily[$day][$type]++;
        }
        $totals[$counterFor[$type]]++;
        if ($type === 'buy') {
            $totals['tokens_sold'] += (int) ($e['tokens'] ?? 0);
        }
        if ($type === 'reveal') {
            $totals['tokens_spent'] += (int) ($e['cost'] ?? 0);
        }

        if ($ref !== '') {
            $perLink[$ref] ??= ['clicks' => 0, 'visits' => 0, 'buys' => 0, 'reveals' => 0, 'tokens_sold' => 0, 'people' => []];
            $perLink[$ref][$counterFor[$type]]++;
            if ($type === 'buy') {
                $perLink[$ref]['tokens_sold'] += (int) ($e['tokens'] ?? 0);
            }
            if ($vid !== '') {
                $perLink[$ref]['people'][$vid] = true;
            }
        }
    }

    $totals['people']           = count($users);
    $totals['codes']            = count($codes);
    $totals['active_links']     = count($links);
    $totals['pending_payments'] = count(array_filter($payments, fn($p) => ($p['status'] ?? '') === 'pending'));

    $linksOut = [];
    foreach ($links as $l) {
        $p = $perLink[(string) ($l['code'] ?? '')] ?? null;
        $linksOut[] = $l + ['stats' => [
            'clicks'      => $p['clicks'] ?? 0,
            'visits'      => $p['visits'] ?? 0,
            'buys'        => $p['buys'] ?? 0,
            'reveals'     => $p['reveals'] ?? 0,
            'tokens_sold' => $p['tokens_sold'] ?? 0,
            'unique'      => $p ? count($p['people']) : 0,
        ]];
    }

    $now = time();
    $codesOut = [];
    foreach (array_reverse($codes) as $c) {
        $status = !empty($c['used_at']) ? 'used' : (strtotime($c['expires_at']) > $now ? 'active' : 'expired');
        $codesOut[] = [
            'code'       => $c['code'],
            'package'    => $c['package'],
            'tokens'     => (int) $c['tokens'],
            'vid'        => $c['vid'],
            'ref'        => $c['ref'] ?? null,
            'created_at' => $c['created_at'],
            'expires_at' => $c['expires_at'],
            'used_at'    => $c['used_at'] ?? null,
            'status'     => $status,
        ];
    }

    $usersOut = array_values($users);
    usort($usersOut, fn($a, $b) => strcmp((string) ($b['last_seen'] ?? ''), (string) ($a['last_seen'] ?? '')));

    // Newest first. Pending payments are listed first so they are easy to act on.
    $paymentsOut = array_reverse($payments);
    usort($paymentsOut, fn($a, $b) => (($a['status'] ?? '') === 'pending' ? 0 : 1) <=> (($b['status'] ?? '') === 'pending' ? 0 : 1));

    $warnings = [];
    $pin = trim((string) ($settings['reveal_pin'] ?? ''));
    if ($pin === '') {
        $warnings[] = 'No reveal PIN is set, so buyers cannot reveal anything. Set one in Reveal & site.';
    } elseif ($pin === '0000') {
        $warnings[] = 'Your reveal PIN is still the default 0000. Change it in Reveal & site.';
    }
    if (empty($settings['crypto_wallets'])) {
        $warnings[] = 'No crypto wallets yet. Buyers cannot pay until you add one in the Payments tab.';
    }

    return [
        'ok'       => true,
        'settings' => $settings,
        'theme_presets' => theme_presets_list(),
        'presets'  => CRYPTO_PRESETS,
        'packages' => get_packages(true),
        'links'    => $linksOut,
        'totals'   => $totals,
        'daily'    => $daily,
        'events'   => array_slice(array_reverse($events), 0, 500),
        'users'    => array_slice($usersOut, 0, 500),
        'codes'    => array_slice($codesOut, 0, 300),
        'payments' => array_slice($paymentsOut, 0, 300),
        'warnings' => $warnings,
    ];
}
