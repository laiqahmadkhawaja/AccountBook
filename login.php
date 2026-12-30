<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
$settings = get_settings($pdo);
start_app_session();

$next = $_GET['next'] ?? $_POST['next'] ?? 'index.php';
// Prevent open redirect outside local path
if (!is_string($next) || $next === '' || preg_match('#^https?://#i', $next) || str_starts_with($next, '//')) {
    $next = 'index.php';
}

if (is_unlocked($pdo)) {
    header('Location: ' . $next);
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pin = trim((string) ($_POST['pin'] ?? ''));
    if ($pin === '') {
        $error = 'Please enter your PIN.';
    } elseif (verify_app_pin($pdo, $pin)) {
        session_regenerate_id(true);
        $_SESSION['ab_unlocked'] = true;
        header('Location: ' . $next);
        exit;
    } else {
        $error = 'Incorrect PIN. Please try again.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Unlock — <?= e($settings['company_name']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body {
            min-height: 100vh;
            display: grid;
            place-items: center;
            background: linear-gradient(135deg, #0f172a 0%, #115e59 100%);
            padding: 1rem;
        }
        .pin-card {
            width: 100%;
            max-width: 380px;
            background: #fff;
            border-radius: 16px;
            padding: 2rem 1.75rem;
            box-shadow: 0 24px 48px rgba(0, 0, 0, 0.28);
            text-align: center;
        }
        .pin-logo {
            width: 56px;
            height: 56px;
            margin: 0 auto 0.9rem;
            border-radius: 14px;
            background: linear-gradient(135deg, #14b8a6, #0f766e);
            color: #fff;
            display: grid;
            place-items: center;
            font-size: 1.35rem;
            font-weight: 800;
        }
        .pin-title {
            margin: 0 0 0.2rem;
            font-size: 1.25rem;
            font-weight: 800;
            color: #0f172a;
        }
        .pin-sub {
            margin: 0 0 1.25rem;
            font-size: 0.85rem;
            color: #64748b;
        }
        .pin-input {
            width: 100%;
            text-align: center;
            font-size: 1.65rem;
            letter-spacing: 0.5rem;
            font-weight: 700;
            padding: 0.65rem 1rem;
            border: 2px solid #cbd5e1;
            border-radius: 10px;
            margin-bottom: 0.9rem;
            outline: none;
        }
        .pin-input:focus {
            border-color: #0f766e;
            box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.16);
        }
        .pin-error {
            background: #fee2e2;
            color: #b91c1c;
            padding: 0.55rem 0.8rem;
            border-radius: 8px;
            font-size: 0.84rem;
            font-weight: 600;
            margin-bottom: 0.9rem;
        }
        .keypad {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 0.55rem;
            margin-bottom: 1rem;
        }
        .key-btn {
            padding: 0.78rem;
            font-size: 1.15rem;
            font-weight: 700;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            color: #0f172a;
            cursor: pointer;
            transition: background 0.12s ease;
        }
        .key-btn:hover {
            background: #e2e8f0;
        }
        .key-btn.key-action {
            font-size: 0.9rem;
            color: #475569;
        }
        .pin-hint {
            margin-top: 0.9rem;
            font-size: 0.76rem;
            color: #94a3b8;
        }
    </style>
</head>
<body>

<div class="pin-card">
    <div class="pin-logo">AB</div>
    <h1 class="pin-title"><?= e($settings['company_name']) ?></h1>
    <p class="pin-sub">Enter PIN to access your AccountBook</p>

    <?php if ($error !== ''): ?>
        <div class="pin-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" id="pinForm">
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <input
            type="password"
            id="pinInput"
            name="pin"
            class="pin-input"
            inputmode="none"
            autocomplete="off"
            placeholder="••••"
            maxlength="12"
            required
        >

        <div class="keypad">
            <button type="button" class="key-btn" data-key="1">1</button>
            <button type="button" class="key-btn" data-key="2">2</button>
            <button type="button" class="key-btn" data-key="3">3</button>
            <button type="button" class="key-btn" data-key="4">4</button>
            <button type="button" class="key-btn" data-key="5">5</button>
            <button type="button" class="key-btn" data-key="6">6</button>
            <button type="button" class="key-btn" data-key="7">7</button>
            <button type="button" class="key-btn" data-key="8">8</button>
            <button type="button" class="key-btn" data-key="9">9</button>
            <button type="button" class="key-btn key-action" id="btnClear">Clear</button>
            <button type="button" class="key-btn" data-key="0">0</button>
            <button type="button" class="key-btn key-action" id="btnBack">&larr;</button>
        </div>

        <button type="submit" class="btn btn-primary" style="width: 100%; padding: 0.72rem; font-size: 1rem;">
            Unlock AccountBook
        </button>
    </form>

    <div class="pin-hint">PIN can be changed anytime in Settings.</div>
</div>

<script>
(function () {
    const input = document.getElementById('pinInput');
    const isTouch = 'ontouchstart' in window || navigator.maxTouchPoints > 0;
    if (isTouch && input) {
        input.addEventListener('focus', () => input.blur());
    }
    document.querySelectorAll('.key-btn[data-key]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (input.value.length < 12) {
                input.value += btn.dataset.key;
            }
            if (!isTouch) input.focus();
        });
    });
    document.getElementById('btnClear')?.addEventListener('click', () => {
        input.value = '';
        if (!isTouch) input.focus();
    });
    document.getElementById('btnBack')?.addEventListener('click', () => {
        input.value = input.value.slice(0, -1);
        if (!isTouch) input.focus();
    });
})();
</script>
</body>
</html>
