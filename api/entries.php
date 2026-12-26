<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

$pdo = get_db();
require_pin_auth($pdo, true);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '', true);
if (!is_array($data)) {
    $data = $_POST;
}

$action = (string) ($data['action'] ?? '');

try {
    switch ($action) {
        case 'add_entry':
        case 'update_entry': {
            $id = (int) ($data['id'] ?? 0);
            $partyId = (int) ($data['party_id'] ?? 0);
            $entryDate = parse_date_input($data['entry_date'] ?? date('Y-m-d'));
            if ($entryDate === '') {
                throw new RuntimeException('Invalid date format. Use dd-mm-yyyy.');
            }
            $entryType = trim((string) ($data['entry_type'] ?? 'mall'));
            $farmName = trim((string) ($data['farm_name'] ?? ''));
            $vehicleNo = strtoupper(trim((string) ($data['vehicle_no'] ?? '')));
            $notes = trim((string) ($data['notes'] ?? ''));

            if (!get_party($pdo, $partyId)) {
                throw new RuntimeException('Selected party does not exist.');
            }
            if (!in_array($entryType, ['mall', 'payment'], true)) {
                throw new RuntimeException('Invalid entry type.');
            }

            if ($entryType === 'mall') {
                $weightKg = (float) ($data['weight_kg'] ?? 0);
                $rate = (float) ($data['rate'] ?? 0);
                $mallAmount = isset($data['mall_amount']) && (float) $data['mall_amount'] > 0
                    ? (float) $data['mall_amount']
                    : round($weightKg * $rate, 2);

                if ($weightKg <= 0 || $rate <= 0 || $mallAmount <= 0) {
                    throw new RuntimeException('Weight and Rate must be greater than zero.');
                }

                $paymentMethod = '';
                $paymentAmount = 0.0;
                $accountId = null;
                $billNo = trim((string) ($data['bill_no'] ?? ''));
                if ($billNo === '' && $action === 'add_entry') {
                    $billNo = generate_next_bill_no($pdo);
                }
            } else {
                $accountId = isset($data['account_id']) && (int) $data['account_id'] > 0 ? (int) $data['account_id'] : null;
                $paymentMethod = trim((string) ($data['payment_method'] ?? ''));
                if ($accountId !== null) {
                    $accRow = get_account($pdo, $accountId);
                    if ($accRow) {
                        $paymentMethod = $accRow['name'];
                    }
                } elseif ($paymentMethod !== '') {
                    $stmtAcc = $pdo->prepare('SELECT id, name FROM accounts WHERE LOWER(name) = LOWER(:n) LIMIT 1');
                    $stmtAcc->execute([':n' => $paymentMethod]);
                    $foundAcc = $stmtAcc->fetch();
                    if ($foundAcc) {
                        $accountId = (int) $foundAcc['id'];
                        $paymentMethod = $foundAcc['name'];
                    }
                }
                if ($paymentMethod === '') {
                    $paymentMethod = 'Cash';
                }
                $paymentAmount = (float) ($data['payment_amount'] ?? 0);
                if ($paymentAmount <= 0) {
                    throw new RuntimeException('Payment amount must be greater than zero.');
                }

                $weightKg = 0.0;
                $rate = 0.0;
                $mallAmount = 0.0;
                $billNo = '';
            }

            if ($action === 'add_entry') {
                $stmt = $pdo->prepare('
                    INSERT INTO ledger_entries
                        (party_id, entry_date, entry_type, farm_name, vehicle_no, weight_kg, rate, payment_method, account_id, notes, mall_amount, payment_amount, bill_no)
                    VALUES
                        (:party_id, :entry_date, :entry_type, :farm_name, :vehicle_no, :weight_kg, :rate, :payment_method, :account_id, :notes, :mall_amount, :payment_amount, :bill_no)
                ');
                $stmt->execute([
                    ':party_id' => $partyId,
                    ':entry_date' => $entryDate,
                    ':entry_type' => $entryType,
                    ':farm_name' => $farmName,
                    ':vehicle_no' => $vehicleNo,
                    ':weight_kg' => $weightKg,
                    ':rate' => $rate,
                    ':payment_method' => $paymentMethod,
                    ':account_id' => $accountId,
                    ':notes' => $notes,
                    ':mall_amount' => $mallAmount,
                    ':payment_amount' => $paymentAmount,
                    ':bill_no' => $billNo,
                ]);
                $newId = (int) $pdo->lastInsertId();
                echo json_encode(['ok' => true, 'id' => $newId, 'bill_no' => $billNo]);
            } else {
                if ($id <= 0) {
                    throw new RuntimeException('Invalid entry ID.');
                }
                $stmt = $pdo->prepare('
                    UPDATE ledger_entries SET
                        entry_date = :entry_date,
                        entry_type = :entry_type,
                        farm_name = :farm_name,
                        vehicle_no = :vehicle_no,
                        weight_kg = :weight_kg,
                        rate = :rate,
                        payment_method = :payment_method,
                        account_id = :account_id,
                        notes = :notes,
                        mall_amount = :mall_amount,
                        payment_amount = :payment_amount
                    WHERE id = :id AND party_id = :party_id
                ');
                $stmt->execute([
                    ':id' => $id,
                    ':party_id' => $partyId,
                    ':entry_date' => $entryDate,
                    ':entry_type' => $entryType,
                    ':farm_name' => $farmName,
                    ':vehicle_no' => $vehicleNo,
                    ':weight_kg' => $weightKg,
                    ':rate' => $rate,
                    ':payment_method' => $paymentMethod,
                    ':account_id' => $accountId,
                    ':notes' => $notes,
                    ':mall_amount' => $mallAmount,
                    ':payment_amount' => $paymentAmount,
                ]);
                echo json_encode(['ok' => true, 'id' => $id]);
            }
            break;
        }

        case 'delete_entry': {
            $id = (int) ($data['id'] ?? 0);
            if ($id <= 0) {
                throw new RuntimeException('Invalid entry ID.');
            }
            $pdo->prepare('DELETE FROM ledger_entries WHERE id = :id')->execute([':id' => $id]);
            echo json_encode(['ok' => true]);
            break;
        }

        case 'add_party': {
            $name = trim((string) ($data['name'] ?? ''));
            $phone = trim((string) ($data['phone'] ?? ''));
            $address = trim((string) ($data['address'] ?? ''));
            $opening = (float) ($data['opening_balance'] ?? 0);
            if ($name === '') {
                throw new RuntimeException('Party name is required.');
            }
            $stmt = $pdo->prepare('INSERT INTO parties (name, phone, address, opening_balance) VALUES (:name, :phone, :address, :opening)');
            $stmt->execute([
                ':name' => $name,
                ':phone' => $phone,
                ':address' => $address,
                ':opening' => $opening,
            ]);
            echo json_encode(['ok' => true, 'party_id' => (int) $pdo->lastInsertId()]);
            break;
        }

        case 'update_party': {
            $partyId = (int) ($data['party_id'] ?? 0);
            $name = trim((string) ($data['name'] ?? ''));
            $phone = trim((string) ($data['phone'] ?? ''));
            $address = trim((string) ($data['address'] ?? ''));
            $opening = (float) ($data['opening_balance'] ?? 0);
            if ($partyId <= 0 || $name === '') {
                throw new RuntimeException('Party ID and name are required.');
            }
            $stmt = $pdo->prepare('UPDATE parties SET name = :name, phone = :phone, address = :address, opening_balance = :opening WHERE id = :id');
            $stmt->execute([
                ':id' => $partyId,
                ':name' => $name,
                ':phone' => $phone,
                ':address' => $address,
                ':opening' => $opening,
            ]);
            echo json_encode(['ok' => true]);
            break;
        }

        case 'add_account': {
            $name = trim((string) ($data['name'] ?? ''));
            $type = trim((string) ($data['account_type'] ?? 'bank'));
            $accNum = trim((string) ($data['account_number'] ?? ''));
            $opening = (float) ($data['opening_balance'] ?? 0);
            if ($name === '') {
                throw new RuntimeException('Account name is required.');
            }
            if (!in_array($type, ['bank', 'cash'], true)) {
                $type = 'bank';
            }
            $stmt = $pdo->prepare('INSERT INTO accounts (name, account_type, account_number, opening_balance) VALUES (:name, :type, :num, :opening)');
            $stmt->execute([
                ':name' => $name,
                ':type' => $type,
                ':num' => $accNum,
                ':opening' => $opening,
            ]);
            echo json_encode(['ok' => true, 'account_id' => (int) $pdo->lastInsertId()]);
            break;
        }

        case 'update_account': {
            $accountId = (int) ($data['account_id'] ?? 0);
            $name = trim((string) ($data['name'] ?? ''));
            $type = trim((string) ($data['account_type'] ?? 'bank'));
            $accNum = trim((string) ($data['account_number'] ?? ''));
            $opening = (float) ($data['opening_balance'] ?? 0);
            if ($accountId <= 0 || $name === '') {
                throw new RuntimeException('Account ID and name are required.');
            }
            if (!in_array($type, ['bank', 'cash'], true)) {
                $type = 'bank';
            }
            $stmt = $pdo->prepare('UPDATE accounts SET name = :name, account_type = :type, account_number = :num, opening_balance = :opening WHERE id = :id');
            $stmt->execute([
                ':id' => $accountId,
                ':name' => $name,
                ':type' => $type,
                ':num' => $accNum,
                ':opening' => $opening,
            ]);
            echo json_encode(['ok' => true]);
            break;
        }

        case 'add_account_tx': {
            $accountId = (int) ($data['account_id'] ?? 0);
            $txDate = parse_date_input($data['tx_date'] ?? date('Y-m-d'));
            $txType = trim((string) ($data['tx_type'] ?? 'in'));
            $amount = (float) ($data['amount'] ?? 0);
            $description = trim((string) ($data['description'] ?? ''));
            $reference = trim((string) ($data['reference'] ?? ''));

            if (!get_account($pdo, $accountId)) {
                throw new RuntimeException('Selected account does not exist.');
            }
            if ($txDate === '') {
                throw new RuntimeException('Invalid date format. Use dd-mm-yyyy.');
            }
            if (!in_array($txType, ['in', 'out'], true)) {
                throw new RuntimeException('Invalid transaction type.');
            }
            if ($amount <= 0) {
                throw new RuntimeException('Amount must be greater than zero.');
            }
            if ($description === '') {
                $description = $txType === 'in' ? 'Cash/Bank Deposit' : 'Cash/Bank Withdrawal / Expense';
            }

            $stmt = $pdo->prepare('
                INSERT INTO account_transactions (account_id, tx_date, tx_type, amount, description, reference)
                VALUES (:aid, :dt, :tp, :amt, :desc, :ref)
            ');
            $stmt->execute([
                ':aid' => $accountId,
                ':dt' => $txDate,
                ':tp' => $txType,
                ':amt' => $amount,
                ':desc' => $description,
                ':ref' => $reference,
            ]);
            echo json_encode(['ok' => true, 'id' => (int) $pdo->lastInsertId()]);
            break;
        }

        case 'delete_account_tx': {
            $id = (int) ($data['id'] ?? 0);
            if ($id <= 0) {
                throw new RuntimeException('Invalid transaction ID.');
            }
            $pdo->prepare('DELETE FROM account_transactions WHERE id = :id')->execute([':id' => $id]);
            echo json_encode(['ok' => true]);
            break;
        }

        case 'save_settings': {
            $allowed = ['company_name', 'company_tagline', 'company_phone', 'company_address', 'currency_symbol'];
            foreach ($allowed as $key) {
                if (isset($data[$key])) {
                    upsert_setting($pdo, $key, trim((string) $data[$key]));
                }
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
