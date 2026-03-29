<?php
/**
 * QuickPOS Admin Edit User Page (admin/edit_user.php)
 * Allows administrators to edit existing user details, including an optional password change, 
 * and provides options to disable or permanently delete the user.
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

$error_message = '';
$success_message = '';
$user = []; 
$userModel = new User($pdo);
$userId = (int)($_GET['id'] ?? 0); // Get user ID from URL

// Allowed user roles for the dropdown
$allowed_roles = [
    'admin'   => 'Administrator',
    'cashier' => 'Cashier/POS',
    'client'  => 'Client/Customer'
];

// --- 3. Handle Actions (Delete/Disable/Update) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'update';

    if ($userId > 0) {
        // --- Handle Delete Action ---
        if ($action === 'delete') {
            // Prevent deleting the currently logged-in user
            if ((int)$_SESSION['user_id'] === $userId) {
                $error_message = 'You cannot delete your own active account.';
            } elseif ($userModel->deleteUser($userId)) {
                // Successful deletion
                $_SESSION['success_message'] = "User ID #{$userId} has been permanently deleted.";
                header('Location: index.php'); // Redirect to dashboard or user list
                exit;
            } else {
                $error_message = 'Failed to delete user.';
            }

        // --- Handle Disable Action ---
        } elseif ($action === 'disable') {
            // Prevent disabling the currently logged-in user
            if ((int)$_SESSION['user_id'] === $userId) {
                $error_message = 'You cannot disable your own active account.';
            } elseif ($userModel->disableUser($userId)) {
                // Successful disabling
                $_SESSION['success_message'] = "Access for User ID #{$userId} has been disabled (Role set to 'disabled').";
                header('Location: index.php'); // Redirect to dashboard or user list
                exit;
            } else {
                $error_message = 'Failed to disable user access.';
            }

        // --- Handle Update Action (Default) ---
        } elseif ($action === 'update') {
            $updateData = [
                'firstname' => sanitize_input($_POST['firstname'] ?? ''),
                'lastname'  => sanitize_input($_POST['lastname'] ?? ''),
                'email'     => sanitize_input($_POST['email'] ?? ''),
                'phone'     => sanitize_input($_POST['phone'] ?? ''),
                'role'      => sanitize_input($_POST['role'] ?? ''),
                'address'   => sanitize_input($_POST['address'] ?? ''),
            ];
            $newPassword = trim($_POST['password'] ?? '');

            // Basic Validation
            if (empty($updateData['firstname']) || empty($updateData['lastname']) || empty($updateData['email']) || empty($updateData['role'])) {
                $error_message = 'Please fill in all required fields.';
            } elseif (!filter_var($updateData['email'], FILTER_VALIDATE_EMAIL)) {
                $error_message = 'Invalid email format.';
            } elseif (!empty($newPassword) && strlen($newPassword) < 6) {
                $error_message = 'New password must be at least 6 characters long.';
            } else {
                // Attempt to update user
                if ($userModel->updateUser($userId, $updateData, $newPassword)) {
                    $success_message = "User '{$updateData['email']}' updated successfully.";
                } else {
                    $error_message = 'Failed to update user. Email may already be in use or no changes were submitted.';
                }
            }
        }
    } else {
        $error_message = 'Invalid user ID for action.';
    }
}

// --- 4. Initial Fetch and Validation (or Re-fetch after update) ---
if ($userId <= 0) {
    $error_message = 'Invalid user ID provided.';
} else {
    $user = $userModel->getUserById($userId);
    if (!$user) {
        $error_message = "User with ID #{$userId} not found.";
    }
}

// If there was an update error, merge POST data back into $user for sticky form
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $user && ($error_message || $success_message)) {
    if (isset($updateData)) {
        $user = array_merge($user, $updateData);
    }
}

// Get messages from session (e.g., after redirect from delete/disable)
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit User #<?php echo $userId; ?> | QuickPOS Admin</title>
    <!-- Load Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f7f7f7; }
        .admin-card { box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05); }
    </style>
</head>
<body class="min-h-screen p-4 sm:p-8">

    <div class="max-w-4xl mx-auto">
        <h1 class="text-3xl font-bold text-gray-800 mb-6 border-b pb-2">
            Edit User: <?php echo htmlspecialchars($user['firstname'] ?? 'N/A') . ' ' . htmlspecialchars($user['lastname'] ?? 'N/A'); ?> (#<?php echo $userId; ?>)
        </h1>
        
        <!-- Navigation/Back Link -->
        <!-- NOTE: We assume 'user_list.php' will be the back page -->
        <a href="index.php" class="text-indigo-600 hover:text-indigo-800 mb-6 inline-flex items-center text-sm font-medium">
            <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
            Back to Dashboard
        </a>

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

        <?php if (!$user): ?>
            <div class="bg-yellow-100 border-l-4 border-yellow-500 text-yellow-700 p-4 rounded-md my-4" role="alert">
                <p class="font-bold">Cannot Load User</p>
                <p>The system could not retrieve the user data for editing.</p>
            </div>
        <?php else: ?>
            <!-- Current Status -->
            <div class="bg-blue-50 border border-blue-200 text-blue-800 p-3 rounded-lg mb-6">
                Current Role: <span class="font-semibold uppercase"><?php echo htmlspecialchars($user['role']); ?></span> 
                <?php if ($user['role'] === 'disabled'): ?>
                    <span class="text-red-600">(Access Denied)</span>
                <?php endif; ?>
            </div>

            <!-- ACTION BUTTONS ROW (Delete and Disable) -->
            <div class="flex flex-wrap gap-4 mb-8 justify-end">
                
                <!-- Disable Button -->
                <?php if ($user['role'] !== 'disabled'): ?>
                    <form method="POST" action="edit_user.php?id=<?php echo $userId; ?>" onsubmit="return confirm('Are you sure you want to DISABLE access for this user? They will not be able to log in.')">
                        <input type="hidden" name="action" value="disable">
                        <button type="submit"
                                class="w-full sm:w-auto py-2 px-4 rounded-xl shadow-sm text-sm font-medium text-gray-700 bg-yellow-400 hover:bg-yellow-500 transition duration-150 ease-in-out">
                            Disable Access
                        </button>
                    </form>
                <?php endif; ?>

                <!-- Delete Button -->
                <form method="POST" action="edit_user.php?id=<?php echo $userId; ?>" onsubmit="return confirm('WARNING: Are you absolutely sure you want to PERMANENTLY DELETE this user? This cannot be undone.')">
                    <input type="hidden" name="action" value="delete">
                    <button type="submit"
                            class="w-full sm:w-auto py-2 px-4 border border-transparent rounded-xl shadow-sm text-sm font-medium text-white bg-red-600 hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 transition duration-150 ease-in-out">
                        Delete User
                    </button>
                </form>
            </div>

            <!-- Edit User Form -->
            <div class="bg-white admin-card rounded-xl p-6 md:p-10 mt-6">
                <form method="POST" action="edit_user.php?id=<?php echo $userId; ?>" class="space-y-6">
                    <input type="hidden" name="action" value="update">
                    
                    <!-- Role Selection -->
                    <div>
                        <label for="role" class="block text-sm font-medium text-gray-700">User Role <span class="text-red-500">*</span></label>
                        <select id="role" name="role" required 
                                class="mt-1 block w-full py-2 px-3 border border-gray-300 bg-white rounded-lg shadow-sm focus:outline-none focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                            <option value="">-- Select Role --</option>
                            <?php foreach ($allowed_roles as $value => $label): ?>
                                <option value="<?php echo $value; ?>" <?php echo ($user['role'] === $value) ? 'selected' : ''; ?>>
                                    <?php echo $label; ?>
                                </option>
                            <?php endforeach; ?>
                            <?php if ($user['role'] === 'disabled'): ?>
                                <!-- If user is disabled, keep the option visible so admin can re-enable -->
                                <option value="disabled" selected>DISABLED ACCESS (Select a role above to re-enable)</option>
                            <?php endif; ?>
                        </select>
                    </div>

                    <!-- Personal Details Row -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                        <!-- First Name -->
                        <div>
                            <label for="firstname" class="block text-sm font-medium text-gray-700">First Name <span class="text-red-500">*</span></label>
                            <input type="text" id="firstname" name="firstname" required value="<?php echo htmlspecialchars($user['firstname'] ?? ''); ?>"
                                   class="mt-1 block w-full py-2 px-3 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                        </div>
                        <!-- Last Name -->
                        <div>
                            <label for="lastname" class="block text-sm font-medium text-gray-700">Last Name <span class="text-red-500">*</span></label>
                            <input type="text" id="lastname" name="lastname" required value="<?php echo htmlspecialchars($user['lastname'] ?? ''); ?>"
                                   class="mt-1 block w-full py-2 px-3 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                        </div>
                    </div>

                    <!-- Contact Row -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                        <!-- Email -->
                        <div>
                            <label for="email" class="block text-sm font-medium text-gray-700">Email Address <span class="text-red-500">*</span></label>
                            <input type="email" id="email" name="email" required value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>"
                                   class="mt-1 block w-full py-2 px-3 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                        </div>
                        <!-- Phone -->
                        <div>
                            <label for="phone" class="block text-sm font-medium text-gray-700">Phone Number</label>
                            <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>"
                                   class="mt-1 block w-full py-2 px-3 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                        </div>
                    </div>

                    <!-- Security & Address -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                        <!-- Password -->
                        <div>
                            <label for="password" class="block text-sm font-medium text-gray-700">New Password</label>
                            <input type="password" id="password" name="password" placeholder="Leave blank to keep current password"
                                   class="mt-1 block w-full py-2 px-3 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                            <p class="mt-1 text-xs text-gray-500">Only fill this if you want to change the password.</p>
                        </div>
                        <!-- Address -->
                        <div>
                            <label for="address" class="block text-sm font-medium text-gray-700">Address</label>
                            <input type="text" id="address" name="address" value="<?php echo htmlspecialchars($user['address'] ?? ''); ?>"
                                   class="mt-1 block w-full py-2 px-3 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <div class="pt-5">
                        <button type="submit"
                                class="w-full flex justify-center py-3 px-4 border border-transparent rounded-xl shadow-sm text-base font-medium text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition duration-150 ease-in-out">
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>

</body>
</html>
