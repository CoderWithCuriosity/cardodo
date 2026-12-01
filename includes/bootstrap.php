<?php
declare(strict_types=1);

/*
 * Core helpers: JSON "database" access, visitor identity, CORS, responses.
 * Data lives in /data as plain JSON files. .htaccess blocks them from the web.
 * The frontend runs on another domain, so nothing here uses cookies:
 * visitors send X-Visitor-Id, tracking codes send X-Ref, admins send X-Admin-Token.
 */

date_default_timezone_set('UTC');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../vendor/autoload.php'; // PHPMailer, installed with Composer
require_once __DIR__ . '/crypto.php';
require_once __DIR__ . '/theme.php';

/**
 * Address of the backend folder, used to build QR image links. Uses PUBLIC_BASE_URL
 * when set, otherwise works it out from the request (works on the same domain too).
 */
function public_base_url(): string
{
    if (PUBLIC_BASE_URL !== '') {
        return PUBLIC_BASE_URL;
    }
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    $scheme = $https ? 'https' : 'http';
    $host   = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    // Strip the endpoint file (api.php or admin/api.php) from the script path to get the backend folder.
    $path   = preg_replace('#/(admin/)?api\.php$#', '', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    return $scheme . '://' . $host . rtrim((string) $path, '/');
}

/**
 * Email the admin about a new payment request, so they can confirm it when they are back.
 * Does nothing if no address is set in the admin. Returns false if it could not send.
 * Sends through the SMTP account set in the admin (see send_mail).
 */
function notify_admin_payment(array $payment): bool
{
    $to = filter_var(trim((string) (get_settings()['notify_email'] ?? '')), FILTER_VALIDATE_EMAIL);
    if ($to === false) {
        return false;
    }

    // Strip line breaks from anything that goes into a mail header.
    $clean  = static fn($v) => trim(preg_replace('/[\r\n]+/', ' ', (string) $v));
    $site   = $clean(get_settings()['site_name'] ?? 'Site');

    $subject = 'New payment to confirm: ' . $clean($payment['reference'] ?? '');
    $body = implode("\n", [
        "A buyer has requested a payment on {$site} and is waiting for you to confirm it.",
        '',
        'Payment ID: ' . $clean($payment['reference'] ?? ''),
        'Package: ' . $clean($payment['package'] ?? '') . ' (' . (int) ($payment['tokens'] ?? 0) . ' tokens)',
        'Paying with: ' . $clean($payment['token'] ?? '') . ' on ' . $clean($payment['network'] ?? ''),
        'Requested (UTC): ' . $clean($payment['created_at'] ?? ''),
        '',
        'Open the admin to approve or reject it:',
        public_base_url() . '/admin/',
    ]);
    return send_mail($to, $subject, $body) === true;
}

/**
 * Send one plain-text email through the SMTP account set in the admin.
 * Returns true when sent, or a short error message for the admin to read.
 */
function send_mail(string $to, string $subject, string $body): bool|string
{
    $s    = get_settings();
    $host = trim((string) $s['smtp_host']);
    if ($host === '') {
        return 'SMTP is not set up yet. Add the SMTP details in the admin first.';
    }

    $user   = trim((string) $s['smtp_user']);
    $from   = filter_var(trim((string) $s['smtp_from']), FILTER_VALIDATE_EMAIL) ?: $user;
    $secure = (string) $s['smtp_secure'];
    $name   = preg_replace('/[\r\n]+/', ' ', (string) $s['site_name']);
    if ($from === '') {
        return 'Set "Send emails from" (or the SMTP username) in the admin first.';
    }

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = $host;
        $mail->Port       = (int) $s['smtp_port'] ?: 587;
        $mail->SMTPAuth   = $user !== '';
        $mail->Username   = $user;
        $mail->Password   = (string) $s['smtp_pass'];
        $mail->SMTPSecure = match ($secure) {
            'ssl'   => \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS,
            'tls'   => \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS,
            default => '',
        };
        $mail->SMTPAutoTLS = $secure !== '';
        $mail->Timeout     = 15;
        $mail->CharSet     = 'UTF-8';

        $mail->setFrom($from !== false && $from !== '' ? $from : $user, $name);
        $mail->addAddress($to);
        $mail->Subject = $subject;
        $mail->Body    = $body;
        $mail->send();
        return true;
    } catch (\Throwable $e) {
        // The message is shown in the admin, so keep it short and free of the password.
        return 'Could not send: ' . ($mail->ErrorInfo ?: $e->getMessage());
    }
}

