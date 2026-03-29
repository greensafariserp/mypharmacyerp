<?php
/**
 * QuickPOS Admin User List Page (admin/user_list.php)
 * Displays a list of all users and provides management links.
 */

// 1. Core Includes (Session starts in functions.php)
require_once '../includes/db_connect.php'; 
require_once '../includes/functions.php'; 
require_once '../includes/class.User.php';

// 2. Security Check
check_login();
check_role(['admin']);

// Access the global PDO connection object
global $pdo;

$userModel = new User($pdo);
$users = $userModel->getAllUsers();
$error_message = '';

// Check for success messages passed via session (e.g., after an add/edit/delete operation)
$success_message = $_SESSION['success_message'] ?? '';
unset($_SESSION['success_message']); // Clear the message after display

// Check if there was a problem fetching users
if (empty($users) && count($users) === 0) {
    // Note: If count is 0, it means no users exist, which isn't necessarily an error, but we'll check the error log later
    $error_message = 'No users found in the system, or a database connection error occurred.';
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management | QuickPOS Admin</title>
    <!-- Load Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* Removed body padding here, now handled by the wrapper */
        body { font-family: 'Inter', sans-serif; background-color: #f7f7f7; }
        .admin-card { box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05); }
        .table-container { overflow-x: auto; }
        .role-admin { background-color: #eef2ff; color: #4338ca; border: 1px solid #c7d2fe; }
        .role-cashier { background-color: #f0fdf4; color: #15803d; border: 1px solid #dcfce7; }
        .role-client { background-color: #f5f5f4; color: #44403c; border: 1px solid #e7e5e4; }
        .role-disabled { background-color: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
    </style>
</head>
<body class="min-h-screen">
    
<?php include 'admin_nav.php'; // Include Admin Navigation ?>

    <!-- 
        Main content wrapper now has:
        1. p-4 sm:p-8: Handles side and bottom padding.
        2. mt-8: Pushes the content down below the fixed/sticky navigation bar.
    -->
    <div class="max-w-6xl mx-auto p-4 sm:p-8 mt-8">
        <div class="flex justify-between items-center mb-6 border-b pb-2">
            <h1 class="text-3xl font-bold text-gray-800">User Management</h1>
            <a href="add_user.php" 
               class="flex items-center py-2 px-4 bg-indigo-600 text-white font-medium rounded-xl shadow-md hover:bg-indigo-700 transition duration-150 ease-in-out text-sm">
                <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                Add New User
            </a>
        </div>
        
        <!-- Messages -->
        <?php if ($success_message): ?>
            <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 rounded-md my-4" role="alert">
                <p class="font-bold">Success!</p>
                <p><?php echo htmlspecialchars($success_message); ?></p>
            </div>
        <?php endif; ?>

        <?php if ($error_message): ?>
            <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 rounded-md my-4" role="alert">
                <p class="font-bold">Error!</p>
                <p><?php echo htmlspecialchars($error_message); ?></p>
            </div>
        <?php endif; ?>

        <!-- Search and Filter Controls -->
        <div class="flex flex-col sm:flex-row gap-4 mb-6">
            <!-- Search Input -->
            <div class="relative flex-1">
                <input type="text" id="userSearch" onkeyup="filterTable()" placeholder="Search users by name, email, or ID..."
                       class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                <!-- Search Icon -->
                <svg class="absolute left-3 top-1/2 transform -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
            </div>

            <!-- Role Filter Dropdown -->
            <div class="sm:w-1/4">
                <select id="roleFilter" onchange="filterTable()"
                        class="w-full py-2 px-3 border border-gray-300 bg-white rounded-lg shadow-sm focus:outline-none focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                    <option value="all">View: All Users</option>
                    <option value="staff">View: Staff (Admin & Cashier)</option>
                    <option value="client">View: Clients Only</option>
                    <option value="disabled">View: Disabled Accounts</option>
                </select>
            </div>
        </div>
        
        <!-- User Table -->
        <div class="bg-white admin-card rounded-xl p-4 md:p-6 mt-6 table-container">
            <?php if (!empty($users)): ?>
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ID</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Name</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Email</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Role</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Phone</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200" id="userTableBody">
                        <?php foreach ($users as $user): ?>
                            <tr data-role="<?php echo htmlspecialchars($user['role']); ?>">
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                    <?php echo htmlspecialchars($user['id']); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                    <?php echo htmlspecialchars($user['firstname'] . ' ' . $user['lastname']); ?>
                                
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <?php echo htmlspecialchars($user['email']); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full uppercase <?php echo 'role-' . htmlspecialchars($user['role']); ?>">
                                        <?php echo htmlspecialchars($user['role']); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <?php echo htmlspecialchars($user['phone'] ?? 'N/A'); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                    <a href="edit_user.php?id=<?php echo $user['id']; ?>" class="text-indigo-600 hover:text-indigo-900 transition duration-150 ease-in-out">
                                        Edit
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-gray-500 p-4 text-center">There are no user accounts to display. Use the "Add New User" button to get started.</p>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        /**
         * Client-side filtering function to handle both search and role selection.
         */
        function filterTable() {
            // Get filter values and normalize search text
            const searchInput = document.getElementById('userSearch');
            const filterInput = document.getElementById('roleFilter');
            const tableBody = document.getElementById('userTableBody');

            if (!tableBody) return; // Exit if table body isn't rendered (e.g., no users)

            const searchText = searchInput.value.toLowerCase();
            const filterRole = filterInput.value;
            
            const rows = tableBody.getElementsByTagName('tr');

            for (let i = 0; i < rows.length; i++) {
                const row = rows[i];
                const rowData = row.textContent.toLowerCase();
                const userRole = row.getAttribute('data-role');
                
                let showRow = true;

                // 1. Search Filter Check
                if (searchText && rowData.indexOf(searchText) === -1) {
                    showRow = false;
                }

                // 2. Role Filter Check
                if (showRow) { // Only check role if it passed the search check
                    if (filterRole === 'staff') {
                        // Show admin or cashier roles
                        if (userRole !== 'admin' && userRole !== 'cashier') {
                            showRow = false;
                        }
                    } else if (filterRole === 'client') {
                        // Show only client roles
                        if (userRole !== 'client') {
                            showRow = false;
                        }
                    } else if (filterRole === 'disabled') {
                        // Show only disabled roles
                         if (userRole !== 'disabled') {
                            showRow = false;
                        }
                    } 
                    // 'all' filter (default) means showRow remains true
                }

                // Apply visibility
                row.style.display = showRow ? '' : 'none';
            }
        }
    </script>

</body>
</html>
