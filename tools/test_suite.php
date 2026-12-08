<?php
/**
 * Automated test suite for Plugin Security Hardening (SEC-01, SEC-02, SEC-03)
 */
echo "=========================================================\n";
echo "PLUGIN SECURITY HARDENING TEST SUITE\n";
echo "=========================================================\n\n";

$passCount = 0;
$failCount = 0;

function runTest($title, callable $test) {
    global $passCount, $failCount;
    echo "TEST: $title ... ";
    try {
        $test();
        echo "PASS\n";
        $passCount++;
    } catch (Exception $e) {
        echo "FAIL: " . $e->getMessage() . "\n";
        $failCount++;
    }
}

require_once dirname(__DIR__) . '/lib/server/config.php';
require_once dirname(__DIR__) . '/lib/server/class.os.php';
require_once dirname(__DIR__) . '/lib/server/class.database.php';
require_once dirname(__DIR__) . '/modules/Plugin/Plugin.php';

$plugin = new Plugin(true);
$ref = new ReflectionClass($plugin);

// TEST 1: reservedCoreModules contains datainteropapi and data-interop-api
runTest("SEC-02: reservedCoreModules definition & case-insensitivity", function() use ($plugin, $ref) {
    $prop = $ref->getProperty('reservedCoreModules');
    $prop->setAccessible(true);
    $arr = $prop->getValue($plugin);

    if (!in_array('datainteropapi', $arr, true)) {
        throw new Exception("datainteropapi is not in reservedCoreModules array");
    }
    if (!in_array('data-interop-api', $arr, true)) {
        throw new Exception("data-interop-api is not in reservedCoreModules array");
    }

    $isReserved = $ref->getMethod('isReservedCoreModule');
    $isReserved->setAccessible(true);

    if (!$isReserved->invoke($plugin, 'datainteropapi')) {
        throw new Exception("isReservedCoreModule('datainteropapi') returned false");
    }
    if (!$isReserved->invoke($plugin, 'DATAINTEROPAPI')) {
        throw new Exception("isReservedCoreModule('DATAINTEROPAPI') returned false");
    }
    if (!$isReserved->invoke($plugin, 'data-interop-api')) {
        throw new Exception("isReservedCoreModule('data-interop-api') returned false");
    }
    if (!$isReserved->invoke($plugin, '  DATA-INTEROP-API  ')) {
        throw new Exception("isReservedCoreModule with whitespace returned false");
    }
    if ($isReserved->invoke($plugin, 'non_core_random_module')) {
        throw new Exception("isReservedCoreModule('non_core_random_module') returned true");
    }
});

// TEST 2: protectedTables definition and filterProtectedTables helper
runTest("SEC-01: protectedTables definition & filterProtectedTables method", function() use ($plugin, $ref) {
    $prop = $ref->getProperty('protectedTables');
    $prop->setAccessible(true);
    $arr = $prop->getValue($plugin);

    $expectedTables = array('modules', 'actions', 'group_has_modules', 'group_has_actions', 'user_has_modules', 'user_has_actions', 'installed_plugins', 'sessions', 'users', 'groups');
    foreach ($expectedTables as $tbl) {
        if (!in_array($tbl, $arr, true)) {
            throw new Exception("protected table '$tbl' not in protectedTables");
        }
    }

    $isProtected = $ref->getMethod('isProtectedTable');
    $isProtected->setAccessible(true);
    if (!$isProtected->invoke($plugin, 'users')) {
        throw new Exception("isProtectedTable('users') returned false");
    }
    if (!$isProtected->invoke($plugin, 'USERS')) {
        throw new Exception("isProtectedTable('USERS') returned false");
    }
    if ($isProtected->invoke($plugin, 'custom_user_table')) {
        throw new Exception("isProtectedTable('custom_user_table') returned true");
    }

    $filter = $ref->getMethod('filterProtectedTables');
    $filter->setAccessible(true);
    $in = array('users', 'modules', 'tbl_sales', 'sessions', 'tbl_products');
    $out = $filter->invoke($plugin, $in);
    if ($out !== array('tbl_sales', 'tbl_products')) {
        throw new Exception("filterProtectedTables returned unexpected output: " . json_encode($out));
    }
});

