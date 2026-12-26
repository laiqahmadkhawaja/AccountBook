<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    if ($driver === 'mysql') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS system_features (
                feature_key VARCHAR(120) PRIMARY KEY,
                visibility ENUM('show', 'hide') NOT NULL DEFAULT 'hide',
                description VARCHAR(255) NOT NULL DEFAULT '',
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        $sql = 'INSERT IGNORE INTO system_features (feature_key, visibility, description) VALUES (:k, :v, :d)';
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS system_features (
                feature_key TEXT PRIMARY KEY,
                visibility TEXT NOT NULL DEFAULT 'hide' CHECK (visibility IN ('show', 'hide')),
                description TEXT NOT NULL DEFAULT '',
                updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
            );
        ");
        $sql = 'INSERT OR IGNORE INTO system_features (feature_key, visibility, description) VALUES (:k, :v, :d)';
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':k' => 'hybrid_db_settings',
        ':v' => 'hide',
        ':d' => 'Show or hide Hybrid Database (MySQL + SQLite) section in settings.php',
    ]);
};
