<?php
/**
 * QuickPOS Admin Category Management Page (admin/category_management.php)
 * Handles CRUD operations for product categories.
 */

// 1. Core Includes
require_once '../includes/db_connect.php'; 
require_once '../includes/functions.php'; 
require_once '../includes/class.Product.php'; 


// 2. Security Check (Must be logged in as an Admin)
check_login();
check_role(['admin']);

// Access the global PDO connection object and initialize model
global $pdo;
$productModel = new Product($pdo);

$message = null;
$errors = [];
$editCategoryId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
$formData = ['category_name' => ''];

// --- Handle Form Submission (Add or Edit) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['category_name'])) {
    $categoryName = sanitize_input($_POST['category_name']);
    $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);

    $formData['category_name'] = $categoryName;

    if (empty($categoryName)) {
        $errors['category_name'] = 'Category name cannot be empty.';
    }

    if (empty($errors)) {
        if ($categoryId) {
            // EDIT/UPDATE operation
            if ($productModel->updateCategory($categoryId, $categoryName)) {
                // Set session message for display after redirect
                $_SESSION['message'] = ['type' => 'success', 'text' => "Category ID #{$categoryId} updated to '{$categoryName}' successfully."];
                header('Location: category_management.php'); // Redirect to clear POST/edit state
                exit();
            } else {
                $message = ['type' => 'error', 'text' => "Failed to update category. It might already exist or a database error occurred."];
            }
        } else {
            // CREATE/ADD operation
            if ($productModel->createCategory($categoryName)) {
                // Set session message for display after redirect
                $_SESSION['message'] = ['type' => 'success', 'text' => "Category '{$categoryName}' added successfully."];
                header('Location: category_management.php'); // Redirect to clear POST state and form data
                exit();
            } else {
                $message = ['type' => 'error', 'text' => "Failed to add category. It might already exist or a database error occurred."];
            }
        }
    }
}

// --- Handle Delete Action ---
if (isset($_GET['delete'])) {
    $deleteId = filter_var($_GET['delete'], FILTER_VALIDATE_INT);
    if ($deleteId) {
        if ($productModel->deleteCategory($deleteId)) {
            $_SESSION['message'] = ['type' => 'success', 'text' => "Category ID #{$deleteId} deleted successfully."];
        } else {
            $_SESSION['message'] = ['type' => 'error', 'text' => "Failed to delete category ID #{$deleteId}. Ensure no products are currently linked to this category."];
        }
    }
    header('Location: category_management.php'); // Redirect to clear query string
    exit();
}

// --- Handle Edit State ---
if ($editCategoryId) {
    $categoryToEdit = $productModel->getCategoryById($editCategoryId);
    if ($categoryToEdit) {
        $formData['category_name'] = $categoryToEdit['category_name'];
    } else {
        $message = ['type' => 'error', 'text' => "Category ID #{$editCategoryId} not found."];
        $editCategoryId = null; // Clear edit state
    }
}

// Fetch all categories for the table display
$categories = $productModel->getAllCategories();

// Use session message if available (from a redirect, e.g., POST -> GET)
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    unset($_SESSION['message']); // Display once
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Category Management | QuickPOS Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* Removed body padding here, now handled by the wrapper */
        body { font-family: 'Inter', sans-serif; background-color: #f0f4f8; }
        .admin-card { box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05); }
    </style>
