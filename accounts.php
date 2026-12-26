<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
require_pin_auth($pdo);
$settings = get_settings($pdo);
$accountsSummary = get_all_accounts_summary($pdo);

$accountId = isset($_GET['account_id']) ? (int) $_GET['account_id'] : (int) ($accountsSummary[0]['id'] ?? 1);
$filters = [
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
    'tx_type' => $_GET['tx_type'] ?? '',
    'q' => $_GET['q'] ?? '',
];

$statement = get_account_statement($pdo, $accountId, $filters);
if (!$statement['account'] && !empty($accountsSummary)) {
    $accountId = (int) $accountsSummary[0]['id'];
    $statement = get_account_statement($pdo, $accountId, $filters);
}

$account = $statement['account'];
$transactions = $statement['transactions'];
$summary = $statement['summary'];
$currency = $settings['currency_symbol'] ?: 'Rs.';

$grandIn = 0.0;
$grandOut = 0.0;
$grandBalance = 0.0;
foreach ($accountsSummary as $acc) {
    $grandIn += $acc['summary']['total_in'];
    $grandOut += $acc['summary']['total_out'];
    $grandBalance += $acc['summary']['closing_balance'];
}

$printQuery = http_build_query(array_filter([
    'account_id' => $accountId,
    'date_from' => $filters['date_from'],
    'date_to' => $filters['date_to'],
    'tx_type' => $filters['tx_type'],
    'q' => $filters['q'],
]));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bank &amp; Cash Accounts — <?= e($settings['company_name']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .acc-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
            gap: 0.9rem;
            margin-bottom: 1.25rem;
        }
        .acc-card {
            background: var(--surface);
            border: 2px solid var(--border);
            border-radius: var(--radius);
            padding: 0.95rem 1.1rem;
            text-decoration: none;
            color: var(--text);
            transition: all 0.15s ease;
            display: flex;
            flex-direction: column;
            gap: 0.45rem;
        }
        .acc-card:hover {
            border-color: #94a3b8;
            transform: translateY(-1px);
        }
        .acc-card.active {
            border-color: var(--primary);
            background: #f0fdfa;
            box-shadow: var(--shadow-md);
        }
        .acc-card-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .acc-name {
            font-weight: 800;
            font-size: 1rem;
        }
        .acc-bal {
            font-size: 1.25rem;
            font-weight: 800;
            color: var(--primary);
        }
        .acc-stats {
            display: flex;
            justify-content: space-between;
            font-size: 0.78rem;
            color: var(--text-muted);
            border-top: 1px solid var(--border);
            padding-top: 0.4rem;
        }
        .tab-btn.active[data-tx-type="in"] {
            background: var(--success);
            color: #fff;
        }
        .tab-btn.active[data-tx-type="out"] {
            background: var(--danger);
            color: #fff;
        }
    </style>
</head>
<body>

<header class="topbar">
    <div class="brand">
        <div class="brand-icon">AB</div>
        <div>
            <div class="brand-title"><?= e($settings['company_name']) ?> — Accounts</div>
            <div class="brand-sub">Bank &amp; Cash Money In / Out Statements</div>
        </div>
    </div>

    <div class="topbar-controls">
        <a href="index.php" class="btn btn-secondary">&larr; Party Ledger</a>
        <a href="closing_sheet.php" class="btn btn-secondary">Closing Sheet</a>
        <button type="button" id="btnAddAccount" class="btn btn-primary">+ Add Account</button>
        <?php if ($account): ?>
            <button type="button" id="btnEditAccount" class="btn btn-secondary" data-account='<?= e(json_encode($account)) ?>'>Edit Account</button>
            <a href="print_account.php?<?= e($printQuery) ?>" target="_blank" class="btn btn-secondary">Print Statement</a>
        <?php endif; ?>
        <a href="settings.php" class="btn btn-secondary">Settings</a>
        <a href="logout.php" class="btn btn-danger-soft" title="Lock AccountBook">Lock</a>
    </div>
</header>

