<?php
/**
 * QuickPOS – AJAX: Search clients (cashier/ajax/search_clients.php)
 * Called by POS and cashier portal for real-time client lookup
 */
require_once '../../includes/db_connect.php';
require_once '../../includes/functions.php';

check_login();
check_role(['cashier', 'admin']);

header('Content-Type: application/json');

$q = trim($_GET['q'] ?? '');
if (strlen($q) < 1) {
    echo json_encode(['clients' => []]);
    exit;
}

global $pdo;
$like = '%' . $q . '%';

try {
    $stmt = $pdo->prepare(
        "SELECT id, firstname, lastname, phone, email
         FROM users
         WHERE role = 'client'
           AND (firstname LIKE ? OR lastname LIKE ? OR phone LIKE ?
                OR email LIKE ? OR CONCAT(firstname,' ',lastname) LIKE ?)
         ORDER BY firstname, lastname
         LIMIT 15"
    );
    $stmt->execute([$like, $like, $like, $like, $like]);
    $clients = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['clients' => $clients]);
} catch (Exception $e) {
    error_log("search_clients error: " . $e->getMessage());
    echo json_encode(['clients' => [], 'error' => 'Search failed']);
}
