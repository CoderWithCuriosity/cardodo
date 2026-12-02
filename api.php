<?php
/*
 * Public JSON API used by the frontend. Visitor identity comes from the X-Visitor-Id header.
 *   GET  api.php?a=state    -> balance, packages, crypto wallets, reveal settings, active code or payment
 *   POST api.php?a=visit    -> { referrer }  records a home page visit
 *   POST api.php?a=track    -> { code }      records a tracking-link click, returns the link code if valid
 *   POST api.php?a=buy      -> { package_id, wallet_id }  creates a payment reference to pay against
 *   POST api.php?a=reveal   -> { code } or { use_balance: true }   returns the PIN
 */
require __DIR__ . '/includes/bootstrap.php';

send_cors();
header('X-Content-Type-Options: nosniff');

$vid    = visitor_id();
$action = (string) ($_GET['a'] ?? 'state');

switch ($action) {
    case 'state':
        json_out(public_state($vid));
        break;

    case 'visit':
        require_json_post();
        $body = json_body();
        $ref  = ref_code();
        store_update('users', function (array &$users) use ($vid, $ref) {
            touch_user($users, $vid, $ref);
            $users[$vid]['visits'] = (int) $users[$vid]['visits'] + 1;
        });
        log_event('visit', [
            'vid'      => $vid,
            'ref'      => $ref,
            'page'     => 'index',
            'referrer' => clean_text($body['referrer'] ?? '', 300),
        ]);
        json_out(['ok' => true]);
        break;

    case 'track':
        require_json_post();
        $body = json_body();
        $code = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($body['code'] ?? ''));

        $link = null;
        if ($code !== '') {
            foreach (store_read('links') as $candidate) {
                if (($candidate['code'] ?? '') === $code) {
                    $link = $candidate;
                    break;
                }
            }
        }
        if ($link !== null) {
            store_update('users', function (array &$users) use ($vid, $code) {
                touch_user($users, $vid, $code);
            });
            log_event('click', [
                'vid'      => $vid,
                'ref'      => $code,
                'link'     => (string) ($link['name'] ?? $code),
                'referrer' => clean_text($body['referrer'] ?? '', 300),
            ]);
        }
        // The frontend stores this code and sends it as X-Ref from now on.
        json_out(['ok' => true, 'ref' => $link !== null ? $code : null]);
        break;

    case 'buy':
        require_json_post();
        $body = json_body();
        buy_package($vid, (string) ($body['package_id'] ?? ''), (string) ($body['wallet_id'] ?? ''));
        break;

    case 'reveal':
        require_json_post();
        reveal_pin($vid, json_body());
        break;

    default:
        json_out(['ok' => false, 'error' => 'Unknown action'], 404);
}

/**
 * What every visitor may see before buying: token and network only.
 * Addresses and QR codes are released only inside a payment the buyer created.
 */
function wallet_options(array $settings): array
{
    return array_map(fn($w) => [
        'id'      => $w['id'],
        'token'   => $w['token'],
        'network' => $w['network'],
    ], public_wallets($settings));
}

function public_payment(array $p): array
{
    return [
        'reference' => $p['reference'],
        'package'   => $p['package'],
        'tokens'    => (int) $p['tokens'],
        'status'    => $p['status'],
        'token'     => $p['token'] ?? '',
        'network'   => $p['network'] ?? '',
        'address'   => $p['address'] ?? '',
        'qr_url'    => $p['qr_url'] ?? '',
    ];
}

