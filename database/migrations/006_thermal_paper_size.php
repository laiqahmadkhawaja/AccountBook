<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $sql = $driver === 'mysql'
        ? 'INSERT IGNORE INTO settings (`key`, `value`) VALUES (:k, :v)'
        : 'INSERT OR IGNORE INTO settings (key, value) VALUES (:k, :v)';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':k' => 'thermal_width_mm', ':v' => '80']);
};
