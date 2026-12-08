<?php
/**
 * Test Suite: FASE 1 Migrasi DataTables Bootstrap 5 Sneat
 * Modul: UserManagement & LoginLock
 */

$rootDir = dirname(__DIR__);
require_once $rootDir . '/lib/server/config.php';
require_once $rootDir . '/lib/server/class.os.php';
require_once $rootDir . '/lib/server/class.database.php';
require_once $rootDir . '/modules/UserManagement/UserManagement.php';
require_once $rootDir . '/modules/LoginLock/LoginLock.php';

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
echo "FASE 1: VERIFIKASI MIGRASI DATATABLES SNEAT BOOTSTRAP 5\n";
echo "====================================================\n\n";

// 1. VERIFIKASI MODUL UserManagement
echo "1. VERIFIKASI MODUL UserManagement\n";
$umHtml = file_get_contents($rootDir . '/modules/UserManagement/UserManagement.html');
$umJs = file_get_contents($rootDir . '/modules/UserManagement/UserManagement.js');

it('UserManagement.html memiliki table #table_users', strpos($umHtml, 'id="table_users"') !== false);
it('UserManagement.html memiliki wrapper table-responsive', strpos($umHtml, 'class="table-responsive text-nowrap"') !== false);
it('UserManagement.html memiliki th-unit-kerja', strpos($umHtml, 'class="th-unit-kerja"') !== false);
it('UserManagement.html TIDAK LAGI memiliki div.table-users placeholder', strpos($umHtml, '<div class="table-users"></div>') === false);
it('UserManagement.html tetap memiliki modal #myModal', strpos($umHtml, 'id="myModal"') !== false);
it('UserManagement.html tetap memiliki modal #groupModal', strpos($umHtml, 'id="groupModal"') !== false);
it('UserManagement.html tetap memiliki modal #passwordModal', strpos($umHtml, 'id="passwordModal"') !== false);
it('UserManagement.html tetap memiliki form-user', strpos($umHtml, 'id="form-user"') !== false);
it('UserManagement.html tetap memiliki form-group', strpos($umHtml, 'id="form-group"') !== false);
it('UserManagement.html tetap memiliki form-password', strpos($umHtml, 'id="form-password"') !== false);

it('UserManagement.js TIDAK LAGI memanggil jsGrid', stripos($umJs, 'jsGrid') === false);
it('UserManagement.js menginisialisasi DataTable pada #table_users', strpos($umJs, 'table_users') !== false && strpos($umJs, 'DataTable(') !== false);
it('UserManagement.js konfigurasi DataTable (destroy, responsive: false, scrollX: true, pageLength: 10, order: [[2, asc]])',
    strpos($umJs, 'destroy: true') !== false &&
    strpos($umJs, 'responsive: false') !== false &&
    strpos($umJs, 'scrollX: true') !== false &&
    strpos($umJs, 'pageLength: 10') !== false &&
    strpos($umJs, "order: [[2, 'asc']]") !== false
);
it('UserManagement.js menggunakan tombol Boxicons mini btn-ts (btEditUser, btPasswordUser, btRemoveUser)',
    strpos($umJs, 'btn-xs btn-primary btEditUser') !== false &&
    strpos($umJs, 'btn-xs btn-warning btPasswordUser') !== false &&
    strpos($umJs, 'btn-xs btn-danger btRemoveUser') !== false
);
it('UserManagement.js mengambil data row via userTable.row',
    strpos($umJs, "userTable.row($(this).closest('tr')).data()") !== false
);
it('UserManagement.js mendukung visibilitas kolom unit_kerja berdasarkan setting',
    strpos($umJs, 'userTable.column(6).visible(unitEnabled)') !== false
);
it('UserManagement.js merender user_groups dengan badge rounded-pill',
    strpos($umJs, 'badge rounded-pill bg-label-primary') !== false
);

// 2. VERIFIKASI MODUL LoginLock
echo "\n2. VERIFIKASI MODUL LoginLock\n";
$llHtml = file_get_contents($rootDir . '/modules/LoginLock/LoginLock.html');
$llJs = file_get_contents($rootDir . '/modules/LoginLock/LoginLock.js');

it('LoginLock.html memiliki table #table_login_lock', strpos($llHtml, 'id="table_login_lock"') !== false);
it('LoginLock.html memiliki wrapper table-responsive', strpos($llHtml, 'class="table-responsive text-nowrap"') !== false);
it('LoginLock.html TIDAK LAGI memiliki div.table-login-lock placeholder', strpos($llHtml, '<div class="table-login-lock"></div>') === false);

