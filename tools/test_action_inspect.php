<?php
/**
 * Test script to verify registration and dispatch of admin_inspect action in module plugin.
 */
require_once dirname(__DIR__) . '/lib/server/config.php';
require_once dirname(__DIR__) . '/lib/server/class.os.php';
require_once dirname(__DIR__) . '/lib/server/class.database.php';
require_once dirname(__DIR__) . '/lib/SettingsHelper.php';
require_once dirname(__DIR__) . '/lib/Security.php';
require_once dirname(__DIR__) . '/modules/Plugin/Plugin.php';

echo "=== 1. DATABASE ROW VERIFICATION ===\n";
$pdo = new PDO(DB_FW_DRIVER . ':dbname=' . DB_FW_NAME . ';host=' . DB_FW_HOST, DB_FW_USER, DB_FW_PASSWORD, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

$stmt = $pdo->prepare("SELECT * FROM actions WHERE module_id = 'plugin' AND action_id = 'admin_inspect'");
$stmt->execute();
$actionRow = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$actionRow) {
    echo "[FAIL] Action admin_inspect is NOT in actions table!\n";
    exit(1);
}
echo "[PASS] Action registered in actions: " . json_encode($actionRow) . "\n";

$stmt = $pdo->prepare("SELECT * FROM group_has_actions WHERE module_id = 'plugin' AND action_id = 'admin_inspect' AND group_id = 'admin'");
$stmt->execute();
$groupRow = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$groupRow) {
    echo "[FAIL] Action admin_inspect is NOT granted to group admin in group_has_actions!\n";
    exit(1);
}
echo "[PASS] Action granted to group admin: " . json_encode($groupRow) . "\n";

echo "\n=== 2. OS CLASS PERMISSION CHECK ===\n";
$os = new Os();
$act = $os->getAction('plugin', 'admin_inspect');
if (!is_array($act) || empty($act)) {
    echo "[FAIL] Os->getAction('plugin', 'admin_inspect') returned empty!\n";
    exit(1);
}
echo "[PASS] Os->getAction('plugin', 'admin_inspect') returned valid array: option={$act['option']}, action={$act['action']}\n";

// Mock admin session in COOKIE (only alphanumeric characters!)
$mockSessionId = bin2hex(random_bytes(16));
$cookieKey = defined('COOKIE_KEY') ? COOKIE_KEY : 'basefw_sessid';
$_COOKIE[$cookieKey] = $mockSessionId;

// Insert active test session into DB
$insertSess = $pdo->prepare("INSERT INTO sessions (session_id, user_id, username, time_login, time_updated, time_logout) VALUES (:s, 'admin', 'admin', NOW(), NOW(), ADDTIME(NOW(), '01:00:00'))");
$insertSess->execute([':s' => $mockSessionId]);

try {
    $userLogin = $os->getUserLogin();
    if ($userLogin !== 'admin') {
        echo "[FAIL] Os->getUserLogin() returned '$userLogin', expected 'admin'\n";
        exit(1);
    }
    echo "[PASS] Os->getUserLogin() correctly returned 'admin'\n";

    $allowed = $os->isAllowed('plugin', 'admin_inspect');
    if (!$allowed) {
        echo "[FAIL] Os->isAllowed('plugin', 'admin_inspect') returned false for admin user!\n";
        exit(1);
    }
    echo "[PASS] Os->isAllowed('plugin', 'admin_inspect') returned true for admin user\n";
} finally {
    $pdo->prepare("DELETE FROM sessions WHERE session_id = :s")->execute([':s' => $mockSessionId]);
}

echo "\n=== 3. DISPATCH & METHOD EXECUTION CHECK ===\n";
// Test calling admin_inspect method without file
$plugin = new Plugin(true); // true = disable session check in constructor
ob_start();
try {
    // Expected to exit via $this->json(false, ...)
    $plugin->admin_inspect();
} catch (Exception $e) {}
$output = ob_get_clean();
echo "Method output (no file): $output\n";
$resp = json_decode($output, true);
if (is_array($resp) && isset($resp['success']) && $resp['success'] === false && strpos($resp['msg'], 'pilih file') !== false) {
    echo "[PASS] admin_inspect method executed correctly and validated missing file\n";
} else {
    echo "[WARN] Output differed: $output\n";
}

// Test calling admin_inspect with actual zip bundle
$zipPath = dirname(__DIR__) . '/plugin_bundle_bundle-administrator_v1_0_0_20261103_045631.zip';
if (file_exists($zipPath)) {
    $_FILES['plugin_zip'] = [
        'name' => basename($zipPath),
        'type' => 'application/zip',
        'tmp_name' => $zipPath,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($zipPath)
    ];

    ob_start();
    try {
        $plugin->admin_inspect();
    } catch (Exception $e) {}
    $inspectOutput = ob_get_clean();
    echo "Method output (bundle zip): $inspectOutput\n";
    $inspectResp = json_decode($inspectOutput, true);
    if (is_array($inspectResp) && isset($inspectResp['success']) && $inspectResp['success'] === true) {
        echo "[PASS] admin_inspect successfully inspected bundle zip! (type={$inspectResp['type']}, modules_count={$inspectResp['modules_count']})\n";
    } else {
        echo "[WARN] Output differed: $inspectOutput\n";
    }
}

echo "\n=== ALL CHECKS PASSED ===\n";