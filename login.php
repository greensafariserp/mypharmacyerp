<?php
/**
 * QuickPOS Login Page (login.php) - FIXED VERSION
 * Handles user authentication for all roles (Admin, Cashier, Client).
 */

// ====== FIX 1: Start output buffering at the VERY TOP ======
ob_start();

// ====== FIX 2: Error reporting for debugging ======
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ====== FIX 3: Core Includes ======
require_once 'includes/db_connect.php'; 
require_once 'includes/functions.php';
require_once 'includes/class.User.php';

// Access the global PDO connection object
global $pdo;

$error_message = '';
$success = false;
$shop_name = 'QuickPOS'; // Default fallback shop name

// Fetch configuration details (Shop Name)
try {
    // FIX: Use lowercase 'configuration'
    $config_stmt = $pdo->query("SELECT shop_name FROM configuration WHERE id = 1");
    $config = $config_stmt->fetch(PDO::FETCH_ASSOC);
    if ($config) {
        $shop_name = htmlspecialchars($config['shop_name']);
    }
} catch (Exception $e) {
    error_log("Failed to load Configuration data: " . $e->getMessage());
    // Use the default fallback shop name
}

// ====== FIX 4: Handle Login Submission ======
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = isset($_POST['email']) ? sanitize_input($_POST['email']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';

    if (empty($email) || empty($password)) {
        $error_message = 'Please enter both email and password.';
    } else {
        try {
            $userModel = new User($pdo);
            $authenticatedUser = $userModel->authenticate($email, $password);

            if ($authenticatedUser) {
                // ====== FIX 5: Proper session handling ======
                // Clear any existing session data
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_unset();
                } else {
                    session_start();
                }
                
                // Set session variables
                $_SESSION['user_id'] = $authenticatedUser['id'];
                $_SESSION['user_role'] = $authenticatedUser['role'];
                $_SESSION['user_name'] = $authenticatedUser['firstname'];
                
                // ====== FIX 6: Force session write ======
                session_write_close();

                // Update the last_login timestamp (if column exists)
                try {
                    $update_sql = "UPDATE users SET last_login = NOW() WHERE id = :id";
                    $stmt = $pdo->prepare($update_sql);
                    $stmt->execute(['id' => $authenticatedUser['id']]);
                } catch (Exception $e) {
                    // Column might not exist - ignore
                }

                // ====== FIX 7: Clean output buffer before redirect ======
                ob_clean();
                
                // Redirect based on role
                switch ($_SESSION['user_role']) {
                    case 'admin':
                        header('Location: admin/index.php');
                        break;
                    case 'cashier':
                        header('Location: cashier/index.php');
                        break;
                    case 'client':
                        header('Location: client/profile.php');
                        break;
                    default:
                        header('Location: index.php'); 
                        break;
                }
                exit;

            } else {
                $error_message = 'Invalid email or password.';
            }
        } catch (Exception $e) {
            // Log error but show generic message
            $error_message = 'An unexpected error occurred. Please try again.';
            error_log("Login Exception: " . $e->getMessage());
        }
    }
}

// ====== FIX 8: Store posted email for form ======
$posted_email = isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
<script src="assets/js/theme.js"></script>
<link rel="stylesheet" href="assets/css/themes.css">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuickPOS Login</title>
    <!-- Load Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* Custom styles for a better look and feel */
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f0f4f8;
        }
        .login-card {
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 5px 10px -5px rgba(0, 0, 0, 0.04);
        }
        
        /* FIX: Ensure button text is always visible */
        .login-btn {
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            color: white !important;
            font-weight: 600 !important;
            text-shadow: 0 1px 1px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }
        
        .login-btn:hover {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
        }
        
        .login-btn:active {
            transform: translateY(0);
        }
        
        /* Ensure inputs have proper contrast */
        input {
            background-color: white !important;
            color: #1f2937 !important;
        }
        
        input::placeholder {
            color: #9ca3af !important;
        }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4">

    <div class="login-card w-full max-w-md bg-white rounded-xl overflow-hidden shadow-lg p-8 transition-all duration-300 hover:shadow-2xl">
        
        <!-- Logo/Header -->
        <div class="text-center mb-8">
            <svg class="w-12 h-12 text-blue-600 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path>
            </svg>
            <h1 class="text-3xl font-extrabold text-gray-900">QuickPOS Login</h1>
            <p class="mt-2 text-sm text-gray-500">Access your branch interface</p>
        </div>

        <!-- Error Message Display -->
        <?php if ($error_message): ?>
            <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded-lg" role="alert">
                <p class="font-bold">Login Failed</p>
                <p><?php echo htmlspecialchars($error_message); ?></p>
            </div>
        <?php endif; ?>

        <!-- Login Form -->
        <form method="POST" action="login.php" class="space-y-6">
            
            <!-- Email Input -->
            <div>
                <label for="email" class="block text-sm font-medium text-gray-700">Email Address</label>
                <div class="mt-1">
                    <input id="email" name="email" type="email" required autocomplete="email" 
                           placeholder="e.g., admin0@quickpos.com"
                           value="<?php echo $posted_email; ?>"
                           class="appearance-none block w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm placeholder-gray-400 focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm transition duration-150 ease-in-out">
                </div>
            </div>

            <!-- Password Input -->
            <div>
                <label for="password" class="block text-sm font-medium text-gray-700">Password</label>
                <div class="mt-1">
                    <input id="password" name="password" type="password" required autocomplete="current-password" 
                           placeholder="Enter your password"
                           class="appearance-none block w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm placeholder-gray-400 focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm transition duration-150 ease-in-out">
                </div>
            </div>

            <!-- Submit Button - FIXED for better visibility -->
            <div>
                <button type="submit"
                        class="login-btn w-full flex justify-center py-3 px-4 border border-transparent rounded-lg shadow-sm text-sm font-medium focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition duration-150 ease-in-out">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"></path>
                    </svg>
                    Sign In
                </button>
            </div>
        </form>

        <!-- Footer Note -->
        <div class="mt-6 text-center">
            <p class="text-xs text-gray-400">&copy; <?php echo date('Y'); ?> QuickPOS - <?php echo $shop_name; ?></p>
        </div>
    </div>

</body>
</html>
<?php
// ====== FIX 9: End output buffering ======
ob_end_flush();
?>