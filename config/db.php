<?php
declare(strict_types=1);

require_once __DIR__ . '/migrator.php';

function get_db_config_path(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'db_config.json';
}

function get_db_config(): array
{
    $defaults = [
        'mode' => 'auto', // 'auto' (MySQL first, SQLite fallback), 'mysql', or 'sqlite'
        'mysql_host' => '127.0.0.1',
        'mysql_port' => 3306,
        'mysql_db' => 'accountbook',
        'mysql_user' => 'root',
        'mysql_pass' => '',
    ];

    $path = get_db_config_path();
    if (file_exists($path)) {
        $json = json_decode((string) file_get_contents($path), true);
        if (is_array($json)) {
            $defaults = array_merge($defaults, $json);
        }
    }

    return $defaults;
}

function save_db_config(array $config): void
{
    $dir = dirname(get_db_config_path());
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    file_put_contents(get_db_config_path(), json_encode($config, JSON_PRETTY_PRINT));
}

function init_sqlite_pdo(bool $runSeed = true): PDO
{
    $dbDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database';
    if (!is_dir($dbDir)) {
        mkdir($dbDir, 0775, true);
    }

    $envPath = getenv('APP_SQLITE_PATH');
    if ($envPath !== false && trim($envPath) !== '') {
        $dbPath = $envPath;
        $parentDir = dirname($dbPath);
        if (!is_dir($parentDir)) {
            mkdir($parentDir, 0775, true);
        }
    } else {
        $dbPath = $dbDir . DIRECTORY_SEPARATOR . 'accountbook.sqlite';
    }
    $isNew = !file_exists($dbPath) || filesize($dbPath) === 0;

    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $pdo->exec('PRAGMA foreign_keys = ON;');
    $pdo->exec('PRAGMA journal_mode = WAL;');
    $pdo->exec('PRAGMA synchronous = NORMAL;');
    $pdo->exec('PRAGMA busy_timeout = 5000;');

    run_migrations($pdo, $dbDir . DIRECTORY_SEPARATOR . 'migrations');

    if ($runSeed && ($isNew || should_seed_initial_data($pdo))) {
        seed_initial_data($pdo);
    }

    return $pdo;
}

function init_mysql_pdo(array $cfg, bool $runSeed = true): PDO
{
    $host = (string) ($cfg['mysql_host'] ?? '127.0.0.1');
    $port = (int) ($cfg['mysql_port'] ?? 3306);
    $dbName = preg_replace('/[^a-zA-Z0-9_]/', '', (string) ($cfg['mysql_db'] ?? 'accountbook')) ?: 'accountbook';
    $user = (string) ($cfg['mysql_user'] ?? 'root');
    $pass = (string) ($cfg['mysql_pass'] ?? '');

    $serverPdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 3,
    ]);
    $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $dbDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database';
    run_migrations($pdo, $dbDir . DIRECTORY_SEPARATOR . 'migrations');

    if ($runSeed && should_seed_initial_data($pdo)) {
        seed_initial_data($pdo);
    }

    return $pdo;
}

function &get_db_ref(): ?PDO
{
    static $pdo = null;
    return $pdo;
}

function reset_db_connection(): void
{
    $ref = &get_db_ref();
    $ref = null;
    if (function_exists('gc_collect_cycles')) {
        gc_collect_cycles();
    }
}

/**
 * Hybrid database connection: supports Auto (MySQL -> SQLite fallback), MySQL only, or SQLite only.
 */
function get_db(): PDO
{
    $pdo = &get_db_ref();
    if ($pdo !== null) {
        return $pdo;
    }

    $envDriver = getenv('APP_DB_DRIVER');
    if ($envDriver === 'sqlite' || ($envDriver === false && getenv('APP_SQLITE_PATH'))) {
        $pdo = init_sqlite_pdo(true);
        return $pdo;
    }

    $cfg = get_db_config();
    $mode = (string) ($cfg['mode'] ?? 'auto');

    if ($mode === 'sqlite') {
        $pdo = init_sqlite_pdo(true);
        return $pdo;
    }

    if ($mode === 'mysql') {
        $pdo = init_mysql_pdo($cfg, true);
        return $pdo;
    }

    // Hybrid Auto mode: try MySQL first, fall back to SQLite if MySQL is offline
    try {
        $pdo = init_mysql_pdo($cfg, true);
        return $pdo;
    } catch (Throwable $e) {
        $pdo = init_sqlite_pdo(true);
        return $pdo;
    }
}

