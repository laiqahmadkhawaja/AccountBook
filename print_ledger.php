<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
require_pin_auth($pdo);
$settings = get_settings($pdo);
$parties = get_parties($pdo);
$partyId = isset($_GET['party_id']) ? (int) $_GET['party_id'] : (int) ($parties[0]['id'] ?? 1);

$filters = [
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
    'type' => $_GET['type'] ?? '',
    'q' => $_GET['q'] ?? '',
];

$ledger = get_ledger_with_balances($pdo, $partyId, $filters);
$party = $ledger['party'];
$entries = $ledger['entries'];
$summary = $ledger['summary'];
$currency = $settings['currency_symbol'] ?: 'Rs.';
$paperSize = in_array(strtoupper((string) ($_GET['size'] ?? '')), ['A4', 'A5'], true)
    ? strtoupper((string) $_GET['size'])
    : (($settings['print_paper_size'] ?? 'A4') === 'A5' ? 'A5' : 'A4');
$baseQs = http_build_query(array_filter([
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
    <title>Ledger Statement — <?= e($party['name'] ?? '') ?></title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 1.5rem;
            font-family: 'Segoe UI', Roboto, sans-serif;
            color: #0f172a;
            background: #f8fafc;
        }
        .toolbar {
            max-width: 1000px;
            margin: 0 auto 1rem;
            display: flex;
            justify-content: space-between;
        }
        .btn {
            padding: 0.5rem 1rem;
            border-radius: 7px;
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #0f172a;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }
        .btn-primary { background: #0f766e; color: #fff; border-color: #0f766e; }
        .sheet {
            max-width: 1000px;
            margin: 0 auto;
            background: #fff;
            padding: 1.75rem;
            border: 1px solid #e2e8f0;
        }
        .header {
            display: flex;
            justify-content: space-between;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 0.85rem;
            margin-bottom: 1rem;
        }
        h1 { margin: 0; font-size: 1.35rem; }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.84rem;
        }
        th, td {
            border: 1px solid #cbd5e1;
            padding: 0.45rem 0.6rem;
        }
        th {
            background: #f1f5f9;
            text-align: left;
            font-weight: 700;
        }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .btn-active { background: #1e293b; color: #fff; border-color: #1e293b; }
        @page { size: <?= $paperSize ?> portrait; margin: <?= $paperSize === 'A5' ? '6mm' : '10mm' ?>; }
        body.paper-a5 .toolbar, body.paper-a5 .sheet { max-width: 560px; }
        body.paper-a5 .sheet { padding: 1rem; }
        body.paper-a5 h1 { font-size: 1.05rem; }
        body.paper-a5 table { font-size: 0.72rem; }
        body.paper-a5 th, body.paper-a5 td { padding: 0.28rem 0.35rem; }
        @media print {
            body { background: #fff; padding: 0; color: #000 !important; }
            .sheet, .sheet * { color: #000 !important; border-color: #000 !important; }
            .toolbar { display: none; }
            .sheet { border: none; padding: 0; }
        }
    </style>
</head>
<body class="paper-<?= strtolower($paperSize) ?>">
<div class="toolbar no-print" style="flex-wrap: wrap; gap: 0.5rem;">
    <a href="index.php?party_id=<?= $partyId ?>" class="btn" style="white-space: nowrap; flex-shrink: 0;">&larr; Back</a>
    <div style="display: flex; gap: 0.4rem; flex-wrap: wrap;">
        <a href="print_ledger.php?<?= e($baseQs) ?>&size=A4" class="btn <?= $paperSize === 'A4' ? 'btn-active' : '' ?>">A4</a>
        <a href="print_ledger.php?<?= e($baseQs) ?>&size=A5" class="btn <?= $paperSize === 'A5' ? 'btn-active' : '' ?>">A5</a>
        <button type="button" onclick="nativeLedgerExport('downloadPdf')" class="btn btn-primary">Download PDF</button>
        <button type="button" onclick="nativeLedgerExport('sharePdf')" class="btn">Share PDF</button>
        <button type="button" onclick="nativeLedgerExport('shareImage')" class="btn">Share Image</button>
        <button type="button" onclick="window.print()" class="btn">Print (<?= $paperSize ?>)</button>
    </div>
</div>
<script src="assets/js/preview_fit.js"></script>
<script>
function nativeLedgerExport(fn) {
    var name = 'Ledger_<?= e(preg_replace('/[^a-zA-Z0-9_-]/', '_', $party['name'] ?? 'Party')) ?>';
    if (window.AccountBookAndroid && typeof window.AccountBookAndroid[fn] === 'function') {
        window.AccountBookAndroid[fn](name);
    } else if (window.AccountBookAndroid) {
        alert('Please install the latest APK update from GitHub Releases to use Download PDF / Share.');
    } else {
        window.print();
    }
}
</script>
<div class="sheet">
    <div class="header">
        <div>
            <h1><?= e($settings['company_name']) ?></h1>
            <div style="font-size: 0.85rem; color: #475569;">
                Ledger Statement: <strong><?= e($party['name'] ?? '') ?></strong>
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
                <th>Bill #</th>
                <th>Farm Name</th>
                <th>Vehicle No.</th>
                <th>Particulars</th>
                <th class="num">Payment</th>
                <th class="num">Mall</th>
                <th class="num">Raqam</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td colspan="5"><strong>Opening Balance</strong></td>
                <td class="num"></td>
                <td class="num"></td>
                <td class="num"><strong><?= format_money($summary['period_opening_balance']) ?></strong></td>
            </tr>
            <?php foreach ($entries as $row): ?>
                <?php $isPay = $row['entry_type'] === 'payment'; ?>
                <tr>
                    <td><?= e(format_date_display($row['entry_date'])) ?></td>
                    <td><?= e($row['bill_no']) ?></td>
                    <td><?= e($row['farm_name']) ?></td>
                    <td><?= e($row['vehicle_no']) ?></td>
                    <td>
                        <?= $isPay ? e($row['payment_method']) : format_weight((float) $row['weight_kg']) . ' Rate ' . format_money((float) $row['rate']) ?>
                    </td>
                    <td class="num"><?= $isPay ? format_money((float) $row['payment_amount']) : '' ?></td>
                    <td class="num"><?= !$isPay ? format_money((float) $row['mall_amount']) : '' ?></td>
                    <td class="num"><strong><?= format_money((float) $row['running_balance']) ?></strong></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr style="background: #f1f5f9; font-weight: 700;">
                <td colspan="5" style="text-align: right;">Totals:</td>
                <td class="num"><?= format_money($summary['total_payment']) ?></td>
                <td class="num"><?= format_money($summary['total_mall']) ?></td>
                <td class="num"><?= format_money($summary['closing_balance']) ?></td>
            </tr>
        </tfoot>
    </table>
</div>
</body>
</html>
