<?php
/**
 * QuickPOS Cashier - Customer Profile (cashier/customer_profile.php)
 * Consolidated page for managing client quotes, invoices, and laybys
 * Now includes view functionality for all document types
 */

require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.User.php';
require_once '../includes/class.Product.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Security Check
check_login();
check_role(['cashier', 'admin']);

// Check if customer ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: customer_search.php');
    exit;
}

$customer_id = intval($_GET['id']);
$userModel = new User($pdo);
$productModel = new Product($pdo);
$cashier_id = $_SESSION['user_id'];

// Get customer details
$customer = $userModel->getUserById($customer_id);
if (!$customer || ($customer['role'] !== 'client' && $_SESSION['user_role'] !== 'admin')) {
    $_SESSION['error_message'] = 'Client not found or access denied';
    header('Location: customer_search.php');
    exit;
}

// Get current cashier details for header
$currentUser = $userModel->getUserById($cashier_id);
$userName = htmlspecialchars($currentUser['firstname'] . ' ' . $currentUser['lastname']);

// Get all products for selection
$products = $productModel->getAllActiveProducts();

// Get configuration for tax settings
$configStmt = $pdo->query("SELECT * FROM Configuration LIMIT 1");
$config = $configStmt->fetch(PDO::FETCH_ASSOC);
$taxRate = isset($config['tax_rate']) ? floatval($config['tax_rate']) : 0;
$taxEnabled = isset($config['tax_enabled']) ? boolval($config['tax_enabled']) : false;

// Helper functions for creating documents
function createQuote($data) {
    global $pdo, $taxEnabled, $taxRate;
    
    try {
        $pdo->beginTransaction();
        
        // Generate quote number
        $quote_number = 'QUOTE-' . date('Ymd') . '-' . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
        
        // Calculate tax if enabled
        $tax_amount = $taxEnabled ? $data['subtotal'] * ($taxRate / 100) : 0;
        $total_with_tax = $data['subtotal'] + $tax_amount;
        
        // Insert quote
        $stmt = $pdo->prepare("
            INSERT INTO quotes (quote_number, customer_id, cashier_id, total_amount, status, valid_until, notes, created_at)
            VALUES (?, ?, ?, ?, 'pending', ?, ?, NOW())
        ");
        $stmt->execute([
            $quote_number,
            $data['customer_id'],
            $data['cashier_id'],
            $total_with_tax,
            $data['valid_until'],
            $data['notes']
        ]);
        
        $quote_id = $pdo->lastInsertId();
        
        // Insert quote items
        foreach ($data['items'] as $item) {
            $stmt = $pdo->prepare("
                INSERT INTO quote_items (quote_id, product_id, product_name, unit_price, quantity, subtotal)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $quote_id,
                $item['product_id'] ?? null,
                $item['description'],
                $item['unit_price'],
                $item['quantity'],
                $item['subtotal']
            ]);
        }
        
        $pdo->commit();
        return $quote_id;
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Create quote error: " . $e->getMessage());
        return false;
    }
}

