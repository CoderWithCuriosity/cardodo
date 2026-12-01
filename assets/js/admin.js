/* Admin dashboard: login, quick actions, crypto wallets + payment requests, codes, PIN, links, activity, users, security */
(() => {
    'use strict';

    const API = `${window.PD_API}/admin/api.php`;
    const $ = (sel) => document.querySelector(sel);
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));
    const icon = (name) => `<svg class="icon" aria-hidden="true"><use href="../assets/icons.svg#${name}"/></svg>`;
    const fmt = (n) => Number(n || 0).toLocaleString();
    const when = (iso) => (iso ? new Date(iso).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' }) : '—');
    // Login token, kept for this browser tab only. The server checks it on every admin call.
    const ADMIN_KEY = 'pd_admin_token';
    const adminToken = () => { try { return sessionStorage.getItem(ADMIN_KEY) || ''; } catch { return ''; } };
    const saveAdminToken = (t) => { try { sessionStorage.setItem(ADMIN_KEY, t || ''); } catch { /* no storage: login will not persist */ } };
    const mask = (pin) => '•'.repeat(String(pin || '').length);

    async function parse(res) {
        let data;
        try {
            data = await res.json();
        } catch {
            throw new Error('The server sent an unexpected response');
        }
        if (!res.ok || !data.ok) {
            throw new Error(data.error || 'Request failed');
        }
        return data;
    }

    async function api(action, body) {
        const opts = {
            method: body === undefined ? 'GET' : 'POST',
            headers: { 'X-Requested-With': 'fetch', 'X-Admin-Token': adminToken() },
        };
        if (body !== undefined) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }
        return parse(await fetch(`${API}?a=${encodeURIComponent(action)}`, opts));
    }

    // Multipart posts (wallets with a QR image). The browser sets the content type.
    async function apiForm(action, formData) {
        return parse(await fetch(`${API}?a=${encodeURIComponent(action)}`, {
            method: 'POST',
            headers: { 'X-Requested-With': 'fetch', 'X-Admin-Token': adminToken() },
            body: formData,
        }));
    }

    function toast(message, type = 'info') {
        const root = $('#toasts');
        if (!root) return;
        const el = document.createElement('div');
        el.className = `toast ${type}`;
        el.innerHTML = `${icon(type === 'error' ? 'alert' : 'check')}<span>${esc(message)}</span>`;
        root.appendChild(el);
        setTimeout(() => el.classList.add('out'), 2800);
        setTimeout(() => el.remove(), 3300);
    }

    /* ---------- Login / first-run setup ---------- */

    function showLogin(setup) {
        $('#shell').classList.add('hidden');
        const root = $('#loginView');
        root.classList.remove('hidden');
        root.innerHTML = `
            <section class="card login-card">
                <div class="login-icon" aria-hidden="true">${icon('shield')}</div>
                <h1>${setup ? 'Create admin password' : 'Admin login'}</h1>
                <p class="muted">${setup
                    ? 'First run. Choose a strong password (at least 8 characters) for the dashboard.'
                    : 'Sign in to manage payments, the reveal PIN and tracking links.'}</p>
                <form id="authForm" class="auth-form" autocomplete="on">
                    <label class="field">
                        <span>Password</span>
                        <input type="password" name="password" required minlength="8" autocomplete="${setup ? 'new-password' : 'current-password'}">
                    </label>
                    ${setup ? `
                    <label class="field">
                        <span>Confirm password</span>
                        <input type="password" name="confirm" required minlength="8" autocomplete="new-password">
                    </label>` : ''}
                    <p class="form-error" id="authMsg" role="alert"></p>
                    <button class="btn btn-primary btn-block" type="submit">${icon('key')} ${setup ? 'Create & enter' : 'Sign in'}</button>
                </form>
                <a class="back-link" href="../">← Back to site</a>
            </section>`;

        $('#authForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const form = e.currentTarget;
            const msg = $('#authMsg');
            msg.textContent = '';
            const password = form.elements.password.value;
            try {
                let res;
                if (setup) {
                    if (password !== form.elements.confirm.value) throw new Error('Passwords do not match');
                    res = await api('setup', { password });
                } else {
                    res = await api('login', { password });
                }
                saveAdminToken(res.token);
                location.reload();
            } catch (err) {
                msg.textContent = err.message;
            }
        });
    }

    /* ---------- State ---------- */

    const TABS = [
        ['overview', 'Home', 'grid'],
        ['packages', 'Packages', 'package'],
        ['payments', 'Payments', 'coin'],
        ['codes', 'Codes', 'key'],
        ['reveal', 'PIN & site', 'unlock'],
        ['links', 'Links', 'link'],
        ['activity', 'Activity', 'chart'],
        ['users', 'Users', 'users'],
        ['security', 'Security', 'shield'],
    ];
    const TAB_TITLE = Object.fromEntries(TABS.map(([id, label]) => [id, label]));

    const ui = { data: null, tab: 'overview', payFilter: 'all', evType: 'all', evQuery: '', userQuery: '' };

    function deviceOf(ua = '') {
        const browser = /Edg\//.test(ua) ? 'Edge'
            : /Firefox/.test(ua) ? 'Firefox'
            : /Chrome/.test(ua) ? 'Chrome'
            : /Safari/.test(ua) ? 'Safari' : 'Other';
        const device = /iphone|android|mobile/i.test(ua) ? 'Mobile'
            : /ipad|tablet/i.test(ua) ? 'Tablet' : 'Desktop';
        return `${browser} · ${device}`;
    }

    const EVENT_LABELS = { all: 'All', visit: 'Visits', click: 'Clicks', payment_request: 'Requests', buy: 'Approved', reveal: 'Reveals', grant: 'Grants' };

    /* Small building blocks */

    const quickTile = (action, ic, title, sub, tone = '') => `
        <button type="button" class="quick ${tone}" data-action="${action}">
            <span class="quick-ic">${icon(ic)}</span>
            <span class="quick-text"><strong>${title}</strong><small>${sub}</small></span>
            <span class="quick-go" aria-hidden="true">${icon('arrow')}</span>
        </button>`;

    const emptyRow = (cols, text) => `<tr><td colspan="${cols}" class="empty">${text}</td></tr>`;

    /* ---------- Views ---------- */

    const VIEWS = {
        overview(d) {
            const t = d.totals;
            const pending = t.pending_payments;
            const cards = [
                ['Visits', t.visits, 'eye'],
                ['Link clicks', t.clicks, 'click'],
                ['People', t.people, 'users'],
                ['Codes issued', t.codes, 'key'],
                ['Tokens sold', t.tokens_sold, 'coin'],
                ['Tokens spent', t.tokens_spent, 'bolt'],
                ['Reveals', t.reveals, 'unlock'],
                ['Active links', t.active_links, 'link'],
            ];
            const days = Object.entries(d.daily);
            const max = Math.max(1, ...days.flatMap(([, v]) => [v.visit, v.click]));
            const bars = days.map(([day, v]) => `
                <div class="bar-col" title="${esc(day)}: ${v.visit} visits, ${v.click} clicks">
                    <div class="bars2">
                        <span class="bar visit" style="height:${(v.visit / max) * 100}%"></span>
                        <span class="bar click" style="height:${(v.click / max) * 100}%"></span>
                    </div>
                    <small>${esc(day.slice(5))}</small>
                </div>`).join('');
            const recent = d.events.slice(0, 8).map(eventRowCompact).join('') || '<p class="empty">No activity yet.</p>';

            return `
                ${d.warnings.map((w) => `<div class="alert">${icon('alert')}<span>${esc(w)}</span></div>`).join('')}

                <section class="quick-grid" aria-label="Quick actions">
                    ${quickTile('wallet-new', 'coin', 'Set payment', 'Add a crypto wallet')}
                    ${quickTile('go-requests', 'chart', 'Payment requests', pending ? `${pending} waiting for approval` : 'View all requests', pending ? 'hot' : '')}
                    ${quickTile('link-new', 'link', 'Generate link', 'New tracking link')}
                    ${quickTile('pin-change', 'key', 'Set / change PIN', `Current PIN: ${mask(d.settings.reveal_pin)}`)}
                </section>

                <div class="panel-head"><div><h2>Overview</h2><p>How the site is doing right now.</p></div></div>
                <div class="stat-grid">
                    ${cards.map(([label, value, ic]) => `
                        <div class="card stat">${icon(ic)}<strong>${fmt(value)}</strong><span>${label}</span></div>`).join('')}
                </div>

                <div class="split">
                    <div class="card panel">
                        <h3>Last 14 days</h3>
                        <div class="legend">
                            <span><i style="background:var(--em)"></i>Visits</span>
                            <span><i style="background:#c9e8d8"></i>Link clicks</span>
                        </div>
                        <div class="bars">${bars}</div>
                    </div>
                    <div class="card panel">
                        <h3>Latest activity</h3>
                        <div class="feed">${recent}</div>
                    </div>
                </div>`;
        },

        packages(d) {
            const rows = d.packages.map((p) => `
                <tr>
                    <td data-label="Package"><strong>${esc(p.name)}</strong><div class="muted small">${esc(p.description)}</div></td>
                    <td data-label="Tokens">${fmt(p.tokens)}</td>
                    <td data-label="Price shown">${esc(p.price_label) || '—'}</td>
                    <td data-label="Badge">${p.badge ? `<span class="tag">${esc(p.badge)}</span>` : '—'}</td>
                    <td data-label="Status">${p.active ? '<span class="pill ok">Visible</span>' : '<span class="pill off">Hidden</span>'}</td>
                    <td class="actions">
                        <button class="icon-btn" type="button" title="Edit" data-action="pkg-edit" data-id="${esc(p.id)}">${icon('edit')}</button>
                        <button class="icon-btn danger" type="button" title="Delete" data-action="pkg-del" data-id="${esc(p.id)}">${icon('trash')}</button>
                    </td>
                </tr>`).join('');
            return `
                <div class="panel-head">
                    <div><h2>Packages</h2><p>What buyers can buy and how many tokens each pack gives them.</p></div>
                    <button class="btn btn-primary" type="button" data-action="pkg-new">${icon('plus')} New package</button>
                </div>
                <div class="table-wrap">
                    <table class="cardy">
                        <thead><tr><th>Package</th><th>Tokens</th><th>Price shown</th><th>Badge</th><th>Status</th><th></th></tr></thead>
                        <tbody>${rows || emptyRow(6, 'No packages yet')}</tbody>
                    </table>
                </div>`;
        },

        payments(d) {
            const wallets = d.settings.crypto_wallets || [];
            const walletCards = wallets.map((w) => `
                <article class="card method-card">
                    <div class="link-head">
                        <div>${icon('coin')}<h3>${esc(w.token)} <span class="muted small">on ${esc(w.network)}</span></h3></div>
                        <div class="method-actions">
                            <button class="icon-btn" type="button" title="Edit" data-action="wallet-edit" data-id="${esc(w.id)}">${icon('edit')}</button>
                            <button class="icon-btn danger" type="button" title="Remove" data-action="wallet-del" data-id="${esc(w.id)}">${icon('trash')}</button>
                        </div>
                    </div>
                    ${w.qr ? `<img class="qr-thumb" src="${window.PD_API}/uploads/${esc(w.qr)}" alt="QR code for ${esc(w.token)} on ${esc(w.network)}">` : ''}
                    ${w.address ? `<code class="addr">${esc(w.address)}</code>` : '<p class="muted small">QR code only</p>'}
                </article>`).join('');

            const filters = [['all', 'All'], ['pending', 'Waiting'], ['approved', 'Approved'], ['rejected', 'Rejected']];
            const counts = { all: d.payments.length };
            for (const [k] of filters) if (k !== 'all') counts[k] = d.payments.filter((p) => p.status === k).length;
            const shown = d.payments.filter((p) => ui.payFilter === 'all' || p.status === ui.payFilter);

            const statusPill = { pending: 'pending', approved: 'ok', rejected: 'off' };
            const rows = shown.map((p) => `
                <tr>
                    <td data-label="Payment ID"><code>${esc(p.reference)}</code></td>
                    <td data-label="Package"><strong>${esc(p.package)}</strong><div class="muted small">${fmt(p.tokens)} tokens · ${esc(p.token || '')} on ${esc(p.network || '')}</div></td>
                    <td data-label="Buyer"><code>${esc((p.vid || '').slice(0, 8))}</code></td>
                    <td data-label="Requested">${when(p.created_at)}</td>
                    <td data-label="Status"><span class="pill ${statusPill[p.status] || 'off'}">${esc(p.status)}</span></td>
                    <td data-label="Code">${p.code ? `<code>${esc(p.code)}</code>` : '—'}</td>
                    <td class="actions">${p.status === 'pending' ? `
                        <button class="btn btn-primary small-btn" type="button" data-action="pay-approve" data-id="${esc(p.id)}">${icon('check')} Approve</button>
                        <button class="btn btn-ghost small-btn" type="button" data-action="pay-reject" data-id="${esc(p.id)}">Reject</button>` : '—'}
                    </td>
                </tr>`).join('');

            return `
                <div class="panel-head">
                    <div><h2>Crypto payments</h2><p>Set where buyers send crypto, then approve each request when it arrives.</p></div>
                    <button class="btn btn-primary" type="button" data-action="wallet-new">${icon('plus')} Add wallet</button>
                </div>

                <h3>Wallets</h3>
                <div class="link-grid method-grid">
                    ${walletCards || '<p class="empty card">No wallets yet. Add one, for example USDT on TRC20, with an address, a QR code, or both.</p>'}
                </div>

                <div class="section-head-row" id="requests">
                    <h3>Payment requests</h3>
                    <div class="chips">
                        ${filters.map(([k, label]) => `
                            <button class="chip ${ui.payFilter === k ? 'on' : ''}" type="button" data-action="pay-filter" data-filter="${k}">
                                ${label} <span class="chip-count">${counts[k] ?? 0}</span>
                            </button>`).join('')}
                    </div>
                </div>
                <div class="table-wrap">
                    <table class="cardy">
                        <thead><tr><th>Payment ID</th><th>Package</th><th>Buyer</th><th>Requested</th><th>Status</th><th>Access code</th><th></th></tr></thead>
                        <tbody>${rows || emptyRow(7, 'No requests here yet')}</tbody>
                    </table>
                </div>`;
        },

        codes(d) {
            const badge = { active: 'ok', used: 'off', expired: 'off' };
            const rows = d.codes.map((c) => `
                <tr>
                    <td data-label="Code"><code>${esc(c.code)}</code></td>
                    <td data-label="Package">${esc(c.package)}</td>
                    <td data-label="Tokens">${fmt(c.tokens)}</td>
                    <td data-label="Status"><span class="pill ${badge[c.status]}">${esc(c.status)}</span></td>
                    <td data-label="Buyer"><code>${esc((c.vid || '').slice(0, 8))}</code></td>
                    <td data-label="Source link">${esc(c.ref || '—')}</td>
                    <td data-label="Issued">${when(c.created_at)}</td>
                    <td data-label="Used / expires">${c.status === 'used' ? when(c.used_at) : when(c.expires_at)}</td>
                </tr>`).join('');
            return `
                <div class="panel-head"><div><h2>Codes</h2><p>Each code works once, only on the device that bought it, and expires on the timer you set.</p></div></div>
                <div class="table-wrap">
                    <table class="cardy">
                        <thead><tr><th>Code</th><th>Package</th><th>Tokens</th><th>Status</th><th>Buyer</th><th>Source link</th><th>Issued</th><th>Used / expires</th></tr></thead>
                        <tbody>${rows || emptyRow(8, 'No codes issued yet')}</tbody>
                    </table>
                </div>`;
        },

        reveal(d) {
            const s = d.settings;
            const option = (value, label, bg, accent, checked) => `
                <label class="theme-opt">
                    <input type="radio" name="theme" value="${value}" ${checked ? 'checked' : ''}>
                    <span class="theme-swatch" style="background:${bg}"><i style="background:${accent}"></i><b style="color:${accent}">Aa</b></span>
                    <span>${esc(label)}</span>
                </label>`;
            const presets = (d.theme_presets || []).map((p) => option(p.id, p.label, p.bg, p.accent, s.theme === p.id)).join('');
            return `
                <div class="panel-head"><div><h2>PIN & site</h2><p>The PIN buyers unlock, what it costs, and how the site reads.</p></div></div>

                <div class="pin-card card">
                    <div>
                        <span class="muted small">Current PIN</span>
                        <div class="pin-current">${esc(s.reveal_pin) || '<span class="muted">not set</span>'}</div>
                    </div>
                    <button class="btn btn-primary" type="button" data-action="pin-change">${icon('key')} Set / change PIN</button>
                </div>

                <div class="stack">
                    <form class="card form-grid" data-form="theme">
                        <div>
                            <h3>Look & theme</h3>
                            <p class="muted small">Pick a ready-made theme, or make your own with a background and an accent colour. Buttons, links and the hover and focus highlights follow the accent. Cards and lines follow the background.</p>
                        </div>
                        <div class="theme-grid">
                            ${presets}
                            ${option('custom', 'Custom', s.custom_bg, s.custom_accent, s.theme === 'custom')}
                        </div>
                        <div class="theme-custom-row">
                            <label class="field"><span>Custom background</span>
                                <input type="color" name="custom_bg" value="${esc(s.custom_bg)}"></label>
                            <label class="field"><span>Custom accent</span>
                                <input type="color" name="custom_accent" value="${esc(s.custom_accent)}"></label>
                        </div>
                        <div class="form-actions"><button class="btn btn-primary" type="submit">${icon('check')} Save theme</button></div>
                    </form>

                    <form class="card form-grid" data-form="settings">
                        <label class="field"><span>Site name</span>
                            <input name="site_name" value="${esc(s.site_name)}" maxlength="60" required></label>
                        <label class="field"><span>Tagline</span>
                            <input name="tagline" value="${esc(s.tagline)}" maxlength="140"></label>
                        <label class="field"><span>Reveal heading</span>
                            <input name="reveal_title" value="${esc(s.reveal_title)}" maxlength="60"></label>
                        <label class="field"><span>Reveal note</span>
                            <textarea name="reveal_note" rows="2" maxlength="200">${esc(s.reveal_note)}</textarea></label>
                        <label class="field"><span>Tokens per reveal</span>
                            <input type="number" min="0" max="1000" name="reveal_cost" value="${esc(s.reveal_cost)}">
                            <small>Set 0 to make revealing free.</small></label>
                        <label class="field"><span>Code expires after (minutes)</span>
                            <input type="number" min="1" max="120" name="code_minutes" value="${esc(s.code_minutes)}">
                            <small>How long an issued code stays valid. Recommended: 5.</small></label>
                        <label class="field"><span>Payment alert email</span>
                            <input type="email" name="notify_email" value="${esc(s.notify_email || '')}" maxlength="120" placeholder="you@example.com">
                            <small>We email this address each time a buyer requests a payment, so you can confirm it when you are back. Leave empty to turn emails off.</small></label>
                        <div class="form-actions"><button class="btn btn-primary" type="submit">${icon('check')} Save changes</button></div>
                    </form>

                    <form class="card form-grid" data-form="smtp">
                        <div>
                            <h3>Email sending (SMTP)</h3>
                            <p class="muted small">The mail account the site sends payment alerts from. Your mail provider gives you these details.</p>
                        </div>
                        <label class="field"><span>SMTP host</span>
                            <input name="smtp_host" value="${esc(s.smtp_host || '')}" maxlength="120" placeholder="smtp.yourprovider.com"></label>
                        <div class="split">
                            <label class="field"><span>Port</span>
                                <input type="number" min="1" max="65535" name="smtp_port" value="${esc(s.smtp_port || 587)}"></label>
                            <label class="field"><span>Encryption</span>
                                <select name="smtp_secure">
                                    <option value="tls" ${(s.smtp_secure || 'tls') === 'tls' ? 'selected' : ''}>TLS (port 587)</option>
                                    <option value="ssl" ${s.smtp_secure === 'ssl' ? 'selected' : ''}>SSL (port 465)</option>
                                    <option value="" ${s.smtp_secure === '' ? 'selected' : ''}>None</option>
                                </select></label>
                        </div>
                        <label class="field"><span>Username</span>
                            <input name="smtp_user" value="${esc(s.smtp_user || '')}" maxlength="120" autocomplete="off"></label>
                        <label class="field"><span>Password</span>
                            <input type="password" name="smtp_pass" value="" autocomplete="new-password" placeholder="${s.smtp_pass_set ? 'Saved. Type a new one to change it' : 'Enter the SMTP password'}">
                            <small>${s.smtp_pass_set ? 'A password is saved. Leave this empty to keep it.' : 'No password saved yet.'}</small></label>
                        <label class="field"><span>Send emails from</span>
                            <input type="email" name="smtp_from" value="${esc(s.smtp_from || '')}" maxlength="120" placeholder="Usually the same as the username"></label>
                        <div class="form-actions">
                            <button class="btn btn-primary" type="submit">${icon('check')} Save email settings</button>
                            <button class="btn btn-ghost" type="button" data-action="mail-test">${icon('bolt')} Send test email</button>
                        </div>
                    </form>
                </div>`;
        },

        links(d) {
            const cards = d.links.map((l) => {
                const url = new URL(`../shop?c=${encodeURIComponent(l.code)}`, location.href).href;
                const s = l.stats;
                return `
                    <article class="card link-card">
                        <div class="link-head">
                            <div>${icon('link')}<h3>${esc(l.name)}</h3></div>
                            <button class="icon-btn danger" type="button" title="Delete link" data-action="link-del" data-code="${esc(l.code)}">${icon('trash')}</button>
                        </div>
                        <div class="url"><code>${esc(url)}</code>
                            <button class="icon-btn" type="button" title="Copy link" data-action="link-copy" data-url="${esc(url)}">${icon('copy')}</button></div>
                        <div class="mini-stats">
                            <div><strong>${fmt(s.clicks)}</strong><span>clicks</span></div>
                            <div><strong>${fmt(s.visits)}</strong><span>visits</span></div>
                            <div><strong>${fmt(s.unique)}</strong><span>people</span></div>
                            <div><strong>${fmt(s.buys)}</strong><span>buys</span></div>
                            <div><strong>${fmt(s.reveals)}</strong><span>reveals</span></div>
                        </div>
                        <small class="muted">Created ${when(l.created_at)}</small>
                    </article>`;
            }).join('');
            return `
                <div class="panel-head">
                    <div><h2>Tracking links</h2><p>Share a link. Every click, visit, purchase and reveal is tied back to it.</p></div>
                    <button class="btn btn-primary" type="button" data-action="link-new">${icon('plus')} Generate link</button>
                </div>
                <div class="link-grid">${cards || '<p class="empty card">No links yet. Generate your first one.</p>'}</div>`;
        },

        activity() {
            return `
                <div class="panel-head"><div><h2>Activity</h2><p>Visits, clicks, payment requests, approvals and reveals. Newest first.</p></div></div>
                <div class="toolbar">
                    <div class="chips scroll-x">
                        ${Object.entries(EVENT_LABELS).map(([k, label]) => `
                            <button class="chip ${ui.evType === k ? 'on' : ''}" type="button" data-action="ev-type" data-type="${k}">${label}</button>`).join('')}
                    </div>
                    <input class="search" id="evSearch" type="search" placeholder="Search person, IP, link…" value="${esc(ui.evQuery)}">
                </div>
                <div class="table-wrap">
                    <table class="cardy">
                        <thead><tr><th>When</th><th>Type</th><th>Person</th><th>Link</th><th>IP</th><th>Device</th><th>Details</th></tr></thead>
                        <tbody id="eventsBody"></tbody>
                    </table>
                </div>`;
        },

        users() {
            return `
                <div class="panel-head"><div><h2>Users & tokens</h2><p>Everyone who has visited. Add or remove tokens by hand.</p></div></div>
                <div class="toolbar">
                    <span class="muted small">The 500 most recently active people</span>
                    <div class="form-actions">
                        <button class="btn btn-ghost small-btn" type="button" data-action="clear-visits">${icon('trash')} Clear visits</button>
                        <button class="btn btn-ghost small-btn danger-btn" type="button" data-action="clear-users">${icon('trash')} Clear users & tokens</button>
                    </div>
                    <input class="search" id="userSearch" type="search" placeholder="Search id, IP, source…" value="${esc(ui.userQuery)}">
                </div>
                <div class="table-wrap">
                    <table class="cardy">
                        <thead><tr><th>Person</th><th>Balance</th><th>Purchases</th><th>Reveals</th><th>Visits</th><th>Source link</th><th>IP</th><th>Last seen</th><th></th></tr></thead>
                        <tbody id="usersBody"></tbody>
                    </table>
                </div>`;
        },

        security() {
            return `
                <div class="panel-head"><div><h2>Security</h2><p>Change the admin password. Other sessions are signed out when you do.</p></div></div>
                <div class="stack">
                    <form class="card form-grid" data-form="password">
                        <label class="field"><span>Current password</span>
                            <input type="password" name="current" required autocomplete="current-password"></label>
                        <label class="field"><span>New password</span>
                            <input type="password" name="new" required minlength="8" autocomplete="new-password"></label>
                        <label class="field"><span>Confirm new password</span>
                            <input type="password" name="confirm" required minlength="8" autocomplete="new-password"></label>
                        <div class="form-actions"><button class="btn btn-primary" type="submit">${icon('key')} Update password</button></div>
                    </form>
                    <div class="card panel">
                        <h3>Data protection</h3>
                        <p class="muted small">Everything is stored as JSON in the <code>data/</code> folder. The bundled <code>.htaccess</code> files block direct web access to it. Keep the folder outside public hosting if you can.</p>
                    </div>
                </div>`;
        },
    };

    function eventRowCompact(e) {
        return `
            <div class="feed-row">
                <span class="pill type-${esc(e.type)}">${esc(e.type)}</span>
                <span>${esc(describeEvent(e))}</span>
                <span class="muted">${when(e.at)}</span>
            </div>`;
    }

    function describeEvent(e) {
        switch (e.type) {
            case 'visit':           return `Visit${e.ref ? ` via ${e.ref}` : ''}`;
            case 'click':           return `Clicked link “${e.link || e.ref}”`;
            case 'payment_request': return `Requested ${e.package} in ${e.token || 'crypto'} on ${e.network || '?'} (Payment ID ${e.reference})`;
            case 'buy':             return `Approved ${e.package}, code ${e.code || ''}`;
            case 'reveal':          return `Revealed PIN (${e.cost} token${e.cost === 1 ? '' : 's'})`;
            case 'grant':           return `Admin changed balance by ${e.tokens}`;
            default:                return e.type;
        }
    }

    function renderEventsTable() {
        const body = $('#eventsBody');
        if (!body) return;
        const q = ui.evQuery.trim().toLowerCase();
        const rows = ui.data.events.filter((e) =>
            (ui.evType === 'all' || e.type === ui.evType) &&
            (!q || JSON.stringify(e).toLowerCase().includes(q)));
        body.innerHTML = rows.slice(0, 300).map((e) => {
            const detail = [
                e.package && `${e.package} · ${fmt(e.tokens)} tokens`,
                e.token && `${e.token} on ${e.network}`,
                e.cost !== undefined && `cost ${e.cost}`,
                e.referrer && `from ${e.referrer}`,
            ].filter(Boolean).join(' · ');
            return `
                <tr>
                    <td data-label="When">${when(e.at)}</td>
                    <td data-label="Type"><span class="pill type-${esc(e.type)}">${esc(e.type)}</span></td>
                    <td data-label="Person"><code>${esc((e.vid || '').slice(0, 8))}</code></td>
                    <td data-label="Link">${esc(e.link || e.ref || '—')}</td>
                    <td data-label="IP"><code>${esc(e.ip || '')}</code></td>
                    <td data-label="Device" class="small muted">${esc(deviceOf(e.ua))}</td>
                    <td data-label="Details" class="small">${esc(detail || '—')}</td>
                </tr>`;
        }).join('') || emptyRow(7, 'Nothing matches');
    }

    function renderUsersTable() {
        const body = $('#usersBody');
        if (!body) return;
        const q = ui.userQuery.trim().toLowerCase();
        const rows = ui.data.users.filter((u) => !q || JSON.stringify(u).toLowerCase().includes(q));
        body.innerHTML = rows.map((u) => `
            <tr>
                <td data-label="Person"><code>${esc((u.vid || '').slice(0, 10))}</code></td>
                <td data-label="Balance"><strong>${fmt(u.balance)}</strong></td>
                <td data-label="Purchases">${fmt(u.purchases)}</td>
                <td data-label="Reveals">${fmt(u.reveals)}</td>
                <td data-label="Visits">${fmt(u.visits)}</td>
                <td data-label="Source link">${esc(u.ref || '—')}</td>
                <td data-label="IP"><code>${esc(u.ip || '')}</code></td>
                <td data-label="Last seen">${when(u.last_seen)}</td>
                <td class="actions"><button class="btn btn-ghost small-btn" type="button" data-action="user-grant" data-vid="${esc(u.vid)}">${icon('coin')} Adjust</button></td>
            </tr>`).join('') || emptyRow(9, 'No users yet');
    }

    function render() {
        if (!ui.data) return;
        $('#view').innerHTML = VIEWS[ui.tab](ui.data);
        if (ui.tab === 'activity') renderEventsTable();
        if (ui.tab === 'users') renderUsersTable();
        syncNav();
        const pendingCount = ui.data.totals.pending_payments;
        const badge = $('#pendingBadge');
        if (badge) {
            badge.hidden = pendingCount === 0;
            badge.textContent = pendingCount;
        }
    }

    function syncNav() {
        document.querySelectorAll('[data-tab]').forEach((b) => {
            b.classList.toggle('active', b.dataset.tab === ui.tab);
            b.setAttribute('aria-current', b.dataset.tab === ui.tab ? 'page' : 'false');
        });
        const title = $('#appTitle');
        if (title) title.textContent = TAB_TITLE[ui.tab] || 'Home';
        document.title = `${TAB_TITLE[ui.tab] || 'Home'} · Admin`;
    }

    async function refresh() {
        try {
            ui.data = await api('bootstrap');
            render();
        } catch (err) {
            toast(err.message, 'error');
        }
    }

    function setTab(tab, push = true) {
        ui.tab = TABS.some((t) => t[0] === tab) ? tab : 'overview';
        if (push) history.replaceState(null, '', `#${ui.tab}`);
        closeMore();
        render();
        window.scrollTo({ top: 0 });
    }

    /* ---------- Phone "More" drop-up ---------- */

    function openMore() {
        const sheet = $('#moreSheet');
        sheet.classList.remove('hidden');
        $('#moreBtn').setAttribute('aria-expanded', 'true');
    }

    function closeMore() {
        const sheet = $('#moreSheet');
        if (!sheet) return;
        sheet.classList.add('hidden');
        $('#moreBtn')?.setAttribute('aria-expanded', 'false');
    }

    function toggleMore() {
        $('#moreSheet').classList.contains('hidden') ? openMore() : closeMore();
    }

    /* ---------- Modal helpers ---------- */

    function closeModal() {
        $('#modalRoot').innerHTML = '';
    }

    function bindModalClose(root) {
        root.onclick = (e) => {
            if (e.target.classList.contains('modal-backdrop') || e.target.closest('[data-close]')) closeModal();
        };
    }

    function openForm({ title, fields, values = {}, submit = 'Save', onSubmit }) {
        const root = $('#modalRoot');
        const controls = fields.map((f) => {
            const v = values[f.name] ?? f.default ?? '';
            if (f.type === 'checkbox') {
                return `<label class="check"><input type="checkbox" name="${f.name}" ${v ? 'checked' : ''}><span>${esc(f.label)}</span></label>`;
            }
            const input = f.type === 'textarea'
                ? `<textarea name="${f.name}" rows="${f.rows || 3}" maxlength="${f.maxlen || 200}">${esc(v)}</textarea>`
                : `<input type="${f.type || 'text'}" name="${f.name}" value="${esc(v)}"
                        ${f.required ? 'required' : ''} ${f.min !== undefined ? `min="${f.min}"` : ''}
                        ${f.maxlen ? `maxlength="${f.maxlen}"` : ''} ${f.pattern ? `pattern="${f.pattern}"` : ''}
                        ${f.inputmode ? `inputmode="${f.inputmode}"` : ''} autocomplete="off" ${f.autocaps ? 'autocapitalize="characters"' : ''}>`;
            return `<label class="field"><span>${esc(f.label)}</span>${input}${f.hint ? `<small>${esc(f.hint)}</small>` : ''}</label>`;
        }).join('');

        root.innerHTML = `
            <div class="modal-backdrop">
                <form class="modal card" id="modalForm">
                    <div class="modal-head"><h3>${esc(title)}</h3>
                        <button class="icon-btn" type="button" data-close aria-label="Close">${icon('x')}</button></div>
                    ${controls}
                    <p class="form-error" id="formError"></p>
                    <div class="modal-foot">
                        <button class="btn btn-ghost" type="button" data-close>Cancel</button>
                        <button class="btn btn-primary" type="submit">${esc(submit)}</button>
                    </div>
                </form>
            </div>`;

        bindModalClose(root);
        root.querySelector('#modalForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const form = e.currentTarget;
            const errEl = form.querySelector('#formError');
            errEl.textContent = '';
            const out = {};
            for (const f of fields) {
                const el = form.elements[f.name];
                if (f.type === 'checkbox') out[f.name] = el.checked;
                else if (f.type === 'number') out[f.name] = Number(el.value || 0);
                else out[f.name] = el.value.trim();
            }
            try {
                await onSubmit(out);
                closeModal();
                toast('Saved', 'success');
                await refresh();
            } catch (err) {
                errEl.textContent = err.message;
            }
        });
        root.querySelector('input, textarea')?.focus();
    }

    /* Wallet form: token + network pickers, address, QR image. */
    function walletForm(w = null) {
        const presets = ui.data.presets;
        const root = $('#modalRoot');
        const tokenKeys = Object.keys(presets);
        const isPresetToken = w && tokenKeys.includes(w.token) && w.token !== 'OTHER';
        const tokenValue = w ? (isPresetToken ? w.token : 'OTHER') : tokenKeys[0];
        const networkList = (token) => (presets[token]?.networks || []).concat(['OTHER']);
        const isPresetNetwork = w && networkList(tokenValue).includes(w.network) && w.network !== 'OTHER';

        root.innerHTML = `
            <div class="modal-backdrop">
                <form class="modal card" id="walletForm" enctype="multipart/form-data">
                    <div class="modal-head"><h3>${w ? 'Edit wallet' : 'Set payment wallet'}</h3>
                        <button class="icon-btn" type="button" data-close aria-label="Close">${icon('x')}</button></div>

                    <label class="field"><span>Token</span>
                        <select name="token" id="wToken">
                            ${tokenKeys.map((k) => `<option value="${esc(k)}" ${k === tokenValue ? 'selected' : ''}>${k === 'OTHER' ? 'Other token' : `${esc(k)} · ${esc(presets[k].name)}`}</option>`).join('')}
                        </select></label>
                    <label class="field" id="wTokenOtherWrap" ${tokenValue === 'OTHER' ? '' : 'hidden'}><span>Token symbol</span>
                        <input name="token_other" maxlength="12" value="${esc(w && !isPresetToken ? w.token : '')}" placeholder="e.g. XYZ"></label>

                    <label class="field"><span>Network</span><select name="network" id="wNetwork"></select></label>
                    <label class="field" id="wNetOtherWrap" hidden><span>Network name</span>
                        <input name="network_other" maxlength="30" value="${esc(w && !isPresetNetwork ? w.network : '')}" placeholder="e.g. Avalanche C-Chain"></label>

                    <label class="field"><span>Wallet address</span>
                        <input name="address" maxlength="120" value="${esc(w?.address || '')}" autocomplete="off" spellcheck="false" placeholder="Paste the address">
                        <small>Leave empty if you only want to show a QR code.</small></label>

                    <div class="field">
                        <span>QR code image</span>
                        ${w?.qr ? `<img class="qr-thumb" src="${window.PD_API}/uploads/${esc(w.qr)}" alt="Current QR code">` : ''}
                        <input type="file" name="qr" accept="image/png,image/jpeg,image/webp,image/gif">
                        <small>PNG, JPG, WEBP or GIF, up to 2 MB. ${w?.qr ? 'Upload a new one only to replace the current QR.' : 'Optional if you add an address.'}</small>
                    </div>

                    <p class="form-error" id="formError"></p>
                    <div class="modal-foot">
                        <button class="btn btn-ghost" type="button" data-close>Cancel</button>
                        <button class="btn btn-primary" type="submit">${w ? 'Save wallet' : 'Save wallet'}</button>
                    </div>
                </form>
            </div>`;

        const form = root.querySelector('#walletForm');
        const tokenSel = form.elements.token;
        const netSel = form.elements.network;
        const toggleOthers = () => {
            form.querySelector('#wTokenOtherWrap').hidden = tokenSel.value !== 'OTHER';
            form.querySelector('#wNetOtherWrap').hidden = netSel.value !== 'OTHER';
        };
        const fillNetworks = (token, selectedNetwork) => {
            const list = networkList(token);
            netSel.innerHTML = list.map((n) => `<option value="${esc(n)}">${n === 'OTHER' ? 'Other network' : esc(n)}</option>`).join('');
            netSel.value = selectedNetwork && list.includes(selectedNetwork) ? selectedNetwork : list[0];
            toggleOthers();
        };
        fillNetworks(tokenValue, w ? (isPresetNetwork ? w.network : 'OTHER') : null);
        tokenSel.addEventListener('change', () => fillNetworks(tokenSel.value, null));
        netSel.addEventListener('change', toggleOthers);

        bindModalClose(root);
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const errEl = form.querySelector('#formError');
            errEl.textContent = '';
            const fd = new FormData(form);
            if (w) fd.append('id', w.id);
            try {
                await apiForm('save_wallet', fd);
                closeModal();
                toast('Wallet saved', 'success');
                await refresh();
            } catch (err) {
                errEl.textContent = err.message;
            }
        });
    }

    function pinForm() {
        openForm({
            title: 'Set / change PIN',
            submit: 'Save PIN',
            fields: [
                { name: 'pin', label: 'New PIN', required: true, maxlen: 32, autocaps: true, hint: 'Letters, numbers and dashes. Buyers see this after they enter a valid code.' },
                { name: 'confirm', label: 'Type it again', required: true, maxlen: 32 },
            ],
            onSubmit: async (v) => {
                if (v.pin !== v.confirm) throw new Error('The two PINs do not match');
                if (!/^[A-Za-z0-9-]{1,32}$/.test(v.pin)) throw new Error('Use only letters, numbers and dashes');
                await api('save_settings', { reveal_pin: v.pin });
            },
        });
    }

    function packageForm(p = null) {
        openForm({
            title: p ? 'Edit package' : 'New package',
            submit: p ? 'Save package' : 'Create package',
            values: p || { active: true, sort: 10, tokens: 10 },
            fields: [
                { name: 'name', label: 'Package name', required: true, maxlen: 60 },
                { name: 'tokens', label: 'Tokens included', type: 'number', min: 1, required: true, hint: 'Tokens the buyer’s code is worth' },
                { name: 'price_label', label: 'Price shown on the card', maxlen: 40, hint: 'Optional, e.g. $4.99 or 5 USDT' },
                { name: 'badge', label: 'Badge', maxlen: 20, hint: 'Optional, e.g. Popular' },
                { name: 'description', label: 'Description', type: 'textarea', maxlen: 200 },
                { name: 'sort', label: 'Sort order', type: 'number', hint: 'Lower numbers appear first' },
                { name: 'active', label: 'Visible to buyers', type: 'checkbox' },
            ],
            onSubmit: (v) => api('save_package', { ...v, id: p?.id || '' }),
        });
    }

    function linkForm() {
        openForm({
            title: 'Generate tracking link',
            submit: 'Generate',
            fields: [{ name: 'name', label: 'Link name', required: true, maxlen: 60, hint: 'For example: Instagram bio or Telegram group' }],
            onSubmit: (v) => api('create_link', v),
        });
    }

    function grantForm(vid) {
        openForm({
            title: 'Adjust tokens',
            submit: 'Apply',
            values: { tokens: 10 },
            fields: [{ name: 'tokens', label: 'Tokens to add (or take away)', type: 'number', required: true, hint: 'Use a negative number to remove tokens' }],
            onSubmit: (v) => api('grant_tokens', { vid, tokens: v.tokens }),
        });
    }

    /* ---------- Event delegation ---------- */

    async function onViewClick(e) {
        const el = e.target.closest('[data-action]');
        if (!el) return;
        const action = el.dataset.action;
        try {
            switch (action) {
                case 'wallet-new': return walletForm();
                case 'mail-test':
                    el.disabled = true;
                    try {
                        await api('test_email', {});
                        toast('Test email sent. Check the alert inbox.', 'success');
                    } finally {
                        el.disabled = false;
                    }
                    return;
                case 'wallet-edit': return walletForm((ui.data.settings.crypto_wallets || []).find((w) => w.id === el.dataset.id));
                case 'wallet-del':
                    if (!confirm('Remove this wallet? Existing requests keep the address they were given.')) return;
                    await api('delete_wallet', { id: el.dataset.id });
                    toast('Wallet removed', 'success');
                    return refresh();
                case 'go-requests':
                    ui.payFilter = 'pending';
                    setTab('payments');
                    return requestScroll();
                case 'pay-filter':
                    ui.payFilter = el.dataset.filter;
                    return render();
                case 'pay-approve':
                    if (!confirm('Confirm the crypto has arrived? A code will be issued to the buyer.')) return;
                    await api('approve_payment', { id: el.dataset.id });
                    toast('Approved. Code issued to the buyer.', 'success');
                    return refresh();
                case 'pay-reject':
                    if (!confirm('Reject this payment request?')) return;
                    await api('reject_payment', { id: el.dataset.id });
                    toast('Request rejected', 'success');
                    return refresh();
                case 'pin-change': return pinForm();
                case 'pkg-new': return packageForm();
                case 'pkg-edit': return packageForm(ui.data.packages.find((p) => p.id === el.dataset.id));
                case 'pkg-del':
                    if (!confirm('Delete this package? Buyers will no longer see it.')) return;
                    await api('delete_package', { id: el.dataset.id });
                    toast('Package deleted', 'success');
                    return refresh();
                case 'link-new': return linkForm();
                case 'link-del':
                    if (!confirm('Delete this link? Its past activity stays in the log.')) return;
                    await api('delete_link', { code: el.dataset.code });
                    toast('Link deleted', 'success');
                    return refresh();
                case 'link-copy':
                    await navigator.clipboard.writeText(el.dataset.url);
                    return toast('Link copied', 'success');
                case 'ev-type':
                    ui.evType = el.dataset.type;
                    return render();
                case 'user-grant': return grantForm(el.dataset.vid);
                case 'clear-visits':
                    if (!confirm('Delete every visit and click record, and reset the visit counts? Users and their tokens stay. This cannot be undone.')) return;
                    await api('clear_visits', {});
                    toast('Visits cleared', 'success');
                    return refresh();
                case 'clear-users':
                    if (!confirm('Delete ALL users, their token balances and every access code? Payment requests stay. This cannot be undone.')) return;
                    if (!confirm('Are you sure? Everyone will start again with no tokens.')) return;
                    await api('clear_users', {});
                    toast('Users and tokens cleared', 'success');
                    return refresh();
            }
        } catch (err) {
            toast(err.message, 'error');
        }
    }

    function requestScroll() {
        requestAnimationFrame(() => $('#requests')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    }

    async function onViewSubmit(e) {
        const form = e.target.closest('[data-form]');
        if (!form) return;
        e.preventDefault();
        const kind = form.dataset.form;
        const fd = Object.fromEntries(new FormData(form));
        try {
            if (kind === 'settings' || kind === 'smtp' || kind === 'theme') {
                await api('save_settings', fd);
            } else if (kind === 'password') {
                if (fd.new !== fd.confirm) throw new Error('New passwords do not match');
                const res = await api('change_password', { current: fd.current, new: fd.new });
                saveAdminToken(res.token); // other sessions were signed out; keep this one
                form.reset();
            }
            toast('Saved', 'success');
            if (kind === 'theme') {
                // The theme is written into the page when it loads, so reload to show it everywhere.
                setTimeout(() => location.reload(), 400);
                return;
            }
            await refresh();
        } catch (err) {
            toast(err.message, 'error');
        }
    }

    function onViewInput(e) {
        const themeForm = e.target.closest('[data-form="theme"]');
        if (themeForm && e.target.type === 'color') {
            // Editing a custom colour selects "Custom" and updates its swatch straight away.
            themeForm.querySelector('input[name="theme"][value="custom"]').checked = true;
            const swatch = themeForm.querySelector('input[value="custom"] + .theme-swatch');
            swatch.style.background = themeForm.elements.custom_bg.value;
            swatch.querySelector('i').style.background = themeForm.elements.custom_accent.value;
            swatch.querySelector('b').style.color = themeForm.elements.custom_accent.value;
        } else if (e.target.id === 'evSearch') {
            ui.evQuery = e.target.value;
            renderEventsTable();
        } else if (e.target.id === 'userSearch') {
            ui.userQuery = e.target.value;
            renderUsersTable();
        }
    }

    async function logout() {
        try {
            await api('logout');
        } catch { /* already signed out on the server */ }
        saveAdminToken('');
        location.reload();
    }

    function initDashboard() {
        // Desktop sidebar
        $('#nav').innerHTML = TABS.map(([id, label, ic]) => `
            <button class="nav-item" type="button" data-tab="${id}">${icon(ic)}<span>${label}</span></button>`).join('');

        // Phone "More" menu lists every section
        $('#moreList').innerHTML = TABS.map(([id, label, ic]) => `
            <button type="button" class="more-item" data-tab="${id}" role="menuitem">${icon(ic)} ${label}</button>`).join('');

        const onTabClick = (e) => {
            const btn = e.target.closest('[data-tab]');
            if (btn) setTab(btn.dataset.tab);
        };
        $('#nav').addEventListener('click', onTabClick);
        $('#bottomNav').addEventListener('click', (e) => {
            if (e.target.closest('#moreBtn')) return toggleMore();
            onTabClick(e);
        });
        $('#moreList').addEventListener('click', onTabClick);
        // #moreBtn is handled by the #bottomNav listener above. A second listener here would toggle twice.
        $('#moreLogout').addEventListener('click', logout);
        document.addEventListener('click', (e) => {
            if (!e.target.closest('#moreSheet') && !e.target.closest('#moreBtn')) closeMore();
        });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeMore(); });

        $('#view').addEventListener('click', onViewClick);
        $('#view').addEventListener('submit', onViewSubmit);
        $('#view').addEventListener('input', onViewInput);
        $('#logoutBtn').addEventListener('click', logout);
        window.addEventListener('hashchange', () => setTab(location.hash.slice(1), false));

        ui.tab = TABS.some((t) => t[0] === location.hash.slice(1)) ? location.hash.slice(1) : 'overview';
        syncNav();
        refresh();
    }

    async function boot() {
        let status;
        try {
            status = await api('status');
        } catch (err) {
            // Server unreachable: show the login form so the page is not blank.
            return showLogin(false);
        }
        if (!status.loggedIn) {
            saveAdminToken('');
            return showLogin(status.needsSetup);
        }
        $('#shell').classList.remove('hidden');
        initDashboard();
    }

    boot();
})();
