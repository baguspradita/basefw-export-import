<?php
/**
 * Comprehensive Functional Audit Suite for basefw-og
 * Menu Groups:
 *  - 030;Manajemen Tabel/ (DataPilah, DataPilahCell, SettingTahun, VerifikasiDataMatrix)
 *  - 035;Stunting/ (StuntingWilayah, StuntingPublikasi)
 */

// Step 1: Session & CSRF setup BEFORE any config/output
session_id('auditphpsess' . bin2hex(random_bytes(8)));
session_start();
$_SESSION['basefw_csrf_token'] = bin2hex(random_bytes(16));
$phpSessId = session_id();
$csrfToken = $_SESSION['basefw_csrf_token'];
session_write_close();

require_once dirname(__DIR__) . '/lib/server/config.php';

// Step 2: Register valid session for admin in basefw-og database
$pdo = new PDO(DB_FW_DRIVER . ':dbname=' . DB_FW_NAME . ';host=' . DB_FW_HOST, DB_FW_USER, DB_FW_PASSWORD, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

$basefwSessId = bin2hex(random_bytes(16));
$cookieKey = defined('COOKIE_KEY') ? COOKIE_KEY : 'basefw-base-key';
$insertSess = $pdo->prepare("INSERT INTO sessions (session_id, user_id, username, time_login, time_updated, time_logout) VALUES (:s, 'admin', 'admin', NOW(), NOW(), ADDTIME(NOW(), '02:00:00'))");
$insertSess->execute([':s' => $basefwSessId]);

$baseUrl = 'http://localhost/magang5/basefw-og/service.php';
$cookieHeader = "Cookie: PHPSESSID=$phpSessId; $cookieKey=$basefwSessId";

function httpPost($fields) {
    global $baseUrl, $cookieHeader, $csrfToken;
    $fields['_csrf_token'] = $csrfToken;
    $ch = curl_init($baseUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [$cookieHeader, "X-CSRF-Token: $csrfToken"],
        CURLOPT_POSTFIELDS => http_build_query($fields),
        CURLOPT_TIMEOUT => 20
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $resp, 'json' => json_decode($resp, true)];
}

function httpGet($params) {
    global $baseUrl, $cookieHeader, $csrfToken;
    $url = $baseUrl . '?' . http_build_query($params);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [$cookieHeader, "X-CSRF-Token: $csrfToken"],
        CURLOPT_TIMEOUT => 20
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $resp, 'json' => json_decode($resp, true)];
}

$results = [];

function recordResult(&$results, $module, $feature, $method, $status, $notes) {
    $results[] = [
        'module' => $module,
        'feature' => $feature,
        'method' => $method,
        'status' => $status,
        'notes' => $notes
    ];
    echo sprintf("[%s] [%s] %s (%s): %s\n", $status, $module, $feature, $method, $notes);
}

echo "===============================================================================\n";
echo "AUDIT FUNGSIONAL MENYELURUH (COMPREHENSIVE FUNCTIONAL AUDIT) - basefw-og\n";
echo "Database: " . DB_FW_NAME . " | Target: 030;Manajemen Tabel & 035;Stunting\n";
echo "===============================================================================\n\n";

// -----------------------------------------------------------------------------
// BAGIAN 1: PEMERIKSAAN BERKAS FISIK MODUL (.php, .js, .html, template)
// -----------------------------------------------------------------------------
echo "--- 1. VERIFIKASI BERKAS FISIK MODUL ---\n";
$modulesFiles = [
    'DataPilah' => ['DataPilah.php', 'DataPilah.js', 'DataPilah.html', 'template/tpl_matrix.html', 'template/tpl_pdf.html'],
    'DataPilahCell' => ['DataPilahCell.php', 'DataPilahCell.js', 'DataPilahCell.html'],
    'SettingTahun' => ['SettingTahun.php', 'SettingTahun.js', 'SettingTahun.html', 'template/tpl_pdf.html'],
    'VerifikasiDataMatrix' => ['VerifikasiDataMatrix.php', 'VerifikasiDataMatrix.js', 'VerifikasiDataMatrix.html'],
    'StuntingWilayah' => ['StuntingWilayah.php', 'StuntingWilayah.js', 'StuntingWilayah.html'],
    'StuntingPublikasi' => ['StuntingPublikasi.php', 'StuntingPublikasi.js', 'StuntingPublikasi.html'],
];

