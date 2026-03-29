<?php
// login_fixed.php - Guaranteed working login
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'includes/db_connect.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    
    // Direct database query
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    
    if ($user && password_verify($password, $user['password'])) {
        // Clear any existing session
        session_unset();
        
        // Set session variables
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['user_name'] = $user['firstname'];
        
        // Force session to write and close
        session_write_close();
        
        // Debug - show session was set
        echo "<div style='background:green; color:white; padding:20px; margin:20px;'>";
        echo "✅ SESSION SET!<br>";
        echo "Session ID: " . session_id() . "<br>";
        echo "User ID: " . $_SESSION['user_id'] . "<br>";
        echo "Role: " . $_SESSION['user_role'] . "<br>";
        echo "Name: " . $_SESSION['user_name'] . "<br>";
        echo "Redirecting in 2 seconds...";
        echo "</div>";
        
        // Meta refresh as backup
        echo "<meta http-equiv='refresh' content='2;url=admin/index.php?test=''>";
        exit;
    } else {
        $error = 'Invalid login';
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Fixed Login</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
    <div class="max-w-md mx-auto mt-20 bg-white p-8 rounded shadow">
        <h1 class="text-2xl font-bold mb-6">Fixed Login Test</h1>
        
        <?php if ($error): ?>
            <div class="bg-red-100 text-red-700 p-3 rounded mb-4"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <form method="post">
            <div class="mb-4">
                <label class="block text-gray-700 mb-2">Email</label>
                <input type="email" name="email" value="admin0@quickpos.com" 
                       class="w-full p-2 border rounded">
            </div>
            <div class="mb-4">
                <label class="block text-gray-700 mb-2">Password</label>
                <input type="password" name="password" value="@Pass2810" 
                       class="w-full p-2 border rounded">
            </div>
            <button type="submit" class="w-full bg-blue-600 text-white p-2 rounded hover:bg-blue-700">
                Login
            </button>
        </form>
        
        <div class="mt-4 text-sm text-gray-600">
            <p>Session ID: <?php echo session_id(); ?></p>
            <p><a href="check_session.php" class="text-blue-600">Check Session</a></p>
        </div>
    </div>
</body>
</html>