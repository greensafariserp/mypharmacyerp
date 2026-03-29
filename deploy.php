<?php
/**
 * ╔══════════════════════════════════════════════════════════╗
 * ║         QuickPOS Smart Deployer v2.0                    ║
 * ║  Upload update zips → auto-extract → migrate DB → done  ║
 * ╚══════════════════════════════════════════════════════════╝
 *
 * HOW TO USE:
 *  1. Upload THIS FILE (deploy.php) to your web root (same folder as quickpos/)
 *  2. Open it in browser: http://yourdomain.com/deploy.php
 *  3. Upload quickpos_updated.zip AND/OR quickpos_phase2_complete.zip
 *  4. Click Deploy — watch the live log
 *  5. DELETE this file after deployment (security!)
 *
 * PLACE deploy.php here:
 *   htdocs/deploy.php          (XAMPP) — one level ABOVE quickpos/
 *   public_html/deploy.php     (cPanel/InfinityFree)
 *
 * OR inside quickpos/ itself — the deployer auto-detects both.
 *
 * The zips must extract to a folder called "quickpos/"
 */

// ── Security: simple password gate ────────────────────────────────────────────
define('DEPLOY_PASSWORD', 'quickpos_deploy_2026');  // CHANGE THIS!
define('MAX_UPLOAD_MB', 50);

// ── Auto-detect install path ───────────────────────────────────────────────────
$scriptDir = rtrim(str_replace('\\', '/', dirname(__FILE__)), '/');

// Case 1: deploy.php is INSIDE quickpos/ already → installDir = scriptDir
// Case 2: deploy.php is OUTSIDE quickpos/ (sibling) → installDir = scriptDir/quickpos
if (basename($scriptDir) === 'quickpos' || file_exists($scriptDir . '/pos.php')) {
    // deploy.php is inside quickpos/
    $installDir = $scriptDir;
} elseif (is_dir($scriptDir . '/quickpos')) {
    // deploy.php is one level above and quickpos/ already exists
    $installDir = $scriptDir . '/quickpos';
} else {
    // quickpos/ doesn't exist yet — will be created next to deploy.php
    $installDir = $scriptDir . '/quickpos';
}
$installDir = rtrim(str_replace('\\', '/', $installDir), '/');

// ── Session for auth ──────────────────────────────────────────────────────────
session_start();

// ── Handle login ──────────────────────────────────────────────────────────────
if (isset($_POST['login_password'])) {
    if ($_POST['login_password'] === DEPLOY_PASSWORD) {
        $_SESSION['deploy_auth'] = true;
    } else {
        $authError = 'Wrong password.';
    }
}
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: deploy.php');
    exit;
}

$authed = !empty($_SESSION['deploy_auth']);