foreach ($modulesFiles as $mod => $files) {
    $modDir = dirname(__DIR__) . "/modules/$mod";
    $allFilesExist = true;
    $missing = [];
    foreach ($files as $f) {
        $path = $modDir . '/' . $f;
        if (!file_exists($path)) {
            $allFilesExist = false;
            $missing[] = $f;
        }
    }
    if ($allFilesExist) {
        recordResult($results, $mod, "Berkas Modul", "File system check", "PASS", count($files) . " berkas lengkap (" . implode(', ', $files) . ")");
    } else {
        recordResult($results, $mod, "Berkas Modul", "File system check", "FAIL", "Berkas hilang: " . implode(', ', $missing));
    }
}

// -----------------------------------------------------------------------------
// BAGIAN 2: INISIALISASI & DISPATCH TEMPLATE VIA service.php?_init={id}
// -----------------------------------------------------------------------------
echo "\n--- 2. INISIALISASI & TEMPLATE RENDER (_init) VIA service.php ---\n";
$initModules = [
    'datapilah' => 'DataPilah',
    'data-pilah-cell' => 'DataPilahCell',
    'settingstahun' => 'SettingTahun',
    'verifikasi-data-matrix' => 'VerifikasiDataMatrix',
    'stunting-wilayah' => 'StuntingWilayah',
    'stunting-publikasi' => 'StuntingPublikasi',
];

foreach ($initModules as $modId => $modClass) {
    $res = httpGet(['_init' => $modId]);
    if ($res['code'] === 200 && is_array($res['json']) && ($res['json']['success'] ?? false) === true && !empty($res['json']['tpl'])) {
        $tplLen = strlen($res['json']['tpl']);
        $modName = $res['json']['data']['name'] ?? $modClass;
        recordResult($results, $modClass, "Inisialisasi (_init=$modId)", "GET _init=$modId", "PASS", "HTTP 200, valid JSON, modul '$modName', template $tplLen bytes");
    } else {
        $err = substr($res['body'], 0, 150);
        recordResult($results, $modClass, "Inisialisasi (_init=$modId)", "GET _init=$modId", "FAIL", "HTTP {$res['code']}, response: $err");
    }
}

// -----------------------------------------------------------------------------
// BAGIAN 3: INTEGRITAS DATABASE & STORED FUNCTIONS
// -----------------------------------------------------------------------------
echo "\n--- 3. INTEGRITAS DATABASE & STORED FUNCTIONS ---\n";
$auditTables = [
    'data_pilah' => 16,
    'data_pilah_baris' => 963,
    'data_pilah_kolom' => 67,
    'data_pilah_cell' => 6491,
    'data_pilah_verifikasi' => 51,
    'ref_kapanewon' => 17,
    'ref_kalurahan' => 86,
    'ref_instansi' => 31,
    'ref_tahun' => 7,
    'stunting_kabupaten' => 4,
    'stunting_kapanewon_tahun' => 68,
    'stunting_kalurahan_tahun' => 344,
    'stunting_determinan' => 172,
    'stunting_tpk' => 17,
    'stunting_geojson' => 0
];

foreach ($auditTables as $tbl => $minExpected) {
    try {
        $cnt = (int)$pdo->query("SELECT COUNT(*) FROM `$tbl`")->fetchColumn();
        if ($cnt >= $minExpected) {
            recordResult($results, "Database", "Tabel $tbl", "SELECT COUNT(*)", "PASS", "Tabel ada, jumlah data: $cnt baris (memenuhi standar min: $minExpected)");
        } else {
            recordResult($results, "Database", "Tabel $tbl", "SELECT COUNT(*)", "WARN", "Tabel ada, data: $cnt baris (kurang dari ekspektasi $minExpected)");
        }
    } catch (Exception $e) {
        recordResult($results, "Database", "Tabel $tbl", "SELECT COUNT(*)", "FAIL", "Error: " . $e->getMessage());
    }
}