it('LoginLock.js TIDAK LAGI memanggil jsGrid', stripos($llJs, 'jsGrid') === false);
it('LoginLock.js menginisialisasi DataTable pada #table_login_lock', strpos($llJs, 'table_login_lock') !== false && strpos($llJs, 'DataTable(') !== false);
it('LoginLock.js memiliki kolom Status dengan badge Terkunci dan Percobaan',
    strpos($llJs, 'bg-label-danger">Terkunci</span>') !== false &&
    strpos($llJs, 'bg-label-warning">Percobaan</span>') !== false
);
it('LoginLock.js memiliki tombol Reset Lock btn-xs btn-danger btn-reset-lock',
    strpos($llJs, 'btn btn-xs btn-label-danger btn-reset-lock') !== false
);
it('LoginLock.js menangani event klik .btn-reset-lock dengan data row dan AJAX reset',
    strpos($llJs, "lockTable.row($(this).closest('tr')).data()") !== false &&
    strpos($llJs, "action: 'reset'") !== false
);
it('LoginLock.js mendukung search DataTables via toolbar',
    strpos($llJs, "lockTable.search(this.value).draw()") !== false
);

// 3. VERIFIKASI ENDPOINT BACKEND (user_list dan lock_list)
echo "\n3. VERIFIKASI ENDPOINT BACKEND (user_list dan lock_list)\n";

$mockSessionId = bin2hex(random_bytes(16));
$cookieKey = defined('COOKIE_KEY') ? COOKIE_KEY : 'basefw_sessid';
$_COOKIE[$cookieKey] = $mockSessionId;

$pdo = new PDO(DB_FW_DRIVER . ':dbname=' . DB_FW_NAME . ';host=' . DB_FW_HOST, DB_FW_USER, DB_FW_PASSWORD, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);
$insertSess = $pdo->prepare("INSERT INTO sessions (session_id, user_id, username, time_login, time_updated, time_logout) VALUES (:s, 'admin', 'admin', NOW(), NOW(), ADDTIME(NOW(), '01:00:00'))");
$insertSess->execute([':s' => $mockSessionId]);

$pdo->exec("CREATE TABLE IF NOT EXISTS `log_login_failed` (
  `id` int NOT NULL AUTO_INCREMENT,
  `datetime` datetime DEFAULT NULL,
  `username` text,
  `password` text,
  `http_client_ip` text,
  `http_x_forwarded_for` text,
  `remote_addr` text,
  `http_user_agent` text,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1");

try {
    $um = new UserManagement();
    ob_start();
    $_GET['par1'] = 'all';
    $um->user_list();
    $umOutput = ob_get_clean();
    $umJson = json_decode($umOutput, true);

    it('UserManagement::user_list mengembalikan JSON valid', is_array($umJson));
    it('UserManagement::user_list mengembalikan struktur result array', isset($umJson['result']) && is_array($umJson['result']));
    if (isset($umJson['result']) && count($umJson['result']) > 0) {
        $firstUser = $umJson['result'][0];
        it('Row user memuat kolom username, nama, email, active',
            isset($firstUser['username']) && isset($firstUser['nama']) && isset($firstUser['email']) && isset($firstUser['active'])
        );
    }
} catch (Throwable $e) {
    it('UserManagement::user_list dieksekusi tanpa error: ' . $e->getMessage(), false);
}

try {
    $ll = new LoginLock();
    ob_start();
    $ll->lock_list();
    $llOutput = ob_get_clean();
    $llJson = json_decode($llOutput, true);

    it('LoginLock::lock_list mengembalikan JSON valid', is_array($llJson));
    it('LoginLock::lock_list mengembalikan success === true', isset($llJson['success']) && $llJson['success'] === true);
    it('LoginLock::lock_list mengembalikan result array', isset($llJson['result']) && is_array($llJson['result']));
    it('LoginLock::lock_list mengembalikan config object (max_failed dan lock_minutes)',
        isset($llJson['config']) && isset($llJson['config']['max_failed']) && isset($llJson['config']['lock_minutes'])
    );
} catch (Throwable $e) {
    it('LoginLock::lock_list dieksekusi tanpa error: ' . $e->getMessage(), false);
}

echo "\n====================================================\n";
echo "HASIL RINGKASAN:\n";
echo "Total Uji : $totalTests\n";
echo "Lulus     : $passedTests\n";
echo "Gagal     : $failedTests\n";
echo "Status    : " . ($failedTests === 0 ? "SEMUA-PENGUJIAN-LULUS" : "ADA-PENGUJIAN-GAGAL") . "\n";
echo "====================================================\n";

exit($failedTests === 0 ? 0 : 1);