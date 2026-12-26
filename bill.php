<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
require_pin_auth($pdo);
$settings = get_settings($pdo);
$entryId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

$stmt = $pdo->prepare('SELECT * FROM ledger_entries WHERE id = :id');
$stmt->execute([':id' => $entryId]);
$entry = $stmt->fetch();

if (!$entry) {
    http_response_code(404);
    echo 'Bill not found.';
    exit;
}

$ledger = get_ledger_with_balances($pdo, (int) $entry['party_id']);
$party = $ledger['party'];
$targetRow = null;
foreach ($ledger['entries'] as $r) {
    if ((int) $r['id'] === $entryId) {
        $targetRow = $r;
        break;
    }
}

$prevBalance = (float) ($targetRow['prev_balance'] ?? 0);
$runningBalance = (float) ($targetRow['running_balance'] ?? 0);
$currency = $settings['currency_symbol'] ?: 'Rs.';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bill <?= e($entry['bill_no'] ?: '#' . $entry['id']) ?> — <?= e($settings['company_name']) ?></title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 2rem 1rem;
            background: #f1f5f9;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            color: #0f172a;
        }
        .toolbar {
            max-width: 780px;
            margin: 0 auto 1rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.55rem 1rem;
            border-radius: 8px;
            font-size: 0.88rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #0f172a;
        }
        .btn-primary {
            background: #0f766e;
            border-color: #0f766e;
            color: #fff;
        }
        .invoice {
            max-width: 780px;
            margin: 0 auto;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 2.25rem;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.08);
        }
        .inv-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #0f766e;
            padding-bottom: 1.25rem;
            margin-bottom: 1.5rem;
        }
        .company-name {
            font-size: 1.6rem;
            font-weight: 800;
            color: #0f172a;
            margin: 0 0 0.25rem;
        }
        .company-meta {
            font-size: 0.85rem;
            color: #475569;
            line-height: 1.5;
        }
        .bill-badge {
            text-align: right;
        }
        .bill-badge h2 {
            margin: 0 0 0.35rem;
            font-size: 1.35rem;
            color: #0f766e;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }
        .bill-meta {
            font-size: 0.88rem;
            color: #334155;
            line-height: 1.6;
        }
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.25rem;
            margin-bottom: 1.5rem;
        }
        .info-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 0.9rem 1.1rem;
        }
        .info-box h4 {
            margin: 0 0 0.45rem;
            font-size: 0.74rem;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #64748b;
        }
        .info-box p {
            margin: 0.2rem 0;
            font-size: 0.9rem;
        }
        table.items {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 1.5rem;
        }
        table.items th {
            background: #0f172a;
            color: #fff;
            padding: 0.75rem 0.9rem;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            text-align: left;
        }
        table.items td {
            padding: 0.9rem;
            border-bottom: 1px solid #e2e8f0;
            font-size: 0.95rem;
        }
        .num {
            text-align: right !important;
            font-variant-numeric: tabular-nums;
        }
        .summary-wrap {
            display: flex;
            justify-content: flex-end;
            margin-bottom: 2.25rem;
        }
        .summary-table {
            width: 320px;
            border-collapse: collapse;
        }
        .summary-table td {
            padding: 0.48rem 0.6rem;
            font-size: 0.92rem;
            border-bottom: 1px solid #e2e8f0;
        }
        .summary-table tr.total td {
            font-size: 1.08rem;
            font-weight: 800;
            background: #f0fdfa;
            color: #0f766e;
            border-top: 2px solid #0f766e;
            border-bottom: 2px solid #0f766e;
        }
        .signatures {
            display: flex;
            justify-content: space-between;
            margin-top: 3rem;
            padding-top: 1rem;
        }
        .sig-line {
            width: 200px;
            border-top: 1px solid #94a3b8;
            text-align: center;
            padding-top: 0.4rem;
            font-size: 0.8rem;
            color: #64748b;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .invoice { box-shadow: none; border: none; padding: 0.5rem; }
        }
    </style>