// TEST 3: Subprocess test for admin_uninstall protection (SEC-01 & SEC-02)
runTest("SEC-01 & SEC-02: admin_uninstall core table protection and core module preservation", function() use ($ref, $plugin) {
    $propDb = $ref->getProperty('dbFw');
    $propDb->setAccessible(true);
    $db = $propDb->getValue($plugin);

    $baseDirProp = $ref->getProperty('modulesBaseDir');
    $baseDirProp->setAccessible(true);
    $modulesBaseDir = $baseDirProp->getValue($plugin);

    // Setup: dummy table, dummy module folder, dummy core folder
    $db->exec("CREATE TABLE IF NOT EXISTS tbl_uninstall_test (id INT PRIMARY KEY AUTO_INCREMENT);");
    $targetCustomDir = $modulesBaseDir . DIRECTORY_SEPARATOR . 'CustomSecTestMod';
    @mkdir($targetCustomDir, 0777, true);
    file_put_contents($targetCustomDir . DIRECTORY_SEPARATOR . 'file.txt', 'test');

    $targetCoreDir = $modulesBaseDir . DIRECTORY_SEPARATOR . 'datainteropapi';
    $coreExisted = is_dir($targetCoreDir);
    if (!$coreExisted) {
        @mkdir($targetCoreDir, 0777, true);
    }
    file_put_contents($targetCoreDir . DIRECTORY_SEPARATOR . 'core_canary.txt', 'canary');

    $testPid = 'sec_test_plugin_' . time();
    $stmt = $db->prepare("INSERT INTO installed_plugins 
        (plugin_id, module_name, name, version, author, target_menu, tables_json, installed_by, installed_at, status, is_bundle, modules_json)
        VALUES
        (:pid, 'datainteropapi, CustomSecTestMod', 'Test Suite Rogue Bundle', '1.0.0', 'Tester', '030;Admin/', :tables_json, 'admin', NOW(), 1, 1, :modules_json)");
    $stmt->execute(array(
        ':pid' => $testPid,
        ':tables_json' => json_encode(array('users', 'modules', 'tbl_uninstall_test', 'installed_plugins', 'sessions', 'groups')),
        ':modules_json' => json_encode(array('datainteropapi', 'CustomSecTestMod'))
    ));

    // Call admin_uninstall in a separate CLI process
    $runnerCode = '<?php
    require_once "' . addslashes(dirname(__DIR__) . '/lib/server/config.php') . '";
    require_once "' . addslashes(dirname(__DIR__) . '/lib/server/class.os.php') . '";
    require_once "' . addslashes(dirname(__DIR__) . '/lib/server/class.database.php') . '";
    require_once "' . addslashes(dirname(__DIR__) . '/modules/Plugin/Plugin.php') . '";

    $_POST = array("plugin_id" => "' . $testPid . '", "drop_tables" => "1");
    $p = new Plugin(true);
    $p->admin_uninstall();
    ';
    $tmpScript = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'run_uninstall_test.php';
    file_put_contents($tmpScript, $runnerCode);

    $cmd = 'php "' . $tmpScript . '"';
    exec($cmd, $outLines, $ret);
    @unlink($tmpScript);

    $rawOutput = implode("\n", $outLines);
    $resJson = json_decode($rawOutput, true);
    if (!$resJson || !isset($resJson['success']) || $resJson['success'] !== true) {
        throw new Exception("admin_uninstall did not return success: " . $rawOutput);
    }

    // Check table dropped
    $hasTemp = (int)$db->query("SHOW TABLES LIKE 'tbl_uninstall_test'")->rowCount();
    if ($hasTemp !== 0) {
        throw new Exception("tbl_uninstall_test was not dropped");
    }

    // Check core tables NOT dropped
    foreach (array('users', 'modules', 'installed_plugins', 'sessions', 'groups') as $ct) {
        $hasCt = (int)$db->query("SHOW TABLES LIKE '$ct'")->rowCount();
        if ($hasCt === 0) {
            throw new Exception("CRITICAL: Core table '$ct' was dropped!");
        }
    }

    // Check custom module folder was removed
    if (is_dir($targetCustomDir)) {
        throw new Exception("Custom module folder CustomSecTestMod was not removed");
    }

    // Check core module folder was NOT removed
    if (!is_dir($targetCoreDir) || !file_exists($targetCoreDir . DIRECTORY_SEPARATOR . 'core_canary.txt')) {
        throw new Exception("CRITICAL: Core module folder datainteropapi or core_canary.txt was removed!");
    }

    // Cleanup canary
    @unlink($targetCoreDir . DIRECTORY_SEPARATOR . 'core_canary.txt');
    if (!$coreExisted) {
        @rmdir($targetCoreDir);
    }
});

// TEST 4: Boundary confinement on Bundle and Single extraction (SEC-03)
runTest("SEC-03: Secondary boundary confinement in Single & Bundle extraction", function() {
    $tempZipDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sec03_zip_' . time();
    @mkdir($tempZipDir, 0777, true);

    // Subtest 4.1: Single Manifest Traversal
    $zipSingle = $tempZipDir . DIRECTORY_SEPARATOR . 'single_trav.zip';
    $z = new ZipArchive();
    $z->open($zipSingle, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $z->addFromString('plugin.json', json_encode(array(
        'plugin_id' => 'singletrav',
        'name' => 'Single Trav',
        'module_name' => 'SingleTrav',
        'version' => '1.0.0'
    )));
    $z->addFromString('files/../../../evil_single.php', 'echo "evil";');
    $z->close();

    $runnerSingle = '<?php
    require_once "' . addslashes(dirname(__DIR__) . '/lib/server/config.php') . '";
    require_once "' . addslashes(dirname(__DIR__) . '/lib/server/class.os.php') . '";
    require_once "' . addslashes(dirname(__DIR__) . '/lib/server/class.database.php') . '";
    require_once "' . addslashes(dirname(__DIR__) . '/modules/Plugin/Plugin.php') . '";

    $_FILES = array(
        "plugin_zip" => array(
            "name" => "single_trav.zip",
            "type" => "application/zip",
            "tmp_name" => "' . addslashes($zipSingle) . '",
            "error" => UPLOAD_ERR_OK,
            "size" => filesize("' . addslashes($zipSingle) . '")
        )
    );
    $_POST = array("overwrite" => "1");
    $p = new Plugin(true);
    $p->admin_install();
    ';
    $scriptSingle = $tempZipDir . DIRECTORY_SEPARATOR . 'run_single.php';
    file_put_contents($scriptSingle, $runnerSingle);
    exec('php "' . $scriptSingle . '"', $outSingle, $ret1);
    $jsonSingle = json_decode(implode("\n", $outSingle), true);
    if (!isset($jsonSingle['success']) || $jsonSingle['success'] !== false || strpos($jsonSingle['msg'], 'traversal') === false) {
        throw new Exception("Single mode failed to reject path traversal: " . implode("\n", $outSingle));
    }

    // Subtest 4.2: Bundle Traversal
    $zipBundle = $tempZipDir . DIRECTORY_SEPARATOR . 'bundle_trav.zip';
    $z = new ZipArchive();
    $z->open($zipBundle, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $z->addFromString('plugin.json', json_encode(array(
        'type' => 'bundle',
        'plugin_id' => 'bundletrav',
        'name' => 'Bundle Trav',
        'modules' => array(array('module_name' => 'ModA')),
        'version' => '1.0.0'
    )));
    $z->addFromString('files/ModA/../../evil_bundle.php', 'echo "evil";');
    $z->close();

    $runnerBundle = '<?php
    require_once "' . addslashes(dirname(__DIR__) . '/lib/server/config.php') . '";
    require_once "' . addslashes(dirname(__DIR__) . '/lib/server/class.os.php') . '";
    require_once "' . addslashes(dirname(__DIR__) . '/lib/server/class.database.php') . '";
    require_once "' . addslashes(dirname(__DIR__) . '/modules/Plugin/Plugin.php') . '";

    $_FILES = array(
        "plugin_zip" => array(
            "name" => "bundle_trav.zip",
            "type" => "application/zip",
            "tmp_name" => "' . addslashes($zipBundle) . '",
            "error" => UPLOAD_ERR_OK,
            "size" => filesize("' . addslashes($zipBundle) . '")
        )
    );
    $_POST = array("overwrite" => "1");
    $p = new Plugin(true);
    $p->admin_install();
    ';
    $scriptBundle = $tempZipDir . DIRECTORY_SEPARATOR . 'run_bundle.php';
    file_put_contents($scriptBundle, $runnerBundle);
    exec('php "' . $scriptBundle . '"', $outBundle, $ret2);
    $jsonBundle = json_decode(implode("\n", $outBundle), true);
    if (!isset($jsonBundle['success']) || $jsonBundle['success'] !== false || strpos($jsonBundle['msg'], 'traversal') === false) {
        throw new Exception("Bundle mode failed to reject path traversal: " . implode("\n", $outBundle));
    }

    // Subtest 4.3: Valid Bundle extraction succeeds
    $zipValid = $tempZipDir . DIRECTORY_SEPARATOR . 'bundle_valid.zip';
    $z = new ZipArchive();
    $z->open($zipValid, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $z->addFromString('plugin.json', json_encode(array(
        'type' => 'bundle',
        'plugin_id' => 'secvalidsuite',
        'name' => 'Sec Valid Suite',
        'modules' => array(array('module_name' => 'SecValidMod')),
        'tables' => array('users', 'sec_valid_tbl'),
        'version' => '1.0.0'
    )));
    $z->addFromString('files/SecValidMod/SecValidMod.php', '<?php class SecValidMod extends Database {}');
    $z->addFromString('files/SecValidMod/SecValidMod.js', '// valid js');
    $z->close();

    $runnerValid = '<?php
    require_once "' . addslashes(dirname(__DIR__) . '/lib/server/config.php') . '";
    require_once "' . addslashes(dirname(__DIR__) . '/lib/server/class.os.php') . '";
    require_once "' . addslashes(dirname(__DIR__) . '/lib/server/class.database.php') . '";
    require_once "' . addslashes(dirname(__DIR__) . '/modules/Plugin/Plugin.php') . '";

    $_FILES = array(
        "plugin_zip" => array(
            "name" => "bundle_valid.zip",
            "type" => "application/zip",
            "tmp_name" => "' . addslashes($zipValid) . '",
            "error" => UPLOAD_ERR_OK,
            "size" => filesize("' . addslashes($zipValid) . '")
        )
    );
    $_POST = array("overwrite" => "1");
    $p = new Plugin(true);
    $p->admin_install();
    ';
    $scriptValid = $tempZipDir . DIRECTORY_SEPARATOR . 'run_valid.php';
    file_put_contents($scriptValid, $runnerValid);
    exec('php "' . $scriptValid . '"', $outValid, $ret3);
    $jsonValid = json_decode(implode("\n", $outValid), true);
    if (!isset($jsonValid['success']) || $jsonValid['success'] !== true) {
        throw new Exception("Valid bundle failed to install: " . implode("\n", $outValid));
    }

    // Verify stored tables_json in DB does NOT contain 'users' (SEC-01)
    global $plugin;
    $ref2 = new ReflectionClass($plugin);
    $pDb = $ref2->getProperty('dbFw');
    $pDb->setAccessible(true);
    $db = $pDb->getValue($plugin);
    $stmt = $db->query("SELECT tables_json FROM installed_plugins WHERE plugin_id = 'secvalidsuite'");
    $tablesJson = $stmt->fetchColumn();
    $decodedTables = json_decode($tablesJson, true);
    if (in_array('users', $decodedTables, true)) {
        throw new Exception("SEC-01 FAIL: 'users' table was saved into installed_plugins tables_json: $tablesJson");
    }
    if (!in_array('sec_valid_tbl', $decodedTables, true)) {
        throw new Exception("SEC-01 FAIL: 'sec_valid_tbl' was not saved into installed_plugins tables_json: $tablesJson");
    }

    // Clean up valid installed plugin
    $runnerUninstallValid = '<?php
    require_once "' . addslashes(dirname(__DIR__) . '/lib/server/config.php') . '";
    require_once "' . addslashes(dirname(__DIR__) . '/lib/server/class.os.php') . '";
    require_once "' . addslashes(dirname(__DIR__) . '/lib/server/class.database.php') . '";
    require_once "' . addslashes(dirname(__DIR__) . '/modules/Plugin/Plugin.php') . '";

    $_POST = array("plugin_id" => "secvalidsuite", "drop_tables" => "0");
    $p = new Plugin(true);
    $p->admin_uninstall();
    ';
    $scriptUn = $tempZipDir . DIRECTORY_SEPARATOR . 'run_un.php';
    file_put_contents($scriptUn, $runnerUninstallValid);
    exec('php "' . $scriptUn . '"');

    // Clean up temp dir
    @unlink($zipSingle);
    @unlink($scriptSingle);
    @unlink($zipBundle);
    @unlink($scriptBundle);
    @unlink($zipValid);
    @unlink($scriptValid);
    @unlink($scriptUn);
    @rmdir($tempZipDir);
});

echo "\n---------------------------------------------------------\n";
echo "SUMMARY: Passed: $passCount, Failed: $failCount\n";
echo "=========================================================\n";
if ($failCount > 0) {
    exit(1);
}
