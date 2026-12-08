<?php
/**
 * Test Suite: FASE 2 Migrasi DataTables Bootstrap 5 Sneat
 * Modul: ApiClient, ApiRegistry, ApiLog
 */

$rootDir = dirname(__DIR__);
require_once $rootDir . '/lib/server/config.php';
require_once $rootDir . '/lib/server/class.os.php';
require_once $rootDir . '/lib/server/class.database.php';
require_once $rootDir . '/modules/ApiClient/ApiClient.php';
require_once $rootDir . '/modules/ApiRegistry/ApiRegistry.php';
require_once $rootDir . '/modules/ApiLog/ApiLog.php';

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
echo "FASE 2: VERIFIKASI MIGRASI DATATABLES SNEAT BOOTSTRAP 5\n";
echo "====================================================\n\n";

// 1. VERIFIKASI MODUL ApiClient
echo "1. VERIFIKASI MODUL ApiClient\n";
$acHtml = file_get_contents($rootDir . '/modules/ApiClient/ApiClient.html');
$acJs = file_get_contents($rootDir . '/modules/ApiClient/ApiClient.js');

it('ApiClient.html memiliki table #table_api_client', strpos($acHtml, 'id="table_api_client"') !== false);
it('ApiClient.html memiliki table #table_api_log', strpos($acHtml, 'id="table_api_log"') !== false);
it('ApiClient.html memiliki wrapper table-responsive', strpos($acHtml, 'class="table-responsive text-nowrap"') !== false);
it('ApiClient.html TIDAK LAGI memiliki div.table-api-client placeholder', strpos($acHtml, '<div class="table-api-client"></div>') === false);
it('ApiClient.html TIDAK LAGI memiliki div.table-api-log placeholder', strpos($acHtml, '<div class="table-api-log"></div>') === false);
it('ApiClient.html tetap memiliki modal .api-client-modal', strpos($acHtml, 'class="modal fade api-client-modal"') !== false);
it('ApiClient.html tetap memiliki banner alert key .api-key-alert', strpos($acHtml, 'class="api-key-alert alert alert-warning d-none"') !== false);

it('ApiClient.js TIDAK LAGI memanggil jsGrid', stripos($acJs, 'jsGrid') === false);
it('ApiClient.js menginisialisasi DataTable pada #table_api_client', strpos($acJs, '#table_api_client') !== false && strpos($acJs, 'DataTable(') !== false);
it('ApiClient.js menginisialisasi DataTable pada #table_api_log', strpos($acJs, '#table_api_log') !== false && strpos($acJs, 'DataTable(') !== false);
it('ApiClient.js memiliki tombol Edit btn-xs btn-primary btn-edit-client', strpos($acJs, 'btn-xs btn-primary btn-edit-client') !== false);
it('ApiClient.js memiliki tombol Regenerate Key btn-xs btn-warning btn-regenerate-client', strpos($acJs, 'btn-xs btn-warning btn-regenerate-client') !== false);
it('ApiClient.js mengambil data row via clientTable.row', strpos($acJs, "clientTable.row($(this).closest('tr')).data()") !== false);
it('ApiClient.js menangani event shown.bs.tab untuk columns.adjust()', strpos($acJs, 'columns.adjust()') !== false && strpos($acJs, 'shown.bs.tab') !== false);

// 2. VERIFIKASI MODUL ApiRegistry
echo "\n2. VERIFIKASI MODUL ApiRegistry\n";
$arHtml = file_get_contents($rootDir . '/modules/ApiRegistry/ApiRegistry.html');
$arJs = file_get_contents($rootDir . '/modules/ApiRegistry/ApiRegistry.js');

it('ApiRegistry.html memiliki table #table_api_registry', strpos($arHtml, 'id="table_api_registry"') !== false);
it('ApiRegistry.html memiliki wrapper table-responsive', strpos($arHtml, 'class="table-responsive text-nowrap"') !== false);
it('ApiRegistry.html TIDAK LAGI memiliki div.table-api-registry placeholder', strpos($arHtml, '<div class="table-api-registry"></div>') === false);

