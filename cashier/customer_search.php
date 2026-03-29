<?php
/**
 * QuickPOS Cashier - Customer Search (cashier/customer_search.php)
 * Allows cashier to search for clients and create quotes/invoices/laybys
 */

require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.User.php';
require_once '../includes/class.CashManagement.php';

// Start session for messages
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Security Check (Must be logged in as Cashier or Admin)
check_login();
check_role(['cashier', 'admin']);

// Initialize models
$userModel = new User($pdo);
$cashier_id = $_SESSION['user_id'];

// Handle new customer form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_customer') {
    $data = [
        'firstname' => sanitize_input($_POST['firstname']),
        'lastname' => sanitize_input($_POST['lastname']),
        'email' => filter_var($_POST['email'], FILTER_SANITIZE_EMAIL),
        'phone' => isset($_POST['phone']) ? sanitize_input($_POST['phone']) : '',
        'role' => 'client',
        'address' => isset($_POST['address']) ? sanitize_input($_POST['address']) : '',
        'password' => 'password123' // Default password
    ];
    
    // Check if email already exists
    try {
        $checkStmt = $pdo->prepare("SELECT id FROM users WHERE email = :email");
        $checkStmt->execute([':email' => $data['email']]);
        if ($checkStmt->fetch()) {
            $_SESSION['error_message'] = 'Email already exists';
        } else {
            $userId = $userModel->createUser($data);
            if ($userId) {
                $_SESSION['success_message'] = 'Customer added successfully';
            } else {
                $_SESSION['error_message'] = 'Failed to add customer';
            }
        }
    } catch (PDOException $e) {
        error_log("Customer add error: " . $e->getMessage());
        $_SESSION['error_message'] = 'Database error occurred';
    }
    
    // Redirect to clear POST data
    header('Location: customer_search.php');
    exit;
}

// Get current user details for header
$currentUser = $userModel->getUserById($cashier_id);
$userName = htmlspecialchars($currentUser['firstname'] . ' ' . $currentUser['lastname']);

// Search and filter parameters
$search = $_GET['search'] ?? '';
$role = $_GET['role'] ?? 'client'; // Default to clients
$sort = $_GET['sort'] ?? 'lastname';
$order = $_GET['order'] ?? 'asc';

// Build WHERE clause - FIXED search to work correctly
$whereClauses = [];
$params = [];

if ($role !== 'all') {
    $whereClauses[] = "role = :role";
    $params[':role'] = $role;
}

if (!empty($search)) {
    // Search in multiple fields with OR conditions
    $whereClauses[] = "(firstname LIKE :search1 OR lastname LIKE :search2 OR email LIKE :search3 OR phone LIKE :search4)";
    $params[':search1'] = "%$search%";
    $params[':search2'] = "%$search%";
    $params[':search3'] = "%$search%";
    $params[':search4'] = "%$search%";
}

$whereSQL = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";

// Valid sort columns
$validSortColumns = ['id', 'firstname', 'lastname', 'email', 'phone'];
$sort = in_array($sort, $validSortColumns) ? $sort : 'lastname';
$order = strtolower($order) === 'desc' ? 'DESC' : 'ASC';

// Fetch customers
try {
    // Get total count for pagination
    $countSql = "SELECT COUNT(*) as total FROM users $whereSQL";
    $stmt = $pdo->prepare($countSql);
    $stmt->execute($params);
    $totalCount = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

    // Pagination
    $perPage = 15;
    $currentPage = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $totalPages = ceil($totalCount / $perPage);
    $offset = ($currentPage - 1) * $perPage;

    // Fetch users with ordering
    $usersSql = "SELECT id, firstname, lastname, email, phone, role, address 
                 FROM users 
                 $whereSQL 
                 ORDER BY $sort $order 
                 LIMIT :offset, :perPage";

    $stmt = $pdo->prepare($usersSql);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->bindValue(':perPage', $perPage, PDO::PARAM_INT);
    
    // Bind other parameters
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    
    $stmt->execute();
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log("Customer Search Error: " . $e->getMessage());
    $customers = [];
    $totalCount = 0;
    $totalPages = 1;
    $currentPage = 1;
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
    <title>Customer Search | QuickPOS Cashier</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body{background:var(--bg)!important;color:var(--text)!important}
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
        .badge-client {
            background-color: #e0f2fe;
            color: #0369a1;
        }
        .badge-admin {
            background-color: #fef3c7;
            color: #92400e;
        }
        .badge-cashier {
            background-color: #dbeafe;
            color: #1e40af;
        }
        .customer-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }
    </style>
