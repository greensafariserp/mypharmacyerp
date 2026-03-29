<?php
/**
 * QuickPOS – Theme AJAX Handler (admin/ajax/get_theme.php)
 * GET  ?action=get_theme  → returns current theme
 * POST action=set_theme   → saves theme to DB
 */
require_once '../../includes/db_connect.php';
header('Content-Type: application/json');

function getThemeSetting(PDO $pdo): string {
    try {
        $s = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key='ui_theme'");
        $s->execute();
        $v = $s->fetchColumn();
        return in_array($v, ['dark','light','glass']) ? $v : 'dark';
    } catch (Exception $e) { return 'dark'; }
}

function setThemeSetting(PDO $pdo, string $theme): void {
    if (!in_array($theme, ['dark','light','glass'])) return;
    try {
        $pdo->prepare("INSERT INTO settings (setting_key,setting_value) VALUES ('ui_theme',?) ON DUPLICATE KEY UPDATE setting_value=?")
            ->execute([$theme, $theme]);
    } catch (Exception $e) {}
}

global $pdo;
$action = $_GET['action'] ?? $_POST['action'] ?? '';

if ($action === 'set_theme' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $theme = trim($_POST['theme'] ?? '');
    setThemeSetting($pdo, $theme);
    echo json_encode(['ok' => true, 'theme' => $theme]);
} else {
    // Default: get_theme
    echo json_encode(['theme' => getThemeSetting($pdo)]);
}
