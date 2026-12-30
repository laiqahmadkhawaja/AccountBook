<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$pdo = get_db();
start_app_session();

$raw = file_get_contents('php://input');
$body = json_decode($raw ?: '', true);
if (!is_array($body)) {
    $body = [];
}

$action = (string) ($_GET['action'] ?? $body['action'] ?? $_POST['action'] ?? 'bootstrap');

try {
    if ($action === 'unlock_pin') {
        $pin = trim((string) ($body['pin'] ?? $_POST['pin'] ?? ''));
        if ($pin === '' || !verify_app_pin($pdo, $pin)) {
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Incorrect PIN. Please try again.']);
            exit;
        }
        session_regenerate_id(true);
        $_SESSION['ab_unlocked'] = true;
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'biometric_unlock') {
        session_regenerate_id(true);
        $_SESSION['ab_unlocked'] = true;
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'lock_app') {
        $_SESSION['ab_unlocked'] = false;
        unset($_SESSION['ab_unlocked']);
        echo json_encode(['ok' => true]);
        exit;
    }

    $settings = get_settings($pdo);
    $unlocked = is_unlocked($pdo);

    if ($action === 'bootstrap' && !$unlocked) {
        echo json_encode([
            'ok' => true,
            'unlocked' => false,
            'pin_enabled' => is_pin_enabled($pdo),
            'settings' => [
                'company_name' => $settings['company_name'] ?? 'AccountBook Traders',
                'company_tagline' => $settings['company_tagline'] ?? '',
                'biometric_enabled' => $settings['biometric_enabled'] ?? '0',
                'onboarding_done' => $settings['onboarding_done'] ?? '0',
            ],
        ]);
        exit;
    }

    require_pin_auth($pdo, true);

    switch ($action) {
        case 'bootstrap': {
            $parties = get_parties($pdo);
            foreach ($parties as &$p) {
                $l = get_ledger_with_balances($pdo, (int) $p['id']);
                $p['summary'] = $l['summary'];
            }
            unset($p);

            $accounts = get_all_accounts_summary($pdo);
            $today = date('Y-m-d');
            $closing = get_day_closing_sheet($pdo, $today);

            // Recent 12 ledger entries across all parties
            $recent = $pdo->query('
                SELECT le.*, p.name AS party_name
                FROM ledger_entries le
                INNER JOIN parties p ON p.id = le.party_id
                ORDER BY le.entry_date DESC, le.id DESC
                LIMIT 12
            ')->fetchAll();

            $settings['onboarding_done'] = $settings['onboarding_done'] ?? (!empty($settings['app_pin_hash']) ? '1' : '0');

            echo json_encode([
                'ok' => true,
                'unlocked' => true,
                'pin_enabled' => is_pin_enabled($pdo),
                'settings' => $settings,
                'parties' => $parties,
                'accounts' => $accounts,
                'closing' => $closing,
                'recent' => $recent,
                'today' => $today,
            ]);
            break;
        }

        case 'ledger': {
            $partyId = (int) ($_GET['party_id'] ?? $body['party_id'] ?? 0);
            $filters = [
                'date_from' => $_GET['date_from'] ?? $body['date_from'] ?? '',
                'date_to' => $_GET['date_to'] ?? $body['date_to'] ?? '',
                'type' => $_GET['type'] ?? $body['type'] ?? '',
                'q' => $_GET['q'] ?? $body['q'] ?? '',
            ];
            $ledger = get_ledger_with_balances($pdo, $partyId, $filters);
            echo json_encode(['ok' => true, 'ledger' => $ledger]);
            break;
        }

        case 'account_statement': {
            $accountId = (int) ($_GET['account_id'] ?? $body['account_id'] ?? 0);
            $filters = [
                'date_from' => $_GET['date_from'] ?? $body['date_from'] ?? '',
                'date_to' => $_GET['date_to'] ?? $body['date_to'] ?? '',
                'tx_type' => $_GET['tx_type'] ?? $body['tx_type'] ?? '',
                'q' => $_GET['q'] ?? $body['q'] ?? '',
            ];
            $stmt = get_account_statement($pdo, $accountId, $filters);
            echo json_encode(['ok' => true, 'statement' => $stmt]);
            break;
        }

        case 'closing_sheet': {
            $date = parse_date_input((string) ($_GET['date'] ?? $body['date'] ?? date('Y-m-d')));
            if ($date === '') {
                $date = date('Y-m-d');
            }
            $sheet = get_day_closing_sheet($pdo, $date);
            echo json_encode(['ok' => true, 'closing' => $sheet]);
            break;
        }

        case 'save_settings_full': {
            $allowed = [
                'company_name',
                'company_tagline',
                'company_phone',
                'company_address',
                'currency_symbol',
                'print_paper_size',
                'thermal_width_mm',
            ];
            foreach ($allowed as $key) {
                if (isset($body[$key])) {
                    upsert_setting($pdo, $key, trim((string) $body[$key]));
                }
            }
            if (isset($body['pin_enabled'])) {
                upsert_setting($pdo, 'pin_enabled', $body['pin_enabled'] ? '1' : '0');
            }
            if (isset($body['biometric_enabled'])) {
                upsert_setting($pdo, 'biometric_enabled', $body['biometric_enabled'] ? '1' : '0');
            }
            if (isset($body['onboarding_done'])) {
                upsert_setting($pdo, 'onboarding_done', $body['onboarding_done'] ? '1' : '0');
            }
            if (!empty($body['new_pin'])) {
                $newPin = trim((string) $body['new_pin']);
                if (strlen($newPin) < 4) {
                    throw new RuntimeException('PIN must be at least 4 digits.');
                }
                upsert_setting($pdo, 'app_pin_hash', password_hash($newPin, PASSWORD_DEFAULT));
            }
            echo json_encode(['ok' => true]);
            break;
        }

        case 'clear_all_data': {
            $pin = trim((string) ($body['pin'] ?? ''));
            $bioVerified = !empty($body['biometric_verified']);
            if (!$bioVerified) {
                if ($pin === '' || !verify_app_pin($pdo, $pin)) {
                    throw new RuntimeException('Invalid PIN. Confirmation required to clear all data.');
                }
            }
            $pdo->beginTransaction();
            try {
                foreach (['account_transactions', 'ledger_entries', 'accounts', 'parties'] as $tbl) {
                    $pdo->exec("DELETE FROM {$tbl}");
                }
                upsert_setting($pdo, 'initial_seed_done', '1');
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
            echo json_encode(['ok' => true, 'message' => 'All data cleared']);
            break;
        }

        case 'restore_db': {
            if (get_active_db_driver($pdo) !== 'sqlite') {
                throw new RuntimeException('Database restore is only supported in SQLite / offline mode.');
            }
            if (empty($_FILES['db_file']) || ($_FILES['db_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Please select a valid .db backup file.');
            }
            $tmpPath = (string) $_FILES['db_file']['tmp_name'];
            $fp = fopen($tmpPath, 'rb');
            $header = $fp ? fread($fp, 16) : '';
            if ($fp) fclose($fp);
            if ($header !== "SQLite format 3\0") {
                throw new RuntimeException('Invalid file: not a SQLite 3 database.');
            }

            // Validate core tables exist in the backup
            $testPdo = new PDO('sqlite:' . $tmpPath, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            $tables = $testPdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
            $testPdo = null;
            foreach (['parties', 'ledger_entries', 'settings'] as $reqTable) {
                if (!in_array($reqTable, $tables, true)) {
                    throw new RuntimeException("Backup file is missing required table: {$reqTable}");
                }
            }

            $envPath = getenv('APP_SQLITE_PATH');
            $targetPath = ($envPath !== false && trim($envPath) !== '')
                ? $envPath
                : (dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'accountbook.sqlite');

            $pdo = null;
            reset_db_connection();
            @unlink($targetPath . '-wal');
            @unlink($targetPath . '-shm');
            if (!@copy($tmpPath, $targetPath)) {
                throw new RuntimeException('Failed to write restored database file.');
            }
            // Ensure any newer migrations run on the restored DB
            $restoredPdo = init_sqlite_pdo(false);
            $restoredPdo = null;
            echo json_encode(['ok' => true, 'message' => 'Database restored successfully']);
            break;
        }

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Unknown action']);
    }
} catch (Throwable $ex) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $ex->getMessage()]);
}
