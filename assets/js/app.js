/* Public site: pick a package and crypto network -> click Buy -> pay -> admin confirms -> code appears -> reveal PIN */
(() => {
    'use strict';

    const API = `${window.PD_API}/api.php`;
    const $ = (sel) => document.querySelector(sel);

    /* Per-browser identity. The API is on another domain, so cookies are not used. */
    const store = {
        get(key) { try { return localStorage.getItem(key) || ''; } catch { return ''; } },
        set(key, value) { try { localStorage.setItem(key, value); } catch { /* private mode: fine */ } },
    };
    function visitorId() {
        let vid = store.get('pd_vid');
        if (!/^[a-f0-9]{32}$/.test(vid)) {
            vid = Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');
            store.set('pd_vid', vid);
        }
        return vid;
    }
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));
    const icon = (name) => `<svg class="icon" aria-hidden="true"><use href="assets/icons.svg#${name}"/></svg>`;
    const plural = (n, word) => `${Number(n).toLocaleString()} ${word}${Number(n) === 1 ? '' : 's'}`;
    const page = document.body.dataset.page;

    let state = null;
    let busy = false;
    let timer = null;
    let chosenWallet = null; // wallet id (token + network), no address yet

    async function api(action, body) {
        const opts = {
            method: body === undefined ? 'GET' : 'POST',
            headers: {
                'X-Requested-With': 'fetch',
                'X-Visitor-Id': visitorId(),
                'X-Ref': store.get('pd_ref'),
            },
        };
        if (body !== undefined) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }
        const res = await fetch(`${API}?a=${encodeURIComponent(action)}`, opts);
        let data;
        try {
            data = await res.json();
        } catch {
            throw new Error('The server sent an unexpected response');
        }
        if (!res.ok || !data.ok) {
            throw new Error(data.error || 'Something went wrong');
        }
        return data;
    }

    function toast(message, type = 'info') {
        const root = $('#toasts');
        if (!root) return;
        const el = document.createElement('div');
        el.className = `toast ${type}`;
        el.innerHTML = `${icon(type === 'error' ? 'alert' : 'check')}<span>${esc(message)}</span>`;
        root.appendChild(el);
        setTimeout(() => el.classList.add('out'), 3200);
        setTimeout(() => el.remove(), 3700);
    }

    function renderBalance() {
        const el = $('#balance');
        if (!el) return;
        el.textContent = Number(state.user.balance).toLocaleString();
        const pill = $('#balancePill');
        pill.classList.remove('bump');
        void pill.offsetWidth;
        pill.classList.add('bump');
    }

    async function loadState() {
        state = await api('state');
        renderBalance();
        return state;
    }

    async function copy(text, message) {
        try {
            await navigator.clipboard.writeText(text);
            toast(message, 'success');
        } catch {
            toast('Copying is not supported in this browser', 'error');
        }
    }

    /* Address + QR block. Only ever rendered for a payment the buyer created. */
    function walletBlock(w, reference = '') {
        const qr = w.qr_url ? `<img class="wallet-qr" src="${esc(w.qr_url)}" alt="QR code for ${esc(w.token)} on ${esc(w.network)}">` : '';
        const address = w.address
            ? `<div class="addr-row"><code class="addr">${esc(w.address)}</code>
                   <button class="icon-btn" type="button" data-copy="${esc(w.address)}" title="Copy address">${icon('copy')}</button></div>`
            : '<p class="muted small">Scan the QR code to send your payment.</p>';
        const memo = reference
            ? `<p class="small muted">If the network asks for a memo or note, enter your Payment ID <strong>${esc(reference)}</strong>.</p>`
            : '';
        return `
            <div class="wallet-box">
                ${qr}
                <div class="wallet-info">
                    <p class="small muted">Send <strong>${esc(w.token)}</strong> on the <strong>${esc(w.network)}</strong> network only.</p>
                    ${address}
                    ${memo}
                </div>
            </div>`;
    }

    /* ---------- Page: buy ---------- */

    function renderPaymentPanel(p) {
        const rejected = p.status === 'rejected';
        const pill = $('#paymentStatus');
        pill.textContent = rejected ? 'Not confirmed' : 'Awaiting payment';
        pill.className = rejected ? 'pill off' : 'pill pending';
        $('#paymentRef').textContent = p.reference;
        $('#paymentPkg').textContent = `${p.package} · ${plural(p.tokens, 'token')}`;
        $('#paymentToken').textContent = p.token;
        $('#paymentNetwork').textContent = p.network;
        $('#paymentWallet').innerHTML = rejected
            ? '<p class="card empty">We could not confirm this payment. Check the amount and address, then buy again below.</p>'
            : walletBlock(p, p.reference);
    }

    function renderPicker() {
        const picker = $('#methodPicker');
        const wallets = state.crypto_wallets || [];
        if (!wallets.length) {
            picker.innerHTML = '<p class="card empty">Crypto payments are not set up yet. Please check back soon.</p>';
            chosenWallet = null;
            return;
        }
        const tokens = [...new Set(wallets.map((w) => w.token))];
        const current = wallets.find((w) => w.id === chosenWallet) || wallets[0];
        chosenWallet = current.id;
        const networks = wallets.filter((w) => w.token === current.token);
        picker.innerHTML = `
            <p class="method-label">${icon('coin')} Pay with crypto</p>
            <div class="chip-row" role="radiogroup" aria-label="Token">
                ${tokens.map((t) => `
                    <button type="button" class="chip ${t === current.token ? 'on' : ''}" role="radio"
                            aria-checked="${t === current.token}" data-token="${esc(t)}">${esc(t)}</button>`).join('')}
            </div>
            <div class="chip-row" role="radiogroup" aria-label="Network">
                ${networks.map((w) => `
                    <button type="button" class="chip ${w.id === current.id ? 'on' : ''}" role="radio"
                            aria-checked="${w.id === current.id}" data-wallet="${esc(w.id)}">${esc(w.network)}</button>`).join('')}
            </div>
            <p class="small muted picker-note">Choose the token and network you will pay with. The wallet address appears after you click <strong>Buy tokens</strong>.</p>`;
    }

    function renderPackages() {
        const list = $('#packageList');
        const hasWallets = (state.crypto_wallets || []).length > 0;
        if (!state.packages.length) {
            list.innerHTML = '<p class="empty card">No token packages are available right now.</p>';
            return;
        }
        list.innerHTML = state.packages.map((p, i) => `
            <article class="card pack ${p.badge ? 'featured' : ''}" style="--d:${i * 90}ms">
                ${p.badge ? `<span class="tag">${esc(p.badge)}</span>` : ''}
                <div class="pack-name">${icon('package')}<h3>${esc(p.name)}</h3></div>
                <div class="pack-amount">
                    <strong>${Number(p.tokens).toLocaleString()}</strong>
                    <span>tokens</span>
                </div>
                <p class="muted pack-desc">${esc(p.description)}</p>
                <ul class="pack-facts">
                    <li>${icon('key')} One-time code</li>
                    <li>${icon('bolt')} Code expires in ${state.code_minutes} min</li>
                </ul>
                <div class="pack-foot">
                    <span class="price">${esc(p.price_label)}</span>
                    <button class="btn btn-primary" type="button" data-buy="${esc(p.id)}" ${hasWallets ? '' : 'disabled'}>${icon('coin')} Buy tokens</button>
                </div>
            </article>`).join('');
    }

    /* Decides what the buy page shows: the picker and packages, or the payment panel. */
    function renderBuy() {
        const p = state.payment;
        const waiting = p && p.status === 'pending';
        const showPanel = p && (waiting || p.status === 'rejected');

        $('#paymentPanel').classList.toggle('hidden', !showPanel);
        if (showPanel) renderPaymentPanel(p);

        // While a payment is waiting, the buyer sees only the payment panel.
        $('#methodPicker').classList.toggle('hidden', !!waiting);
        $('#packageList').classList.toggle('hidden', !!waiting);
        $('.fine')?.classList.toggle('hidden', !!waiting);

        if (!waiting) {
            renderPicker();
            renderPackages();
        }
    }

    /*
     * While a payment is waiting, check every few seconds. When the admin approves,
     * a new access code appears and the buyer is taken to My code automatically.
     */
    let watchTimer = null;
    let codeAtStart = null;

    function watchForApproval() {
        if (watchTimer || !(state.payment && state.payment.status === 'pending')) return;
        codeAtStart = state.pending ? state.pending.code : null; // ignore codes from earlier purchases
        watchTimer = setInterval(async () => {
            try {
                await loadState();
                if (state.pending && state.pending.code !== codeAtStart) {
                    clearInterval(watchTimer);
                    watchTimer = null;
                    toast('Payment confirmed. Opening your access code…', 'success');
                    setTimeout(() => { location.href = 'code'; }, 900);
                } else if (!state.payment || state.payment.status !== 'pending') {
                    clearInterval(watchTimer);
                    watchTimer = null;
                    renderBuy(); // rejected, or the request was removed
                }
            } catch { /* try again on the next tick */ }
        }, 5000);
    }

    function initBuy() {
        renderBuy();
        watchForApproval();

        // Token and network choice (no address is shown here).
        $('#methodPicker').addEventListener('click', (e) => {
            const tokenChip = e.target.closest('[data-token]');
            const walletChip = e.target.closest('[data-wallet]');
            if (tokenChip) {
                const first = state.crypto_wallets.find((w) => w.token === tokenChip.dataset.token);
                chosenWallet = first.id;
                renderPicker();
            } else if (walletChip) {
                chosenWallet = walletChip.dataset.wallet;
                renderPicker();
            }
        });

        // The address is only requested by clicking Buy.
        $('#packageList').addEventListener('click', async (e) => {
            const btn = e.target.closest('[data-buy]');
            if (!btn || busy) return;
            busy = true;
            btn.disabled = true;
            try {
                await api('buy', { package_id: btn.dataset.buy, wallet_id: chosenWallet });
                await loadState();
                renderBuy();
                watchForApproval();
                toast('Payment ID created. Send the crypto to the address shown.', 'success');
                $('#paymentPanel').scrollIntoView({ behavior: 'smooth', block: 'center' });
            } catch (err) {
                toast(err.message, 'error');
                btn.disabled = false;
            } finally {
                busy = false;
            }
        });

        $('#paymentWallet').addEventListener('click', (e) => {
            const copyBtn = e.target.closest('[data-copy]');
            if (copyBtn) copy(copyBtn.dataset.copy, 'Address copied');
        });
    }

    /* ---------- Page: code ---------- */

    function stopTimer() {
        if (timer) clearInterval(timer);
        timer = null;
    }

    function initCode() {
        const empty = $('#codeEmpty');
        const active = $('#codeActive');
        const wait = $('#paymentWait');
        const p = state.pending;

        // Payment created but not confirmed yet. No code is shown until the team approves it.
        if (!p && state.payment) {
            empty.classList.add('hidden');
            active.classList.add('hidden');
            wait.classList.remove('hidden');
            $('#payRef').textContent = state.payment.reference;
            $('#payMethod').textContent = `${state.payment.token} on ${state.payment.network}`;
            const rejected = state.payment.status === 'rejected';
            const pill = wait.querySelector('.pill');
            pill.textContent = rejected ? 'Not confirmed' : 'Awaiting confirmation';
            pill.className = rejected ? 'pill off' : 'pill pending';
            $('#payNote').textContent = rejected
                ? 'We could not confirm this payment. Go to Buy tokens to try again.'
                : 'This page updates by itself. Your code appears here as soon as the payment is confirmed.';
            if (!rejected) {
                setInterval(async () => {
                    try {
                        await loadState();
                        if (state.pending || !state.payment || state.payment.status !== 'pending') location.reload();
                    } catch { /* try again on the next tick */ }
                }, 5000);
            }
            return;
        }

        if (!p) {
            empty.classList.remove('hidden');
            active.classList.add('hidden');
            wait.classList.add('hidden');
            return;
        }
        empty.classList.add('hidden');
        wait.classList.add('hidden');
        active.classList.remove('hidden');

        $('#codeValue').textContent = p.code;
        $('#codePackage').textContent = p.package;
        $('#codeTokens').textContent = p.tokens;
        $('#copyCodeBtn').addEventListener('click', () => copy(p.code, 'Code copied'));

        const end = new Date(p.expires_at).getTime();
        const total = Math.max(1, (end - Date.now()) / 1000);
        const tick = () => {
            const left = Math.max(0, Math.floor((end - Date.now()) / 1000));
            $('#codeTimer').textContent = `${String(Math.floor(left / 60)).padStart(2, '0')}:${String(left % 60).padStart(2, '0')}`;
            $('#codeBar').style.width = `${Math.min(100, (left / total) * 100)}%`;
            $('#codeTimer').classList.toggle('urgent', left <= 60 && left > 0);
            if (left <= 0) {
                stopTimer();
                $('#codeStatus').textContent = 'Expired';
                $('#codeStatus').className = 'pill off';
                $('#codeValue').classList.add('expired');
                $('#copyCodeBtn').disabled = true;
                toast('Your code expired. Buy again for a new one.', 'error');
            }
        };
        tick();
        timer = setInterval(tick, 1000);
    }

    /* ---------- Page: reveal ---------- */

    function normaliseInput(value) {
        return String(value).toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 8);
    }

    function initReveal() {
        const r = state.reveal;
        const form = $('#revealForm');
        const input = $('#codeInput');
        const btn = $('#revealBtn');
        const cost = r.cost;

        $('#revealCost').textContent = cost === 0
            ? 'Revealing is free.'
            : `Each reveal uses ${plural(cost, 'token')}. Your code pays for it.`;

        if (!r.available) {
            input.disabled = true;
            btn.disabled = true;
            btn.innerHTML = `${icon('lock')} PIN not available yet`;
        }

        const canUse = r.available && cost > 0 && state.user.balance >= cost;
        $('#balanceUse').classList.toggle('hidden', !canUse);
        $('#balanceText').textContent = `You have ${plural(state.user.balance, 'leftover token')} from earlier codes.`;

        input.addEventListener('input', () => {
            const raw = normaliseInput(input.value);
            input.value = raw.length > 4 ? `${raw.slice(0, 4)}-${raw.slice(4)}` : raw;
            btn.disabled = busy || raw.length < 8 || !r.available;
        });

        const showPin = (pin) => {
            $('#pinLocked').classList.add('hidden');
            $('#pinOpen').innerHTML = [...pin].map((c, i) => `<span class="slot" style="--d:${i * 120}ms">${esc(c)}</span>`).join('');
            $('#pinOpen').classList.remove('hidden');
            $('#revealActions').classList.remove('hidden');
            $('#copyBtn').onclick = () => copy(pin, 'PIN copied');
            $('#vaultCard').classList.add('revealed');
            form.classList.add('hidden');
            $('#balanceUse').classList.add('hidden');
            $('#revealCost').classList.add('hidden');
        };

        const finish = async (r2) => {
            showPin(r2.pin);
            toast('PIN revealed. Keep it safe.', 'success');
            state.user.balance = r2.balance;
            renderBalance();
        };

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (busy) return;
            busy = true;
            btn.disabled = true;
            try {
                await finish(await api('reveal', { code: input.value }));
            } catch (err) {
                toast(err.message, 'error');
                btn.disabled = normaliseInput(input.value).length < 8;
            } finally {
                busy = false;
            }
        });

        $('#useBalanceBtn').addEventListener('click', async () => {
            if (busy) return;
            busy = true;
            try {
                await finish(await api('reveal', { use_balance: true }));
            } catch (err) {
                toast(err.message, 'error');
            } finally {
                busy = false;
            }
        });
    }

    /* ---------- Boot ---------- */

    const PAGE_TITLES = { home: 'Home', buy: 'Buy tokens', code: 'My code', reveal: 'Reveal PIN' };

    /* Text that used to be printed by PHP: site name, tagline, code length, reveal heading. */
    function fillSiteText() {
        const set = (sel, text) => document.querySelectorAll(sel).forEach((el) => { el.textContent = text; });
        set('[data-site-name]', state.site.name);
        set('[data-tagline]', state.site.tagline);
        set('[data-code-minutes]', state.code_minutes);
        document.title = `${PAGE_TITLES[page] || ''} · ${state.site.name}`.replace(/^ · /, '');
        if (page === 'reveal') {
            set('#revealTitle', state.reveal.title);
            set('#revealNote', state.reveal.note);
        }
    }

    async function boot() {
        try {
            // Record the home page visit once per load. A failure here should not block the page.
            if (page === 'home') api('visit', { referrer: document.referrer }).catch(() => {});
            await loadState();
            fillSiteText();
            if (page === 'buy') initBuy();
            if (page === 'code') initCode();
            if (page === 'reveal') initReveal();
        } catch (err) {
            toast(err.message, 'error');
        }
    }

    boot();
})();