<main class="container">
    <!-- Overall Cash & Bank Summary -->
    <section class="kpi-grid">
        <div class="kpi-card highlight">
            <div class="kpi-label">Total All Accounts Balance</div>
            <div class="kpi-value tabular"><?= e($currency) ?> <?= format_money($grandBalance) ?></div>
            <div class="kpi-sub"><?= count($accountsSummary) ?> active accounts</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Total Money In (All Accounts)</div>
            <div class="kpi-value tabular" style="color: var(--success);"><?= e($currency) ?> <?= format_money($grandIn) ?></div>
            <div class="kpi-sub">Receipts &amp; Deposits</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Total Money Out (All Accounts)</div>
            <div class="kpi-value tabular" style="color: var(--danger);"><?= e($currency) ?> <?= format_money($grandOut) ?></div>
            <div class="kpi-sub">Expenses &amp; Withdrawals</div>
        </div>
        <?php if ($account): ?>
            <div class="kpi-card">
                <div class="kpi-label"><?= e($account['name']) ?> Balance</div>
                <div class="kpi-value tabular" style="color: var(--accent);"><?= e($currency) ?> <?= format_money($summary['closing_balance']) ?></div>
                <div class="kpi-sub">In: <?= format_money($summary['total_in']) ?> | Out: <?= format_money($summary['total_out']) ?></div>
            </div>
        <?php endif; ?>
    </section>

    <!-- Clickable Account Cards -->
    <section class="acc-grid">
        <?php foreach ($accountsSummary as $acc): ?>
            <a href="accounts.php?account_id=<?= (int) $acc['id'] ?>" class="acc-card <?= (int) $acc['id'] === $accountId ? 'active' : '' ?>">
                <div class="acc-card-top">
                    <span class="acc-name"><?= e($acc['name']) ?></span>
                    <span class="badge <?= $acc['account_type'] === 'cash' ? 'badge-mall' : 'badge-payment' ?>">
                        <?= strtoupper(e($acc['account_type'])) ?>
                    </span>
                </div>
                <?php if ($acc['account_number'] !== ''): ?>
                    <div style="font-size: 0.76rem; color: var(--text-muted);"><?= e($acc['account_number']) ?></div>
                <?php endif; ?>
                <div class="acc-bal tabular"><?= e($currency) ?> <?= format_money($acc['summary']['closing_balance']) ?></div>
                <div class="acc-stats tabular">
                    <span style="color: var(--success);">In: <?= format_money($acc['summary']['total_in']) ?></span>
                    <span style="color: var(--danger);">Out: <?= format_money($acc['summary']['total_out']) ?></span>
                </div>
            </a>
        <?php endforeach; ?>
    </section>

    <?php if ($account): ?>
    <!-- Quick Money In / Money Out Form -->
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Record Transaction — <?= e($account['name']) ?></h2>
            <div class="tabs">
                <button type="button" class="tab-btn active" data-tx-type="in">Money In (+)</button>
                <button type="button" class="tab-btn" data-tx-type="out">Money Out (-)</button>
            </div>
        </div>
        <div class="card-body">
            <form id="accTxForm">
                <input type="hidden" name="account_id" value="<?= $accountId ?>">
                <input type="hidden" name="tx_type" id="tx_type" value="in">

                <div class="form-grid">
                    <div class="form-group">
                        <label for="tx_date">Date (dd-mm-yyyy)</label>
                        <div class="date-picker-wrap">
                            <input type="text" id="tx_date" name="tx_date" class="form-control date-dmy" value="<?= date('d-m-Y') ?>" placeholder="dd-mm-yyyy" maxlength="10" required>
                            <span class="date-cal-btn" title="Pick date">&#128197;<input type="date" class="date-native-proxy" tabindex="-1"></span>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="tx_amount">Amount (<?= e($currency) ?>)</label>
                        <input type="number" step="0.01" min="0.01" id="tx_amount" name="amount" class="form-control" placeholder="e.g. 50000" required>
                    </div>
                    <div class="form-group">
                        <label for="tx_description">Description / Purpose</label>
                        <input type="text" id="tx_description" name="description" class="form-control" placeholder="e.g. Diesel Expense / Cash Deposit">
                    </div>
                    <div class="form-group">
                        <label for="tx_reference">Reference / Cheque #</label>
                        <input type="text" id="tx_reference" name="reference" class="form-control" placeholder="Optional">
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary" style="width: 100%; padding: 0.58rem;">Save Transaction</button>
                    </div>
                </div>
            </form>
        </div>
    </section>

    <!-- Statement Table -->
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Account Statement — <?= e($account['name']) ?></h2>
            <form method="GET" class="filter-bar">
                <input type="hidden" name="account_id" value="<?= $accountId ?>">
                <input type="text" name="q" class="form-control" value="<?= e($filters['q']) ?>" placeholder="Search description...">
                <select name="tx_type" class="form-control">
                    <option value="">All (In &amp; Out)</option>
                    <option value="in" <?= $filters['tx_type'] === 'in' ? 'selected' : '' ?>>Money In Only</option>
                    <option value="out" <?= $filters['tx_type'] === 'out' ? 'selected' : '' ?>>Money Out Only</option>
                </select>
                <div class="date-picker-wrap">
                    <input type="text" name="date_from" class="form-control date-dmy" style="width: 138px;" value="<?= e($filters['date_from'] !== '' ? format_date_display(parse_date_input($filters['date_from']) ?: $filters['date_from']) : '') ?>" placeholder="From dd-mm-yyyy" maxlength="10" title="From Date">
                    <span class="date-cal-btn" title="Pick date">&#128197;<input type="date" class="date-native-proxy" tabindex="-1"></span>
                </div>
                <div class="date-picker-wrap">
                    <input type="text" name="date_to" class="form-control date-dmy" style="width: 138px;" value="<?= e($filters['date_to'] !== '' ? format_date_display(parse_date_input($filters['date_to']) ?: $filters['date_to']) : '') ?>" placeholder="To dd-mm-yyyy" maxlength="10" title="To Date">
                    <span class="date-cal-btn" title="Pick date">&#128197;<input type="date" class="date-native-proxy" tabindex="-1"></span>
                </div>
                <button type="submit" class="btn btn-outline btn-sm">Filter</button>
                <?php if ($filters['q'] || $filters['tx_type'] || $filters['date_from'] || $filters['date_to']): ?>
                    <a href="accounts.php?account_id=<?= $accountId ?>" class="btn btn-outline btn-sm">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="table-wrap">
            <table class="ledger-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Source</th>
                        <th>Description / Particulars</th>
                        <th>Reference</th>
                        <th class="num-col">Money In (+)</th>
                        <th class="num-col">Money Out (-)</th>
                        <th class="num-col">Balance</th>
                        <th style="text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="row-opening">
                        <td><?= $filters['date_from'] !== '' ? e(format_date_display(parse_date_input($filters['date_from']) ?: $filters['date_from'])) : '—' ?></td>
                        <td><span class="badge badge-mall">Opening</span></td>
                        <td colspan="2"><?= $filters['date_from'] !== '' ? 'Opening Balance (Previous Period)' : 'Opening Balance' ?></td>
                        <td class="num-col">—</td>
                        <td class="num-col">—</td>
                        <td class="num-col raqam-cell"><?= format_money($summary['period_opening_balance']) ?></td>
                        <td></td>
                    </tr>

                    <?php if (empty($transactions)): ?>
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 2rem; color: var(--text-muted);">
                                No transactions found for this account.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($transactions as $tx): ?>
                            <?php $isIn = $tx['tx_type'] === 'in'; ?>
                            <tr class="<?= $isIn ? 'row-payment' : '' ?>">
                                <td class="tabular" style="white-space: nowrap;"><?= e(format_date_display($tx['tx_date'])) ?></td>
                                <td>
                                    <?php if ($tx['source'] === 'party_payment'): ?>
                                        <span class="badge badge-payment">Party Ledger</span>
                                    <?php else: ?>
                                        <span class="badge badge-vehicle">Manual</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($tx['description']) ?></td>
                                <td style="color: var(--text-muted);"><?= e($tx['reference'] ?: '—') ?></td>
                                <td class="num-col" style="color: var(--success); font-weight: 700;">
                                    <?= $isIn ? format_money((float) $tx['in_amount']) : '' ?>
                                </td>
                                <td class="num-col" style="color: var(--danger); font-weight: 700;">
                                    <?= !$isIn ? format_money((float) $tx['out_amount']) : '' ?>
                                </td>
                                <td class="num-col raqam-cell"><?= format_money((float) $tx['running_balance']) ?></td>
                                <td style="text-align: right;">
                                    <?php if ($tx['source'] === 'manual'): ?>
                                        <button type="button" class="btn btn-sm btn-danger-soft btn-del-tx" data-id="<?= (int) $tx['raw_id'] ?>">Del</button>
                                    <?php else: ?>
                                        <a href="index.php?party_id=<?= (int) $tx['party_id'] ?>" class="btn btn-sm btn-outline">View</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr style="background: #f1f5f9; font-weight: 800;">
                        <td colspan="4" style="text-align: right;">Totals (Filtered):</td>
                        <td class="num-col" style="color: var(--success);"><?= format_money($summary['total_in']) ?></td>
                        <td class="num-col" style="color: var(--danger);"><?= format_money($summary['total_out']) ?></td>
                        <td class="num-col raqam-cell"><?= format_money($summary['closing_balance']) ?></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>
    <?php endif; ?>