</head>
<body class="min-h-screen"> 

    <!-- 1. INCLUDE THE ADMIN NAVIGATION HERE -->
    <?php include_once 'admin_nav.php'; ?>

    <!-- 
        2. Main content wrapper now has:
        - p-4 sm:p-8: Handles side and bottom padding.
        - mt-8: Pushes the content down below the sticky navigation bar.
    -->
    <div class="max-w-7xl mx-auto p-4 sm:p-8 mt-8">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 border-b pb-2">
            <h1 class="text-3xl font-bold text-gray-800 mb-2 sm:mb-0">Product Category Management</h1>
            <a href="product_list.php" 
               class="flex items-center py-2 px-4 bg-gray-200 text-gray-700 font-medium rounded-xl shadow-sm hover:bg-gray-300 transition duration-150 ease-in-out text-sm">
                &larr; Back to Products
            </a>
        </div>
        
        <!-- Message Alert -->
        <?php if (!empty($message)): ?>
            <div class="bg-<?php echo $message['type'] === 'success' ? 'green' : ($message['type'] === 'error' ? 'red' : 'yellow'); ?>-100 border-l-4 border-<?php echo $message['type'] === 'success' ? 'green' : ($message['type'] === 'error' ? 'red' : 'yellow'); ?>-500 text-<?php echo $message['type'] === 'success' ? 'green' : ($message['type'] === 'error' ? 'red' : 'yellow'); ?>-700 p-4 rounded-md my-4" role="alert">
                <p class="font-bold"><?php echo ucfirst($message['type']); ?>!</p>
                <p><?php echo htmlspecialchars($message['text']); ?></p>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

            <!-- Category Form (Add/Edit) -->
            <div class="lg:col-span-1 bg-white admin-card rounded-xl p-6 h-fit">
                <h2 class="text-xl font-semibold text-gray-800 mb-4 border-b pb-2">
                    <?php echo $editCategoryId ? "Edit Category #{$editCategoryId}" : "Add New Category"; ?>
                </h2>

                <form method="POST" action="category_management.php" class="space-y-4">
                    <?php if ($editCategoryId): ?>
                        <input type="hidden" name="category_id" value="<?php echo htmlspecialchars($editCategoryId); ?>">
                    <?php endif; ?>

                    <div>
                        <label for="category_name" class="block text-sm font-medium text-gray-700">Category Name</label>
                        <input type="text" name="category_name" id="category_name" required
                               value="<?php echo htmlspecialchars($formData['category_name']); ?>"
                               placeholder="e.g., Beverages, Snacks, Apparel"
                               class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm p-3 focus:ring-indigo-500 focus:border-indigo-500 transition">
                        <?php if (isset($errors['category_name'])): ?><p class="text-red-500 text-xs mt-1"><?php echo $errors['category_name']; ?></p><?php endif; ?>
                    </div>

                    <div class="flex gap-3 pt-2">
                        <button type="submit"
                                class="flex-grow justify-center py-3 px-4 border border-transparent rounded-xl shadow-md text-sm font-medium text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition duration-150 ease-in-out">
                            <?php echo $editCategoryId ? "Update Category" : "Add Category"; ?>
                        </button>
                        
                        <?php if ($editCategoryId): ?>
                            <a href="category_management.php" 
                               class="flex-shrink-0 flex items-center justify-center py-3 px-4 border border-gray-300 rounded-xl shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition duration-150 ease-in-out">
                                Cancel
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Category List -->
            <div class="lg:col-span-2 bg-white admin-card rounded-xl p-4 md:p-6">
                <h2 class="text-xl font-semibold text-gray-800 mb-4 border-b pb-2">Existing Categories (<?php echo count($categories); ?>)</h2>

                <div class="overflow-x-auto rounded-lg border border-gray-200">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-1/12">ID</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-8/12">Name</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider w-3/12">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php if (empty($categories)): ?>
                                <tr>
                                    <td colspan="3" class="px-6 py-4 text-center text-gray-500">No categories defined yet.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($categories as $cat): ?>
                                    <tr class="<?php echo ($editCategoryId == $cat['id']) ? 'bg-yellow-50' : ''; ?>">
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?php echo htmlspecialchars($cat['id']); ?></td>
                                        <td class="px-6 py-4 text-sm text-gray-900 font-medium"><?php echo htmlspecialchars($cat['category_name']); ?></td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                            <a href="category_management.php?edit=<?php echo $cat['id']; ?>" class="text-indigo-600 hover:text-indigo-900 mr-4">Edit</a>
                                            <button onclick="confirmDelete(<?php echo $cat['id']; ?>, '<?php echo htmlspecialchars(addslashes($cat['category_name'])); ?>')"
                                                    class="text-red-600 hover:text-red-900">Delete</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- JavaScript for Deletion Confirmation (Note: window.confirm is used here for simplicity, but for production, a custom modal is recommended) -->
    <script>
        function confirmDelete(id, name) {
            // Note: If you want to avoid window.confirm, you would build a custom modal UI.
            const isConfirmed = confirm(`Are you sure you want to permanently delete category "${name}" (ID: ${id})? This will fail if products are linked to it.`);
            
            if (isConfirmed) {
                // Redirect using a GET request for deletion
                window.location.href = `category_management.php?delete=${id}`;
            }
        }
    </script>

</body>
</html>
