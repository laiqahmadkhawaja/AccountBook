<?php
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function format_money(float $amount): string
{
    $isWhole = abs($amount - round($amount)) < 0.005;
    return number_format($amount, $isWhole ? 0 : 2);
}

function format_weight(float $kg): string
{
    $isWhole = abs($kg - round($kg)) < 0.005;
    return number_format($kg, $isWhole ? 0 : 2);
}

function format_date_display(string $isoDate): string
{
    $dt = DateTime::createFromFormat('Y-m-d', $isoDate);
    return $dt ? $dt->format('d-m-Y') : $isoDate;
}

function parse_date_input(?string $value): string
{
    $v = trim((string) $value);
    if ($v === '') {
        return '';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
        return $v;
    }
    $normalized = str_replace('/', '-', $v);
    if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $normalized, $m)) {
        if (checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return $m[3] . '-' . $m[2] . '-' . $m[1];
        }
    }
    return '';
}

function get_settings(PDO $pdo): array
{
    $rows = $pdo->query('SELECT * FROM settings')->fetchAll();
    $settings = [
        'company_name' => 'AccountBook Traders',
        'company_tagline' => 'Poultry & Goods Ledger Management',
        'company_phone' => '',
        'company_address' => '',
        'currency_symbol' => 'Rs.',
        'print_paper_size' => 'A4',
        'thermal_width_mm' => '80',
    ];
    foreach ($rows as $row) {
        $settings[$row['key']] = $row['value'];
    }
    return $settings;
}

function upsert_setting(PDO $pdo, string $key, string $value): void
{
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $sql = $driver === 'mysql'
        ? 'INSERT INTO settings (`key`, `value`) VALUES (:k, :v) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)'
        : 'INSERT INTO settings (key, value) VALUES (:k, :v) ON CONFLICT(key) DO UPDATE SET value = excluded.value';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':k' => $key, ':v' => $value]);
}

function get_parties(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM parties ORDER BY id ASC')->fetchAll();
}

