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
$defaultPaper = strtoupper((string) ($settings['print_paper_size'] ?? 'A4'));
if (!in_array($defaultPaper, ['A4', 'A5', 'THERMAL'], true)) {
    $defaultPaper = 'A4';
}
$paperSize = in_array(strtoupper((string) ($_GET['size'] ?? '')), ['A4', 'A5', 'THERMAL'], true)
    ? strtoupper((string) $_GET['size'])
    : $defaultPaper;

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
$billNoDisplay = $mode === 'day'
    ? 'DAY-' . format_date_display($entry['entry_date'])
    : ($entry['bill_no'] ?: 'INV-' . $entry['id']);

function number_to_words_en(float $num): string
{
    $n = (int) round(abs($num));
    if ($n === 0) {
        return 'Zero Rupees Only';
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
    <title>Bill <?= e($billNoDisplay) ?> — <?= e($settings['company_name']) ?></title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 1.5rem 1rem;
            background: #e2e8f0;
            font-family: 'Calibri', 'Segoe UI', Arial, sans-serif;
            color: #000000;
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
            flex-wrap: wrap;
            gap: 0.45rem;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.5rem 0.9rem;
            border-radius: 6px;
            font-size: 0.85rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid #94a3b8;
            background: #fff;
            color: #000;
        }
        .btn-active {
            background: #000;
            color: #fff;
            border-color: #000;
        }
        .btn-primary {
            background: #0f766e;
            border-color: #0f766e;
            color: #fff;
        }

        /* Excel-like Sheet Container (Pure Black Font) */
        .excel-sheet {
            max-width: 840px;
            margin: 0 auto;
            background: #fff;
            border: 2px solid #000000;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.14);
            color: #000000;
        }
        .excel-sheet * {
            color: #000000;
        }

        table.grid {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        table.grid th,
        table.grid td {
            border: 1px solid #000000;
            padding: 0.48rem 0.65rem;
            font-size: 0.9rem;
            vertical-align: middle;
            color: #000000;
        }

        .banner-left {
            background: #ffffff;
            padding: 0.9rem 1rem !important;
        }
        .company-title {
            font-size: 1.55rem;
            font-weight: 800;
            letter-spacing: 0.01em;
            color: #000000;
            margin: 0 0 0.2rem;
            text-transform: uppercase;
        }
        .company-sub {
            font-size: 0.85rem;
            color: #000000;
            line-height: 1.45;
        }
        .banner-right-title {
            background: #000000;
            color: #ffffff !important;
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
            width: 38%;
        }
        .meta-val {
            font-weight: 700;
        }

        .section-head {
            background: #e2e8f0;
            font-weight: 800;
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .items-head th {
            background: #000000;
            color: #ffffff !important;
            font-weight: 700;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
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
            border-top: 2px solid #000000 !important;
            border-bottom: 2px solid #000000 !important;
        }

        .net-row td {
            background: #e2e8f0;
            font-weight: 800;
            font-size: 1rem !important;
            border-top: 2px solid #000000 !important;
        }

        .words-box {
            background: #ffffff;
            vertical-align: top !important;
        }

        .sig-cell {
            height: 68px;
            vertical-align: bottom !important;
            text-align: center;
            font-size: 0.8rem;
            font-weight: 700;
        }

        /* Thermal 80mm POS Receipt */
        .thermal-sheet {
            width: 80mm;
            max-width: 302px;
            margin: 0 auto;
            background: #fff;
            padding: 10px 10px 14px;
            border: 1px solid #000;
            color: #000000;
            font-family: 'Consolas', 'Courier New', monospace;
            font-size: 12px;
            line-height: 1.35;
            box-shadow: 0 10px 24px rgba(0, 0, 0, 0.14);
        }
        .thermal-sheet * {
            color: #000000 !important;
        }
        .t-center { text-align: center; }
        .t-title {
            font-size: 15px;
            font-weight: 800;
            text-transform: uppercase;
            margin: 0 0 2px;
        }
        .t-div {
            border-top: 1px dashed #000;
            margin: 6px 0;
        }
        .t-div-solid {
            border-top: 2px solid #000;
            margin: 6px 0;
        }
        .t-row {
            display: flex;
            justify-content: space-between;
            gap: 6px;
        }
        .t-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
        }
        .t-table th, .t-table td {
            padding: 3px 2px;
            border-bottom: 1px dashed #000;
            text-align: left;
            vertical-align: top;
        }
        .t-table th.num, .t-table td.num {
            text-align: right;
        }
        .t-net {
            font-size: 14px;
            font-weight: 800;
        }

        @page {
            <?php if ($paperSize === 'THERMAL'): ?>
            size: 80mm auto;
            margin: 2mm;
            <?php else: ?>
            size: <?= $paperSize ?> portrait;
            margin: <?= $paperSize === 'A5' ? '6mm' : '10mm' ?>;
            <?php endif; ?>
        }

        body.paper-a5 .toolbar,
        body.paper-a5 .excel-sheet {
            max-width: 560px;
        }
        body.paper-a5 .company-title {
            font-size: 1.15rem;
        }
        body.paper-a5 .company-sub {
            font-size: 0.74rem;
        }
        body.paper-a5 .banner-right-title {
            font-size: 0.85rem;
            padding: 0.35rem !important;
        }
        body.paper-a5 table.grid th,
        body.paper-a5 table.grid td {
            padding: 0.28rem 0.4rem;
            font-size: 0.76rem;
        }
        body.paper-a5 .net-row td {
            font-size: 0.85rem !important;
        }
        body.paper-a5 .sig-cell {
            height: 46px;
            font-size: 0.7rem;
        }

        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .excel-sheet, .thermal-sheet { box-shadow: none; }
            .thermal-sheet { border: none; width: 100%; max-width: 80mm; padding: 2mm; }
            .banner-right-title, .items-head th, .net-row td, .section-head, .total-row td {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body class="paper-<?= strtolower($paperSize) ?>">

<div class="toolbar no-print">
    <a href="index.php?party_id=<?= (int) $entry['party_id'] ?>" class="btn">&larr; Back to Ledger</a>
    <div class="btn-group" style="flex-wrap:wrap;">
        <a href="bill.php?id=<?= $entryId ?>&mode=single&size=<?= $paperSize ?>" class="btn <?= $mode === 'single' ? 'btn-active' : '' ?>">Single Bill</a>
        <a href="bill.php?id=<?= $entryId ?>&mode=day&size=<?= $paperSize ?>" class="btn <?= $mode === 'day' ? 'btn-active' : '' ?>">Full Day (<?= e(format_date_display($entry['entry_date'])) ?>)</a>
        <a href="bill.php?id=<?= $entryId ?>&mode=<?= $mode ?>&size=A4" class="btn <?= $paperSize === 'A4' ? 'btn-active' : '' ?>">A4</a>
        <a href="bill.php?id=<?= $entryId ?>&mode=<?= $mode ?>&size=A5" class="btn <?= $paperSize === 'A5' ? 'btn-active' : '' ?>">A5</a>
        <a href="bill.php?id=<?= $entryId ?>&mode=<?= $mode ?>&size=THERMAL" class="btn <?= $paperSize === 'THERMAL' ? 'btn-active' : '' ?>">Thermal</a>
        <button type="button" onclick="nativeExport('downloadPdf')" class="btn btn-primary">Download PDF</button>
        <button type="button" onclick="nativeExport('sharePdf')" class="btn">Share PDF</button>
        <button type="button" onclick="nativeExport('shareImage')" class="btn">Share Image</button>
        <button type="button" onclick="window.print()" class="btn">Print</button>
    </div>
</div>
<script src="assets/js/preview_fit.js"></script>
<script>
function nativeExport(fn) {
    var name = 'Bill_<?= e($entry['bill_no'] ?: ('ID_' . $entryId)) ?>_<?= e($mode) ?>';
    if (window.AccountBookAndroid && typeof window.AccountBookAndroid[fn] === 'function') {
        window.AccountBookAndroid[fn](name);
    } else if (window.AccountBookAndroid) {
        alert('Please install the latest APK update from GitHub Releases to use Download PDF / Share.');
    } else {
        window.print();
    }
}
</script>

<?php if ($paperSize === 'THERMAL'): ?>
<div class="thermal-sheet">
    <div class="t-center">
        <div class="t-title"><?= e($settings['company_name']) ?></div>
        <?php if ($settings['company_tagline']): ?>
            <div><?= e($settings['company_tagline']) ?></div>
        <?php endif; ?>
        <?php if ($settings['company_phone']): ?>
            <div>Ph: <?= e($settings['company_phone']) ?></div>
        <?php endif; ?>
        <?php if ($settings['company_address']): ?>
            <div><?= e($settings['company_address']) ?></div>
        <?php endif; ?>
    </div>

    <div class="t-div-solid"></div>
    <div class="t-center" style="font-weight: 800;">SALES RECEIPT / BILL</div>
    <div class="t-div"></div>

    <div class="t-row"><span><strong>Bill #:</strong></span><span><?= e($billNoDisplay) ?></span></div>
    <div class="t-row"><span><strong>Date:</strong></span><span><?= e(format_date_display($entry['entry_date'])) ?></span></div>
    <div class="t-row"><span><strong>Party:</strong></span><span><strong><?= e($party['name'] ?? 'Customer') ?></strong></span></div>

    <div class="t-div"></div>

    <table class="t-table">
        <thead>
            <tr>
                <th>Item / Farm</th>
                <th class="num">KG</th>
                <th class="num">Rate</th>
                <th class="num">Mall</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $it): ?>
                <tr>
                    <td>
                        <strong><?= e($it['farm_name'] ?: 'Mall') ?></strong>
                        <?php if ($it['vehicle_no']): ?>
                            <div>Veh: <?= e($it['vehicle_no']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="num"><?= format_weight((float) $it['weight_kg']) ?></td>
                    <td class="num"><?= format_money((float) $it['rate']) ?></td>
                    <td class="num"><strong><?= format_money((float) $it['mall_amount']) ?></strong></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="t-div"></div>
    <div class="t-row"><span>Total Weight:</span><span><strong><?= format_weight($totalWeight) ?> kg</strong></span></div>
    <div class="t-row"><span>Previous Balance:</span><span><?= e($currency) ?> <?= format_money($prevBalance) ?></span></div>
    <div class="t-row"><span>Current Bill:</span><span>+ <?= e($currency) ?> <?= format_money($currentMallTotal) ?></span></div>
    <?php if ($dayPaymentTotal > 0): ?>
        <div class="t-row"><span>Payment Recv:</span><span>- <?= e($currency) ?> <?= format_money($dayPaymentTotal) ?></span></div>
    <?php endif; ?>
    <div class="t-div-solid"></div>
    <div class="t-row t-net"><span>NET BALANCE:</span><span><?= e($currency) ?> <?= format_money($runningBalance) ?></span></div>
    <div class="t-div"></div>

    <div style="font-size: 10px;"><strong>In Words:</strong> <?= e(number_to_words_en($currentMallTotal)) ?></div>
    <?php if ($entry['notes'] !== ''): ?>
        <div style="font-size: 10px; margin-top: 3px;"><strong>Note:</strong> <?= e($entry['notes']) ?></div>
    <?php endif; ?>

    <div class="t-div"></div>
    <div class="t-row" style="margin-top: 20px; font-size: 10px;">
        <span>Receiver Sign</span>
        <span>Authorized Sign</span>
    </div>
    <div class="t-center" style="margin-top: 10px; font-size: 10px;">*** Thank You ***</div>
</div>

<?php else: ?>
<div class="excel-sheet">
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
            <td colspan="2" class="meta-val"><?= e($billNoDisplay) ?></td>
        </tr>
        <tr>
            <td class="meta-label">Date:</td>
            <td colspan="2" class="meta-val"><?= e(format_date_display($entry['entry_date'])) ?></td>
        </tr>
        <tr>
            <td class="meta-label">Bill Type:</td>
            <td colspan="2" class="meta-val"><?= $mode === 'day' ? 'Day Summary Bill' : 'Single Dispatch' ?></td>
        </tr>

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

        <tr class="total-row">
            <td colspan="4" class="num">Total (Current Bill):</td>
            <td class="num"><?= format_weight($totalWeight) ?> kg</td>
            <td class="center">—</td>
            <td class="num"><?= e($currency) ?> <?= format_money($currentMallTotal) ?></td>
        </tr>

        <tr>
            <td colspan="4" rowspan="<?= $dayPaymentTotal > 0 ? 4 : 3 ?>" class="words-box">
                <div style="font-size: 0.76rem; font-weight: 700; text-transform: uppercase; margin-bottom: 0.25rem;">
                    Current Bill In Words:
                </div>
                <div style="font-weight: 700; margin-bottom: 0.65rem;">
                    <?= e(number_to_words_en($currentMallTotal)) ?>
                </div>
                <?php if ($entry['notes'] !== ''): ?>
                    <div style="font-size: 0.82rem;">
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
            <td class="num meta-val">- <?= e($currency) ?> <?= format_money($dayPaymentTotal) ?></td>
        </tr>
        <?php endif; ?>
        <tr class="net-row">
            <td colspan="2">Net Balance (Kul Raqam):</td>
            <td class="num"><?= e($currency) ?> <?= format_money($runningBalance) ?></td>
        </tr>

        <tr>
            <td colspan="2" class="sig-cell">Prepared By</td>
            <td colspan="3" class="sig-cell">Receiver / Driver Signature</td>
            <td colspan="2" class="sig-cell">Authorized Signature</td>
        </tr>
    </table>
</div>
<?php endif; ?>

</body>
</html>
