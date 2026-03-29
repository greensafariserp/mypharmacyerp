<?php
/**
 * QuickPOS Database Connection File (db_connect.php)
 * Auto-detects localhost (XAMPP) vs production (InfinityFree).
 * Uses PDO for secure database interactions.
 */

// ── Environment Detection ─────────────────────────────────────────────────────
// Detect if running on localhost / XAMPP using safer methods
$isLocalhost = false;

// Check HTTP host (most reliable for web environments)
if (isset($_SERVER['HTTP_HOST'])) {
    $host = $_SERVER['HTTP_HOST'];
    $isLocalhost = ($host === 'localhost' || $host === '127.0.0.1' || strpos($host, 'localhost:') === 0);
}

// Additional check for server name if needed
if (!$isLocalhost && isset($_SERVER['SERVER_NAME'])) {
    $serverName = $_SERVER['SERVER_NAME'];
    $isLocalhost = ($serverName === 'localhost' || $serverName === '127.0.0.1');
}

// REMOVED: Problematic file_exists checks that cause open_basedir warnings
// REMOVED: php_uname('n') check which can also be problematic

if ($isLocalhost) {
    // ── LOCALHOST / XAMPP CREDENTIALS ────────────────────────────────────────
    define('DB_HOST', 'localhost');
    define('DB_NAME', 'quickpos');
    define('DB_USER', 'root');
    define('DB_PASS', '');
    define('DB_ENV',  'local');
} else {
    // ── ONLINE / PRODUCTION CREDENTIALS ─────────────────────────────────────
    define('DB_HOST', 'sql301.infinityfree.com');
    define('DB_NAME', 'if0_41355131_erp');
    define('DB_USER', 'if0_41355131');
    define('DB_PASS', 'K5SfgkhjdK0');
    define('DB_ENV',  'production');
}

// Debug mode - turn off for production
error_reporting(E_ALL);
ini_set('display_errors', 0);

// ============= SESSION CONFIGURATION =============
// Fix for InfinityFree session issues

// Set session save path (InfinityFree specific) - check if paths are accessible
if (defined('SESSION_SAVE_PATH')) {
    session_save_path(SESSION_SAVE_PATH);
} else {
    // Try common paths that are likely within open_basedir
    $session_paths = [
        '/tmp',
        '/var/tmp',
        '/home/vol5_2/infinityfree.com/if0_41355131/tmp',
        __DIR__ . '/../tmp'
    ];
    
    foreach ($session_paths as $path) {
        // Check if path exists and is writable using @ to suppress warnings
        if (@is_writable($path)) {
            session_save_path($path);
            break;
        }
    }
}

// Set session cookie parameters
ini_set('session.cookie_lifetime', 86400); // 24 hours
ini_set('session.gc_maxlifetime', 86400); // 24 hours
ini_set('session.use_cookies', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.use_strict_mode', 1);
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', 0); // Set to 1 if using HTTPS
ini_set('session.cookie_samesite', 'Lax');

// Only start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// ============= END SESSION CONFIGURATION =============

// The function to establish the connection
function connectDatabase() {
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        return $pdo;
    } catch (\PDOException $e) {
        error_log("Database Connection Error: " . $e->getMessage());
        http_response_code(500);
        die("System is currently unavailable. Please try again later. (DB Error)");
    }
}

// Global variable to hold the database connection object
$pdo = connectDatabase();

// Currency check function
function currencyCheck() {
    global $pdo, $currencySymbol;
    
    if ($pdo === null) {
        $pdo = connectDatabase();
    }
    
    try {
        $stmt = $pdo->prepare("SELECT currency FROM configuration");
        $stmt->execute();
        $currencyCode = $stmt->fetchColumn();

        if (strtoupper($currencyCode) === 'ZMW') {
            $currencySymbol = 'K';
        } else {
            $currencySymbol = '$';
        }
    } catch (\PDOException $e) {
        error_log("Currency check error: " . $e->getMessage());
        $currencySymbol = '$';
    }
}

// Immediately call the function to set the global variable
currencyCheck();

?>