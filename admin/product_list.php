<?php
/**
 * QuickPOS Admin Product List Page (admin/product_list.php)
 * Displays a list of all products and handles inline editing via modal (AJAX).
 */

// 1. Core Includes
require_once '../includes/db_connect.php'; 
require_once '../includes/functions.php'; 
require_once '../includes/class.Product.php'; 

// 2. Security Check
check_login();
check_role(['admin']);

// Access the global PDO connection object and initialize models
global $pdo;
$productModel = new Product($pdo);

// Fetch all data required for the page
$products = $productModel->getAllActiveProducts();
$categories = $productModel->getAllCategories();
// Map categories for easy lookup in the table
$categoryMap = [];
foreach ($categories as $cat) {
    $categoryMap[$cat['id']] = htmlspecialchars($cat['category_name']);
}

// Handle messages from redirects (like successful creation or failed ID lookup)
$status_message = get_session_message();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product Management | QuickPOS Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    
    <!-- DataTables CSS -->
    <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/1.13.4/css/dataTables.tailwindcss.min.css">
    <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/buttons/2.3.6/css/buttons.dataTables.min.css">
    
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f8fafc; }
        .admin-card { 
            box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            border: 1px solid #e2e8f0;
        }
        .dataTables_wrapper .dataTables_filter input {
            border: 1px solid #d1d5db;
            border-radius: 8px;
            padding: 8px 12px;
            margin-left: 8px;
        }
        .dataTables_wrapper .dataTables_length select {
            border: 1px solid #d1d5db;
            border-radius: 8px;
            padding: 6px 12px;
        }
        .dt-button {
            transition: all 0.2s ease-in-out !important;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-50">
    
    <?php include_once 'admin_nav.php'; // Admin Navigation Bar ?>
    
    <div class="max-w-7xl mx-auto p-4 sm:p-6 mt-6">
        <!-- Header Section -->
        <div class="mb-8">
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                <div>
                    <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">Product Management</h1>
                    <p class="text-gray-600 mt-2">Manage your product inventory and details</p>
                </div>
                <a href="add_product.php" 
                   class="inline-flex items-center py-3 px-6 bg-gradient-to-r from-indigo-600 to-purple-600 text-white font-semibold rounded-xl shadow-md hover:from-indigo-700 hover:to-purple-700 transition-all duration-200 transform hover:-translate-y-0.5 text-sm">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                    </svg>
                    Add New Product
                </a>
            </div>
        </div>
        
        <!-- Status Message Display -->
        <?php if ($status_message): 
            $is_error = $status_message['status'] === 'error';
        ?>
            <div class="<?php echo $is_error ? 'bg-red-50 border border-red-200 text-red-700' : 'bg-green-50 border border-green-200 text-green-700'; ?> p-4 rounded-xl mb-6" role="alert">
                <div class="flex items-center">
                    <svg class="w-5 h-5 mr-2" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"></path>
                    </svg>
                    <span class="font-semibold"><?php echo $is_error ? 'Error' : 'Success'; ?>:</span>
                    <span class="ml-1"><?php echo htmlspecialchars($status_message['message']); ?></span>
                </div>
            </div>
        <?php endif; ?>

        <!-- AJAX Message Display -->
        <div id="ajax-message" class="hidden p-4 rounded-xl mb-6 border" role="alert"></div>

        <!-- Main Card -->
        <div class="bg-white admin-card rounded-2xl overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                    <h2 class="text-lg font-semibold text-gray-800">All Products</h2>
                    <div class="flex items-center space-x-2 text-sm text-gray-600">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <span><?php echo count($products); ?> products found</span>
                    </div>
                </div>
            </div>

            <div class="p-6">
                <table id="products-table" class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">ID</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Product</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">SKU</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Drug Info</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Price (Sell / USD)</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Stock / Expiry</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Category</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Status</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold text-gray-600 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (empty($products)): ?>
                            <tr>
                                <td colspan="8" class="px-4 py-8 text-center text-gray-500">
                                    <div class="flex flex-col items-center justify-center">
                                        <svg class="w-12 h-12 text-gray-400 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2M4 13h2m8-8V4a1 1 0 00-1-1h-2a1 1 0 00-1 1v1M9 7h6"></path>
                                        </svg>
                                        <p class="text-lg font-medium text-gray-600">No products found</p>
                                        <p class="text-gray-500 mt-1">Get started by adding your first product</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($products as $product): ?>
                                <tr class="hover:bg-gray-50 transition-colors duration-150">
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <span class="text-sm font-medium text-gray-900 bg-gray-100 px-2 py-1 rounded-md">#<?php echo @htmlspecialchars($product['id']); ?></span>
                                    </td>
                                    <td class="px-4 py-4">
                                        <div class="text-sm font-semibold text-gray-900"><?php echo @htmlspecialchars($product['item_name']); ?></div>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <span class="text-sm text-gray-600 bg-blue-50 px-2 py-1 rounded-md font-mono"><?php echo @htmlspecialchars($product['sku'] ?? ''); ?></span>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <div class="text-xs text-gray-700">
                                            <?php if (!empty($product['generic_name'])): ?>
                                                <span class="font-semibold"><?php echo htmlspecialchars($product['generic_name']); ?></span>
                                            <?php else: ?>
                                                <span class="text-gray-400">No generic set</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-xs text-gray-500">
                                            <?php echo htmlspecialchars(trim(($product['strength'] ?? '') . ' ' . ($product['form'] ?? ''))); ?>
                                        </div>
                                        <?php if (!empty($product['is_prescription_only'])): ?>
                                            <span class="inline-flex items-center mt-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-red-100 text-red-700">
                                                Rx Only
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <div class="text-sm font-bold text-gray-900">
                                            <?php echo $currencySymbol;?><?php echo number_format($product['selling_price'], 2); ?>
                                        </div>
                                        <?php if (isset($product['price_usd']) && $product['price_usd'] > 0): ?>
                                            <div class="text-xs text-gray-500">
                                                USD <?php echo number_format($product['price_usd'], 2); ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <?php
                                            $onHand = isset($product['batch_quantity']) ? (float)$product['batch_quantity'] : (float)$product['quantity'];
                                            $nearestExpiry = $product['nearest_expiry'] ?? null;
                                        ?>
                                        <div class="flex flex-col">
                                            <div class="flex items-center">
                                                <span class="text-sm font-medium text-gray-900 mr-2">
                                                    <?php echo number_format($onHand, 2); ?>
                                                </span>
                                                <?php if ($onHand > 0 && $onHand < 10): ?>
                                                <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">
                                                    Low Stock
                                                </span>
                                            <?php elseif ($onHand == 0): ?>
                                                <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                                    Out of Stock
                                                </span>
                                            <?php endif; ?>
                                            </div>
                                            <div class="text-xs text-gray-500 mt-1">
                                                <?php if ($nearestExpiry): ?>
                                                    Exp: <?php echo htmlspecialchars($nearestExpiry); ?>
                                                <?php else: ?>
                                                    No expiry set
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <span class="text-sm text-gray-600 bg-gray-100 px-3 py-1 rounded-full"><?php echo isset($product['category_id']) ? ($categoryMap[$product['category_id']] ?? 'Uncategorized') : 'Uncategorized'; ?></span>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold <?php echo $product['is_active'] ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                            <?php echo $product['is_active'] ? 'Active' : 'Inactive'; ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap text-right text-sm font-medium">
                                        <button 
                                            class="edit-btn inline-flex items-center px-3 py-2 border border-indigo-200 text-sm font-medium rounded-lg text-indigo-700 bg-indigo-50 hover:bg-indigo-100 hover:border-indigo-300 transition-all duration-200 transform hover:scale-105"
                                            data-product-id="<?php echo @htmlspecialchars($product['id']); ?>"
                                            data-item-name="<?php echo @htmlspecialchars($product['item_name']); ?>"
                                            data-sku="<?php echo @htmlspecialchars($product['sku'] ?? ''); ?>"
                                            data-selling-price="<?php echo @htmlspecialchars($product['selling_price']); ?>"
                                            data-cost-price="<?php echo @htmlspecialchars($product['cost_price']); ?>"
                                            data-quantity="<?php echo @htmlspecialchars($product['quantity']); ?>"
                                            data-category-id="<?php echo @htmlspecialchars($product['category_id'] ?? ''); ?>"
                                            data-is-active="<?php echo @htmlspecialchars($product['is_active'] ?? 1); ?>"
                                        >
                                            <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                            </svg>
                                            Edit
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Edit Product Modal -->
    <div id="edit-product-modal" class="fixed inset-0 bg-gray-600 bg-opacity-75 hidden flex items-center justify-center p-4 z-50 transition-opacity duration-300">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg transform transition-all overflow-hidden">
            <div class="p-6">
                <div class="flex items-center justify-between mb-4 pb-3 border-b">
                    <h3 class="text-xl font-bold text-gray-800" id="modal-title">Edit Product</h3>
                    <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600 transition-colors">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
                
                <div id="modal-ajax-message" class="hidden p-4 rounded-xl text-sm mb-4 border"></div>
                
                <form id="edit-product-form" class="space-y-5">
                    <input type="hidden" name="id" id="modal-id">
                    
                    <!-- Item Name -->
                    <div>
                        <label for="modal-item_name" class="block text-sm font-medium text-gray-700 mb-2">Product Name</label>
                        <input type="text" name="item_name" id="modal-item_name" required
                            class="w-full border border-gray-300 rounded-xl shadow-sm px-4 py-3 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-colors">
                    </div>

                    <!-- SKU -->
                    <div>
                        <label for="modal-sku" class="block text-sm font-medium text-gray-700 mb-2">SKU Code</label>
                        <input type="text" name="sku" id="modal-sku"
                            class="w-full border border-gray-300 rounded-xl shadow-sm px-4 py-3 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-colors font-mono">
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <!-- Selling Price -->
                        <div>
                            <label for="modal-selling_price" class="block text-sm font-medium text-gray-700 mb-2">Selling Price</label>
                            <div class="relative">
                                <span class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-500"><?php echo $currencySymbol;?></span>
                                <input type="number" name="selling_price" id="modal-selling_price" step="0.01" min="0.01" required
                                    class="w-full border border-gray-300 rounded-xl shadow-sm pl-8 pr-4 py-3 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-colors">
                            </div>
                        </div>

                        <!-- Cost Price -->
                        <div>
                            <label for="modal-cost_price" class="block text-sm font-medium text-gray-700 mb-2">Cost Price</label>
                            <div class="relative">
                                <span class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-500"><?php echo $currencySymbol;?></span>
                                <input type="number" name="cost_price" id="modal-cost_price" step="0.01" min="0" required
                                    class="w-full border border-gray-300 rounded-xl shadow-sm pl-8 pr-4 py-3 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-colors">
                            </div>
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-2 gap-4">
                        <!-- Quantity -->
                        <div>
                            <label for="modal-quantity" class="block text-sm font-medium text-gray-700 mb-2">Stock Quantity</label>
                            <input type="number" name="quantity" id="modal-quantity" min="0" required
                                class="w-full border border-gray-300 rounded-xl shadow-sm px-4 py-3 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-colors">
                        </div>
                        
                        <!-- Category -->
                        <div>
                            <label for="modal-category_id" class="block text-sm font-medium text-gray-700 mb-2">Category</label>
                            <select name="category_id" id="modal-category_id" required
                                    class="w-full border border-gray-300 rounded-xl shadow-sm px-4 py-3 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-colors bg-white">
                                <option value="">Select Category</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo htmlspecialchars($cat['id']); ?>">
                                        <?php echo htmlspecialchars($cat['category_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Active Status -->
                    <div class="flex items-center pt-2">
                        <div class="relative flex items-center">
                            <input id="modal-is_active" name="is_active" type="checkbox" value="1"
                                class="sr-only peer">
                            <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-indigo-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600"></div>
                            <label for="modal-is_active" class="ml-3 text-sm font-medium text-gray-900 cursor-pointer">
                                Product is Active
                            </label>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="flex justify-end space-x-3 pt-6 border-t">
                        <button type="button" onclick="closeModal()" 
                            class="px-6 py-3 border border-gray-300 rounded-xl shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors duration-200">
                            Cancel
                        </button>
                        <button type="submit" id="modal-submit-btn"
                            class="px-6 py-3 border border-transparent rounded-xl shadow-md text-sm font-medium text-white bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-700 hover:to-purple-700 transition-all duration-200 transform hover:scale-105">
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

 <!-- DataTables JavaScript -->
<script type="text/javascript" charset="utf8" src="https://code.jquery.com/jquery-3.5.1.js"></script>
<script type="text/javascript" charset="utf8" src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
<script type="text/javascript" charset="utf8" src="https://cdn.datatables.net/1.13.4/js/dataTables.tailwindcss.min.js"></script>
<script type="text/javascript" charset="utf8" src="https://cdn.datatables.net/buttons/2.3.6/js/dataTables.buttons.min.js"></script>
<script type="text/javascript" charset="utf8" src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.1.3/jszip.min.js"></script>
<script type="text/javascript" charset="utf8" src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/pdfmake.min.js"></script>
<script type="text/javascript" charset="utf8" src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/vfs_fonts.js"></script>
<script type="text/javascript" charset="utf8" src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.html5.min.js"></script>
<script type="text/javascript" charset="utf8" src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.print.min.js"></script>

<script>
    let dataTable;

    // Initialize DataTable
    $(document).ready(function() {
        dataTable = $('#products-table').DataTable({
            dom: '<"flex flex-col md:flex-row md:items-center justify-between p-4"<"mb-4 md:mb-0"B><"flex flex-col sm:flex-row gap-4"l<"mt-4 sm:mt-0"f>>>rt<"flex flex-col md:flex-row justify-between items-center p-4"<"mb-4 md:mb-0"i><"pagination"p>>',
            buttons: [
                {
                    extend: 'copy',
                    text: '<svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path></svg>Copy',
                    className: 'inline-flex items-center px-4 py-2 bg-gray-600 hover:bg-gray-700 text-white font-medium rounded-lg transition-colors duration-200 mb-2 md:mb-0'
                },
                {
                    extend: 'csv',
                    text: '<svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>CSV',
                    className: 'inline-flex items-center px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg transition-colors duration-200 mb-2 md:mb-0'
                },
                {
                    extend: 'excel',
                    text: '<svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>Excel',
                    className: 'inline-flex items-center px-4 py-2 bg-green-600 hover:bg-green-700 text-white font-medium rounded-lg transition-colors duration-200 mb-2 md:mb-0'
                },
                {
                    extend: 'pdf',
                    text: '<svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>PDF',
                    className: 'inline-flex items-center px-4 py-2 bg-red-600 hover:bg-red-700 text-white font-medium rounded-lg transition-colors duration-200 mb-2 md:mb-0'
                },
                {
                    extend: 'print',
                    text: '<svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>Print',
                    className: 'inline-flex items-center px-4 py-2 bg-purple-600 hover:bg-purple-700 text-white font-medium rounded-lg transition-colors duration-200'
                }
            ],
            language: {
                search: "Search products:",
                lengthMenu: "Show _MENU_ entries",
                info: "Showing _START_ to _END_ of _TOTAL_ products",
                infoEmpty: "No products available",
                infoFiltered: "(filtered from _MAX_ total products)",
                paginate: {
                    previous: "‹",
                    next: "›"
                }
            },
            pageLength: 10,
            responsive: true,
            order: [[0, 'asc']],
            columnDefs: [
                {
                    targets: [7],
                    orderable: false,
                    searchable: false
                }
            ],
            layout: {
                topStart: 'buttons',
                topEnd: 'search'
            }
        });

        // Re-attach event listeners to Edit buttons after DataTables initialization
        $('#products-table').on('click', '.edit-btn', function() {
            openEditModal(this);
        });
    });

    const modal = document.getElementById('edit-product-modal');
    const form = document.getElementById('edit-product-form');
    const modalTitle = document.getElementById('modal-title');
    const ajaxMessage = document.getElementById('ajax-message');
    const modalAjaxMessage = document.getElementById('modal-ajax-message');
    
    const modalId = document.getElementById('modal-id');
    const modalItemName = document.getElementById('modal-item_name');
    const modalSku = document.getElementById('modal-sku');
    const modalSellingPrice = document.getElementById('modal-selling_price');
    const modalCostPrice = document.getElementById('modal-cost_price');
    const modalQuantity = document.getElementById('modal-quantity');
    const modalCategoryId = document.getElementById('modal-category_id');
    const modalIsActive = document.getElementById('modal-is_active');
    const modalSubmitBtn = document.getElementById('modal-submit-btn');

    // Function to close the modal
    function closeModal() {
        modal.classList.add('hidden');
        modalAjaxMessage.classList.add('hidden');
    }

    // Function to open the modal and populate data
    function openEditModal(btn) {
        // Populate hidden ID and update title
        const productId = btn.getAttribute('data-product-id');
        modalId.value = productId;
        modalTitle.textContent = `Edit Product #${productId}`;

        // Populate form fields
        modalItemName.value = btn.getAttribute('data-item-name');
        modalSku.value = btn.getAttribute('data-sku');
        modalSellingPrice.value = parseFloat(btn.getAttribute('data-selling-price')).toFixed(2);
        modalCostPrice.value = parseFloat(btn.getAttribute('data-cost-price')).toFixed(2);
        modalQuantity.value = btn.getAttribute('data-quantity');
        
        // Set category dropdown
        modalCategoryId.value = btn.getAttribute('data-category-id');
        
        // Set checkbox
        modalIsActive.checked = btn.getAttribute('data-is-active') === '1';

        // Show the modal
        modal.classList.remove('hidden');
    }

    // Function to update the table row with new data
    function updateTableRow(productId, formData) {
        // Find the row with the matching product ID
        const rows = document.querySelectorAll('#products-table tbody tr');
        
        rows.forEach(row => {
            const rowProductId = row.querySelector('td:first-child span').textContent.replace('#', '');
            
            if (rowProductId === productId) {
                // Update the row data
                const cells = row.querySelectorAll('td');
                
                // Update product name (cell 1)
                cells[1].querySelector('.text-sm').textContent = formData.get('item_name');
                
                // Update SKU (cell 2)
                cells[2].querySelector('span').textContent = formData.get('sku');
                
                // Update selling price (cell 3)
                cells[3].querySelector('.text-sm').textContent = '$' + parseFloat(formData.get('selling_price')).toFixed(2);
                
                // Update stock quantity (cell 4)
                const quantity = parseInt(formData.get('quantity'));
                cells[4].querySelector('span:first-child').textContent = quantity;
                
                // Update stock status badges
                let statusBadge = cells[4].querySelector('.bg-yellow-100, .bg-red-100');
                if (statusBadge) {
                    statusBadge.remove();
                }
                
                if (quantity < 10 && quantity > 0) {
                    cells[4].innerHTML = `
                        <div class="flex items-center">
                            <span class="text-sm font-medium text-gray-900 mr-2">${quantity}</span>
                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">
                                Low Stock
                            </span>
                        </div>
                    `;
                } else if (quantity === 0) {
                    cells[4].innerHTML = `
                        <div class="flex items-center">
                            <span class="text-sm font-medium text-gray-900 mr-2">${quantity}</span>
                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                Out of Stock
                            </span>
                        </div>
                    `;
                } else {
                    cells[4].innerHTML = `
                        <div class="flex items-center">
                            <span class="text-sm font-medium text-gray-900">${quantity}</span>
                        </div>
                    `;
                }
                
                // Update category (cell 5)
                const categorySelect = document.getElementById('modal-category_id');
                const selectedCategory = categorySelect.options[categorySelect.selectedIndex].text;
                cells[5].querySelector('span').textContent = selectedCategory;
                
                // Update active status (cell 6)
                const isActive = formData.get('is_active') === '1';
                cells[6].innerHTML = `
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold ${isActive ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'}">
                        ${isActive ? 'Active' : 'Inactive'}
                    </span>
                `;
                
                // Update the edit button data attributes
                const editButton = cells[7].querySelector('.edit-btn');
                editButton.setAttribute('data-item-name', formData.get('item_name'));
                editButton.setAttribute('data-sku', formData.get('sku'));
                editButton.setAttribute('data-selling-price', formData.get('selling_price'));
                editButton.setAttribute('data-cost-price', formData.get('cost_price'));
                editButton.setAttribute('data-quantity', formData.get('quantity'));
                editButton.setAttribute('data-category-id', formData.get('category_id'));
                editButton.setAttribute('data-is-active', formData.get('is_active'));
            }
        });
    }

    // Handle Form Submission via AJAX
    form.addEventListener('submit', async function(e) {
        e.preventDefault();
        
        modalSubmitBtn.disabled = true;
        modalSubmitBtn.textContent = 'Saving...';
        modalAjaxMessage.classList.add('hidden');
        
        const formData = new FormData(form);
        const productId = formData.get('id');
        
        // Fix for checkbox: ensure is_active is sent as '0' if unchecked
        if (!modalIsActive.checked) {
            formData.set('is_active', '0');
        }

        try {
            const response = await fetch('edit_product_ajax.php', {
                method: 'POST',
                body: formData
            });

            const result = await response.json();
            
            if (result.success) {
                // Success: update the table row without reloading
                updateTableRow(productId, formData);
                
                // Show success message
                ajaxMessage.innerHTML = `
                    <div class="flex items-center">
                        <svg class="w-5 h-5 mr-2 text-green-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                        </svg>
                        <div>
                            <p class="font-semibold text-green-800">Success!</p>
                            <p class="text-green-700">${result.message}</p>
                        </div>
                    </div>`;
                ajaxMessage.className = 'bg-green-50 border border-green-200 text-green-700 p-4 rounded-xl';
                ajaxMessage.classList.remove('hidden');
                
                // Close modal
                closeModal();
                
                // Hide success message after 3 seconds
                setTimeout(() => {
                    ajaxMessage.classList.add('hidden');
                }, 3000);

            } else {
                // Failure: show error in modal
                const errorMessage = result.message || 'An unknown error occurred.';
                modalAjaxMessage.innerHTML = `
                    <div class="flex items-center">
                        <svg class="w-5 h-5 mr-2 text-red-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path>
                        </svg>
                        <div>
                            <p class="font-semibold text-red-800">Error</p>
                            <p class="text-red-700">${errorMessage}</p>
                        </div>
                    </div>`;
                modalAjaxMessage.className = 'bg-red-50 border border-red-200 text-red-700 p-4 rounded-xl';
                modalAjaxMessage.classList.remove('hidden');
            }

        } catch (error) {
            // Network or parsing error
            modalAjaxMessage.innerHTML = `
                <div class="flex items-center">
                    <svg class="w-5 h-5 mr-2 text-red-500" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"></path>
                    </svg>
                    <div>
                        <p class="font-semibold text-red-800">Network Error</p>
                        <p class="text-red-700">Failed to connect to the server.</p>
                    </div>
                </div>`;
            modalAjaxMessage.className = 'bg-red-50 border border-red-200 text-red-700 p-4 rounded-xl';
            modalAjaxMessage.classList.remove('hidden');
            console.error('AJAX Error:', error);
        } finally {
            modalSubmitBtn.disabled = false;
            modalSubmitBtn.textContent = 'Save Changes';
        }
    });

    // Close modal when clicking outside (on the overlay)
    modal.addEventListener('click', (e) => {
        if (e.target === modal) {
            closeModal();
        }
    });
</script>
</body>
</html>