// ── Handle AJAX deploy ────────────────────────────────────────────────────────
if ($authed && isset($_GET['action'])) {
    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache');
    header('X-Accel-Buffering: no');
    ob_implicit_flush(true);
    @ob_end_flush();

    function sse($type, $msg) {
        $data = json_encode(['type' => $type, 'msg' => $msg]);
        echo "data: $data\n\n";
        if (ob_get_level()) ob_flush();
        flush();
    }

    /**
     * Smart SQL splitter — handles DELIMITER $$ blocks (stored procedures).
     * Returns array of individual SQL statements ready for PDO::exec().
     */
    function splitSqlStatements(string $sql): array {
        $statements = [];
        $delimiter  = ';';
        $lines      = explode("\n", $sql);
        $current    = '';

        foreach ($lines as $line) {
            $trimmed = trim($line);

            // Skip pure comment lines
            if (substr($trimmed, 0, 2) === '--') continue;

            // Handle DELIMITER directive
            if (preg_match('/^DELIMITER\s+(\S+)/i', $trimmed, $m)) {
                $delimiter = $m[1];
                continue;
            }

            $current .= $line . "\n";

            // Check if line ends with current delimiter
            if (substr(rtrim($line), -strlen($delimiter)) === $delimiter) {
                $stmt = trim(substr(rtrim($current), 0, -strlen($delimiter)));
                if (!empty($stmt) && $stmt !== '--') {
                    $statements[] = $stmt;
                }
                $current = '';
            }
        }
        // Catch any remaining statement
        if (trim($current) !== '') {
            $statements[] = trim($current);
        }
        return array_filter($statements, fn($s) => trim($s) !== '' && substr(trim($s),0,2) !== '--');
    }

    $action = $_GET['action'];

    if ($action === 'deploy') {
        $zipKey  = $_GET['zip'] ?? '';
        $runSQL  = ($_GET['runsql'] ?? '0') === '1';
        $doBackup = ($_GET['backup'] ?? '1') === '1';

        $zipPath = sys_get_temp_dir() . '/qpos_upload_' . $zipKey . '.zip';

        if (!file_exists($zipPath)) {
            sse('error', 'Upload not found. Please upload again.'); exit;
        }

        // Re-compute installDir here (global scope unavailable in SSE context on some servers)
        $scriptDir2  = rtrim(str_replace('\\', '/', dirname(__FILE__)), '/');
        if (basename($scriptDir2) === 'quickpos' || file_exists($scriptDir2 . '/pos.php')) {
            $installDir = $scriptDir2;
        } elseif (is_dir($scriptDir2 . '/quickpos')) {
            $installDir = $scriptDir2 . '/quickpos';
        } else {
            $installDir = $scriptDir2 . '/quickpos';
        }
        $installDir = rtrim(str_replace('\\', '/', $installDir), '/');

        // ── Step 1: Backup ────────────────────────────────────────────────────
        if ($doBackup) {
            sse('step', '📦 Creating backup of current installation…');
            $backupDir = dirname($installDir) . '/quickpos_backups';
            if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);
            $backupFile = $backupDir . '/backup_' . date('Ymd_His') . '.zip';

            if (is_dir($installDir) && class_exists('ZipArchive')) {
                $bzip = new ZipArchive();
                if ($bzip->open($backupFile, ZipArchive::CREATE) === true) {
                    $files = new RecursiveIteratorIterator(
                        new RecursiveDirectoryIterator($installDir, RecursiveDirectoryIterator::SKIP_DOTS),
                        RecursiveIteratorIterator::LEAVES_ONLY
                    );
                    $count = 0;
                    foreach ($files as $file) {
                        if ($file->isDir()) continue;
                        $filePath = $file->getRealPath();
                        $relativePath = 'quickpos/' . substr($filePath, strlen($installDir) + 1);
                        $bzip->addFile($filePath, $relativePath);
                        $count++;
                    }
                    $bzip->close();
                    sse('ok', "✓ Backup created: quickpos_backups/backup_" . date('Ymd_His') . ".zip ($count files)");
                } else {
                    sse('warn', '⚠ Could not create backup ZIP — continuing anyway');
                }
            } else {
                sse('warn', '⚠ ZipArchive not available or no existing install — skipping backup');
            }
        }

        // ── Step 2: Extract zip ───────────────────────────────────────────────
        sse('step', '📂 Extracting update package…');
        if (!class_exists('ZipArchive')) {
            sse('error', 'PHP ZipArchive extension not available on this server.'); exit;
        }

        $zip = new ZipArchive();
        $res = $zip->open($zipPath);
        if ($res !== true) {
            sse('error', "Cannot open ZIP (error code $res). File may be corrupt."); exit;
        }

        $extractTo = sys_get_temp_dir() . '/qpos_extract_' . time();
        mkdir($extractTo, 0755, true);
        $zip->extractTo($extractTo);
        $zip->close();

        sse('ok', '✓ ZIP extracted successfully');

        // ── Step 3: Find quickpos folder in extract ───────────────────────────
        sse('step', '🔍 Locating quickpos/ folder in package…');
        $sourceDir = null;
        foreach (['quickpos', 'quickpos_v1', 'quickpos-main'] as $candidate) {
            if (is_dir($extractTo . '/' . $candidate)) {
                $sourceDir = $extractTo . '/' . $candidate;
                break;
            }
        }
        // Also check if files are directly in root of zip
        if (!$sourceDir && file_exists($extractTo . '/pos.php')) {
            $sourceDir = $extractTo;
        }
        // Check one level deeper
        if (!$sourceDir) {
            foreach (glob($extractTo . '/*', GLOB_ONLYDIR) as $d) {
                if (file_exists($d . '/pos.php') || file_exists($d . '/includes/db_connect.php')) {
                    $sourceDir = $d; break;
                }
            }
        }

        if (!$sourceDir) {
            sse('error', 'Could not find quickpos/ folder inside the ZIP. Check zip structure.'); exit;
        }
        sse('ok', '✓ Found source: ' . basename($sourceDir));

        // ── Step 4: Copy files ────────────────────────────────────────────────
        sse('step', '📋 Copying files to ' . $installDir . '…');
        if (!is_dir($installDir)) {
            mkdir($installDir, 0755, true);
            sse('info', 'Created new quickpos/ directory');
        }

        function copyDirRecursive($src, $dst) {
            $src = rtrim(str_replace('\\', '/', $src), '/');
            $dst = rtrim(str_replace('\\', '/', $dst), '/');
            if (!is_dir($dst)) mkdir($dst, 0755, true);
            $count = 0;
            $iter = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($iter as $item) {
                $itemPath   = str_replace('\\', '/', $item->getPathname());
                $relative   = substr($itemPath, strlen($src) + 1);
                $targetPath = $dst . '/' . $relative;
                if ($item->isDir()) {
                    if (!is_dir($targetPath)) mkdir($targetPath, 0755, true);
                } else {
                    if (!is_dir(dirname($targetPath))) mkdir(dirname($targetPath), 0755, true);
                    copy($itemPath, $targetPath);
                    $count++;
                }
            }
            return $count;
        }

        $copied = copyDirRecursive($sourceDir, $installDir);
        sse('ok', "✓ $copied files copied");

        // ── Step 5: Run SQL migrations ────────────────────────────────────────
        if ($runSQL) {
            sse('step', '🗄️  Running SQL migrations…');

            // Load DB config from the newly deployed db_connect.php
            $dbConfigFile = $installDir . '/includes/db_connect.php';
            if (!file_exists($dbConfigFile)) {
                sse('warn', '⚠ db_connect.php not found — skipping SQL migration'); goto cleanup;
            }

            // Parse credentials from db_connect.php
            $dbContent = file_get_contents($dbConfigFile);
            $isLocalhost = in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1', '::1'])
                || file_exists('/Applications/XAMPP')
                || file_exists('C:/xampp')
                || file_exists('/opt/lampp');

            if ($isLocalhost) {
                $dbHost = 'localhost'; $dbName = 'quickpos'; $dbUser = 'root'; $dbPass = '';
            } else {
                // Extract from file
                preg_match("/define\('DB_HOST',\s*'([^']+)'\)/", $dbContent, $h);
                preg_match("/define\('DB_NAME',\s*'([^']+)'\)/", $dbContent, $n);
                preg_match("/define\('DB_USER',\s*'([^']+)'\)/", $dbContent, $u);
                preg_match("/define\('DB_PASS',\s*'([^']+)'\)/", $dbContent, $p);
                $dbHost = $h[1] ?? ''; $dbName = $n[1] ?? '';
                $dbUser = $u[1] ?? ''; $dbPass = $p[1] ?? '';
            }

            if (!$dbHost || !$dbName) {
                sse('warn', '⚠ Could not parse DB credentials — skipping SQL'); goto cleanup;
            }

            try {
                $pdo = new PDO(
                    "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4",
                    $dbUser, $dbPass,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );
                sse('ok', "✓ Connected to database: $dbName@$dbHost");

                // Find and run SQL files
                $sqlFiles = [
                    $installDir . '/accounting_migration.sql',
                    $installDir . '/phase2_migration.sql',
                ];
                foreach ($sqlFiles as $sqlFile) {
                    if (!file_exists($sqlFile)) {
                        sse('info', '  ↷ Skipping (not found): ' . basename($sqlFile));
                        continue;
                    }
                    sse('step', '  🔧 Running: ' . basename($sqlFile));
                    $sql = file_get_contents($sqlFile);

                    // ── Smart SQL splitter: handles DELIMITER $$ blocks ──────
                    // Strips DELIMITER commands, re-joins procedure bodies,
                    // then splits on ; outside of procedure blocks.
                    $statements = splitSqlStatements($sql);

                    $ok = 0; $skip = 0; $fail = 0;
                    foreach ($statements as $stmt) {
                        $stmt = trim($stmt);
                        if (empty($stmt)) { continue; }
                        // Skip pure comment lines
                        if (preg_match('/^--/', $stmt)) { $skip++; continue; }
                        try {
                            $pdo->exec($stmt);
                            $ok++;
                        } catch (PDOException $e) {
                            $msg  = $e->getMessage();
                            $code = $e->getCode();
                            // Non-fatal: already exists, duplicate column, etc.
                            $nonFatal = [
                                '1050', // Table already exists
                                '1060', // Duplicate column
                                '1061', // Duplicate key name
                                '1062', // Duplicate entry
                                '1091', // Can't DROP — doesn't exist
                                '42S01', // Table already exists (SQLSTATE)
                                '42S21', // Column already exists (SQLSTATE)
                            ];
                            $isNonFatal = in_array((string)$code, $nonFatal)
                                || strpos($msg, 'already exists') !== false
                                || strpos($msg, 'Duplicate column') !== false
                                || strpos($msg, 'Duplicate entry') !== false
                                || strpos($msg, 'doesn\'t exist') !== false
                                || strpos($msg, 'Can\'t DROP') !== false;
                            if ($isNonFatal) {
                                $skip++;
                            } else {
                                sse('warn', "    ⚠ " . substr($msg, 0, 140));
                                $fail++;
                            }
                        }
                    }
                    sse('ok', "  ✓ " . basename($sqlFile) . ": $ok executed, $skip skipped/exists, $fail errors");
                }
            } catch (PDOException $e) {
                sse('warn', '⚠ DB connection failed: ' . $e->getMessage() . ' — SQL skipped, files still deployed');
            }
        }

        cleanup:
        // ── Step 6: Cleanup temp files ────────────────────────────────────────
        sse('step', '🧹 Cleaning up temporary files…');
        @unlink($zipPath);
        // Remove temp extract dir
        $iter = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($extractTo, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iter as $f) { $f->isDir() ? rmdir($f) : unlink($f); }
        @rmdir($extractTo);
        sse('ok', '✓ Temp files cleaned');

        // ── Done! ─────────────────────────────────────────────────────────────
        sse('done', '🎉 Deployment complete! QuickPOS has been updated.');
        sse('link', json_encode([
            'admin' => 'quickpos/admin/',
            'pos'   => 'quickpos/pos.php',
            'store' => 'quickpos/store/',
        ]));
    }
    exit;
}

