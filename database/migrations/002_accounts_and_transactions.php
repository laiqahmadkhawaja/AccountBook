<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    if ($driver === 'mysql') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS accounts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(120) NOT NULL UNIQUE,
                account_type ENUM('bank', 'cash') NOT NULL DEFAULT 'bank',
                account_number VARCHAR(120) NOT NULL DEFAULT '',
                opening_balance DECIMAL(15,2) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS account_transactions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                account_id INT NOT NULL,
                tx_date VARCHAR(10) NOT NULL,
                tx_type ENUM('in', 'out') NOT NULL,
                amount DECIMAL(15,2) NOT NULL DEFAULT 0,
                description VARCHAR(255) NOT NULL DEFAULT '',
                reference VARCHAR(120) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_acc_tx_date (account_id, tx_date, id),
                CONSTRAINT fk_acc_tx_account FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        $hasCol = (bool) $pdo->query("SHOW COLUMNS FROM ledger_entries LIKE 'account_id'")->fetch();
        if (!$hasCol) {
            $pdo->exec('ALTER TABLE ledger_entries ADD COLUMN account_id INT DEFAULT NULL AFTER payment_method');
        }
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS accounts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL UNIQUE,
                account_type TEXT NOT NULL DEFAULT 'bank' CHECK (account_type IN ('bank', 'cash')),
                account_number TEXT NOT NULL DEFAULT '',
                opening_balance REAL NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
            );

            CREATE TABLE IF NOT EXISTS account_transactions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                account_id INTEGER NOT NULL,
                tx_date TEXT NOT NULL,
                tx_type TEXT NOT NULL CHECK (tx_type IN ('in', 'out')),
                amount REAL NOT NULL DEFAULT 0,
                description TEXT NOT NULL DEFAULT '',
                reference TEXT NOT NULL DEFAULT '',
                created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
                FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE
            );

            CREATE INDEX IF NOT EXISTS idx_acc_tx_date
                ON account_transactions (account_id, tx_date, id);
        ");

        $cols = $pdo->query('PRAGMA table_info(ledger_entries)')->fetchAll();
        $hasAccountId = false;
        foreach ($cols as $col) {
            if ($col['name'] === 'account_id') {
                $hasAccountId = true;
                break;
            }
        }
        if (!$hasAccountId) {
            $pdo->exec('ALTER TABLE ledger_entries ADD COLUMN account_id INTEGER DEFAULT NULL');
        }
    }

    $accCount = (int) $pdo->query('SELECT COUNT(*) FROM accounts')->fetchColumn();
    if ($accCount === 0) {
        $defaults = [
            ['MCB', 'bank', ''],
            ['BAFL', 'bank', ''],
            ['Meezan', 'bank', ''],
            ['HBL', 'bank', ''],
            ['Cash', 'cash', 'Cash in Hand'],
        ];
        $sql = $driver === 'mysql'
            ? 'INSERT IGNORE INTO accounts (name, account_type, account_number, opening_balance) VALUES (:n, :t, :num, 0)'
            : 'INSERT OR IGNORE INTO accounts (name, account_type, account_number, opening_balance) VALUES (:n, :t, :num, 0)';
        $ins = $pdo->prepare($sql);
        foreach ($defaults as $d) {
            $ins->execute([':n' => $d[0], ':t' => $d[1], ':num' => $d[2]]);
        }
    }

    $accounts = $pdo->query('SELECT id, name FROM accounts')->fetchAll();
    $upd = $pdo->prepare("UPDATE ledger_entries SET account_id = :aid WHERE entry_type = 'payment' AND LOWER(payment_method) = LOWER(:name) AND account_id IS NULL");
    foreach ($accounts as $acc) {
        $upd->execute([':aid' => $acc['id'], ':name' => $acc['name']]);
    }
};
