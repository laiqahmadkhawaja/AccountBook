<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
require_pin_auth($pdo);
$settings = get_settings($pdo);
$parties = get_parties($pdo);
$accounts = get_accounts($pdo);

$partyId = isset($_GET['party_id']) ? (int) $_GET['party_id'] : (int) ($parties[0]['id'] ?? 1);
$filters = [
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
    'type' => $_GET['type'] ?? '',
    'q' => $_GET['q'] ?? '',
];

$ledger = get_ledger_with_balances($pdo, $partyId, $filters);
if (!$ledger['party'] && !empty($parties)) {
    $partyId = (int) $parties[0]['id'];
    $ledger = get_ledger_with_balances($pdo, $partyId, $filters);
}

$party = $ledger['party'];
$entries = $ledger['entries'];
$summary = $ledger['summary'];
$currency = $settings['currency_symbol'] ?: 'Rs.';

// Autocomplete suggestions for Farm Name & Vehicle No.
$farms = $pdo->query("SELECT DISTINCT farm_name FROM ledger_entries WHERE farm_name != '' ORDER BY farm_name ASC")->fetchAll(PDO::FETCH_COLUMN);
$vehicles = $pdo->query("SELECT DISTINCT vehicle_no FROM ledger_entries WHERE vehicle_no != '' ORDER BY vehicle_no ASC")->fetchAll(PDO::FETCH_COLUMN);