/**
 * Allow the configured frontend origin to call this API. Answers preflight
 * (OPTIONS) requests and exits. Unknown origins get no Allow-Origin header, so
 * the browser blocks their responses.
 */
function send_cors(): void
{
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    header('Vary: Origin');
    if ($origin !== '' && in_array($origin, ALLOWED_ORIGINS, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, X-Requested-With, X-Visitor-Id, X-Ref, X-Admin-Token');
        header('Access-Control-Max-Age: 600');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

const DATA_DIR    = __DIR__ . '/../data';
const MAX_EVENTS  = 5000;

const DEFAULT_SETTINGS = [
    'site_name'    => 'Cardcode',
    'tagline'      => 'Buy tokens. Spend them. Reveal your PIN.',
    'reveal_title' => 'Your secret PIN',
    'reveal_note'  => 'Keep this PIN private. Every reveal spends tokens.',
    'reveal_pin'   => '0000',
    'reveal_cost'  => 5,
    'code_minutes' => 5,
    // Colour theme: a THEME_PRESETS id, or 'custom' using the two colours below. See theme.php.
    'theme'        => 'light',
    'custom_bg'    => '#ffffff',
    'custom_accent' => '#0a8a5c',
    // Address that gets an email when a buyer requests a payment. Empty = no emails.
    'notify_email' => '',
    // SMTP account used to send those emails. Set in the admin under PIN & site.
    'smtp_host'   => '',
    'smtp_port'   => 587,
    'smtp_secure' => 'tls',   // 'tls' (STARTTLS, port 587), 'ssl' (port 465) or '' (none)
    'smtp_user'   => '',
    'smtp_pass'   => '',
    'smtp_from'   => '',      // address emails are sent from; defaults to smtp_user
    // Crypto wallets: one entry per token + network. Each has an address, a QR image, or both.
    // Shape: id, token, network, address, qr (file name in uploads/, or '').
    'crypto_wallets' => [],
    'admin_hash'   => '',
];

/**
 * Popular tokens and the networks they live on. The admin picks from these.
 * "OTHER" lets the admin type a token or network that is not listed.
 */
const CRYPTO_PRESETS = [
    'USDT' => ['name' => 'Tether',        'networks' => ['TRC20', 'ERC20', 'BEP20', 'Polygon', 'Solana', 'Arbitrum']],
    'USDC' => ['name' => 'USD Coin',      'networks' => ['ERC20', 'Polygon', 'Solana', 'Base', 'Arbitrum', 'BEP20']],
    'BTC'  => ['name' => 'Bitcoin',       'networks' => ['Bitcoin']],
    'ETH'  => ['name' => 'Ethereum',      'networks' => ['ERC20', 'Arbitrum', 'Base', 'Polygon']],
    'BNB'  => ['name' => 'BNB',           'networks' => ['BEP20', 'BNB Chain']],
    'SOL'  => ['name' => 'Solana',        'networks' => ['Solana']],
    'TRX'  => ['name' => 'Tron',          'networks' => ['TRC20']],
    'LTC'  => ['name' => 'Litecoin',      'networks' => ['Litecoin']],
    'DOGE' => ['name' => 'Dogecoin',      'networks' => ['Dogecoin']],
    'OTHER' => ['name' => 'Other token',  'networks' => []],
];

const DEFAULT_PACKAGES = [
    ['id' => 'starter', 'name' => 'Starter', 'tokens' => 10,  'price_label' => '', 'badge' => '',          'description' => 'Enough for a couple of reveals.',   'active' => true, 'sort' => 1],
    ['id' => 'pro',     'name' => 'Pro',     'tokens' => 50,  'price_label' => '', 'badge' => 'Popular',   'description' => 'Best value for regular users.',     'active' => true, 'sort' => 2],
    ['id' => 'elite',   'name' => 'Elite',   'tokens' => 150, 'price_label' => '', 'badge' => 'Best deal', 'description' => 'Unlock as many times as you like.',  'active' => true, 'sort' => 3],
];

/* ---------- Output helpers ---------- */

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function json_out(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function json_body(): array
{
    $data = json_decode((string) file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

/**
 * Only accept JSON POSTs sent with a custom header. A custom header forces a
 * CORS preflight, so other websites cannot make these requests with a visitor's cookies.
 */
function require_json_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_out(['ok' => false, 'error' => 'POST required'], 405);
    }
    if (stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') === false
        || !isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
        json_out(['ok' => false, 'error' => 'Invalid request'], 400);
    }
}

function clean_text($value, int $max): string
{
    return mb_substr(trim(strip_tags((string) $value)), 0, $max);
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function user_agent(): string
{
    return mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200);
}

/* ---------- JSON store ---------- */

function store_file(string $name): string
{
    if (!preg_match('/^[a-z_]+$/', $name)) {
        throw new InvalidArgumentException('Invalid store name');
    }
    return DATA_DIR . '/' . $name . '.json';
}

function store_default(string $name): array
{
    return match ($name) {
        'settings' => DEFAULT_SETTINGS,
        'packages' => DEFAULT_PACKAGES,
        default    => [],
    };
}

function store_read(string $name): array
{
    $path = store_file($name);
    if (!is_file($path)) {
        return store_default($name);
    }
    $fh = @fopen($path, 'rb');
    if (!$fh) {
        return store_default($name);
    }
    flock($fh, LOCK_SH);
    $raw = stream_get_contents($fh);
    flock($fh, LOCK_UN);
    fclose($fh);

    $data = json_decode((string) $raw, true);
    return is_array($data) ? $data : store_default($name);
}

/**
 * Read-modify-write under an exclusive lock. The callback receives the data by
 * reference, and its return value is passed back to the caller.
 */
function store_update(string $name, callable $fn): mixed
{
    if (!is_dir(DATA_DIR)) {
        mkdir(DATA_DIR, 0755, true);
    }
    $fh = fopen(store_file($name), 'c+b');
    if (!$fh) {
        throw new RuntimeException('Cannot open data store');
    }
    flock($fh, LOCK_EX);

    $data = json_decode((string) stream_get_contents($fh), true);
    if (!is_array($data)) {
        $data = store_default($name);
    }

    $result = $fn($data);

    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        | ($name === 'events' ? 0 : JSON_PRETTY_PRINT);
    rewind($fh);
    ftruncate($fh, 0);
    fwrite($fh, json_encode($data, $flags));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);

    return $result;
}

function get_settings(): array
{
    return array_merge(DEFAULT_SETTINGS, store_read('settings'));
}

/** Active packages for buyers, or every package when $includeHidden is true. */
function get_packages(bool $includeHidden = false): array
{
    $list = array_values(array_filter(store_read('packages'), fn($p) => is_array($p)));
    if (!$includeHidden) {
        $list = array_values(array_filter($list, fn($p) => !empty($p['active'])));
    }
    usort($list, fn($a, $b) => ((int) ($a['sort'] ?? 0)) <=> ((int) ($b['sort'] ?? 0)));
    return $list;
}

/* ---------- Visitors, attribution and events ---------- */

/**
 * Anonymous visitor id. The frontend keeps it in localStorage and sends it as
 * X-Visitor-Id. Without a valid one, the request gets a throwaway id.
 */
function visitor_id(): string
{
    $vid = strtolower((string) ($_SERVER['HTTP_X_VISITOR_ID'] ?? ''));
    if (!preg_match('/^[a-f0-9]{32}$/', $vid)) {
        $vid = bin2hex(random_bytes(16));
    }
    return $vid;
}

/** Tracking-link code the visitor arrived from. Sent by the frontend as X-Ref. */
function ref_code(): ?string
{
    $code = (string) ($_SERVER['HTTP_X_REF'] ?? '');
    return preg_match('/^[A-Za-z0-9_-]{4,40}$/', $code) ? $code : null;
}

/** Create or refresh a user record. Called with the users store locked. */
function touch_user(array &$users, string $vid, ?string $ref): void
{
    $now = gmdate('c');
    if (!isset($users[$vid])) {
        $users[$vid] = [
            'vid'              => $vid,
            'balance'          => 0,
            'purchased_tokens' => 0,
            'spent'            => 0,
            'purchases'        => 0,
            'reveals'          => 0,
            'visits'           => 0,
            'ref'              => $ref,
            'first_seen'       => $now,
            'last_seen'        => $now,
            'ip'               => client_ip(),
            'ua'               => user_agent(),
        ];
    }
    $users[$vid]['last_seen'] = $now;
    $users[$vid]['ip']        = client_ip();
    if (empty($users[$vid]['ref']) && $ref !== null) {
        $users[$vid]['ref'] = $ref; // first-touch attribution
    }
}

function log_event(string $type, array $fields = []): void
{
    $event = array_merge([
        'id'   => bin2hex(random_bytes(6)),
        'type' => $type,
        'at'   => gmdate('c'),
        'ip'   => client_ip(),
        'ua'   => user_agent(),
    ], $fields);

    store_update('events', function (array &$events) use ($event) {
        $events[] = $event;
        if (count($events) > MAX_EVENTS) {
            $events = array_slice($events, -MAX_EVENTS);
        }
    });
}

/* ---------- Admin sessions ----------
 * A random token is returned at login. Only its SHA-256 hash is stored, in
 * data/sessions.json. The client sends the token as X-Admin-Token. Browsers
 * send that header only when the page asks, so this is not vulnerable to CSRF.
 */

const ADMIN_SESSION_HOURS = 12;

function admin_token_hash(string $token): string
{
    return hash('sha256', $token);
}

/** The token the request presented, or '' if it is missing or malformed. */
function admin_presented_token(): string
{
    $token = (string) ($_SERVER['HTTP_X_ADMIN_TOKEN'] ?? '');
    return preg_match('/^[a-f0-9]{64}$/', $token) ? $token : '';
}

function admin_create_session(): string
{
    $token = bin2hex(random_bytes(32));
    $hash  = admin_token_hash($token);
    $now   = time();

    store_update('sessions', function (array &$sessions) use ($hash, $now) {
        // Drop expired sessions, then add the new one.
        $sessions = array_filter($sessions, fn($s) => ($s['expires'] ?? 0) > $now);
        $sessions[$hash] = ['expires' => $now + ADMIN_SESSION_HOURS * 3600];
    });
    return $token;
}

function admin_is_logged_in(): bool
{
    $token = admin_presented_token();
    if ($token === '') {
        return false;
    }
    $sessions = store_read('sessions');
    $hash     = admin_token_hash($token);
    return isset($sessions[$hash]) && ($sessions[$hash]['expires'] ?? 0) > time();
}

/** End the presented session, or every session when $all is true. */
function admin_end_session(bool $all = false): void
{
    $hash = admin_presented_token() !== '' ? admin_token_hash(admin_presented_token()) : '';
    store_update('sessions', function (array &$sessions) use ($hash, $all) {
        $sessions = $all ? [] : array_filter($sessions, fn($k) => $k !== $hash, ARRAY_FILTER_USE_KEY);
    });
}

/**
 * Issue a one-time code for a visitor. Called when an admin approves a payment. Returns the code row that was stored.
 */
function issue_code(string $vid, string $packageName, int $tokens, ?string $ref): array
{
    $minutes = max(1, (int) get_settings()['code_minutes']);
    $now = time();

    return store_update('codes', function (array &$codes) use ($vid, $packageName, $tokens, $ref, $now, $minutes) {
        // Housekeeping: drop codes older than a day so the file stays small.
        $codes = array_values(array_filter($codes, fn($c) => strtotime($c['expires_at']) > $now - 86400));

        $existing = array_column($codes, 'code');
        do {
            $code = generate_code();
        } while (in_array($code, $existing, true));

        $row = [
            'code'       => $code,
            'vid'        => $vid,
            'package'    => $packageName,
            'tokens'     => $tokens,
            'ref'        => $ref,
            'created_at' => gmdate('c', $now),
            'expires_at' => gmdate('c', $now + $minutes * 60),
            'used_at'    => null,
        ];
        $codes[] = $row;
        return $row;
    });
}

/** Human-friendly code like K7QD-M2PX (no 0/O/1/I to avoid mix-ups). */
function generate_code(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $raw = '';
    for ($i = 0; $i < 8; $i++) {
        $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
}

/** Normalise what the buyer typed: "k7qd m2px" -> "K7QD-M2PX". */
function normalise_code(string $input): string
{
    $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $input));
    return strlen($clean) === 8 ? substr($clean, 0, 4) . '-' . substr($clean, 4, 4) : '';
}

