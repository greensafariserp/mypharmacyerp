<?php
/**
 * QuickPOS Admin Edit Product Page (admin/edit_product.php)
 * Handles form submission and update of existing products.
 */

// 1. Core Includes
require_once '../includes/db_connect.php'; 
require_once '../includes/functions.php'; 
require_once '../includes/class.Product.php'; 
// Use include_once to prevent a fatal error if this file is missing.
include_once 'admin_nav.php'; 

// 2. Security Check (Must be logged in as an Admin)
check_login();
check_role(['admin']);

// Access the global PDO connection object and initialize models
global $pdo;
$productModel = new Product($pdo);

$errors = [];
$success_message = '';
// Retrieve and validate the ID from the URL
$productId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

// --- Redirection Check 1: Invalid/Missing ID ---
if (!$productId) {
    redirect_with_message('product_list.php', 'Error: Invalid product ID provided.', 'error');
}

// Fetch initial product data and categories
$product = $productModel->getProductById($productId);
$categories = $productModel->getAllCategories();

// --- Redirection Check 2: Product Not Found ---
if (!$product) {
    // THIS IS LIKELY THE CAUSE OF YOUR REDIRECTION
    redirect_with_message('product_list.php', "Error: Product ID #{$productId} not found in the database.", 'error');
}

// Use fetched product data as initial form data
$formData = [
    'item_name'     => $product['item_name'] ?? '',
    'sku'           => $product['sku'] ?? '',
    'selling_price' => $product['selling_price'] ?? 0.00,
    'cost_price'    => $product['cost_price'] ?? 0.00,
    'quantity'      => $product['quantity'] ?? 0,
    'category_id'   => $product['category_id'] ?? null,
    'is_active'     => $product['is_active'] ?? 0,
];