</main>

<!-- Add / Edit Account Modal -->
<div class="modal-backdrop" id="accountModal">
    <div class="modal">
        <div class="modal-header">
            <h3 id="accountModalTitle">Add New Bank / Cash Account</h3>
            <button type="button" class="btn btn-sm btn-outline" data-close-modal>&times;</button>
        </div>
        <form id="accountForm">
            <div class="modal-body">
                <input type="hidden" name="action" id="acc_action" value="add_account">
                <input type="hidden" name="account_id" id="modal_account_id" value="">

                <div class="form-group">
                    <label for="acc_name">Account Name *</label>
                    <input type="text" name="name" id="acc_name" class="form-control" required placeholder="e.g. UBL, JazzCash, Faisal Bank">
                </div>
                <div class="form-group">
                    <label for="acc_type">Account Type</label>
                    <select name="account_type" id="acc_type" class="form-control">
                        <option value="bank">Bank Account</option>
                        <option value="cash">Cash Account</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="acc_number">Account Number / Details (Optional)</label>
                    <input type="text" name="account_number" id="acc_number" class="form-control" placeholder="e.g. PK12MEZN000...">
                </div>
                <div class="form-group">
                    <label for="acc_opening">Opening Balance</label>
                    <input type="number" step="0.01" name="opening_balance" id="acc_opening" class="form-control" value="0">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close-modal>Cancel</button>
                <button type="submit" class="btn btn-primary">Save Account</button>
            </div>
        </form>
    </div>
