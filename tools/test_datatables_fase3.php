<?php
/**
 * Test Suite: FASE 3 Migrasi DataTables Bootstrap 5 Sneat
 * Modul: CodeModule & SampleModule, Pembersihan Asset jsGrid, & Regresi
 */

$rootDir = dirname(__DIR__);
require_once $rootDir . '/lib/server/config.php';
require_once $rootDir . '/lib/server/class.os.php';
require_once $rootDir . '/lib/server/class.database.php';
require_once $rootDir . '/modules/CodeModule/CodeModule.php';
require_once $rootDir . '/modules/SampleModule/SampleModule.php';

$totalTests = 0;
$passedTests = 0;
$failedTests = 0;

function it($description, $condition) {
    global $totalTests, $passedTests, $failedTests;
    $totalTests++;
    if ($condition) {
        $passedTests++;
        echo "  [PASS] $description\n";
    } else {
        $failedTests++;
        echo "  [FAIL] $description\n";
    }
}

echo "====================================================\n";
echo "FASE 3: VERIFIKASI MIGRASI DATATABLES SNEAT BOOTSTRAP 5\n";
echo "====================================================\n\n";

// 1. VERIFIKASI MODUL CodeModule
echo "1. VERIFIKASI MODUL CodeModule\n";
$cmHtml = file_get_contents($rootDir . '/modules/CodeModule/CodeModule.html');
$cmJs = file_get_contents($rootDir . '/modules/CodeModule/CodeModule.js');

it('CodeModule.html memiliki table #table_modules', strpos($cmHtml, 'id="table_modules"') !== false);
it('CodeModule.html memiliki table #table_actions', strpos($cmHtml, 'id="table_actions"') !== false);
it('CodeModule.html memiliki wrapper table-responsive', strpos($cmHtml, 'class="table-responsive text-nowrap"') !== false);
it('CodeModule.html TIDAK LAGI memiliki div.table-modules placeholder', strpos($cmHtml, '<div class="table-modules') === false);
it('CodeModule.html TIDAK LAGI memiliki div.table-actions placeholder', strpos($cmHtml, '<div class="table-actions') === false);
it('CodeModule.html memiliki toolbar tombol Tambah Modul (btn-add-module)', strpos($cmHtml, 'btn-add-module') !== false);
it('CodeModule.html memiliki toolbar tombol Refresh Modul (btn-refresh-modules)', strpos($cmHtml, 'btn-refresh-modules') !== false);
it('CodeModule.html memiliki toolbar input search-module', strpos($cmHtml, 'search-module') !== false);
it('CodeModule.html memiliki toolbar tombol Tambah Aksi (btn-add-action)', strpos($cmHtml, 'btn-add-action') !== false);
it('CodeModule.html memiliki toolbar tombol Refresh Aksi (btn-refresh-actions)', strpos($cmHtml, 'btn-refresh-actions') !== false);
it('CodeModule.html memiliki toolbar input search-action', strpos($cmHtml, 'search-action') !== false);
it('CodeModule.html memiliki modal #modal_code_module', strpos($cmHtml, 'id="modal_code_module"') !== false);
it('CodeModule.html memiliki modal #modal_code_action', strpos($cmHtml, 'id="modal_code_action"') !== false);
it('CodeModule.html memiliki form #form_code_module dengan field lengkap',
    strpos($cmHtml, 'id="form_code_module"') !== false &&
    strpos($cmHtml, 'name="module_id"') !== false &&
    strpos($cmHtml, 'name="module"') !== false &&
    strpos($cmHtml, 'name="name"') !== false &&
    strpos($cmHtml, 'name="description"') !== false &&
    strpos($cmHtml, 'name="menu"') !== false &&
    strpos($cmHtml, 'name="icon"') !== false &&
    strpos($cmHtml, 'name="iconcls"') !== false &&
    strpos($cmHtml, 'name="active"') !== false &&
    strpos($cmHtml, 'name="onmenu"') !== false
);
it('CodeModule.html memiliki form #form_code_action dengan field lengkap',
    strpos($cmHtml, 'id="form_code_action"') !== false &&
    strpos($cmHtml, 'id="action_module_id_input"') !== false &&
    strpos($cmHtml, 'name="action_id"') !== false &&
    strpos($cmHtml, 'name="option"') !== false &&
    strpos($cmHtml, 'name="action"') !== false &&
    strpos($cmHtml, 'name="log"') !== false
);

