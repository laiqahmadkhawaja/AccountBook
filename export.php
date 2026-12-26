<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
require_pin_auth($pdo);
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

$filename = 'ledger-' . preg_replace('/[^a-z0-9\-]+/i', '-', strtolower($party['name'] ?? 'account')) . '-' . date('Ymd') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');
// UTF-8 BOM for Microsoft Excel compatibility
fwrite($out, "\xEF\xBB\xBF");

fputcsv($out, ['Date', 'Bill No', 'Farm Name', 'Vehicle No', 'Particulars', 'Payment', 'Mall', 'Raqam (Balance)', 'Notes']);

fputcsv($out, [
    '',
    '',
    '',
    '',
    'Opening Balance',
    '',
    '',
    $ledger['summary']['opening_balance'],
    '',
]);

foreach ($entries as $row) {
    $isPayment = $row['entry_type'] === 'payment';
    $particulars = $isPayment
        ? ($row['payment_method'] ?: 'Payment')
        : ($row['weight_kg'] . ' kg x Rate ' . $row['rate']);

    fputcsv($out, [
        format_date_display($row['entry_date']),
        $row['bill_no'],
        $row['farm_name'],
        $row['vehicle_no'],
        $particulars,
        $isPayment ? $row['payment_amount'] : '',
        !$isPayment ? $row['mall_amount'] : '',
        $row['running_balance'],
        $row['notes'],
    ]);
}

fclose($out);