// --- Handle Form Submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. Sanitize and validate inputs
    $formData = [
        'item_name'        => sanitize_input($_POST['item_name'] ?? ''),
        'sku'              => sanitize_input($_POST['sku'] ?? ''),
        'selling_price'    => filter_var($_POST['selling_price'] ?? 0, FILTER_VALIDATE_FLOAT),
        'cost_price'       => filter_var($_POST['cost_price'] ?? 0, FILTER_VALIDATE_FLOAT),
        'quantity'         => filter_var($_POST['quantity'] ?? 0, FILTER_VALIDATE_INT),
        'category_id'      => filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT),
        'is_active'        => isset($_POST['is_active']) ? 1 : 0
    ];

    // Basic Validation
    if (empty($formData['item_name'])) $errors['item_name'] = 'Item name is required.';
    if ($formData['selling_price'] === false || $formData['selling_price'] <= 0) $errors['selling_price'] = 'Selling price must be a valid number greater than zero.';
    if ($formData['cost_price'] === false || $formData['cost_price'] < 0) $errors['cost_price'] = 'Cost price must be a valid non-negative number.';
    if ($formData['quantity'] === false || $formData['quantity'] < 0) $errors['quantity'] = 'Quantity must be a valid non-negative number.';
    if ($formData['category_id'] === false || empty($formData['category_id'])) $errors['category_id'] = 'Category selection is required.';

    // 2. Process Submission
    if (empty($errors)) {
        if ($productModel->updateProduct($productId, $formData)) {
            $success_message = "Product '{$formData['item_name']}' (ID: #{$productId}) updated successfully.";
            
            // Re-fetch product data to update the form display with latest changes
            $product = $productModel->getProductById($productId);
            $formData = [
                'item_name'     => $product['item_name'] ?? '',
                'sku'           => $product['sku'] ?? '',
                'selling_price' => $product['selling_price'] ?? 0.00,
                'cost_price'    => $product['cost_price'] ?? 0.00,
                'quantity'      => $product['quantity'] ?? 0,
                'category_id'   => $product['category_id'] ?? null,
                'is_active'     => $product['is_active'] ?? 0,
            ];
            
        } else {
            $errors['db'] = "Failed to update product in the database. Check error logs.";
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Product #<?php echo htmlspecialchars($productId); ?> | QuickPOS Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f0f4f8; }
        .admin-card { box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05); }
    </style>
</head>
<body class="min-h-screen">
    
    <!-- The admin_nav.php is included at the top of the PHP script -->
    
    <div class="max-w-4xl mx-auto p-4 sm:p-8 mt-8">
        <div class="flex justify-between items-center mb-6 border-b pb-2">
            <h1 class="text-3xl font-bold text-gray-800">Edit Product: <?php echo htmlspecialchars($formData['item_name'] ?? 'Loading...'); ?></h1>
            <a href="product_list.php" 
               class="flex items-center py-2 px-4 bg-gray-200 text-gray-700 font-medium rounded-xl shadow-sm hover:bg-gray-300 transition duration-150 ease-in-out text-sm">
                &larr; Back to Product List
            </a>
        </div>
        
        <!-- Success Message -->
        <?php if ($success_message): ?>
            <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 rounded-md my-4" role="alert">
                <p class="font-bold">Update Successful!</p>
                <p><?php echo htmlspecialchars($success_message); ?></p>
            </div>
        <?php endif; ?>

        <!-- Error Message -->
        <?php if (!empty($errors['db'])): ?>
            <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 rounded-md my-4" role="alert">
                <p class="font-bold">Database Error</p>
                <p><?php echo htmlspecialchars($errors['db']); ?></p>
            </div>
        <?php endif; ?>

        <div class="bg-white admin-card rounded-xl p-6 md:p-8 mt-6">
            <!-- Ensure form action preserves the product ID -->
            <form method="POST" action="edit_product.php?id=<?php echo htmlspecialchars($productId); ?>" class="space-y-6">
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Item Name -->
                    <div>
                        <label for="item_name" class="block text-sm font-medium text-gray-700">Item Name <span class="text-red-500">*</span></label>
                        <input type="text" name="item_name" id="item_name" required
                            value="<?php echo htmlspecialchars($formData['item_name'] ?? ''); ?>"
                            class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm p-3 focus:ring-indigo-500 focus:border-indigo-500 transition">
                        <?php if (isset($errors['item_name'])): ?><p class="text-red-500 text-xs mt-1"><?php echo $errors['item_name']; ?></p><?php endif; ?>
                    </div>

                    <!-- SKU -->
                    <div>
                        <label for="sku" class="block text-sm font-medium text-gray-700">SKU (Stock Keeping Unit)</label>
                        <input type="text" name="sku" id="sku"
                            value="<?php echo htmlspecialchars($formData['sku'] ?? ''); ?>"
                            class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm p-3 focus:ring-indigo-500 focus:border-indigo-500 transition">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <!-- Selling Price -->
                    <div>
                        <label for="selling_price" class="block text-sm font-medium text-gray-700">Selling Price ($) <span class="text-red-500">*</span></label>
                        <input type="number" name="selling_price" id="selling_price" step="0.01" min="0.01" required
                               value="<?php echo htmlspecialchars($formData['selling_price'] ?? 0.00); ?>"
                               class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm p-3 focus:ring-indigo-500 focus:border-indigo-500 transition">
                        <?php if (isset($errors['selling_price'])): ?><p class="text-red-500 text-xs mt-1"><?php echo $errors['selling_price']; ?></p><?php endif; ?>
                    </div>

                    <!-- Cost Price -->
                    <div>
                        <label for="cost_price" class="block text-sm font-medium text-gray-700">Cost Price ($) <span class="text-red-500">*</span></label>
                        <input type="number" name="cost_price" id="cost_price" step="0.01" min="0" required
                               value="<?php echo htmlspecialchars($formData['cost_price'] ?? 0.00); ?>"
                               class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm p-3 focus:ring-indigo-500 focus:border-indigo-500 transition">
                        <?php if (isset($errors['cost_price'])): ?><p class="text-red-500 text-xs mt-1"><?php echo $errors['cost_price']; ?></p><?php endif; ?>
                    </div>

                    <!-- Quantity -->
                    <div>
                        <label for="quantity" class="block text-sm font-medium text-gray-700">Stock Quantity <span class="text-red-500">*</span></label>
                        <input type="number" name="quantity" id="quantity" min="0" required
                               value="<?php echo htmlspecialchars($formData['quantity'] ?? 0); ?>"
                               class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm p-3 focus:ring-indigo-500 focus:border-indigo-500 transition">
                        <?php if (isset($errors['quantity'])): ?><p class="text-red-500 text-xs mt-1"><?php echo $errors['quantity']; ?></p><?php endif; ?>
                    </div>
                </div>

                <!-- Category -->
                <div>
                    <label for="category_id" class="block text-sm font-medium text-gray-700">Category <span class="text-red-500">*</span></label>
                    <select name="category_id" id="category_id" required
                            class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm p-3 focus:ring-indigo-500 focus:border-indigo-500 transition bg-white">
                        <option value="">-- Select Category --</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat['id']); ?>"
                                    <?php echo (isset($formData['category_id']) && $formData['category_id'] == $cat['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat['category_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['category_id'])): ?><p class="text-red-500 text-xs mt-1"><?php echo $errors['category_id']; ?></p><?php endif; ?>
                </div>

                <!-- Active Status -->
                <div class="flex items-center">
                    <input id="is_active" name="is_active" type="checkbox" value="1"
                           <?php echo (isset($formData['is_active']) && $formData['is_active'] == 1) ? 'checked' : ''; ?>
                           class="h-4 w-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                    <label for="is_active" class="ml-2 block text-sm text-gray-900">
                        Product is Active (Available for sale)
                    </label>
                </div>

                <!-- Submit Button -->
                <div class="pt-4">
                    <button type="submit"
                            class="w-full flex justify-center py-3 px-4 border border-transparent rounded-xl shadow-md text-sm font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition duration-150 ease-in-out">
                        Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>

</body>
</html>
