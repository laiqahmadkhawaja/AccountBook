<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
require_pin_auth($pdo);

$showHybridDb = is_feature_visible($pdo, 'hybrid_db_settings');

$saved = false;
$pinMsg = '';
$pinErr = '';
$dbMsg = '';
$dbErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formType = $_POST['form_type'] ?? 'company';

    if ($formType === 'company') {
        $allowed = ['company_name', 'company_tagline', 'company_phone', 'company_address', 'currency_symbol', 'print_paper_size'];
        foreach ($allowed as $key) {
            $val = trim((string) ($_POST[$key] ?? ''));
            if ($key === 'print_paper_size' && !in_array($val, ['A4', 'A5', 'THERMAL'], true)) {
                $val = 'A4';
            }
            upsert_setting($pdo, $key, $val);
        }
        $saved = true;
    } elseif ($formType === 'pin') {
        $pinEnabled = isset($_POST['pin_enabled']) ? '1' : '0';
        $newPin = trim((string) ($_POST['new_pin'] ?? ''));
        $confirmPin = trim((string) ($_POST['confirm_pin'] ?? ''));

        upsert_setting($pdo, 'pin_enabled', $pinEnabled);

        if ($newPin !== '') {
            if (strlen($newPin) < 4) {
                $pinErr = 'PIN must be at least 4 digits/characters.';
            } elseif ($newPin !== $confirmPin) {
                $pinErr = 'New PIN and Confirm PIN do not match.';
            } else {
                upsert_setting($pdo, 'app_pin_hash', password_hash($newPin, PASSWORD_DEFAULT));
                $pinMsg = 'PIN updated successfully!';
            }
        } else {
            $pinMsg = 'PIN protection settings saved!';
        }
    } elseif ($showHybridDb && $formType === 'db_config') {
        $newCfg = [
            'mode' => in_array($_POST['mode'] ?? 'auto', ['auto', 'mysql', 'sqlite'], true) ? $_POST['mode'] : 'auto',
            'mysql_host' => trim((string) ($_POST['mysql_host'] ?? '127.0.0.1')),
            'mysql_port' => (int) ($_POST['mysql_port'] ?? 3306),
            'mysql_db' => trim((string) ($_POST['mysql_db'] ?? 'accountbook')),
            'mysql_user' => trim((string) ($_POST['mysql_user'] ?? 'root')),
            'mysql_pass' => (string) ($_POST['mysql_pass'] ?? ''),
        ];
        try {
            if ($newCfg['mode'] === 'mysql') {
                init_mysql_pdo($newCfg, true);
            }
            save_db_config($newCfg);
            $dbMsg = 'Database configuration saved! Active mode: ' . strtoupper($newCfg['mode']);
        } catch (Throwable $e) {
            $dbErr = 'MySQL connection failed: ' . $e->getMessage();
        }
    } elseif ($showHybridDb && $formType === 'sync_db') {
        $direction = $_POST['direction'] ?? '';
        $cfg = get_db_config();
        try {
            $sqlitePdo = init_sqlite_pdo(false);
            $mysqlPdo = init_mysql_pdo($cfg, false);
            if ($direction === 'sqlite_to_mysql') {
                $counts = sync_databases($sqlitePdo, $mysqlPdo);
                $dbMsg = "Synced SQLite → MySQL ({$counts['parties']} parties, {$counts['ledger_entries']} ledger entries, {$counts['accounts']} accounts).";
            } elseif ($direction === 'mysql_to_sqlite') {
                $counts = sync_databases($mysqlPdo, $sqlitePdo);
                $dbMsg = "Synced MySQL → SQLite ({$counts['parties']} parties, {$counts['ledger_entries']} ledger entries, {$counts['accounts']} accounts).";
            }
        } catch (Throwable $e) {
            $dbErr = 'Sync failed: ' . $e->getMessage();
        }
    }
}

