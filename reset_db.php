<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
require_pin_auth($pdo);

function empty_database_pdo(PDO $target, string $scope, bool $resetOpening): void
{
    $driver = get_active_db_driver($target);

    if ($driver === 'mysql') {
        $target->exec('SET FOREIGN_KEY_CHECKS = 0');
    } else {
        $target->exec('PRAGMA foreign_keys = OFF');
    }

    try {
        if ($scope === 'transactions_only') {
            $tables = ['account_transactions', 'ledger_entries'];
            foreach ($tables as $t) {
                $target->exec("DELETE FROM {$t}");
            }
            if ($resetOpening) {
                $target->exec('UPDATE parties SET opening_balance = 0');
                $target->exec('UPDATE accounts SET opening_balance = 0');
            }
        } else {
            // full_empty: clear all parties, entries, accounts, and transactions
            $tables = ['account_transactions', 'ledger_entries', 'accounts', 'parties'];
            foreach ($tables as $t) {
                $target->exec("DELETE FROM {$t}");
            }
        }

        // Reset auto-increment counters
        foreach ($tables as $t) {
            if ($driver === 'mysql') {
                $target->exec("ALTER TABLE {$t} AUTO_INCREMENT = 1");
            } else {
                $stmt = $target->prepare('DELETE FROM sqlite_sequence WHERE name = :n');
                $stmt->execute([':n' => $t]);
            }
        }

        // Mark initial_seed_done = 1 so sample Excel data does not auto-reseed
        upsert_setting($target, 'initial_seed_done', '1');
    } finally {
        if ($driver === 'mysql') {
            $target->exec('SET FOREIGN_KEY_CHECKS = 1');
        } else {
            $target->exec('PRAGMA foreign_keys = ON');
        }
    }
}

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $confirmText = strtoupper(trim((string) ($_POST['confirm_text'] ?? '')));
    $scope = ($_POST['scope'] ?? 'full_empty') === 'transactions_only' ? 'transactions_only' : 'full_empty';
    $targetMode = $_POST['target_db'] ?? 'both';
    $resetOpening = isset($_POST['reset_opening']);

    if ($confirmText !== 'EMPTY') {
        $err = 'Please type EMPTY in the confirmation box to proceed.';
    } else {
        $cfg = get_db_config();
        $done = [];

        try {
            $availDrivers = PDO::getAvailableDrivers();

            if (($targetMode === 'sqlite' || $targetMode === 'both')) {
                if (in_array('sqlite', $availDrivers, true)) {
                    try {
                        $sq = init_sqlite_pdo(false);
                        empty_database_pdo($sq, $scope, $resetOpening);
                        $done[] = 'SQLite';
                    } catch (Throwable $se) {
                        if ($targetMode === 'sqlite') {
                            throw $se;
                        }
                    }
                } elseif ($targetMode === 'sqlite') {
                    throw new RuntimeException('SQLite PDO driver is not installed on this server.');
                }
            }

            if ($targetMode === 'mysql' || $targetMode === 'both') {
                if (in_array('mysql', $availDrivers, true)) {
                    try {
                        $my = init_mysql_pdo($cfg, false);
                        empty_database_pdo($my, $scope, $resetOpening);
                        $done[] = 'MySQL';
                    } catch (Throwable $me) {
                        if ($targetMode === 'mysql') {
                            throw $me;
                        }
                    }
                } elseif ($targetMode === 'mysql') {
                    throw new RuntimeException('MySQL PDO driver is not installed on this server.');
                }
            }

            if (empty($done)) {
                throw new RuntimeException('No target database could be emptied.');
            }
            $msg = 'Database emptied successfully (' . implode(' & ', $done) . ').';
        } catch (Throwable $e) {
            $err = 'Error: ' . $e->getMessage();
        }
    }
}

