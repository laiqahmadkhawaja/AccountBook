<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
require_pin_auth($pdo);
$settings = get_settings($pdo);
$accountId = isset($_GET['account_id']) ? (int) $_GET['account_id'] : 1;

$filters = [
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
    'tx_type' => $_GET['tx_type'] ?? '',
    'q' => $_GET['q'] ?? '',
];

$statement = get_account_statement($pdo, $accountId, $filters);
$account = $statement['account'];
$transactions = $statement['transactions'];
$summary = $statement['summary'];
$currency = $settings['currency_symbol'] ?: 'Rs.';
$paperSize = in_array(strtoupper((string) ($_GET['size'] ?? '')), ['A4', 'A5'], true)
    ? strtoupper((string) $_GET['size'])
    : (($settings['print_paper_size'] ?? 'A4') === 'A5' ? 'A5' : 'A4');
$baseQs = http_build_query(array_filter([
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
    <title>Account Statement — <?= e($account['name'] ?? '') ?></title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 1.5rem; font-family: 'Segoe UI', Roboto, sans-serif; color: #0f172a; background: #f8fafc; }
        .toolbar { max-width: 960px; margin: 0 auto 1rem; display: flex; justify-content: space-between; }
        .btn { padding: 0.5rem 1rem; border-radius: 7px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; font-weight: 600; text-decoration: none; cursor: pointer; }
        .btn-primary { background: #0f766e; color: #fff; border-color: #0f766e; }
        .sheet { max-width: 960px; margin: 0 auto; background: #fff; padding: 1.75rem; border: 1px solid #e2e8f0; }
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #0f172a; padding-bottom: 0.85rem; margin-bottom: 1rem; }
        h1 { margin: 0; font-size: 1.35rem; }
        table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
        th, td { border: 1px solid #cbd5e1; padding: 0.45rem 0.6rem; }
        th { background: #f1f5f9; text-align: left; font-weight: 700; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .btn-active { background: #1e293b; color: #fff; border-color: #1e293b; }
        @page { size: <?= $paperSize ?> portrait; margin: <?= $paperSize === 'A5' ? '6mm' : '10mm' ?>; }
        body.paper-a5 .toolbar, body.paper-a5 .sheet { max-width: 560px; }
        body.paper-a5 .sheet { padding: 1rem; }
        body.paper-a5 h1 { font-size: 1.05rem; }
        body.paper-a5 table { font-size: 0.72rem; }
        body.paper-a5 th, body.paper-a5 td { padding: 0.28rem 0.35rem; }
        @media print { body { background: #fff; padding: 0; color: #000 !important; } .sheet, .sheet * { color: #000 !important; border-color: #000 !important; } .toolbar { display: none; } .sheet { border: none; padding: 0; } }
    </style>
</head>
<body class="paper-<?= strtolower($paperSize) ?>">
<div class="toolbar">
    <a href="accounts.php?account_id=<?= $accountId ?>" class="btn">&larr; Back</a>
    <div style="display: flex; gap: 0.4rem;">
        <a href="print_account.php?<?= e($baseQs) ?>&size=A4" class="btn <?= $paperSize === 'A4' ? 'btn-active' : '' ?>">A4</a>
        <a href="print_account.php?<?= e($baseQs) ?>&size=A5" class="btn <?= $paperSize === 'A5' ? 'btn-active' : '' ?>">A5</a>
        <button onclick="window.print()" class="btn btn-primary">Print Statement (<?= $paperSize ?>)</button>
    </div>
</div>
<div class="sheet">
    <div class="header">
        <div>
            <h1><?= e($settings['company_name']) ?></h1>
            <div style="font-size: 0.88rem; color: #475569;">
                Account Statement: <strong><?= e($account['name'] ?? '') ?></strong>
                <?= !empty($account['account_number']) ? '(' . e($account['account_number']) . ')' : '' ?>
            </div>
        </div>
        <div style="text-align: right; font-size: 0.84rem;">
            <div>Printed: <?= date('d-m-Y') ?></div>
            <div>Closing Balance: <strong><?= e($currency) ?> <?= format_money($summary['closing_balance']) ?></strong></div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Description</th>
                <th>Reference</th>
                <th class="num">Money In (+)</th>
                <th class="num">Money Out (-)</th>
                <th class="num">Balance</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td colspan="3"><strong>Opening Balance</strong></td>
                <td class="num"></td>
                <td class="num"></td>
                <td class="num"><strong><?= format_money($summary['period_opening_balance']) ?></strong></td>
            </tr>
            <?php foreach ($transactions as $tx): ?>
                <?php $isIn = $tx['tx_type'] === 'in'; ?>
                <tr>
                    <td><?= e(format_date_display($tx['tx_date'])) ?></td>
                    <td><?= e($tx['description']) ?></td>
                    <td><?= e($tx['reference']) ?></td>
                    <td class="num"><?= $isIn ? format_money((float) $tx['in_amount']) : '' ?></td>
                    <td class="num"><?= !$isIn ? format_money((float) $tx['out_amount']) : '' ?></td>
                    <td class="num"><strong><?= format_money((float) $tx['running_balance']) ?></strong></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr style="background: #f1f5f9; font-weight: 700;">
                <td colspan="3" style="text-align: right;">Totals:</td>
                <td class="num"><?= format_money($summary['total_in']) ?></td>
                <td class="num"><?= format_money($summary['total_out']) ?></td>
                <td class="num"><?= format_money($summary['closing_balance']) ?></td>
            </tr>
        </tfoot>
    </table>
</div>
</body>
</html>