$settings = get_settings($pdo);
$pinEnabled = is_pin_enabled($pdo);
$dbConfig = $showHybridDb ? get_db_config() : [];
$activeDriver = $showHybridDb ? strtoupper(get_active_db_driver($pdo)) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Business Settings — AccountBook</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="topbar">
    <div class="brand">
        <div class="brand-icon">AB</div>
        <div>
            <div class="brand-title"><?= e($settings['company_name']) ?></div>
            <div class="brand-sub">Business, Bill Header &amp; PIN Settings</div>
        </div>
    </div>
    <div class="topbar-controls">
        <a href="index.php" class="btn btn-secondary">&larr; Back to Ledger</a>
        <a href="logout.php" class="btn btn-danger-soft">Lock</a>
    </div>
</header>

<main class="container" style="max-width: 720px;">
    <?php if ($saved): ?>
        <div style="background: var(--success-soft); color: var(--success); padding: 0.85rem 1rem; border-radius: 10px; margin-bottom: 1rem; font-weight: 600;">
            Company settings saved successfully!
        </div>
    <?php endif; ?>

    <?php if ($pinMsg !== ''): ?>
        <div style="background: var(--success-soft); color: var(--success); padding: 0.85rem 1rem; border-radius: 10px; margin-bottom: 1rem; font-weight: 600;">
            <?= e($pinMsg) ?>
        </div>
    <?php endif; ?>

    <?php if ($pinErr !== ''): ?>
        <div style="background: var(--danger-soft); color: var(--danger); padding: 0.85rem 1rem; border-radius: 10px; margin-bottom: 1rem; font-weight: 600;">
            <?= e($pinErr) ?>
        </div>
    <?php endif; ?>

    <?php if ($showHybridDb && $dbMsg !== ''): ?>
        <div style="background: var(--success-soft); color: var(--success); padding: 0.85rem 1rem; border-radius: 10px; margin-bottom: 1rem; font-weight: 600;">
            <?= e($dbMsg) ?>
        </div>
    <?php endif; ?>

    <?php if ($showHybridDb && $dbErr !== ''): ?>
        <div style="background: var(--danger-soft); color: var(--danger); padding: 0.85rem 1rem; border-radius: 10px; margin-bottom: 1rem; font-weight: 600;">
            <?= e($dbErr) ?>
        </div>
    <?php endif; ?>

    <?php if ($showHybridDb): ?>
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Hybrid Database (MySQL + SQLite)</h2>
            <span class="badge badge-payment">Active Engine: <?= e($activeDriver) ?></span>
        </div>
        <div class="card-body">
            <form method="POST" style="display: flex; flex-direction: column; gap: 1rem;">
                <input type="hidden" name="form_type" value="db_config">
                <div class="form-group">
                    <label for="db_mode">Database Mode</label>
                    <select id="db_mode" name="mode" class="form-control">
                        <option value="auto" <?= $dbConfig['mode'] === 'auto' ? 'selected' : '' ?>>Hybrid Auto (Use MySQL if online, fallback to SQLite)</option>
                        <option value="mysql" <?= $dbConfig['mode'] === 'mysql' ? 'selected' : '' ?>>MySQL / MariaDB Only</option>
                        <option value="sqlite" <?= $dbConfig['mode'] === 'sqlite' ? 'selected' : '' ?>>SQLite Only (Local File)</option>
                    </select>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="mysql_host">MySQL Host</label>
                        <input type="text" id="mysql_host" name="mysql_host" class="form-control" value="<?= e($dbConfig['mysql_host']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="mysql_port">Port</label>
                        <input type="number" id="mysql_port" name="mysql_port" class="form-control" value="<?= (int) $dbConfig['mysql_port'] ?>">
                    </div>
                    <div class="form-group">
                        <label for="mysql_db">Database Name</label>
                        <input type="text" id="mysql_db" name="mysql_db" class="form-control" value="<?= e($dbConfig['mysql_db']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="mysql_user">Username</label>
                        <input type="text" id="mysql_user" name="mysql_user" class="form-control" value="<?= e($dbConfig['mysql_user']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="mysql_pass">Password</label>
                        <input type="password" id="mysql_pass" name="mysql_pass" class="form-control" value="<?= e($dbConfig['mysql_pass']) ?>">
                    </div>
                </div>

                <div>
                    <button type="submit" class="btn btn-primary">Save Database Settings</button>
                </div>
            </form>

            <hr style="border: none; border-top: 1px solid var(--border); margin: 1.25rem 0;">

            <div style="display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: center;">
                <span style="font-size: 0.85rem; font-weight: 600; color: var(--text-muted);">Data Sync:</span>
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="form_type" value="sync_db">
                    <input type="hidden" name="direction" value="sqlite_to_mysql">
                    <button type="submit" class="btn btn-outline btn-sm" onclick="return confirm('Overwrite MySQL data with SQLite data?')">
                        Sync SQLite &rarr; MySQL
                    </button>
                </form>
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="form_type" value="sync_db">
                    <input type="hidden" name="direction" value="mysql_to_sqlite">
                    <button type="submit" class="btn btn-outline btn-sm" onclick="return confirm('Overwrite SQLite data with MySQL data?')">
                        Sync MySQL &rarr; SQLite
                    </button>
                </form>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Company / Bill Profile</h2>
        </div>
        <div class="card-body">
            <form method="POST" style="display: flex; flex-direction: column; gap: 1rem;">
                <input type="hidden" name="form_type" value="company">
                <div class="form-group">
                    <label for="company_name">Business / Company Name</label>
                    <input type="text" id="company_name" name="company_name" class="form-control" value="<?= e($settings['company_name']) ?>" required>
                </div>
                <div class="form-group">
                    <label for="company_tagline">Tagline / Subtitle</label>
                    <input type="text" id="company_tagline" name="company_tagline" class="form-control" value="<?= e($settings['company_tagline']) ?>">
                </div>
                <div class="form-group">
                    <label for="company_phone">Phone Number</label>
                    <input type="text" id="company_phone" name="company_phone" class="form-control" value="<?= e($settings['company_phone']) ?>">
                </div>
                <div class="form-group">
                    <label for="company_address">Address</label>
                    <input type="text" id="company_address" name="company_address" class="form-control" value="<?= e($settings['company_address']) ?>">
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label for="currency_symbol">Currency Symbol</label>
                        <input type="text" id="currency_symbol" name="currency_symbol" class="form-control" value="<?= e($settings['currency_symbol']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="print_paper_size">Default Print Paper Size (Bills &amp; Sheets)</label>
                        <select id="print_paper_size" name="print_paper_size" class="form-control">
                            <option value="A4" <?= ($settings['print_paper_size'] ?? 'A4') === 'A4' ? 'selected' : '' ?>>A4 (Full Page — 210 &times; 297 mm)</option>
                            <option value="A5" <?= ($settings['print_paper_size'] ?? 'A4') === 'A5' ? 'selected' : '' ?>>A5 (Half Page — 148 &times; 210 mm)</option>
                            <option value="THERMAL" <?= ($settings['print_paper_size'] ?? 'A4') === 'THERMAL' ? 'selected' : '' ?>>Thermal (80mm POS Receipt)</option>
                        </select>
                    </div>
                </div>
                <div>
                    <button type="submit" class="btn btn-primary">Save Company Settings</button>
                </div>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">PIN Protection (Security)</h2>
        </div>
        <div class="card-body">
            <form method="POST" style="display: flex; flex-direction: column; gap: 1rem;">
                <input type="hidden" name="form_type" value="pin">
                <label style="display: flex; align-items: center; gap: 0.6rem; font-weight: 600; cursor: pointer;">
                    <input type="checkbox" name="pin_enabled" value="1" <?= $pinEnabled ? 'checked' : '' ?> style="width: 18px; height: 18px;">
                    Enable PIN Lock Screen (Require PIN on open)
                </label>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="new_pin">New PIN (leave blank to keep current)</label>
                        <input type="password" id="new_pin" name="new_pin" class="form-control" inputmode="numeric" placeholder="e.g. 4321" maxlength="12">
                    </div>
                    <div class="form-group">
                        <label for="confirm_pin">Confirm New PIN</label>
                        <input type="password" id="confirm_pin" name="confirm_pin" class="form-control" inputmode="numeric" placeholder="Repeat PIN" maxlength="12">
                    </div>
                </div>

                <div>
                    <button type="submit" class="btn btn-primary">Save PIN Settings</button>
                </div>
            </form>
        </div>
    </section>
</main>
</body>
</html>
