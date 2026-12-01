# Cardodo

Buy tokens, spend tokens to reveal a PIN. Demo mode: tokens are free for now, and real payments can be plugged in later.

## Requirements

- PHP 8.0+ (tested on PHP 8.2)
- Apache with `mod_rewrite` and `AllowOverride All` (XAMPP has this by default)
- The `data/` folder must be writable by PHP

## Install (XAMPP on Windows)

1. Copy this folder to `C:\xampp\htdocs\cardodo`.
2. Start Apache in XAMPP.
3. Visit `http://localhost/cardodo` for the site.
4. Visit `http://localhost/cardodo/admin/` and create your admin password on first run.
5. In the admin, go to **Reveal & site** and change the secret PIN (it starts as `0000`).

## Admin dashboard

| Section | What you control |
| --- | --- |
| Overview | Totals, last 14 days of visits and clicks, latest activity, warnings |
| Packages | Create, edit, hide or delete token packages (name, tokens, price label, badge, order) |
| Reveal & site | Site name, tagline, reveal heading and note, the **secret PIN**, tokens per reveal (0 = free) |
| Tracking links | Generate links, copy them, see clicks, visits, unique people, purchases and reveals per link |
| Activity | Every visit, click, purchase, reveal and manual grant, with search and filters |
| Users & tokens | Everyone who visited, their balance, and manual token adjustments |
| Security | Change the admin password |

Share tracking links as `https://yourdomain/cardodo/track.php?c=CODE`. The visitor is logged, the link is remembered for 30 days, and they land on the site. Later purchases and reveals are credited to that link.

## Data (the "database")

All data is JSON in `data/`:

| File | Contents |
| --- | --- |
| `settings.json` | Site settings, PIN, reveal cost, admin password hash |
| `packages.json` | Token packages |
| `users.json` | Visitors: balance, purchases, reveals, visits, source link |
| `links.json` | Tracking links |
| `events.json` | Activity log (last 5,000 events) |

The `.htaccess` files in the root, `data/` and `includes/` deny web access to these files. Verify it by opening `http://localhost/cardodo/data/users.json`. You should get **403 Forbidden**.

Note: PHP's built-in dev server (`php -S`) ignores `.htaccess`. Use Apache, or nginx with an equivalent rule (`location ~ ^/(data|includes)/ { deny all; }`).

## Connecting real payments later

Payments are crypto only. In the **Crypto payments** tab, pick a token (USDT, USDC, BTC, ETH, BNB, SOL, TRX, LTC, DOGE, or type your own) and a network for it (TRC20, ERC20, BEP20, Polygon, Solana, and so on). For each token and network, add a wallet address, a QR image, or both. Uploaded QR images are stored in `uploads/`, which blocks PHP from running there.

A buyer picks a token and network, sees the address and QR code, and sends the crypto. They get a **Payment ID** such as `PAY-482913`, which they can put in the memo if the network asks for one. The Payment ID is not the access code. When the crypto arrives, click **Approve** in the admin. That issues the **access code**, which the buyer's My code page then shows. The buyer types the access code on the Reveal PIN page.

## Files

```
index.php            home page (records visits)
buy.php              step 1: choose a package and buy tokens
code.php             step 2: shows the one-time code with a countdown
reveal.php           step 3: enter the code to reveal the PIN
includes/layout.php  shared header, navigation and footer
track.php            tracking link handler (records clicks, sets attribution cookie)
api.php              public JSON API: state, buy (creates a code), reveal (uses a code)
admin/index.php      admin dashboard (login or first-run setup)
admin/api.php        admin JSON API (CSRF-protected)
includes/bootstrap.php   helpers, JSON store, visitor identity, payment hook
assets/css/style.css     styles (emerald / black / white)
assets/js/app.js         public site logic
assets/js/admin.js       dashboard logic
assets/icons.svg         icon sprite
data/                    JSON database (blocked from the web)
```

## Security notes

- Admin passwords are hashed with `password_hash()`. Failed logins are slowed down.
- Admin actions need a CSRF token. Public POST requests need a custom header, which blocks cross-site form posts.
- Visitor IDs are random cookies. There are no real accounts yet.
- The event log stores IP addresses and user agents, which can count as personal data. Mention this in your privacy policy, and delete old events if you need to.
- JSON files are a simple store for small sites. For heavy traffic, move to MySQL.
