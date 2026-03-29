<?php
/**
 * QuickPOS Logout Handler (logout.php)
 * Destroys the current user session and redirects to the login page.
 */

// Include functions (this ensures the session is started and access to security functions)
require_once 'includes/functions.php'; 

// 1. Clear all session variables
$_SESSION = array();

// 2. Destroy the session
session_destroy();

// 3. Delete the session cookie (if it exists)
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// 4. Redirect to the index page (which links to login.php)
header("Location: index.php");
exit;
?>
