<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
require_pin_auth($pdo);

$settings = get_settings($pdo);
$currency = $settings['currency_symbol'] ?: 'Rs.';

$rawDate = $_GET['date'] ?? date('Y-m-d');
$isoDate = parse_date_input($rawDate);
if ($isoDate === '') {
    $isoDate = date('Y-m-d');
}

$dtObj = new DateTime($isoDate);
$prevDate = (clone $dtObj)->modify('-1 day')->format('d-m-Y');
$nextDate = (clone $dtObj)->modify('+1 day')->format('d-m-Y');
$todayDmy = date('d-m-Y');

$sheet = get_day_closing_sheet($pdo, $isoDate);
$totals = $sheet['totals'];
$paperSize = in_array(strtoupper((string) ($_GET['size'] ?? '')), ['A4', 'A5'], true)
    ? strtoupper((string) $_GET['size'])
    : (($settings['print_paper_size'] ?? 'A4') === 'A5' ? 'A5' : 'A4');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Day-End Closing Sheet (<?= e(format_date_display($isoDate)) ?>) — <?= e($settings['company_name']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .print-only-header {
            display: none;
        }
        @page {
            size: <?= $paperSize ?> portrait;
            margin: <?= $paperSize === 'A5' ? '6mm' : '10mm' ?>;
        }
        body.paper-a5 .container {
            max-width: 600px;
        }
        body.paper-a5 table.ledger-table {
            font-size: 0.72rem;
        }
        body.paper-a5 table.ledger-table th,
        body.paper-a5 table.ledger-table td {
            padding: 0.3rem 0.4rem;
        }
        body.paper-a5 .kpi-value {
            font-size: 1.15rem;
        }
        @media print {
            body {
                background: #fff;
            }
            .topbar, .no-print {
                display: none !important;
            }
            .container {
                max-width: 100%;
                padding: 0;
            }
            .print-only-header {
                display: flex;
                justify-content: space-between;
                align-items: flex-end;
                border-bottom: 2px solid #0f172a;
                padding-bottom: 0.75rem;
                margin-bottom: 1rem;
            }
            .card {
                box-shadow: none;
                border-color: #cbd5e1;
                break-inside: avoid;
            }
            .kpi-card {
                box-shadow: none;
                border-color: #cbd5e1;
            }
            .kpi-card.highlight {
                background: #f0fdfa !important;
                color: #0f172a !important;
                border: 2px solid #0f766e !important;
            }
            .kpi-card.highlight .kpi-label,
            .kpi-card.highlight .kpi-sub {
                color: #0f766e !important;
            }
        }
    </style>
</head>
<body class="paper-<?= strtolower($paperSize) ?>">

<header class="topbar no-print">
    <div class="brand">
        <div class="brand-icon">AB</div>
        <div>
            <div class="brand-title"><?= e($settings['company_name']) ?> — Day-End Closing Sheet</div>
            <div class="brand-sub">Daily Sales, Collections, Expenses &amp; Cash/Bank Closing</div>
        </div>
    </div>

    <div class="topbar-controls" style="flex-wrap: wrap;">
        <a href="index.php" class="btn btn-secondary">&larr; Back</a>
        <a href="closing_sheet.php?date=<?= e(format_date_display($isoDate)) ?>&size=A4" class="btn <?= $paperSize === 'A4' ? 'btn-primary' : 'btn-secondary' ?>">A4</a>
        <a href="closing_sheet.php?date=<?= e(format_date_display($isoDate)) ?>&size=A5" class="btn <?= $paperSize === 'A5' ? 'btn-primary' : 'btn-secondary' ?>">A5</a>
        <button type="button" onclick="nativeClosingExport('downloadPdf')" class="btn btn-primary">Download PDF</button>
        <button type="button" onclick="nativeClosingExport('sharePdf')" class="btn btn-secondary">Share PDF</button>
        <button type="button" onclick="nativeClosingExport('shareImage')" class="btn btn-secondary">Share Image</button>
        <button type="button" onclick="window.print()" class="btn btn-secondary">Print (<?= $paperSize ?>)</button>
        <a href="logout.php" class="btn btn-danger-soft">Lock</a>
    </div>
</header>
<script src="assets/js/preview_fit.js"></script>
<script>
function nativeClosingExport(fn) {
    var name = 'Closing_Sheet_<?= e($isoDate) ?>';
    if (window.AccountBookAndroid && typeof window.AccountBookAndroid[fn] === 'function') {
        window.AccountBookAndroid[fn](name);
    } else if (window.AccountBookAndroid) {
        alert('Please install the latest APK update from GitHub Releases to use Download PDF / Share.');
    } else {
        window.print();
    }
}
</script>

<main class="container">
    <!-- Print Header -->
    <div class="print-only-header">
        <div>
            <h1 style="margin: 0; font-size: 1.4rem;"><?= e($settings['company_name']) ?></h1>
            <div style="font-size: 0.9rem; color: #475569;">Day-End Closing Sheet</div>
        </div>
        <div style="text-align: right; font-size: 0.88rem;">
            <div><strong>Closing Date:</strong> <?= e(format_date_display($isoDate)) ?></div>
            <div>Printed: <?= date('d-m-Y') ?></div>
        </div>
    </div>

    <!-- Date Selector Bar -->
    <section class="card no-print">
        <div class="card-body" style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.85rem; padding: 0.85rem 1.25rem;">
            <div style="display: flex; align-items: center; gap: 0.5rem;">
                <a href="closing_sheet.php?date=<?= e($prevDate) ?>" class="btn btn-outline btn-sm">&larr; Prev Day</a>
                <a href="closing_sheet.php?date=<?= e($todayDmy) ?>" class="btn btn-outline btn-sm">Today</a>
                <a href="closing_sheet.php?date=<?= e($nextDate) ?>" class="btn btn-outline btn-sm">Next Day &rarr;</a>
            </div>

            <form method="GET" style="display: flex; align-items: center; gap: 0.5rem;">
                <label for="closing_date" style="font-size: 0.85rem; font-weight: 600; color: var(--text-muted);">Closing Date:</label>
                <div class="date-picker-wrap" style="width: 155px;">
                    <input type="text" id="closing_date" name="date" class="form-control date-dmy" value="<?= e(format_date_display($isoDate)) ?>" placeholder="dd-mm-yyyy" maxlength="10" required>
                    <span class="date-cal-btn" title="Pick date">&#128197;<input type="date" class="date-native-proxy" tabindex="-1"></span>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Load Sheet</button>
            </form>
        </div>
    </section>

    <!-- Day-End KPI Summary -->
    <section class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">Today's Mall (Sales)</div>
            <div class="kpi-value tabular" style="color: var(--warning);"><?= e($currency) ?> <?= format_money($totals['today_mall']) ?></div>
            <div class="kpi-sub">Total Weight: <?= format_weight($totals['today_weight']) ?> kg</div>
        </div>

        <div class="kpi-card">
            <div class="kpi-label">Today's Party Payments</div>
            <div class="kpi-value tabular" style="color: var(--success);"><?= e($currency) ?> <?= format_money($totals['today_party_payment']) ?></div>
            <div class="kpi-sub">Received from parties</div>
        </div>

        <div class="kpi-card">
            <div class="kpi-label">Today's Expenses / Out</div>
            <div class="kpi-value tabular" style="color: var(--danger);"><?= e($currency) ?> <?= format_money($totals['acc_out']) ?></div>
            <div class="kpi-sub">Direct account withdrawals</div>
        </div>

        <div class="kpi-card highlight">
            <div class="kpi-label">Cash &amp; Bank Closing</div>
            <div class="kpi-value tabular"><?= e($currency) ?> <?= format_money($totals['acc_closing']) ?></div>
            <div class="kpi-sub">Total Party Receivable: <?= e($currency) ?> <?= format_money($totals['total_receivable']) ?></div>
        </div>
    </section>

    <!-- Bank & Cash Accounts Closing -->
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Bank &amp; Cash Accounts Closing (<?= e(format_date_display($isoDate)) ?>)</h2>
        </div>
        <div class="table-wrap">
            <table class="ledger-table">
                <thead>
                    <tr>
                        <th>Account</th>
                        <th>Type</th>
                        <th class="num-col">Day Opening</th>
                        <th class="num-col">Money In (+)</th>
                        <th class="num-col">Money Out (-)</th>
                        <th class="num-col">Day-End Closing</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sheet['accounts'])): ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">No accounts configured.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($sheet['accounts'] as $acc): ?>
                            <tr>
                                <td><strong><?= e($acc['name']) ?></strong></td>
                                <td><span class="badge <?= $acc['account_type'] === 'cash' ? 'badge-mall' : 'badge-payment' ?>"><?= strtoupper(e($acc['account_type'])) ?></span></td>
                                <td class="num-col"><?= format_money($acc['day_opening']) ?></td>
                                <td class="num-col" style="color: var(--success); font-weight: 600;"><?= format_money($acc['day_in']) ?></td>
                                <td class="num-col" style="color: var(--danger); font-weight: 600;"><?= format_money($acc['day_out']) ?></td>
                                <td class="num-col raqam-cell"><?= format_money($acc['day_closing']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr style="background: #f1f5f9; font-weight: 800;">
                        <td colspan="2" style="text-align: right;">Total Cash &amp; Bank:</td>
                        <td class="num-col"><?= format_money($totals['acc_opening']) ?></td>
                        <td class="num-col" style="color: var(--success);"><?= format_money($totals['acc_in']) ?></td>
                        <td class="num-col" style="color: var(--danger);"><?= format_money($totals['acc_out']) ?></td>
                        <td class="num-col raqam-cell"><?= format_money($totals['acc_closing']) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>

    <!-- Party-Wise Summary -->
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Party-Wise Day Summary &amp; Closing Raqam</h2>
        </div>
        <div class="table-wrap">
            <table class="ledger-table">
                <thead>
                    <tr>
                        <th>Party Name</th>
                        <th class="num-col">Today Weight (KG)</th>
                        <th class="num-col">Today Mall</th>
                        <th class="num-col">Today Payment</th>
                        <th class="num-col">Closing Raqam (As of <?= e(format_date_display($isoDate)) ?>)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sheet['parties'])): ?>
                        <tr>
                            <td colspan="5" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">No parties found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($sheet['parties'] as $p): ?>
                            <tr>
                                <td><a href="index.php?party_id=<?= (int) $p['id'] ?>" style="color: var(--text); font-weight: 600; text-decoration: none;"><?= e($p['name']) ?></a></td>
                                <td class="num-col"><?= format_weight($p['day_weight']) ?></td>
                                <td class="num-col" style="color: var(--warning); font-weight: 600;"><?= format_money($p['day_mall']) ?></td>
                                <td class="num-col" style="color: var(--success); font-weight: 600;"><?= format_money($p['day_payment']) ?></td>
                                <td class="num-col raqam-cell"><?= format_money($p['closing_balance']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr style="background: #f1f5f9; font-weight: 800;">
                        <td style="text-align: right;">Totals:</td>
                        <td class="num-col"><?= format_weight($totals['today_weight']) ?></td>
                        <td class="num-col" style="color: var(--warning);"><?= format_money($totals['today_mall']) ?></td>
                        <td class="num-col" style="color: var(--success);"><?= format_money($totals['today_party_payment']) ?></td>
                        <td class="num-col raqam-cell"><?= format_money($totals['total_receivable']) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>

    <!-- Today's Detailed Ledger Transactions -->
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Today's Party Transactions (<?= e(format_date_display($isoDate)) ?>)</h2>
        </div>
        <div class="table-wrap">
            <table class="ledger-table">
                <thead>
                    <tr>
                        <th>Party</th>
                        <th>Bill #</th>
                        <th>Farm Name</th>
                        <th>Vehicle No.</th>
                        <th>Particulars</th>
                        <th class="num-col">Payment</th>
                        <th class="num-col">Mall</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sheet['day_entries'])): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">No party ledger entries recorded on <?= e(format_date_display($isoDate)) ?>.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($sheet['day_entries'] as $row): ?>
                            <?php $isPay = $row['entry_type'] === 'payment'; ?>
                            <tr class="<?= $isPay ? 'row-payment' : '' ?>">
                                <td><strong><?= e($row['party_name']) ?></strong></td>
                                <td><?= $row['bill_no'] ? '<span class="badge badge-mall">' . e($row['bill_no']) . '</span>' : '—' ?></td>
                                <td><?= e($row['farm_name'] ?: '—') ?></td>
                                <td><?= $row['vehicle_no'] ? '<span class="badge badge-vehicle">' . e($row['vehicle_no']) . '</span>' : '—' ?></td>
                                <td>
                                    <?= $isPay ? '<span class="badge badge-payment">' . e($row['payment_method'] ?: 'Payment') . '</span>' : format_weight((float) $row['weight_kg']) . ' kg &times; Rate ' . format_money((float) $row['rate']) ?>
                                </td>
                                <td class="num-col" style="color: var(--success); font-weight: 600;"><?= $isPay ? format_money((float) $row['payment_amount']) : '' ?></td>
                                <td class="num-col" style="color: var(--warning); font-weight: 600;"><?= !$isPay ? format_money((float) $row['mall_amount']) : '' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- Today's Direct Account Transactions (Expenses / Deposits) -->
    <?php if (!empty($sheet['manual_tx'])): ?>
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Today's Direct Account Expenses &amp; Deposits</h2>
        </div>
        <div class="table-wrap">
            <table class="ledger-table">
                <thead>
                    <tr>
                        <th>Account</th>
                        <th>Description</th>
                        <th>Reference</th>
                        <th class="num-col">Money In (+)</th>
                        <th class="num-col">Money Out (-)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sheet['manual_tx'] as $tx): ?>
                        <?php $isIn = $tx['tx_type'] === 'in'; ?>
                        <tr class="<?= $isIn ? 'row-payment' : '' ?>">
                            <td><strong><?= e($tx['account_name']) ?></strong></td>
                            <td><?= e($tx['description']) ?></td>
                            <td style="color: var(--text-muted);"><?= e($tx['reference'] ?: '—') ?></td>
                            <td class="num-col" style="color: var(--success); font-weight: 600;"><?= $isIn ? format_money((float) $tx['amount']) : '' ?></td>
                            <td class="num-col" style="color: var(--danger); font-weight: 600;"><?= !$isIn ? format_money((float) $tx['amount']) : '' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>
</main>

<script src="assets/js/app.js"></script>
</body>
</html>
