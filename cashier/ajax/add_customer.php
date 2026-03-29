<?php
/**
 * QuickPOS – AJAX: Add Customer (cashier/ajax/add_customer.php)
 * Fixed: email optional, lastname optional, no crash on duplicates
 */
require_once '../../includes/db_connect.php';
require_once '../../includes/functions.php';

check_login();
check_role(['cashier', 'admin']);

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'POST only']); exit;
}

global $pdo;

$firstname = trim($_POST['firstname'] ?? '');
$lastname  = trim($_POST['lastname']  ?? '');
$phone     = trim($_POST['phone']     ?? '');
$email     = trim($_POST['email']     ?? '');

if (!$firstname) {
    echo json_encode(['success' => false, 'message' => 'First name is required']); exit;
}

// If no valid email, generate placeholder
if (!$email || strpos($email, 'noemail.local') !== false || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $slug  = strtolower(preg_replace('/[^a-z0-9]/i', '', $firstname . $lastname));
    $email = 'cust_' . $slug . '_' . time() . '@noemail.local';
}

try {
    // Return existing customer if phone matches
    if ($phone) {
        $dup = $pdo->prepare("SELECT id,firstname,lastname FROM users WHERE phone=? AND role='client' LIMIT 1");
        $dup->execute([$phone]);
        $ex = $dup->fetch();
        if ($ex) {
            echo json_encode(['success'=>true,'customer_id'=>(int)$ex['id'],
                'message'=>'Existing: '.$ex['firstname'].' '.$ex['lastname'],'existing'=>true]); exit;
        }
    }

    // Ensure unique email
    $ec = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email=?");
    $ec->execute([$email]);
    if ($ec->fetchColumn()) {
        $email = 'cust_'.time().'_'.rand(100,999).'@noemail.local';
    }

    $pass = password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
    $pdo->prepare("INSERT INTO users (firstname,lastname,email,phone,password,role,date_created) VALUES (?,?,?,?,?,'client',NOW())")
        ->execute([$firstname, $lastname, $email, $phone, $pass]);

    echo json_encode(['success'=>true,'customer_id'=>(int)$pdo->lastInsertId(),'message'=>'Customer added']);
} catch (Exception $e) {
    error_log("add_customer: ".$e->getMessage());
    echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
}
