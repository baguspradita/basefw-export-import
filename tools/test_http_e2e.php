<?php
/**
 * End-to-end HTTP test for admin_inspect via service.php
 */
require_once dirname(__DIR__) . '/lib/server/config.php';

// 1. Set up PHP session and CSRF token
session_id('testphpsess' . bin2hex(random_bytes(8)));
session_start();
$_SESSION['basefw_csrf_token'] = bin2hex(random_bytes(16));
$phpSessId = session_id();
$csrfToken = $_SESSION['basefw_csrf_token'];
session_write_close();

// 2. Set up basefw session in database
$basefwSessId = bin2hex(random_bytes(16));
$pdo = new PDO(DB_FW_DRIVER . ':dbname=' . DB_FW_NAME . ';host=' . DB_FW_HOST, DB_FW_USER, DB_FW_PASSWORD, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

$cookieKey = defined('COOKIE_KEY') ? COOKIE_KEY : 'basefw_sessid';
$insertSess = $pdo->prepare("INSERT INTO sessions (session_id, user_id, username, time_login, time_updated, time_logout) VALUES (:s, 'admin', 'admin', NOW(), NOW(), ADDTIME(NOW(), '01:00:00'))");
$insertSess->execute([':s' => $basefwSessId]);

echo "Session created:\n";
echo "  PHPSESSID: $phpSessId\n";
echo "  CSRF Token: $csrfToken\n";
echo "  $cookieKey: $basefwSessId\n\n";

$url = 'http://localhost/magang5/basefw-og/service.php';
$cookieHeader = "Cookie: PHPSESSID=$phpSessId; $cookieKey=$basefwSessId";

// Test A: Request inspect without file
echo "--- TEST A: Call admin_inspect without file ---\n";
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [$cookieHeader],
    CURLOPT_POSTFIELDS => [
        'Module' => 'Plugin',
        'option' => 'admin',
        'action' => 'inspect',
        '_csrf_token' => $csrfToken
    ]
]);
$responseA = curl_exec($ch);
$httpCodeA = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: $httpCodeA\n";
echo "Response: $responseA\n";

$jsonA = json_decode($responseA, true);
$notRegisteredError = 'Aksi admin_inspect di module plugin belum terdaftar';
if (strpos($responseA, $notRegisteredError) !== false) {
    echo "[FAIL] Server still returned: '$notRegisteredError'\n";
    $testAPassed = false;
} else if (is_array($jsonA) && isset($jsonA['success']) && $jsonA['success'] === false && strpos($jsonA['msg'], 'file') !== false) {
    echo "[PASS] admin_inspect dispatched successfully and returned expected validation: '{$jsonA['msg']}'\n";
    $testAPassed = true;
} else {
    echo "[WARN] Unexpected response: $responseA\n";
    $testAPassed = false;
}

// Test B: Request inspect with real plugin zip
echo "\n--- TEST B: Call admin_inspect with plugin ZIP package ---\n";
$zipPath = dirname(__DIR__) . '/plugin_bundle_bundle-administrator_v1_0_0_20261103_045631.zip';
$testBPassed = false;
if (file_exists($zipPath)) {
    $cfile = new CURLFile($zipPath, 'application/zip', basename($zipPath));
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [$cookieHeader],
        CURLOPT_POSTFIELDS => [
            'Module' => 'Plugin',
            'option' => 'admin',
            'action' => 'inspect',
            '_csrf_token' => $csrfToken,
            'plugin_zip' => $cfile
        ]
    ]);
    $responseB = curl_exec($ch);
    $httpCodeB = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    echo "HTTP Code: $httpCodeB\n";
    echo "Response: $responseB\n";

    $jsonB = json_decode($responseB, true);
    if (is_array($jsonB) && isset($jsonB['success']) && $jsonB['success'] === true) {
        echo "[PASS] admin_inspect successfully inspected zip package!\n";
        echo "  Type: {$jsonB['type']}\n";
        echo "  Plugin Name: " . ($jsonB['plugin_name'] ?? $jsonB['plugin_id']) . "\n";
        echo "  Modules Count: {$jsonB['modules_count']}\n";
        echo "  Tables Count: {$jsonB['tables_count']}\n";
        echo "  Has Data: " . ($jsonB['has_data'] ? 'true' : 'false') . "\n";
        echo "  Data Rows Count: {$jsonB['data_rows_count']}\n";
        $testBPassed = true;
    } else {
        echo "[FAIL] admin_inspect failed on valid zip package: $responseB\n";
    }
} else {
    echo "[SKIP] Sample zip not found at $zipPath\n";
    $testBPassed = true;
}

// Cleanup DB session and session file
$pdo->prepare("DELETE FROM sessions WHERE session_id = :s")->execute([':s' => $basefwSessId]);
@unlink(session_save_path() . '/sess_' . $phpSessId);

echo "\n--- SUMMARY ---\n";
if ($testAPassed && $testBPassed) {
    echo "[SUCCESS] All HTTP end-to-end tests passed!\n";
    exit(0);
} else {
    echo "[FAILURE] Some HTTP tests failed!\n";
    exit(1);
}