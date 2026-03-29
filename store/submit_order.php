<?php
/**
 * QuickPOS Store – Order Submission Endpoint (store/submit_order.php)
 * Handles checkout: saves order, returns payment instructions + receipt
 */
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok'=>false,'msg'=>'POST only']); exit;
}

global $pdo;

function storeGetS(PDO $p, string $k, string $d=''): string {
    try { $s=$p->prepare("SELECT setting_value FROM settings WHERE setting_key=?"); $s->execute([$k]); return (string)($s->fetchColumn()?:$d); }
    catch(Exception $e){ return $d; }
}

// ── Ensure online_orders table exists ──
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS `online_orders` (
        `id`               INT          NOT NULL AUTO_INCREMENT,
        `order_no`         VARCHAR(40)  NOT NULL UNIQUE,
        `customer_name`    VARCHAR(150) NOT NULL,
        `customer_phone`   VARCHAR(40)  NOT NULL,
        `customer_email`   VARCHAR(150) DEFAULT NULL,
        `delivery_address` TEXT         DEFAULT NULL,
        `delivery_notes`   TEXT         DEFAULT NULL,
        `items_json`       LONGTEXT     NOT NULL,
        `subtotal`         DECIMAL(15,2) NOT NULL,
        `tax_amount`       DECIMAL(15,2) NOT NULL DEFAULT 0.00,
        `total_amount`     DECIMAL(15,2) NOT NULL,
        `payment_method`   VARCHAR(50)  DEFAULT 'mobile_money',
        `payment_status`   ENUM('pending','confirmed','failed') DEFAULT 'pending',
        `status`           ENUM('pending','confirmed','processing','dispatched','delivered','cancelled') DEFAULT 'pending',
        `notes`            TEXT         DEFAULT NULL,
        `created_at`       TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch(Exception $e){}

$data = json_decode(file_get_contents('php://input'), true);
if (!$data) {
    parse_str(file_get_contents('php://input'), $data);
    if (!$data) $data = $_POST;
}

// Validate
$name    = trim($data['customer_name']  ?? '');
$phone   = trim($data['customer_phone'] ?? '');
$email   = trim($data['customer_email'] ?? '');
$address = trim($data['delivery_address'] ?? '');
$notes   = trim($data['delivery_notes']  ?? '');
$payMeth = trim($data['payment_method']  ?? 'mobile_money');
$items   = $data['items'] ?? [];
$taxRate = (float)storeGetS($pdo,'tax_rate','0');

if (!$name || !$phone) {
    echo json_encode(['ok'=>false,'msg'=>'Name and phone are required.']); exit;
}
if (empty($items)) {
    echo json_encode(['ok'=>false,'msg'=>'Cart is empty.']); exit;
}

// Calculate totals (verify server-side)
$subtotal = 0;
foreach ($items as &$item) {
    $prod = $pdo->prepare("SELECT selling_price,item_name,quantity FROM products WHERE id=? AND is_active=1");
    $prod->execute([$item['id']]);
    $row = $prod->fetch();
    if (!$row) continue;
    $item['price'] = (float)$row['selling_price'];
    $item['name']  = $row['item_name'];
    $item['qty']   = max(1, (int)$item['qty']);
    $subtotal += $item['price'] * $item['qty'];
}
unset($item);

$tax   = round($subtotal * $taxRate, 2);
$total = $subtotal + $tax;

// Generate order number
$orderNo = 'ORD-' . date('Ymd') . '-' . strtoupper(substr(md5(microtime()),0,5));

// Save order
$pdo->prepare("INSERT INTO online_orders (order_no,customer_name,customer_phone,customer_email,delivery_address,delivery_notes,items_json,subtotal,tax_amount,total_amount,payment_method,status)
    VALUES (?,?,?,?,?,?,?,?,?,?,'?','pending')")
    ->execute([$orderNo,$name,$phone,$email,$address,$notes,json_encode($items),$subtotal,$tax,$total]);
$orderId = $pdo->lastInsertId();

// Also try to find/create user in users table
try {
    $existing = $pdo->prepare("SELECT id FROM users WHERE phone=? OR email=? LIMIT 1");
    $existing->execute([$phone,$email?:$phone]);
    $uid = $existing->fetchColumn();
    if (!$uid && $name) {
        $parts = explode(' ',$name,2);
        $pdo->prepare("INSERT INTO users (firstname,lastname,email,password,phone,role) VALUES (?,?,?,?,?,'client')")
            ->execute([$parts[0],$parts[1]??'',$email?:'store_'.$phone.'@noemail.local',password_hash(bin2hex(random_bytes(8)),PASSWORD_DEFAULT),$phone]);
        $uid = $pdo->lastInsertId();
    }
} catch(Exception $e){}

// Get payment instructions for chosen method
$pmInstr = '';
try {
    $pmRow = $pdo->prepare("SELECT instructions,name FROM payment_methods WHERE code=? AND is_active=1 LIMIT 1");
    $pmRow->execute([$payMeth]);
    $pmData  = $pmRow->fetch();
    $pmInstr = $pmData['instructions'] ?? '';
    $pmName  = $pmData['name']         ?? ucfirst(str_replace('_',' ',$payMeth));
} catch(Exception $e){ $pmName = ucfirst(str_replace('_',' ',$payMeth)); }

$storeName = storeGetS($pdo,'store_name','QuickPOS Store');
$storePh   = storeGetS($pdo,'store_phone','');
$storeAddr = storeGetS($pdo,'store_address','');
$sym       = storeGetS($pdo,'currency_symbol','K');

log_activity($pdo,'online_order_placed','Store','Order '.$orderNo.' — '.$name.' — '.$sym.number_format($total,2));

echo json_encode([
    'ok'          => true,
    'order_no'    => $orderNo,
    'order_id'    => $orderId,
    'total'       => $total,
    'subtotal'    => $subtotal,
    'tax'         => $tax,
    'currency'    => $sym,
    'payment_method_name' => $pmName,
    'payment_instructions'=> $pmInstr,
    'store_name'  => $storeName,
    'store_phone' => $storePh,
    'store_address'=> $storeAddr,
    'items'       => $items,
    'customer'    => ['name'=>$name,'phone'=>$phone,'email'=>$email,'address'=>$address],
]);