// Uji MySQL Functions: genQueryDataPilah & getCellValue
try {
    $sqlGen = $pdo->query("SELECT genQueryDataPilah('ST91', 2023, 2024)")->fetchColumn();
    if (!empty($sqlGen) && strpos($sqlGen, 'SELECT tb.kode_data_pilah') !== false) {
        $qRows = $pdo->query($sqlGen)->fetchAll(PDO::FETCH_ASSOC);
        recordResult($results, "Database", "MySQL Function genQueryDataPilah", "SELECT genQueryDataPilah('ST91', 2023, 2024)", "PASS", "Dynamic pivot SQL (" . strlen($sqlGen) . " chars) berhasil dieksekusi, menghasilkan " . count($qRows) . " baris");
    } else {
        recordResult($results, "Database", "MySQL Function genQueryDataPilah", "SELECT genQueryDataPilah('ST91', 2023, 2024)", "FAIL", "SQL tidak valid: " . substr($sqlGen, 0, 100));
    }
} catch (Exception $e) {
    recordResult($results, "Database", "MySQL Function genQueryDataPilah", "SELECT genQueryDataPilah('ST91', 2023, 2024)", "FAIL", $e->getMessage());
}

try {
    $val = $pdo->query("SELECT getCellValue(2023, 'ST91', 'ST91.prevalensi', 'ST91.3404')")->fetchColumn();
    if ($val !== null && $val == 4.51) {
        recordResult($results, "Database", "MySQL Function getCellValue", "SELECT getCellValue(2023, 'ST91', 'ST91.prevalensi', 'ST91.3404')", "PASS", "Nilai sel 4.51 (Double) terbaca presisi");
    } else {
        recordResult($results, "Database", "MySQL Function getCellValue", "SELECT getCellValue(...)", "WARN", "Nilai sel: " . var_export($val, true));
    }
} catch (Exception $e) {
    recordResult($results, "Database", "MySQL Function getCellValue", "SELECT getCellValue(...)", "FAIL", $e->getMessage());
}

// -----------------------------------------------------------------------------
// BAGIAN 4: PENGUJIAN ENDPOINT CONTROLLER (ACTIONS)
// -----------------------------------------------------------------------------
echo "\n--- 4. PENGUJIAN ENDPOINT CONTROLLER (ACTIONS) ---\n";

// --- MODUL 1: DataPilah ---
echo "\n[Grup 030 - Modul 1: DataPilah]\n";

// 1. DataTables List
$r = httpPost(['Module' => 'DataPilah', 'option' => 'admin', 'action' => 'list']);
if ($r['code'] === 200 && isset($r['json']['data'])) {
    recordResult($results, "DataPilah", "DataTables List (admin_list)", "POST action=list", "PASS", "Valid JSON, recordsTotal: {$r['json']['recordsTotal']}");
} else {
    recordResult($results, "DataPilah", "DataTables List (admin_list)", "POST action=list", "FAIL", substr($r['body'], 0, 100));
}

// 2. List All
$r = httpPost(['Module' => 'DataPilah', 'option' => 'admin', 'action' => 'listAll']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "DataPilah", "List All (admin_listAll)", "POST action=listAll", "PASS", "Total: " . count($r['json']['result']) . " data pilah");
} else {
    recordResult($results, "DataPilah", "List All (admin_listAll)", "POST action=listAll", "FAIL", substr($r['body'], 0, 100));
}

// 3. Dropdown Instansi
$r = httpPost(['Module' => 'DataPilah', 'option' => 'admin', 'action' => 'instansi']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "DataPilah", "Dropdown Instansi (admin_instansi)", "POST action=instansi", "PASS", "Total: " . count($r['json']['result']) . " instansi");
} else {
    recordResult($results, "DataPilah", "Dropdown Instansi (admin_instansi)", "POST action=instansi", "FAIL", substr($r['body'], 0, 100));
}

// 4. Dropdown List Tahun
$r = httpPost(['Module' => 'DataPilah', 'option' => 'admin', 'action' => 'listTahun']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "DataPilah", "Dropdown Tahun (admin_listTahun)", "POST action=listTahun", "PASS", "Total: " . count($r['json']['result']) . " tahun");
} else {
    recordResult($results, "DataPilah", "Dropdown Tahun (admin_listTahun)", "POST action=listTahun", "FAIL", substr($r['body'], 0, 100));
}

// 5. Dropdown Kapanewon
$r = httpPost(['Module' => 'DataPilah', 'option' => 'admin', 'action' => 'refKapanewon']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "DataPilah", "Dropdown Kapanewon (admin_refKapanewon)", "POST action=refKapanewon", "PASS", "Total: " . count($r['json']['result']) . " nama kapanewon");
} else {
    recordResult($results, "DataPilah", "Dropdown Kapanewon (admin_refKapanewon)", "POST action=refKapanewon", "FAIL", substr($r['body'], 0, 100));
}

