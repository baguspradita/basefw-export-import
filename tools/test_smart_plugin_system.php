<?php
/**
 * Test script for Smart Self-Contained Plugin System in basefw-og
 */
require_once dirname(__DIR__) . '/lib/server/config.php';
require_once dirname(__DIR__) . '/lib/server/class.os.php';
require_once dirname(__DIR__) . '/lib/server/class.database.php';
require_once dirname(__DIR__) . '/lib/SettingsHelper.php';
require_once dirname(__DIR__) . '/lib/Security.php';
require_once dirname(__DIR__) . '/modules/ExportPlugin/ExportPlugin.php';
require_once dirname(__DIR__) . '/modules/Plugin/Plugin.php';

$pdo = new PDO(DB_FW_DRIVER . ':dbname=' . DB_FW_NAME . ';host=' . DB_FW_HOST, DB_FW_USER, DB_FW_PASSWORD, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

echo "=======================================================\n";
echo "TEST 1: RUNTIME SELF-HEALING DI SERVICE.PHP\n";
echo "=======================================================\n";

// Pastikan aksi sampleupload_selfHealingVerify belum ada di actions
$pdo->exec("DELETE FROM group_has_actions WHERE module_id = 'sample-upload' AND action_id = 'sampleupload_selfHealingVerify'");
$pdo->exec("DELETE FROM actions WHERE module_id = 'sample-upload' AND action_id = 'sampleupload_selfHealingVerify'");

// Buat sesi admin aktif
$adminSessId = 'testadmin' . bin2hex(random_bytes(8));
$pdo->prepare("INSERT INTO sessions (session_id, user_id, username, time_login, time_updated, time_logout) VALUES (:s, 'admin', 'admin', NOW(), NOW(), ADDTIME(NOW(), '01:00:00'))")->execute([':s' => $adminSessId]);

$cookieKey = defined('COOKIE_KEY') ? COOKIE_KEY : 'basefw_sessid';

// Buat mock script runner untuk service.php
$testServiceRunner = function($sessId, $module, $option, $action) use ($cookieKey) {
    $script = "
        @session_start();
        \$_COOKIE['$cookieKey'] = '$sessId';
        \$_POST['Module'] = '$module';
        \$_POST['option'] = '$option';
        \$_POST['action'] = '$action';
        \$_SERVER['REQUEST_METHOD'] = 'POST';
        \$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        require '" . addslashes(dirname(__DIR__) . '/lib/Security.php') . "';
        \$token = Security::csrfToken();
        \$_POST['_csrf_token'] = \$token;
        \$_SERVER['HTTP_X_CSRF_TOKEN'] = \$token;
        require '" . addslashes(dirname(__DIR__) . '/service.php') . "';
    ";
    $tmpFile = tempnam(sys_get_temp_dir(), 'test_srv_');
    file_put_contents($tmpFile, "<?php $script");
    $output = shell_exec("php " . escapeshellarg($tmpFile));
    @unlink($tmpFile);
    return $output;
};

$out1 = $testServiceRunner($adminSessId, 'SampleUpload', 'sampleupload', 'selfHealingVerify');
echo "Admin Call Output: " . trim($out1) . "\n";

$stmtCek = $pdo->prepare("SELECT * FROM actions WHERE module_id = 'sample-upload' AND action_id = 'sampleupload_selfHealingVerify'");
$stmtCek->execute();
$actRow = $stmtCek->fetch(PDO::FETCH_ASSOC);

$stmtGha = $pdo->prepare("SELECT * FROM group_has_actions WHERE group_id = 'admin' AND module_id = 'sample-upload' AND action_id = 'sampleupload_selfHealingVerify'");
$stmtGha->execute();
$ghaRow = $stmtGha->fetch(PDO::FETCH_ASSOC);

if (strpos($out1, 'self_healing_verified') !== false && $actRow && $ghaRow) {
    echo "[PASS] Self-Healing Admin SUKSES: method dieksekusi dan auto-terdaftar di actions & group_has_actions!\n";
} else {
    echo "[FAIL] Self-Healing Admin GAGAL!\n";
    exit(1);
}

// Test Non-Admin (User tanpa grup admin)
$pdo->exec("DELETE FROM group_has_actions WHERE module_id = 'sample-upload' AND action_id = 'sampleupload_selfHealingVerify'");
$pdo->exec("DELETE FROM actions WHERE module_id = 'sample-upload' AND action_id = 'sampleupload_selfHealingVerify'");

// Buat non-admin user & session
$pdo->exec("INSERT IGNORE INTO users (user_id, username, password, nama, email, isadmin, active) VALUES ('testuser', 'testuser', 'dummy', 'Test User', 'test@test.com', 0, 1)");
$userSessId = 'testuser' . bin2hex(random_bytes(8));
$pdo->prepare("INSERT INTO sessions (session_id, user_id, username, time_login, time_updated, time_logout) VALUES (:s, 'testuser', 'testuser', NOW(), NOW(), ADDTIME(NOW(), '01:00:00'))")->execute([':s' => $userSessId]);

$out2 = $testServiceRunner($userSessId, 'SampleUpload', 'sampleupload', 'selfHealingVerify');
echo "Non-Admin Call Output: " . trim($out2) . "\n";
if (strpos($out2, 'belum terdaftar') !== false) {
    echo "[PASS] Non-Admin ditolak dengan benar ('belum terdaftar')!\n";
} else {
    echo "[FAIL] Non-Admin proteksi gagal!\n";
    exit(1);
}

// Clean up test action
$pdo->exec("DELETE FROM group_has_actions WHERE module_id = 'sample-upload' AND action_id = 'sampleupload_selfHealingVerify'");
$pdo->exec("DELETE FROM actions WHERE module_id = 'sample-upload' AND action_id = 'sampleupload_selfHealingVerify'");
$pdo->prepare("DELETE FROM sessions WHERE session_id IN (:s1, :s2)")->execute([':s1' => $adminSessId, ':s2' => $userSessId]);
$pdo->exec("DELETE FROM users WHERE user_id = 'testuser'");

echo "\n=======================================================\n";
echo "TEST 2: SMART EXPORTER DI EXPORTPLUGIN.PHP\n";
echo "=======================================================\n";

// Buat Dummy Module dengan:
// 1. Dependensi file tools/stunting/test_dummy_extra.php
// 2. Pemanggilan stored function genQueryDataPilah & getCellValue
// 3. Controller method admin_unregisteredSecretMethod() yang belum ada di actions
// 4. Folder upload 'upload/test-dummy-uploads/'
$projectRoot = dirname(__DIR__);
$dummyModDir = $projectRoot . '/modules/DummyPlugin';
if (!is_dir($dummyModDir)) {
    @mkdir($dummyModDir, 0777, true);
}

// Buat external dependency file di tools/stunting/test_dummy_extra.php
$extraFileDir = $projectRoot . '/tools/stunting';
if (!is_dir($extraFileDir)) {
    @mkdir($extraFileDir, 0777, true);
}
$extraFilePath = $extraFileDir . '/test_dummy_extra.php';
file_put_contents($extraFilePath, "<?php\n// Test Extra File Dependency\nfunction dummy_extra_helper() { return 'extra_ok'; }\n");

// Buat berkas PHP DummyPlugin
$dummyPhp = <<<'EOD'
<?php
require_once dirname(dirname(__DIR__)) . '/tools/stunting/test_dummy_extra.php';

class DummyPlugin extends Database
{
    private $uploadDir = 'upload/test-dummy-uploads/';

    public function admin_list()
    {
        $sql = "SELECT genQueryDataPilah('ST91', 2024, 2025)";
        echo json_encode(array('success' => true));
    }

    public function admin_unregisteredSecretMethod()
    {
        echo json_encode(array('success' => true, 'secret' => 'revealed'));
    }
}
EOD;

file_put_contents($dummyModDir . '/DummyPlugin.php', $dummyPhp);
file_put_contents($dummyModDir . '/DummyPlugin.js', '// DummyPlugin JS');
file_put_contents($dummyModDir . '/DummyPlugin.html', '<div>DummyPlugin HTML</div>');

// Daftarkan sementara DummyPlugin ke tabel modules (TETAPI TANPA mendaftarkan admin_unregisteredSecretMethod ke actions!)
$pdo->exec("
    INSERT INTO modules (module_id, module, name, description, menu, iconcls, icon, active, onmenu, onview)
    VALUES ('dummyplugin', 'DummyPlugin', 'Dummy Plugin Test', 'Modul Uji Smart Exporter', '030;Administrator/', 'angle-double-right', 'extension', 1, 1, 'tabpanel')
    ON DUPLICATE KEY UPDATE module=VALUES(module), name=VALUES(name)
");
// Hanya daftarkan admin_list ke actions, jangan daftarkan admin_unregisteredSecretMethod!
$pdo->exec("DELETE FROM actions WHERE module_id = 'dummyplugin'");
$pdo->exec("INSERT INTO actions (module_id, action_id, `option`, `action`, description, log) VALUES ('dummyplugin', 'admin_list', 'admin', 'list', 'Dummy list', 0)");

// Jalankan buildSinglePackage via ExportPlugin
$buildSessId = 'sessbuild' . bin2hex(random_bytes(8));
$pdo->prepare("INSERT INTO sessions (session_id, user_id, username, time_login, time_updated, time_logout) VALUES (:s, 'admin', 'admin', NOW(), NOW(), ADDTIME(NOW(), '01:00:00'))")->execute([':s' => $buildSessId]);

$buildScript = "
    require_once '" . addslashes(dirname(__DIR__) . '/lib/server/config.php') . "';
    require_once '" . addslashes(dirname(__DIR__) . '/lib/server/class.os.php') . "';
    require_once '" . addslashes(dirname(__DIR__) . '/lib/server/class.database.php') . "';
    require_once '" . addslashes(dirname(__DIR__) . '/modules/ExportPlugin/ExportPlugin.php') . "';
    \$_COOKIE['$cookieKey'] = '$buildSessId';
    \$_POST['export_mode'] = 'single';
    \$_POST['module'] = 'dummyplugin';
    \$ep = new ExportPlugin();
    \$ep->admin_buildPackage();
";
$tmpBuildFile = tempnam(sys_get_temp_dir(), 'test_build_');
file_put_contents($tmpBuildFile, "<?php $buildScript");
$buildOut = shell_exec("php " . escapeshellarg($tmpBuildFile));
@unlink($tmpBuildFile);

echo "Build Package Output: " . trim($buildOut) . "\n";
$buildRes = json_decode($buildOut, true);
if (!$buildRes || empty($buildRes['success'])) {
    echo "[FAIL] Export DummyPlugin gagal!\n";
    exit(1);
}

$zipFileName = $buildRes['file_name'];
$zipFullPath = $projectRoot . '/storage/plugins/export/' . $zipFileName;

if (!file_exists($zipFullPath)) {
    echo "[FAIL] File ZIP hasil export tidak ditemukan: $zipFullPath\n";
    exit(1);
}

// Buka dan periksa isi ZIP
$zip = new ZipArchive();
if ($zip->open($zipFullPath) !== true) {
    echo "[FAIL] Gagal membuka ZIP hasil export!\n";
    exit(1);
}

// 1. Cek plugin.json
$manifestJson = $zip->getFromName('plugin.json');
$manifest = json_decode($manifestJson, true);
echo "Manifest extra_files: " . json_encode($manifest['extra_files'] ?? array()) . "\n";
echo "Manifest required_directories: " . json_encode($manifest['required_directories'] ?? array()) . "\n";

$hasExtraInManifest = in_array('tools/stunting/test_dummy_extra.php', $manifest['extra_files'] ?? array(), true);
$hasUploadInManifest = in_array('upload/test-dummy-uploads', $manifest['required_directories'] ?? array(), true);

if ($hasExtraInManifest && $hasUploadInManifest) {
    echo "[PASS] plugin.json memuat extra_files dan required_directories dengan tepat!\n";
} else {
    echo "[FAIL] plugin.json tidak memuat extra_files atau required_directories!\n";
    exit(1);
}

// 2. Cek ZIP entries
$hasExtraInZip = ($zip->locateName('extra_files/tools/stunting/test_dummy_extra.php') !== false);
if ($hasExtraInZip) {
    echo "[PASS] Berkas extra_files/tools/stunting/test_dummy_extra.php ada di dalam ZIP!\n";
} else {
    echo "[FAIL] Berkas extra_files tidak ditemukan di dalam ZIP!\n";
    exit(1);
}

// 3. Cek install.sql
$installSql = $zip->getFromName('install.sql');
$hasStoredFuncInSql = (strpos($installSql, 'genQueryDataPilah') !== false && strpos($installSql, 'DELIMITER $$') !== false);
$hasActionInSql = (strpos($installSql, 'admin_unregisteredSecretMethod') !== false);

if ($hasStoredFuncInSql) {
    echo "[PASS] install.sql memuat DDL Stored Function genQueryDataPilah dengan format DELIMITER $$!\n";
} else {
    echo "[FAIL] install.sql tidak memuat DDL Stored Function!\n";
    exit(1);
}

if ($hasActionInSql) {
    echo "[PASS] install.sql memuat query INSERT INTO actions untuk method controller admin_unregisteredSecretMethod!\n";
} else {
    echo "[FAIL] install.sql tidak memuat method controller yang dipindai!\n";
    exit(1);
}

$zip->close();

echo "\n=======================================================\n";
echo "TEST 3: AUTO-PROVISIONING & EXTRA FILES IMPORTER (PLUGIN.PHP)\n";
echo "=======================================================\n";

// Bersihkan kondisi lingkungan sebelum impor:
// Hapus file tools/stunting/test_dummy_extra.php
@unlink($extraFilePath);
// Hapus folder upload jika ada
$dummyUploadDir = $projectRoot . '/upload/test-dummy-uploads';
if (is_dir($dummyUploadDir)) {
    @unlink($dummyUploadDir . '/index.html');
    @rmdir($dummyUploadDir);
}
// Hapus record dari database
$pdo->exec("DELETE FROM group_has_actions WHERE module_id = 'dummyplugin'");
$pdo->exec("DELETE FROM actions WHERE module_id = 'dummyplugin'");
$pdo->exec("DELETE FROM group_has_modules WHERE module_id = 'dummyplugin'");
$pdo->exec("DELETE FROM modules WHERE module_id = 'dummyplugin'");
$pdo->exec("DELETE FROM installed_plugins WHERE plugin_id = 'dummyplugin'");

// Pastikan sebelum instal: file ekstra belum ada, folder upload belum ada, action belum ada
if (file_exists($extraFilePath)) {
    echo "[FAIL] Gagal mereset extraFilePath sebelum instal!\n";
    exit(1);
}
if (is_dir($dummyUploadDir)) {
    echo "[FAIL] Gagal mereset dummyUploadDir sebelum instal!\n";
    exit(1);
}

// Jalankan admin_install via mock upload file ZIP
$installScript = "
    require_once '" . addslashes(dirname(__DIR__) . '/lib/server/config.php') . "';
    require_once '" . addslashes(dirname(__DIR__) . '/lib/server/class.os.php') . "';
    require_once '" . addslashes(dirname(__DIR__) . '/lib/server/class.database.php') . "';
    require_once '" . addslashes(dirname(__DIR__) . '/modules/Plugin/Plugin.php') . "';
    \$_FILES['plugin_zip'] = array(
        'name' => '" . addslashes($zipFileName) . "',
        'type' => 'application/zip',
        'tmp_name' => '" . addslashes($zipFullPath) . "',
        'error' => UPLOAD_ERR_OK,
        'size' => " . filesize($zipFullPath) . "
    );
    \$_COOKIE['$cookieKey'] = '$buildSessId';
    \$_POST['overwrite'] = 1;
    \$p = new Plugin();
    \$p->admin_install();
";
$tmpInstallFile = tempnam(sys_get_temp_dir(), 'test_inst_');
file_put_contents($tmpInstallFile, "<?php $installScript");
$installOut = shell_exec("php " . escapeshellarg($tmpInstallFile));
@unlink($tmpInstallFile);

echo "Install Plugin Output: " . trim($installOut) . "\n";
$installRes = json_decode($installOut, true);
if (!$installRes || empty($installRes['success'])) {
    echo "[FAIL] admin_install DummyPlugin gagal: $installOut\n";
    exit(1);
}

// 1. Verifikasi ekstraksi berkas ekstra ke root project
if (file_exists($extraFilePath)) {
    $extraContent = file_get_contents($extraFilePath);
    if (strpos($extraContent, 'dummy_extra_helper') !== false) {
        echo "[PASS] Berkas ekstra tools/stunting/test_dummy_extra.php berhasil diekstrak ke root project!\n";
    } else {
        echo "[FAIL] Konten berkas ekstra tidak sesuai!\n";
        exit(1);
    }
} else {
    echo "[FAIL] Berkas ekstra tidak diekstrak ke root project!\n";
    exit(1);
}

// 2. Verifikasi auto-provisioning direktori upload
if (is_dir($dummyUploadDir)) {
    echo "[PASS] Direktori upload 'upload/test-dummy-uploads' otomatis dibuat!\n";
} else {
    echo "[FAIL] Direktori upload tidak dibuat!\n";
    exit(1);
}

// 3. Verifikasi auto-discovery seluruh aksi controller di DB
$stmtCekAction = $pdo->prepare("SELECT * FROM actions WHERE module_id = 'dummyplugin' AND action_id = 'admin_unregisteredSecretMethod'");
$stmtCekAction->execute();
$secActRow = $stmtCekAction->fetch(PDO::FETCH_ASSOC);

$stmtCekGha = $pdo->prepare("SELECT * FROM group_has_actions WHERE group_id = 'admin' AND module_id = 'dummyplugin' AND action_id = 'admin_unregisteredSecretMethod'");
$stmtCekGha->execute();
$secGhaRow = $stmtCekGha->fetch(PDO::FETCH_ASSOC);

if ($secActRow && $secGhaRow) {
    echo "[PASS] Method controller admin_unregisteredSecretMethod otomatis terdaftar di tabel actions & group_has_actions!\n";
} else {
    echo "[FAIL] Auto-discovery method controller tidak terdaftar di DB!\n";
    exit(1);
}

// Bersihkan data dummy test
@unlink($extraFilePath);
if (is_dir($dummyUploadDir)) {
    @unlink($dummyUploadDir . '/index.html');
    @rmdir($dummyUploadDir);
}
@unlink($zipFullPath);
$pdo->exec("DELETE FROM group_has_actions WHERE module_id = 'dummyplugin'");
$pdo->exec("DELETE FROM actions WHERE module_id = 'dummyplugin'");
$pdo->exec("DELETE FROM group_has_modules WHERE module_id = 'dummyplugin'");
$pdo->exec("DELETE FROM modules WHERE module_id = 'dummyplugin'");
$pdo->exec("DELETE FROM installed_plugins WHERE plugin_id = 'dummyplugin'");
// Hapus folder modul dummy
array_map('unlink', glob("$dummyModDir/*"));
@rmdir($dummyModDir);

echo "\n=======================================================\n";
echo "SEMUA PENGUJIAN SMART PLUGIN SYSTEM 100% SUKSES (PASS)!\n";
echo "=======================================================\n";