function public_state(string $vid): array
{
    $s     = get_settings();
    $users = store_read('users');
    $u     = $users[$vid] ?? [];
    $now   = time();

    // Most recent code this visitor bought that is still usable.
    $pending = null;
    foreach (store_read('codes') as $c) {
        if (($c['vid'] ?? '') === $vid && empty($c['used_at']) && strtotime($c['expires_at']) > $now) {
            $pending = $c;
        }
    }

    // Latest payment waiting for approval, or a rejection from the last 30 minutes.
    $payment = null;
    foreach (store_read('payments') as $p) {
        if (($p['vid'] ?? '') !== $vid) {
            continue;
        }
        if (($p['status'] ?? '') === 'pending') {
            $payment = $p;
        } elseif (($p['status'] ?? '') === 'rejected' && $payment === null
            && strtotime((string) $p['decided_at']) > $now - 1800) {
            $payment = $p;
        }
    }

    return [
        'ok'       => true,
        'site'     => ['name' => $s['site_name'], 'tagline' => $s['tagline']],
        'reveal'   => [
            'title'     => $s['reveal_title'],
            'note'      => $s['reveal_note'],
            'cost'      => (int) $s['reveal_cost'],
            'available' => trim((string) $s['reveal_pin']) !== '',
        ],
        'code_minutes'    => max(1, (int) (get_packages()[0]['expire_minutes'] ?? $s['code_minutes'])),
        'crypto_wallets'  => wallet_options($s),
        'packages'        => get_packages(),
        'user'            => [
            'balance' => (int) ($u['balance'] ?? 0),
            'reveals' => (int) ($u['reveals'] ?? 0),
        ],
        'pending'         => $pending === null ? null : [
            'code'       => $pending['code'],
            'tokens'     => (int) $pending['tokens'],
            'package'    => $pending['package'],
            'expires_at' => $pending['expires_at'],
        ],
        'payment'         => $payment === null ? null : public_payment($payment),
    ];
}

function buy_package(string $vid, string $packageId, string $walletId): void
{
    $package = null;
    foreach (get_packages() as $p) {
        if (($p['id'] ?? '') === $packageId) {
            $package = $p;
            break;
        }
    }
    if ($package === null) {
        json_out(['ok' => false, 'error' => 'This package is not available'], 404);
    }

    $s       = get_settings();
    $wallets = public_wallets($s);
    if ($wallets === []) {
        json_out(['ok' => false, 'error' => 'Payments are not set up yet. Please try again later.'], 503);
    }

    $wallet = null;
    foreach ($wallets as $w) {
        if ($w['id'] === $walletId) {
            $wallet = $w;
            break;
        }
    }
    if ($wallet === null) {
        json_out(['ok' => false, 'error' => 'Choose a token and network first'], 422);
    }

    $ref    = ref_code();
    $name   = (string) $package['name'];
    $tokens = (int) $package['tokens'];
    $expire = max(1, (int) ($package['expire_minutes'] ?? 5));

    // Create a payment reference. The admin approves it once the crypto arrives.
    $payment = store_update('payments', function (array &$list) use ($vid, $name, $tokens, $ref, $wallet, $expire) {
        // Housekeeping: forget requests older than a week.
        $list = array_values(array_filter($list, fn($p) => strtotime($p['created_at']) > time() - 604800));

        $existing = array_column($list, 'reference');
        do {
            // Payment ID: "PAY-" plus 6 digits. Deliberately unlike the access code (letters and digits).
            $reference = 'PAY-' . sprintf('%06d', random_int(0, 999999));
        } while (in_array($reference, $existing, true));

        // Snapshot the wallet, so later edits by the admin do not change old requests.
        $row = [
            'id'         => bin2hex(random_bytes(6)),
            'reference'  => $reference,
            'vid'        => $vid,
            'package'    => $name,
            'tokens'     => $tokens,
            'expire_minutes' => $expire,
            'token'      => $wallet['token'],
            'network'    => $wallet['network'],
            'address'    => $wallet['address'],
            'qr_url'     => $wallet['qr_url'],
            'ref'        => $ref,
            'status'     => 'pending',
            'created_at' => gmdate('c'),
            'decided_at' => null,
            'code'       => null,
        ];
        $list[] = $row;
        return $row;
    });

    log_event('payment_request', [
        'vid'       => $vid,
        'ref'       => $ref,
        'package'   => $name,
        'tokens'    => $tokens,
        'token'     => $wallet['token'],
        'network'   => $wallet['network'],
        'reference' => $payment['reference'],
    ]);

    // Tell the admin so they can confirm it later. A mail failure never blocks the buyer.
    notify_admin_payment($payment);

    json_out([
        'ok'       => true,
        'awaiting' => true,
        'message'  => "Payment ID {$payment['reference']} created. Send the crypto, then wait for confirmation.",
        'payment'  => public_payment($payment),
    ]);
}