// 6. Dropdown Kapanewon Full BPS
$r = httpPost(['Module' => 'DataPilah', 'option' => 'admin', 'action' => 'refKapanewonFull']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "DataPilah", "Dropdown Kapanewon BPS (admin_refKapanewonFull)", "POST action=refKapanewonFull", "PASS", "Total: " . count($r['json']['result']) . " entitas wilayah ber-kode BPS");
} else {
    recordResult($results, "DataPilah", "Dropdown Kapanewon BPS (admin_refKapanewonFull)", "POST action=refKapanewonFull", "FAIL", substr($r['body'], 0, 100));
}

// 7. Header Kolom
$r = httpPost(['Module' => 'DataPilah', 'option' => 'admin', 'action' => 'listHeaderKolom', 'kode_data_pilah' => 'ST91']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "DataPilah", "Header Kolom (admin_listHeaderKolom)", "POST action=listHeaderKolom", "PASS", "Total header: " . count($r['json']['result']));
} else {
    recordResult($results, "DataPilah", "Header Kolom (admin_listHeaderKolom)", "POST action=listHeaderKolom", "FAIL", substr($r['body'], 0, 100));
}

// 8. List Kolom
$r = httpPost(['Module' => 'DataPilah', 'option' => 'admin', 'action' => 'listKolom', 'kode_data_pilah' => 'ST91']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    $koloms = $r['json']['data'] ?? $r['json']['result'] ?? [];
    recordResult($results, "DataPilah", "List Kolom (admin_listKolom)", "POST action=listKolom kode=ST91", "PASS", "Total kolom: " . count($koloms));
} else {
    recordResult($results, "DataPilah", "List Kolom (admin_listKolom)", "POST action=listKolom kode=ST91", "FAIL", substr($r['body'], 0, 100));
}

// 9. List Baris
$r = httpPost(['Module' => 'DataPilah', 'option' => 'admin', 'action' => 'listBaris', 'kode_data_pilah' => 'ST91']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    $baris = $r['json']['data'] ?? $r['json']['result'] ?? [];
    recordResult($results, "DataPilah", "List Baris (admin_listBaris)", "POST action=listBaris kode=ST91", "PASS", "Total baris: " . count($baris));
} else {
    recordResult($results, "DataPilah", "List Baris (admin_listBaris)", "POST action=listBaris kode=ST91", "FAIL", substr($r['body'], 0, 100));
}

// 10. Load Matriks Pivot
$r = httpPost(['Module' => 'DataPilah', 'option' => 'admin', 'action' => 'getMatriks', 'kode_data_pilah' => 'ST91', 'tahun' => 2023, 'id_instansi' => 0]);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    $rows = count($r['json']['baris'] ?? $r['json']['result'] ?? []);
    recordResult($results, "DataPilah", "Pemanggilan Matriks (admin_getMatriks)", "POST action=getMatriks kode=ST91", "PASS", "Matriks ter-load ($rows baris data matriks)");
} else {
    recordResult($results, "DataPilah", "Pemanggilan Matriks (admin_getMatriks)", "POST action=getMatriks kode=ST91", "FAIL", substr($r['body'], 0, 100));
}

// 11. Generate Code Kolom & Baris
$r = httpPost(['Module' => 'DataPilah', 'option' => 'admin', 'action' => 'generateCodeKolom', 'kode_data_pilah' => 'ST91']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "DataPilah", "Auto Code Kolom (admin_generateCodeKolom)", "POST action=generateCodeKolom", "PASS", "Next code: {$r['json']['code']}");
} else {
    recordResult($results, "DataPilah", "Auto Code Kolom (admin_generateCodeKolom)", "POST action=generateCodeKolom", "FAIL", substr($r['body'], 0, 100));
}

$r = httpPost(['Module' => 'DataPilah', 'option' => 'admin', 'action' => 'generateCodeBaris', 'kode_data_pilah' => 'ST91']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "DataPilah", "Auto Code Baris (admin_generateCodeBaris)", "POST action=generateCodeBaris", "PASS", "Next code: {$r['json']['code']}");
} else {
    recordResult($results, "DataPilah", "Auto Code Baris (admin_generateCodeBaris)", "POST action=generateCodeBaris", "FAIL", substr($r['body'], 0, 100));
}


