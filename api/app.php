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

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Unknown action']);
    }
} catch (Throwable $ex) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $ex->getMessage()]);
}