</head>
<body class="min-h-screen">
    <!-- Header -->
    <header class="bg-white shadow-sm border-b border-gray-100 sticky top-0 z-10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center space-x-4 mb-4 sm:mb-0">
                    <a href="index.php" class="text-blue-600 hover:text-blue-800 transition duration-150">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                        </svg>
                    </a>
                    <div>
                        <h1 class="text-xl font-bold text-gray-900">Customer Search</h1>
                        <p class="text-sm text-gray-600">Find clients and manage quotes/invoices</p>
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

        <!-- Page Header with Quick Actions -->
        <div class="mb-8">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-6">
                <div>
                    <h2 class="text-2xl font-light text-gray-900">Client Management</h2>
                    <p class="text-gray-600 mt-1">Search for clients to manage quotes, invoices, or layby agreements</p>
                </div>
                <div class="mt-4 sm:mt-0">
                    <button onclick="openNewCustomerModal()" 
                            class="inline-flex items-center px-4 py-2 bg-green-600 text-white font-medium rounded-md hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                        <i class="fas fa-user-plus mr-2"></i>New Client
                    </button>
                </div>
            </div>

            <!-- Search and Filter Card -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 mb-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">Search & Filter Clients</h3>
                <form method="GET" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label for="search" class="block text-sm font-medium text-gray-700 mb-1">Search</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-search text-gray-400"></i>
                            </div>
                            <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                                   placeholder="Name, email, or phone..."
                                   class="pl-10 w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                        </div>
                    </div>
                    
                    <div>
                        <label for="role" class="block text-sm font-medium text-gray-700 mb-1">User Type</label>
                        <select id="role" name="role" 
                                class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                            <option value="client" <?php echo $role === 'client' ? 'selected' : ''; ?>>Clients Only</option>
                            <option value="all" <?php echo $role === 'all' ? 'selected' : ''; ?>>All Users</option>
                        </select>
                    </div>
                    
                    <div class="flex items-end space-x-2">
                        <button type="submit" 
                                class="w-full px-4 py-2 bg-blue-600 text-white font-medium rounded-md hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                            <i class="fas fa-filter mr-2"></i>Search
                        </button>
                        <a href="customer_search.php" 
                           class="px-4 py-2 bg-gray-200 text-gray-700 font-medium rounded-md hover:bg-gray-300 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500">
                            <i class="fas fa-redo mr-2"></i>Reset
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Customers Table -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                    <h2 class="text-xl font-semibold text-gray-900">
                        <?php echo $role === 'client' ? 'Clients' : 'All Users'; ?> 
                        <span class="text-sm font-normal text-gray-600">(<?php echo $totalCount; ?> found)</span>
                    </h2>
                </div>
            </div>

            <?php if (count($customers) > 0): ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Client</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Contact</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($customers as $customer): 
                                $badgeClass = 'badge-' . ($customer['role'] ?? 'client');
                            ?>
                            <tr class="table-row-hover">
                                <td class="px-6 py-4">
                                    <div class="flex items-center">
                                        <div class="flex-shrink-0 h-10 w-10 bg-blue-100 rounded-full flex items-center justify-center">
                                            <span class="text-blue-600 font-semibold">
                                                <?php 
                                                $firstInitial = !empty($customer['firstname']) ? substr($customer['firstname'], 0, 1) : '?';
                                                $lastInitial = !empty($customer['lastname']) ? substr($customer['lastname'], 0, 1) : '?';
                                                echo strtoupper($firstInitial . $lastInitial); 
                                                ?>
                                            </span>
                                        </div>
                                        <div class="ml-4">
                                            <div class="text-sm font-medium text-gray-900">
                                                <?php 
                                                $fullName = trim($customer['firstname'] . ' ' . $customer['lastname']);
                                                echo !empty($fullName) ? htmlspecialchars($fullName) : 'Unknown User';
                                                ?>
                                            </div>
                                            <div class="text-xs text-gray-500">
                                                ID: <?php echo $customer['id']; ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="text-sm text-gray-900"><?php echo htmlspecialchars($customer['email'] ?? 'No email'); ?></div>
                                    <?php if (!empty($customer['phone'])): ?>
                                    <div class="text-sm text-gray-500"><?php echo htmlspecialchars($customer['phone']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="badge <?php echo $badgeClass; ?>">
                                        <?php echo ucfirst(htmlspecialchars($customer['role'] ?? 'client')); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <a href="customer_profile.php?id=<?php echo $customer['id']; ?>" 
                                       class="text-blue-600 hover:text-blue-900 px-4 py-2 border border-blue-200 rounded-md hover:bg-blue-50 transition duration-150">
                                        <i class="fas fa-user-circle mr-2"></i>View Profile
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                <div class="px-6 py-4 border-t border-gray-200">
                    <div class="flex items-center justify-between">
                        <div class="text-sm text-gray-700">
                            Showing <?php echo min($perPage, count($customers)); ?> of <?php echo $totalCount; ?> 
                            <?php echo $role === 'client' ? 'clients' : 'users'; ?>
                        </div>
                        <div class="flex space-x-2">
                            <!-- Previous Button -->
                            <?php if ($currentPage > 1): ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $currentPage - 1])); ?>" 
                               class="relative inline-flex items-center px-3 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                                <i class="fas fa-chevron-left mr-1"></i>Previous
                            </a>
                            <?php endif; ?>
                            
                            <!-- Page Numbers -->
                            <?php 
                            $startPage = max(1, $currentPage - 2);
                            $endPage = min($totalPages, $currentPage + 2);
                            
                            for ($page = $startPage; $page <= $endPage; $page++): 
                            ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page])); ?>" 
                               class="relative inline-flex items-center px-3 py-2 border text-sm font-medium rounded-md <?php echo $page == $currentPage ? 'bg-blue-600 text-white border-blue-600' : 'border-gray-300 text-gray-700 bg-white hover:bg-gray-50'; ?>">
                                <?php echo $page; ?>
                            </a>
                            <?php endfor; ?>
                            
                            <!-- Next Button -->
                            <?php if ($currentPage < $totalPages): ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $currentPage + 1])); ?>" 
                               class="relative inline-flex items-center px-3 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                                Next<i class="fas fa-chevron-right ml-1"></i>
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

            <?php else: ?>
            <div class="text-center py-12">
                <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                </svg>
                <h3 class="mt-2 text-sm font-medium text-gray-900">No <?php echo $role === 'client' ? 'clients' : 'users'; ?> found</h3>
                <p class="mt-1 text-sm text-gray-500">
                    <?php if (!empty($search)): ?>
                        No results found for "<?php echo htmlspecialchars($search); ?>".
                    <?php else: ?>
                        Get started by adding your first client.
                    <?php endif; ?>
                </p>
                <div class="mt-6">
                    <button onclick="openNewCustomerModal()" 
                            class="inline-flex items-center px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-md hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                        <i class="fas fa-user-plus mr-2"></i>Add New Client
                    </button>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Footer -->
    <footer class="mt-12 py-4 border-t border-gray-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center text-sm text-gray-500">
            &copy; <?php echo date('Y'); ?> QuickPOS - Cashier Panel. All rights reserved.
        </div>
    </footer>

    <!-- New Customer Modal -->
    <div id="newCustomerModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md">
            <div class="p-6">
                <div class="flex justify-between items-center pb-4 border-b">
                    <h3 class="text-lg font-semibold text-gray-900">Add New Client</h3>
                    <button onclick="closeModal('newCustomerModal')" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                
                <form method="POST" action="customer_search.php" class="mt-4">
                    <input type="hidden" name="action" value="add_customer">
                    
                    <div class="space-y-4">
                        <div>
                            <label for="firstname" class="block text-sm font-medium text-gray-700 mb-1">First Name *</label>
                            <input type="text" id="firstname" name="firstname" required 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
                                   placeholder="John">
                        </div>
                        
                        <div>
                            <label for="lastname" class="block text-sm font-medium text-gray-700 mb-1">Last Name *</label>
                            <input type="text" id="lastname" name="lastname" required 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
                                   placeholder="Doe">
                        </div>
                        
                        <div>
                            <label for="email" class="block text-sm font-medium text-gray-700 mb-1">Email *</label>
                            <input type="email" id="email" name="email" required 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
                                   placeholder="john@example.com">
                        </div>
                        
                        <div>
                            <label for="phone" class="block text-sm font-medium text-gray-700 mb-1">Phone</label>
                            <input type="tel" id="phone" name="phone" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
                                   placeholder="+1 234 567 8900">
                        </div>
                    </div>
                    
                    <div class="mt-6 flex justify-end space-x-3">
                        <button type="button" onclick="closeModal('newCustomerModal')" 
                                class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-md">
                            Cancel
                        </button>
                        <button type="submit" 
                                class="px-4 py-2 text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 rounded-md">
                            Add Client
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Modal functions
        function openNewCustomerModal() {
            document.getElementById('newCustomerModal').classList.remove('hidden');
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('fixed')) {
                event.target.classList.add('hidden');
            }
        }

        // Auto-focus search on page load
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('search');
            if (searchInput && !searchInput.value) {
                searchInput.focus();
            }
        });
    </script>
</body>
</html>