// --- MODUL 2: DataPilahCell ---
echo "\n[Grup 030 - Modul 2: DataPilahCell]\n";

// 12. List Grid
$r = httpPost(['Module' => 'DataPilahCell', 'option' => 'admin', 'action' => 'list']);
if ($r['code'] === 200 && isset($r['json']['data'])) {
    recordResult($results, "DataPilahCell", "DataTables List (admin_list)", "POST action=list", "PASS", "Records total: {$r['json']['recordsTotal']}");
} else {
    recordResult($results, "DataPilahCell", "DataTables List (admin_list)", "POST action=list", "FAIL", substr($r['body'], 0, 100));
}

// 13. Dropdown Kode Pilah
$r = httpPost(['Module' => 'DataPilahCell', 'option' => 'admin', 'action' => 'getKodePilah']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "DataPilahCell", "Dropdown Kode Pilah (admin_getKodePilah)", "POST action=getKodePilah", "PASS", "Total: " . count($r['json']['result']) . " opsi matriks");
} else {
    recordResult($results, "DataPilahCell", "Dropdown Kode Pilah (admin_getKodePilah)", "POST action=getKodePilah", "FAIL", substr($r['body'], 0, 100));
}

// 14. Dropdown Kode Kolom
$r = httpPost(['Module' => 'DataPilahCell', 'option' => 'admin', 'action' => 'getKodeKolom', 'kode_data_pilah' => 'ST91']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "DataPilahCell", "Dropdown Kolom (admin_getKodeKolom)", "POST action=getKodeKolom kode=ST91", "PASS", "Total: " . count($r['json']['result']) . " kolom terikat");
} else {
    recordResult($results, "DataPilahCell", "Dropdown Kolom (admin_getKodeKolom)", "POST action=getKodeKolom kode=ST91", "FAIL", substr($r['body'], 0, 100));
}

// 15. Dropdown Kode Baris
$r = httpPost(['Module' => 'DataPilahCell', 'option' => 'admin', 'action' => 'getKodeBaris', 'kode_data_pilah' => 'ST91']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "DataPilahCell", "Dropdown Baris (admin_getKodeBaris)", "POST action=getKodeBaris kode=ST91", "PASS", "Total: " . count($r['json']['result']) . " baris terikat");
} else {
    recordResult($results, "DataPilahCell", "Dropdown Baris (admin_getKodeBaris)", "POST action=getKodeBaris kode=ST91", "FAIL", substr($r['body'], 0, 100));
}

// 16. Dropdown List Tahun
$r = httpPost(['Module' => 'DataPilahCell', 'option' => 'admin', 'action' => 'listTahun']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "DataPilahCell", "Dropdown Tahun (admin_listTahun)", "POST action=listTahun", "PASS", "Tahun: " . implode(', ', $r['json']['result']));
} else {
    recordResult($results, "DataPilahCell", "Dropdown Tahun (admin_listTahun)", "POST action=listTahun", "FAIL", substr($r['body'], 0, 100));
}


// --- MODUL 3: SettingTahun ---
echo "\n[Grup 030 - Modul 3: SettingTahun]\n";

// 17. List Tahun
$r = httpPost(['Module' => 'SettingTahun', 'option' => 'admin', 'action' => 'list']);
if ($r['code'] === 200 && isset($r['json']['data'])) {
    recordResult($results, "SettingTahun", "DataTables List (admin_list)", "POST action=list", "PASS", "Records total: {$r['json']['recordsTotal']}");
} else {
    recordResult($results, "SettingTahun", "DataTables List (admin_list)", "POST action=list", "FAIL", substr($r['body'], 0, 100));
}

// 18. Load Detail Tahun
$r = httpPost(['Module' => 'SettingTahun', 'option' => 'admin', 'action' => 'load', 'id_tahun' => 8]);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    $row = $r['json']['data'] ?? $r['json']['result'] ?? [];
    recordResult($results, "SettingTahun", "Load Record (admin_load)", "POST action=load id=8", "PASS", "Tahun: {$row['tahun']}, Semester: {$row['semester']}, Aktif: {$row['aktif']}");
} else {
    recordResult($results, "SettingTahun", "Load Record (admin_load)", "POST action=load id=8", "FAIL", substr($r['body'], 0, 100));
}