function should_seed_initial_data(PDO $pdo): bool
{
    $stmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = 'initial_seed_done' LIMIT 1");
    $stmt->execute();
    if ($stmt->fetchColumn() === '1') {
        return false;
    }
    return (int) $pdo->query('SELECT COUNT(*) FROM parties')->fetchColumn() === 0;
}

function get_active_db_driver(PDO $pdo): string
{
    return (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
}

/**
 * Mirrors all tables from $source PDO to $target PDO (for SQLite <-> MySQL hybrid sync).
 */
function sync_databases(PDO $source, PDO $target): array
{
    $targetDriver = get_active_db_driver($target);

    if ($targetDriver === 'mysql') {
        $target->exec('SET FOREIGN_KEY_CHECKS = 0');
    } else {
        $target->exec('PRAGMA foreign_keys = OFF');
    }

    $counts = [];

    try {
        // Clear target tables
        foreach (['account_transactions', 'ledger_entries', 'accounts', 'parties', 'settings'] as $tbl) {
            $target->exec("DELETE FROM {$tbl}");
        }

        // 1. Settings
        $settings = $source->query('SELECT `key`, `value` FROM settings')->fetchAll();
        $insSet = $targetDriver === 'mysql'
            ? $target->prepare('INSERT INTO settings (`key`, `value`) VALUES (:k, :v)')
            : $target->prepare('INSERT INTO settings (key, value) VALUES (:k, :v)');
        foreach ($settings as $row) {
            $insSet->execute([':k' => $row['key'], ':v' => $row['value']]);
        }
        $counts['settings'] = count($settings);

        // 2. Parties (preserve IDs)
        $parties = $source->query('SELECT id, name, phone, address, opening_balance, created_at FROM parties')->fetchAll();
        $insParty = $target->prepare('INSERT INTO parties (id, name, phone, address, opening_balance, created_at) VALUES (:id, :name, :phone, :address, :opening, :created)');
        foreach ($parties as $row) {
            $insParty->execute([
                ':id' => $row['id'],
                ':name' => $row['name'],
                ':phone' => $row['phone'],
                ':address' => $row['address'],
                ':opening' => $row['opening_balance'],
                ':created' => $row['created_at'],
            ]);
        }
        $counts['parties'] = count($parties);

        // 3. Accounts (preserve IDs)
        $accounts = $source->query('SELECT id, name, account_type, account_number, opening_balance, created_at FROM accounts')->fetchAll();
        $insAcc = $target->prepare('INSERT INTO accounts (id, name, account_type, account_number, opening_balance, created_at) VALUES (:id, :name, :type, :num, :opening, :created)');
        foreach ($accounts as $row) {
            $insAcc->execute([
                ':id' => $row['id'],
                ':name' => $row['name'],
                ':type' => $row['account_type'],
                ':num' => $row['account_number'],
                ':opening' => $row['opening_balance'],
                ':created' => $row['created_at'],
            ]);
        }
        $counts['accounts'] = count($accounts);

        // 4. Ledger Entries (preserve IDs)
        $entries = $source->query('SELECT id, party_id, entry_date, entry_type, farm_name, vehicle_no, weight_kg, rate, payment_method, account_id, notes, mall_amount, payment_amount, bill_no, created_at FROM ledger_entries')->fetchAll();
        $insEntry = $target->prepare('INSERT INTO ledger_entries (id, party_id, entry_date, entry_type, farm_name, vehicle_no, weight_kg, rate, payment_method, account_id, notes, mall_amount, payment_amount, bill_no, created_at) VALUES (:id, :pid, :dt, :tp, :farm, :veh, :wt, :rt, :pm, :aid, :notes, :mall, :pay, :bill, :created)');
        foreach ($entries as $row) {
            $insEntry->execute([
                ':id' => $row['id'],
                ':pid' => $row['party_id'],
                ':dt' => $row['entry_date'],
                ':tp' => $row['entry_type'],
                ':farm' => $row['farm_name'],
                ':veh' => $row['vehicle_no'],
                ':wt' => $row['weight_kg'],
                ':rt' => $row['rate'],
                ':pm' => $row['payment_method'],
                ':aid' => $row['account_id'],
                ':notes' => $row['notes'],
                ':mall' => $row['mall_amount'],
                ':pay' => $row['payment_amount'],
                ':bill' => $row['bill_no'],
                ':created' => $row['created_at'],
            ]);
        }
        $counts['ledger_entries'] = count($entries);

        // 5. Account Transactions (preserve IDs)
        $txs = $source->query('SELECT id, account_id, tx_date, tx_type, amount, description, reference, created_at FROM account_transactions')->fetchAll();
        $insTx = $target->prepare('INSERT INTO account_transactions (id, account_id, tx_date, tx_type, amount, description, reference, created_at) VALUES (:id, :aid, :dt, :tp, :amt, :desc, :ref, :created)');
        foreach ($txs as $row) {
            $insTx->execute([
                ':id' => $row['id'],
                ':aid' => $row['account_id'],
                ':dt' => $row['tx_date'],
                ':tp' => $row['tx_type'],
                ':amt' => $row['amount'],
                ':desc' => $row['description'],
                ':ref' => $row['reference'],
                ':created' => $row['created_at'],
            ]);
        }
        $counts['account_transactions'] = count($txs);
    } finally {
        if ($targetDriver === 'mysql') {
            $target->exec('SET FOREIGN_KEY_CHECKS = 1');
        } else {
            $target->exec('PRAGMA foreign_keys = ON');
        }
    }

    return $counts;
}

function seed_initial_data(PDO $pdo): void
{
    $driver = get_active_db_driver($pdo);

    $defaultSettings = [
        'company_name' => 'AccountBook Traders',
        'company_tagline' => 'Poultry & Goods Ledger Management',
        'company_phone' => '+92 300 0000000',
        'company_address' => 'Main Mandi Road, Punjab, Pakistan',
        'currency_symbol' => 'Rs.',
        'initial_seed_done' => '1',
    ];

    $setSql = $driver === 'mysql'
        ? 'INSERT IGNORE INTO settings (`key`, `value`) VALUES (:key, :value)'
        : 'INSERT OR IGNORE INTO settings (key, value) VALUES (:key, :value)';
    $stmt = $pdo->prepare($setSql);
    foreach ($defaultSettings as $key => $value) {
        $stmt->execute([':key' => $key, ':value' => $value]);
    }

    // Create default party matching the client's data
    $pdo->prepare('INSERT INTO parties (name, phone, address, opening_balance) VALUES (:name, :phone, :address, :opening)')
        ->execute([
            ':name' => 'Ipt',
            ':phone' => '',
            ':address' => 'Sahiwal',
            ':opening' => 744000,
        ]);

    $partyId = (int) $pdo->lastInsertId();

    $sampleEntries = [
        ['2026-12-20', 'mall', 'رفاق', '700', 870, 165, '', 143550, 0, 'INV-1001'],
        ['2026-12-20', 'mall', 'رفاق', '700', 475, 110, '', 52250, 0, 'INV-1002'],
        ['2026-12-20', 'mall', 'قاسم', '6768', 250, 110, '', 27500, 0, 'INV-1003'],
        ['2026-12-20', 'mall', 'قاسم', '6768', 742, 170, '', 126140, 0, 'INV-1004'],
        ['2026-12-21', 'mall', 'موسی', '9472', 1824, 175, '', 319200, 0, 'INV-1005'],
        ['2026-12-21', 'mall', 'علی بھٹی', '6768', 1188, 125, '', 148500, 0, 'INV-1006'],
        ['2026-12-21', 'mall', 'ہارون', '700', 360, 120, '', 43200, 0, 'INV-1007'],
        ['2026-12-21', 'mall', 'ہارون', '700', 972, 165, '', 160380, 0, 'INV-1008'],
        ['2026-12-22', 'mall', 'سردار', '6768', 532, 150, '', 79800, 0, 'INV-1009'],
        ['2026-12-21', 'payment', '', '', 0, 0, 'Mcb', 0, 1015000, ''],
        ['2026-12-22', 'mall', 'احمد اکبر', '700', 2118, 125, '', 264750, 0, 'INV-1010'],
        ['2026-12-23', 'mall', 'الحسین', '700', 1720, 90, '', 154800, 0, 'INV-1011'],
        ['2026-12-23', 'mall', 'راؤ مخدوم', '9472', 1980, 130, '', 257400, 0, 'INV-1012'],
        ['2026-12-24', 'payment', '', '', 0, 0, 'Cash', 0, 896000, ''],
        ['2026-12-24', 'mall', 'الحسین', '6768', 986, 90, '', 88740, 0, 'INV-1013'],
        ['2026-12-24', 'mall', 'راؤ مخدوم', '', 1290, 130, '', 167700, 0, 'INV-1014'],
        ['2026-12-23', 'mall', 'احمد اکبر', '6768', 1302, 160, '', 208320, 0, 'INV-1015'],
        ['2026-12-24', 'mall', 'الحسین', '6768', 986, 20, '', 19720, 0, 'INV-1016'],
        ['2026-12-25', 'mall', 'الحسین', '700', 2034, 120, '', 244080, 0, 'INV-1017'],
        ['2026-12-25', 'mall', 'راؤ مخدوم', '6768', 1324, 135, '', 178740, 0, 'INV-1018'],
        ['2026-12-26', 'mall', 'الحسین', '700', 2158, 125, '', 269750, 0, 'INV-1019'],
        ['2026-12-26', 'mall', 'گنج بخش', '6768', 1330, 100, '', 133000, 0, 'INV-1020'],
        ['2026-12-27', 'mall', 'راؤ مخدوم', '6768', 355, 160, '', 56800, 0, 'INV-1021'],
        ['2026-12-27', 'mall', '', '', 626, 160, '', 100160, 0, 'INV-1022'],
        ['2026-12-27', 'mall', '', '', 400, 120, '', 48000, 0, 'INV-1023'],
        ['2026-12-28', 'mall', 'المدینہ', '700', 2055, 100, '', 205500, 0, 'INV-1024'],
        ['2026-12-28', 'mall', 'زمان', '9472', 1974, 75, '', 148050, 0, 'INV-1025'],
        ['2026-12-27', 'mall', 'الحسین', '700', 2634, 145, '', 381930, 0, 'INV-1026'],
        ['2026-12-29', 'mall', '786', '700', 2122, 150, '', 318300, 0, 'INV-1027'],
        ['2026-12-29', 'mall', 'ڈوگر', '9472', 1574, 65, '', 102310, 0, 'INV-1028'],
        ['2026-12-29', 'payment', '', '', 0, 0, 'Mcb', 0, 950000, ''],
        ['2026-12-29', 'payment', '', '', 0, 0, 'Mcb', 0, 955000, ''],
        ['2026-12-29', 'payment', '', '', 0, 0, 'Mcb', 0, 339000, ''],
        ['2026-12-30', 'mall', 'زمان', '700', 2070, 110, '', 227700, 0, 'INV-1029'],
        ['2026-12-28', 'mall', 'E.w', '6768', 1464, 110, '', 161040, 0, 'INV-1030'],
    ];

    $insert = $pdo->prepare("
        INSERT INTO ledger_entries
            (party_id, entry_date, entry_type, farm_name, vehicle_no, weight_kg, rate, payment_method, notes, mall_amount, payment_amount, bill_no)
        VALUES
            (:party_id, :entry_date, :entry_type, :farm_name, :vehicle_no, :weight_kg, :rate, :payment_method, '', :mall_amount, :payment_amount, :bill_no)
    ");

    foreach ($sampleEntries as $row) {
        $insert->execute([
            ':party_id' => $partyId,
            ':entry_date' => $row[0],
            ':entry_type' => $row[1],
            ':farm_name' => $row[2],
            ':vehicle_no' => $row[3],
            ':weight_kg' => $row[4],
            ':rate' => $row[5],
            ':payment_method' => $row[6],
            ':mall_amount' => $row[7],
            ':payment_amount' => $row[8],
            ':bill_no' => $row[9],
        ]);
    }

    // Link seeded payment entries to their matching accounts
    $accounts = $pdo->query('SELECT id, name FROM accounts')->fetchAll();
    $upd = $pdo->prepare("UPDATE ledger_entries SET account_id = :aid WHERE entry_type = 'payment' AND LOWER(payment_method) = LOWER(:name) AND account_id IS NULL");
    foreach ($accounts as $acc) {
        $upd->execute([':aid' => $acc['id'], ':name' => $acc['name']]);
    }
}
