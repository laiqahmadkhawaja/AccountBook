<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    if ($driver === 'mysql') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS settings (
                `key` VARCHAR(120) PRIMARY KEY,
                `value` TEXT NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS parties (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(191) NOT NULL,
                phone VARCHAR(60) NOT NULL DEFAULT '',
                address VARCHAR(255) NOT NULL DEFAULT '',
                opening_balance DECIMAL(15,2) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS ledger_entries (
                id INT AUTO_INCREMENT PRIMARY KEY,
                party_id INT NOT NULL,
                entry_date VARCHAR(10) NOT NULL,
                entry_type ENUM('mall', 'payment') NOT NULL,
                farm_name VARCHAR(191) NOT NULL DEFAULT '',
                vehicle_no VARCHAR(60) NOT NULL DEFAULT '',
                weight_kg DECIMAL(15,2) NOT NULL DEFAULT 0,
                rate DECIMAL(15,2) NOT NULL DEFAULT 0,
                payment_method VARCHAR(120) NOT NULL DEFAULT '',
                notes TEXT NOT NULL,
                mall_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
                payment_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
                bill_no VARCHAR(60) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_ledger_party_date (party_id, entry_date, id),
                CONSTRAINT fk_ledger_party FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL DEFAULT ''
        );

        CREATE TABLE IF NOT EXISTS parties (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            phone TEXT NOT NULL DEFAULT '',
            address TEXT NOT NULL DEFAULT '',
            opening_balance REAL NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        );

        CREATE TABLE IF NOT EXISTS ledger_entries (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            party_id INTEGER NOT NULL,
            entry_date TEXT NOT NULL,
            entry_type TEXT NOT NULL CHECK (entry_type IN ('mall', 'payment')),
            farm_name TEXT NOT NULL DEFAULT '',
            vehicle_no TEXT NOT NULL DEFAULT '',
            weight_kg REAL NOT NULL DEFAULT 0,
            rate REAL NOT NULL DEFAULT 0,
            payment_method TEXT NOT NULL DEFAULT '',
            notes TEXT NOT NULL DEFAULT '',
            mall_amount REAL NOT NULL DEFAULT 0,
            payment_amount REAL NOT NULL DEFAULT 0,
            bill_no TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
            FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE CASCADE
        );

        CREATE INDEX IF NOT EXISTS idx_ledger_party_date
            ON ledger_entries (party_id, entry_date, id);
    ");
};