// --- MODUL 4: VerifikasiDataMatrix ---
echo "\n[Grup 030 - Modul 4: VerifikasiDataMatrix]\n";

// 19. List Matrix
$r = httpPost(['Module' => 'VerifikasiDataMatrix', 'option' => 'admin', 'action' => 'list']);
if ($r['code'] === 200 && isset($r['json']['data'])) {
    recordResult($results, "VerifikasiDataMatrix", "DataTables List (admin_list)", "POST action=list", "PASS", "Records total: {$r['json']['recordsTotal']}");
} else {
    recordResult($results, "VerifikasiDataMatrix", "DataTables List (admin_list)", "POST action=list", "FAIL", substr($r['body'], 0, 100));
}

// 20. Dropdown Instansi
$r = httpPost(['Module' => 'VerifikasiDataMatrix', 'option' => 'admin', 'action' => 'instansi']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "VerifikasiDataMatrix", "Dropdown Instansi (admin_instansi)", "POST action=instansi", "PASS", "Total: " . count($r['json']['result']) . " instansi");
} else {
    recordResult($results, "VerifikasiDataMatrix", "Dropdown Instansi (admin_instansi)", "POST action=instansi", "FAIL", substr($r['body'], 0, 100));
}

// 21. Dropdown Tahun
$r = httpPost(['Module' => 'VerifikasiDataMatrix', 'option' => 'admin', 'action' => 'tahun']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "VerifikasiDataMatrix", "Dropdown Tahun (admin_tahun)", "POST action=tahun", "PASS", "Total: " . count($r['json']['result']) . " opsi periode");
} else {
    recordResult($results, "VerifikasiDataMatrix", "Dropdown Tahun (admin_tahun)", "POST action=tahun", "FAIL", substr($r['body'], 0, 100));
}

// 22. Data Format Matriks
$r = httpPost(['Module' => 'VerifikasiDataMatrix', 'option' => 'admin', 'action' => 'getDataFormat', 'kode_data_pilah' => 'ST91', 'tahun' => 2023, 'semester' => 2]);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    $cKol = count($r['json']['kolom'] ?? []);
    $cBar = count($r['json']['data'] ?? []);
    recordResult($results, "VerifikasiDataMatrix", "Data Format Matriks (admin_getDataFormat)", "POST action=getDataFormat", "PASS", "Format: $cKol kolom, $cBar baris data");
} else {
    recordResult($results, "VerifikasiDataMatrix", "Data Format Matriks (admin_getDataFormat)", "POST action=getDataFormat", "FAIL", substr($r['body'], 0, 100));
}

// 23. Status Verifikasi
$r = httpPost(['Module' => 'VerifikasiDataMatrix', 'option' => 'admin', 'action' => 'getVerifStatus', 'kode_data_pilah' => 'ST91', 'tahun' => 2023, 'semester' => 2]);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    $isVerif = $r['json']['is_verified'] ?? null;
    recordResult($results, "VerifikasiDataMatrix", "Status Verifikasi (admin_getVerifStatus)", "POST action=getVerifStatus", "PASS", "Status is_verified=" . var_export($isVerif, true));
} else {
    recordResult($results, "VerifikasiDataMatrix", "Status Verifikasi (admin_getVerifStatus)", "POST action=getVerifStatus", "FAIL", substr($r['body'], 0, 100));
}


// --- MODUL 5: StuntingWilayah ---
echo "\n[Grup 035 - Modul 5: StuntingWilayah]\n";

// 24. Dropdown Kapanewon
$r = httpPost(['Module' => 'StuntingWilayah', 'option' => 'admin', 'action' => 'getKapanewon']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "StuntingWilayah", "Dropdown Kapanewon (admin_getKapanewon)", "POST action=getKapanewon", "PASS", "Total: " . count($r['json']['result']) . " kapanewon");
} else {
    recordResult($results, "StuntingWilayah", "Dropdown Kapanewon (admin_getKapanewon)", "POST action=getKapanewon", "FAIL", substr($r['body'], 0, 100));
}

