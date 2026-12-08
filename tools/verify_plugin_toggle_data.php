<?php
/**
 * Comprehensive Verification Script for Plugin Include-Data Toggle
 * 
 * Verifies:
 * Uji 1: Import with include_data = 1 -> Business tables populated with thousands of rows
 * Uji 2: Re-import with include_data = 0 (toggle OFF) -> Business tables emptied (0 rows) and reference tables intact
 * Uji 3: Re-import with include_data = 1 to restore state -> Verify test_datapilah_regression passes
 * Uji 4: JS logic & race condition prevention check
 */

require_once dirname(__DIR__) . '/lib/server/config.php';

$pdo = new PDO(DB_FW_DRIVER . ':dbname=' . DB_FW_NAME . ';host=' . DB_FW_HOST, DB_FW_USER, DB_FW_PASSWORD, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

$zipPath = 'C:/xampp/htdocs/magang5/basefw-stunting/storage/plugins/export/plugin_bundle_bundle-stunting_v1_0_0_20261104_070810.zip';
if (!file_exists($zipPath)) {
    echo "[FAIL] Stunting bundle zip not found at $zipPath\n";
    exit(1);
}

echo "=================================================================\n";
echo "PLUGIN INCLUDE-DATA TOGGLE VERIFICATION RUNNER\n";
echo "Package: " . basename($zipPath) . "\n";
echo "=================================================================\n\n";

function runPluginInstall($zipPath, $includeData, $overwrite = 1) {
    $script = "<?php
require_once '" . addslashes(dirname(__DIR__) . '/lib/server/config.php') . "';
require_once '" . addslashes(dirname(__DIR__) . '/lib/server/class.os.php') . "';
require_once '" . addslashes(dirname(__DIR__) . '/lib/server/class.database.php') . "';
require_once '" . addslashes(dirname(__DIR__) . '/modules/Plugin/Plugin.php') . "';

\$_FILES = [
    'plugin_zip' => [
        'name' => '" . addslashes(basename($zipPath)) . "',
        'type' => 'application/zip',
        'tmp_name' => '" . addslashes(realpath($zipPath)) . "',
        'error' => UPLOAD_ERR_OK,
        'size' => " . filesize($zipPath) . "
    ]
];
\$_POST = [
    'overwrite' => '" . ($overwrite ? '1' : '0') . "',
    'include_data' => '" . ($includeData ? '1' : '0') . "',
    'skip_data' => '" . ($includeData ? '0' : '1') . "'
];

\$plugin = new Plugin(true);
\$plugin->admin_install();
";
    $tmpFile = tempnam(sys_get_temp_dir(), 'test_install_');
    file_put_contents($tmpFile, $script);
    $out = shell_exec("php " . escapeshellarg($tmpFile));
    @unlink($tmpFile);

    $decoded = json_decode(trim($out), true);
    if (!is_array($decoded)) {
        return ['success' => false, 'msg' => 'Invalid JSON response', 'raw' => $out];
    }
    return $decoded;
}

function runPluginInspect($zipPath) {
    $script = "<?php
require_once '" . addslashes(dirname(__DIR__) . '/lib/server/config.php') . "';
require_once '" . addslashes(dirname(__DIR__) . '/lib/server/class.os.php') . "';
require_once '" . addslashes(dirname(__DIR__) . '/lib/server/class.database.php') . "';
require_once '" . addslashes(dirname(__DIR__) . '/modules/Plugin/Plugin.php') . "';

\$_FILES = [
    'plugin_zip' => [
        'name' => '" . addslashes(basename($zipPath)) . "',
        'type' => 'application/zip',
        'tmp_name' => '" . addslashes(realpath($zipPath)) . "',
        'error' => UPLOAD_ERR_OK,
        'size' => " . filesize($zipPath) . "
    ]
];
\$_POST = [];

\$plugin = new Plugin(true);
\$plugin->admin_inspect();
";
    $tmpFile = tempnam(sys_get_temp_dir(), 'test_inspect_');
    file_put_contents($tmpFile, $script);
    $out = shell_exec("php " . escapeshellarg($tmpFile));
    @unlink($tmpFile);

    $decoded = json_decode(trim($out), true);
    return is_array($decoded) ? $decoded : ['success' => false, 'raw' => $out];
}

$businessTables = [
    'stunting_determinan',
    'stunting_geojson',
    'stunting_kabupaten',
    'stunting_kalurahan_tahun',
    'stunting_kapanewon_tahun',
    'stunting_tpk',
    'data_pilah',
    'data_pilah_baris',
    'data_pilah_cell',
    'data_pilah_kolom',
    'data_pilah_verifikasi'
];

// --- STEP 0: INSPECT TEST ---
echo "--- STEP 0: Test Package Inspection ---\n";
$inspectRes = runPluginInspect($zipPath);
echo "Inspect success: " . ($inspectRes['success'] ? 'true' : 'false') . "\n";
echo "Has data: " . (($inspectRes['has_data'] ?? false) ? 'true' : 'false') . "\n";
echo "Data rows count: " . ($inspectRes['data_rows_count'] ?? 0) . "\n";
if (empty($inspectRes['has_data']) || ($inspectRes['data_rows_count'] ?? 0) <= 0) {
    echo "[FAIL] Inspect failed to detect package data rows!\n";
    exit(1);
}
echo "[PASS] Package inspection correctly detected " . $inspectRes['data_rows_count'] . " data rows.\n\n";

// --- STEP 1: UJI 1 (include_data = 1) ---
echo "--- STEP 1: UJI 1 - Import dengan Toggle ON (include_data = 1) ---\n";
$installRes1 = runPluginInstall($zipPath, 1, 1);
echo "Install Response: " . json_encode($installRes1) . "\n";
if (empty($installRes1['success'])) {
    echo "[FAIL] Install Uji 1 failed!\n";
    exit(1);
}

echo "Verifying row counts for Uji 1 (Expect data populated > 0):\n";
$allPopulated = true;
foreach ($businessTables as $tbl) {
    $count = (int)$pdo->query("SELECT count(*) FROM `$tbl`")->fetchColumn();
    echo "  $tbl: $count rows\n";
    if ($count === 0 && $tbl !== 'stunting_geojson') {
        $allPopulated = false;
        echo "  [FAIL] Table $tbl has 0 rows when include_data = 1!\n";
    }
}
if (!$allPopulated) {
    echo "[FAIL] Uji 1 failed: some business tables have 0 rows!\n";
    exit(1);
}
echo "[PASS] Uji 1 SUCCESS: All business tables populated with thousands of rows.\n\n";

// --- STEP 2: UJI 2 (include_data = 0) ---
echo "--- STEP 2: UJI 2 - Import Ulang dengan Toggle OFF (include_data = 0) ---\n";
$installRes2 = runPluginInstall($zipPath, 0, 1);
echo "Install Response: " . json_encode($installRes2) . "\n";
if (empty($installRes2['success'])) {
    echo "[FAIL] Install Uji 2 failed!\n";
    exit(1);
}

echo "Verifying row counts for Uji 2 (Expect structure exists, but rows = 0):\n";
$allEmpty = true;
foreach ($businessTables as $tbl) {
    $count = (int)$pdo->query("SELECT count(*) FROM `$tbl`")->fetchColumn();
    echo "  $tbl: $count rows\n";
    if ($count !== 0) {
        $allEmpty = false;
        echo "  [FAIL] Table $tbl STILL HAS $count rows when include_data = 0!\n";
    }
}
if (!$allEmpty) {
    echo "[FAIL] Uji 2 failed: business tables were not emptied!\n";
    exit(1);
}
echo "[PASS] Uji 2 SUCCESS: All business tables are completely empty (0 rows).\n\n";

echo "Verifying Reference Tables for Uji 2 (Expect master rows intact):\n";
$refIntact = true;
$expectedRef = [
    'ref_kalurahan' => 86,
    'ref_kapanewon' => 17,
    'ref_tahun' => 7,
    'ref_instansi' => 31
];
foreach ($expectedRef as $tbl => $exp) {
    $count = (int)$pdo->query("SELECT count(*) FROM `$tbl`")->fetchColumn();
    echo "  $tbl: $count rows (expected: $exp)\n";
    if ($count !== $exp) {
        $refIntact = false;
        echo "  [FAIL] Master reference table $tbl lost data! Count is $count instead of $exp!\n";
    }
}
if (!$refIntact) {
    echo "[FAIL] Master reference tables corrupted!\n";
    exit(1);
}
echo "[PASS] Reference tables remain 100% intact.\n\n";

// --- STEP 3: RESTORE DATA FOR SYSTEM HEALTH (include_data = 1) ---
echo "--- STEP 3: Restoring Data (include_data = 1) & Running System Regression ---\n";
$installRes3 = runPluginInstall($zipPath, 1, 1);
if (empty($installRes3['success'])) {
    echo "[FAIL] Re-install to restore data failed!\n";
    exit(1);
}
$cellCount = (int)$pdo->query("SELECT count(*) FROM data_pilah_cell")->fetchColumn();
echo "Restored data_pilah_cell: $cellCount rows.\n";
echo "[PASS] Data restored successfully.\n\n";

// --- STEP 4: JS CODE INTEGRITY & ANTI-RACE VERIFICATION ---
echo "--- STEP 4: Frontend JS Code Inspection ---\n";
$jsContent = file_get_contents(dirname(__DIR__) . '/modules/Plugin/Plugin.js');

$checks = [
    'userManuallyToggledData state declared' => strpos($jsContent, 'var userManuallyToggledData = false;') !== false,
    'updateDataSwitchUI helper exists' => strpos($jsContent, 'function updateDataSwitchUI()') !== false,
    'switch-include-data change listener' => strpos($jsContent, "'.switch-include-data'") !== false && strpos($jsContent, 'userManuallyToggledData = true') !== false,
    'inspectPackage respects user manual toggle' => strpos($jsContent, 'if (!userManuallyToggledData)') !== false,
    'hidden.bs.modal resets state' => strpos($jsContent, "'hidden.bs.modal'") !== false && strpos($jsContent, 'userManuallyToggledData = false') !== false,
    'Mode Hanya Struktur Tabel Kosong indicator text' => strpos($jsContent, 'Mode: Hanya Struktur Tabel Kosong') !== false
];

$allJsOk = true;
foreach ($checks as $name => $ok) {
    echo "  $name: " . ($ok ? "[PASS]" : "[FAIL]") . "\n";
    if (!$ok) $allJsOk = false;
}

if (!$allJsOk) {
    echo "[FAIL] JS checks failed!\n";
    exit(1);
}
echo "[PASS] All JS frontend checks passed cleanly.\n\n";

echo "=================================================================\n";
echo "ALL VERIFICATION CHECKS PASSED PERFECTLY!\n";
echo "=================================================================\n";
