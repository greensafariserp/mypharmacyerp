<?php
/**
 * QuickPOS Admin Add New User Page (admin/add_user.php)
 * Allows administrators to create new users (Admin, Cashier, Client).
 */

// 1. Core Includes
require_once '../includes/db_connect.php'; 
require_once '../includes/functions.php';
require_once '../includes/class.User.php';

// 2. Security Check
// Ensure only logged-in users with the 'admin' role can access this page
// TEMPORARILY DISABLED: Re-enable these lines after creating a test user!
check_login();
check_role(['admin']);

// Access the global PDO connection object
global $pdo;

$error_message = '';
$success_message = '';
$input = []; // To retain form data on error

// Initialize User Model
$userModel = new User($pdo);

// 3. Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sanitize and collect input data
    $input = [
        'firstname' => sanitize_input($_POST['firstname'] ?? ''),
        'lastname'  => sanitize_input($_POST['lastname'] ?? ''),
        'email'     => sanitize_input($_POST['email'] ?? ''),
        // Password is not sanitized to preserve characters, only trimmed in class.User.php
        'password'  => trim($_POST['password'] ?? ''), 
        'phone'     => sanitize_input($_POST['phone'] ?? ''),
        'role'      => sanitize_input($_POST['role'] ?? ''),
        'address'   => sanitize_input($_POST['address'] ?? ''),
    ];

    // Basic Validation
    if (empty($input['firstname']) || empty($input['lastname']) || empty($input['email']) || empty($input['password']) || empty($input['role'])) {
        $error_message = 'Please fill in all required fields (First Name, Last Name, Email, Password, Role).';
    } elseif (!filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
        $error_message = 'Invalid email format.';
    } elseif (strlen($input['password']) < 6) {
        $error_message = 'Password must be at least 6 characters long.';
    } else {
        // Attempt to create user
        $new_user_id = $userModel->createUser($input);

        if ($new_user_id) {
            $success_message = "User '{$input['email']}' created successfully with ID #{$new_user_id}.";
            // Clear input array on successful creation
            $input = []; 
        } else {
            // A common failure is a duplicate email address (due to unique index)
            $error_message = 'Failed to create user. This email may already be in use.';
        }
    }
}

// Allowed user roles for the dropdown
$allowed_roles = [
    'admin'   => 'Administrator',
    'cashier' => 'Cashier/POS',
    'client'  => 'Client/Customer'
];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add New User | QuickPOS Admin</title>
    <!-- Load Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f7f7f7; }
        .admin-card { box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05); }
    </style>
</head>
<body class="min-h-screen p-4 sm:p-8">

    <div class="max-w-4xl mx-auto">
        <h1 class="text-3xl font-bold text-gray-800 mb-6 border-b pb-2">Create New User</h1>
        
        <!-- Navigation/Back Link (Mock) -->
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

        <!-- Add User Form -->
        <div class="bg-white admin-card rounded-xl p-6 md:p-10 mt-6">
            <form method="POST" action="add_user.php" class="space-y-6">
                
                <!-- Role Selection -->
                <div>
                    <label for="role" class="block text-sm font-medium text-gray-700">User Role <span class="text-red-500">*</span></label>
                    <select id="role" name="role" required 
                            class="mt-1 block w-full py-2 px-3 border border-gray-300 bg-white rounded-lg shadow-sm focus:outline-none focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                        <option value="">-- Select Role --</option>
                        <?php foreach ($allowed_roles as $value => $label): ?>
                            <option value="<?php echo $value; ?>" <?php echo (isset($input['role']) && $input['role'] === $value) ? 'selected' : ''; ?>>
                                <?php echo $label; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Personal Details Row -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                    <!-- First Name -->
                    <div>
                        <label for="firstname" class="block text-sm font-medium text-gray-700">First Name <span class="text-red-500">*</span></label>
                        <input type="text" id="firstname" name="firstname" required value="<?php echo htmlspecialchars($input['firstname'] ?? ''); ?>"
                               class="mt-1 block w-full py-2 px-3 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                    </div>
                    <!-- Last Name -->
                    <div>
                        <label for="lastname" class="block text-sm font-medium text-gray-700">Last Name <span class="text-red-500">*</span></label>
                        <input type="text" id="lastname" name="lastname" required value="<?php echo htmlspecialchars($input['lastname'] ?? ''); ?>"
                               class="mt-1 block w-full py-2 px-3 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                    </div>
                </div>

                <!-- Contact Row -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                    <!-- Email -->
                    <div>
                        <label for="email" class="block text-sm font-medium text-gray-700">Email Address <span class="text-red-500">*</span></label>
                        <input type="email" id="email" name="email" required value="<?php echo htmlspecialchars($input['email'] ?? ''); ?>"
                               class="mt-1 block w-full py-2 px-3 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                    </div>
                    <!-- Phone -->
                    <div>
                        <label for="phone" class="block text-sm font-medium text-gray-700">Phone Number</label>
                        <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($input['phone'] ?? ''); ?>"
                               class="mt-1 block w-full py-2 px-3 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                    </div>
                </div>

                <!-- Security & Address -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                    <!-- Password -->
                    <div>
                        <label for="password" class="block text-sm font-medium text-gray-700">Password <span class="text-red-500">*</span></label>
                        <input type="password" id="password" name="password" required 
                               class="mt-1 block w-full py-2 px-3 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                        <p class="mt-1 text-xs text-gray-500">Must be at least 6 characters.</p>
                    </div>
                    <!-- Address -->
                    <div>
                        <label for="address" class="block text-sm font-medium text-gray-700">Address</label>
                        <input type="text" id="address" name="address" value="<?php echo htmlspecialchars($input['address'] ?? ''); ?>"
                               class="mt-1 block w-full py-2 px-3 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                    </div>
                </div>

                <!-- Submit Button -->
                <div class="pt-5">
                    <button type="submit"
                            class="w-full flex justify-center py-3 px-4 border border-transparent rounded-xl shadow-sm text-base font-medium text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition duration-150 ease-in-out">
                        Add User
                    </button>
                </div>
            </form>
        </div>
    </div>

</body>
</html>