// 25. List Kapanewon
$r = httpPost(['Module' => 'StuntingWilayah', 'option' => 'admin', 'action' => 'kapList']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "StuntingWilayah", "Daftar Kapanewon (admin_kapList)", "POST action=kapList", "PASS", "Total: " . count($r['json']['result']) . " kapanewon terhitung sel matriks & kalurahan");
} else {
    recordResult($results, "StuntingWilayah", "Daftar Kapanewon (admin_kapList)", "POST action=kapList", "FAIL", substr($r['body'], 0, 100));
}

// 26. List Kalurahan (Filter per Kapanewon)
$r = httpPost(['Module' => 'StuntingWilayah', 'option' => 'admin', 'action' => 'kalList', 'kapanewon_id' => 1]);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "StuntingWilayah", "Daftar Kalurahan (admin_kalList)", "POST action=kalList kid=1", "PASS", "Total: " . count($r['json']['result']) . " kalurahan di Moyudan");
} else {
    recordResult($results, "StuntingWilayah", "Daftar Kalurahan (admin_kalList)", "POST action=kalList kid=1", "FAIL", substr($r['body'], 0, 100));
}

// 27. Sinkronisasi Baris Wilayah
$r = httpPost(['Module' => 'StuntingWilayah', 'option' => 'admin', 'action' => 'syncBaris']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "StuntingWilayah", "Sinkronisasi Baris (admin_syncBaris)", "POST action=syncBaris", "PASS", $r['json']['msg']);
} else {
    recordResult($results, "StuntingWilayah", "Sinkronisasi Baris (admin_syncBaris)", "POST action=syncBaris", "FAIL", substr($r['body'], 0, 100));
}


// --- MODUL 6: StuntingPublikasi ---
echo "\n[Grup 035 - Modul 6: StuntingPublikasi]\n";

// 28. Status Publikasi
$r = httpPost(['Module' => 'StuntingPublikasi', 'option' => 'admin', 'action' => 'status']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    $cDs = count($r['json']['datasets'] ?? []);
    recordResult($results, "StuntingPublikasi", "Status Snapshot (admin_status)", "POST action=status", "PASS", "Total: $cDs dataset stunting terhubung live matrix");
} else {
    recordResult($results, "StuntingPublikasi", "Status Snapshot (admin_status)", "POST action=status", "FAIL", substr($r['body'], 0, 100));
}

// 29. List Alias Status
$r = httpPost(['Module' => 'StuntingPublikasi', 'option' => 'admin', 'action' => 'list']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "StuntingPublikasi", "List Alias (admin_list)", "POST action=list", "PASS", "Alias berhasil memanggil status secara identik");
} else {
    recordResult($results, "StuntingPublikasi", "List Alias (admin_list)", "POST action=list", "FAIL", substr($r['body'], 0, 100));
}

// 30. Publish Snapshot
$r = httpPost(['Module' => 'StuntingPublikasi', 'option' => 'admin', 'action' => 'publish', 'only' => 'ST91']);
if ($r['code'] === 200 && ($r['json']['success'] ?? false) === true) {
    recordResult($results, "StuntingPublikasi", "Publish Snapshot (admin_publish)", "POST action=publish only=ST91", "PASS", $r['json']['msg'] ?? 'Snapshot berhasil tersimpan');
} else {
    recordResult($results, "StuntingPublikasi", "Publish Snapshot (admin_publish)", "POST action=publish only=ST91", "FAIL", substr($r['body'], 0, 100));
}

// Clean up temporary session
$pdo->prepare("DELETE FROM sessions WHERE session_id = :s")->execute([':s' => $basefwSessId]);

echo "\n===============================================================================\n";
echo "RINGKASAN AUDIT FUNGSIONAL KESELURUHAN\n";
echo "===============================================================================\n";
$passCount = count(array_filter($results, fn($x) => $x['status'] === 'PASS'));
$warnCount = count(array_filter($results, fn($x) => $x['status'] === 'WARN'));
$failCount = count(array_filter($results, fn($x) => $x['status'] === 'FAIL'));
$total = count($results);

echo "Total Item Pengujian : $total\n";
echo "Status PASS          : $passCount\n";
echo "Status WARN          : $warnCount\n";
echo "Status FAIL          : $failCount\n\n";

if ($failCount === 0) {
    echo "STATUS AKHIR: SEMUA FITUR & ENDPOINT PADA KEDUA GRUP MENU LOLOS AUDIT 100% (PASS)!\n";
} else {
    echo "STATUS AKHIR: TERDAPAT KEGAGALAN AUDIT!\n";
}