function get_party(PDO $pdo, int $partyId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM parties WHERE id = :id');
    $stmt->execute([':id' => $partyId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function generate_next_bill_no(PDO $pdo): string
{
    $stmt = $pdo->query("SELECT bill_no FROM ledger_entries WHERE bill_no LIKE 'INV-%' ORDER BY id DESC LIMIT 1");
    $last = $stmt->fetchColumn();
    if ($last && preg_match('/INV-(\d+)/', (string) $last, $m)) {
        return 'INV-' . ((int) $m[1] + 1);
    }
    return 'INV-1001';
}

/**
 * Fetches all ledger entries for a party, computes chronological running balance
 * starting from opening_balance, and returns filtered rows + full summary.
 */
function get_ledger_with_balances(PDO $pdo, int $partyId, array $filters = []): array
{
    $party = get_party($pdo, $partyId);
    if (!$party) {
        return [
            'party' => null,
            'entries' => [],
            'summary' => [
                'opening_balance' => 0.0,
                'period_opening_balance' => 0.0,
                'total_mall' => 0.0,
                'total_payment' => 0.0,
                'total_weight' => 0.0,
                'closing_balance' => 0.0,
            ],
        ];
    }

    $stmt = $pdo->prepare('
        SELECT * FROM ledger_entries
        WHERE party_id = :party_id
        ORDER BY entry_date ASC, id ASC
    ');
    $stmt->execute([':party_id' => $partyId]);
    $allRows = $stmt->fetchAll();

    $running = (float) $party['opening_balance'];
    $periodOpening = $running;
    $periodClosing = $running;
    $totalMall = 0.0;
    $totalPayment = 0.0;
    $totalWeight = 0.0;

    $dateFrom = parse_date_input($filters['date_from'] ?? '');
    $dateTo = parse_date_input($filters['date_to'] ?? '');
    $type = trim((string) ($filters['type'] ?? ''));
    $search = mb_strtolower(trim((string) ($filters['q'] ?? '')));

    $filtered = [];

    foreach ($allRows as $row) {
        $prevBalance = $running;
        $mall = (float) $row['mall_amount'];
        $payment = (float) $row['payment_amount'];
        $running = $running + $mall - $payment;

        $row['prev_balance'] = $prevBalance;
        $row['running_balance'] = $running;

        if ($dateFrom !== '' && $row['entry_date'] < $dateFrom) {
            $periodOpening = $running;
            $periodClosing = $running;
            continue;
        }
        if ($dateTo !== '' && $row['entry_date'] > $dateTo) {
            continue;
        }
        $periodClosing = $running;

        if ($type !== '' && $row['entry_type'] !== $type) {
            continue;
        }
        if ($search !== '') {
            $haystack = mb_strtolower(implode(' ', [
                $row['farm_name'],
                $row['vehicle_no'],
                $row['payment_method'],
                $row['bill_no'],
                $row['notes'],
                (string) $row['weight_kg'],
                (string) $row['rate'],
            ]));
            if (strpos($haystack, $search) === false) {
                continue;
            }
        }

        $totalMall += $mall;
        $totalPayment += $payment;
        $totalWeight += (float) $row['weight_kg'];
        $filtered[] = $row;
    }

    return [
        'party' => $party,
        'entries' => $filtered,
        'summary' => [
            'opening_balance' => (float) $party['opening_balance'],
            'period_opening_balance' => $periodOpening,
            'total_mall' => $totalMall,
            'total_payment' => $totalPayment,
            'total_weight' => $totalWeight,
            'closing_balance' => $periodClosing,
        ],
    ];
}

function get_accounts(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM accounts ORDER BY id ASC')->fetchAll();
}

function get_account(PDO $pdo, int $accountId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM accounts WHERE id = :id');
    $stmt->execute([':id' => $accountId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Returns chronological Money In / Money Out statement for a single account.
 */
function get_account_statement(PDO $pdo, int $accountId, array $filters = []): array
{
    $account = get_account($pdo, $accountId);
    if (!$account) {
        return [
            'account' => null,
            'transactions' => [],
            'summary' => [
                'opening_balance' => 0.0,
                'period_opening_balance' => 0.0,
                'total_in' => 0.0,
                'total_out' => 0.0,
                'closing_balance' => 0.0,
            ],
        ];
    }

    // 1. Party payments received into this account (Money In)
    $stmtIn = $pdo->prepare("
        SELECT
            le.id AS raw_id,
            'party_payment' AS source,
            le.entry_date AS tx_date,
            'in' AS tx_type,
            le.payment_amount AS amount,
            p.name AS party_name,
            le.notes AS reference,
            le.party_id AS party_id
        FROM ledger_entries le
        INNER JOIN parties p ON p.id = le.party_id
        WHERE le.entry_type = 'payment'
          AND (le.account_id = :aid OR (le.account_id IS NULL AND LOWER(le.payment_method) = LOWER(:aname)))
    ");
    $stmtIn->execute([':aid' => $accountId, ':aname' => $account['name']]);
    $partyPayments = $stmtIn->fetchAll();
    foreach ($partyPayments as &$pp) {
        $pp['description'] = 'Payment from ' . $pp['party_name'];
        unset($pp['party_name']);
    }
    unset($pp);

    // 2. Direct manual account transactions (Money In / Money Out)
    $stmtTx = $pdo->prepare("
        SELECT
            id AS raw_id,
            'manual' AS source,
            tx_date,
            tx_type,
            amount,
            description,
            reference,
            0 AS party_id
        FROM account_transactions
        WHERE account_id = :aid
    ");
    $stmtTx->execute([':aid' => $accountId]);
    $manualTx = $stmtTx->fetchAll();

    $combined = array_merge($partyPayments, $manualTx);
    usort($combined, static function (array $a, array $b): int {
        $cmp = strcmp($a['tx_date'], $b['tx_date']);
        if ($cmp !== 0) {
            return $cmp;
        }
        if ($a['source'] !== $b['source']) {
            return $a['source'] === 'party_payment' ? -1 : 1;
        }
        return ((int) $a['raw_id']) <=> ((int) $b['raw_id']);
    });

    $running = (float) $account['opening_balance'];
    $periodOpening = $running;
    $periodClosing = $running;
    $totalIn = 0.0;
    $totalOut = 0.0;

    $dateFrom = parse_date_input($filters['date_from'] ?? '');
    $dateTo = parse_date_input($filters['date_to'] ?? '');
    $txType = trim((string) ($filters['tx_type'] ?? ''));
    $search = mb_strtolower(trim((string) ($filters['q'] ?? '')));

    $filtered = [];

    foreach ($combined as $row) {
        $amount = (float) $row['amount'];
        $inAmt = $row['tx_type'] === 'in' ? $amount : 0.0;
        $outAmt = $row['tx_type'] === 'out' ? $amount : 0.0;
        $running = $running + $inAmt - $outAmt;

        $row['in_amount'] = $inAmt;
        $row['out_amount'] = $outAmt;
        $row['running_balance'] = $running;

        if ($dateFrom !== '' && $row['tx_date'] < $dateFrom) {
            $periodOpening = $running;
            $periodClosing = $running;
            continue;
        }
        if ($dateTo !== '' && $row['tx_date'] > $dateTo) {
            continue;
        }
        $periodClosing = $running;

        if ($txType !== '' && $row['tx_type'] !== $txType) {
            continue;
        }
        if ($search !== '') {
            $haystack = mb_strtolower($row['description'] . ' ' . $row['reference']);
            if (strpos($haystack, $search) === false) {
                continue;
            }
        }

        $totalIn += $inAmt;
        $totalOut += $outAmt;
        $filtered[] = $row;
    }

    return [
        'account' => $account,
        'transactions' => $filtered,
        'summary' => [
            'opening_balance' => (float) $account['opening_balance'],
            'period_opening_balance' => $periodOpening,
            'total_in' => $totalIn,
            'total_out' => $totalOut,
            'closing_balance' => $periodClosing,
        ],
    ];
}

function get_all_accounts_summary(PDO $pdo): array
{
    $accounts = get_accounts($pdo);
    $result = [];
    foreach ($accounts as $acc) {
        $stmt = get_account_statement($pdo, (int) $acc['id']);
        $acc['summary'] = $stmt['summary'];
        $result[] = $acc;
    }
    return $result;
}

function is_feature_visible(PDO $pdo, string $featureKey): bool
{
    try {
        $stmt = $pdo->prepare('SELECT visibility FROM system_features WHERE feature_key = :k LIMIT 1');
        $stmt->execute([':k' => $featureKey]);
        return $stmt->fetchColumn() === 'show';
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Computes a complete Day-End Closing Sheet for a given ISO date (Y-m-d).
 */
function get_day_closing_sheet(PDO $pdo, string $isoDate): array
{
    // 1. All parties & their balances up to $isoDate
    $parties = get_parties($pdo);
    $partySummaries = [];
    $totalReceivable = 0.0;

    $stmtPartyEntries = $pdo->prepare('
        SELECT entry_date, entry_type, weight_kg, mall_amount, payment_amount
        FROM ledger_entries
        WHERE party_id = :pid AND entry_date <= :dt
        ORDER BY entry_date ASC, id ASC
    ');

    $todayMallTotal = 0.0;
    $todayWeightTotal = 0.0;
    $todayPartyPaymentTotal = 0.0;

    foreach ($parties as $p) {
        $stmtPartyEntries->execute([':pid' => $p['id'], ':dt' => $isoDate]);
        $rows = $stmtPartyEntries->fetchAll();

        $closing = (float) $p['opening_balance'];
        $dayMall = 0.0;
        $dayWeight = 0.0;
        $dayPay = 0.0;

        foreach ($rows as $r) {
            $mall = (float) $r['mall_amount'];
            $pay = (float) $r['payment_amount'];
            $closing += $mall - $pay;
            if ($r['entry_date'] === $isoDate) {
                $dayMall += $mall;
                $dayWeight += (float) $r['weight_kg'];
                $dayPay += $pay;
            }
        }

        $todayMallTotal += $dayMall;
        $todayWeightTotal += $dayWeight;
        $todayPartyPaymentTotal += $dayPay;
        $totalReceivable += $closing;

        $partySummaries[] = [
            'id' => (int) $p['id'],
            'name' => $p['name'],
            'day_weight' => $dayWeight,
            'day_mall' => $dayMall,
            'day_payment' => $dayPay,
            'closing_balance' => $closing,
        ];
    }

    // 2. Detailed Mall & Payment entries for $isoDate
    $stmtDayEntries = $pdo->prepare('
        SELECT le.*, p.name AS party_name
        FROM ledger_entries le
        INNER JOIN parties p ON p.id = le.party_id
        WHERE le.entry_date = :dt
        ORDER BY le.id ASC
    ');
    $stmtDayEntries->execute([':dt' => $isoDate]);
    $dayEntries = $stmtDayEntries->fetchAll();

    // 3. Accounts Day-End Summary (Opening of day, Today In, Today Out, Closing of day)
    $accounts = get_accounts($pdo);
    $accountSummaries = [];
    $totalAccOpening = 0.0;
    $totalAccIn = 0.0;
    $totalAccOut = 0.0;
    $totalAccClosing = 0.0;

    foreach ($accounts as $acc) {
        $stmt = get_account_statement($pdo, (int) $acc['id'], ['date_from' => $isoDate, 'date_to' => $isoDate]);
        $s = $stmt['summary'];
        $totalAccOpening += $s['period_opening_balance'];
        $totalAccIn += $s['total_in'];
        $totalAccOut += $s['total_out'];
        $totalAccClosing += $s['closing_balance'];

        $accountSummaries[] = [
            'id' => (int) $acc['id'],
            'name' => $acc['name'],
            'account_type' => $acc['account_type'],
            'day_opening' => $s['period_opening_balance'],
            'day_in' => $s['total_in'],
            'day_out' => $s['total_out'],
            'day_closing' => $s['closing_balance'],
        ];
    }

    // 4. Manual account transactions on $isoDate
    $stmtManual = $pdo->prepare('
        SELECT atx.*, a.name AS account_name
        FROM account_transactions atx
        INNER JOIN accounts a ON a.id = atx.account_id
        WHERE atx.tx_date = :dt
        ORDER BY atx.id ASC
    ');
    $stmtManual->execute([':dt' => $isoDate]);
    $manualTx = $stmtManual->fetchAll();

    return [
        'date' => $isoDate,
        'totals' => [
            'today_mall' => $todayMallTotal,
            'today_weight' => $todayWeightTotal,
            'today_party_payment' => $todayPartyPaymentTotal,
            'total_receivable' => $totalReceivable,
            'acc_opening' => $totalAccOpening,
            'acc_in' => $totalAccIn,
            'acc_out' => $totalAccOut,
            'acc_closing' => $totalAccClosing,
        ],
        'parties' => $partySummaries,
        'day_entries' => $dayEntries,
        'accounts' => $accountSummaries,
        'manual_tx' => $manualTx,
    ];
}
