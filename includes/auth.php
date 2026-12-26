<?php
declare(strict_types=1);

function start_app_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_name('ACCOUNTBOOK_SESS');
        session_start();
    }
}

function is_pin_enabled(PDO $pdo): bool
{
    $stmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = 'pin_enabled' LIMIT 1");
    $stmt->execute();
    $val = $stmt->fetchColumn();
    return $val === false ? true : ($val === '1');
}

function verify_app_pin(PDO $pdo, string $pin): bool
{
    $stmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = 'app_pin_hash' LIMIT 1");
    $stmt->execute();
    $hash = (string) $stmt->fetchColumn();
    if ($hash === '') {
        return $pin === '1234';
    }
    return password_verify($pin, $hash);
}

function is_unlocked(PDO $pdo): bool
{
    if (!is_pin_enabled($pdo)) {
        return true;
    }
    start_app_session();
    return !empty($_SESSION['ab_unlocked']);
}

function require_pin_auth(PDO $pdo, bool $isApi = false): void
{
    if (is_unlocked($pdo)) {
        return;
    }

    if ($isApi) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Session locked. Please unlock with PIN.']);
        exit;
    }

    $next = $_SERVER['REQUEST_URI'] ?? 'index.php';
    header('Location: login.php?next=' . urlencode($next));
    exit;
}