</head>
<body>

<div class="toolbar">
    <a href="index.php?party_id=<?= (int) $entry['party_id'] ?>" class="btn">&larr; Back to Ledger</a>
    <button type="button" onclick="window.print()" class="btn btn-primary">Print / Save PDF</button>
</div>

<div class="invoice">
    <div class="inv-header">
        <div>
            <h1 class="company-name"><?= e($settings['company_name']) ?></h1>
            <div class="company-meta">
                <?php if ($settings['company_tagline']): ?>
                    <div><?= e($settings['company_tagline']) ?></div>
                <?php endif; ?>
                <?php if ($settings['company_phone']): ?>
                    <div>Phone: <?= e($settings['company_phone']) ?></div>
                <?php endif; ?>
                <?php if ($settings['company_address']): ?>
                    <div><?= e($settings['company_address']) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="bill-badge">
            <h2>Sales Bill / Invoice</h2>
            <div class="bill-meta">
                <div><strong>Bill No:</strong> <?= e($entry['bill_no'] ?: 'INV-' . $entry['id']) ?></div>
                <div><strong>Date:</strong> <?= e(format_date_display($entry['entry_date'])) ?></div>
            </div>
        </div>
    </div>

    <div class="info-grid">
        <div class="info-box">
            <h4>Bill To (Party / Customer)</h4>
            <p><strong><?= e($party['name'] ?? 'Customer') ?></strong></p>
            <?php if (!empty($party['phone'])): ?>
                <p>Phone: <?= e($party['phone']) ?></p>
            <?php endif; ?>
            <?php if (!empty($party['address'])): ?>
                <p><?= e($party['address']) ?></p>
            <?php endif; ?>
        </div>

        <div class="info-box">
            <h4>Dispatch &amp; Transport Details</h4>
            <p><strong>Farm Name:</strong> <?= e($entry['farm_name'] ?: '—') ?></p>
            <p><strong>Vehicle No:</strong> <?= e($entry['vehicle_no'] ?: '—') ?></p>
            <?php if ($entry['notes'] !== ''): ?>
                <p><strong>Notes:</strong> <?= e($entry['notes']) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <table class="items">
        <thead>
            <tr>
                <th>#</th>
                <th>Description / Particulars</th>
                <th class="num">Weight (KG)</th>
                <th class="num">Rate (<?= e($currency) ?>)</th>
                <th class="num">Amount (<?= e($currency) ?>)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>1</td>
                <td>
                    <strong>Mall / Goods Supply</strong>
                    <?php if ($entry['farm_name']): ?>
                        <div style="font-size: 0.82rem; color: #64748b;">Farm: <?= e($entry['farm_name']) ?></div>
                    <?php endif; ?>
                </td>
                <td class="num"><?= format_weight((float) $entry['weight_kg']) ?> kg</td>
                <td class="num"><?= format_money((float) $entry['rate']) ?></td>
                <td class="num"><strong><?= format_money((float) $entry['mall_amount']) ?></strong></td>
            </tr>
        </tbody>
    </table>

    <div class="summary-wrap">
        <table class="summary-table">
            <tr>
                <td>Previous Balance (Sabqa Raqam)</td>
                <td class="num"><?= e($currency) ?> <?= format_money($prevBalance) ?></td>
            </tr>
            <tr>
                <td>Current Bill (Mall)</td>
                <td class="num">+ <?= e($currency) ?> <?= format_money((float) $entry['mall_amount']) ?></td>
            </tr>
            <tr class="total">
                <td>Net Balance (Kul Raqam)</td>
                <td class="num"><?= e($currency) ?> <?= format_money($runningBalance) ?></td>
            </tr>
        </table>
    </div>

    <div class="signatures">
        <div class="sig-line">Receiver's Signature</div>
        <div class="sig-line">Authorized Signature</div>
    </div>
</div>

</body>
</html>