function reveal_pin(string $vid, array $body): void
{
    $s   = get_settings();
    $pin = trim((string) $s['reveal_pin']);
    if ($pin === '') {
        json_out(['ok' => false, 'error' => 'The PIN is not available yet'], 503);
    }

    $cost   = max(0, (int) $s['reveal_cost']);
    $ref    = ref_code();
    $useBal = !empty($body['use_balance']);
    $source = 'balance';

    if (!$useBal) {
        $code = normalise_code((string) ($body['code'] ?? ''));
        if ($code === '') {
            json_out(['ok' => false, 'error' => 'Enter the 8-character code you were given'], 422);
        }

        $result = store_update('codes', function (array &$codes) use ($code, $vid, $cost) {
            foreach ($codes as $i => $c) {
                if (($c['code'] ?? '') !== $code) {
                    continue;
                }
                if (($c['vid'] ?? '') !== $vid) {
                    return ['error' => 'This code was issued to another device', 'status' => 403];
                }
                if (!empty($c['used_at'])) {
                    return ['error' => 'This code has already been used', 'status' => 409];
                }
                if (strtotime($c['expires_at']) <= time()) {
                    return ['error' => 'This code has expired. Buy a new one.', 'status' => 410];
                }
                if ((int) $c['tokens'] < $cost) {
                    return ['error' => "This code is worth {$c['tokens']} tokens, but a reveal costs {$cost}", 'status' => 402];
                }
                $codes[$i]['used_at'] = gmdate('c');
                return ['tokens' => (int) $c['tokens']];
            }
            return ['error' => 'Code not found. Check it and try again.', 'status' => 404];
        });

        if (isset($result['error'])) {
            json_out(['ok' => false, 'error' => $result['error']], $result['status']);
        }

        // The code pays for this reveal. Any leftover tokens go to the balance.
        $leftover = $result['tokens'] - $cost;
        store_update('users', function (array &$users) use ($vid, $ref, $leftover, $cost) {
            touch_user($users, $vid, $ref);
            $users[$vid]['balance'] = (int) $users[$vid]['balance'] + $leftover;
            $users[$vid]['reveals'] = (int) $users[$vid]['reveals'] + 1;
            $users[$vid]['spent']   = (int) $users[$vid]['spent'] + $cost;
        });
        $source = 'code';
    } else {
        $result = store_update('users', function (array &$users) use ($vid, $ref, $cost) {
            touch_user($users, $vid, $ref);
            if ((int) $users[$vid]['balance'] < $cost) {
                return ['ok' => false];
            }
            $users[$vid]['balance'] = (int) $users[$vid]['balance'] - $cost;
            $users[$vid]['spent']   = (int) $users[$vid]['spent'] + $cost;
            $users[$vid]['reveals'] = (int) $users[$vid]['reveals'] + 1;
            return ['ok' => true];
        });
        if (!$result['ok']) {
            json_out(['ok' => false, 'error' => "You need {$cost} token" . ($cost === 1 ? '' : 's') . ' in your balance to reveal this way'], 402);
        }
    }

    $balance = (int) (store_read('users')[$vid]['balance'] ?? 0);

    log_event('reveal', ['vid' => $vid, 'ref' => $ref, 'cost' => $cost, 'source' => $source]);

    json_out([
        'ok'      => true,
        'pin'     => $pin,
        'balance' => $balance,
    ]);
}
