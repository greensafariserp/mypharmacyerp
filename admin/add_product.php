<?php
/**
 * QuickPOS Admin Add Product Page (admin/add_product.php)
 * Handles form submission and creation of new products using the correct schema.
 */

// 1. Core Includes
require_once '../includes/db_connect.php'; 
require_once '../includes/functions.php'; 
require_once '../includes/class.Product.php'; 

// 2. Security Check (Must be logged in as an Admin)
check_login();
check_role(['admin']);

// Access the global PDO connection object and initialize models
global $pdo;
$productModel = new Product($pdo);

// Initialize form data and variables
$categories = $productModel->getAllCategories();
$formData = [
    'item_name' => '', 'sku' => '', 'selling_price' => '', 'cost_price' => '', 
    'quantity' => '', 'category_id' => '', 'is_active' => '1'
];
$errors = [];
$success_message = '';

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
        'is_active'        => filter_var($_POST['is_active'] ?? 0, FILTER_VALIDATE_INT)
    ];

    // Basic Validation
    if (empty($formData['item_name'])) $errors['item_name'] = 'Item name is required.';
    if ($formData['selling_price'] === false || $formData['selling_price'] <= 0) $errors['selling_price'] = 'Selling price must be a valid number greater than zero.';
    if ($formData['cost_price'] === false || $formData['cost_price'] < 0) $errors['cost_price'] = 'Cost price must be a valid non-negative number.';
    if ($formData['quantity'] === false || $formData['quantity'] < 0) $errors['quantity'] = 'Quantity must be a valid non-negative number.';
    if ($formData['category_id'] === false || empty($formData['category_id'])) $errors['category_id'] = 'Category selection is required.';

    // 2. Process Submission
    if (empty($errors)) {
        $newProductId = $productModel->createProduct($formData);

        if ($newProductId) {
            $success_message = "Product '{$formData['item_name']}' added successfully with ID: #{$newProductId}.";
            
            // Clear form data on successful submission
            $formData = [
                'item_name' => '', 'sku' => '', 'selling_price' => '', 'cost_price' => '', 
                'quantity' => '', 'category_id' => '', 'is_active' => '1'
            ];

        } else {
            $errors['db'] = "Failed to add product to the database. Check error logs.";
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Product | QuickPOS Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f0f4f8; }
        .admin-card { box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05); }
    </style>
</head>
<body class="min-h-screen p-4 sm:p-8">

    <div class="max-w-4xl mx-auto">
        <div class="flex justify-between items-center mb-6 border-b pb-2">
            <h1 class="text-3xl font-bold text-gray-800">Add New Product</h1>
            <a href="product_list.php" 
               class="flex items-center py-2 px-4 bg-gray-200 text-gray-700 font-medium rounded-xl shadow-sm hover:bg-gray-300 transition duration-150 ease-in-out text-sm">
                &larr; Back to Product List
            </a>
        </div>
        
        <!-- Success Message -->
        <?php if ($success_message): ?>
            <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 rounded-md my-4" role="alert">
                <p class="font-bold">Product Added!</p>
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
            <form method="POST" action="add_product.php" class="space-y-6">
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Item Name -->
                    <div>
                        <label for="item_name" class="block text-sm font-medium text-gray-700">Item Name <span class="text-red-500">*</span></label>
                        <input type="text" name="item_name" id="item_name" required
                            value="<?php echo htmlspecialchars($formData['item_name']); ?>"
                            class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm p-3 focus:ring-indigo-500 focus:border-indigo-500 transition">
                        <?php if (isset($errors['item_name'])): ?><p class="text-red-500 text-xs mt-1"><?php echo $errors['item_name']; ?></p><?php endif; ?>
                    </div>

                    <!-- SKU -->
                    <div>
                        <label for="sku" class="block text-sm font-medium text-gray-700">SKU (Stock Keeping Unit)</label>
                        <input type="text" name="sku" id="sku"
                            value="<?php echo htmlspecialchars($formData['sku']); ?>"
                            class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm p-3 focus:ring-indigo-500 focus:border-indigo-500 transition">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <!-- Selling Price -->
                    <div>
                        <label for="selling_price" class="block text-sm font-medium text-gray-700">Selling Price ($) <span class="text-red-500">*</span></label>
                        <input type="number" name="selling_price" id="selling_price" step="0.01" min="0.01" required
                               value="<?php echo htmlspecialchars($formData['selling_price']); ?>"
                               class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm p-3 focus:ring-indigo-500 focus:border-indigo-500 transition">
                        <?php if (isset($errors['selling_price'])): ?><p class="text-red-500 text-xs mt-1"><?php echo $errors['selling_price']; ?></p><?php endif; ?>
                    </div>

                    <!-- Cost Price -->
                    <div>
                        <label for="cost_price" class="block text-sm font-medium text-gray-700">Cost Price ($) <span class="text-red-500">*</span></label>
                        <input type="number" name="cost_price" id="cost_price" step="0.01" min="0" required
                               value="<?php echo htmlspecialchars($formData['cost_price']); ?>"
                               class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm p-3 focus:ring-indigo-500 focus:border-indigo-500 transition">
                        <?php if (isset($errors['cost_price'])): ?><p class="text-red-500 text-xs mt-1"><?php echo $errors['cost_price']; ?></p><?php endif; ?>
                    </div>

                    <!-- Quantity -->
                    <div>
                        <label for="quantity" class="block text-sm font-medium text-gray-700">Stock Quantity <span class="text-red-500">*</span></label>
                        <input type="number" name="quantity" id="quantity" min="0" required
                               value="<?php echo htmlspecialchars($formData['quantity']); ?>"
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
                                    <?php echo ($formData['category_id'] == $cat['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat['category_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['category_id'])): ?><p class="text-red-500 text-xs mt-1"><?php echo $errors['category_id']; ?></p><?php endif; ?>
                </div>

                <!-- Active Status -->
                <div class="flex items-center">
                    <input id="is_active" name="is_active" type="checkbox" value="1"
                           <?php echo ($formData['is_active'] == 1) ? 'checked' : ''; ?>
                           class="h-4 w-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                    <label for="is_active" class="ml-2 block text-sm text-gray-900">
                        Product is Active (Available for sale)
                    </label>
                </div>

                <!-- Submit Button -->
                <div class="pt-4">
                    <button type="submit"
                            class="w-full flex justify-center py-3 px-4 border border-transparent rounded-xl shadow-md text-sm font-medium text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition duration-150 ease-in-out">
                        Save New Product
                    </button>
                </div>
            </form>
        </div>
    </div>

</body>
</html>
