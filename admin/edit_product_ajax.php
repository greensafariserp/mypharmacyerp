<?php
/**
 * QuickPOS Admin AJAX Product Edit Endpoint (admin/edit_product_ajax.php)
 * Receives AJAX POST request and updates the product, returning JSON.
 */

header('Content-Type: application/json');

// 1. Core Includes
require_once '../includes/db_connect.php'; 
require_once '../includes/functions.php'; 
require_once '../includes/class.Product.php'; 

$response = [
    'success' => false,
    'message' => 'Invalid request method.'
];

// Check for POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode($response);
    exit;
}

// 2. Security Check (Admin role required)
try {
    check_login();
    check_role(['admin']);
} catch (Exception $e) {
    // If security checks fail, catch the exception and send a JSON error response
    $response['message'] = "Authentication Error: " . $e->getMessage();
    http_response_code(401);
    echo json_encode($response);
    exit;
}

// 3. Initialize Models
global $pdo;
$productModel = new Product($pdo);
$errors = [];

// 4. Sanitize and Validate Inputs
$productId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);

if (!$productId) {
    $response['message'] = 'Invalid product ID.';
    echo json_encode($response);
    exit;
}

$formData = [
    'item_name'        => sanitize_input($_POST['item_name'] ?? ''),
    'sku'              => sanitize_input($_POST['sku'] ?? ''),
    'selling_price'    => filter_var($_POST['selling_price'] ?? 0, FILTER_VALIDATE_FLOAT),
    'cost_price'       => filter_var($_POST['cost_price'] ?? 0, FILTER_VALIDATE_FLOAT),
    'quantity'         => filter_var($_POST['quantity'] ?? 0, FILTER_VALIDATE_INT),
    'category_id'      => filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT),
    // Checkbox value is explicitly sent as '0' by JS if unchecked, or '1' if checked.
    'is_active'        => ($_POST['is_active'] ?? '0') === '1' ? 1 : 0
];

// Basic Validation
if (empty($formData['item_name'])) $errors[] = 'Item name is required.';
if ($formData['selling_price'] === false || $formData['selling_price'] <= 0) $errors[] = 'Selling price must be greater than zero.';
if ($formData['cost_price'] === false || $formData['cost_price'] < 0) $errors[] = 'Cost price must be non-negative.';
if ($formData['quantity'] === false || $formData['quantity'] < 0) $errors[] = 'Quantity must be non-negative.';
if ($formData['category_id'] === false || empty($formData['category_id'])) $errors[] = 'Category selection is required.';

// 5. Process Update
if (!empty($errors)) {
    $response['message'] = "Validation failed: " . implode(' ', $errors);
} else {
    if ($productModel->updateProduct($productId, $formData)) {
        $response['success'] = true;
        $response['message'] = "Product '{$formData['item_name']}' updated successfully.";
    } else {
        $response['message'] = "Failed to update product in the database. Product ID: #{$productId}";
    }
}

// 6. Send JSON Response
echo json_encode($response);
exit;