$settings = get_settings($pdo);
$partiesCount = (int) $pdo->query('SELECT COUNT(*) FROM parties')->fetchColumn();
$entriesCount = (int) $pdo->query('SELECT COUNT(*) FROM ledger_entries')->fetchColumn();
$accountsCount = (int) $pdo->query('SELECT COUNT(*) FROM accounts')->fetchColumn();
$txCount = (int) $pdo->query('SELECT COUNT(*) FROM account_transactions')->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset / Empty Database — <?= e($settings['company_name']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="topbar">
    <div class="brand">
        <div class="brand-icon">AB</div>
        <div>
            <div class="brand-title"><?= e($settings['company_name']) ?></div>
            <div class="brand-sub">Database Reset / Empty Utility</div>
        </div>
    </div>
    <div class="topbar-controls">
        <a href="index.php" class="btn btn-secondary">&larr; Back to Ledger</a>
        <a href="logout.php" class="btn btn-danger-soft">Lock</a>
    </div>
</header>

<main class="container" style="max-width: 680px;">
    <?php if ($msg !== ''): ?>
        <div style="background: var(--success-soft); color: var(--success); padding: 0.85rem 1rem; border-radius: 10px; margin-bottom: 1rem; font-weight: 600;">
            <?= e($msg) ?>
        </div>
    <?php endif; ?>

    <?php if ($err !== ''): ?>
        <div style="background: var(--danger-soft); color: var(--danger); padding: 0.85rem 1rem; border-radius: 10px; margin-bottom: 1rem; font-weight: 600;">
            <?= e($err) ?>
        </div>
    <?php endif; ?>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Current Database Records (<?= strtoupper(e(get_active_db_driver($pdo))) ?>)</h2>
        </div>
        <div class="card-body">
            <div class="kpi-grid" style="margin-bottom: 0;">
                <div class="kpi-card">
                    <div class="kpi-label">Parties</div>
                    <div class="kpi-value tabular"><?= $partiesCount ?></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Ledger Entries</div>
                    <div class="kpi-value tabular"><?= $entriesCount ?></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Bank/Cash Accounts</div>
                    <div class="kpi-value tabular"><?= $accountsCount ?></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Account Transactions</div>
                    <div class="kpi-value tabular"><?= $txCount ?></div>
                </div>
            </div>
        </div>
    </section>

    <section class="card" style="border-color: #fecaca;">
        <div class="card-header" style="background: #fef2f2;">
            <h2 class="card-title" style="color: var(--danger);">Empty / Reset Database</h2>
        </div>
        <div class="card-body">
            <form method="POST" style="display: flex; flex-direction: column; gap: 1rem;">
                <div class="form-group">
                    <label for="scope">What to Empty?</label>
                    <select id="scope" name="scope" class="form-control">
                        <option value="full_empty">Full Empty (Delete All Parties, Entries, Accounts &amp; Transactions)</option>
                        <option value="transactions_only">Transactions Only (Keep Parties &amp; Accounts, Delete All Entries)</option>
                    </select>
                </div>

                <label style="display: flex; align-items: center; gap: 0.55rem; font-size: 0.9rem; cursor: pointer;">
                    <input type="checkbox" name="reset_opening" value="1" checked style="width: 17px; height: 17px;">
                    Reset Opening Balances to 0 (when keeping Parties/Accounts)
                </label>

                <div class="form-group">
                    <label for="target_db">Target Database</label>
                    <select id="target_db" name="target_db" class="form-control">
                        <option value="both">Both (MySQL + SQLite)</option>
                        <option value="mysql">MySQL Only</option>
                        <option value="sqlite">SQLite Only</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="confirm_text">Type <strong>EMPTY</strong> to confirm (Company Settings &amp; PIN will be preserved)</label>
                    <input type="text" id="confirm_text" name="confirm_text" class="form-control" placeholder="Type EMPTY" required autocomplete="off">
                </div>

                <div>
                    <button type="submit" class="btn btn-danger-soft" style="padding: 0.65rem 1.25rem; font-size: 0.95rem;" onclick="return confirm('Are you sure? Deleted records cannot be recovered!')">
                        Empty Database Now
                    </button>
                </div>
            </form>
        </div>
    </section>
</main>
</body>
</html>