$queryStr = http_build_query(array_filter([
    'party_id' => $partyId,
    'date_from' => $filters['date_from'],
    'date_to' => $filters['date_to'],
    'type' => $filters['type'],
    'q' => $filters['q'],
]));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($settings['company_name']) ?> — AccountBook Ledger</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<header class="topbar">
    <div class="brand">
        <div class="brand-icon">AB</div>
        <div>
            <div class="brand-title"><?= e($settings['company_name']) ?></div>
            <div class="brand-sub"><?= e($settings['company_tagline']) ?></div>
        </div>
    </div>

    <div class="topbar-controls">
        <select id="partySwitcher" class="party-select" title="Select Party / Khata">
            <?php foreach ($parties as $p): ?>
                <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === $partyId ? 'selected' : '' ?>>
                    <?= e($p['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <?php if ($party): ?>
            <button type="button" id="btnEditParty" class="btn btn-secondary" data-party='<?= e(json_encode($party)) ?>'>
                Edit Party
            </button>
        <?php endif; ?>

        <button type="button" id="btnNewParty" class="btn btn-primary">+ New Party</button>
        <a href="accounts.php" class="btn btn-primary" style="background: var(--accent);">Bank &amp; Cash Accounts</a>
        <a href="closing_sheet.php" class="btn btn-secondary">Closing Sheet</a>
        <a href="print_ledger.php?<?= e($queryStr) ?>" target="_blank" class="btn btn-secondary">Print Ledger</a>
        <a href="export.php?<?= e($queryStr) ?>" class="btn btn-secondary">Export Excel</a>
        <a href="settings.php" class="btn btn-secondary">Settings</a>
        <a href="logout.php" class="btn btn-danger-soft" title="Lock AccountBook">Lock</a>
    </div>
</header>

<main class="container">
    <!-- Summary KPI Cards -->
    <section class="kpi-grid">
        <div class="kpi-card highlight">
            <div class="kpi-label">Closing Balance (Raqam)</div>
            <div class="kpi-value tabular"><?= e($currency) ?> <?= format_money($summary['closing_balance']) ?></div>
            <div class="kpi-sub">Opening: <?= e($currency) ?> <?= format_money($summary['opening_balance']) ?></div>
        </div>

        <div class="kpi-card">
            <div class="kpi-label">Total Mall (Goods)</div>
            <div class="kpi-value tabular" style="color: var(--warning);"><?= e($currency) ?> <?= format_money($summary['total_mall']) ?></div>
            <div class="kpi-sub">Total Weight: <?= format_weight($summary['total_weight']) ?> kg</div>
        </div>

        <div class="kpi-card">
            <div class="kpi-label">Total Payment (Received)</div>
            <div class="kpi-value tabular" style="color: var(--success);"><?= e($currency) ?> <?= format_money($summary['total_payment']) ?></div>
            <div class="kpi-sub">Credited to <?= e($party['name'] ?? '') ?></div>
        </div>

        <div class="kpi-card">
            <div class="kpi-label">Transactions</div>
            <div class="kpi-value tabular"><?= count($entries) ?></div>
            <div class="kpi-sub"><?= ($filters['date_from'] || $filters['date_to'] || $filters['q'] || $filters['type']) ? 'Filtered view' : 'All entries' ?></div>
        </div>
    </section>

    <!-- Quick Entry Form -->
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">New Ledger Entry</h2>
            <div class="tabs">
                <button type="button" class="tab-btn active" data-type="mall">Mall / Bill Entry</button>
                <button type="button" class="tab-btn" data-type="payment">Payment / Receipt</button>
            </div>
        </div>
        <div class="card-body">
            <form id="entryForm">
                <input type="hidden" name="party_id" value="<?= $partyId ?>">
                <input type="hidden" name="entry_type" id="entry_type" value="mall">

                <div class="form-grid">
                    <div class="form-group">
                        <label for="entry_date">Date (dd-mm-yyyy)</label>
                        <div class="date-picker-wrap">
                            <input type="text" id="entry_date" name="entry_date" class="form-control date-dmy" value="<?= date('d-m-Y') ?>" placeholder="dd-mm-yyyy" maxlength="10" required>
                            <span class="date-cal-btn" title="Pick date">&#128197;<input type="date" class="date-native-proxy" tabindex="-1"></span>
                        </div>
                    </div>

                    <div class="form-group mall-only">
                        <label for="farm_name">Farm Name (فارم نیم)</label>
                        <input type="text" id="farm_name" name="farm_name" class="form-control" list="farmList" placeholder="e.g. Al-Madina Farm">
                    </div>

                    <div class="form-group mall-only">
                        <label for="vehicle_no">Vehicle No. (گاڑی نمبر)</label>
                        <input type="text" id="vehicle_no" name="vehicle_no" class="form-control" list="vehicleList" placeholder="e.g. LEA-4521" style="text-transform: uppercase;">
                    </div>

                    <div class="form-group mall-only">
                        <label for="weight_kg">Weight (KG)</label>
                        <input type="number" step="0.01" min="0" id="weight_kg" name="weight_kg" class="form-control" placeholder="e.g. 1026">
                    </div>

                    <div class="form-group mall-only">
                        <label for="rate">Rate (per KG)</label>
                        <input type="number" step="0.01" min="0" id="rate" name="rate" class="form-control" placeholder="e.g. 175">
                    </div>

                    <div class="form-group mall-only">
                        <label>Calculated Bill (Mall)</label>
                        <div class="calc-preview tabular">
                            <span>Total:</span>
                            <span id="mall_preview">Rs. 0</span>
                        </div>
                    </div>

                    <div class="form-group payment-only hidden">
                        <label for="account_id">Deposit Into Account (بینک / کیش)</label>
                        <select id="account_id" name="account_id" class="form-control">
                            <?php foreach ($accounts as $acc): ?>
                                <option value="<?= (int) $acc['id'] ?>"><?= e($acc['name']) ?> (<?= strtoupper(e($acc['account_type'])) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <div class="chip-row">
                            <?php foreach ($accounts as $acc): ?>
                                <span class="chip" data-account-id="<?= (int) $acc['id'] ?>"><?= e($acc['name']) ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="form-group payment-only hidden">
                        <label for="payment_amount">Payment Amount (<?= e($currency) ?>)</label>
                        <input type="number" step="0.01" min="0" id="payment_amount" name="payment_amount" class="form-control" placeholder="e.g. 250000">
                    </div>

                    <div class="form-group">
                        <label for="notes">Notes (Optional)</label>
                        <input type="text" id="notes" name="notes" class="form-control" placeholder="Remarks...">
                    </div>

                    <div class="form-group">
                        <button type="submit" class="btn btn-primary" style="width: 100%; padding: 0.58rem;">
                            Save Entry
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </section>

    <!-- Ledger Table Card -->
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Ledger — <?= e($party['name'] ?? 'Account') ?></h2>

            <form method="GET" class="filter-bar">
                <input type="hidden" name="party_id" value="<?= $partyId ?>">
                <input type="text" name="q" class="form-control" value="<?= e($filters['q']) ?>" placeholder="Search farm, vehicle, bank...">
                <select name="type" class="form-control">
                    <option value="">All Types</option>
                    <option value="mall" <?= $filters['type'] === 'mall' ? 'selected' : '' ?>>Mall (Goods)</option>
                    <option value="payment" <?= $filters['type'] === 'payment' ? 'selected' : '' ?>>Payment</option>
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
                <?php if ($filters['q'] || $filters['type'] || $filters['date_from'] || $filters['date_to']): ?>
                    <a href="index.php?party_id=<?= $partyId ?>" class="btn btn-outline btn-sm">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="table-wrap">
            <table class="ledger-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Bill #</th>
                        <th>Farm Name</th>
                        <th>Vehicle No.</th>
                        <th>Particulars (Weight × Rate / Bank)</th>
                        <th class="num-col">Payment</th>
                        <th class="num-col">Mall</th>
                        <th class="num-col">Raqam (Balance)</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="row-opening">
                        <td><?= $filters['date_from'] !== '' ? e(format_date_display(parse_date_input($filters['date_from']) ?: $filters['date_from'])) : '—' ?></td>
                        <td>—</td>
                        <td colspan="3">
                            <?= $filters['date_from'] !== '' ? 'Opening Balance (Previous Period)' : 'Opening Balance (Previous Khata)' ?>
                        </td>
                        <td class="num-col">—</td>
                        <td class="num-col">—</td>
                        <td class="num-col raqam-cell"><?= format_money($summary['period_opening_balance']) ?></td>
                        <td></td>
                    </tr>

                    <?php if (empty($entries)): ?>
                        <tr>
                            <td colspan="9" style="text-align: center; padding: 2rem; color: var(--text-muted);">
                                No ledger entries found. Add your first Mall or Payment entry above.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($entries as $row): ?>
                            <?php $isPayment = $row['entry_type'] === 'payment'; ?>
                            <tr class="<?= $isPayment ? 'row-payment' : '' ?>">
                                <td class="tabular" style="white-space: nowrap;"><?= e(format_date_display($row['entry_date'])) ?></td>
                                <td class="tabular">
                                    <?php if (!$isPayment && $row['bill_no']): ?>
                                        <span class="badge badge-mall"><?= e($row['bill_no']) ?></span>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted);">—</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $row['farm_name'] !== '' ? e($row['farm_name']) : '<span style="color:var(--text-muted);">—</span>' ?></td>
                                <td>
                                    <?php if ($row['vehicle_no'] !== ''): ?>
                                        <span class="badge badge-vehicle"><?= e($row['vehicle_no']) ?></span>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted);">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($isPayment): ?>
                                        <span class="badge badge-payment"><?= e($row['payment_method'] ?: 'Payment') ?></span>
                                    <?php else: ?>
                                        <strong><?= format_weight((float) $row['weight_kg']) ?></strong> kg &times; Rate <strong><?= format_money((float) $row['rate']) ?></strong>
                                    <?php endif; ?>
                                    <?php if ($row['notes'] !== ''): ?>
                                        <div style="font-size: 0.76rem; color: var(--text-muted);"><?= e($row['notes']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="num-col" style="color: var(--success); font-weight: 600;">
                                    <?= $isPayment ? format_money((float) $row['payment_amount']) : '' ?>
                                </td>
                                <td class="num-col" style="color: var(--warning); font-weight: 600;">
                                    <?= !$isPayment ? format_money((float) $row['mall_amount']) : '' ?>
                                </td>
                                <td class="num-col raqam-cell">
                                    <?= format_money((float) $row['running_balance']) ?>
                                </td>
                                <td>
                                    <div class="actions-cell">
                                        <?php if (!$isPayment): ?>
                                            <a href="bill.php?id=<?= (int) $row['id'] ?>" target="_blank" class="btn btn-sm btn-bill" title="View / Print Bill">Bill</a>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-sm btn-outline btn-edit-entry" data-entry='<?= e(json_encode($row)) ?>'>Edit</button>
                                        <button type="button" class="btn btn-sm btn-danger-soft btn-delete-entry" data-id="<?= (int) $row['id'] ?>">Del</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr style="background: #f1f5f9; font-weight: 800;">
                        <td colspan="5" style="text-align: right;">Totals (Filtered):</td>
                        <td class="num-col" style="color: var(--success);"><?= format_money($summary['total_payment']) ?></td>
                        <td class="num-col" style="color: var(--warning);"><?= format_money($summary['total_mall']) ?></td>
                        <td class="num-col raqam-cell"><?= format_money($summary['closing_balance']) ?></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>
</main>

<datalist id="farmList">
    <?php foreach ($farms as $f): ?>
        <option value="<?= e($f) ?>">
    <?php endforeach; ?>
</datalist>

<datalist id="vehicleList">
    <?php foreach ($vehicles as $v): ?>
        <option value="<?= e($v) ?>">
    <?php endforeach; ?>
</datalist>

<!-- Edit Entry Modal -->
<div class="modal-backdrop" id="editModal">
    <div class="modal">
        <div class="modal-header">
            <h3>Edit Ledger Entry</h3>
            <button type="button" class="btn btn-sm btn-outline" data-close-modal>&times;</button>
        </div>
        <form id="editEntryForm">
            <div class="modal-body">
                <input type="hidden" name="id" id="edit_id">
                <input type="hidden" name="party_id" id="edit_party_id">
                <input type="hidden" name="entry_type" id="edit_entry_type">

                <div class="form-group">
                    <label for="edit_entry_date">Date (dd-mm-yyyy)</label>
                    <div class="date-picker-wrap">
                        <input type="text" name="entry_date" id="edit_entry_date" class="form-control date-dmy" placeholder="dd-mm-yyyy" maxlength="10" required>
                        <span class="date-cal-btn" title="Pick date">&#128197;<input type="date" class="date-native-proxy" tabindex="-1"></span>
                    </div>
                </div>

                <div class="form-group edit-mall-only">
                    <label for="edit_farm_name">Farm Name</label>
                    <input type="text" name="farm_name" id="edit_farm_name" class="form-control" list="farmList">
                </div>

                <div class="form-group edit-mall-only">
                    <label for="edit_vehicle_no">Vehicle No.</label>
                    <input type="text" name="vehicle_no" id="edit_vehicle_no" class="form-control" list="vehicleList">
                </div>

                <div class="form-grid edit-mall-only">
                    <div class="form-group">
                        <label for="edit_weight_kg">Weight (KG)</label>
                        <input type="number" step="0.01" name="weight_kg" id="edit_weight_kg" class="form-control">
                    </div>
                    <div class="form-group">
                        <label for="edit_rate">Rate</label>
                        <input type="number" step="0.01" name="rate" id="edit_rate" class="form-control">
                    </div>
                </div>

                <div class="form-grid edit-payment-only hidden">
                    <div class="form-group">
                        <label for="edit_payment_method">Bank / Method</label>
                        <input type="text" name="payment_method" id="edit_payment_method" class="form-control">
                    </div>
                    <div class="form-group">
                        <label for="edit_payment_amount">Payment Amount</label>
                        <input type="number" step="0.01" name="payment_amount" id="edit_payment_amount" class="form-control">
                    </div>
                </div>

                <div class="form-group">
                    <label for="edit_notes">Notes</label>
                    <input type="text" name="notes" id="edit_notes" class="form-control">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close-modal>Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- Party Modal -->
<div class="modal-backdrop" id="partyModal">
    <div class="modal">
        <div class="modal-header">
            <h3 id="partyModalTitle">Add New Party / Khata</h3>
            <button type="button" class="btn btn-sm btn-outline" data-close-modal>&times;</button>
        </div>
        <form id="partyForm">
            <div class="modal-body">
                <input type="hidden" name="action" id="party_action" value="add_party">
                <input type="hidden" name="party_id" id="modal_party_id" value="">

                <div class="form-group">
                    <label for="party_name">Party / Customer Name *</label>
                    <input type="text" name="name" id="party_name" class="form-control" required placeholder="e.g. Haji Akram Poultry">
                </div>
                <div class="form-group">
                    <label for="party_phone">Phone</label>
                    <input type="text" name="phone" id="party_phone" class="form-control" placeholder="0300-1234567">
                </div>
                <div class="form-group">
                    <label for="party_address">Address / City</label>
                    <input type="text" name="address" id="party_address" class="form-control" placeholder="Lahore / Rawalpindi">
                </div>
                <div class="form-group">
                    <label for="party_opening_balance">Opening Balance (Previous Raqam)</label>
                    <input type="number" step="0.01" name="opening_balance" id="party_opening_balance" class="form-control" value="0">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close-modal>Cancel</button>
                <button type="submit" class="btn btn-primary">Save Party</button>
            </div>
        </form>
    </div>
</div>

<div id="toast" class="toast"></div>
<script src="assets/js/app.js"></script>
</body>
</html>