function createSale($data) {
    global $pdo, $taxEnabled, $taxRate;
    
    error_log("=== CREATESALE FUNCTION START ===");
    error_log("Data received: " . print_r($data, true));
    
    try {
        $pdo->beginTransaction();
        error_log("Transaction started");
        
        // Validate required data
        if (empty($data['items'])) {
            throw new Exception("No items in sale");
        }
        
        // Check if amount paid is sufficient
        $tax_amount = $taxEnabled ? $data['subtotal'] * ($taxRate / 100) : 0;
        $total_with_tax = $data['subtotal'] + $tax_amount;
        
        error_log("Calculated tax: " . $tax_amount);
        error_log("Total with tax: " . $total_with_tax);
        
        if (($data['amount_paid'] ?? 0) < $total_with_tax) {
            throw new Exception("Amount paid (R" . $data['amount_paid'] . ") is less than total amount (R" . $total_with_tax . ")");
        }
        
        // Get or create cashier session
        $cashier_id = $data['cashier_id'];
        $sessionStmt = $pdo->prepare("SELECT * FROM cashier_sessions WHERE cashier_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1");
        $sessionStmt->execute([$cashier_id]);
        $session = $sessionStmt->fetch(PDO::FETCH_ASSOC);
        
        $session_id = null;
        if (!$session) {
            // Try to create a new session
            try {
                $sessionStmt = $pdo->prepare("INSERT INTO cashier_sessions (cashier_id, start_time, status) VALUES (?, NOW(), 'active')");
                $sessionStmt->execute([$cashier_id]);
                $session_id = $pdo->lastInsertId();
                error_log("Created new session ID: " . $session_id);
            } catch (Exception $e) {
                error_log("Could not create session: " . $e->getMessage());
                // Continue without session ID
            }
        } else {
            $session_id = $session['id'];
            error_log("Using existing session ID: " . $session_id);
        }
        
        // Calculate change
        $change_given = max(0, $data['amount_paid'] - $total_with_tax);
        
        // Generate receipt number
        $receipt_number = 'REC-' . date('YmdHis') . '-' . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
        
        error_log("Receipt number: " . $receipt_number);
        error_log("Change given: " . $change_given);
        
        // Insert sale
        $stmt = $pdo->prepare("
            INSERT INTO sales (user_id, cashier_id, session_id, subtotal, total_amount, tax_amount, 
                              amount_paid, change_given, payment_method, status, receipt_number, sale_time, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'completed', ?, NOW(), ?)
        ");
        
        $result = $stmt->execute([
            $data['customer_id'],
            $data['cashier_id'],
            $session_id,
            $data['subtotal'],
            $total_with_tax,
            $tax_amount,
            $data['amount_paid'],
            $change_given,
            $data['payment_method'],
            $receipt_number,
            $data['notes'] ?? ''
        ]);
        
        if (!$result) {
            $errorInfo = $stmt->errorInfo();
            error_log("Sale insert error: " . print_r($errorInfo, true));
            throw new Exception("Failed to insert sale: " . $errorInfo[2]);
        }
        
        $sale_id = $pdo->lastInsertId();
        error_log("Sale inserted successfully. ID: " . $sale_id);
        
        // Insert sale items
        foreach ($data['items'] as $index => $item) {
            error_log("Processing item " . $index . ": " . print_r($item, true));
            
            // Get product details
            $product_id = $item['product_id'] ?? null;
            $cost_price = 0;
            
            if (!empty($product_id)) {
                try {
                    $costStmt = $pdo->prepare("SELECT cost_price FROM Products WHERE id = ?");
                    $costStmt->execute([$product_id]);
                    $cost = $costStmt->fetch(PDO::FETCH_ASSOC);
                    $cost_price = $cost ? $cost['cost_price'] : 0;
                    error_log("Product " . $product_id . " cost price: " . $cost_price);
                } catch (Exception $e) {
                    error_log("Could not get cost price for product " . $product_id . ": " . $e->getMessage());
                }
            }
            
            $stmt = $pdo->prepare("
                INSERT INTO sale_items (sale_id, product_id, item_name, quantity, unit_price, cost_price)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            
            $item_result = $stmt->execute([
                $sale_id,
                $product_id,
                $item['description'],
                $item['quantity'],
                $item['unit_price'],
                $cost_price
            ]);
            
            if (!$item_result) {
                $errorInfo = $stmt->errorInfo();
                error_log("Sale item insert error: " . print_r($errorInfo, true));
                throw new Exception("Failed to insert sale item: " . $errorInfo[2]);
            }
            
            error_log("Item inserted successfully");
            
            // Update stock quantity if product exists
            if (!empty($product_id)) {
                try {
                    $updateStmt = $pdo->prepare("UPDATE Products SET quantity = quantity - ? WHERE id = ?");
                    $updateResult = $updateStmt->execute([$item['quantity'], $product_id]);
                    
                    if ($updateResult) {
                        error_log("Stock updated for product ID: " . $product_id);
                    } else {
                        error_log("Stock update failed for product ID: " . $product_id);
                    }
                } catch (Exception $e) {
                    error_log("Could not update stock for product " . $product_id . ": " . $e->getMessage());
                    // Continue even if stock update fails
                }
            }
        }
        
        $pdo->commit();
        error_log("Transaction committed successfully");
        error_log("=== CREATESALE FUNCTION END - SUCCESS ===");
        
        return $sale_id;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
            error_log("Transaction rolled back");
        }
        
        error_log("Create sale error: " . $e->getMessage());
        error_log("Error trace: " . $e->getTraceAsString());
        error_log("=== CREATESALE FUNCTION END - ERROR ===");
        
        return false;
    }
}

function createLayby($data) {
    global $pdo;
    
    try {
        error_log("Starting createLayby function");
        error_log("Data received: " . print_r($data, true));
        
        $pdo->beginTransaction();
        error_log("Transaction started");
        
        // Generate layby number
        $layby_number = 'LAYBY-' . date('Ymd') . '-' . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
        error_log("Generated layby number: " . $layby_number);
        
        // Insert layby
        $stmt = $pdo->prepare("
            INSERT INTO laybys (customer_id, cashier_id, quote_id, total_amount, deposit_amount, balance_amount, 
                               due_date, payment_plan, status, terms, notes, layby_number, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?, NOW())
        ");
        
        error_log("Preparing to insert layby with values:");
        error_log("customer_id: " . $data['customer_id']);
        error_log("cashier_id: " . $data['cashier_id']);
        error_log("quote_id: " . ($data['quote_id'] ?? 'NULL'));
        error_log("total_amount: " . $data['total_amount']);
        error_log("deposit_amount: " . $data['deposit_amount']);
        error_log("balance_amount: " . $data['balance_amount']);
        error_log("due_date: " . $data['due_date']);
        error_log("payment_plan: " . $data['payment_plan']);
        error_log("terms: " . $data['terms']);
        error_log("notes: " . $data['notes']);
        error_log("layby_number: " . $layby_number);
        
        $result = $stmt->execute([
            $data['customer_id'],
            $data['cashier_id'],
            $data['quote_id'] ?? null,
            $data['total_amount'],
            $data['deposit_amount'],
            $data['balance_amount'],
            $data['due_date'],
            $data['payment_plan'],
            $data['terms'],
            $data['notes'],
            $layby_number
        ]);
        
        if (!$result) {
            $errorInfo = $stmt->errorInfo();
            error_log("Failed to insert layby: " . print_r($errorInfo, true));
            throw new Exception("Failed to insert layby: " . $errorInfo[2]);
        }
        
        $layby_id = $pdo->lastInsertId();
        error_log("Layby inserted successfully. ID: " . $layby_id);
        
        // Insert layby items
        error_log("Number of items to insert: " . count($data['items']));
        
        foreach ($data['items'] as $index => $item) {
            error_log("Processing item $index: " . print_r($item, true));
            
            // Ensure product_id is not null
            $product_id = $item['product_id'] ?? null;
            if (empty($product_id) || $product_id === null) {
                // Get any active product as default
                $product_stmt = $pdo->prepare("SELECT id FROM Products WHERE is_active = 1 AND quantity > 0 LIMIT 1");
                $product_stmt->execute();
                $default_product = $product_stmt->fetch(PDO::FETCH_ASSOC);
                $product_id = $default_product ? $default_product['id'] : 1;
                error_log("Using default product ID: " . $product_id);
            }
            
            $item_stmt = $pdo->prepare("
                INSERT INTO layby_items (layby_id, product_id, product_name, unit_price, quantity, subtotal)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            
            error_log("Inserting layby item with values:");
            error_log("layby_id: " . $layby_id);
            error_log("product_id: " . $product_id);
            error_log("product_name: " . $item['description']);
            error_log("unit_price: " . $item['unit_price']);
            error_log("quantity: " . $item['quantity']);
            error_log("subtotal: " . $item['subtotal']);
            
            $item_result = $item_stmt->execute([
                $layby_id,
                $product_id,
                $item['description'],
                $item['unit_price'],
                $item['quantity'],
                $item['subtotal']
            ]);
            
            if (!$item_result) {
                $errorInfo = $item_stmt->errorInfo();
                error_log("Failed to insert layby item: " . print_r($errorInfo, true));
                throw new Exception("Failed to insert layby item: " . $errorInfo[2]);
            }
            
            error_log("Item inserted successfully");
            
            // Check if reserved_quantity column exists before trying to update it
            try {
                $checkColumn = $pdo->query("SHOW COLUMNS FROM Products LIKE 'reserved_quantity'")->rowCount();
                if ($checkColumn > 0 && !empty($product_id)) {
                    $reserveStmt = $pdo->prepare("UPDATE Products SET reserved_quantity = COALESCE(reserved_quantity, 0) + ? WHERE id = ?");
                    $reserveResult = $reserveStmt->execute([$item['quantity'], $product_id]);
                    if ($reserveResult) {
                        error_log("Reserved quantity updated for product ID: " . $product_id);
                    } else {
                        error_log("Failed to update reserved quantity");
                    }
                }
            } catch (Exception $e) {
                error_log("Note: Could not update reserved quantity: " . $e->getMessage());
                // Continue even if this fails
            }
        }
        
        // Insert initial deposit payment
        if ($data['deposit_amount'] > 0) {
            error_log("Attempting to insert deposit payment: " . $data['deposit_amount']);
            
            try {
                // Check if layby_payments table exists
                $tableExists = $pdo->query("SHOW TABLES LIKE 'layby_payments'")->rowCount() > 0;
                
                if ($tableExists) {
                    // Check what columns exist
                    $columnStmt = $pdo->query("SHOW COLUMNS FROM layby_payments");
                    $columns = $columnStmt->fetchAll(PDO::FETCH_COLUMN);
                    
                    if (in_array('created_at', $columns)) {
                        $payment_stmt = $pdo->prepare("
                            INSERT INTO layby_payments (layby_id, amount, payment_method, notes, created_at)
                            VALUES (?, ?, 'cash', 'Initial deposit', NOW())
                        ");
                    } else {
                        $payment_stmt = $pdo->prepare("
                            INSERT INTO layby_payments (layby_id, amount, payment_method, notes)
                            VALUES (?, ?, 'cash', 'Initial deposit')
                        ");
                    }
                    
                    $payment_result = $payment_stmt->execute([$layby_id, $data['deposit_amount']]);
                    
                    if ($payment_result) {
                        error_log("Deposit payment inserted successfully");
                    } else {
                        $errorInfo = $payment_stmt->errorInfo();
                        error_log("Failed to insert deposit payment: " . print_r($errorInfo, true));
                        // Don't throw error, just log it
                    }
                } else {
                    error_log("layby_payments table does not exist, skipping deposit payment");
                }
            } catch (Exception $e) {
                error_log("Note: Could not insert layby payment: " . $e->getMessage());
                // Don't throw error, continue with layby creation
            }
        } else {
            error_log("No deposit amount to insert");
        }
        
        $pdo->commit();
        error_log("Transaction committed successfully");
        error_log("Layby created successfully with ID: " . $layby_id);
        
        return $layby_id;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
            error_log("Transaction rolled back due to error");
        }
        
        error_log("Create layby error: " . $e->getMessage());
        error_log("Error trace: " . $e->getTraceAsString());
        return false;
    }
}

// Check if we're viewing a specific document
$viewType = $_GET['view'] ?? '';
$viewId = isset($_GET['view_id']) ? intval($_GET['view_id']) : 0;

// Initialize document data
$viewDocument = null;
$viewItems = [];
$viewPayments = [];

// Load document if we're in view mode
if ($viewType && $viewId > 0) {
    switch ($viewType) {
        case 'quote':
            $stmt = $pdo->prepare("
                SELECT q.*, c.firstname as customer_first, c.lastname as customer_last,
                       u.firstname as cashier_first, u.lastname as cashier_last
                FROM quotes q
                LEFT JOIN users c ON q.customer_id = c.id
                LEFT JOIN users u ON q.cashier_id = u.id
                WHERE q.id = ? AND q.customer_id = ?
            ");
            $stmt->execute([$viewId, $customer_id]);
            $viewDocument = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($viewDocument) {
                $stmt = $pdo->prepare("SELECT * FROM quote_items WHERE quote_id = ?");
                $stmt->execute([$viewId]);
                $viewItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
            break;
            
        case 'sale':
            $stmt = $pdo->prepare("
                SELECT s.*, c.firstname as customer_first, c.lastname as customer_last,
                       u.firstname as cashier_first, u.lastname as cashier_last
                FROM sales s
                LEFT JOIN users c ON s.user_id = c.id
                LEFT JOIN users u ON s.cashier_id = u.id
                WHERE s.id = ? AND s.user_id = ?
            ");
            $stmt->execute([$viewId, $customer_id]);
            $viewDocument = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($viewDocument) {
                $stmt = $pdo->prepare("SELECT * FROM sale_items WHERE sale_id = ?");
                $stmt->execute([$viewId]);
                $viewItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
            break;
            
        case 'layby':
            $stmt = $pdo->prepare("
                SELECT l.*, c.firstname as customer_first, c.lastname as customer_last,
                       u.firstname as cashier_first, u.lastname as cashier_last
                FROM laybys l
                LEFT JOIN users c ON l.customer_id = c.id
                LEFT JOIN users u ON l.cashier_id = u.id
                WHERE l.id = ? AND l.customer_id = ?
            ");
            $stmt->execute([$viewId, $customer_id]);
            $viewDocument = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($viewDocument) {
                $stmt = $pdo->prepare("SELECT * FROM layby_items WHERE layby_id = ?");
                $stmt->execute([$viewId]);
                $viewItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // Get layby payments
                $stmt = $pdo->prepare("SELECT * FROM layby_payments WHERE layby_id = ? ORDER BY created_at DESC");
                $stmt->execute([$viewId]);
                $viewPayments = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
            break;
    }
}

// Get customer's purchase history
$purchaseHistory = [];
$totalSpent = 0;
$totalPurchases = 0;

try {
    // Get sales
    $stmt = $pdo->prepare("
        SELECT s.*, u.firstname, u.lastname 
        FROM sales s 
        LEFT JOIN users u ON s.cashier_id = u.id 
        WHERE s.user_id = ? 
        ORDER BY s.sale_time DESC 
        LIMIT 10
    ");
    $stmt->execute([$customer_id]);
    $purchaseHistory = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Calculate totals
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total_purchases, COALESCE(SUM(total_amount), 0) as total_spent
        FROM sales 
        WHERE user_id = ? AND status = 'completed'
    ");
    $stmt->execute([$customer_id]);
    $totals = $stmt->fetch(PDO::FETCH_ASSOC);
    $totalPurchases = $totals['total_purchases'] ?? 0;
    $totalSpent = $totals['total_spent'] ?? 0;
    
} catch (PDOException $e) {
    error_log("Purchase history error: " . $e->getMessage());
}

// Get quotes, and laybys for this customer
$quotes = [];
$laybys = [];

try {
    // Get quotes
    $stmt = $pdo->prepare("
        SELECT q.*, u.firstname, u.lastname 
        FROM quotes q 
        LEFT JOIN users u ON q.cashier_id = u.id 
        WHERE q.customer_id = ? 
        ORDER BY q.created_at DESC
    ");
    $stmt->execute([$customer_id]);
    $quotes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get laybys
    $stmt = $pdo->prepare("
        SELECT l.*, u.firstname, u.lastname 
        FROM laybys l 
        LEFT JOIN users u ON l.cashier_id = u.id 
        WHERE l.customer_id = ? 
        ORDER BY l.created_at DESC
    ");
    $stmt->execute([$customer_id]);
    $laybys = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log("Document fetch error: " . $e->getMessage());
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // Debug: Log all POST data
    error_log("POST action: " . $action);
    error_log("POST data: " . print_r($_POST, true));
    
    if ($action === 'create_invoice') {
        // Debug the incoming data
        error_log("=== CREATE INVOICE DEBUG ===");
        
        // Check items_json
        $items_json = $_POST['items_json'] ?? '[]';
        error_log("items_json raw: " . $items_json);
        
        $items = json_decode($items_json, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log("JSON decode error: " . json_last_error_msg());
            $_SESSION['error_message'] = 'Invalid items data: ' . json_last_error_msg();
        } else {
            error_log("Items decoded: " . print_r($items, true));
        }
        
        // Check numeric values
        $subtotal = floatval($_POST['subtotal'] ?? 0);
        $amount_paid = floatval($_POST['amount_paid'] ?? 0);
        error_log("Subtotal: " . $subtotal);
        error_log("Amount paid: " . $amount_paid);
        
        // Create new invoice (converted to sale in your system)
        $invoice_data = [
            'customer_id' => $customer_id,
            'cashier_id' => $cashier_id,
            'items' => $items,
            'subtotal' => $subtotal,
            'tax_amount' => floatval($_POST['tax_amount'] ?? 0),
            'total_amount' => floatval($_POST['total_amount'] ?? 0),
            'payment_method' => sanitize_input($_POST['payment_method'] ?? 'cash'),
            'amount_paid' => $amount_paid,
            'notes' => sanitize_input($_POST['notes'] ?? '')
        ];
        
        error_log("Invoice data prepared: " . print_r($invoice_data, true));
        
        if (createSale($invoice_data)) {
            $_SESSION['success_message'] = 'Sale created successfully';
            error_log("Sale created successfully");
        } else {
            $_SESSION['error_message'] = 'Failed to create sale';
            error_log("Sale creation failed");
        }
    }
    elseif ($action === 'update_customer') {
        // Update customer details
        $data = [
            'firstname' => sanitize_input($_POST['firstname']),
            'lastname' => sanitize_input($_POST['lastname']),
            'email' => filter_var($_POST['email'], FILTER_SANITIZE_EMAIL),
            'phone' => sanitize_input($_POST['phone']),
            'address' => sanitize_input($_POST['address'])
        ];
        
        if ($userModel->updateUser($customer_id, $data)) {
            $_SESSION['success_message'] = 'Customer details updated successfully';
            // Refresh customer data
            $customer = $userModel->getUserById($customer_id);
        } else {
            $_SESSION['error_message'] = 'Failed to update customer details';
        }
    }
    elseif ($action === 'create_quote') {
        // Create new quote
        $items_json = $_POST['items_json'] ?? '[]';
        $items = json_decode($items_json, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            $_SESSION['error_message'] = 'Invalid items data: ' . json_last_error_msg();
        } elseif (empty($items)) {
            $_SESSION['error_message'] = 'Please add at least one item to the quote';
        } else {
            $quote_data = [
                'customer_id' => $customer_id,
                'cashier_id' => $cashier_id,
                'items' => $items,
                'subtotal' => floatval($_POST['subtotal']),
                'notes' => sanitize_input($_POST['notes'] ?? ''),
                'valid_until' => $_POST['valid_until'] ?? date('Y-m-d', strtotime('+30 days'))
            ];
            
            if (createQuote($quote_data)) {
                $_SESSION['success_message'] = 'Quote created successfully';
            } else {
                $_SESSION['error_message'] = 'Failed to create quote';
            }
        }
    }
    elseif ($action === 'create_layby') {
        // Create new layby
        $items_json = $_POST['items_json'] ?? '[]';
        $items = json_decode($items_json, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            $_SESSION['error_message'] = 'Invalid items data: ' . json_last_error_msg();
        } elseif (empty($items)) {
            $_SESSION['error_message'] = 'Please add at least one item to the layby';
        } else {
            $layby_data = [
                'customer_id' => $customer_id,
                'cashier_id' => $cashier_id,
                'quote_id' => !empty($_POST['quote_id']) ? intval($_POST['quote_id']) : null,
                'items' => $items,
                'total_amount' => floatval($_POST['total_amount']),
                'deposit_amount' => floatval($_POST['deposit_amount']),
                'balance_amount' => floatval($_POST['balance_amount']),
                'due_date' => $_POST['due_date'] ?? date('Y-m-d', strtotime('+3 months')),
                'payment_plan' => sanitize_input($_POST['payment_plan'] ?? 'monthly'),
                'terms' => sanitize_input($_POST['terms'] ?? ''),
                'notes' => sanitize_input($_POST['notes'] ?? '')
            ];
            
            // Validate deposit (minimum 20%)
            if ($layby_data['deposit_amount'] < $layby_data['total_amount'] * 0.2) {
                $_SESSION['error_message'] = 'Minimum deposit should be at least 20% of the total amount';
            } else {
                if (createLayby($layby_data)) {
                    $_SESSION['success_message'] = 'Layby created successfully';
                } else {
                    $_SESSION['error_message'] = 'Failed to create layby';
                }
            }
        }
    }
    elseif ($action === 'update_quote_status' && !empty($_POST['quote_id'])) {
        $quote_id = intval($_POST['quote_id']);
        $status = $_POST['status'];
        
        $stmt = $pdo->prepare("UPDATE quotes SET status = ? WHERE id = ? AND customer_id = ?");
        if ($stmt->execute([$status, $quote_id, $customer_id])) {
            $_SESSION['success_message'] = 'Quote status updated';
        } else {
            $_SESSION['error_message'] = 'Failed to update quote status';
        }
    }
    elseif ($action === 'update_layby_status' && !empty($_POST['layby_id'])) {
        $layby_id = intval($_POST['layby_id']);
        $status = $_POST['status'];
        
        $stmt = $pdo->prepare("UPDATE laybys SET status = ? WHERE id = ? AND customer_id = ?");
        if ($stmt->execute([$status, $layby_id, $customer_id])) {
            $_SESSION['success_message'] = 'Layby status updated';
        } else {
            $_SESSION['error_message'] = 'Failed to update layby status';
        }
    }
    elseif ($action === 'add_layby_payment' && !empty($_POST['layby_id'])) {
        $layby_id = intval($_POST['layby_id']);
        $amount = floatval($_POST['amount']);
        $payment_method = $_POST['payment_method'];
        $notes = $_POST['notes'] ?? '';
        
        // Get current layby balance
        $stmt = $pdo->prepare("SELECT balance_amount FROM laybys WHERE id = ? AND customer_id = ?");
        $stmt->execute([$layby_id, $customer_id]);
        $layby = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($layby) {
            if ($amount <= 0 || $amount > $layby['balance_amount']) {
                $_SESSION['error_message'] = 'Invalid payment amount';
            } else {
                // Add payment
                $stmt = $pdo->prepare("
                    INSERT INTO layby_payments (layby_id, amount, payment_method, notes, created_at)
                    VALUES (?, ?, ?, ?, NOW())
                ");
                if ($stmt->execute([$layby_id, $amount, $payment_method, $notes])) {
                    // Update layby balance
                    $new_balance = $layby['balance_amount'] - $amount;
                    $stmt = $pdo->prepare("UPDATE laybys SET balance_amount = ? WHERE id = ?");
                    $stmt->execute([$new_balance, $layby_id]);
                    
                    // Check if completed
                    if ($new_balance <= 0) {
                        $stmt = $pdo->prepare("UPDATE laybys SET status = 'completed', completed_at = NOW() WHERE id = ?");
                        $stmt->execute([$layby_id]);
                    }
                    
                    $_SESSION['success_message'] = 'Payment added successfully';
                } else {
                    $_SESSION['error_message'] = 'Failed to add payment';
                }
            }
        }
    }
    elseif ($action === 'convert_quote_to_sale' && !empty($_POST['quote_id'])) {
        $quote_id = intval($_POST['quote_id']);
        $payment_method = $_POST['payment_method'];
        $amount_paid = floatval($_POST['amount_paid']);
        $notes = $_POST['notes'] ?? '';
        
        // Get quote details
        $stmt = $pdo->prepare("SELECT * FROM quotes WHERE id = ? AND customer_id = ?");
        $stmt->execute([$quote_id, $customer_id]);
        $quote = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($quote) {
            // Get quote items
            $stmt = $pdo->prepare("SELECT * FROM quote_items WHERE quote_id = ?");
            $stmt->execute([$quote_id]);
            $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Create sale from quote
            $sale_data = [
                'customer_id' => $customer_id,
                'cashier_id' => $cashier_id,
                'items' => array_map(function($item) {
                    return [
                        'product_id' => $item['product_id'],
                        'description' => $item['product_name'],
                        'unit_price' => $item['unit_price'],
                        'quantity' => $item['quantity'],
                        'subtotal' => $item['subtotal']
                    ];
                }, $items),
                'subtotal' => $quote['total_amount'] / (1 + ($taxRate/100)), // Remove tax
                'payment_method' => $payment_method,
                'amount_paid' => $amount_paid,
                'notes' => $notes . ' (Converted from Quote #' . $quote['quote_number'] . ')'
            ];
            
            if (createSale($sale_data)) {
                // Update quote status
                $stmt = $pdo->prepare("UPDATE quotes SET status = 'converted', converted_at = NOW() WHERE id = ?");
                $stmt->execute([$quote_id]);
                
                $_SESSION['success_message'] = 'Quote converted to sale successfully';
            } else {
                $_SESSION['error_message'] = 'Failed to convert quote to sale';
            }
        }
    }
    
    // Redirect to avoid form resubmission
    $viewParam = $viewType ? "&view=$viewType&view_id=$viewId" : "";
    header("Location: customer_profile.php?id=$customer_id$viewParam");
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <script src="../assets/js/theme.js"></script>
    <link rel="stylesheet" href="../assets/css/themes.css">
    <style>body{background:var(--bg)!important;color:var(--text)!important}.bg-white,.bg-blue-50,.bg-green-50,.bg-indigo-50{background:var(--card)!important}table thead{background:var(--surface2)!important}table tbody tr:hover{background:var(--surface2)!important}.text-gray-700,.text-gray-800,.text-gray-900{color:var(--text)!important}.text-gray-400,.text-gray-500,.text-gray-600{color:var(--muted)!important}.border,.border-gray-100,.border-gray-200{border-color:var(--border)!important}.shadow-sm{box-shadow:0 1px 6px var(--shadow-sm)!important}</style>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $viewDocument ? ucfirst($viewType) . ' Details' : 'Client Profile'; ?> | QuickPOS Cashier</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    <style>
        body{background:var(--bg)!important;color:var(--text)!important}
        .tab-content {
            display: none;
        }
        .tab-content.active {
            display: block;
        }
        .tab-button {
            transition: all 0.2s ease;
        }
        .tab-button.active {
            background-color: #3b82f6;
            color: white;
        }
        .table-row-hover:hover {
            background-color: #f1f5f9;
        }
        .badge {
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
        }
        .badge-pending {
            background-color: #fef3c7;
            color: #92400e;
        }
        .badge-approved {
            background-color: #dcfce7;
            color: #166534;
        }
        .badge-expired {
            background-color: #f1f5f9;
            color: #64748b;
        }
        .badge-completed {
            background-color: #dcfce7;
            color: #166534;
        }
        .badge-cancelled {
            background-color: #fee2e2;
            color: #991b1b;
        }
        .badge-converted {
            background-color: #dbeafe;
            color: #1e40af;
        }
        .badge-active {
            background-color: #dbeafe;
            color: #1e40af;
        }
        .item-row {
            transition: background-color 0.2s;
        }
        .item-row:hover {
            background-color: #f8fafc;
        }
        /* Select2 customization */
        .select2-container--default .select2-selection--single {
            border: 1px solid #d1d5db;
            border-radius: 0.375rem;
            height: 42px;
            padding: 0.25rem 0.5rem;
        }
        .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 38px;
        }
        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 40px;
        }
        .select2-container--default .select2-results__option--highlighted[aria-selected] {
            background-color: #3b82f6;
        }
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: rgba(0, 0, 0, 0.5);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
        }
        .modal-content {
            background: white;
            border-radius: 0.5rem;
            max-width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }
    </style>
</head>
<body class="min-h-screen">
    <!-- Header -->
    <header class="bg-white shadow-sm border-b border-gray-100 sticky top-0 z-10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center space-x-4 mb-4 sm:mb-0">
                    <a href="<?php echo $viewDocument ? "customer_profile.php?id=$customer_id" : 'customer_search.php'; ?>" 
                       class="text-blue-600 hover:text-blue-800 transition duration-150">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                        </svg>
                    </a>
                    <div>
                        <h1 class="text-xl font-bold text-gray-900">
                            <?php echo $viewDocument ? ucfirst($viewType) . ' Details' : 'Client Profile'; ?>
                        </h1>
                        <p class="text-sm text-gray-600">
                            <?php echo $viewDocument ? 'Viewing ' . ucfirst($viewType) . ' #' . ($viewDocument[$viewType . '_number'] ?? 'N/A') : 'Manage quotes, sales, and laybys'; ?>
                        </p>
                    </div>
                </div>
                <div class="flex items-center space-x-4 text-sm">
                    <span class="text-gray-600">Welcome, <?php echo $userName; ?></span>
                    <span class="text-gray-500">|</span>
                    <a href="../logout.php" class="text-red-600 hover:text-red-800 transition duration-150">
                        <i class="fas fa-sign-out-alt mr-1"></i>Logout
                    </a>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
        <!-- Display messages -->
        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="mb-6 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative" role="alert">
                <span class="block sm:inline"><?php echo $_SESSION['success_message']; ?></span>
                <?php unset($_SESSION['success_message']); ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error_message'])): ?>
            <div class="mb-6 bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative" role="alert">
                <span class="block sm:inline"><?php echo $_SESSION['error_message']; ?></span>
                <?php unset($_SESSION['error_message']); ?>
            </div>
        <?php endif; ?>

        <?php if ($viewDocument): ?>
            <!-- DOCUMENT VIEW MODE -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 mb-6">
                <div class="flex justify-between items-center mb-6">
                    <div>
                        <h2 class="text-2xl font-bold text-gray-900">
                            <?php echo ucfirst($viewType); ?> Details
                        </h2>
                        <p class="text-gray-600">
                            <?php echo ucfirst($viewType); ?> #<?php echo $viewDocument[$viewType . '_number'] ?? 'N/A'; ?>
                            • Created: <?php echo date('F j, Y', strtotime($viewDocument['created_at'])); ?>
                        </p>
                    </div>
                    <div class="flex space-x-3">
                        <button onclick="window.print()" 
                                class="px-4 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50 transition duration-150">
                            <i class="fas fa-print mr-2"></i>Print
                        </button>
                        <button onclick="window.location.href='customer_profile.php?id=<?php echo $customer_id; ?>'" 
                                class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 transition duration-150">
                            <i class="fas fa-arrow-left mr-2"></i>Back to Profile
                        </button>
                    </div>
                </div>
                
                <!-- Document Status -->
                <div class="mb-6">
                    <?php
                    $statusColor = [
                        'pending' => 'bg-yellow-100 text-yellow-800',
                        'approved' => 'bg-green-100 text-green-800',
                        'active' => 'bg-blue-100 text-blue-800',
                        'completed' => 'bg-purple-100 text-purple-800',
                        'converted' => 'bg-indigo-100 text-indigo-800',
                        'cancelled' => 'bg-red-100 text-red-800'
                    ];
                    $statusClass = $statusColor[$viewDocument['status']] ?? 'bg-gray-100 text-gray-800';
                    ?>
                    <span class="px-4 py-2 rounded-full text-sm font-medium <?php echo $statusClass; ?>">
                        Status: <?php echo ucfirst($viewDocument['status']); ?>
                    </span>
                </div>
                
                <!-- Document Content -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <!-- Left Column - Document Details -->
                    <div class="lg:col-span-2 space-y-6">
                        <!-- Items Table -->
                        <div class="bg-gray-50 p-4 rounded-lg">
                            <h3 class="font-semibold text-gray-700 mb-4">Items</h3>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-100">
                                        <tr>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Description</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Quantity</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Unit Price</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white divide-y divide-gray-200">
                                        <?php foreach ($viewItems as $item): ?>
                                        <tr>
                                            <td class="px-4 py-3 text-sm text-gray-900">
                                                <?php echo htmlspecialchars($item['product_name'] ?? $item['item_name'] ?? 'N/A'); ?>
                                            </td>
                                            <td class="px-4 py-3 text-sm text-gray-900"><?php echo $item['quantity']; ?></td>
                                            <td class="px-4 py-3 text-sm text-gray-900">
                                                R<?php echo number_format($item['unit_price'], 2); ?>
                                            </td>
                                            <td class="px-4 py-3 text-sm text-gray-900">
                                                R<?php echo number_format($item['subtotal'] ?? ($item['unit_price'] * $item['quantity']), 2); ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        
                        <!-- Totals -->
                        <div class="bg-gray-50 p-6 rounded-lg">
                            <h3 class="font-semibold text-gray-700 mb-4">Totals</h3>
                            <div class="space-y-2">
                                <?php if ($viewType === 'sale'): ?>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Subtotal:</span>
                                    <span class="text-gray-900">R<?php echo number_format($viewDocument['subtotal'], 2); ?></span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Tax:</span>
                                    <span class="text-gray-900">R<?php echo number_format($viewDocument['tax_amount'], 2); ?></span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Amount Paid:</span>
                                    <span class="text-gray-900">R<?php echo number_format($viewDocument['amount_paid'], 2); ?></span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Change Given:</span>
                                    <span class="text-gray-900">R<?php echo number_format($viewDocument['change_given'], 2); ?></span>
                                </div>
                                <?php endif; ?>
                                
                                <div class="flex justify-between text-lg font-bold border-t pt-2">
                                    <span class="text-gray-800">Total:</span>
                                    <span class="<?php echo $viewType === 'quote' ? 'text-blue-600' : ($viewType === 'sale' ? 'text-green-600' : 'text-purple-600'); ?>">
                                        R<?php echo number_format($viewDocument['total_amount'], 2); ?>
                                    </span>
                                </div>
                                
                                <?php if ($viewType === 'layby'): ?>
                                <div class="flex justify-between border-t pt-2">
                                    <span class="text-gray-800">Deposit Paid:</span>
                                    <span class="text-blue-600">R<?php echo number_format($viewDocument['deposit_amount'], 2); ?></span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-800">Balance Outstanding:</span>
                                    <span class="text-red-600">R<?php echo number_format($viewDocument['balance_amount'], 2); ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Notes -->
                        <?php if (!empty($viewDocument['notes'])): ?>
                        <div class="bg-gray-50 p-6 rounded-lg">
                            <h3 class="font-semibold text-gray-700 mb-4">Notes</h3>
                            <p class="text-gray-800 whitespace-pre-line"><?php echo nl2br(htmlspecialchars($viewDocument['notes'])); ?></p>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Layby Payments -->
                        <?php if ($viewType === 'layby' && !empty($viewPayments)): ?>
                        <div class="bg-gray-50 p-6 rounded-lg">
                            <h3 class="font-semibold text-gray-700 mb-4">Payment History</h3>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-100">
                                        <tr>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Amount</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Method</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Notes</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white divide-y divide-gray-200">
                                        <?php foreach ($viewPayments as $payment): ?>
                                        <tr>
                                            <td class="px-4 py-3 text-sm text-gray-900">
                                                <?php echo date('M j, Y', strtotime($payment['created_at'])); ?>
                                            </td>
                                            <td class="px-4 py-3 text-sm text-gray-900">
                                                R<?php echo number_format($payment['amount'], 2); ?>
                                            </td>
                                            <td class="px-4 py-3 text-sm text-gray-900">
                                                <?php echo ucfirst($payment['payment_method']); ?>
                                            </td>
                                            <td class="px-4 py-3 text-sm text-gray-900">
                                                <?php echo htmlspecialchars($payment['notes']); ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Right Column - Actions -->
                    <div class="space-y-6">
                        <!-- Document Actions -->
                        <div class="bg-gray-50 p-6 rounded-lg">
                            <h3 class="font-semibold text-gray-700 mb-4">Actions</h3>
                            <div class="space-y-3">
                                <?php if ($viewType === 'quote' && $viewDocument['status'] === 'pending'): ?>
                                <!-- Convert Quote to Sale Form -->
                                <form method="POST" class="space-y-3">
                                    <input type="hidden" name="action" value="convert_quote_to_sale">
                                    <input type="hidden" name="quote_id" value="<?php echo $viewId; ?>">
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Payment Method</label>
                                        <select name="payment_method" required
                                                class="w-full px-3 py-2 border border-gray-300 rounded-md">
                                            <option value="cash">Cash</option>
                                            <option value="card">Card</option>
                                        </select>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Amount Paid</label>
                                        <input type="number" name="amount_paid" step="0.01" min="<?php echo $viewDocument['total_amount']; ?>"
                                               value="<?php echo number_format($viewDocument['total_amount'], 2); ?>"
                                               class="w-full px-3 py-2 border border-gray-300 rounded-md"
                                               required>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Notes</label>
                                        <textarea name="notes" rows="2"
                                                  class="w-full px-3 py-2 border border-gray-300 rounded-md"
                                                  placeholder="Additional notes..."></textarea>
                                    </div>
                                    
                                    <button type="submit" 
                                            class="w-full bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-md">
                                        <i class="fas fa-exchange-alt mr-2"></i>Convert to Sale
                                    </button>
                                </form>
                                <?php endif; ?>
                                
                                <?php if ($viewType === 'layby' && $viewDocument['status'] === 'active'): ?>
                                <!-- Add Payment Form -->
                                <form method="POST" class="space-y-3">
                                    <input type="hidden" name="action" value="add_layby_payment">
                                    <input type="hidden" name="layby_id" value="<?php echo $viewId; ?>">
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Payment Amount</label>
                                        <input type="number" name="amount" step="0.01" min="0.01" max="<?php echo $viewDocument['balance_amount']; ?>"
                                               class="w-full px-3 py-2 border border-gray-300 rounded-md"
                                               required>
                                        <p class="text-xs text-gray-500 mt-1">Max: R<?php echo number_format($viewDocument['balance_amount'], 2); ?></p>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Payment Method</label>
                                        <select name="payment_method" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                                            <option value="cash">Cash</option>
                                            <option value="card">Card</option>
                                            <option value="eft">EFT</option>
                                        </select>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Notes</label>
                                        <textarea name="notes" rows="2"
                                                  class="w-full px-3 py-2 border border-gray-300 rounded-md"
                                                  placeholder="Payment notes..."></textarea>
                                    </div>
                                    
                                    <button type="submit" 
                                            class="w-full bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md">
                                        <i class="fas fa-money-bill-wave mr-2"></i>Add Payment
                                    </button>
                                </form>
                                <?php endif; ?>
                                
                                <!-- Status Update Form -->
                                <form method="POST" class="space-y-3">
                                    <input type="hidden" name="action" value="update_<?php echo $viewType; ?>_status">
                                    <input type="hidden" name="<?php echo $viewType; ?>_id" value="<?php echo $viewId; ?>">
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Update Status</label>
                                        <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                                            <?php if ($viewType === 'quote'): ?>
                                            <option value="pending" <?php echo $viewDocument['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                            <option value="approved" <?php echo $viewDocument['status'] === 'approved' ? 'selected' : ''; ?>>Approved</option>
                                            <option value="expired" <?php echo $viewDocument['status'] === 'expired' ? 'selected' : ''; ?>>Expired</option>
                                            <option value="cancelled" <?php echo $viewDocument['status'] === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                            <?php elseif ($viewType === 'layby'): ?>
                                            <option value="active" <?php echo $viewDocument['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                                            <option value="completed" <?php echo $viewDocument['status'] === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                            <option value="cancelled" <?php echo $viewDocument['status'] === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                            <?php endif; ?>
                                        </select>
                                    </div>
                                    
                                    <button type="submit" 
                                            class="w-full bg-gray-800 hover:bg-gray-900 text-white px-4 py-2 rounded-md">
                                        Update Status
                                    </button>
                                </form>
                                
                                <!-- Print Button -->
                                <button onclick="window.open('print_<?php echo $viewType; ?>.php?id=<?php echo $viewId; ?>', '_blank')" 
                                        class="w-full bg-purple-600 hover:bg-purple-700 text-white px-4 py-2 rounded-md">
                                    <i class="fas fa-print mr-2"></i>Print <?php echo ucfirst($viewType); ?>
                                </button>
                            </div>
                        </div>
                        
                        <!-- Document Information -->
                        <div class="bg-gray-50 p-6 rounded-lg">
                            <h3 class="font-semibold text-gray-700 mb-4">Document Information</h3>
                            <div class="space-y-2">
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Document #:</span>
                                    <span class="text-gray-900"><?php echo $viewDocument[$viewType . '_number'] ?? 'N/A'; ?></span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Created:</span>
                                    <span class="text-gray-900"><?php echo date('M j, Y', strtotime($viewDocument['created_at'])); ?></span>
                                </div>
                                <?php if ($viewType === 'quote'): ?>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Valid Until:</span>
                                    <span class="text-gray-900"><?php echo date('M j, Y', strtotime($viewDocument['valid_until'])); ?></span>
                                </div>
                                <?php elseif ($viewType === 'layby'): ?>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Due Date:</span>
                                    <span class="text-gray-900"><?php echo date('M j, Y', strtotime($viewDocument['due_date'])); ?></span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Payment Plan:</span>
                                    <span class="text-gray-900"><?php echo ucfirst($viewDocument['payment_plan']); ?></span>
                                </div>
                                <?php elseif ($viewType === 'sale'): ?>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Payment Method:</span>
                                    <span class="text-gray-900"><?php echo ucfirst($viewDocument['payment_method']); ?></span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Receipt #:</span>
                                    <span class="text-gray-900"><?php echo $viewDocument['receipt_number']; ?></span>
                                </div>
                                <?php endif; ?>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Created By:</span>
                                    <span class="text-gray-900"><?php echo $viewDocument['cashier_first'] . ' ' . $viewDocument['cashier_last']; ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <!-- CUSTOMER PROFILE MODE -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 mb-6">
                <div class="flex flex-col md:flex-row md:items-center md:justify-between">
                    <div class="flex items-center space-x-4 mb-4 md:mb-0">
                        <div class="flex-shrink-0 h-16 w-16 bg-blue-100 rounded-full flex items-center justify-center">
                            <span class="text-blue-600 font-bold text-xl">
                                <?php 
                                $firstInitial = !empty($customer['firstname']) ? substr($customer['firstname'], 0, 1) : '?';
                                $lastInitial = !empty($customer['lastname']) ? substr($customer['lastname'], 0, 1) : '?';
                                echo strtoupper($firstInitial . $lastInitial); 
                                ?>
                            </span>
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold text-gray-900">
                                <?php echo htmlspecialchars($customer['firstname'] . ' ' . $customer['lastname']); ?>
                            </h2>
                            <div class="flex flex-wrap items-center gap-2 mt-1">
                                <span class="text-sm text-gray-600">ID: <?php echo $customer['id']; ?></span>
                                <span class="text-sm text-green-600 font-medium">
                                    <i class="fas fa-shopping-cart mr-1"></i>
                                    <?php echo $totalPurchases; ?> purchases
                                </span>
                                <span class="text-sm text-blue-600 font-medium">
                                    <i class="fas fa-money-bill-wave mr-1"></i>
                                    R<?php echo number_format($totalSpent, 2); ?> spent
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="flex space-x-3">
                        <button onclick="openEditModal()" 
                                class="px-4 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50 transition duration-150">
                            <i class="fas fa-edit mr-2"></i>Edit Details
                        </button>
                        <button onclick="printCustomerSummary()" 
                                class="px-4 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50 transition duration-150">
                            <i class="fas fa-print mr-2"></i>Print Summary
                        </button>
                    </div>
                </div>
                
                <!-- Contact Info -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-6 pt-6 border-t border-gray-100">
                    <div>
                        <h3 class="text-sm font-medium text-gray-500 mb-2">Contact Information</h3>
                        <div class="space-y-1">
                            <div class="flex items-center">
                                <i class="fas fa-envelope text-gray-400 mr-2 w-5"></i>
                                <span class="text-gray-900"><?php echo htmlspecialchars($customer['email']); ?></span>
                            </div>
                            <?php if (!empty($customer['phone'])): ?>
                            <div class="flex items-center">
                                <i class="fas fa-phone text-gray-400 mr-2 w-5"></i>
                                <span class="text-gray-900"><?php echo htmlspecialchars($customer['phone']); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($customer['address'])): ?>
                            <div class="flex items-start">
                                <i class="fas fa-map-marker-alt text-gray-400 mr-2 w-5 mt-0.5"></i>
                                <span class="text-gray-900"><?php echo htmlspecialchars($customer['address']); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div>
                        <h3 class="text-sm font-medium text-gray-500 mb-2">Quick Actions</h3>
                        <div class="grid grid-cols-2 gap-3">
                            <button onclick="switchTab('quotes'); openCreateQuoteModal();" 
                                    class="p-3 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100 transition duration-150 text-center">
                                <i class="fas fa-file-invoice-dollar text-blue-600 text-lg mb-1"></i>
                                <div class="text-sm font-medium text-blue-900">New Quote</div>
                            </button>
                            <button onclick="switchTab('laybys'); openCreateLaybyModal();" 
                                    class="p-3 bg-purple-50 border border-purple-200 rounded-lg hover:bg-purple-100 transition duration-150 text-center">
                                <i class="fas fa-calendar-check text-purple-600 text-lg mb-1"></i>
                                <div class="text-sm font-medium text-purple-900">New Layby</div>
                            </button>
                            <button onclick="switchTab('sales'); openCreateSaleModal();" 
                                    class="p-3 bg-green-50 border border-green-200 rounded-lg hover:bg-green-100 transition duration-150 text-center">
                                <i class="fas fa-receipt text-green-600 text-lg mb-1"></i>
                                <div class="text-sm font-medium text-green-900">New Sale</div>
                            </button>
                            <button onclick="switchTab('history')" 
                                    class="p-3 bg-gray-50 border border-gray-200 rounded-lg hover:bg-gray-100 transition duration-150 text-center">
                                <i class="fas fa-history text-gray-600 text-lg mb-1"></i>
                                <div class="text-sm font-medium text-gray-900">View History</div>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tabs Navigation -->
            <div class="mb-6 bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="flex border-b border-gray-200">
                    <button onclick="switchTab('quotes')" 
                            class="tab-button flex-1 px-6 py-3 text-sm font-medium border-b-2 border-transparent hover:bg-gray-50 <?php echo empty($viewType) ? 'active' : ''; ?>">
                        <i class="fas fa-file-invoice-dollar mr-2"></i>Quotes
                    </button>
                    <button onclick="switchTab('sales')" 
                            class="tab-button flex-1 px-6 py-3 text-sm font-medium border-b-2 border-transparent hover:bg-gray-50">
                        <i class="fas fa-receipt mr-2"></i>Sales
                    </button>
                    <button onclick="switchTab('laybys')" 
                            class="tab-button flex-1 px-6 py-3 text-sm font-medium border-b-2 border-transparent hover:bg-gray-50">
                        <i class="fas fa-calendar-check mr-2"></i>Laybys
                    </button>
                    <button onclick="switchTab('history')" 
                            class="tab-button flex-1 px-6 py-3 text-sm font-medium border-b-2 border-transparent hover:bg-gray-50">
                        <i class="fas fa-history mr-2"></i>Purchase History
                    </button>
                </div>

                <!-- Tabs Content -->
                <div class="p-6">
                    <!-- Quotes Tab -->
                    <div id="quotes-tab" class="tab-content <?php echo empty($viewType) ? 'active' : ''; ?>">
                        <div class="flex justify-between items-center mb-6">
                            <h3 class="text-lg font-semibold text-gray-900">Quotes</h3>
                            <button onclick="openCreateQuoteModal()" 
                                    class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-md hover:bg-blue-700">
                                <i class="fas fa-plus mr-2"></i>Create New Quote
                            </button>
                        </div>
                        
                        <?php if (!empty($quotes)): ?>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Quote #</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Valid Until</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($quotes as $quote): 
                                        $statusClass = 'badge-' . ($quote['status'] ?? 'pending');
                                    ?>
                                    <tr class="table-row-hover">
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                            <?php echo htmlspecialchars($quote['quote_number'] ?? 'Q-' . $quote['id']); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?php echo date('M j, Y', strtotime($quote['created_at'])); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            R<?php echo number_format($quote['total_amount'] ?? 0, 2); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?php echo date('M j, Y', strtotime($quote['valid_until'])); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="badge <?php echo $statusClass; ?>">
                                                <?php echo ucfirst($quote['status'] ?? 'pending'); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                            <button onclick="viewQuote(<?php echo $quote['id']; ?>)" 
                                                    class="text-blue-600 hover:text-blue-900 mr-4">
                                                <i class="fas fa-eye mr-1"></i>View
                                            </button>
                                            <?php if ($quote['status'] === 'pending'): ?>
                                            <button onclick="convertToSale(<?php echo $quote['id']; ?>)" 
                                                    class="text-green-600 hover:text-green-900 mr-4">
                                                <i class="fas fa-exchange-alt mr-1"></i>Convert to Sale
                                            </button>
                                            <?php endif; ?>
                                            <button onclick="printQuote(<?php echo $quote['id']; ?>)" 
                                                    class="text-gray-600 hover:text-gray-900">
                                                <i class="fas fa-print mr-1"></i>Print
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <div class="text-center py-12">
                            <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z" />
                            </svg>
                            <h3 class="mt-2 text-sm font-medium text-gray-900">No quotes yet</h3>
                            <p class="mt-1 text-sm text-gray-500">Create your first quote for this client.</p>
                            <div class="mt-6">
                                <button onclick="openCreateQuoteModal()" 
                                        class="inline-flex items-center px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-md hover:bg-blue-700">
                                    <i class="fas fa-plus mr-2"></i>Create New Quote
                                </button>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Sales Tab -->
                    <div id="sales-tab" class="tab-content">
                        <div class="flex justify-between items-center mb-6">
                            <h3 class="text-lg font-semibold text-gray-900">Sales</h3>
                            <button onclick="openCreateSaleModal()" 
                                    class="px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-md hover:bg-green-700">
                                <i class="fas fa-plus mr-2"></i>Create New Sale
                            </button>
                        </div>
                        
                        <?php if (!empty($purchaseHistory)): ?>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Receipt #</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Payment</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($purchaseHistory as $sale): ?>
                                    <tr class="table-row-hover">
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                            <?php echo !empty($sale['receipt_number']) ? htmlspecialchars($sale['receipt_number']) : 'SALE-' . $sale['id']; ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?php echo date('M j, Y', strtotime($sale['sale_time'])); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            R<?php echo number_format($sale['total_amount'], 2); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?php echo ucfirst($sale['payment_method'] ?? 'cash'); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="badge badge-completed">
                                                <?php echo ucfirst($sale['status'] ?? 'completed'); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                            <button onclick="viewSaleDetails(<?php echo $sale['id']; ?>)" 
                                                    class="text-blue-600 hover:text-blue-900 mr-4">
                                                <i class="fas fa-eye mr-1"></i>View
                                            </button>
                                            <a href="../receipt.php?sale_id=<?php echo $sale['id']; ?>" target="_blank"
                                               class="text-green-600 hover:text-green-900 mr-4">
                                                <i class="fas fa-receipt mr-1"></i>Receipt
                                            </a>
                                            <button onclick="printSale(<?php echo $sale['id']; ?>)" 
                                                    class="text-gray-600 hover:text-gray-900">
                                                <i class="fas fa-print mr-1"></i>Print
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <div class="text-center py-12">
                            <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z" />
                            </svg>
                            <h3 class="mt-2 text-sm font-medium text-gray-900">No sales yet</h3>
                            <p class="mt-1 text-sm text-gray-500">Create your first sale for this client.</p>
                            <div class="mt-6">
                                <button onclick="openCreateSaleModal()" 
                                        class="inline-flex items-center px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-md hover:bg-green-700">
                                    <i class="fas fa-plus mr-2"></i>Create New Sale
                                </button>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Laybys Tab -->
                    <div id="laybys-tab" class="tab-content">
                        <div class="flex justify-between items-center mb-6">
                            <h3 class="text-lg font-semibold text-gray-900">Laybys</h3>
                            <button onclick="openCreateLaybyModal()" 
                                    class="px-4 py-2 bg-purple-600 text-white text-sm font-medium rounded-md hover:bg-purple-700">
                                <i class="fas fa-plus mr-2"></i>Create New Layby
                            </button>
                        </div>
                        
                        <?php if (!empty($laybys)): ?>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Layby #</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Balance</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Due Date</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($laybys as $layby): 
                                        $statusClass = 'badge-' . ($layby['status'] ?? 'active');
                                    ?>
                                    <tr class="table-row-hover">
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                            <?php echo htmlspecialchars($layby['layby_number'] ?? 'LAYBY-' . $layby['id']); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?php echo date('M j, Y', strtotime($layby['created_at'])); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            R<?php echo number_format($layby['total_amount'] ?? 0, 2); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            R<?php echo number_format($layby['balance_amount'] ?? 0, 2); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?php echo date('M j, Y', strtotime($layby['due_date'] ?? $layby['created_at'])); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="badge <?php echo $statusClass; ?>">
                                                <?php echo ucfirst($layby['status'] ?? 'active'); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                            <button onclick="viewLayby(<?php echo $layby['id']; ?>)" 
                                                    class="text-blue-600 hover:text-blue-900 mr-4">
                                                <i class="fas fa-eye mr-1"></i>View
                                            </button>
                                            <?php if ($layby['status'] === 'active'): ?>
                                            <button onclick="addLaybyPayment(<?php echo $layby['id']; ?>)" 
                                                    class="text-green-600 hover:text-green-900 mr-4">
                                                <i class="fas fa-money-bill-wave mr-1"></i>Add Payment
                                            </button>
                                            <?php endif; ?>
                                            <button onclick="printLayby(<?php echo $layby['id']; ?>)" 
                                                    class="text-gray-600 hover:text-gray-900">
                                                <i class="fas fa-print mr-1"></i>Print
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <div class="text-center py-12">
                            <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z" />
                            </svg>
                            <h3 class="mt-2 text-sm font-medium text-gray-900">No laybys yet</h3>
                            <p class="mt-1 text-sm text-gray-500">Create your first layby agreement for this client.</p>
                            <div class="mt-6">
                                <button onclick="openCreateLaybyModal()" 
                                        class="inline-flex items-center px-4 py-2 bg-purple-600 text-white text-sm font-medium rounded-md hover:bg-purple-700">
                                    <i class="fas fa-plus mr-2"></i>Create New Layby
                                </button>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Purchase History Tab -->
                    <div id="history-tab" class="tab-content">
                        <?php if (!empty($purchaseHistory)): ?>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Receipt #</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Payment Method</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($purchaseHistory as $sale): ?>
                                    <tr class="table-row-hover">
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                            <?php echo !empty($sale['receipt_number']) ? htmlspecialchars($sale['receipt_number']) : 'SALE-' . $sale['id']; ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?php echo date('M j, Y H:i', strtotime($sale['sale_time'])); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            R<?php echo number_format($sale['total_amount'], 2); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?php echo ucfirst($sale['payment_method'] ?? 'cash'); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="badge badge-completed">
                                                <?php echo ucfirst($sale['status'] ?? 'completed'); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                            <button onclick="viewSaleDetails(<?php echo $sale['id']; ?>)" 
                                                    class="text-blue-600 hover:text-blue-900 mr-4">
                                                <i class="fas fa-eye mr-1"></i>View
                                            </button>
                                            <a href="../receipt.php?sale_id=<?php echo $sale['id']; ?>" target="_blank"
                                               class="text-green-600 hover:text-green-900">
                                                <i class="fas fa-receipt mr-1"></i>Receipt
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <?php if ($totalPurchases > 10): ?>
                        <div class="mt-4 text-center">
                            <a href="customer_sales.php?id=<?php echo $customer_id; ?>" 
                               class="text-blue-600 hover:text-blue-900 text-sm font-medium">
                                <i class="fas fa-list mr-1"></i>View all <?php echo $totalPurchases; ?> purchases
                            </a>
                        </div>
                        <?php endif; ?>
                        
                        <?php else: ?>
                        <div class="text-center py-12">
                            <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z" />
                            </svg>
                            <h3 class="mt-2 text-sm font-medium text-gray-900">No purchase history</h3>
                            <p class="mt-1 text-sm text-gray-500">This client hasn't made any purchases yet.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <!-- Footer -->
    <footer class="mt-12 py-4 border-t border-gray-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center text-sm text-gray-500">
            &copy; <?php echo date('Y'); ?> QuickPOS - Cashier Panel. All rights reserved.
        </div>
    </footer>

    <!-- Edit Customer Modal -->
    <div id="editCustomerModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md">
            <div class="p-6">
                <div class="flex justify-between items-center pb-4 border-b">
                    <h3 class="text-lg font-semibold text-gray-900">Edit Client Details</h3>
                    <button onclick="closeModal('editCustomerModal')" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                
                <form method="POST" action="customer_profile.php?id=<?php echo $customer_id; ?>" class="mt-4">
                    <input type="hidden" name="action" value="update_customer">
                    
                    <div class="space-y-4">
                        <div>
                            <label for="edit_firstname" class="block text-sm font-medium text-gray-700 mb-1">First Name *</label>
                            <input type="text" id="edit_firstname" name="firstname" required 
                                   value="<?php echo htmlspecialchars($customer['firstname']); ?>"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                        </div>
                        
                        <div>
                            <label for="edit_lastname" class="block text-sm font-medium text-gray-700 mb-1">Last Name *</label>
                            <input type="text" id="edit_lastname" name="lastname" required 
                                   value="<?php echo htmlspecialchars($customer['lastname']); ?>"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                        </div>
                        
                        <div>
                            <label for="edit_email" class="block text-sm font-medium text-gray-700 mb-1">Email *</label>
                            <input type="email" id="edit_email" name="email" required 
                                   value="<?php echo htmlspecialchars($customer['email']); ?>"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                        </div>
                        
                        <div>
                            <label for="edit_phone" class="block text-sm font-medium text-gray-700 mb-1">Phone</label>
                            <input type="tel" id="edit_phone" name="phone" 
                                   value="<?php echo htmlspecialchars($customer['phone'] ?? ''); ?>"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                        </div>
                        
                        <div>
                            <label for="edit_address" class="block text-sm font-medium text-gray-700 mb-1">Address</label>
                            <textarea id="edit_address" name="address" rows="3"
                                      class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"><?php echo htmlspecialchars($customer['address'] ?? ''); ?></textarea>
                        </div>
                    </div>
                    
                    <div class="mt-6 flex justify-end space-x-3">
                        <button type="button" onclick="closeModal('editCustomerModal')" 
                                class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-md">
                            Cancel
                        </button>
                        <button type="submit" 
                                class="px-4 py-2 text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 rounded-md">
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Create Quote Modal -->
    <div id="createQuoteModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden flex items-center justify-center p-4 z-50 overflow-y-auto">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-4xl my-8">
            <div class="p-6">
                <div class="flex justify-between items-center pb-4 border-b">
                    <h3 class="text-lg font-semibold text-gray-900">Create New Quote</h3>
                    <button onclick="closeModal('createQuoteModal')" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                
                <form id="quoteForm" method="POST" action="customer_profile.php?id=<?php echo $customer_id; ?>" class="mt-4">
                    <input type="hidden" name="action" value="create_quote">
                    <input type="hidden" name="items_json" id="quoteItemsJson">
                    <input type="hidden" name="subtotal" id="quoteSubtotal">
                    
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <!-- Left Column: Items -->
                        <div class="lg:col-span-2">
                            <h4 class="text-sm font-medium text-gray-700 mb-3">Items</h4>
                            
                            <!-- Product Selection -->
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">Add Product</label>
                                <div class="flex space-x-2">
                                    <select id="productSelect" class="flex-1 px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                                        <option value="">Select a product...</option>
                                        <?php foreach ($products as $product): ?>
                                        <option value="<?php echo $product['id']; ?>" 
                                                data-name="<?php echo htmlspecialchars($product['item_name']); ?>"
                                                data-price="<?php echo $product['selling_price']; ?>"
                                                data-quantity="<?php echo $product['quantity']; ?>">
                                            <?php echo htmlspecialchars($product['item_name']); ?> 
                                            - R<?php echo number_format($product['selling_price'], 2); ?>
                                            (Stock: <?php echo $product['quantity']; ?>)
                                        </option>
                                        <?php endforeach; ?>
                                        <option value="custom">+ Custom Item</option>
                                    </select>
                                    <button type="button" onclick="addProductToQuote()" 
                                            class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                                        <i class="fas fa-plus"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <!-- Custom Item Form -->
                            <div id="customItemForm" class="mb-4 p-4 border border-gray-200 rounded-md hidden">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Description</label>
                                        <input type="text" id="customDescription" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
                                               placeholder="Item description">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Price</label>
                                        <input type="number" id="customPrice" step="0.01" min="0"
                                               class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
                                               placeholder="0.00">
                                    </div>
                                </div>
                                <div class="mt-3 flex justify-end space-x-2">
                                    <button type="button" onclick="cancelCustomItem()" 
                                            class="px-3 py-1 text-sm text-gray-600 hover:text-gray-800">
                                        Cancel
                                    </button>
                                    <button type="button" onclick="addCustomItemToQuote()" 
                                            class="px-3 py-1 text-sm bg-blue-600 text-white rounded hover:bg-blue-700">
                                        Add Custom Item
                                    </button>
                                </div>
                            </div>
                            
                            <!-- Items Table -->
                            <div class="border border-gray-200 rounded-md overflow-hidden">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Item</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Price</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Qty</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Total</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="quoteItemsTable" class="bg-white divide-y divide-gray-200">
                                        <!-- Items will be added here dynamically -->
                                    </tbody>
                                </table>
                            </div>
                            
                            <!-- Notes -->
                            <div class="mt-4">
                                <label for="quoteNotes" class="block text-sm font-medium text-gray-700 mb-2">Notes</label>
                                <textarea id="quoteNotes" name="notes" rows="3"
                                          class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
                                          placeholder="Additional notes for the quote..."></textarea>
                            </div>
                        </div>
                        
                        <!-- Right Column: Summary -->
                        <div class="lg:col-span-1">
                            <h4 class="text-sm font-medium text-gray-700 mb-3">Quote Summary</h4>
                            <div class="bg-gray-50 p-4 rounded-md">
                                <div class="space-y-3">
                                    <div class="flex justify-between">
                                        <span class="text-sm text-gray-600">Subtotal:</span>
                                        <span id="summarySubtotal" class="text-sm font-medium">R0.00</span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-sm text-gray-600">Tax (<?php echo $taxRate; ?>%):</span>
                                        <span id="summaryTax" class="text-sm font-medium">R0.00</span>
                                    </div>
                                    <div class="border-t border-gray-200 pt-2">
                                        <div class="flex justify-between">
                                            <span class="text-sm font-medium text-gray-900">Total:</span>
                                            <span id="summaryTotal" class="text-lg font-bold text-blue-600">R0.00</span>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Validity -->
                                <div class="mt-6">
                                    <label for="validUntil" class="block text-sm font-medium text-gray-700 mb-2">Valid Until</label>
                                    <input type="date" id="validUntil" name="valid_until" 
                                           value="<?php echo date('Y-m-d', strtotime('+30 days')); ?>"
                                           class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                                </div>
                                
                                <!-- Actions -->
                                <div class="mt-6 space-y-3">
                                    <button type="button" onclick="closeModal('createQuoteModal')" 
                                            class="w-full px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-md">
                                        Cancel
                                    </button>
                                    <button type="submit" 
                                            class="w-full px-4 py-2 text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 rounded-md">
                                        Create Quote
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Create Sale Modal -->
    <div id="createSaleModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden flex items-center justify-center p-4 z-50 overflow-y-auto">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-4xl my-8">
            <div class="p-6">
                <div class="flex justify-between items-center pb-4 border-b">
                    <h3 class="text-lg font-semibold text-gray-900">Create New Sale</h3>
                    <button onclick="closeModal('createSaleModal')" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                
                <form id="saleForm" method="POST" action="customer_profile.php?id=<?php echo $customer_id; ?>" class="mt-4">
                    <input type="hidden" name="action" value="create_invoice">
                    <input type="hidden" name="items_json" id="saleItemsJson">
                    <input type="hidden" name="subtotal" id="saleSubtotal">
                    <input type="hidden" name="tax_amount" id="saleTaxAmount">
                    <input type="hidden" name="total_amount" id="saleTotalAmount">
                    
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <!-- Left Column: Items -->
                        <div class="lg:col-span-2">
                            <h4 class="text-sm font-medium text-gray-700 mb-3">Items</h4>
                            
                            <!-- Product Selection with Search -->
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">Add Product</label>
                                <div class="flex space-x-2">
                                    <select id="saleProductSelect" class="flex-1 product-select">
                                        <option value="">Search or select product...</option>
                                        <?php foreach ($products as $product): ?>
                                        <option value="<?php echo $product['id']; ?>" 
                                                data-name="<?php echo htmlspecialchars($product['item_name']); ?>"
                                                data-price="<?php echo $product['selling_price']; ?>"
                                                data-quantity="<?php echo $product['quantity']; ?>"
                                                data-sku="<?php echo htmlspecialchars($product['sku'] ?? ''); ?>">
                                            <?php echo htmlspecialchars($product['item_name']); ?> 
                                            (<?php echo htmlspecialchars($product['sku'] ?? 'N/A'); ?>)
                                            - R<?php echo number_format($product['selling_price'], 2); ?>
                                            (Stock: <?php echo $product['quantity']; ?>)
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="button" onclick="addProductToSale()" 
                                            class="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700">
                                        <i class="fas fa-plus"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <!-- Items Table -->
                            <div class="border border-gray-200 rounded-md overflow-hidden">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Item</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Price</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Qty</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Total</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="saleItemsTable" class="bg-white divide-y divide-gray-200">
                                        <!-- Items will be added here dynamically -->
                                    </tbody>
                                </table>
                            </div>
                            
                            <!-- Payment Information -->
                            <div class="mt-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label for="salePaymentMethod" class="block text-sm font-medium text-gray-700 mb-2">Payment Method</label>
                                    <select id="salePaymentMethod" name="payment_method" 
                                            class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                                        <option value="cash">Cash</option>
                                        <option value="card">Card</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="saleAmountPaid" class="block text-sm font-medium text-gray-700 mb-2">Amount Paid</label>
                                    <input type="number" id="saleAmountPaid" name="amount_paid" step="0.01" min="0"
                                           class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
                                           placeholder="0.00" onchange="updateSaleChange()">
                                </div>
                            </div>
                            
                            <!-- Notes -->
                            <div class="mt-4">
                                <label for="saleNotes" class="block text-sm font-medium text-gray-700 mb-2">Notes</label>
                                <textarea id="saleNotes" name="notes" rows="2"
                                          class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
                                          placeholder="Additional notes for the sale..."></textarea>
                            </div>
                        </div>
                        
                        <!-- Right Column: Summary -->
                        <div class="lg:col-span-1">
                            <h4 class="text-sm font-medium text-gray-700 mb-3">Sale Summary</h4>
                            <div class="bg-gray-50 p-4 rounded-md">
                                <div class="space-y-3">
                                    <div class="flex justify-between">
                                        <span class="text-sm text-gray-600">Subtotal:</span>
                                        <span id="saleSummarySubtotal" class="text-sm font-medium">R0.00</span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-sm text-gray-600">Tax (<?php echo $taxRate; ?>%):</span>
                                        <span id="saleSummaryTax" class="text-sm font-medium">R0.00</span>
                                    </div>
                                    <div class="border-t border-gray-200 pt-2">
                                        <div class="flex justify-between">
                                            <span class="text-sm font-medium text-gray-900">Total:</span>
                                            <span id="saleSummaryTotal" class="text-lg font-bold text-green-600">R0.00</span>
                                        </div>
                                    </div>
                                    <div class="flex justify-between border-t border-gray-200 pt-2">
                                        <span class="text-sm font-medium text-gray-900">Amount Paid:</span>
                                        <span id="summaryAmountPaid" class="text-sm font-medium text-blue-600">R0.00</span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-sm font-medium text-gray-900">Change:</span>
                                        <span id="summaryChange" class="text-sm font-bold text-red-600">R0.00</span>
                                    </div>
                                </div>
                                
                                <!-- Actions -->
                                <div class="mt-6 space-y-3">
                                    <button type="button" onclick="closeModal('createSaleModal')" 
                                            class="w-full px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-md">
                                        Cancel
                                    </button>
                                    <button type="submit" 
                                            class="w-full px-4 py-2 text-sm font-medium text-white bg-green-600 hover:bg-green-700 rounded-md">
                                        Create Sale
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Create Layby Modal -->
    <div id="createLaybyModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden flex items-center justify-center p-4 z-50 overflow-y-auto">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-4xl my-8">
            <div class="p-6">
                <div class="flex justify-between items-center pb-4 border-b">
                    <h3 class="text-lg font-semibold text-gray-900">Create New Layby</h3>
                    <button onclick="closeModal('createLaybyModal')" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                
                <form id="laybyForm" method="POST" action="customer_profile.php?id=<?php echo $customer_id; ?>" class="mt-4">
                    <input type="hidden" name="action" value="create_layby">
                    <input type="hidden" name="items_json" id="laybyItemsJson">
                    <input type="hidden" name="total_amount" id="laybyTotalAmount">
                    <input type="hidden" name="deposit_amount" id="laybyDepositAmount">
                    <input type="hidden" name="balance_amount" id="laybyBalanceAmount">
                    
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <!-- Left Column: Items -->
                        <div class="lg:col-span-2">
                            <h4 class="text-sm font-medium text-gray-700 mb-3">Items</h4>
                            
                            <!-- Product Selection with Search -->
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">Add Product</label>
                                <div class="flex space-x-2">
                                    <select id="laybyProductSelect" class="flex-1 product-select">
                                        <option value="">Search or select product...</option>
                                        <?php foreach ($products as $product): ?>
                                        <option value="<?php echo $product['id']; ?>" 
                                                data-name="<?php echo htmlspecialchars($product['item_name']); ?>"
                                                data-price="<?php echo $product['selling_price']; ?>"
                                                data-quantity="<?php echo $product['quantity']; ?>"
                                                data-sku="<?php echo htmlspecialchars($product['sku'] ?? ''); ?>">
                                            <?php echo htmlspecialchars($product['item_name']); ?> 
                                            (<?php echo htmlspecialchars($product['sku'] ?? 'N/A'); ?>)
                                            - R<?php echo number_format($product['selling_price'], 2); ?>
                                            (Stock: <?php echo $product['quantity']; ?>)
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="button" onclick="addProductToLayby()" 
                                            class="px-4 py-2 bg-purple-600 text-white rounded-md hover:bg-purple-700">
                                        <i class="fas fa-plus"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <!-- Items Table -->
                            <div class="border border-gray-200 rounded-md overflow-hidden">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Item</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Price</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Qty</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Total</th>
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="laybyItemsTable" class="bg-white divide-y divide-gray-200">
                                        <!-- Items will be added here dynamically -->
                                    </tbody>
                                </table>
                            </div>
                            
                            <!-- Payment Plan -->
                            <div class="mt-6 space-y-4">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div>
                                        <label for="depositAmount" class="block text-sm font-medium text-gray-700 mb-2">Deposit Amount *</label>
                                        <input type="number" id="depositAmount" name="deposit_amount" step="0.01" min="0" required
                                               class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
                                               placeholder="0.00" onchange="updateLaybyBalance()">
                                    </div>
                                    <div>
                                        <label for="dueDate" class="block text-sm font-medium text-gray-700 mb-2">Due Date *</label>
                                        <input type="date" id="dueDate" name="due_date" required
                                               value="<?php echo date('Y-m-d', strtotime('+3 months')); ?>"
                                               class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                                    </div>
                                </div>
                                
                                <div>
                                    <label for="paymentPlan" class="block text-sm font-medium text-gray-700 mb-2">Payment Plan</label>
                                    <select id="paymentPlan" name="payment_plan" 
                                            class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
                                            onchange="updatePaymentTerms()">
                                        <option value="weekly">Weekly</option>
                                        <option value="biweekly">Bi-weekly</option>
                                        <option value="monthly" selected>Monthly</option>
                                        <option value="custom">Custom</option>
                                    </select>
                                </div>
                                
                                <div>
                                    <label for="laybyTerms" class="block text-sm font-medium text-gray-700 mb-2">Terms & Conditions</label>
                                    <textarea id="laybyTerms" name="terms" rows="4"
                                              class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
                                              placeholder="Enter layby terms and conditions...">1. A minimum deposit of 20% is required.
2. Balance must be paid within 3 months.
3. Items will be reserved upon deposit.
4. Cancellation fee may apply.
5. Store credit only for refunds.</textarea>
                                </div>
                                
                                <!-- Notes -->
                                <div>
                                    <label for="laybyNotes" class="block text-sm font-medium text-gray-700 mb-2">Notes</label>
                                    <textarea id="laybyNotes" name="notes" rows="2"
                                              class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
                                              placeholder="Additional notes for the layby..."></textarea>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Right Column: Summary -->
                        <div class="lg:col-span-1">
                            <h4 class="text-sm font-medium text-gray-700 mb-3">Layby Summary</h4>
                            <div class="bg-gray-50 p-4 rounded-md">
                                <div class="space-y-3">
                                    <div class="border-t border-gray-200 pt-2">
                                        <div class="flex justify-between">
                                            <span class="text-sm font-medium text-gray-900">Total:</span>
                                            <span id="laybySummaryTotal" class="text-lg font-bold text-purple-600">R0.00</span>
                                        </div>
                                    </div>
                                    <div class="flex justify-between border-t border-gray-200 pt-2">
                                        <span class="text-sm font-medium text-gray-900">Deposit:</span>
                                        <span id="summaryDeposit" class="text-sm font-medium text-blue-600">R0.00</span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-sm font-medium text-gray-900">Balance:</span>
                                        <span id="summaryBalance" class="text-sm font-bold text-red-600">R0.00</span>
                                    </div>
                                </div>
                                
                                <!-- Payment Schedule Preview -->
                                <div class="mt-6 p-3 bg-white border border-gray-200 rounded-md">
                                    <h5 class="text-xs font-medium text-gray-700 mb-2">Estimated Payment Schedule</h5>
                                    <div id="paymentSchedule" class="text-xs text-gray-600">
                                        <!-- Schedule will be calculated dynamically -->
                                    </div>
                                </div>
                                
                                <!-- Actions -->
                                <div class="mt-6 space-y-3">
                                    <button type="button" onclick="closeModal('createLaybyModal')" 
                                            class="w-full px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-md">
                                        Cancel
                                    </button>
                                    <button type="submit" 
                                            class="w-full px-4 py-2 text-sm font-medium text-white bg-purple-600 hover:bg-purple-700 rounded-md">
                                        Create Layby
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        // Global variables
        let quoteItems = [];
        let saleItems = [];
        let laybyItems = [];
        let itemCounter = 0;
        const TAX_RATE = <?php echo $taxRate; ?> / 100;
        const TAX_ENABLED = <?php echo $taxEnabled ? 'true' : 'false'; ?>;

        // Initialize Select2
        $(document).ready(function() {
            $('.product-select').select2({
                placeholder: "Search or select product...",
                allowClear: true,
                width: '100%',
                templateResult: formatProduct,
                templateSelection: formatProductSelection
            });
        });

        function formatProduct(product) {
            if (!product.id) {
                return product.text;
            }
            const $product = $('<span></span>');
            const name = $(product.element).data('name') || product.text;
            const sku = $(product.element).data('sku') || '';
            const price = $(product.element).data('price') || 0;
            const quantity = $(product.element).data('quantity') || 0;
            
            $product.append('<div class="font-medium">' + name + '</div>');
            if (sku) {
                $product.append('<div class="text-sm text-gray-500">SKU: ' + sku + '</div>');
            }
            $product.append('<div class="text-sm">Price: R' + parseFloat(price).toFixed(2) + ' | Stock: ' + quantity + '</div>');
            
            return $product;
        }

        function formatProductSelection(product) {
            if (!product.id) {
                return product.text;
            }
            const name = $(product.element).data('name') || product.text;
            return name;
        }

        // Tab switching function
        function switchTab(tabName) {
            // Hide all tab contents
            document.querySelectorAll('.tab-content').forEach(content => {
                content.classList.remove('active');
            });
            
            // Remove active class from all tab buttons
            document.querySelectorAll('.tab-button').forEach(button => {
                button.classList.remove('active');
            });
            
            // Show selected tab content
            document.getElementById(tabName + '-tab').classList.add('active');
            
            // Set active class on clicked button
            document.querySelectorAll('.tab-button').forEach(button => {
                if (button.textContent.includes(tabName.charAt(0).toUpperCase() + tabName.slice(1))) {
                    button.classList.add('active');
                }
            });
            
            // Update URL hash
            window.location.hash = tabName;
        }

        // Modal functions
        function openEditModal() {
            document.getElementById('editCustomerModal').classList.remove('hidden');
        }

        function openCreateQuoteModal() {
            resetQuoteForm();
            document.getElementById('createQuoteModal').classList.remove('hidden');
            setTimeout(() => {
                $('#productSelect').select2({
                    placeholder: "Select a product...",
                    allowClear: true,
                    width: '100%'
                });
            }, 100);
        }

        function openCreateSaleModal() {
            resetSaleForm();
            document.getElementById('createSaleModal').classList.remove('hidden');
        }

        function openCreateLaybyModal() {
            resetLaybyForm();
            document.getElementById('createLaybyModal').classList.remove('hidden');
            updatePaymentTerms();
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
            $('.product-select').val(null).trigger('change');
        }

        // View functions - All in one file now
        function viewQuote(quoteId) {
            window.location.href = 'customer_profile.php?id=<?php echo $customer_id; ?>&view=quote&view_id=' + quoteId;
        }

        function viewLayby(laybyId) {
            window.location.href = 'customer_profile.php?id=<?php echo $customer_id; ?>&view=layby&view_id=' + laybyId;
        }

        function viewSaleDetails(saleId) {
            window.location.href = 'customer_profile.php?id=<?php echo $customer_id; ?>&view=sale&view_id=' + saleId;
        }

        function convertToSale(quoteId) {
            // Show conversion form in view mode
            window.location.href = 'customer_profile.php?id=<?php echo $customer_id; ?>&view=quote&view_id=' + quoteId;
        }

        function addLaybyPayment(laybyId) {
            window.location.href = 'customer_profile.php?id=<?php echo $customer_id; ?>&view=layby&view_id=' + laybyId;
        }

        function printQuote(quoteId) {
            window.open('print_quote.php?id=' + quoteId, '_blank');
        }

        function printLayby(laybyId) {
            window.open('print_layby.php?id=' + laybyId, '_blank');
        }

        function printSale(saleId) {
            window.open('../receipt.php?sale_id=' + saleId, '_blank');
        }

        function printCustomerSummary() {
            // Create a simple print view
            const printContent = `
                <div style="font-family: Arial, sans-serif; padding: 20px;">
                    <h2 style="text-align: center;">Customer Summary</h2>
                    <h3><?php echo htmlspecialchars($customer['firstname'] . ' ' . $customer['lastname']); ?></h3>
                    <p>Email: <?php echo htmlspecialchars($customer['email']); ?></p>
                    <p>Phone: <?php echo htmlspecialchars($customer['phone'] ?? 'N/A'); ?></p>
                    <p>Total Purchases: <?php echo $totalPurchases; ?></p>
                    <p>Total Spent: R<?php echo number_format($totalSpent, 2); ?></p>
                    <p>Printed: ${new Date().toLocaleString()}</p>
                </div>
            `;
            
            const printWindow = window.open('', '_blank');
            printWindow.document.write('<html><head><title>Customer Summary</title></head><body>');
            printWindow.document.write(printContent);
            printWindow.document.write('</body></html>');
            printWindow.document.close();
            printWindow.print();
        }

        // QUOTE FUNCTIONS
        function resetQuoteForm() {
            quoteItems = [];
            itemCounter = 0;
            document.getElementById('quoteItemsTable').innerHTML = '';
            updateQuoteSummary();
        }

        function addProductToQuote() {
            const select = document.getElementById('productSelect');
            const selectedOption = select.options[select.selectedIndex];
            
            if (selectedOption.value === 'custom') {
                document.getElementById('customItemForm').classList.remove('hidden');
                return;
            }
            
            if (!selectedOption.value) {
                alert('Please select a product');
                return;
            }
            
            const productId = selectedOption.value;
            const productName = selectedOption.getAttribute('data-name');
            const productPrice = parseFloat(selectedOption.getAttribute('data-price'));
            const quantity = parseInt(selectedOption.getAttribute('data-quantity'));
            
            addQuoteItem(productId, productName, productPrice, quantity);
            select.selectedIndex = 0;
        }

        function addCustomItemToQuote() {
            const description = document.getElementById('customDescription').value.trim();
            const price = parseFloat(document.getElementById('customPrice').value);
            
            if (!description || isNaN(price) || price <= 0) {
                alert('Please enter a valid description and price');
                return;
            }
            
            // For custom items, use a default product ID
            addQuoteItem(1, description, price, null);
            cancelCustomItem();
        }

        function cancelCustomItem() {
            document.getElementById('customItemForm').classList.add('hidden');
            document.getElementById('customDescription').value = '';
            document.getElementById('customPrice').value = '';
        }

        function addQuoteItem(productId, description, unitPrice, stock) {
            const item = {
                id: itemCounter++,
                product_id: productId,
                description: description,
                unit_price: unitPrice,
                quantity: 1,
                subtotal: unitPrice,
                stock: stock
            };
            
            quoteItems.push(item);
            renderQuoteItems();
            updateQuoteSummary();
        }

        function removeQuoteItem(index) {
            quoteItems.splice(index, 1);
            renderQuoteItems();
            updateQuoteSummary();
        }

        function updateQuoteItem(index, field, value) {
            const item = quoteItems[index];
            if (field === 'quantity') {
                const qty = parseInt(value) || 0;
                if (item.stock !== null && qty > item.stock) {
                    alert(`Only ${item.stock} items available in stock`);
                    return;
                }
                item.quantity = qty;
                item.subtotal = item.quantity * item.unit_price;
            }
            renderQuoteItems();
            updateQuoteSummary();
        }

        function renderQuoteItems() {
            const table = document.getElementById('quoteItemsTable');
            table.innerHTML = '';
            
            quoteItems.forEach((item, index) => {
                const row = document.createElement('tr');
                row.className = 'item-row';
                row.innerHTML = `
                    <td class="px-4 py-3 text-sm text-gray-900">${escapeHtml(item.description)}</td>
                    <td class="px-4 py-3 text-sm text-gray-900">R${item.unit_price.toFixed(2)}</td>
                    <td class="px-4 py-3">
                        <input type="number" value="${item.quantity}" min="1" 
                               onchange="updateQuoteItem(${index}, 'quantity', this.value)"
                               class="w-16 px-2 py-1 border border-gray-300 rounded text-sm">
                    </td>
                    <td class="px-4 py-3 text-sm font-medium text-gray-900">R${item.subtotal.toFixed(2)}</td>
                    <td class="px-4 py-3">
                        <button onclick="removeQuoteItem(${index})" 
                                class="text-red-600 hover:text-red-900">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                `;
                table.appendChild(row);
            });
        }

        function updateQuoteSummary() {
            const subtotal = quoteItems.reduce((sum, item) => sum + item.subtotal, 0);
            const tax = TAX_ENABLED ? subtotal * TAX_RATE : 0;
            const total = subtotal + tax;
            
            // Update display
            document.getElementById('summarySubtotal').textContent = 'R' + subtotal.toFixed(2);
            document.getElementById('summaryTax').textContent = 'R' + tax.toFixed(2);
            document.getElementById('summaryTotal').textContent = 'R' + total.toFixed(2);
            
            // Update hidden fields
            document.getElementById('quoteSubtotal').value = subtotal.toFixed(2);
            document.getElementById('quoteItemsJson').value = JSON.stringify(quoteItems);
        }

        // SALE FUNCTIONS
        function resetSaleForm() {
            saleItems = [];
            itemCounter = 0;
            document.getElementById('saleItemsTable').innerHTML = '';
            document.getElementById('saleAmountPaid').value = '';
            updateSaleSummary();
        }

        function addProductToSale() {
            const select = $('#saleProductSelect');
            const selectedOption = select.select2('data')[0];
            
            if (!selectedOption || !selectedOption.id) {
                alert('Please select a product');
                return;
            }
            
            const productId = selectedOption.id;
            const productName = $(selectedOption.element).data('name') || selectedOption.text;
            const productPrice = parseFloat($(selectedOption.element).data('price'));
            const quantity = parseInt($(selectedOption.element).data('quantity'));
            
            addSaleItem(productId, productName, productPrice, quantity);
            select.val(null).trigger('change');
        }

        function addSaleItem(productId, description, unitPrice, stock) {
            const item = {
                id: itemCounter++,
                product_id: productId,
                description: description,
                unit_price: unitPrice,
                quantity: 1,
                subtotal: unitPrice,
                stock: stock
            };
            
            saleItems.push(item);
            renderSaleItems();
            updateSaleSummary();
        }

        function removeSaleItem(index) {
            saleItems.splice(index, 1);
            renderSaleItems();
            updateSaleSummary();
        }

        function updateSaleItem(index, field, value) {
            const item = saleItems[index];
            if (field === 'quantity') {
                const qty = parseInt(value) || 0;
                if (item.stock !== null && qty > item.stock) {
                    alert(`Only ${item.stock} items available in stock`);
                    return;
                }
                item.quantity = qty;
                item.subtotal = item.quantity * item.unit_price;
            }
            renderSaleItems();
            updateSaleSummary();
        }

        function renderSaleItems() {
            const table = document.getElementById('saleItemsTable');
            table.innerHTML = '';
            
            saleItems.forEach((item, index) => {
                const row = document.createElement('tr');
                row.className = 'item-row';
                row.innerHTML = `
                    <td class="px-4 py-3 text-sm text-gray-900">${escapeHtml(item.description)}</td>
                    <td class="px-4 py-3 text-sm text-gray-900">R${item.unit_price.toFixed(2)}</td>
                    <td class="px-4 py-3">
                        <input type="number" value="${item.quantity}" min="1" 
                               onchange="updateSaleItem(${index}, 'quantity', this.value)"
                               class="w-16 px-2 py-1 border border-gray-300 rounded text-sm">
                    </td>
                    <td class="px-4 py-3 text-sm font-medium text-gray-900">R${item.subtotal.toFixed(2)}</td>
                    <td class="px-4 py-3">
                        <button onclick="removeSaleItem(${index})" 
                                class="text-red-600 hover:text-red-900">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                `;
                table.appendChild(row);
            });
        }

        function updateSaleSummary() {
            const subtotal = saleItems.reduce((sum, item) => sum + item.subtotal, 0);
            const tax = TAX_ENABLED ? subtotal * TAX_RATE : 0;
            const total = subtotal + tax;
            const amountPaid = parseFloat(document.getElementById('saleAmountPaid').value) || 0;
            const change = Math.max(0, amountPaid - total);
            
            // Update display
            document.getElementById('saleSummarySubtotal').textContent = 'R' + subtotal.toFixed(2);
            document.getElementById('saleSummaryTax').textContent = 'R' + tax.toFixed(2);
            document.getElementById('saleSummaryTotal').textContent = 'R' + total.toFixed(2);
            document.getElementById('summaryAmountPaid').textContent = 'R' + amountPaid.toFixed(2);
            document.getElementById('summaryChange').textContent = 'R' + change.toFixed(2);
            
            // Update hidden fields
            document.getElementById('saleSubtotal').value = subtotal.toFixed(2);
            document.getElementById('saleTaxAmount').value = tax.toFixed(2);
            document.getElementById('saleTotalAmount').value = total.toFixed(2);
            document.getElementById('saleItemsJson').value = JSON.stringify(saleItems);
        }

        function updateSaleChange() {
            updateSaleSummary();
        }

        // LAYBY FUNCTIONS
        function resetLaybyForm() {
            laybyItems = [];
            itemCounter = 0;
            document.getElementById('laybyItemsTable').innerHTML = '';
            document.getElementById('depositAmount').value = '';
            updateLaybySummary();
        }

        function addProductToLayby() {
            const select = $('#laybyProductSelect');
            const selectedOption = select.select2('data')[0];
            
            if (!selectedOption || !selectedOption.id) {
                alert('Please select a product');
                return;
            }
            
            const productId = selectedOption.id;
            const productName = $(selectedOption.element).data('name') || selectedOption.text;
            const productPrice = parseFloat($(selectedOption.element).data('price'));
            const quantity = parseInt($(selectedOption.element).data('quantity'));
            
            addLaybyItem(productId, productName, productPrice, quantity);
            select.val(null).trigger('change');
        }

        function addLaybyItem(productId, description, unitPrice, stock) {
            const item = {
                id: itemCounter++,
                product_id: productId,
                description: description,
                unit_price: unitPrice,
                quantity: 1,
                subtotal: unitPrice,
                stock: stock
            };
            
            laybyItems.push(item);
            renderLaybyItems();
            updateLaybySummary();
        }

        function removeLaybyItem(index) {
            laybyItems.splice(index, 1);
            renderLaybyItems();
            updateLaybySummary();
        }

        function updateLaybyItem(index, field, value) {
            const item = laybyItems[index];
            if (field === 'quantity') {
                const qty = parseInt(value) || 0;
                if (item.stock !== null && qty > item.stock) {
                    alert(`Only ${item.stock} items available in stock`);
                    return;
                }
                item.quantity = qty;
                item.subtotal = item.quantity * item.unit_price;
            }
            renderLaybyItems();
            updateLaybySummary();
        }

        function renderLaybyItems() {
            const table = document.getElementById('laybyItemsTable');
            table.innerHTML = '';
            
            laybyItems.forEach((item, index) => {
                const row = document.createElement('tr');
                row.className = 'item-row';
                row.innerHTML = `
                    <td class="px-4 py-3 text-sm text-gray-900">${escapeHtml(item.description)}</td>
                    <td class="px-4 py-3 text-sm text-gray-900">R${item.unit_price.toFixed(2)}</td>
                    <td class="px-4 py-3">
                        <input type="number" value="${item.quantity}" min="1" 
                               onchange="updateLaybyItem(${index}, 'quantity', this.value)"
                               class="w-16 px-2 py-1 border border-gray-300 rounded text-sm">
                    </td>
                    <td class="px-4 py-3 text-sm font-medium text-gray-900">R${item.subtotal.toFixed(2)}</td>
                    <td class="px-4 py-3">
                        <button onclick="removeLaybyItem(${index})" 
                                class="text-red-600 hover:text-red-900">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                `;
                table.appendChild(row);
            });
        }

        function updateLaybySummary() {
            const subtotal = laybyItems.reduce((sum, item) => sum + item.subtotal, 0);
            const total = subtotal; // Laybys don't include tax
            const deposit = parseFloat(document.getElementById('depositAmount').value) || 0;
            const balance = Math.max(0, total - deposit);
            
            // Validate deposit (minimum 20%)
            if (deposit > 0 && deposit < total * 0.2 && total > 0) {
                alert('Minimum deposit should be at least 20% of the total amount.');
                document.getElementById('depositAmount').value = (total * 0.2).toFixed(2);
                updateLaybySummary();
                return;
            }
            
            // Update display
            document.getElementById('laybySummaryTotal').textContent = 'R' + total.toFixed(2);
            document.getElementById('summaryDeposit').textContent = 'R' + deposit.toFixed(2);
            document.getElementById('summaryBalance').textContent = 'R' + balance.toFixed(2);
            
            // Update hidden fields
            document.getElementById('laybyTotalAmount').value = total.toFixed(2);
            document.getElementById('laybyDepositAmount').value = deposit.toFixed(2);
            document.getElementById('laybyBalanceAmount').value = balance.toFixed(2);
            
            // Ensure all items have product IDs
            const itemsWithIds = laybyItems.map(item => {
                return {
                    ...item,
                    product_id: item.product_id || 1
                };
            });
            
            document.getElementById('laybyItemsJson').value = JSON.stringify(itemsWithIds);
            
            // Update payment schedule
            updatePaymentSchedule();
        }

        function updatePaymentTerms() {
            const plan = document.getElementById('paymentPlan').value;
            const termsTextarea = document.getElementById('laybyTerms');
            
            let terms = '';
            
            switch(plan) {
                case 'weekly':
                    terms = `1. A minimum deposit of 20% is required.
2. Balance must be paid in weekly installments.
3. Items will be reserved upon deposit.
4. Payments are due every Friday.
5. Store credit only for refunds.
6. Late payments incur a 5% penalty.`;
                    break;
                case 'biweekly':
                    terms = `1. A minimum deposit of 20% is required.
2. Balance must be paid in bi-weekly installments.
3. Items will be reserved upon deposit.
4. Payments are due every second Friday.
5. Store credit only for refunds.
6. Late payments incur a 5% penalty.`;
                    break;
                case 'monthly':
                    terms = `1. A minimum deposit of 20% is required.
2. Balance must be paid in monthly installments.
3. Items will be reserved upon deposit.
4. Payments are due on the 1st of each month.
5. Store credit only for refunds.
6. Late payments incur a 5% penalty.`;
                    break;
                case 'custom':
                    terms = `1. A minimum deposit of 20% is required.
2. Custom payment plan agreement.
3. Items will be reserved upon deposit.
4. Payment schedule as agreed.
5. Store credit only for refunds.
6. Late payments as per agreement.`;
                    break;
            }
            
            termsTextarea.value = terms;
            updatePaymentSchedule();
        }

        function updatePaymentSchedule() {
            const total = laybyItems.reduce((sum, item) => sum + item.subtotal, 0);
            const deposit = parseFloat(document.getElementById('depositAmount').value) || 0;
            const balance = total - deposit;
            const plan = document.getElementById('paymentPlan').value;
            const dueDate = document.getElementById('dueDate').value;
            
            if (balance <= 0 || !dueDate) {
                document.getElementById('paymentSchedule').innerHTML = '<p class="text-gray-500">Complete deposit and due date</p>';
                return;
            }
            
            const dueDateObj = new Date(dueDate);
            const today = new Date();
            const timeDiff = dueDateObj - today;
            const daysDiff = Math.ceil(timeDiff / (1000 * 60 * 60 * 24));
            
            if (daysDiff <= 0) {
                document.getElementById('paymentSchedule').innerHTML = '<p class="text-red-500">Due date must be in the future</p>';
                return;
            }
            
            let schedule = '';
            let paymentCount = 0;
            let paymentAmount = 0;
            
            switch(plan) {
                case 'weekly':
                    paymentCount = Math.ceil(daysDiff / 7);
                    paymentAmount = balance / paymentCount;
                    schedule = `<p>Weekly payments of <strong>R${paymentAmount.toFixed(2)}</strong></p>
                               <p>For <strong>${paymentCount} weeks</strong> (${daysDiff} days)</p>
                               <p class="mt-1 text-xs">Due every Friday until ${dueDate}</p>`;
                    break;
                case 'biweekly':
                    paymentCount = Math.ceil(daysDiff / 14);
                    paymentAmount = balance / paymentCount;
                    schedule = `<p>Bi-weekly payments of <strong>R${paymentAmount.toFixed(2)}</strong></p>
                               <p>For <strong>${paymentCount} payments</strong> (${daysDiff} days)</p>
                               <p class="mt-1 text-xs">Due every 2nd Friday until ${dueDate}</p>`;
                    break;
                case 'monthly':
                    paymentCount = Math.ceil(daysDiff / 30);
                    paymentAmount = balance / paymentCount;
                    schedule = `<p>Monthly payments of <strong>R${paymentAmount.toFixed(2)}</strong></p>
                               <p>For <strong>${paymentCount} months</strong></p>
                               <p class="mt-1 text-xs">Due on the 1st until ${dueDate}</p>`;
                    break;
                case 'custom':
                    schedule = `<p>Custom payment plan</p>
                               <p>Balance: <strong>R${balance.toFixed(2)}</strong></p>
                               <p>Due by: <strong>${dueDate}</strong></p>`;
                    break;
            }
            
            document.getElementById('paymentSchedule').innerHTML = schedule;
        }

        // Utility functions
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            // Check if we have a hash for tab switching
            if (window.location.hash) {
                const tabName = window.location.hash.substring(1);
                if (['quotes', 'sales', 'laybys', 'history'].includes(tabName)) {
                    switchTab(tabName);
                }
            }
            
            // Auto-close messages after 5 seconds
            setTimeout(() => {
                const messages = document.querySelectorAll('.bg-green-100, .bg-red-100');
                messages.forEach(msg => {
                    if (msg) {
                        msg.style.opacity = '0';
                        setTimeout(() => {
                            if (msg.parentNode) msg.parentNode.removeChild(msg);
                        }, 1000);
                    }
                });
            }, 5000);
        });

        // Close modal when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('fixed')) {
                event.target.classList.add('hidden');
            }
        }
    </script>
</body>
</html>