it('CodeModule.js TIDAK LAGI memanggil jsGrid', stripos($cmJs, 'jsGrid') === false);
it('CodeModule.js menginisialisasi DataTable pada #table_modules', strpos($cmJs, '#table_modules') !== false && strpos($cmJs, 'DataTable(') !== false);
it('CodeModule.js menginisialisasi DataTable pada #table_actions', strpos($cmJs, '#table_actions') !== false && strpos($cmJs, 'DataTable(') !== false);
it('CodeModule.js memiliki tombol Edit Modul btn-xs btn-primary btn-edit-module', strpos($cmJs, 'btn-xs btn-primary btn-edit-module') !== false);
it('CodeModule.js memiliki tombol Edit Aksi btn-xs btn-primary btn-edit-action', strpos($cmJs, 'btn-xs btn-primary btn-edit-action') !== false);
it('CodeModule.js menangani event klik row #table_modules untuk loadActions dan highlight baris aktif',
    strpos($cmJs, 'loadActions') !== false &&
    (strpos($cmJs, 'table-primary') !== false || strpos($cmJs, 'selected') !== false)
);
it('CodeModule.js memperbarui judul/subtitle aksi dinamis saat row diklik',
    strpos($cmJs, 'card-title-action') !== false &&
    strpos($cmJs, 'card-subtitle-action') !== false
);
it('CodeModule.js menangani AJAX insert_module dan module_edit via modal',
    strpos($cmJs, "action: 'module'") !== false &&
    strpos($cmJs, "action: 'edit'") !== false
);
it('CodeModule.js menangani AJAX insert_action dan action_edit via modal',
    strpos($cmJs, "action: 'action'") !== false
);
it('CodeModule.js mendukung search DataTables via toolbar',
    strpos($cmJs, 'modulesTable.search') !== false &&
    strpos($cmJs, 'actionsTable.search') !== false
);

// 2. VERIFIKASI MODUL SampleModule
echo "\n2. VERIFIKASI MODUL SampleModule\n";
$smHtml = file_get_contents($rootDir . '/modules/SampleModule/SampleModule.html');
$smJs = file_get_contents($rootDir . '/modules/SampleModule/SampleModule.js');

it('SampleModule.html memiliki table #table_sample_modules', strpos($smHtml, 'id="table_sample_modules"') !== false);
it('SampleModule.html memiliki wrapper table-responsive', strpos($smHtml, 'class="table-responsive text-nowrap"') !== false);
it('SampleModule.html TIDAK LAGI memiliki div.table-modules placeholder', strpos($smHtml, '<div class="table table-modules">') === false);
it('SampleModule.html tetap memiliki tombol trigger window demo (btnModal)', strpos($smHtml, 'btnModal') !== false);

it('SampleModule.js TIDAK LAGI memanggil jsGrid', stripos($smJs, 'jsGrid') === false);
it('SampleModule.js menginisialisasi DataTable pada #table_sample_modules', strpos($smJs, '#table_sample_modules') !== false && strpos($smJs, 'DataTable(') !== false);
it('SampleModule.js memiliki kolom Status badge Aktif dan Nonaktif',
    strpos($smJs, 'bg-label-success">Aktif</span>') !== false &&
    strpos($smJs, 'bg-label-secondary">Nonaktif</span>') !== false
);
it('SampleModule.js memiliki tombol Window Demo pada baris data', strpos($smJs, 'btn-demo-window') !== false);
it('SampleModule.js menangani pembukaan window demo SampleWindow', strpos($smJs, "MyApp.openModuleWindow('sample-window'") !== false);
it('SampleModule.js tetap memuat data combobox modules dan actions',
    strpos($smJs, 'PUBLIC') !== false &&
    strpos($smJs, 'moduleList') !== false &&
    strpos($smJs, 'actionList') !== false
);
it('SampleModule.js mendukung search DataTables via toolbar', strpos($smJs, 'sampleTable.search') !== false);

// 3. VERIFIKASI PEMBERSIHAN ASSET JSGRID
echo "\n3. VERIFIKASI PEMBERSIHAN ASSET JSGRID\n";
$dashboardHtml = file_get_contents($rootDir . '/template/sneat-1.0.0/dashboard.html');
$mainJs = file_get_contents($rootDir . '/app/main.js');

it('dashboard.html TIDAK LAGI menyertakan plugins/jsgrid/jsgrid.min.css', strpos($dashboardHtml, 'plugins/jsgrid/jsgrid.min.css') === false);
it('dashboard.html TIDAK LAGI menyertakan plugins/jsgrid/jsgrid-theme.min.css', strpos($dashboardHtml, 'plugins/jsgrid/jsgrid-theme.min.css') === false);
it('dashboard.html TIDAK LAGI menyertakan plugins/jsgrid/jsgrid.min.js', strpos($dashboardHtml, 'plugins/jsgrid/jsgrid.min.js') === false);
it('app/main.js tidak lagi memuat extend.jsgrid.js', strpos($mainJs, 'extend.jsgrid.js') === false);

