<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
require_pin_auth($pdo);

$settings = get_settings($pdo);
$entryId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$mode = ($_GET['mode'] ?? 'single') === 'day' ? 'day' : 'single';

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

$items = [];
$prevBalance = 0.0;
$currentMallTotal = 0.0;
$dayPaymentTotal = 0.0;
$runningBalance = 0.0;
$foundFirst = false;

if ($mode === 'day') {
    foreach ($ledger['entries'] as $r) {
        if ($r['entry_date'] === $entry['entry_date']) {
            if (!$foundFirst) {
                $prevBalance = (float) $r['prev_balance'];
                $foundFirst = true;
            }
            if ($r['entry_type'] === 'mall') {
                $items[] = $r;
                $currentMallTotal += (float) $r['mall_amount'];
            } else {
                $dayPaymentTotal += (float) $r['payment_amount'];
            }
            $runningBalance = (float) $r['running_balance'];
        }
    }
} else {
    foreach ($ledger['entries'] as $r) {
        if ((int) $r['id'] === $entryId) {
            $items[] = $r;
            $prevBalance = (float) $r['prev_balance'];
            $currentMallTotal = (float) $r['mall_amount'];
            $runningBalance = (float) $r['running_balance'];
            break;
        }
    }
}

$totalWeight = 0.0;
foreach ($items as $it) {
    $totalWeight += (float) $it['weight_kg'];
}

$currency = $settings['currency_symbol'] ?: 'Rs.';

