<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
$settings = get_settings($pdo);
$appName = $settings['company_name'] ?: 'AccountBook';
$appTagline = $settings['company_tagline'] ?: 'Poultry & Goods Ledger Management';
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="theme-color" content="#134632">
    <title><?= e($appName) ?></title>
    <link rel="stylesheet" href="assets/vendor/fonts/fonts.css">
    <link rel="stylesheet" href="assets/css/app.css">
    <link rel="stylesheet" href="assets/css/rtl.css">
</head>
<body>

    <!-- Branded Splash Loader -->
    <div id="splash-loader">
        <div class="splash-logo-ring">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#F5B82E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/>
                <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
                <line x1="9" y1="8" x2="16" y2="8"/>
                <line x1="9" y1="12" x2="16" y2="12"/>
            </svg>
        </div>
        <h1 class="splash-title" id="splash-app-name"><?= e($appName) ?></h1>
        <p class="splash-sub" id="splash-app-sub"><?= e($appTagline) ?></p>
        <div class="splash-bar"><div class="splash-bar-fill"></div></div>
    </div>

    <!-- PIN Lock Screen (Single Built-in Keypad) -->
    <div id="pin-lock-screen" class="hidden">
        <div class="pin-box">
            <div class="pin-logo">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#F5B82E" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/>
                    <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
                    <line x1="9" y1="8" x2="16" y2="8"/>
                    <line x1="9" y1="12" x2="16" y2="12"/>
                </svg>
            </div>
            <h2 class="pin-title" id="pin-app-title"><?= e($appName) ?></h2>
            <p class="pin-sub">Enter PIN to unlock</p>
            <div class="pin-dots" id="pin-dots"></div>
            <div class="pin-error-msg" id="pin-error-msg"></div>
            <div class="pin-keypad">
                <button type="button" class="pin-key" data-digit="1">1</button>
                <button type="button" class="pin-key" data-digit="2">2</button>
                <button type="button" class="pin-key" data-digit="3">3</button>
                <button type="button" class="pin-key" data-digit="4">4</button>
                <button type="button" class="pin-key" data-digit="5">5</button>
                <button type="button" class="pin-key" data-digit="6">6</button>
                <button type="button" class="pin-key" data-digit="7">7</button>
                <button type="button" class="pin-key" data-digit="8">8</button>
                <button type="button" class="pin-key" data-digit="9">9</button>
                <button type="button" class="pin-key pin-key-action" id="pin-clear-btn">CLR</button>
                <button type="button" class="pin-key" data-digit="0">0</button>
                <button type="button" class="pin-key pin-key-action" id="pin-back-btn">&#9003;</button>
            </div>
            <button type="button" class="btn btn-gold btn-lg" id="pin-unlock-btn">Unlock</button>
            <button type="button" class="btn btn-soft btn-lg hidden" id="pin-biometric-btn" style="margin-top: 8px;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 0 0 8 11a4 4 0 1 1 8 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0 0 15.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 0 0 8 4.07M3 15.364c.64-1.319 1-2.8 1-4.364 0-1.457.39-2.823 1.07-4"/></svg>
                Unlock with Fingerprint
            </button>
        </div>
    </div>

    <!-- Mobile-First App Shell -->
    <div class="app-shell">
        <header id="top-bar">
            <button type="button" id="top-back-btn" class="top-icon-btn hidden" aria-label="Back">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg>
            </button>
            <div id="top-home-badge" class="top-home-badge">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="#F5B82E" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/>
                    <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
                    <line x1="9" y1="8" x2="16" y2="8"/>
                    <line x1="9" y1="12" x2="16" y2="12"/>
                </svg>
            </div>
            <div id="top-title"><?= e($appName) ?></div>
            <button type="button" id="top-lock-btn" class="top-icon-btn" aria-label="Lock App" title="Lock App">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                </svg>
            </button>
        </header>

        <div id="top-progress-bar" class="hidden"><div class="tpb-fill"></div></div>
        <div id="ptr-indicator" aria-hidden="true">
            <span class="ptr-spinner">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14"/><path d="M19 12l-7 7-7-7"/></svg>
            </span>
            <span id="ptr-text">Pull to refresh</span>
        </div>

        <main id="app-view"></main>

        <nav id="bottom-nav">
            <button type="button" class="nav-tab active" data-tab="home">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                <span>Home</span>
            </button>
            <button type="button" class="nav-tab" data-tab="ledger">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                <span>Ledger</span>
            </button>
            <button type="button" class="nav-tab" data-tab="add">
                <div class="nav-wallet-pill">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                </div>
                <span>Add Entry</span>
            </button>
            <button type="button" class="nav-tab" data-tab="accounts">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                <span>Accounts</span>
            </button>
            <button type="button" class="nav-tab" data-tab="more">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/></svg>
                <span>More</span>
            </button>
        </nav>
    </div>

    <!-- Bottom Sheet Modal -->
    <div id="modal-overlay" class="hidden">
        <div id="modal-sheet" class="modal-sheet">
            <div class="modal-head">
                <h3 class="modal-title" id="modal-title">Details</h3>
                <button type="button" class="modal-close" id="modal-close-btn">&times;</button>
            </div>
            <div class="modal-body" id="modal-body"></div>
        </div>
    </div>

    <!-- Toast & Print Area -->
    <div id="toast" class="hidden"></div>
    <div id="print-area"></div>

    <script src="assets/js/mobile_app.js"></script>
</body>
</html>
