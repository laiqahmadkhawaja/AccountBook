(() => {
    'use strict';

    const TAB_ORDER = { home: 0, ledger: 1, accounts: 2, more: 3 };

    const state = {
        tab: 'home',
        prevTab: 'home',
        subview: null,
        selectedPartyId: null,
        selectedAccountId: null,
        ledgerTypeFilter: '',
        ledgerSearch: '',
        closingDate: '',
        settings: {},
        parties: [],
        accounts: [],
        closing: null,
        recent: [],
        today: '',
        pinBuffer: '',
        pendingRequests: 0,
        lastAnim: 'view-enter',
    };

    const $ = (id) => document.getElementById(id);
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[c]));

    const money = (n) => {
        const cur = state.settings.currency_symbol || 'Rs.';
        const num = Number(n || 0);
        const isWhole = Math.abs(num - Math.round(num)) < 0.005;
        return cur + ' ' + num.toLocaleString('en-US', {
            minimumFractionDigits: isWhole ? 0 : 2,
            maximumFractionDigits: isWhole ? 0 : 2,
        });
    };

    const fmtDate = (iso) => {
        if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return iso || '';
        const [y, m, d] = iso.split('-');
        return `${d}-${m}-${y}`;
    };

    let toastTimer = null;
    function toast(msg) {
        const el = $('toast');
        if (!el) return;
        el.textContent = msg;
        el.classList.remove('hidden');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => el.classList.add('hidden'), 2600);
    }

    function setLoading(on) {
        state.pendingRequests = Math.max(0, state.pendingRequests + (on ? 1 : -1));
        const bar = $('top-progress-bar');
        if (bar) bar.classList.toggle('hidden', state.pendingRequests === 0);
    }

    async function api(url, opts = {}) {
        setLoading(true);
        try {
            const res = await fetch(url, opts);
            const data = await res.json();
            if (!res.ok || !data.ok) {
                throw new Error(data.error || `Request failed (${res.status})`);
            }
            return data;
        } finally {
            setLoading(false);
        }
    }

    async function postJson(url, payload) {
        return api(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
    }

    function skeletonListHtml(count = 3) {
        return Array.from({ length: count }).map(() => `
            <div class="skeleton-card">
                <div class="skeleton-line w-60"></div>
                <div class="skeleton-line w-40"></div>
            </div>
        `).join('');
    }

    function openModal(title, html) {
        $('modal-title').textContent = title;
        $('modal-body').innerHTML = html;
        const ov = $('modal-overlay');
        ov.classList.remove('closing', 'hidden');
    }

    function closeModal() {
        const ov = $('modal-overlay');
        if (!ov || ov.classList.contains('hidden')) return;
        ov.classList.add('closing');
        setTimeout(() => {
            ov.classList.add('hidden');
            ov.classList.remove('closing');
        }, 175);
    }

    function buildShopHeaderHtml() {
        const s = state.settings;
        return `
            <div class="tp-center">
                <div class="tp-shop">${esc(s.company_name || 'AccountBook Traders')}</div>
                ${s.company_tagline ? `<div>${esc(s.company_tagline)}</div>` : ''}
                ${s.company_address ? `<div>${esc(s.company_address)}</div>` : ''}
                ${s.company_phone ? `<div>Tel: ${esc(s.company_phone)}</div>` : ''}
            </div>
            <div class="tp-sep-double"></div>
        `;
    }

    function runNativeExport(fullHtml, filename, fn) {
        $('print-area').innerHTML = fullHtml;
        if (window.AccountBookAndroid && typeof window.AccountBookAndroid[fn] === 'function') {
            document.body.classList.add('capture-print-only');
            window.AccountBookAndroid[fn](filename);
        } else if (window.AccountBookAndroid) {
            toast('Please install the latest APK from GitHub Releases to use Download PDF / Share');
        } else {
            window.print();
        }
    }

    function openThermalPrint(title, innerHtml, filename = 'AccountBook', fullPreviewUrl = '') {
        const fullHtml = `<div class="thermal-paper">${buildShopHeaderHtml()}${innerHtml}<div class="tp-sep-double"></div><div class="tp-center">Thank you — Powered by AccountBook</div></div>`;
        openModal(title, `
            ${fullHtml}
            ${fullPreviewUrl ? `<button type="button" class="btn btn-gold btn-lg" id="btn-full-a4-preview" style="margin-bottom:8px;">Open Full A4 / A5 Preview</button>` : ''}
            <div class="btn-grid-2">
                <button type="button" class="btn btn-primary" id="btn-dl-pdf">Download PDF</button>
                <button type="button" class="btn btn-soft" id="btn-share-pdf">Share PDF</button>
                <button type="button" class="btn btn-soft" id="btn-share-img">Share Image</button>
                <button type="button" class="btn btn-outline" id="btn-do-print">Print</button>
            </div>
        `);
        $('btn-full-a4-preview')?.addEventListener('click', () => {
            window.location.href = fullPreviewUrl;
        });
        $('btn-dl-pdf')?.addEventListener('click', () => runNativeExport(fullHtml, filename, 'downloadPdf'));
        $('btn-share-pdf')?.addEventListener('click', () => runNativeExport(fullHtml, filename, 'sharePdf'));
        $('btn-share-img')?.addEventListener('click', () => runNativeExport(fullHtml, filename, 'shareImage'));
        $('btn-do-print')?.addEventListener('click', () => {
            $('print-area').innerHTML = fullHtml;
            window.print();
        });
    }

    // PIN Lock Screen
    function renderPinDots() {
        const dots = $('pin-dots');
        if (!dots) return;
        const len = Math.max(4, state.pinBuffer.length);
        dots.innerHTML = Array.from({ length: len }).map((_, i) =>
            `<span class="pin-dot ${i < state.pinBuffer.length ? 'filled' : ''}"></span>`
        ).join('');
    }

    async function submitPin() {
        if (!state.pinBuffer) {
            $('pin-error-msg').textContent = 'Enter your PIN';
            return;
        }
        try {
            await postJson('api/app.php?action=unlock_pin', { pin: state.pinBuffer });
            state.pinBuffer = '';
            $('pin-error-msg').textContent = '';
            $('pin-lock-screen').classList.add('hidden');
            await loadBootstrap();
        } catch (err) {
            state.pinBuffer = '';
            renderPinDots();
            $('pin-error-msg').textContent = err.message;
            const dots = $('pin-dots');
            dots.classList.remove('shake');
            void dots.offsetWidth;
            dots.classList.add('shake');
        }
    }

    function initPinPad() {
        document.querySelectorAll('#pin-lock-screen .pin-key[data-digit]').forEach((btn) => {
            btn.addEventListener('click', () => {
                if (state.pinBuffer.length < 12) {
                    state.pinBuffer += btn.dataset.digit;
                    $('pin-error-msg').textContent = '';
                    renderPinDots();
                }
            });
        });
        $('pin-clear-btn')?.addEventListener('click', () => {
            state.pinBuffer = '';
            renderPinDots();
        });
        $('pin-back-btn')?.addEventListener('click', () => {
            state.pinBuffer = state.pinBuffer.slice(0, -1);
            renderPinDots();
        });
        $('pin-unlock-btn')?.addEventListener('click', submitPin);
        $('pin-biometric-btn')?.addEventListener('click', () => {
            window.AccountBookAndroid?.authenticateBiometric();
        });

        window.onAndroidBiometricSuccess = async () => {
            if (typeof state._pendingBioConfirm === 'function') {
                const cb = state._pendingBioConfirm;
                state._pendingBioConfirm = null;
                await cb();
                return;
            }
            try {
                await postJson('api/app.php?action=biometric_unlock', {});
                state.pinBuffer = '';
                $('pin-error-msg').textContent = '';
                $('pin-lock-screen').classList.add('hidden');
                await loadBootstrap();
            } catch (err) {
                toast(err.message);
            }
        };

        window.onAndroidBiometricError = (msg) => {
            state._pendingBioConfirm = null;
            if (msg) {
                if (!$('pin-lock-screen').classList.contains('hidden')) {
                    $('pin-error-msg').textContent = msg;
                } else {
                    toast(msg);
                }
            }
        };

        // Support physical keyboard when PIN screen is visible
        document.addEventListener('keydown', (e) => {
            if ($('pin-lock-screen').classList.contains('hidden')) return;
            if (/^\d$/.test(e.key) && state.pinBuffer.length < 12) {
                state.pinBuffer += e.key;
                renderPinDots();
            } else if (e.key === 'Backspace') {
                state.pinBuffer = state.pinBuffer.slice(0, -1);
                renderPinDots();
            } else if (e.key === 'Enter') {
                submitPin();
            }
        });
    }

    // Routing
    function setRoute(tab, subview = null) {
        if (tab === 'add') {
            openAddEntryModal();
            return;
        }
        const prev = TAB_ORDER[state.tab] ?? 0;
        const next = TAB_ORDER[tab] ?? 0;
        if (subview && !state.subview) {
            state.lastAnim = 'view-slide-next';
        } else if (!subview && state.subview) {
            state.lastAnim = 'view-slide-prev';
        } else if (next > prev) {
            state.lastAnim = 'view-slide-next';
        } else if (next < prev) {
            state.lastAnim = 'view-slide-prev';
        } else {
            state.lastAnim = 'view-enter';
        }
        state.prevTab = state.tab;
        state.tab = tab;
        state.subview = subview;
        render();
    }

    function updateChrome(title, showBack = false) {
        $('top-title').textContent = title;
        $('top-back-btn').classList.toggle('hidden', !showBack);
        $('top-home-badge').classList.toggle('hidden', showBack);
        document.querySelectorAll('#bottom-nav .nav-tab').forEach((btn) => {
            btn.classList.toggle('active', btn.dataset.tab === state.tab);
        });
    }

    function applyViewAnimation() {
        const view = $('app-view');
        view.classList.remove('view-enter', 'view-slide-next', 'view-slide-prev');
        void view.offsetWidth;
        view.classList.add(state.lastAnim);
    }

    async function loadBootstrap() {
        const data = await api('api/app.php?action=bootstrap');
        if (!data.unlocked) {
            $('splash-app-name').textContent = data.settings.company_name || 'AccountBook';
            $('pin-app-title').textContent = data.settings.company_name || 'AccountBook';
            $('pin-lock-screen').classList.remove('hidden');
            renderPinDots();
            $('splash-loader').classList.add('fade-out');

            const bioEnabled = (data.settings.biometric_enabled ?? '0') === '1';
            const canBio = Boolean(window.AccountBookAndroid && typeof window.AccountBookAndroid.canUseBiometric === 'function' && window.AccountBookAndroid.canUseBiometric());
            $('pin-biometric-btn')?.classList.toggle('hidden', !(bioEnabled && canBio));
            if (bioEnabled && canBio && !state._bioPrompted) {
                state._bioPrompted = true;
                setTimeout(() => window.AccountBookAndroid.authenticateBiometric(), 250);
            }
            return;
        }
        state._bioPrompted = false;

        state.settings = data.settings || {};
        state.parties = data.parties || [];
        state.accounts = data.accounts || [];
        state.closing = data.closing || null;
        state.recent = data.recent || [];
        state.today = data.today || new Date().toISOString().slice(0, 10);
        if (!state.closingDate) state.closingDate = state.today;
        if (!state.selectedPartyId && state.parties.length) {
            state.selectedPartyId = Number(state.parties[0].id);
        }
        if (!state.selectedAccountId && state.accounts.length) {
            state.selectedAccountId = Number(state.accounts[0].id);
        }

        $('splash-app-name').textContent = state.settings.company_name || 'AccountBook';
        $('splash-app-sub').textContent = state.settings.company_tagline || '';
        $('splash-loader').classList.add('fade-out');
        render();

        if ((state.settings.onboarding_done ?? '0') !== '1' && !state._onboardingShown) {
            state._onboardingShown = true;
            openFirstRunSecurityModal();
        }
    }

    async function render() {
        const view = $('app-view');
        if (state.tab === 'home') {
            updateChrome(state.settings.company_name || 'AccountBook', false);
            renderHome(view);
        } else if (state.tab === 'ledger') {
            updateChrome('Party Ledger', false);
            await renderLedger(view);
        } else if (state.tab === 'accounts') {
            if (state.subview === 'statement') {
                updateChrome('Account Statement', true);
                await renderAccountStatement(view);
            } else {
                updateChrome('Bank & Cash Accounts', false);
                renderAccounts(view);
            }
        } else if (state.tab === 'more') {
            if (state.subview === 'closing') {
                updateChrome('Day Closing Sheet', true);
                await renderClosingSheet(view);
            } else if (state.subview === 'settings') {
                updateChrome('Settings', true);
                renderSettings(view);
            } else {
                updateChrome('More', false);
                renderMore(view);
            }
        }
        applyViewAnimation();
    }

    function renderHome(view) {
        const totals = state.closing?.totals || {};
        const accCards = state.accounts.map((a) => `
            <div class="wallet-mini-card" data-acc-id="${a.id}">
                <span class="wallet-mini-type">${esc(a.account_type)}</span>
                <div class="wallet-mini-name">${esc(a.name)}</div>
                <div class="wallet-mini-bal">${money(a.summary?.closing_balance ?? 0)}</div>
            </div>
        `).join('');

        const partyRows = state.parties.map((p) => {
            const bal = Number(p.summary?.closing_balance ?? 0);
            return `
                <div class="list-card" data-party-id="${p.id}">
                    <div class="list-left">
                        <div class="list-title">${esc(p.name)}</div>
                        <div class="list-sub">${esc(p.phone || p.address || 'Tap to view ledger')}</div>
                    </div>
                    <div class="list-right">
                        <div class="${bal >= 0 ? 'amt-red' : 'amt-green'}">${money(bal)}</div>
                        <div class="amt-muted">Balance</div>
                    </div>
                </div>
            `;
        }).join('');

        const recentRows = state.recent.slice(0, 6).map((r) => {
            const isMall = r.entry_type === 'mall';
            const title = isMall ? `${r.farm_name || 'Mall'} (${r.bill_no || 'Bill'})` : `Payment (${r.payment_method || 'Cash'})`;
            const amt = isMall ? r.mall_amount : r.payment_amount;
            return `
                <div class="list-card" data-entry-json='${esc(JSON.stringify(r))}'>
                    <div class="list-left">
                        <div class="list-title">${esc(title)}</div>
                        <div class="list-sub">${esc(r.party_name)} &bull; ${fmtDate(r.entry_date)}</div>
                    </div>
                    <div class="list-right">
                        <div class="${isMall ? 'amt-red' : 'amt-green'}">${isMall ? '+' : '-'}${money(amt)}</div>
                        <div class="amt-muted">${isMall ? `${r.weight_kg} kg @ ${r.rate}` : 'Received'}</div>
                    </div>
                </div>
            `;
        }).join('');

        view.innerHTML = `
            <div class="hero-card">
                <div class="hero-label">Total Receivable (All Parties)</div>
                <div class="hero-amount value-pop">${money(totals.total_receivable ?? 0)}</div>
                <div class="hero-chips">
                    <div class="hero-chip">
                        <div class="hero-chip-label">Today Mall</div>
                        <div class="hero-chip-val">${money(totals.today_mall ?? 0)}</div>
                    </div>
                    <div class="hero-chip">
                        <div class="hero-chip-label">Today Paid</div>
                        <div class="hero-chip-val">${money(totals.today_party_payment ?? 0)}</div>
                    </div>
                    <div class="hero-chip">
                        <div class="hero-chip-label">Cash/Bank</div>
                        <div class="hero-chip-val">${money(totals.acc_closing ?? 0)}</div>
                    </div>
                </div>
            </div>

            <div class="section-head">
                <h3 class="section-title">Accounts</h3>
                <button type="button" class="section-link" id="home-all-acc">View All</button>
            </div>
            <div class="wallet-strip">${accCards || '<div class="list-sub">No accounts yet</div>'}</div>

            <div class="quick-grid">
                <button type="button" class="quick-tile" id="qa-add-mall">
                    <div class="quick-tile-icon maroon">+</div>
                    <span>Add Mall</span>
                </button>
                <button type="button" class="quick-tile" id="qa-add-pay">
                    <div class="quick-tile-icon">Rs</div>
                    <span>Receive Pay</span>
                </button>
                <button type="button" class="quick-tile" id="qa-closing">
                    <div class="quick-tile-icon gold">&#9776;</div>
                    <span>Closing Sheet</span>
                </button>
            </div>

            <div class="section-head">
                <h3 class="section-title">Parties (${state.parties.length})</h3>
                <button type="button" class="section-link" id="qa-new-party">+ New Party</button>
            </div>
            <div class="list-stack">${partyRows}</div>

            <div class="section-head">
                <h3 class="section-title">Recent Activity</h3>
                <button type="button" class="section-link" id="home-see-ledger">Full Ledger</button>
            </div>
            <div class="list-stack">${recentRows || '<div class="list-card"><div class="list-sub">No entries yet.</div></div>'}</div>
        `;

        $('home-all-acc')?.addEventListener('click', () => setRoute('accounts'));
        $('home-see-ledger')?.addEventListener('click', () => setRoute('ledger'));
        $('qa-add-mall')?.addEventListener('click', () => openAddEntryModal('mall'));
        $('qa-add-pay')?.addEventListener('click', () => openAddEntryModal('payment'));
        $('qa-closing')?.addEventListener('click', () => setRoute('more', 'closing'));
        $('qa-new-party')?.addEventListener('click', () => openPartyModal(null));

        view.querySelectorAll('.wallet-mini-card[data-acc-id]').forEach((el) => {
            el.addEventListener('click', () => {
                state.selectedAccountId = Number(el.dataset.accId);
                setRoute('accounts', 'statement');
            });
        });
        view.querySelectorAll('.list-card[data-party-id]').forEach((el) => {
            el.addEventListener('click', () => {
                state.selectedPartyId = Number(el.dataset.partyId);
                setRoute('ledger');
            });
        });
        view.querySelectorAll('.list-card[data-entry-json]').forEach((el) => {
            el.addEventListener('click', () => {
                const entry = JSON.parse(el.dataset.entryJson);
                openEntryDetailModal(entry);
            });
        });
    }

    async function renderLedger(view) {
        view.innerHTML = skeletonListHtml(3);
        const partyId = state.selectedPartyId || (state.parties[0]?.id ?? 1);
        const qs = new URLSearchParams({
            action: 'ledger',
            party_id: String(partyId),
            type: state.ledgerTypeFilter,
            q: state.ledgerSearch,
        });
        const res = await api(`api/app.php?${qs.toString()}`);
        const ledger = res.ledger;
        const party = ledger.party;
        const entries = ledger.entries || [];
        const sum = ledger.summary || {};

        const partyPills = state.parties.map((p) => `
            <button type="button" class="pill-choice ${Number(p.id) === Number(partyId) ? 'active' : ''}" data-pid="${p.id}">
                ${esc(p.name)}
            </button>
        `).join('');

        const entryRows = entries.slice().reverse().map((r) => {
            const isMall = r.entry_type === 'mall';
            const title = isMall ? `${r.farm_name || 'Mall'} ${r.bill_no ? '(' + r.bill_no + ')' : ''}` : `Payment (${r.payment_method || 'Cash'})`;
            const amt = isMall ? r.mall_amount : r.payment_amount;
            return `
                <div class="list-card" data-entry-json='${esc(JSON.stringify(r))}'>
                    <div class="list-left">
                        <div class="list-title">${esc(title)}</div>
                        <div class="list-sub">${fmtDate(r.entry_date)}${r.vehicle_no ? ' &bull; ' + esc(r.vehicle_no) : ''}${isMall ? ` &bull; ${r.weight_kg} kg @ ${r.rate}` : ''}</div>
                    </div>
                    <div class="list-right">
                        <div class="${isMall ? 'amt-red' : 'amt-green'}">${isMall ? '+' : '-'}${money(amt)}</div>
                        <div class="amt-muted">Bal: ${money(r.running_balance)}</div>
                    </div>
                </div>
            `;
        }).join('');

        view.innerHTML = `
            <div class="pill-bar party-pills">
                ${partyPills}
                <button type="button" class="pill-choice" id="btn-add-party-pill">+ Party</button>
            </div>

            ${party ? `
            <div class="udhaar-banner ${Number(sum.closing_balance) > 0 ? 'maroon' : ''}">
                <div class="udhaar-banner-top">
                    <span>${esc(party.name)}${party.phone ? ' &bull; ' + esc(party.phone) : ''}</span>
                    <button type="button" class="btn btn-soft" style="padding:4px 10px;font-size:11.5px;" id="btn-edit-party">Edit</button>
                </div>
                <div class="udhaar-banner-amt">${money(sum.closing_balance ?? 0)}</div>
                <div class="udhaar-banner-top">
                    <span>Mall: ${money(sum.total_mall ?? 0)}</span>
                    <span>Paid: ${money(sum.total_payment ?? 0)}</span>
                </div>
            </div>
            ` : ''}

            <div class="btn-grid-2">
                <button type="button" class="btn btn-maroon btn-lg" id="btn-ledger-mall">+ Add Mall</button>
                <button type="button" class="btn btn-primary btn-lg" id="btn-ledger-pay">Receive Pay</button>
            </div>

            <div class="form-group">
                <input type="search" id="ledger-search-input" class="form-control" placeholder="Search farm, vehicle, bill #..." value="${esc(state.ledgerSearch)}">
            </div>

            <div class="pill-bar type-pills">
                <button type="button" class="pill-choice ${state.ledgerTypeFilter === '' ? 'active' : ''}" data-type="">All</button>
                <button type="button" class="pill-choice ${state.ledgerTypeFilter === 'mall' ? 'active' : ''}" data-type="mall">Mall Only</button>
                <button type="button" class="pill-choice ${state.ledgerTypeFilter === 'payment' ? 'active' : ''}" data-type="payment">Payments</button>
            </div>

            <div class="section-head">
                <h3 class="section-title">Ledger History (${entries.length})</h3>
                <button type="button" class="btn btn-soft" style="padding:6px 11px;font-size:12px;" id="btn-print-ledger">Print Ledger</button>
            </div>
            <div class="list-stack">${entryRows || '<div class="list-card"><div class="list-sub">No matching entries.</div></div>'}</div>
        `;

        view.querySelectorAll('.party-pills .pill-choice[data-pid]').forEach((btn) => {
            btn.addEventListener('click', () => {
                state.selectedPartyId = Number(btn.dataset.pid);
                renderLedger(view);
            });
        });
        view.querySelectorAll('.type-pills .pill-choice[data-type]').forEach((btn) => {
            btn.addEventListener('click', () => {
                state.ledgerTypeFilter = btn.dataset.type;
                renderLedger(view);
            });
        });
        $('btn-add-party-pill')?.addEventListener('click', () => openPartyModal(null));
        $('btn-edit-party')?.addEventListener('click', () => openPartyModal(party));
        $('btn-ledger-mall')?.addEventListener('click', () => openAddEntryModal('mall'));
        $('btn-ledger-pay')?.addEventListener('click', () => openAddEntryModal('payment'));
        $('ledger-search-input')?.addEventListener('change', (e) => {
            state.ledgerSearch = e.target.value.trim();
            renderLedger(view);
        });
        $('btn-print-ledger')?.addEventListener('click', () => {
            const rowsHtml = entries.map((r) => {
                const isMall = r.entry_type === 'mall';
                return `<div class="tp-row"><span>${fmtDate(r.entry_date)} ${esc(isMall ? (r.farm_name || 'Mall') : (r.payment_method || 'Pay'))}</span><span>${isMall ? '+' : '-'}${money(isMall ? r.mall_amount : r.payment_amount)}</span></div>`;
            }).join('');
            openThermalPrint('Print Ledger', `
                <div class="tp-row"><strong>Party:</strong><span>${esc(party?.name || '')}</span></div>
                <div class="tp-row"><span>Opening:</span><span>${money(sum.period_opening_balance ?? 0)}</span></div>
                <div class="tp-sep"></div>
                ${rowsHtml || '<div>No entries</div>'}
                <div class="tp-sep"></div>
                <div class="tp-row tp-total"><span>Closing Bal:</span><span>${money(sum.closing_balance ?? 0)}</span></div>
            `, `Ledger_${(party?.name || 'Party').replace(/[^a-zA-Z0-9_-]/g, '_')}`, `print_ledger.php?party_id=${partyId}`);
        });
        view.querySelectorAll('.list-card[data-entry-json]').forEach((el) => {
            el.addEventListener('click', () => openEntryDetailModal(JSON.parse(el.dataset.entryJson)));
        });
    }

    function renderAccounts(view) {
        const rows = state.accounts.map((a) => `
            <div class="list-card" data-acc-id="${a.id}">
                <div class="list-left">
                    <div class="list-title">${esc(a.name)}</div>
                    <div class="list-sub">${esc(a.account_type.toUpperCase())}${a.account_number ? ' &bull; ' + esc(a.account_number) : ''}</div>
                </div>
                <div class="list-right">
                    <div class="amt-green">${money(a.summary?.closing_balance ?? 0)}</div>
                    <div class="amt-muted">In: ${money(a.summary?.total_in ?? 0)}</div>
                </div>
            </div>
        `).join('');

        view.innerHTML = `
            <div class="section-head" style="margin-top:0;">
                <h3 class="section-title">All Accounts (${state.accounts.length})</h3>
                <button type="button" class="btn btn-primary" style="padding:7px 12px;font-size:12.5px;" id="btn-new-acc">+ New Account</button>
            </div>
            <div class="list-stack">${rows || '<div class="list-card"><div class="list-sub">No accounts yet.</div></div>'}</div>
        `;
        $('btn-new-acc')?.addEventListener('click', () => openAccountModal(null));
        view.querySelectorAll('.list-card[data-acc-id]').forEach((el) => {
            el.addEventListener('click', () => {
                state.selectedAccountId = Number(el.dataset.accId);
                setRoute('accounts', 'statement');
            });
        });
    }

    async function renderAccountStatement(view) {
        view.innerHTML = skeletonListHtml(3);
        const accId = state.selectedAccountId || (state.accounts[0]?.id ?? 1);
        const res = await api(`api/app.php?action=account_statement&account_id=${accId}`);
        const st = res.statement;
        const acc = st.account;
        const txs = st.transactions || [];
        const sum = st.summary || {};

        const rows = txs.slice().reverse().map((t) => {
            const isIn = t.tx_type === 'in';
            return `
                <div class="list-card">
                    <div class="list-left">
                        <div class="list-title">${esc(t.description)}</div>
                        <div class="list-sub">${fmtDate(t.tx_date)}${t.reference ? ' &bull; ' + esc(t.reference) : ''}</div>
                    </div>
                    <div class="list-right">
                        <div class="${isIn ? 'amt-green' : 'amt-red'}">${isIn ? '+' : '-'}${money(t.amount)}</div>
                        <div class="amt-muted">Bal: ${money(t.running_balance)}</div>
                    </div>
                </div>
            `;
        }).join('');

        view.innerHTML = `
            <div class="udhaar-banner">
                <div class="udhaar-banner-top">
                    <span>${esc(acc?.name || '')} (${esc((acc?.account_type || '').toUpperCase())})</span>
                    <button type="button" class="btn btn-soft" style="padding:4px 10px;font-size:11.5px;" id="btn-edit-acc">Edit</button>
                </div>
                <div class="udhaar-banner-amt">${money(sum.closing_balance ?? 0)}</div>
                <div class="udhaar-banner-top">
                    <span>In: ${money(sum.total_in ?? 0)}</span>
                    <span>Out: ${money(sum.total_out ?? 0)}</span>
                </div>
            </div>
            <div class="btn-grid-2">
                <button type="button" class="btn btn-primary btn-lg" id="btn-acc-in">+ Money In</button>
                <button type="button" class="btn btn-maroon btn-lg" id="btn-acc-out">- Money Out</button>
            </div>
            <div class="section-head">
                <h3 class="section-title">Transactions (${txs.length})</h3>
                <button type="button" class="btn btn-soft" style="padding:6px 11px;font-size:12px;" id="btn-print-acc">Print</button>
            </div>
            <div class="list-stack">${rows || '<div class="list-card"><div class="list-sub">No transactions yet.</div></div>'}</div>
        `;

        $('btn-edit-acc')?.addEventListener('click', () => openAccountModal(acc));
        $('btn-acc-in')?.addEventListener('click', () => openAccountTxModal(acc.id, 'in'));
        $('btn-acc-out')?.addEventListener('click', () => openAccountTxModal(acc.id, 'out'));
        $('btn-print-acc')?.addEventListener('click', () => {
            const txHtml = txs.map((t) => `<div class="tp-row"><span>${fmtDate(t.tx_date)} ${esc(t.description)}</span><span>${t.tx_type === 'in' ? '+' : '-'}${money(t.amount)}</span></div>`).join('');
            openThermalPrint('Account Statement', `
                <div class="tp-row"><strong>Account:</strong><span>${esc(acc?.name || '')}</span></div>
                <div class="tp-sep"></div>
                ${txHtml || '<div>No transactions</div>'}
                <div class="tp-sep"></div>
                <div class="tp-row tp-total"><span>Closing Bal:</span><span>${money(sum.closing_balance ?? 0)}</span></div>
            `);
        });
    }

    async function renderClosingSheet(view) {
        view.innerHTML = skeletonListHtml(3);
        const dt = state.closingDate || state.today;
        const res = await api(`api/app.php?action=closing_sheet&date=${encodeURIComponent(dt)}`);
        const c = res.closing;
        const t = c.totals || {};

        const partyRows = (c.parties || []).map((p) => `
            <div class="list-card">
                <div class="list-left">
                    <div class="list-title">${esc(p.name)}</div>
                    <div class="list-sub">Mall: ${money(p.day_mall)} &bull; Paid: ${money(p.day_payment)}</div>
                </div>
                <div class="list-right">
                    <div class="amt-red">${money(p.closing_balance)}</div>
                    <div class="amt-muted">Closing</div>
                </div>
            </div>
        `).join('');

        view.innerHTML = `
            <div class="form-group">
                <label class="form-label">Closing Date</label>
                <input type="date" id="closing-date-picker" class="form-control" value="${esc(c.date)}">
            </div>
            <div class="hero-card">
                <div class="hero-label">Day Closing — ${fmtDate(c.date)}</div>
                <div class="hero-amount">${money(t.total_receivable ?? 0)}</div>
                <div class="hero-chips">
                    <div class="hero-chip"><div class="hero-chip-label">Mall</div><div class="hero-chip-val">${money(t.today_mall ?? 0)}</div></div>
                    <div class="hero-chip"><div class="hero-chip-label">Paid</div><div class="hero-chip-val">${money(t.today_party_payment ?? 0)}</div></div>
                    <div class="hero-chip"><div class="hero-chip-label">Cash/Bank</div><div class="hero-chip-val">${money(t.acc_closing ?? 0)}</div></div>
                </div>
            </div>
            <div class="section-head">
                <h3 class="section-title">Party Balances</h3>
                <button type="button" class="btn btn-soft" style="padding:6px 11px;font-size:12px;" id="btn-print-closing">Print Closing</button>
            </div>
            <div class="list-stack">${partyRows}</div>
        `;

        $('closing-date-picker')?.addEventListener('change', (e) => {
            state.closingDate = e.target.value;
            renderClosingSheet(view);
        });
        $('btn-print-closing')?.addEventListener('click', () => {
            const pHtml = (c.parties || []).map((p) => `<div class="tp-row"><span>${esc(p.name)}</span><span>${money(p.closing_balance)}</span></div>`).join('');
            openThermalPrint('Day Closing Sheet', `
                <div class="tp-row"><strong>Date:</strong><span>${fmtDate(c.date)}</span></div>
                <div class="tp-row"><span>Today Mall:</span><span>${money(t.today_mall ?? 0)}</span></div>
                <div class="tp-row"><span>Today Paid:</span><span>${money(t.today_party_payment ?? 0)}</span></div>
                <div class="tp-row"><span>Accounts Bal:</span><span>${money(t.acc_closing ?? 0)}</span></div>
                <div class="tp-sep"></div>
                ${pHtml}
                <div class="tp-sep"></div>
                <div class="tp-row tp-total"><span>Total Receivable:</span><span>${money(t.total_receivable ?? 0)}</span></div>
            `, `Closing_Sheet_${c.date}`, `closing_sheet.php?date=${encodeURIComponent(fmtDate(c.date))}`);
        });
    }

    function renderMore(view) {
        const hasAndroid = Boolean(window.AccountBookAndroid);
        let lic = null;
        try {
            if (hasAndroid && typeof window.AccountBookAndroid.getLicenseStatus === 'function') {
                lic = JSON.parse(window.AccountBookAndroid.getLicenseStatus());
            }
        } catch (e) {}
        view.innerHTML = `
            <div class="list-stack">
                ${lic ? `
                <div class="list-card" id="more-license">
                    <div class="list-left">
                        <div class="list-title">${lic.activated ? 'License: Activated' : `Trial Mode (${lic.trialDaysLeft} day(s) left)`}</div>
                        <div class="list-sub">Device Code: ${esc(lic.deviceCode)}${lic.activated ? '' : ' • Tap to Activate'}</div>
                    </div>
                    <div class="list-right">&rsaquo;</div>
                </div>` : ''}
                <div class="list-card" id="more-closing">
                    <div class="list-left"><div class="list-title">Day Closing Sheet</div><div class="list-sub">Daily summary &amp; reconciliation</div></div>
                    <div class="list-right">&rsaquo;</div>
                </div>
                <div class="list-card" id="more-settings">
                    <div class="list-left"><div class="list-title">Business &amp; App Settings</div><div class="list-sub">Shop header, paper size, PIN lock</div></div>
                    <div class="list-right">&rsaquo;</div>
                </div>
                <div class="list-card" id="more-export">
                    <div class="list-left"><div class="list-title">Export Party Ledger (CSV)</div><div class="list-sub">Download Excel-compatible CSV</div></div>
                    <div class="list-right">&rsaquo;</div>
                </div>
                ${hasAndroid ? `
                <div class="list-card" id="more-backup">
                    <div class="list-left"><div class="list-title">Backup SQLite Database</div><div class="list-sub">Save .db file to phone Downloads</div></div>
                    <div class="list-right">&rsaquo;</div>
                </div>` : ''}
                <div class="list-card" id="more-restore">
                    <div class="list-left"><div class="list-title">Restore / Import Database</div><div class="list-sub">Import a saved .db backup file</div></div>
                    <div class="list-right">&rsaquo;</div>
                </div>
                <input type="file" id="db-restore-input" class="sr-file-input" accept=".db,.sqlite,.sqlite3,application/octet-stream">
                <div class="list-card" id="more-lock">
                    <div class="list-left"><div class="list-title" style="color:var(--red);">Lock App</div><div class="list-sub">Return to PIN screen</div></div>
                    <div class="list-right">&rsaquo;</div>
                </div>
            </div>
        `;
        $('more-closing')?.addEventListener('click', () => setRoute('more', 'closing'));
        $('more-license')?.addEventListener('click', () => {
            window.AccountBookAndroid?.openActivationDialog?.();
        });
        $('more-settings')?.addEventListener('click', () => setRoute('more', 'settings'));
        $('more-export')?.addEventListener('click', () => {
            const pid = state.selectedPartyId || (state.parties[0]?.id ?? 1);
            window.location.href = `export.php?party_id=${pid}`;
        });
        $('more-backup')?.addEventListener('click', () => {
            window.AccountBookAndroid?.exportSqliteBackup();
        });
        $('more-restore')?.addEventListener('click', () => {
            $('db-restore-input')?.click();
        });
        $('db-restore-input')?.addEventListener('change', async (e) => {
            const file = e.target.files?.[0];
            e.target.value = '';
            if (!file) return;
            if (!confirm(`Restore database from "${file.name}"? Current data will be replaced.`)) return;
            const fd = new FormData();
            fd.append('db_file', file);
            try {
                await api('api/app.php?action=restore_db', { method: 'POST', body: fd });
                toast('Database restored successfully');
                await loadBootstrap();
            } catch (err) {
                toast(err.message);
            }
        });
        $('more-lock')?.addEventListener('click', async () => {
            await postJson('api/app.php?action=lock_app', {});
            await loadBootstrap();
        });
    }

    function renderSettings(view) {
        const s = state.settings;
        view.innerHTML = `
            <form id="settings-form" class="list-card" style="display:block;">
                <div class="form-group"><label class="form-label">Business Name</label><input type="text" name="company_name" class="form-control" value="${esc(s.company_name || '')}" required></div>
                <div class="form-group"><label class="form-label">Tagline</label><input type="text" name="company_tagline" class="form-control" value="${esc(s.company_tagline || '')}"></div>
                <div class="form-group"><label class="form-label">Phone</label><input type="tel" name="company_phone" class="form-control" value="${esc(s.company_phone || '')}"></div>
                <div class="form-group"><label class="form-label">Address</label><input type="text" name="company_address" class="form-control" value="${esc(s.company_address || '')}"></div>
                <div class="form-group"><label class="form-label">Currency Symbol</label><input type="text" name="currency_symbol" class="form-control" value="${esc(s.currency_symbol || 'Rs.')}"></div>
                <div class="form-group"><label class="form-label">New PIN (leave blank to keep current)</label><input type="password" name="new_pin" class="form-control" inputmode="numeric" placeholder="4-12 digits"></div>
                <div class="form-group" style="display:flex;align-items:center;gap:8px;">
                    <input type="checkbox" id="set-bio" name="biometric_enabled" value="1" ${(s.biometric_enabled ?? '0') === '1' ? 'checked' : ''}>
                    <label for="set-bio" style="font-size:13.5px;font-weight:700;">Enable Fingerprint Unlock</label>
                </div>
                <button type="submit" class="btn btn-primary btn-lg">Save Settings</button>
            </form>
            <div class="list-card" style="display:block;margin-top:12px;">
                <div style="font-size:13.5px;font-weight:800;color:var(--red);margin-bottom:4px;">Danger Zone</div>
                <div style="font-size:12px;color:var(--text-muted);margin-bottom:10px;">Remove all parties, ledger entries, accounts, and transactions to start fresh.</div>
                <button type="button" class="btn btn-danger btn-lg" id="btn-clear-all-data">Empty / Clear All Data</button>
            </div>
        `;
        $('btn-clear-all-data')?.addEventListener('click', () => {
            if (!confirm('Delete ALL parties, ledger entries, and accounts? This cannot be undone.')) return;
            const canBio = Boolean(window.AccountBookAndroid?.canUseBiometric?.()) && (s.biometric_enabled ?? '0') === '1';
            if (canBio) {
                state._pendingBioConfirm = async () => {
                    try {
                        await postJson('api/app.php?action=clear_all_data', { biometric_verified: true });
                        state.selectedPartyId = null;
                        state.selectedAccountId = null;
                        toast('All data cleared');
                        await loadBootstrap();
                    } catch (err) {
                        toast(err.message);
                    }
                };
                window.AccountBookAndroid.authenticateBiometric();
            } else {
                openModal('Confirm Clear Data', `
                    <p style="margin:0 0 12px;font-size:13px;color:var(--text-muted);">Enter your current PIN to confirm clearing all data.</p>
                    <form id="confirm-clear-form">
                        <div class="form-group"><label class="form-label">Current PIN</label><input type="password" id="cc-pin" class="form-control" inputmode="numeric" required></div>
                        <button type="submit" class="btn btn-danger btn-lg">Confirm Clear All Data</button>
                    </form>
                `);
                $('confirm-clear-form')?.addEventListener('submit', async (ev) => {
                    ev.preventDefault();
                    try {
                        await postJson('api/app.php?action=clear_all_data', { pin: ($('cc-pin')?.value || '').trim() });
                        state.selectedPartyId = null;
                        state.selectedAccountId = null;
                        closeModal();
                        toast('All data cleared');
                        await loadBootstrap();
                    } catch (err) {
                        toast(err.message);
                    }
                });
            }
        });
        $('settings-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            const payload = Object.fromEntries(fd.entries());
            const wantBio = Boolean($('set-bio')?.checked);
            const wasBio = (s.biometric_enabled ?? '0') === '1';
            payload.biometric_enabled = wantBio;

            const doSave = async () => {
                try {
                    await postJson('api/app.php?action=save_settings_full', payload);
                    toast('Settings saved');
                    await loadBootstrap();
                } catch (err) {
                    toast(err.message);
                }
            };

            if (wantBio && !wasBio && window.AccountBookAndroid?.canUseBiometric?.()) {
                state._pendingBioConfirm = doSave;
                window.AccountBookAndroid.authenticateBiometric();
            } else {
                await doSave();
            }
        });
    }

    function openFirstRunSecurityModal() {
        const canBio = Boolean(window.AccountBookAndroid && typeof window.AccountBookAndroid.canUseBiometric === 'function' && window.AccountBookAndroid.canUseBiometric());
        openModal('Security Setup', `
            <p style="margin:0 0 12px;font-size:13px;color:var(--text-muted);">
                Change your default PIN (1234) and optionally enable Fingerprint Unlock.
            </p>
            <form id="onboard-sec-form">
                <div class="form-group"><label class="form-label">New PIN (4-12 digits, optional)</label><input type="password" id="ob-pin" class="form-control" inputmode="numeric" placeholder="Enter new PIN"></div>
                <div class="form-group"><label class="form-label">Confirm New PIN</label><input type="password" id="ob-pin2" class="form-control" inputmode="numeric" placeholder="Re-enter new PIN"></div>
                ${canBio ? `
                <div class="form-group" style="display:flex;align-items:center;gap:8px;padding:4px 0;">
                    <input type="checkbox" id="ob-bio">
                    <label for="ob-bio" style="font-size:13.5px;font-weight:700;">Enable Fingerprint Unlock</label>
                </div>` : ''}
                <div class="form-group" style="display:flex;align-items:center;gap:8px;padding:4px 0 8px;">
                    <input type="checkbox" id="ob-empty">
                    <label for="ob-empty" style="font-size:13.5px;font-weight:700;">Start with empty data (clear sample data)</label>
                </div>
                <div class="btn-grid-2">
                    <button type="submit" class="btn btn-primary btn-lg">Save &amp; Continue</button>
                    <button type="button" class="btn btn-outline btn-lg" id="ob-skip">Skip</button>
                </div>
            </form>
        `);

        $('ob-skip')?.addEventListener('click', async () => {
            await postJson('api/app.php?action=save_settings_full', { onboarding_done: true, biometric_enabled: false });
            state.settings.onboarding_done = '1';
            closeModal();
            await loadBootstrap();
        });

        // If user dismisses via X or backdrop, still mark onboarding_done so it won't repeat
        const markDoneOnDismiss = () => {
            if ((state.settings.onboarding_done ?? '0') !== '1') {
                state.settings.onboarding_done = '1';
                postJson('api/app.php?action=save_settings_full', { onboarding_done: true }).catch(() => {});
            }
        };
        $('modal-close-btn')?.addEventListener('click', markDoneOnDismiss, { once: true });
        $('modal-overlay')?.addEventListener('click', (ev) => {
            if (ev.target.id === 'modal-overlay') markDoneOnDismiss();
        }, { once: true });

        $('onboard-sec-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const p1 = ($('ob-pin')?.value || '').trim();
            const p2 = ($('ob-pin2')?.value || '').trim();
            if (p1 !== '' && p1.length < 4) {
                toast('PIN must be at least 4 digits');
                return;
            }
            if (p1 !== p2) {
                toast('PINs do not match');
                return;
            }
            const wantBio = Boolean($('ob-bio')?.checked);
            const wantEmpty = Boolean($('ob-empty')?.checked);
            const payload = { onboarding_done: true, biometric_enabled: wantBio };
            if (p1 !== '') payload.new_pin = p1;

            const finish = async () => {
                try {
                    await postJson('api/app.php?action=save_settings_full', payload);
                    if (wantEmpty) {
                        await postJson('api/app.php?action=clear_all_data', { biometric_verified: true });
                        state.selectedPartyId = null;
                        state.selectedAccountId = null;
                    }
                    closeModal();
                    toast(wantEmpty ? 'Setup saved & sample data cleared' : 'Security setup saved');
                    await loadBootstrap();
                } catch (err) {
                    toast(err.message);
                }
            };

            if (wantBio && canBio) {
                state._pendingBioConfirm = finish;
                window.AccountBookAndroid.authenticateBiometric();
            } else {
                await finish();
            }
        });
    }

    // Modals
    function openAddEntryModal(defaultType = 'mall', editEntry = null) {
        const type = editEntry ? editEntry.entry_type : defaultType;
        const partyOpts = state.parties.map((p) => `<option value="${p.id}" ${Number(p.id) === Number(editEntry?.party_id ?? state.selectedPartyId) ? 'selected' : ''}>${esc(p.name)}</option>`).join('');
        const accOpts = state.accounts.map((a) => `<option value="${a.id}" ${Number(a.id) === Number(editEntry?.account_id ?? 0) ? 'selected' : ''}>${esc(a.name)}</option>`).join('');

        openModal(editEntry ? 'Edit Entry' : 'Add Ledger Entry', `
            <form id="entry-modal-form">
                <div class="pill-bar entry-type-pills">
                    <button type="button" class="pill-choice ${type === 'mall' ? 'active' : ''}" data-etype="mall">Mall (Goods)</button>
                    <button type="button" class="pill-choice ${type === 'payment' ? 'active' : ''}" data-etype="payment">Payment Received</button>
                </div>
                <input type="hidden" name="entry_type" id="m-entry-type" value="${type}">
                <div class="form-group"><label class="form-label">Party</label><select name="party_id" class="form-control">${partyOpts}</select></div>
                <div class="form-group"><label class="form-label">Date</label><input type="date" name="entry_date" class="form-control" value="${esc(editEntry?.entry_date || state.today)}" required></div>
                <div id="m-mall-fields" class="${type === 'mall' ? '' : 'hidden'}">
                    <div class="form-group"><label class="form-label">Farm Name</label><input type="text" name="farm_name" class="form-control" value="${esc(editEntry?.farm_name || '')}" placeholder="e.g. Al-Madina Farm"></div>
                    <div class="form-group"><label class="form-label">Vehicle No</label><input type="text" name="vehicle_no" class="form-control" value="${esc(editEntry?.vehicle_no || '')}" placeholder="e.g. LEA-4521"></div>
                    <div class="btn-grid-2">
                        <div class="form-group"><label class="form-label">Weight (kg)</label><input type="number" step="0.01" name="weight_kg" id="m-wt" class="form-control" value="${esc(editEntry?.weight_kg || '')}"></div>
                        <div class="form-group"><label class="form-label">Rate</label><input type="number" step="0.01" name="rate" id="m-rt" class="form-control" value="${esc(editEntry?.rate || '')}"></div>
                    </div>
                    <div class="form-group"><label class="form-label">Total Mall Amount</label><input type="number" step="0.01" name="mall_amount" id="m-mall-amt" class="form-control" value="${esc(editEntry?.mall_amount || '')}"></div>
                </div>
                <div id="m-pay-fields" class="${type === 'payment' ? '' : 'hidden'}">
                    <div class="form-group"><label class="form-label">Receive Into Account</label><select name="account_id" class="form-control">${accOpts}</select></div>
                    <div class="form-group"><label class="form-label">Payment Amount</label><input type="number" step="0.01" name="payment_amount" class="form-control" value="${esc(editEntry?.payment_amount || '')}"></div>
                </div>
                <div class="form-group"><label class="form-label">Notes</label><input type="text" name="notes" class="form-control" value="${esc(editEntry?.notes || '')}" placeholder="Optional remarks"></div>
                <button type="submit" class="btn btn-primary btn-lg">${editEntry ? 'Update Entry' : 'Save Entry'}</button>
            </form>
        `);

        const calc = () => {
            const w = parseFloat($('m-wt').value || 0);
            const r = parseFloat($('m-rt').value || 0);
            if (w > 0 && r > 0) $('m-mall-amt').value = (w * r).toFixed(2).replace(/\.00$/, '');
        };
        $('m-wt')?.addEventListener('input', calc);
        $('m-rt')?.addEventListener('input', calc);

        document.querySelectorAll('.entry-type-pills .pill-choice[data-etype]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const t = btn.dataset.etype;
                $('m-entry-type').value = t;
                document.querySelectorAll('.entry-type-pills .pill-choice').forEach((b) => b.classList.toggle('active', b === btn));
                $('m-mall-fields').classList.toggle('hidden', t !== 'mall');
                $('m-pay-fields').classList.toggle('hidden', t !== 'payment');
            });
        });

        $('entry-modal-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            const payload = Object.fromEntries(fd.entries());
            payload.biometric_enabled = Boolean($('set-bio')?.checked);
            payload.action = editEntry ? 'update_entry' : 'add_entry';
            if (editEntry) payload.id = editEntry.id;
            try {
                await postJson('api/entries.php', payload);
                closeModal();
                toast(editEntry ? 'Entry updated' : 'Entry saved');
                await loadBootstrap();
            } catch (err) {
                toast(err.message);
            }
        });
    }

    function openEntryDetailModal(entry) {
        const isMall = entry.entry_type === 'mall';
        const bodyHtml = isMall ? `
            <div class="tp-row"><strong>Bill #:</strong><span>${esc(entry.bill_no || '-')}</span></div>
            <div class="tp-row"><strong>Date:</strong><span>${fmtDate(entry.entry_date)}</span></div>
            <div class="tp-row"><strong>Farm:</strong><span>${esc(entry.farm_name || '-')}</span></div>
            <div class="tp-row"><strong>Vehicle:</strong><span>${esc(entry.vehicle_no || '-')}</span></div>
            <div class="tp-row"><strong>Weight x Rate:</strong><span>${entry.weight_kg} kg x ${entry.rate}</span></div>
            <div class="tp-sep"></div>
            <div class="tp-row tp-total"><span>Total:</span><span>${money(entry.mall_amount)}</span></div>
        ` : `
            <div class="tp-row"><strong>Voucher:</strong><span>Payment Received</span></div>
            <div class="tp-row"><strong>Date:</strong><span>${fmtDate(entry.entry_date)}</span></div>
            <div class="tp-row"><strong>Method:</strong><span>${esc(entry.payment_method || 'Cash')}</span></div>
            <div class="tp-sep"></div>
            <div class="tp-row tp-total"><span>Amount:</span><span>${money(entry.payment_amount)}</span></div>
        `;

        const fullHtml = `<div class="thermal-paper">${buildShopHeaderHtml()}${bodyHtml}</div>`;
        const fname = isMall ? `Bill_${entry.bill_no || entry.id}` : `Receipt_${entry.id}`;

        openModal(isMall ? `Bill ${entry.bill_no || ''}` : 'Payment Receipt', `
            ${fullHtml}
            ${isMall ? `
            <div class="btn-grid-2">
                <button type="button" class="btn btn-gold" id="ed-a4-single">Single Bill (A4/A5)</button>
                <button type="button" class="btn btn-gold" id="ed-a4-day">Full Day (A4/A5)</button>
            </div>` : ''}
            <div class="btn-grid-2">
                <button type="button" class="btn btn-primary" id="ed-dl-pdf">Download PDF</button>
                <button type="button" class="btn btn-soft" id="ed-share-pdf">Share PDF</button>
                <button type="button" class="btn btn-soft" id="ed-share-img">Share Image</button>
                <button type="button" class="btn btn-outline" id="ed-print">Print</button>
            </div>
            <div class="btn-grid-2">
                <button type="button" class="btn btn-soft" id="ed-edit">Edit</button>
                <button type="button" class="btn btn-danger" id="ed-del">Delete</button>
            </div>
        `);
        $('ed-a4-single')?.addEventListener('click', () => {
            window.location.href = `bill.php?id=${entry.id}&mode=single`;
        });
        $('ed-a4-day')?.addEventListener('click', () => {
            window.location.href = `bill.php?id=${entry.id}&mode=day`;
        });
        $('ed-dl-pdf')?.addEventListener('click', () => runNativeExport(fullHtml, fname, 'downloadPdf'));
        $('ed-share-pdf')?.addEventListener('click', () => runNativeExport(fullHtml, fname, 'sharePdf'));
        $('ed-share-img')?.addEventListener('click', () => runNativeExport(fullHtml, fname, 'shareImage'));
        $('ed-print')?.addEventListener('click', () => {
            $('print-area').innerHTML = fullHtml;
            window.print();
        });
        $('ed-edit')?.addEventListener('click', () => {
            openAddEntryModal(entry.entry_type, entry);
        });
        $('ed-del')?.addEventListener('click', async () => {
            if (!confirm('Delete this entry?')) return;
            try {
                await postJson('api/entries.php', { action: 'delete_entry', id: entry.id });
                closeModal();
                toast('Entry deleted');
                await loadBootstrap();
            } catch (err) {
                toast(err.message);
            }
        });
    }

    function openPartyModal(party = null) {
        openModal(party ? 'Edit Party' : 'New Party', `
            <form id="party-modal-form">
                <div class="form-group"><label class="form-label">Party Name</label><input type="text" name="name" class="form-control" value="${esc(party?.name || '')}" required></div>
                <div class="form-group"><label class="form-label">Phone</label><input type="tel" name="phone" class="form-control" value="${esc(party?.phone || '')}"></div>
                <div class="form-group"><label class="form-label">Address</label><input type="text" name="address" class="form-control" value="${esc(party?.address || '')}"></div>
                <div class="form-group"><label class="form-label">Opening Balance</label><input type="number" step="0.01" name="opening_balance" class="form-control" value="${esc(party?.opening_balance ?? 0)}"></div>
                <button type="submit" class="btn btn-primary btn-lg">${party ? 'Update Party' : 'Create Party'}</button>
            </form>
        `);
        $('party-modal-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const payload = Object.fromEntries(new FormData(e.target).entries());
            payload.action = party ? 'update_party' : 'add_party';
            if (party) payload.party_id = party.id;
            try {
                const res = await postJson('api/entries.php', payload);
                if (res.party_id) state.selectedPartyId = Number(res.party_id);
                closeModal();
                toast(party ? 'Party updated' : 'Party created');
                await loadBootstrap();
            } catch (err) {
                toast(err.message);
            }
        });
    }

    function openAccountModal(acc = null) {
        openModal(acc ? 'Edit Account' : 'New Account', `
            <form id="acc-modal-form">
                <div class="form-group"><label class="form-label">Account Name</label><input type="text" name="name" class="form-control" value="${esc(acc?.name || '')}" required></div>
                <div class="form-group"><label class="form-label">Type</label><select name="account_type" class="form-control"><option value="bank" ${acc?.account_type === 'bank' ? 'selected' : ''}>Bank</option><option value="cash" ${acc?.account_type === 'cash' ? 'selected' : ''}>Cash</option></select></div>
                <div class="form-group"><label class="form-label">Account Number</label><input type="text" name="account_number" class="form-control" value="${esc(acc?.account_number || '')}"></div>
                <div class="form-group"><label class="form-label">Opening Balance</label><input type="number" step="0.01" name="opening_balance" class="form-control" value="${esc(acc?.opening_balance ?? 0)}"></div>
                <button type="submit" class="btn btn-primary btn-lg">${acc ? 'Update Account' : 'Create Account'}</button>
            </form>
        `);
        $('acc-modal-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const payload = Object.fromEntries(new FormData(e.target).entries());
            payload.action = acc ? 'update_account' : 'add_account';
            if (acc) payload.account_id = acc.id;
            try {
                await postJson('api/entries.php', payload);
                closeModal();
                toast(acc ? 'Account updated' : 'Account created');
                await loadBootstrap();
            } catch (err) {
                toast(err.message);
            }
        });
    }

    function openAccountTxModal(accountId, txType) {
        openModal(txType === 'in' ? 'Money In (Deposit)' : 'Money Out (Expense)', `
            <form id="acc-tx-form">
                <input type="hidden" name="account_id" value="${accountId}">
                <input type="hidden" name="tx_type" value="${txType}">
                <div class="form-group"><label class="form-label">Date</label><input type="date" name="tx_date" class="form-control" value="${esc(state.today)}" required></div>
                <div class="form-group"><label class="form-label">Amount</label><input type="number" step="0.01" name="amount" class="form-control" required></div>
                <div class="form-group"><label class="form-label">Description</label><input type="text" name="description" class="form-control" placeholder="e.g. Fuel / Deposit"></div>
                <div class="form-group"><label class="form-label">Reference</label><input type="text" name="reference" class="form-control" placeholder="Optional"></div>
                <button type="submit" class="btn btn-primary btn-lg">Save Transaction</button>
            </form>
        `);
        $('acc-tx-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const payload = Object.fromEntries(new FormData(e.target).entries());
            payload.action = 'add_account_tx';
            try {
                await postJson('api/entries.php', payload);
                closeModal();
                toast('Transaction saved');
                await loadBootstrap();
            } catch (err) {
                toast(err.message);
            }
        });
    }

    // Pull to Refresh
    function initPullToRefresh() {
        const shell = document.querySelector('.app-shell');
        const ptr = $('ptr-indicator');
        const ptrText = $('ptr-text');
        if (!shell || !ptr) return;

        let startY = 0;
        let pulling = false;

        shell.addEventListener('touchstart', (e) => {
            if (window.scrollY <= 2 && $('modal-overlay').classList.contains('hidden') && $('pin-lock-screen').classList.contains('hidden')) {
                startY = e.touches[0].clientY;
                pulling = true;
            }
        }, { passive: true });

        shell.addEventListener('touchmove', (e) => {
            if (!pulling) return;
            const dy = e.touches[0].clientY - startY;
            if (dy > 8 && window.scrollY <= 2) {
                const h = Math.min(54, dy * 0.45);
                ptr.classList.add('ptr-pulling');
                ptr.style.height = h + 'px';
                ptr.style.opacity = String(Math.min(1, h / 40));
                const ready = dy > 66;
                ptr.classList.toggle('ptr-ready', ready);
                if (ptrText) ptrText.textContent = ready ? 'Release to refresh' : 'Pull to refresh';
            }
        }, { passive: true });

        shell.addEventListener('touchend', async () => {
            if (!pulling) return;
            pulling = false;
            ptr.classList.remove('ptr-pulling');
            if (ptr.classList.contains('ptr-ready')) {
                ptr.classList.remove('ptr-ready');
                ptr.classList.add('ptr-refreshing');
                if (ptrText) ptrText.textContent = 'Refreshing...';
                try { await loadBootstrap(); } finally {
                    ptr.classList.remove('ptr-refreshing');
                    ptr.style.height = '0';
                    ptr.style.opacity = '0';
                }
            } else {
                ptr.style.height = '0';
                ptr.style.opacity = '0';
            }
        });
    }

    // Boot
    document.addEventListener('DOMContentLoaded', () => {
        initPinPad();
        initPullToRefresh();

        document.querySelectorAll('#bottom-nav .nav-tab').forEach((btn) => {
            btn.addEventListener('click', () => setRoute(btn.dataset.tab, null));
        });
        $('top-back-btn')?.addEventListener('click', () => setRoute(state.tab, null));

        let lastBackMs = 0;
        window.handleAndroidBack = () => {
            const ov = $('modal-overlay');
            if (ov && !ov.classList.contains('hidden')) {
                closeModal();
                return true;
            }
            if (state.subview) {
                setRoute(state.tab, null);
                return true;
            }
            if (state.tab !== 'home') {
                setRoute('home', null);
                return true;
            }
            const now = Date.now();
            if (now - lastBackMs > 2000) {
                lastBackMs = now;
                toast('Press Back again to exit');
                return true;
            }
            return false;
        };
        $('top-lock-btn')?.addEventListener('click', async () => {
            await postJson('api/app.php?action=lock_app', {});
            await loadBootstrap();
        });
        $('modal-close-btn')?.addEventListener('click', closeModal);
        $('modal-overlay')?.addEventListener('click', (e) => {
            if (e.target.id === 'modal-overlay') closeModal();
        });

        loadBootstrap().catch((err) => {
            $('splash-loader').classList.add('fade-out');
            toast(err.message || 'Failed to load');
        });
    });
})();
