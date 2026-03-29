<?php
/**
 * QuickPOS Reusable Functions File (functions.php)
 * Contains helper functions for security, data handling, and common operations.
 */

// ── START SESSION ONCE, HERE, AT THE TOP ─────────────────────────────────────
// Every page that includes functions.php gets a consistent session.
// No other file should call session_start() — this is the single source of truth.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// ─────────────────────────────────────────────────────────────────────────────

// Include the database connection so functions can use it
require_once 'db_connect.php';


// --- SECURITY FUNCTIONS ---

/**
 * Verifies a password against its hash using the secure bcrypt algorithm.
 */
function verify_password(string $password, string $hash): bool {
    return password_verify($password, $hash);
}

/**
 * Checks if a user is logged in and has the required role.
 * @param string $required_role The role needed to access the page.
 */
function check_auth(string $required_role) {
    // Session is already started at the top of this file — do NOT call session_start() here
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role'])) {
        header('Location: ../login.php');
        exit;
    }

    if ($_SESSION['user_role'] !== $required_role) {
        header('Location: /index.php?error=unauthorized');
        exit;
    }
}

// Define the absolute path to the login page (relative to the site root)
const LOGIN_PAGE = '../login.php';

/**
 * Utility function to perform a header redirect and immediately exit.
 */
function redirect(string $url): void {
    header("Location: " . $url);
    exit;
}

/**
 * Checks if a user is logged in.
 * If not logged in, redirects the user to the login page.
 */
function check_login(): void {
    // Session already started at top of file
    if (!isset($_SESSION['user_id'])) {
        redirect(LOGIN_PAGE);
    }
}

/**
 * Checks if the logged-in user has one of the required roles.
 */
function check_role(array $allowed_roles): void {
    // Session already started at top of file
    if (!isset($_SESSION['user_id'])) {
        redirect(LOGIN_PAGE);
        return;
    }

    $user_role = strtolower($_SESSION['user_role'] ?? '');

    if (!in_array($user_role, array_map('strtolower', $allowed_roles))) {
        error_log("Unauthorized access attempt by User ID: " . $_SESSION['user_id'] . " (Role: $user_role)");
        redirect(LOGIN_PAGE . '?error=unauthorized');
    }
}


// --- DATA FORMATTING / CURRENCY FUNCTIONS ---

/**
 * Formats a numeric value into the primary currency (ZAR) format.
 */
function format_zar($amount): string {
    return "R " . number_format($amount, 2, '.', ',');
}

/**
 * Fetches the current USD to ZAR exchange rate from the Configuration table.
 */
function get_usdzar_rate(\PDO $pdo): float {
    try {
        $stmt = $pdo->query("SELECT usdzar_rate FROM Configuration WHERE id = 1");
        $rate = $stmt->fetchColumn();
        return (float)$rate;
    } catch (\PDOException $e) {
        error_log("Failed to fetch exchange rate: " . $e->getMessage());
        return 0.00;
    }
}


// --- SESSION MESSAGING FUNCTIONS ---

/**
 * Sets a message in the session and redirects the user to a new location.
 */
function redirect_with_message(string $location, string $message, string $status = 'success'): void {
    // Session already started at top of file — no need to call session_start() here
    $_SESSION['status_message'] = [
        'status'  => $status,
        'message' => $message
    ];
    header("Location: {$location}");
    exit();
}

/**
 * Retrieves the message from the session and clears it.
 */
function get_session_message(): ?array {
    // Session already started at top of file — no need to call session_start() here
    if (isset($_SESSION['status_message'])) {
        $message = $_SESSION['status_message'];
        unset($_SESSION['status_message']);
        return $message;
    }
    return null;
}


// --- SANITIZATION FUNCTION ---

/**
 * Sanitizes input data to prevent XSS attacks.
 */
function sanitize_input(string $data): string {
    return htmlspecialchars(stripslashes(trim($data)));
}

// ── Activity Log Helper ───────────────────────────────────────────────────────
function log_activity(PDO $pdo, string $action, string $module = '', string $description = '', ?int $userId = null): void {
    try {
        $uid = $userId ?? ($_SESSION['user_id'] ?? null);
        $ip  = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? null;
        $pdo->prepare("INSERT INTO activity_log (user_id,action,module,description,ip_address,created_at) VALUES (?,?,?,?,?,NOW())")
            ->execute([$uid, $action, $module, $description, $ip]);
    } catch (Exception $e) { /* non-fatal */ }
}