it('ApiRegistry.js TIDAK LAGI memanggil jsGrid', stripos($arJs, 'jsGrid') === false);
it('ApiRegistry.js menginisialisasi DataTable pada #table_api_registry', strpos($arJs, '#table_api_registry') !== false && strpos($arJs, 'DataTable(') !== false);
it('ApiRegistry.js memiliki badge method warna', strpos($arJs, 'methodBadge') !== false);
it('ApiRegistry.js memiliki badge Akses Public (hijau) dan API Key Required (biru)',
    strpos($arJs, 'bg-label-primary') !== false &&
    strpos($arJs, 'API Key Required') !== false &&
    strpos($arJs, 'bg-label-success') !== false &&
    strpos($arJs, 'Public') !== false
);
it('ApiRegistry.js mendukung search DataTables via toolbar', strpos($arJs, "registryTable.search(this.value).draw()") !== false);
it('ApiRegistry.js menghubungkan tombol refresh ke reloadTable', strpos($arJs, "refresh-registry") !== false && strpos($arJs, "reloadTable") !== false);

// 3. VERIFIKASI MODUL ApiLog
echo "\n3. VERIFIKASI MODUL ApiLog\n";
$alHtml = file_get_contents($rootDir . '/modules/ApiLog/ApiLog.html');
$alJs = file_get_contents($rootDir . '/modules/ApiLog/ApiLog.js');

it('ApiLog.html memiliki table #table_api_log_list', strpos($alHtml, 'id="table_api_log_list"') !== false);
it('ApiLog.html memiliki wrapper table-responsive', strpos($alHtml, 'class="table-responsive text-nowrap"') !== false);
it('ApiLog.html TIDAK LAGI memiliki div.table-api-log-list placeholder', strpos($alHtml, '<div class="table-api-log-list"></div>') === false);

it('ApiLog.js TIDAK LAGI memanggil jsGrid', stripos($alJs, 'jsGrid') === false);
it('ApiLog.js menginisialisasi DataTable pada #table_api_log_list', strpos($alJs, '#table_api_log_list') !== false && strpos($alJs, 'DataTable(') !== false);
it('ApiLog.js memiliki format status badge HTTP', strpos($alJs, 'statusBadge') !== false);
it('ApiLog.js memiliki indikator durasi performa (<100ms, 100-500ms, >500ms)',
    strpos($alJs, 'durationBadge') !== false &&
    strpos($alJs, '< 100') !== false &&
    strpos($alJs, '500') !== false
);
it('ApiLog.js memiliki text user agent dengan tooltip', strpos($alJs, 'data-bs-toggle="tooltip"') !== false);
it('ApiLog.js menjalankan fungsi summary widget 24 jam (log_summary)', strpos($alJs, 'log') !== false && strpos($alJs, 'summary') !== false);
it('ApiLog.js mendukung search DataTables via toolbar', strpos($alJs, "logTable.search(this.value).draw()") !== false);

// 4. VERIFIKASI ENDPOINT BACKEND (client_list, log_list, registry_list, log_summary)
echo "\n4. VERIFIKASI ENDPOINT BACKEND\n";

$mockSessionId = bin2hex(random_bytes(16));
$cookieKey = defined('COOKIE_KEY') ? COOKIE_KEY : 'basefw_sessid';
$_COOKIE[$cookieKey] = $mockSessionId;

$pdo = new PDO(DB_FW_DRIVER . ':dbname=' . DB_FW_NAME . ';host=' . DB_FW_HOST, DB_FW_USER, DB_FW_PASSWORD, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);
$insertSess = $pdo->prepare("INSERT INTO sessions (session_id, user_id, username, time_login, time_updated, time_logout) VALUES (:s, 'admin', 'admin', NOW(), NOW(), ADDTIME(NOW(), '01:00:00'))");
$insertSess->execute([':s' => $mockSessionId]);

