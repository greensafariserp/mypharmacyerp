<?php
/**
 * process_sale.php
 * Handles sale processing from POS interface
 */

// Output buffering FIRST — before anything else
ob_start();

// Error reporting — log only, never display
error_reporting(E_ALL);
ini_set('display_errors', 0);

// Required includes — functions.php calls session_start() at its very top,
// so the session is live by the time we reach any $_SESSION reads below.
require_once 'includes/db_connect.php';
require_once 'includes/functions.php'; // ← session_start() lives here
require_once 'includes/class.Sale.php';

// Clear any stray output from includes before we send JSON
ob_clean();

// JSON header
header('Content-Type: application/json');

// ── DEBUG: uncomment these two lines temporarily if still getting the error ──
// error_log('SESSION contents: ' . print_r($_SESSION, true));
// error_log('session_id: ' . session_id());
// ─────────────────────────────────────────────────────────────────────────────

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method. Use POST.'
    ]);
    ob_end_flush();
    exit;
}

// Decode JSON body
$jsonInput = file_get_contents('php://input');
error_log("process_sale.php: raw input length=" . strlen($jsonInput));

$data = json_decode($jsonInput, true);

if (!$data || json_last_error() !== JSON_ERROR_NONE) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid JSON: ' . json_last_error_msg()
    ]);
    ob_end_flush();
    exit;
}

// Validate action
if (($data['action'] ?? '') !== 'save_sale') {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid action: ' . ($data['action'] ?? 'none')
    ]);
    ob_end_flush();
    exit;
}

// Validate cart
if (empty($data['cart']) || !is_array($data['cart'])) {
    echo json_encode([
        'success' => false,
        'message' => 'Cart is empty or invalid'
    ]);
    ob_end_flush();
    exit;
}

try {
    global $pdo;

    if (!isset($pdo)) {
        throw new Exception("Database connection not available");
    }

    $saleModel = new Sale($pdo);

    // ── GET USER ID ───────────────────────────────────────────────────────────
    // Try the standard key first, then common alternates used by different
    // login systems. Add/remove keys to match whatever your login script sets.
    $userId = $_SESSION['user_id']
           ?? $_SESSION['userid']
           ?? $_SESSION['id']
           ?? $_SESSION['userID']
           ?? 0;

    $userId = (int)$userId;

    if ($userId <= 0) {
        // Log exactly what IS in the session so you can identify the right key
        error_log("process_sale.php: session user_id not found. Session keys: "
            . implode(', ', array_keys($_SESSION))
            . " | session_id=" . session_id()
        );
        throw new Exception("Invalid user session. Please log in again.");
    }
    // ─────────────────────────────────────────────────────────────────────────

    error_log("process_sale.php: processing sale for user_id=$userId, items=" . count($data['cart']));

    $saleData = [
        'subtotal'        => (float)($data['subtotal']        ?? 0),
        'tax'             => (float)($data['tax']             ?? 0),
        'total'           => (float)($data['total']           ?? 0),
        'amount_tendered' => (float)($data['amount_tendered'] ?? 0),
        'change_due'      => (float)($data['change_due']      ?? 0),
        'payment_method'  => $data['payment_method']          ?? 'cash',
        'client_id'       => !empty($data['client_id']) ? (int)$data['client_id'] : null,
        'currency'        => $data['currency']                ?? 'ZMW',
        'exchange_rate'   => (float)($data['exchange_rate']   ?? 1),
        'cart'            => $data['cart'],
    ];

    $saleId = $saleModel->saveSale($saleData, $userId);

    if ($saleId) {
        error_log("process_sale.php: sale saved OK, id=$saleId, total=" . $saleData['total']);
        echo json_encode([
            'success'    => true,
            'sale_id'    => $saleId,
            'message'    => 'Sale recorded successfully',
            'sale_total' => $saleData['total']
        ]);
    } else {
        throw new Exception("saveSale() returned false — check Sale class and DB logs");
    }

} catch (PDOException $e) {
    error_log("process_sale.php PDO error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    error_log("process_sale.php error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

ob_end_flush();
exit;

/*
 * ── STILL GETTING "Invalid user session" AFTER THIS FIX? ───────────────────
 *
 * The error log will now print the actual session keys. Find the line:
 *   "Session keys: ..."
 * in your PHP error log and use THAT key name above instead of 'user_id'.
 *
 * Other things to check:
 *
 * 1. functions.php or db_connect.php calling session_start() a second time
 *    — search those files for session_start() and remove/guard them with
 *      if (session_status() === PHP_SESSION_NONE) { session_start(); }
 *
 * 2. session_regenerate_id(true) in your login flow wiping the session before
 *    this page reads it — make sure regeneration only happens at login, not
 *    on every request.
 *
 * 3. pos.php and process_sale.php on different paths/subdomains
 *    — the session cookie won't be sent cross-path unless session.cookie_path
 *      is set to '/' in php.ini or at the top of your login script:
 *        ini_set('session.cookie_path', '/');
 * ────────────────────────────────────────────────────────────────────────────
 */