</div>

<div id="toast" class="toast"></div>

<script src="assets/js/app.js"></script>
<script>
(function () {
    const apiUrl = 'api/entries.php';

    async function postApi(payload) {
        const res = await fetch(apiUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
        const data = await res.json();
        if (!res.ok || !data.ok) throw new Error(data.error || 'Operation failed');
        return data;
    }

    // In / Out toggle
    const txTypeInput = document.getElementById('tx_type');
    document.querySelectorAll('[data-tx-type]').forEach((btn) => {
        btn.addEventListener('click', () => {
            txTypeInput.value = btn.dataset.txType;
            document.querySelectorAll('[data-tx-type]').forEach((b) => b.classList.toggle('active', b === btn));
        });
    });

    // Save Money In / Out transaction
    const accTxForm = document.getElementById('accTxForm');
    if (accTxForm) {
        accTxForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const payload = Object.fromEntries(new FormData(accTxForm).entries());
            payload.action = 'add_account_tx';
            try {
                await postApi(payload);
                window.location.reload();
            } catch (err) {
                alert(err.message);
            }
        });
    }

    // Delete manual transaction
    document.querySelectorAll('.btn-del-tx').forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (!confirm('Delete this transaction?')) return;
            try {
                await postApi({ action: 'delete_account_tx', id: btn.dataset.id });
                window.location.reload();
            } catch (err) {
                alert(err.message);
            }
        });
    });

    // Account Modal
    const accountModal = document.getElementById('accountModal');
    const accountForm = document.getElementById('accountForm');

    document.getElementById('btnAddAccount')?.addEventListener('click', () => {
        document.getElementById('accountModalTitle').textContent = 'Add New Bank / Cash Account';
        document.getElementById('acc_action').value = 'add_account';
        document.getElementById('modal_account_id').value = '';
        document.getElementById('acc_name').value = '';
        document.getElementById('acc_type').value = 'bank';
        document.getElementById('acc_number').value = '';
        document.getElementById('acc_opening').value = '0';
        accountModal.classList.add('open');
    });

    const btnEdit = document.getElementById('btnEditAccount');
    btnEdit?.addEventListener('click', () => {
        const a = JSON.parse(btnEdit.dataset.account);
        document.getElementById('accountModalTitle').textContent = 'Edit Account';
        document.getElementById('acc_action').value = 'update_account';
        document.getElementById('modal_account_id').value = a.id;
        document.getElementById('acc_name').value = a.name;
        document.getElementById('acc_type').value = a.account_type || 'bank';
        document.getElementById('acc_number').value = a.account_number || '';
        document.getElementById('acc_opening').value = a.opening_balance || 0;
        accountModal.classList.add('open');
    });

    accountForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const payload = Object.fromEntries(new FormData(accountForm).entries());
        try {
            const res = await postApi(payload);
            if (res.account_id) {
                window.location.href = 'accounts.php?account_id=' + res.account_id;
            } else {
                window.location.reload();
            }
        } catch (err) {
            alert(err.message);
        }
    });

    document.querySelectorAll('[data-close-modal]').forEach((btn) => {
        btn.addEventListener('click', () => btn.closest('.modal-backdrop').classList.remove('open'));
    });
})();
</script>
</body>
</html>