function number_to_words_en(float $num): string
{
    $n = (int) round(abs($num));
    if ($n === 0) {
        return 'Zero';
    }
    $ones = [
        '', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine',
        'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen',
        'Seventeen', 'Eighteen', 'Nineteen',
    ];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    $convertChunk = static function (int $v) use ($ones, $tens): string {
        $out = '';
        if ($v >= 100) {
            $out .= $ones[(int) floor($v / 100)] . ' Hundred ';
            $v %= 100;
        }
        if ($v >= 20) {
            $out .= $tens[(int) floor($v / 10)] . ' ';
            $v %= 10;
        }
        if ($v > 0) {
            $out .= $ones[$v] . ' ';
        }
        return trim($out);
    };

    $parts = [];
    if ($n >= 10000000) {
        $parts[] = $convertChunk((int) floor($n / 10000000)) . ' Crore';
        $n %= 10000000;
    }
    if ($n >= 100000) {
        $parts[] = $convertChunk((int) floor($n / 100000)) . ' Lac';
        $n %= 100000;
    }
    if ($n >= 1000) {
        $parts[] = $convertChunk((int) floor($n / 1000)) . ' Thousand';
        $n %= 1000;
    }
    if ($n > 0) {
        $parts[] = $convertChunk($n);
    }

    return ($num < 0 ? 'Minus ' : '') . implode(' ', $parts) . ' Rupees Only';
}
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
            padding: 1.5rem 1rem;
            background: #e2e8f0;
            font-family: 'Calibri', 'Segoe UI', Arial, sans-serif;
            color: #0f172a;
        }
        .toolbar {
            max-width: 840px;
            margin: 0 auto 1rem;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 0.5rem;
        }
        .btn-group {
            display: flex;
            gap: 0.45rem;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.5rem 0.95rem;
            border-radius: 6px;
            font-size: 0.86rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid #94a3b8;
            background: #fff;
            color: #0f172a;
        }
        .btn-active {
            background: #1e293b;
            color: #fff;
            border-color: #1e293b;
        }
        .btn-primary {
            background: #0f766e;
            border-color: #0f766e;
            color: #fff;
        }

        /* Excel-like Sheet Container */
        .excel-sheet {
            max-width: 840px;
            margin: 0 auto;
            background: #fff;
            border: 2px solid #0f172a;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.14);
        }

        table.grid {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        table.grid th,
        table.grid td {
            border: 1px solid #94a3b8;
            padding: 0.48rem 0.65rem;
            font-size: 0.9rem;
            vertical-align: middle;
        }

        /* Top Banner */
        .banner-left {
            background: #f8fafc;
            padding: 0.9rem 1rem !important;
        }
        .company-title {
            font-size: 1.55rem;
            font-weight: 800;
            letter-spacing: 0.01em;
            color: #0f172a;
            margin: 0 0 0.2rem;
            text-transform: uppercase;
        }
        .company-sub {
            font-size: 0.84rem;
            color: #334155;
            line-height: 1.45;
        }
        .banner-right-title {
            background: #0f172a;
            color: #fff;
            font-size: 1.05rem;
            font-weight: 800;
            text-align: center;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            padding: 0.55rem !important;
        }
        .meta-label {
            background: #f1f5f9;
            font-weight: 700;
            color: #334155;
            width: 38%;
        }
        .meta-val {
            font-weight: 700;
            color: #0f172a;
        }

        /* Section Bar */
        .section-head {
            background: #e2e8f0;
            font-weight: 800;
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #1e293b;
        }

        /* Items Table Header */
        .items-head th {
            background: #1e293b;
            color: #fff;
            font-weight: 700;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            border-color: #334155 !important;
        }

        .num {
            text-align: right !important;
            font-variant-numeric: tabular-nums;
        }
        .center {
            text-align: center !important;
        }
        .zebra:nth-child(even) {
            background: #f8fafc;
        }
        .total-row td {
            background: #f1f5f9;
            font-weight: 800;
            border-top: 2px solid #0f172a !important;
            border-bottom: 2px solid #0f172a !important;
        }

        .net-row td {
            background: #dcfce7;
            color: #14532d;
            font-weight: 800;
            font-size: 1rem !important;
            border-top: 2px solid #0f172a !important;
        }

        .words-box {
            background: #f8fafc;
            vertical-align: top !important;
        }

        .sig-cell {
            height: 68px;
            vertical-align: bottom !important;
            text-align: center;
            font-size: 0.8rem;
            font-weight: 700;
            color: #475569;
        }

        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .excel-sheet { box-shadow: none; max-width: 100%; }
            .banner-right-title, .items-head th {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .net-row td, .section-head, .total-row td {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>

<div class="toolbar">
    <a href="index.php?party_id=<?= (int) $entry['party_id'] ?>" class="btn">&larr; Back to Ledger</a>
    <div class="btn-group">
        <a href="bill.php?id=<?= $entryId ?>&mode=single" class="btn <?= $mode === 'single' ? 'btn-active' : '' ?>">Single Entry Bill</a>
        <a href="bill.php?id=<?= $entryId ?>&mode=day" class="btn <?= $mode === 'day' ? 'btn-active' : '' ?>">Full Day Bill (<?= e(format_date_display($entry['entry_date'])) ?>)</a>
        <button type="button" onclick="window.print()" class="btn btn-primary">Print / Save PDF</button>
    </div>
</div>

<div class="excel-sheet">
    <!-- Header Grid -->
    <table class="grid">
        <tr>
            <td colspan="4" rowspan="4" class="banner-left">
                <h1 class="company-title"><?= e($settings['company_name']) ?></h1>
                <div class="company-sub">
                    <?php if ($settings['company_tagline']): ?>
                        <div><?= e($settings['company_tagline']) ?></div>
                    <?php endif; ?>
                    <?php if ($settings['company_phone']): ?>
                        <div><strong>Phone:</strong> <?= e($settings['company_phone']) ?></div>
                    <?php endif; ?>
                    <?php if ($settings['company_address']): ?>
                        <div><strong>Address:</strong> <?= e($settings['company_address']) ?></div>
                    <?php endif; ?>
                </div>
            </td>
            <td colspan="3" class="banner-right-title">Sales Invoice / Bill</td>
        </tr>
        <tr>
            <td class="meta-label">Bill No:</td>
            <td colspan="2" class="meta-val"><?= e($mode === 'day' ? 'DAY-' . format_date_display($entry['entry_date']) : ($entry['bill_no'] ?: 'INV-' . $entry['id'])) ?></td>
        </tr>
        <tr>
            <td class="meta-label">Date:</td>
            <td colspan="2" class="meta-val"><?= e(format_date_display($entry['entry_date'])) ?></td>
        </tr>
        <tr>
            <td class="meta-label">Bill Type:</td>
            <td colspan="2" class="meta-val"><?= $mode === 'day' ? 'Day Summary Bill' : 'Single Dispatch' ?></td>
        </tr>

        <!-- Party & Dispatch Info -->
        <tr>
            <td colspan="4" class="section-head">Party / Customer Details</td>
            <td colspan="3" class="section-head">Dispatch &amp; Transport</td>
        </tr>
        <tr>
            <td class="meta-label">Party Name:</td>
            <td colspan="3" class="meta-val"><?= e($party['name'] ?? 'Customer') ?></td>
            <td class="meta-label">Farm Name:</td>
            <td colspan="2" class="meta-val"><?= e($mode === 'single' ? ($entry['farm_name'] ?: '—') : 'Multiple / Listed Below') ?></td>
        </tr>
        <tr>
            <td class="meta-label">Phone / Addr:</td>
            <td colspan="3">
                <?= e(trim(($party['phone'] ?? '') . ' ' . ($party['address'] ?? '')) ?: '—') ?>
            </td>
            <td class="meta-label">Vehicle No.:</td>
            <td colspan="2" class="meta-val"><?= e($mode === 'single' ? ($entry['vehicle_no'] ?: '—') : 'Listed Below') ?></td>
        </tr>

        <!-- Items Header -->
        <tr class="items-head">
            <th class="center" style="width: 6%;">Sr#</th>
            <th style="width: 13%;">Date</th>
            <th style="width: 24%;">Farm Name</th>
            <th style="width: 15%;">Vehicle No.</th>
            <th class="num" style="width: 14%;">Weight (KG)</th>
            <th class="num" style="width: 12%;">Rate (<?= e($currency) ?>)</th>
            <th class="num" style="width: 16%;">Mall (<?= e($currency) ?>)</th>
        </tr>

        <?php $sr = 1; foreach ($items as $it): ?>
            <tr class="zebra">
                <td class="center"><?= $sr++ ?></td>
                <td><?= e(format_date_display($it['entry_date'])) ?></td>
                <td><strong><?= e($it['farm_name'] ?: 'Goods / Mall') ?></strong></td>
                <td><?= e($it['vehicle_no'] ?: '—') ?></td>
                <td class="num"><?= format_weight((float) $it['weight_kg']) ?></td>
                <td class="num"><?= format_money((float) $it['rate']) ?></td>
                <td class="num"><strong><?= format_money((float) $it['mall_amount']) ?></strong></td>
            </tr>
        <?php endforeach; ?>

        <?php for ($pad = count($items); $pad < 3; $pad++): ?>
            <tr class="zebra">
                <td class="center">&nbsp;</td>
                <td></td>
                <td></td>
                <td></td>
                <td></td>
                <td></td>
                <td></td>
            </tr>
        <?php endfor; ?>

        <!-- Total Row -->
        <tr class="total-row">
            <td colspan="4" class="num">Total (Current Bill):</td>
            <td class="num"><?= format_weight($totalWeight) ?> kg</td>
            <td class="center">—</td>
            <td class="num"><?= e($currency) ?> <?= format_money($currentMallTotal) ?></td>
        </tr>

        <!-- Bottom Reconciliation & Words -->
        <tr>
            <td colspan="4" rowspan="<?= $dayPaymentTotal > 0 ? 4 : 3 ?>" class="words-box">
                <div style="font-size: 0.76rem; font-weight: 700; text-transform: uppercase; color: #64748b; margin-bottom: 0.25rem;">
                    Current Bill In Words:
                </div>
                <div style="font-weight: 700; color: #0f172a; margin-bottom: 0.65rem;">
                    <?= e(number_to_words_en($currentMallTotal)) ?>
                </div>
                <?php if ($entry['notes'] !== ''): ?>
                    <div style="font-size: 0.82rem; color: #334155;">
                        <strong>Remarks:</strong> <?= e($entry['notes']) ?>
                    </div>
                <?php endif; ?>
            </td>
            <td colspan="2" class="meta-label">Previous Balance (Sabqa):</td>
            <td class="num meta-val"><?= e($currency) ?> <?= format_money($prevBalance) ?></td>
        </tr>
        <tr>
            <td colspan="2" class="meta-label">Current Bill (Mall):</td>
            <td class="num meta-val">+ <?= e($currency) ?> <?= format_money($currentMallTotal) ?></td>
        </tr>
        <?php if ($dayPaymentTotal > 0): ?>
        <tr>
            <td colspan="2" class="meta-label">Payment Received:</td>
            <td class="num meta-val" style="color: #15803d;">- <?= e($currency) ?> <?= format_money($dayPaymentTotal) ?></td>
        </tr>
        <?php endif; ?>
        <tr class="net-row">
            <td colspan="2">Net Balance (Kul Raqam):</td>
            <td class="num"><?= e($currency) ?> <?= format_money($runningBalance) ?></td>
        </tr>

        <!-- Signatures -->
        <tr>
            <td colspan="2" class="sig-cell">Prepared By</td>
            <td colspan="3" class="sig-cell">Receiver / Driver Signature</td>
            <td colspan="2" class="sig-cell">Authorized Signature</td>
        </tr>
    </table>
</div>

</body>
</html>
