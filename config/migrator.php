<?php
declare(strict_types=1);

function db_driver(PDO $pdo): string
{
    return (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
}

/**
 * Lightweight, idempotent SQLite + MySQL migration runner.
 * Automatically tracks applied migrations in `schema_migrations`.
 */
function run_migrations(PDO $pdo, string $migrationsDir): void
{
    $driver = db_driver($pdo);

    if ($driver === 'mysql') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(191) PRIMARY KEY,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS schema_migrations (
                version TEXT PRIMARY KEY,
                applied_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
            );
        ");
    }

    if (!is_dir($migrationsDir)) {
        return;
    }

    $files = [];
    $entries = scandir($migrationsDir);
    if ($entries !== false) {
        foreach ($entries as $entry) {
            if (substr($entry, -4) === '.php' && is_file($migrationsDir . DIRECTORY_SEPARATOR . $entry)) {
                $files[] = $migrationsDir . DIRECTORY_SEPARATOR . $entry;
            }
        }
    }
    sort($files, SORT_STRING);

    $appliedStmt = $pdo->query('SELECT version FROM schema_migrations');
    $applied = array_flip($appliedStmt->fetchAll(PDO::FETCH_COLUMN));

    $insertStmt = $pdo->prepare('INSERT INTO schema_migrations (version) VALUES (:version)');

    foreach ($files as $file) {
        $version = basename($file, '.php');
        if (isset($applied[$version])) {
            continue;
        }

        $migration = require $file;
        if (!is_callable($migration)) {
            throw new RuntimeException("Migration {$version} must return a callable(PDO \$pdo).");
        }

        if ($driver === 'sqlite') {
            $pdo->beginTransaction();
            try {
                $migration($pdo);
                $insertStmt->execute([':version' => $version]);
                if ($pdo->inTransaction()) {
                    $pdo->commit();
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } else {
            // MySQL DDL statements auto-commit, so run directly and record version.
            $migration($pdo);
            $insertStmt->execute([':version' => $version]);
        }
    }
}