// Scan seluruh modules untuk memastikan 0 panggilan .jsGrid(
$moduleFiles = glob($rootDir . '/modules/*/*.{js,html}', GLOB_BRACE);
$jsGridFoundInModules = false;
foreach ($moduleFiles as $mf) {
    $content = file_get_contents($mf);
    if (stripos($content, '.jsGrid(') !== false) {
        $jsGridFoundInModules = true;
        break;
    }
}
it('Seluruh file di modules/ TIDAK ADA YANG MEMANGGIL .jsGrid(', !$jsGridFoundInModules);

// 4. VERIFIKASI ENDPOINT BACKEND
echo "\n4. VERIFIKASI ENDPOINT BACKEND\n";

$mockSessionId = bin2hex(random_bytes(16));
$cookieKey = defined('COOKIE_KEY') ? COOKIE_KEY : 'basefw_sessid';
$_COOKIE[$cookieKey] = $mockSessionId;

$pdo = new PDO(DB_FW_DRIVER . ':dbname=' . DB_FW_NAME . ';host=' . DB_FW_HOST, DB_FW_USER, DB_FW_PASSWORD, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);
$insertSess = $pdo->prepare("INSERT INTO sessions (session_id, user_id, username, time_login, time_updated, time_logout) VALUES (:s, 'admin', 'admin', NOW(), NOW(), ADDTIME(NOW(), '01:00:00'))");
$insertSess->execute([':s' => $mockSessionId]);

// 4.1 Endpoint CodeModule::module_list
try {
    $cm = new CodeModule();
    ob_start();
    $cm->module_list();
    $cmOut = ob_get_clean();
    $cmJson = json_decode($cmOut, true);

    it('CodeModule::module_list mengembalikan JSON valid', is_array($cmJson));
    it('CodeModule::module_list mengembalikan result array', isset($cmJson['result']) && is_array($cmJson['result']));
    if (isset($cmJson['result']) && count($cmJson['result']) > 0) {
        $firstMod = $cmJson['result'][0];
        it('Row module memuat field module_id, module, name, active, onmenu',
            isset($firstMod['module_id']) && isset($firstMod['module']) && isset($firstMod['name']) &&
            isset($firstMod['active']) && isset($firstMod['onmenu'])
        );
    }
} catch (Throwable $e) {
    it('CodeModule::module_list dieksekusi tanpa error: ' . $e->getMessage(), false);
}

// 4.2 Endpoint CodeModule::action_list
try {
    $cm = new CodeModule();
    ob_start();
    $_GET['par1'] = 'code-module';
    $cm->action_list();
    $actOut = ob_get_clean();
    $actJson = json_decode($actOut, true);

    it('CodeModule::action_list mengembalikan JSON valid', is_array($actJson));
    it('CodeModule::action_list mengembalikan result array', isset($actJson['result']) && is_array($actJson['result']));
} catch (Throwable $e) {
    it('CodeModule::action_list dieksekusi tanpa error: ' . $e->getMessage(), false);
}

// 4.3 Endpoint SampleModule::sample_list
try {
    $sm = new SampleModule();
    ob_start();
    $sm->sample_list();
    $smOut = ob_get_clean();
    $smJson = json_decode($smOut, true);

    it('SampleModule::sample_list mengembalikan JSON valid', is_array($smJson));
    it('SampleModule::sample_list mengembalikan result array', isset($smJson['result']) && is_array($smJson['result']));
} catch (Throwable $e) {
    it('SampleModule::sample_list dieksekusi tanpa error: ' . $e->getMessage(), false);
}

// 4.4 Endpoint SampleModule::PUBLIC_moduleList & PUBLIC_actionList
try {
    $sm = new SampleModule();
    ob_start();
    $sm->PUBLIC_moduleList();
    $pModOut = ob_get_clean();
    $pModJson = json_decode($pModOut, true);

    it('SampleModule::PUBLIC_moduleList mengembalikan JSON valid', is_array($pModJson));
    it('SampleModule::PUBLIC_moduleList mengembalikan result array', isset($pModJson['result']) && is_array($pModJson['result']));

    ob_start();
    $sm->PUBLIC_actionList();
    $pActOut = ob_get_clean();
    $pActJson = json_decode($pActOut, true);

    it('SampleModule::PUBLIC_actionList mengembalikan JSON valid', is_array($pActJson));
    it('SampleModule::PUBLIC_actionList mengembalikan result array', isset($pActJson['result']) && is_array($pActJson['result']));
} catch (Throwable $e) {
    it('SampleModule public methods dieksekusi tanpa error: ' . $e->getMessage(), false);
}

echo "\n====================================================\n";
echo "HASIL RINGKASAN:\n";
echo "Total Uji : $totalTests\n";
echo "Lulus     : $passedTests\n";
echo "Gagal     : $failedTests\n";
echo "Status    : " . ($failedTests === 0 ? "SEMUA-PENGUJIAN-LULUS" : "ADA-PENGUJIAN-GAGAL") . "\n";
echo "====================================================\n";

exit($failedTests === 0 ? 0 : 1);