$pdo->exec("CREATE TABLE IF NOT EXISTS api_clients (
    id INT NOT NULL AUTO_INCREMENT,
    client_name VARCHAR(150) NOT NULL,
    api_key_prefix VARCHAR(40) NOT NULL,
    api_key_hash CHAR(64) NOT NULL,
    allowed_ips TEXT NULL,
    allowed_routes TEXT NULL,
    rate_limit_per_minute INT NOT NULL DEFAULT 60,
    active TINYINT(1) NOT NULL DEFAULT 1,
    last_used_at DATETIME NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY api_clients_key_hash_unique (api_key_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS api_access_logs (
    id BIGINT NOT NULL AUTO_INCREMENT,
    client_id INT NULL,
    request_id VARCHAR(80) NULL,
    route VARCHAR(190) NOT NULL,
    http_method VARCHAR(10) NOT NULL,
    ip_address VARCHAR(80) NULL,
    user_agent VARCHAR(255) NULL,
    http_status INT NULL,
    response_status VARCHAR(40) NULL,
    duration_ms INT NULL,
    request_hash CHAR(64) NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY api_access_logs_client_created_idx (client_id, created_at),
    KEY api_access_logs_route_created_idx (route, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// 4.1 Endpoint ApiClient::client_list
try {
    $clientMod = new ApiClient();
    ob_start();
    $clientMod->client_list();
    $clientOut = ob_get_clean();
    $clientJson = json_decode($clientOut, true);

    it('ApiClient::client_list mengembalikan JSON valid', is_array($clientJson));
    it('ApiClient::client_list mengembalikan success === true', isset($clientJson['success']) && $clientJson['success'] === true);
    it('ApiClient::client_list mengembalikan result array', isset($clientJson['result']) && is_array($clientJson['result']));
} catch (Throwable $e) {
    it('ApiClient::client_list dieksekusi tanpa error: ' . $e->getMessage(), false);
}

// 4.2 Endpoint ApiClient::log_list
try {
    $clientMod = new ApiClient();
    ob_start();
    $clientMod->log_list();
    $logOut = ob_get_clean();
    $logJson = json_decode($logOut, true);

    it('ApiClient::log_list mengembalikan JSON valid', is_array($logJson));
    it('ApiClient::log_list mengembalikan success === true', isset($logJson['success']) && $logJson['success'] === true);
    it('ApiClient::log_list mengembalikan result array', isset($logJson['result']) && is_array($logJson['result']));
} catch (Throwable $e) {
    it('ApiClient::log_list dieksekusi tanpa error: ' . $e->getMessage(), false);
}

// 4.3 Endpoint ApiRegistry::registry_list
try {
    $regMod = new ApiRegistry();
    ob_start();
    $regMod->registry_list();
    $regOut = ob_get_clean();
    $regJson = json_decode($regOut, true);

    it('ApiRegistry::registry_list mengembalikan JSON valid', is_array($regJson));
    it('ApiRegistry::registry_list mengembalikan success === true', isset($regJson['success']) && $regJson['success'] === true);
    it('ApiRegistry::registry_list mengembalikan result array', isset($regJson['result']) && is_array($regJson['result']));
} catch (Throwable $e) {
    it('ApiRegistry::registry_list dieksekusi tanpa error: ' . $e->getMessage(), false);
}

// 4.4 Endpoint ApiLog::log_list & ApiLog::log_summary
try {
    $logMod = new ApiLog();
    ob_start();
    $logMod->log_list();
    $alOut = ob_get_clean();
    $alJson = json_decode($alOut, true);

    it('ApiLog::log_list mengembalikan JSON valid', is_array($alJson));
    it('ApiLog::log_list mengembalikan success === true', isset($alJson['success']) && $alJson['success'] === true);
    it('ApiLog::log_list mengembalikan result array', isset($alJson['result']) && is_array($alJson['result']));

    ob_start();
    $logMod->log_summary();
    $sumOut = ob_get_clean();
    $sumJson = json_decode($sumOut, true);

    it('ApiLog::log_summary mengembalikan JSON valid', is_array($sumJson));
    it('ApiLog::log_summary mengembalikan success === true', isset($sumJson['success']) && $sumJson['success'] === true);
    it('ApiLog::log_summary memuat field metrik (total_request, total_success, total_error, avg_duration)',
        isset($sumJson['result']) &&
        array_key_exists('total_request', $sumJson['result']) &&
        array_key_exists('total_success', $sumJson['result']) &&
        array_key_exists('total_error', $sumJson['result']) &&
        array_key_exists('avg_duration', $sumJson['result'])
    );
} catch (Throwable $e) {
    it('ApiLog endpoints dieksekusi tanpa error: ' . $e->getMessage(), false);
}

echo "\n====================================================\n";
echo "HASIL RINGKASAN:\n";
echo "Total Uji : $totalTests\n";
echo "Lulus     : $passedTests\n";
echo "Gagal     : $failedTests\n";
echo "Status    : " . ($failedTests === 0 ? "SEMUA-PENGUJIAN-LULUS" : "ADA-PENGUJIAN-GAGAL") . "\n";
echo "====================================================\n";

exit($failedTests === 0 ? 0 : 1);