// ── Handle file upload ────────────────────────────────────────────────────────
if ($authed && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['zipfile'])) {
    header('Content-Type: application/json');
    $file = $_FILES['zipfile'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['ok'=>false,'msg'=>'Upload error: '.$file['error']]); exit;
    }
    if ($file['size'] > MAX_UPLOAD_MB * 1024 * 1024) {
        echo json_encode(['ok'=>false,'msg'=>'File too large (max '.MAX_UPLOAD_MB.'MB)']); exit;
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($ext !== 'zip') {
        echo json_encode(['ok'=>false,'msg'=>'Only ZIP files allowed']); exit;
    }
    $key     = bin2hex(random_bytes(8));
    $tmpPath = sys_get_temp_dir() . '/qpos_upload_' . $key . '.zip';
    if (!move_uploaded_file($file['tmp_name'], $tmpPath)) {
        echo json_encode(['ok'=>false,'msg'=>'Could not save upload']); exit;
    }
    // Verify it's a valid ZIP
    $zcheck = new ZipArchive();
    if ($zcheck->open($tmpPath) !== true) {
        @unlink($tmpPath);
        echo json_encode(['ok'=>false,'msg'=>'Invalid or corrupt ZIP file']); exit;
    }
    $fileCount = $zcheck->numFiles;
    $zcheck->close();
    echo json_encode(['ok'=>true,'key'=>$key,'name'=>$file['name'],'size'=>$file['size'],'files'=>$fileCount]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>QuickPOS Deployer</title>
<style>
  :root {
    --bg: #0d1117; --surface: #161b22; --card: #1c2128;
    --border: #30363d; --text: #e6edf3; --muted: #8b949e;
    --accent: #58a6ff; --green: #3fb950; --red: #f85149;
    --yellow: #d29922; --purple: #bc8cff;
    --radius: 10px; --mono: 'SF Mono', 'Fira Code', monospace;
  }
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: -apple-system, 'Segoe UI', sans-serif; background: var(--bg); color: var(--text);
    min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }

  .shell { width: 100%; max-width: 680px; }

  .header { text-align: center; margin-bottom: 32px; }
  .header h1 { font-size: 26px; font-weight: 700; color: var(--accent); letter-spacing: -.5px; }
  .header h1 span { color: var(--green); }
  .header p { color: var(--muted); font-size: 13px; margin-top: 6px; }

  .card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius);
    padding: 24px; margin-bottom: 16px; }

  /* Login */
  .login-form { display: flex; flex-direction: column; gap: 12px; }
  .login-form label { font-size: 12px; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: .06em; }
  .login-form input { background: var(--card); border: 1.5px solid var(--border); border-radius: 7px;
    color: var(--text); padding: 10px 14px; font-size: 14px; outline: none; width: 100%; }
  .login-form input:focus { border-color: var(--accent); }
  .err { color: var(--red); font-size: 13px; padding: 8px 12px; background: rgba(248,81,73,.1);
    border-radius: 6px; border: 1px solid rgba(248,81,73,.3); }

  /* Upload zone */
  .drop-zone { border: 2px dashed var(--border); border-radius: var(--radius); padding: 32px 20px;
    text-align: center; cursor: pointer; transition: all .2s; position: relative; }
  .drop-zone:hover, .drop-zone.drag { border-color: var(--accent); background: rgba(88,166,255,.04); }
  .drop-zone .icon { font-size: 36px; margin-bottom: 10px; }
  .drop-zone p { font-size: 14px; color: var(--muted); }
  .drop-zone strong { color: var(--text); }
  .drop-zone input[type=file] { position: absolute; inset: 0; opacity: 0; cursor: pointer; }

  /* Upload slots */
  .slots { display: flex; flex-direction: column; gap: 10px; margin-top: 16px; }
  .slot { background: var(--card); border: 1px solid var(--border); border-radius: 8px;
    padding: 12px 16px; display: flex; align-items: center; gap: 12px; }
  .slot .slot-ico { font-size: 22px; flex-shrink: 0; }
  .slot .slot-info { flex: 1; min-width: 0; }
  .slot .slot-name { font-size: 13px; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .slot .slot-meta { font-size: 11px; color: var(--muted); margin-top: 2px; }
  .slot .slot-badge { font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 99px;
    background: rgba(63,185,80,.15); color: var(--green); white-space: nowrap; }
  .slot .slot-remove { background: none; border: none; color: var(--muted); cursor: pointer;
    font-size: 16px; padding: 4px; line-height: 1; }
  .slot .slot-remove:hover { color: var(--red); }

  /* Options */
  .opts { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 14px; }
  .opt-check { display: flex; align-items: center; gap: 8px; background: var(--card);
    border: 1px solid var(--border); border-radius: 8px; padding: 10px 14px; cursor: pointer;
    transition: border-color .15s; }
  .opt-check:hover { border-color: var(--accent); }
  .opt-check input { width: 15px; height: 15px; accent-color: var(--accent); cursor: pointer; }
  .opt-check span { font-size: 13px; font-weight: 500; }
  .opt-check small { font-size: 11px; color: var(--muted); display: block; margin-top: 1px; }

  /* Buttons */
  .btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px;
    padding: 11px 22px; border-radius: 8px; border: none; font-size: 14px; font-weight: 700;
    cursor: pointer; transition: all .15s; width: 100%; font-family: inherit; }
  .btn-primary { background: var(--accent); color: #fff; }
  .btn-primary:hover { filter: brightness(1.1); }
  .btn-primary:disabled { opacity: .4; cursor: not-allowed; filter: none; }
  .btn-ghost { background: var(--card); color: var(--text); border: 1px solid var(--border); }
  .btn-ghost:hover { border-color: var(--accent); }
  .btn-danger { background: rgba(248,81,73,.15); color: var(--red); border: 1px solid rgba(248,81,73,.3); }
  .btn-danger:hover { background: rgba(248,81,73,.25); }

  /* Log console */
  .log-console { background: #010409; border: 1px solid var(--border); border-radius: var(--radius);
    padding: 16px; font-family: var(--mono); font-size: 12.5px; line-height: 1.7;
    max-height: 380px; overflow-y: auto; display: none; }
  .log-console.show { display: block; }
  .log-line { display: flex; align-items: flex-start; gap: 8px; }
  .log-line .ts { color: #444; flex-shrink: 0; user-select: none; }
  .lt-step   { color: #58a6ff; }
  .lt-ok     { color: #3fb950; }
  .lt-warn   { color: #d29922; }
  .lt-error  { color: #f85149; font-weight: 700; }
  .lt-info   { color: #8b949e; }
  .lt-done   { color: #bc8cff; font-weight: 700; font-size: 14px; }

  /* Progress bar */
  .progress-wrap { height: 4px; background: var(--border); border-radius: 99px; overflow: hidden; margin: 12px 0; display: none; }
  .progress-wrap.show { display: block; }
  .progress-bar { height: 100%; background: var(--accent); width: 0%; transition: width .3s; border-radius: 99px; }

  /* Success links */
  .success-links { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px; margin-top: 16px; }
  .sl { background: var(--card); border: 1px solid var(--border); border-radius: 8px; padding: 10px;
    text-align: center; text-decoration: none; color: var(--text); font-size: 12px; font-weight: 600;
    transition: border-color .15s; }
  .sl:hover { border-color: var(--accent); color: var(--accent); }

  .security-note { background: rgba(210,153,34,.08); border: 1px solid rgba(210,153,34,.3);
    border-radius: 8px; padding: 12px 16px; font-size: 12px; color: var(--yellow); margin-top: 12px; }
  .security-note strong { display: block; margin-bottom: 3px; }

  .section-title { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .07em;
    color: var(--muted); margin-bottom: 12px; }

  /* Upload progress overlay */
  .uploading { opacity: .6; pointer-events: none; }
  .spinner { display: inline-block; width: 14px; height: 14px; border: 2px solid transparent;
    border-top-color: currentColor; border-radius: 50%; animation: spin .7s linear infinite; }
  @keyframes spin { to { transform: rotate(360deg); } }
</style>
</head>
<body>
<div class="shell">

  <div class="header">
    <h1>Quick<span>POS</span> Deployer</h1>
    <p>Smart updater — upload, extract, migrate in one click</p>
  </div>

  <?php if (!$authed): ?>
  <!-- ── LOGIN ── -->
  <div class="card">
    <div class="section-title">🔐 Authentication Required</div>
    <?php if (!empty($authError)): ?>
      <div class="err" style="margin-bottom:12px"><?= htmlspecialchars($authError) ?></div>
    <?php endif; ?>
    <form method="POST" class="login-form">
      <div>
        <label>Deploy Password</label>
        <input type="password" name="login_password" placeholder="Enter deploy password" autofocus>
      </div>
      <button type="submit" class="btn btn-primary">Unlock Deployer →</button>
    </form>
    <div class="security-note" style="margin-top:14px">
      <strong>⚠ Security Notice</strong>
      Default password: <code>quickpos_deploy_2026</code> — change it in the DEPLOY_PASSWORD constant at the top of this file before use.
    </div>
  </div>

  <?php else: ?>
  <!-- ── MAIN DEPLOYER ── -->

  <!-- Upload zone -->
  <div class="card">
    <div class="section-title">📦 Upload Update Package(s)</div>
    <div class="drop-zone" id="dropZone">
      <div class="icon">📂</div>
      <p><strong>Drop ZIP files here</strong> or click to browse</p>
      <p style="margin-top:6px;font-size:12px">quickpos_updated.zip &nbsp;|&nbsp; quickpos_phase2_complete.zip</p>
      <input type="file" id="fileInput" accept=".zip" multiple>
    </div>
    <div id="slots" class="slots"></div>
  </div>

  <!-- Options -->
  <div class="card">
    <div class="section-title">⚙️ Deploy Options</div>
    <div class="opts">
      <label class="opt-check">
        <input type="checkbox" id="optBackup" checked>
        <div><span>📦 Backup first</span><small>ZIP current installation before overwriting</small></div>
      </label>
      <label class="opt-check">
        <input type="checkbox" id="optSQL" checked>
        <div><span>🗄️ Run SQL migrations</span><small>Auto-run .sql files from the package</small></div>
      </label>
    </div>
    <div style="margin-top:14px">
      <button class="btn btn-primary" id="deployBtn" disabled onclick="startDeploy()">
        🚀 Deploy Update
      </button>
    </div>
  </div>

  <!-- Progress + Log -->
  <div class="card" id="logCard" style="display:none">
    <div class="section-title">📋 Deploy Log</div>
    <div class="progress-wrap show" id="progressWrap">
      <div class="progress-bar" id="progressBar"></div>
    </div>
    <div class="log-console show" id="logConsole"></div>
    <div id="successLinks" style="display:none">
      <div class="success-links">
        <a class="sl" id="lnkAdmin" href="#" target="_blank">🖥 Admin Dashboard</a>
        <a class="sl" id="lnkPOS"   href="#" target="_blank">🧾 Open POS</a>
        <a class="sl" id="lnkStore" href="#" target="_blank">🏪 Online Store</a>
      </div>
    </div>
  </div>

  <div class="security-note">
    <strong>⚠ Delete this file after deployment!</strong>
    Leaving deploy.php publicly accessible is a security risk. Delete it as soon as you're done.
    <a href="?logout" style="color:var(--yellow);margin-left:8px">Logout</a>
  </div>

  <?php endif; ?>

</div>

<?php if ($authed): ?>
<script>
let uploads = [];  // { key, name, size, files }

// ── Drag & Drop ────────────────────────────────────────────────────────────────
const dropZone = document.getElementById('dropZone');
const fileInput = document.getElementById('fileInput');

dropZone.addEventListener('dragover',  e => { e.preventDefault(); dropZone.classList.add('drag'); });
dropZone.addEventListener('dragleave', e => { dropZone.classList.remove('drag'); });
dropZone.addEventListener('drop', e => {
    e.preventDefault(); dropZone.classList.remove('drag');
    handleFiles(e.dataTransfer.files);
});
fileInput.addEventListener('change', e => handleFiles(e.target.files));

function handleFiles(files) {
    for (const file of files) {
        if (!file.name.endsWith('.zip')) { alert('Only ZIP files please.'); continue; }
        uploadFile(file);
    }
}

// ── Upload file via AJAX ───────────────────────────────────────────────────────
async function uploadFile(file) {
    const fd = new FormData();
    fd.append('zipfile', file);

    dropZone.classList.add('uploading');

    try {
        const r = await fetch('deploy.php', { method: 'POST', body: fd });
        const d = await r.json();
        if (!d.ok) { alert('Upload failed: ' + d.msg); return; }
        uploads.push(d);
        renderSlots();
    } catch(e) {
        alert('Upload error: ' + e.message);
    } finally {
        dropZone.classList.remove('uploading');
        fileInput.value = '';
    }
}

function renderSlots() {
    const el = document.getElementById('slots');
    el.innerHTML = uploads.map((u, i) => `
        <div class="slot" id="slot-${i}">
            <span class="slot-ico">📦</span>
            <div class="slot-info">
                <div class="slot-name">${u.name}</div>
                <div class="slot-meta">${formatBytes(u.size)} &nbsp;·&nbsp; ${u.files} files in archive</div>
            </div>
            <span class="slot-badge">✓ Ready</span>
            <button class="slot-remove" onclick="removeSlot(${i})">✕</button>
        </div>
    `).join('');
    document.getElementById('deployBtn').disabled = uploads.length === 0;
}

function removeSlot(i) {
    uploads.splice(i, 1);
    renderSlots();
}

function formatBytes(b) {
    if (b < 1024) return b + ' B';
    if (b < 1048576) return (b/1024).toFixed(1) + ' KB';
    return (b/1048576).toFixed(1) + ' MB';
}

// ── Deploy ────────────────────────────────────────────────────────────────────
let deploying = false;
const STEPS_PER_ZIP = 6;

async function startDeploy() {
    if (deploying || !uploads.length) return;
    deploying = true;

    const btn = document.getElementById('deployBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner"></span> Deploying…';

    const logCard = document.getElementById('logCard');
    const logConsole = document.getElementById('logConsole');
    const progressBar = document.getElementById('progressBar');
    logCard.style.display = 'block';
    logConsole.innerHTML = '';
    progressBar.style.width = '0%';

    let totalProgress = 0;
    const totalSteps  = uploads.length * STEPS_PER_ZIP;

    function addLog(type, msg) {
        const ts   = new Date().toLocaleTimeString([], {hour:'2-digit',minute:'2-digit',second:'2-digit'});
        const line = document.createElement('div');
        line.className = 'log-line';
        line.innerHTML = `<span class="ts">[${ts}]</span><span class="lt-${type}">${escHtml(msg)}</span>`;
        logConsole.appendChild(line);
        logConsole.scrollTop = logConsole.scrollHeight;
        if (['step','ok'].includes(type)) {
            totalProgress = Math.min(100, totalProgress + (100 / totalSteps));
            progressBar.style.width = totalProgress + '%';
        }
    }
    function escHtml(s) {
        return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
    }

    const backup  = document.getElementById('optBackup').checked ? '1' : '0';
    const runSQL  = document.getElementById('optSQL').checked    ? '1' : '0';

    for (let i = 0; i < uploads.length; i++) {
        const u = uploads[i];
        addLog('step', `━━━ Deploying package ${i+1}/${uploads.length}: ${u.name} ━━━`);

        const url = `deploy.php?action=deploy&zip=${u.key}&runsql=${runSQL}&backup=${backup}`;

        await new Promise((resolve) => {
            const es = new EventSource(url);
            es.onmessage = e => {
                const d = JSON.parse(e.data);
                if (d.type === 'done') {
                    progressBar.style.width = (((i+1)/uploads.length)*100) + '%';
                    addLog('done', d.msg);
                    es.close(); resolve();
                } else if (d.type === 'link') {
                    const links = JSON.parse(d.msg);
                    const base  = window.location.href.replace('deploy.php','');
                    document.getElementById('lnkAdmin').href  = base + links.admin;
                    document.getElementById('lnkPOS').href    = base + links.pos;
                    document.getElementById('lnkStore').href  = base + links.store;
                    document.getElementById('successLinks').style.display = 'block';
                } else {
                    addLog(d.type, d.msg);
                }
            };
            es.onerror = () => {
                addLog('warn', 'Stream ended (normal at completion)');
                es.close(); resolve();
            };
        });
    }

    progressBar.style.width = '100%';
    progressBar.style.background = '#3fb950';
    btn.innerHTML = '✓ Deployment Complete';
    btn.className = 'btn btn-ghost';
    deploying = false;
    uploads = [];
    renderSlots();
}
</script>
<?php endif; ?>
</body>
</html>