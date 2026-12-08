<?php

class Plugin extends Database
{
    private $tempDir;
    private $modulesBaseDir;
    private $protectedTables = array(
        'modules',
        'actions',
        'group_has_modules',
        'group_has_actions',
        'user_has_modules',
        'user_has_actions',
        'installed_plugins',
        'sessions',
        'users',
        'groups'
    );
    private $reservedCoreModules = array(
        'plugin',
        'exportplugin',
        'export-plugin',
        'dashboard',
        'user',
        'group',
        'menu',
        'usermanagement',
        'user-management',
        'userotoritas',
        'user-otoritas',
        'userinfo',
        'user-info',
        'setting',
        'settingsaplikasi',
        'logactivity',
        'loginlock',
        'apiregistry',
        'apilog',
        'apiclient',
        'codemodule',
        'code-module',
        'databasebackup',
        'crudgenerator',
        'datainteropapi',
        'data-interop-api'
    );
    private $coreMigrationFiles = array(
        '2026_05_14_user_management_base.sql',
        '2026_05_16_post_module.sql',
        '2026_05_16_public_view.sql',
        '2026_05_18_code_module_edit_actions.sql',
        '2026_05_18_crud_generator_private_actions.sql',
        '2026_05_18_settings_private_actions.sql',
        '2026_05_19_login_lock_module.sql',
        '2026_05_19_login_lock_settings.sql',
        '2026_05_19_usermanagement_password_action.sql',
        '2026_05_19_usermanagement_password_check_action.sql',
        '2026_05_19_user_unit_scope.sql',
        '2026_05_20_session_idle_timeout_setting.sql',
        '2026_05_22_public_front_setting.sql',
        '2026_05_25_developer_mode_setting.sql',
        '2026_05_25_sample_upload_module.sql',
        '2026_05_30_api_gateway_clients.sql',
        '2026_05_31_api_management_menu.sql',
        '2026_05_31_default_log_all_actions.sql',
        '2026_06_03_database_backup_module.sql',
        '2026_10_30_01_create_plugin_management.sql',
        '2026_11_03_02_create_data_pilah_stored_functions.sql',
        '2026_11_03_03_create_data_pilah_reference_tables.sql',
        '2026_11_03_04_create_data_pilah_tables.sql',
        '2026_11_03_05_create_cms_hero_tables.sql',
        '2026_11_04_01_register_plugin_inspect_action.sql'
    );

    public function isCoreMigration($filename)
    {
        $baseName = strtolower(basename((string)$filename));
        if (in_array($baseName, array_map('strtolower', $this->coreMigrationFiles), true)) {
            return true;
        }

        // Ekstrak ID modul/identitas dari nama berkas migrasi
        // Format standar: YYYY_MM_DD_NN_{id}_install.sql atau YYYY_MM_DD_{id}.sql
        $cleaned = preg_replace('/^\d{4}_\d{2}_\d{2}(?:_\d+)?_/', '', $baseName);
        $extractedId = preg_replace('/(_install)?\.sql$/i', '', $cleaned);
        $extractedId = trim(str_replace('-', '_', $extractedId), '_');

        if ($extractedId !== '') {
            if ($this->isReservedCoreModule($extractedId) || in_array($extractedId, array('post', 'post_module'), true)) {
                return true;
            }
            foreach ($this->reservedCoreModules as $rcm) {
                $cleanRcm = $this->sanitizeMigrationPluginId($rcm);
                if ($cleanRcm !== '' && ($extractedId === $cleanRcm || $extractedId === $cleanRcm . '_module')) {
                    return true;
                }
            }
        }

        return false;
    }

    private function isReservedCoreModule($moduleName)
    {
        return in_array(strtolower(trim((string)$moduleName)), $this->reservedCoreModules, true);
    }

    private function isProtectedTable($tableName)
    {
        return in_array(strtolower(trim((string)$tableName)), $this->protectedTables, true);
    }

    private function filterProtectedTables($tables)
    {
        if (!is_array($tables)) {
            return array();
        }
        $filtered = array();
        foreach ($tables as $t) {
            $tblStr = strtolower(trim((string)$t));
            if ($tblStr !== '' && !in_array($tblStr, $this->protectedTables, true)) {
                $filtered[] = trim((string)$t);
            }
        }
        return array_values($filtered);
    }

    private function formatModuleTitle($moduleName)
    {
        $title = preg_replace('/([a-z0-9])([A-Z])/', '$1 $2', (string)$moduleName);
        $title = str_replace(array('_', '-'), ' ', $title);
        $title = preg_replace('/\s+/', ' ', trim($title));
        return ucwords($title);
    }

    private function detectManualModuleInZip(ZipArchive $zip)
    {
        $candidates = array();

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);

            // Skip directories and metadata/hidden files
            if (substr($entry, -1) === '/' || strpos($entry, '__MACOSX/') === 0) {
                continue;
            }
            $baseName = basename($entry);
            if ($baseName === '' || $baseName[0] === '.' || $baseName === 'Thumbs.db') {
                continue;
            }

            $ext = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));
            if ($ext !== 'php') {
                continue;
            }

            $modCandidate = pathinfo($baseName, PATHINFO_FILENAME);
            if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $modCandidate)) {
                continue;
            }

            // Tentukan prefix folder di dalam ZIP
            $dirName = dirname($entry);
            $dirPrefix = ($dirName === '.' || $dirName === '') ? '' : rtrim(str_replace('\\', '/', $dirName), '/') . '/';

            // Baca konten berkas PHP
            $phpContent = $zip->getFromIndex($i);
            if ($phpContent === false) {
                continue;
            }

            $hasJs = ($zip->locateName($dirPrefix . $modCandidate . '.js') !== false);
            $hasHtml = ($zip->locateName($dirPrefix . $modCandidate . '.html') !== false);
            $extendsDatabase = (bool)preg_match('/class\s+' . preg_quote($modCandidate, '/') . '\s+extends\s+[\\\\]?Database\b/i', $phpContent);
            $hasClass = (bool)preg_match('/class\s+' . preg_quote($modCandidate, '/') . '\b/i', $phpContent);

            // Kriteria: memiliki pasangan .js/.html ATAU class extends Database
            if (!$hasJs && !$hasHtml && !$extendsDatabase) {
                continue;
            }

            $score = 0;
            if ($extendsDatabase) {
                $score += 15;
            }
            if ($hasJs) {
                $score += 8;
            }
            if ($hasHtml) {
                $score += 5;
            }
            if ($hasClass && !$extendsDatabase) {
                $score += 3;
            }
            // Skenario A: nama folder sama persis dengan nama modul
            if ($dirPrefix !== '' && rtrim($dirPrefix, '/') === $modCandidate) {
                $score += 5;
            }
            // Skenario B: berkas langsung di root ZIP
            if ($dirPrefix === '') {
                $score += 2;
            }

            $candidates[] = array(
                'module_name' => $modCandidate,
                'prefix' => $dirPrefix,
                'entry' => $entry,
                'php_content' => $phpContent,
                'score' => $score
            );
        }

        if (empty($candidates)) {
            return null;
        }

        usort($candidates, function($a, $b) {
            return $b['score'] - $a['score'];
        });

        return $candidates[0];
    }

    private function detectTablesInZip(ZipArchive $zip, $prefix = '')
    {
        try {
            $allDbTables = $this->dbFw->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
            if (empty($allDbTables)) {
                return array();
            }

            $combinedContent = '';
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if ($prefix !== '' && strpos($name, $prefix) !== 0) {
                    continue;
                }
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (in_array($ext, array('php', 'sql', 'js', 'json', 'html'), true)) {
                    $c = $zip->getFromIndex($i);
                    if ($c !== false) {
                        $combinedContent .= "\n" . $c;
                    }
                }
            }

            $detected = array();
            $skipTables = array('modules', 'actions', 'group_has_modules', 'group_has_actions', 'installed_plugins', 'sessions', 'users', 'groups');
            foreach ($allDbTables as $tbl) {
                if (in_array(strtolower($tbl), $skipTables, true)) {
                    continue;
                }
                if (preg_match('/\b' . preg_quote($tbl, '/') . '\b/i', $combinedContent)) {
                    $detected[] = $tbl;
                }
            }
            return array_values(array_unique($detected));
        } catch (Exception $e) {
            return array();
        }
    }

    private function autoProvisionDirectories(array $moduleDirs, array $manifestDirs = array())
    {
        $projectRootDir = dirname($this->modulesBaseDir);
        $normalizedRoot = rtrim(str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $projectRootDir), DIRECTORY_SEPARATOR);

        $dirs = array();

        // 1. Dari manifest plugin.json
        foreach ($manifestDirs as $d) {
            $d = trim(str_replace(array('\\', '/'), '/', (string)$d), '/ ');
            if ($d !== '') {
                $dirs[] = $d;
            }
        }

        // 2. Dari pemindaian berkas PHP modul
        foreach ($moduleDirs as $mDir) {
            if (!is_dir($mDir)) continue;

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($mDir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $item) {
                if ($item->isFile() && strtolower($item->getExtension()) === 'php') {
                    $content = @file_get_contents($item->getRealPath());
                    if ($content === false) continue;

                    // Cari pola direktori upload: 'upload/...', 'uploads/...', 'public/uploads/...'
                    if (preg_match_all('/[\'"]((?:upload|uploads|public\/uploads)\/[a-zA-Z0-9_\/-]*)[\'"]/i', $content, $matches)) {
                        foreach ($matches[1] as $matchedPath) {
                            $normPath = trim(str_replace('\\', '/', $matchedPath), '/ ');
                            if (preg_match('/\.[a-zA-Z0-9]{2,5}$/', $normPath)) {
                                $normPath = dirname($normPath);
                            }
                            if ($normPath !== '' && $normPath !== '.' && strpos($normPath, '..') === false) {
                                $dirs[] = $normPath;
                            }
                        }
                    }
                }
            }
        }

        $created = array();
        foreach (array_unique($dirs) as $relDir) {
            if (strpos($relDir, '..') !== false || strpos($relDir, "\0") !== false) {
                continue;
            }
            if (preg_match('/^([a-zA-Z]:|\/|\\\\)/', $relDir)) {
                continue;
            }

            $fullPath = $normalizedRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relDir);
            $normFull = str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $fullPath);

            // Boundary confinement check
            if (strpos($normFull, $normalizedRoot . DIRECTORY_SEPARATOR) !== 0) {
                continue;
            }

            if (!is_dir($fullPath)) {
                if (@mkdir($fullPath, 0777, true)) {
                    $created[] = $relDir;
                    $idxFile = $fullPath . DIRECTORY_SEPARATOR . 'index.html';
                    if (!file_exists($idxFile)) {
                        @file_put_contents($idxFile, '');
                    }
                }
            } else {
                $created[] = $relDir;
            }
        }

        return $created;
    }

    private function autoDiscoverAndRegisterActions($moduleName, $moduleId = null)
    {
        $stmtMid = $this->dbFw->prepare('SELECT module_id, name FROM modules WHERE lower(module)=lower(:mname) OR lower(module_id)=lower(:mid) LIMIT 1');
        $stmtMid->execute(array(':mname' => $moduleName, ':mid' => $moduleId ?: strtolower($moduleName)));
        $modRow = $stmtMid->fetch(PDO::FETCH_ASSOC);

        $actualModuleId = $modRow ? $modRow['module_id'] : ($moduleId ?: strtolower($moduleName));
        $modTitle = $modRow ? $modRow['name'] : $this->formatModuleTitle($moduleName);

        $modDir = $this->modulesBaseDir . DIRECTORY_SEPARATOR . $moduleName;
        $phpFile = $modDir . DIRECTORY_SEPARATOR . $moduleName . '.php';

        $phpFiles = array();
        if (file_exists($phpFile)) {
            $phpFiles[] = $phpFile;
        } elseif (is_dir($modDir)) {
            $scanned = glob($modDir . DIRECTORY_SEPARATOR . '*.php');
            if (!empty($scanned)) {
                $phpFiles = $scanned;
            }
        }

        if (empty($phpFiles)) {
            return array();
        }

        $discoveredActions = array();
        foreach ($phpFiles as $fPath) {
            $content = @file_get_contents($fPath);
            if ($content === false) continue;

            if (preg_match_all('/(?:public\s+)?function\s+(admin_[a-zA-Z0-9_]+)\s*\(/i', $content, $matches)) {
                foreach (array_unique($matches[1]) as $fnName) {
                    $act = substr($fnName, 6);
                    $discoveredActions[$fnName] = array(
                        'action_id' => $fnName,
                        'option' => 'admin',
                        'action' => $act,
                        'description' => ucfirst(str_replace('_', ' ', $act)) . ' ' . $modTitle,
                        'log' => 1
                    );
                }
            }
        }

        if (!empty($discoveredActions)) {
            $stmtAct = $this->dbFw->prepare('
                INSERT INTO actions (module_id, action_id, `option`, `action`, description, log)
                VALUES (:module_id, :action_id, :option, :action, :description, :log)
                ON DUPLICATE KEY UPDATE
                    `option` = VALUES(`option`),
                    `action` = VALUES(`action`),
                    description = VALUES(description),
                    log = VALUES(log)
            ');

            foreach ($discoveredActions as $act) {
                $stmtAct->execute(array(
                    ':module_id' => $actualModuleId,
                    ':action_id' => $act['action_id'],
                    ':option' => $act['option'],
                    ':action' => $act['action'],
                    ':description' => $act['description'],
                    ':log' => $act['log']
                ));
            }

            $stmtGha = $this->dbFw->prepare("
                INSERT INTO group_has_actions (group_id, module_id, action_id)
                VALUES ('admin', :module_id, :action_id)
                ON DUPLICATE KEY UPDATE module_id = VALUES(module_id)
            ");

            foreach ($discoveredActions as $act) {
                $stmtGha->execute(array(
                    ':module_id' => $actualModuleId,
                    ':action_id' => $act['action_id']
                ));
            }
        }

        $this->dbFw->exec("
            INSERT INTO group_has_modules (group_id, module_id)
            SELECT 'admin', " . $this->dbFw->quote($actualModuleId) . "
            WHERE NOT EXISTS (SELECT 1 FROM group_has_modules WHERE group_id='admin' AND module_id=" . $this->dbFw->quote($actualModuleId) . ");
        ");

        return $discoveredActions;
    }

    public function __construct()
    {
        $args = func_get_args();
        parent::__construct(...$args);
        $this->tempDir = dirname(dirname(__DIR__)) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . 'temp';
        $this->modulesBaseDir = dirname(__DIR__);
        if (!is_dir($this->tempDir)) {
            @mkdir($this->tempDir, 0777, true);
        }
        $this->ensureTableSchema();
    }

    private function ensureTableSchema()
    {
        try {
            $hasInstalledPlugins = $this->dbFw->query("SHOW TABLES LIKE 'installed_plugins'")->fetchAll();
            if (empty($hasInstalledPlugins)) {
                $this->dbFw->exec("
                    CREATE TABLE IF NOT EXISTS installed_plugins (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        plugin_id VARCHAR(80) NOT NULL UNIQUE,
                        module_name VARCHAR(255) NOT NULL,
                        name VARCHAR(100) NOT NULL,
                        version VARCHAR(20) NOT NULL,
                        author VARCHAR(100) NULL,
                        target_menu VARCHAR(100) NULL,
                        tables_json TEXT NULL,
                        installed_by VARCHAR(50) NULL,
                        installed_at DATETIME NULL,
                        updated_at DATETIME NULL,
                        status TINYINT(1) DEFAULT 1,
                        is_bundle TINYINT(1) DEFAULT 0,
                        modules_json TEXT NULL,
                        migration_files TEXT NULL,
                        KEY installed_plugins_module_idx (module_name),
                        KEY installed_plugins_status_idx (status)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                ");
            } else {
                $cols = $this->dbFw->query("SHOW COLUMNS FROM installed_plugins LIKE 'is_bundle'")->fetchAll();
                if (empty($cols)) {
                    $this->dbFw->exec("ALTER TABLE installed_plugins ADD COLUMN is_bundle TINYINT(1) DEFAULT 0 AFTER status");
                }
                $cols2 = $this->dbFw->query("SHOW COLUMNS FROM installed_plugins LIKE 'modules_json'")->fetchAll();
                if (empty($cols2)) {
                    $this->dbFw->exec("ALTER TABLE installed_plugins ADD COLUMN modules_json TEXT NULL AFTER is_bundle");
                }
                $colsMig = $this->dbFw->query("SHOW COLUMNS FROM installed_plugins LIKE 'migration_files'")->fetchAll();
                if (empty($colsMig)) {
                    $this->dbFw->exec("ALTER TABLE installed_plugins ADD COLUMN migration_files TEXT NULL AFTER modules_json");
                }
                $this->dbFw->exec("ALTER TABLE installed_plugins MODIFY COLUMN module_name VARCHAR(255) NOT NULL");
            }
        } catch (Exception $e) {
            // Silently ignore
        }
    }

    protected function json($success, $msg = '', $data = array())
    {
        $response = array_merge(array('success' => (bool)$success, 'msg' => $msg), $data);
        echo json_encode($response);
        exit;
    }

    private function emptyBusinessTables(array $tables, array $explicitPluginTables = array())
    {
        if (empty($tables)) {
            return;
        }

        $frameworkTables = array(
            'modules',
            'actions',
            'group_has_modules',
            'group_has_actions',
            'user_has_modules',
            'user_has_actions',
            'installed_plugins',
            'sessions',
            'users',
            'groups'
        );
        $systemTables = array_merge($frameworkTables, array(
            'group_has_users',
            'user_has_unit',
            'settings',
            'schema_migrations',
            'backup_database',
            'log_activity',
            'log_login_failed',
            'tm_export'
        ));

        if (empty($explicitPluginTables)) {
            $explicitPluginTables = $tables;
        }

        $explicitLookup = array();
        foreach ($explicitPluginTables as $ep) {
            $cleanEp = strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '', (string)$ep)));
            if ($cleanEp !== '') {
                $explicitLookup[$cleanEp] = true;
            }
        }

        $prevFk = null;
        try {
            $prevFk = $this->dbFw->query('SELECT @@FOREIGN_KEY_CHECKS')->fetchColumn();
        } catch (Exception $e) {}

        try {
            $this->dbFw->exec('SET FOREIGN_KEY_CHECKS = 0;');
            foreach ($tables as $tbl) {
                $cleanTbl = strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '', (string)$tbl)));
                if ($cleanTbl === '' || in_array($cleanTbl, $systemTables, true)) {
                    continue;
                }
                // Jangan mengecualikan tabel ref_ jika tabel tersebut secara eksplisit terdaftar di dalam manifest plugin yang sedang di-install
                $isExplicit = isset($explicitLookup[$cleanTbl]);
                if (!$isExplicit && (strpos($cleanTbl, 'ref_') === 0 || strpos($cleanTbl, 'reff_') === 0)) {
                    continue;
                }
                try {
                    $this->dbFw->exec('TRUNCATE TABLE `' . $cleanTbl . '`;');
                } catch (Exception $e) {
                    try {
                        $this->dbFw->exec('DELETE FROM `' . $cleanTbl . '`;');
                    } catch (Exception $e2) {
                        // Abaikan jika tabel belum ada atau error minor
                    }
                }
            }
        } finally {
            $restoreFk = ($prevFk !== false && $prevFk !== null) ? (int)$prevFk : 1;
            try {
                $this->dbFw->exec('SET FOREIGN_KEY_CHECKS = ' . $restoreFk . ';');
            } catch (Exception $e) {}
        }
    }

    private function executeSqlScript($sqlContent, $skipData = false, $packageTables = array())
    {
        $lines = explode("\n", $sqlContent);
        $statements = array();
        $current = '';
        $delimiter = ';';
        $inSingleQuote = false;
        $inDoubleQuote = false;

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (strpos($trimmed, '--') === 0 || strpos($trimmed, '#') === 0) {
                continue;
            }

            if (preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', $line, $m)) {
                $delimiter = $m[1];
                continue;
            }

            $lineLen = strlen($line);
            $delimLen = strlen($delimiter);

            for ($i = 0; $i < $lineLen; $i++) {
                $char = $line[$i];
                $prevChar = ($i > 0) ? $line[$i - 1] : '';

                if ($char === "'" && $prevChar !== '\\' && !$inDoubleQuote) {
                    $inSingleQuote = !$inSingleQuote;
                } elseif ($char === '"' && $prevChar !== '\\' && !$inSingleQuote) {
                    $inDoubleQuote = !$inDoubleQuote;
                }

                if (!$inSingleQuote && !$inDoubleQuote && substr($line, $i, $delimLen) === $delimiter) {
                    $stmt = trim($current);
                    if ($stmt !== '') {
                        $statements[] = $stmt;
                    }
                    $current = '';
                    $i += ($delimLen - 1);
                } else {
                    $current .= $char;
                }
            }
            $current .= "\n";
        }

        $lastStmt = trim($current);
        if ($lastStmt !== '') {
            $statements[] = $lastStmt;
        }

        $frameworkTables = array(
            'modules',
            'actions',
            'group_has_modules',
            'group_has_actions',
            'user_has_modules',
            'user_has_actions',
            'installed_plugins',
            'sessions',
            'users',
            'groups'
        );
        $systemTables = array_merge($frameworkTables, array(
            'group_has_users',
            'user_has_unit',
            'settings',
            'schema_migrations',
            'backup_database',
            'log_activity',
            'log_login_failed',
            'tm_export'
        ));

        $explicitPackageTables = array();
        if (!empty($packageTables) && is_array($packageTables)) {
            foreach ($packageTables as $pt) {
                $cleanPt = strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '', (string)$pt)));
                if ($cleanPt !== '') {
                    $explicitPackageTables[$cleanPt] = true;
                }
            }
        }

        $businessTablesToEmpty = array();
        if (!empty($packageTables) && is_array($packageTables)) {
            foreach ($packageTables as $pt) {
                $cleanPt = strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '', (string)$pt)));
                if ($cleanPt !== '' && !in_array($cleanPt, $systemTables, true)) {
                    $businessTablesToEmpty[$cleanPt] = true;
                }
            }
        }

        foreach ($statements as $stmt) {
            if ($stmt === '') {
                continue;
            }

            // a) Bersihkan seluruh komentar SQL di awal statement (baik --, #, maupun multiple /* ... */)
            $cleanStmt = preg_replace('/^\s*(?:(?:--[^\r\n]*|#[^\r\n]*|\/\*.*?\*\/)\s*)*/s', '', $stmt);
            if ($cleanStmt === '') {
                continue;
            }

            // Kumpulkan tabel bisnis dari CREATE TABLE
            if (preg_match('/^\s*CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?\s+[`"]?([a-zA-Z0-9_]+)[`"]?/i', $cleanStmt, $cm)) {
                $createdTable = strtolower(trim($cm[1]));
                if (!in_array($createdTable, $systemTables, true)) {
                    $isExplicit = isset($explicitPackageTables[$createdTable]);
                    if ($isExplicit || (strpos($createdTable, 'ref_') !== 0 && strpos($createdTable, 'reff_') !== 0)) {
                        $businessTablesToEmpty[$createdTable] = true;
                    }
                }
            }

            // b) Deteksi INSERT / REPLACE
            $isInsertOrReplace = false;
            $insertTable = '';
            if (preg_match('/^\s*(?:INSERT\s+(?:LOW_PRIORITY\s+|DELAYED\s+|HIGH_PRIORITY\s+)?(?:IGNORE\s+)?(?:INTO\s+)?|REPLACE\s+(?:INTO\s+)?)[`"]?([a-zA-Z0-9_]+)[`"]?/i', $cleanStmt, $im)) {
                $isInsertOrReplace = true;
                $insertTable = strtolower(trim($im[1]));
                if (!in_array($insertTable, $systemTables, true)) {
                    $isExplicit = isset($explicitPackageTables[$insertTable]);
                    if ($isExplicit || (strpos($insertTable, 'ref_') !== 0 && strpos($insertTable, 'reff_') !== 0)) {
                        $businessTablesToEmpty[$insertTable] = true;
                    }
                }
            }

            // c) Jika $skipData aktif dan statement adalah INSERT/REPLACE ke non-framework table, lewati
            if ($skipData && $isInsertOrReplace) {
                if (!in_array($insertTable, $frameworkTables, true)) {
                    continue;
                }
            }

            $stmtToExec = $stmt;

            // Jika statement adalah INSERT INTO tanpa IGNORE dan tanpa ON DUPLICATE KEY UPDATE,
            // transformasikan secara cerdas menjadi INSERT IGNORE INTO
            if (preg_match('/^\s*INSERT\s+(?:LOW_PRIORITY\s+|DELAYED\s+|HIGH_PRIORITY\s+)?INTO\s+/i', $cleanStmt)) {
                if (!preg_match('/^\s*INSERT\s+(?:LOW_PRIORITY\s+|DELAYED\s+|HIGH_PRIORITY\s+)?IGNORE\s+INTO\s+/i', $cleanStmt) &&
                    !preg_match('/\bON\s+DUPLICATE\s+KEY\s+UPDATE\b/i', $cleanStmt)) {
                    $stmtToExec = preg_replace('/(\bINSERT(?:\s+(?:LOW_PRIORITY|DELAYED|HIGH_PRIORITY))?)\s+(INTO\b)/i', '$1 IGNORE $2', $stmtToExec, 1);
                }
            }

            // Eksekusi statement dan tangani error 1062 (Duplicate entry) dengan graceful warning / skip
            try {
                $this->dbFw->exec($stmtToExec);
            } catch (Exception $e) {
                $errorInfo = ($e instanceof PDOException && isset($e->errorInfo)) ? $e->errorInfo : array();
                $errorCode = isset($errorInfo[1]) ? (int)$errorInfo[1] : 0;
                $isDuplicate = ($errorCode === 1062
                    || $e->getCode() == 23000
                    || (string)$e->getCode() === '23000'
                    || stripos($e->getMessage(), 'Duplicate entry') !== false
                    || stripos($e->getMessage(), '1062') !== false);

                if ($isDuplicate) {
                    error_log('Plugin installer warning: Duplicate entry (1062) dilewati secara aman: ' . $e->getMessage() . ' | Query: ' . substr(trim($stmtToExec), 0, 160));
                    continue;
                }

                throw $e;
            }
        }

        // d) Jika $skipData aktif, kosongkan tabel-tabel bisnis plugin agar benar-benar berstatus kosong bersih
        if ($skipData && !empty($businessTablesToEmpty)) {
            $this->emptyBusinessTables(array_keys($businessTablesToEmpty), !empty($packageTables) ? $packageTables : array_keys($businessTablesToEmpty));
        }
    }

    private function deleteDirectory($dir)
    {
        if (!is_dir($dir)) {
            return false;
        }
        $files = array_diff(scandir($dir), array('.', '..'));
        foreach ($files as $file) {
            $filePath = $dir . DIRECTORY_SEPARATOR . $file;
            if (is_dir($filePath)) {
                $this->deleteDirectory($filePath);
            } else {
                @unlink($filePath);
            }
        }
        return @rmdir($dir);
    }

    public function admin_list()
    {
        $params = !empty($_POST) ? $_POST : $_GET;

        $sql = 'SELECT p.id, p.plugin_id, p.module_name, p.name, p.version, p.author, 
                       p.target_menu, p.tables_json, p.installed_by, p.installed_at, 
                       p.updated_at, p.status, p.is_bundle, p.modules_json,
                       m.module_id, m.active AS module_active, m.onmenu
                FROM installed_plugins p
                LEFT JOIN modules m ON (lower(p.module_name) = lower(m.module) OR lower(p.plugin_id) = lower(m.module_id))
                ORDER BY p.installed_at DESC, p.id DESC';

        $rows = $this->dbFwSelectAndReturnAll($sql, array(), true) ?: array();
        $data = array();

        $totalCount = count($rows);
        $activeCount = 0;
        $inactiveCount = 0;

        foreach ($rows as $row) {
            $item = (array)$row;
            $status = (int)$item['status'];
            if ($status === 1) {
                $activeCount++;
            } else {
                $inactiveCount++;
            }

            // Parse tables
            $tables = array();
            if (!empty($item['tables_json'])) {
                $decoded = json_decode($item['tables_json'], true);
                if (is_array($decoded)) {
                    $tables = $decoded;
                }
            }
            $item['tables'] = $tables;
            $item['tables_count'] = count($tables);

            // Parse modules for bundle
            $isBundle = (int)($item['is_bundle'] ?? 0) === 1;
            $modules = array();
            if (!empty($item['modules_json'])) {
                $decodedMods = json_decode($item['modules_json'], true);
                if (is_array($decodedMods)) {
                    $modules = $decodedMods;
                }
            }
            if ($isBundle && empty($modules)) {
                $modules = array_filter(array_map('trim', explode(',', $item['module_name'])));
            }
            $item['is_bundle'] = $isBundle;
            $item['modules'] = array_values($modules);
            $item['modules_count'] = count($modules);

            // Format timestamps
            $item['installed_at_formatted'] = !empty($item['installed_at']) ? date('d M Y, H:i', strtotime($item['installed_at'])) : '-';
            $item['updated_at_formatted'] = !empty($item['updated_at']) ? date('d M Y, H:i', strtotime($item['updated_at'])) : '-';

            // Check if directory exists on disk
            if ($isBundle && !empty($modules)) {
                $allDirsExist = true;
                foreach ($modules as $mName) {
                    $modNameStr = is_array($mName) ? ($mName['module_name'] ?? $mName['module'] ?? '') : (string)$mName;
                    if ($modNameStr !== '' && !is_dir($this->modulesBaseDir . DIRECTORY_SEPARATOR . $modNameStr)) {
                        $allDirsExist = false;
                        break;
                    }
                }
                $item['dir_exists'] = $allDirsExist;
            } else {
                $targetDir = $this->modulesBaseDir . DIRECTORY_SEPARATOR . $item['module_name'];
                $item['dir_exists'] = is_dir($targetDir);
            }

            $data[] = $item;
        }

        echo json_encode(array(
            'draw' => isset($params['draw']) ? (int)$params['draw'] : 1,
            'recordsTotal' => $totalCount,
            'recordsFiltered' => $totalCount,
            'data' => $data,
            'stats' => array(
                'total' => $totalCount,
                'active' => $activeCount,
                'inactive' => $inactiveCount
            )
        ));
        exit;
    }

    public function admin_inspect()
    {
        @set_time_limit(0);

        // 1. Validasi File Upload
        if (!isset($_FILES['plugin_zip']) || $_FILES['plugin_zip']['error'] !== UPLOAD_ERR_OK) {
            $errMsg = 'Tidak ada file yang diunggah atau upload gagal';
            if (isset($_FILES['plugin_zip']['error'])) {
                switch ($_FILES['plugin_zip']['error']) {
                    case UPLOAD_ERR_INI_SIZE:
                    case UPLOAD_ERR_FORM_SIZE:
                        $errMsg = 'Ukuran file melebihi batas maksimal server';
                        break;
                    case UPLOAD_ERR_PARTIAL:
                        $errMsg = 'File hanya terunggah sebagian';
                        break;
                    case UPLOAD_ERR_NO_FILE:
                        $errMsg = 'Silahkan pilih file paket plugin (.zip)';
                        break;
                }
            }
            $this->json(false, $errMsg);
        }

        $file = $_FILES['plugin_zip'];
        $origName = $file['name'];
        $tmpPath = $file['tmp_name'];
        $fileSize = $file['size'];

        // Cek ekstensi
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext !== 'zip') {
            $this->json(false, 'Hanya file berformat .zip yang diizinkan');
        }

        // Cek ukuran file (maksimal 25MB)
        if ($fileSize > 25 * 1024 * 1024) {
            $this->json(false, 'Ukuran file melebihi batas 25 MB');
        }

        // Cek magic bytes zip: PK\x03\x04 or PK\x05\x06 or PK\x07\x08
        $handle = fopen($tmpPath, 'rb');
        $magic = fread($handle, 4);
        fclose($handle);

        $validSignatures = array("PK\x03\x04", "PK\x05\x06", "PK\x07\x08");
        if (!in_array($magic, $validSignatures, true)) {
            $this->json(false, 'File bukan merupakan arsip ZIP yang valid (signature mismatch)');
        }

        // 2. Buka ZIP
        $zip = new ZipArchive();
        if ($zip->open($tmpPath) !== true) {
            $this->json(false, 'Gagal mengekstrak atau membaca file ZIP');
        }

        // 3. Zip Slip Protection & Security Inspection
        $hasManifest = false;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);

            // Cek path traversal (Zip Slip)
            if (strpos($entry, '..') !== false || strpos($entry, "\0") !== false) {
                $zip->close();
                $this->json(false, 'Keamanan: Arsip ditolak karena mengandung path traversal (' . htmlspecialchars($entry) . ')');
            }

            // Cek path absolut
            if (preg_match('/^([a-zA-Z]:|\/|\\\\)/', $entry)) {
                $zip->close();
                $this->json(false, 'Keamanan: Arsip ditolak karena mengandung path absolut');
            }

            if ($entry === 'plugin.json') {
                $hasManifest = true;
            }
        }

        $isManual = false;
        $manualPrefix = '';
        $pluginName = '';
        $pluginId = '';
        $type = 'single';
        $version = '1.0.0';
        $modulesCount = 1;
        $tablesCount = 0;

        if ($hasManifest) {
            // Baca manifest plugin.json
            $manifestContent = $zip->getFromName('plugin.json');
            $manifest = json_decode($manifestContent, true);
            if (!$manifest || !is_array($manifest)) {
                $zip->close();
                $this->json(false, 'File manifest "plugin.json" tidak valid atau rusak');
            }

            $isBundle = (isset($manifest['type']) && $manifest['type'] === 'bundle') || !empty($manifest['modules']);
            $type = $isBundle ? 'bundle' : (isset($manifest['type']) ? $manifest['type'] : 'single');
            $pluginId = isset($manifest['plugin_id']) ? strtolower(trim($manifest['plugin_id'])) : '';
            $pluginName = isset($manifest['name']) ? trim($manifest['name']) : '';
            $version = isset($manifest['version']) ? trim($manifest['version']) : '1.0.0';

            if ($isBundle) {
                $modulesCount = isset($manifest['modules']) && is_array($manifest['modules']) ? count($manifest['modules']) : 1;
            } else {
                $modulesCount = 1;
            }

            $tables = isset($manifest['tables']) && is_array($manifest['tables']) ? $this->filterProtectedTables($manifest['tables']) : array();
            $tablesCount = count($tables);
        } else {
            // Deteksi manual module in ZIP
            $detectedManual = $this->detectManualModuleInZip($zip);
            if (!$detectedManual) {
                $zip->close();
                $this->json(false, 'File manifest "plugin.json" tidak ditemukan dan tidak dapat mendeteksi modul yang valid di dalam file ZIP.');
            }

            $isManual = true;
            $type = 'manual';
            $manualPrefix = $detectedManual['prefix'];
            $moduleName = $detectedManual['module_name'];
            $pluginId = strtolower($moduleName);
            $pluginName = $this->formatModuleTitle($moduleName);
            $version = '1.0.0';
            $modulesCount = 1;

            $tables = $this->filterProtectedTables($this->detectTablesInZip($zip, $manualPrefix));
            $tablesCount = count($tables);
        }

        // Pindai install.sql jika ada untuk mendeteksi data DML
        $installSqlContent = false;
        if (!$isManual) {
            $installSqlContent = $zip->getFromName('install.sql');
        } else {
            if ($manualPrefix !== '' && $zip->locateName($manualPrefix . 'install.sql') !== false) {
                $installSqlContent = $zip->getFromName($manualPrefix . 'install.sql');
            } elseif ($zip->locateName('install.sql') !== false) {
                $installSqlContent = $zip->getFromName('install.sql');
            }
        }

        $zip->close();

        $hasDmlData = false;
        $dataRowsCount = 0;

        if ($installSqlContent !== false && trim($installSqlContent) !== '') {
            $frameworkTables = array(
                'modules',
                'actions',
                'group_has_modules',
                'group_has_actions',
                'user_has_modules',
                'user_has_actions',
                'installed_plugins',
                'sessions',
                'users',
                'groups'
            );

            // Parsing SQL untuk mendeteksi statement INSERT / REPLACE
            $lines = explode("\n", $installSqlContent);
            $statements = array();
            $current = '';
            $delimiter = ';';
            $inSingleQuote = false;
            $inDoubleQuote = false;

            foreach ($lines as $line) {
                $trimmed = trim($line);
                if (strpos($trimmed, '--') === 0 || strpos($trimmed, '#') === 0) {
                    continue;
                }

                if (preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', $line, $m)) {
                    $delimiter = $m[1];
                    continue;
                }

                $lineLen = strlen($line);
                $delimLen = strlen($delimiter);

                for ($i = 0; $i < $lineLen; $i++) {
                    $char = $line[$i];
                    $prevChar = ($i > 0) ? $line[$i - 1] : '';

                    if ($char === "'" && $prevChar !== '\\' && !$inDoubleQuote) {
                        $inSingleQuote = !$inSingleQuote;
                    } elseif ($char === '"' && $prevChar !== '\\' && !$inSingleQuote) {
                        $inDoubleQuote = !$inDoubleQuote;
                    }

                    if (!$inSingleQuote && !$inDoubleQuote && substr($line, $i, $delimLen) === $delimiter) {
                        $stmt = trim($current);
                        if ($stmt !== '') {
                            $statements[] = $stmt;
                        }
                        $current = '';
                        $i += ($delimLen - 1);
                    } else {
                        $current .= $char;
                    }
                }
                $current .= "\n";
            }

            $lastStmt = trim($current);
            if ($lastStmt !== '') {
                $statements[] = $lastStmt;
            }

            foreach ($statements as $stmt) {
                if ($stmt === '') {
                    continue;
                }
                $cleanStmt = preg_replace('/^\s*(?:(?:--[^\r\n]*|#[^\r\n]*|\/\*.*?\*\/)\s*)*/s', '', $stmt);
                if ($cleanStmt === '') {
                    continue;
                }
                if (preg_match('/^\s*(?:INSERT\s+(?:LOW_PRIORITY\s+|DELAYED\s+|HIGH_PRIORITY\s+)?(?:IGNORE\s+)?(?:INTO\s+)?|REPLACE\s+(?:INTO\s+)?)[`"]?([a-zA-Z0-9_]+)[`"]?/i', $cleanStmt, $m)) {
                    $targetTable = strtolower(trim($m[1]));
                    if (!in_array($targetTable, $frameworkTables, true)) {
                        $hasDmlData = true;

                        // Hitung perkiraan baris data
                        if (preg_match('/\bVALUES\s*(.*)$/is', $cleanStmt, $vMatch)) {
                            $tupleCount = preg_match_all('/\)\s*(?:,|$)/', $vMatch[1], $dummy);
                            $dataRowsCount += ($tupleCount > 0 ? $tupleCount : 1);
                        } else {
                            $dataRowsCount += 1;
                        }
                    }
                }
            }
        }

        $hasData = ($hasDmlData && $dataRowsCount > 0);

        $extraFilesCount = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $eName = $zip->getNameIndex($i);
            if (strpos($eName, 'extra_files/') === 0 && substr($eName, -1) !== '/') {
                $extraFilesCount++;
            }
        }
        $reqDirsCount = ($hasManifest && !empty($manifest['required_directories']) && is_array($manifest['required_directories'])) ? count($manifest['required_directories']) : 0;

        $this->json(true, 'Paket berhasil diinspeksi', array(
            'plugin_id' => $pluginId,
            'plugin_name' => $pluginName,
            'type' => $type,
            'version' => $version,
            'modules_count' => (int)$modulesCount,
            'tables_count' => (int)$tablesCount,
            'has_data' => (bool)$hasData,
            'data_rows_count' => (int)$dataRowsCount,
            'is_manual' => (bool)$isManual,
            'extra_files_count' => (int)$extraFilesCount,
            'required_directories_count' => (int)$reqDirsCount
        ));
    }

    public function admin_upload()
    {
        $this->admin_install();
    }

    public function admin_install()
    {
        @set_time_limit(0);
        $params = !empty($_POST) ? $_POST : $_GET;

        // 1. Validasi File Upload
        if (!isset($_FILES['plugin_zip']) || $_FILES['plugin_zip']['error'] !== UPLOAD_ERR_OK) {
            $errMsg = 'Tidak ada file yang diunggah atau upload gagal';
            if (isset($_FILES['plugin_zip']['error'])) {
                switch ($_FILES['plugin_zip']['error']) {
                    case UPLOAD_ERR_INI_SIZE:
                    case UPLOAD_ERR_FORM_SIZE:
                        $errMsg = 'Ukuran file melebihi batas maksimal server';
                        break;
                    case UPLOAD_ERR_PARTIAL:
                        $errMsg = 'File hanya terunggah sebagian';
                        break;
                    case UPLOAD_ERR_NO_FILE:
                        $errMsg = 'Silahkan pilih file paket plugin (.zip)';
                        break;
                }
            }
            $this->json(false, $errMsg);
        }

        $file = $_FILES['plugin_zip'];
        $origName = $file['name'];
        $tmpPath = $file['tmp_name'];
        $fileSize = $file['size'];

        // Cek ekstensi
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext !== 'zip') {
            $this->json(false, 'Hanya file berformat .zip yang diizinkan');
        }

        // Cek ukuran file (maksimal 25MB)
        if ($fileSize > 25 * 1024 * 1024) {
            $this->json(false, 'Ukuran file melebihi batas 25 MB');
        }

        // Cek magic bytes zip: PK\x03\x04 or PK\x05\x06 or PK\x07\x08
        $handle = fopen($tmpPath, 'rb');
        $magic = fread($handle, 4);
        fclose($handle);

        $validSignatures = array("PK\x03\x04", "PK\x05\x06", "PK\x07\x08");
        if (!in_array($magic, $validSignatures, true)) {
            $this->json(false, 'File bukan merupakan arsip ZIP yang valid (signature mismatch)');
        }

        // 2. Buka ZIP
        $zip = new ZipArchive();
        if ($zip->open($tmpPath) !== true) {
            $this->json(false, 'Gagal mengekstrak atau membaca file ZIP');
        }

        // 3. Zip Slip Protection & Security Inspection
        $hasManifest = false;
        $zipFiles = array();
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);

            // Cek path traversal (Zip Slip)
            if (strpos($entry, '..') !== false || strpos($entry, "\0") !== false) {
                $zip->close();
                $this->json(false, 'Keamanan: Arsip ditolak karena mengandung path traversal (' . htmlspecialchars($entry) . ')');
            }

            // Cek path absolut
            if (preg_match('/^([a-zA-Z]:|\/|\\\\)/', $entry)) {
                $zip->close();
                $this->json(false, 'Keamanan: Arsip ditolak karena mengandung path absolut');
            }

            if ($entry === 'plugin.json') {
                $hasManifest = true;
            }

            $zipFiles[] = $entry;
        }

        $isManual = false;
        $manualPrefix = '';
        $detectedManual = null;
        $currentUser = $this->getUserLogin() ?: 'admin';

        if ($hasManifest) {
            // 4. Baca dan Validasi plugin.json
            $manifestContent = $zip->getFromName('plugin.json');
            $manifest = json_decode($manifestContent, true);
            if (!$manifest || !is_array($manifest)) {
                $zip->close();
                $this->json(false, 'File manifest "plugin.json" tidak valid atau rusak');
            }

            $isBundle = (isset($manifest['type']) && $manifest['type'] === 'bundle') || !empty($manifest['modules']);

            $pluginId = isset($manifest['plugin_id']) ? strtolower(trim($manifest['plugin_id'])) : '';
            $pluginName = isset($manifest['name']) ? trim($manifest['name']) : '';
            $version = isset($manifest['version']) ? trim($manifest['version']) : '1.0.0';
            $author = isset($manifest['author']) ? trim($manifest['author']) : 'Admin';
            $targetMenu = isset($manifest['target_menu']) ? trim($manifest['target_menu']) : '030;Administrator/';
            $tables = isset($manifest['tables']) && is_array($manifest['tables']) ? $this->filterProtectedTables($manifest['tables']) : array();

            if ($pluginId === '' || $pluginName === '') {
                $zip->close();
                $this->json(false, 'Manifest tidak lengkap: "plugin_id" dan "name" wajib diisi');
            }

            if (!preg_match('/^[a-z0-9_-]+$/', $pluginId)) {
                $zip->close();
                $this->json(false, 'Plugin ID tidak valid: "' . htmlspecialchars($pluginId) . '" (hanya huruf kecil, angka, strip, dan garis bawah)');
            }

            $bundleModules = array();
            $bundleModuleNames = array();
            $bundleModuleDirs = array();
            $moduleName = '';
            $targetModuleDir = '';

            if ($isBundle) {
                if (empty($manifest['modules']) || !is_array($manifest['modules'])) {
                    $zip->close();
                    $this->json(false, 'Manifest bundle tidak valid: array "modules" tidak boleh kosong');
                }

                foreach ($manifest['modules'] as $modEntry) {
                    $mName = is_array($modEntry) ? trim($modEntry['module_name'] ?? $modEntry['module'] ?? '') : trim($modEntry);
                    $mId = is_array($modEntry) ? trim($modEntry['module_id'] ?? '') : '';
                    if ($mName === '' || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $mName)) {
                        $zip->close();
                        $this->json(false, 'Nama modul dalam bundle tidak valid: "' . htmlspecialchars($mName) . '"');
                    }
                    if ($this->isReservedCoreModule($mName)) {
                        $zip->close();
                        $this->json(false, 'Modul "' . htmlspecialchars($mName) . '" dalam bundle merupakan modul inti sistem yang dicadangkan dan tidak boleh ditimpa');
                    }
                    $bundleModules[] = array(
                        'module_name' => $mName,
                        'module_id' => $mId ?: strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', $mName)),
                        'name' => is_array($modEntry) ? ($modEntry['name'] ?? $mName) : $mName
                    );
                    $bundleModuleNames[] = $mName;
                    $bundleModuleDirs[] = $this->modulesBaseDir . DIRECTORY_SEPARATOR . $mName;
                }
            } else {
                $moduleName = isset($manifest['module_name']) ? trim($manifest['module_name']) : '';
                if ($moduleName === '' || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $moduleName)) {
                    $zip->close();
                    $this->json(false, 'Nama modul tidak valid: "' . htmlspecialchars($moduleName) . '" (hanya alfanumerik dan garis bawah)');
                }
                if ($this->isReservedCoreModule($moduleName)) {
                    $zip->close();
                    $this->json(false, 'Modul "' . htmlspecialchars($moduleName) . '" merupakan modul inti sistem yang dicadangkan dan tidak boleh digunakan');
                }
                $targetModuleDir = $this->modulesBaseDir . DIRECTORY_SEPARATOR . $moduleName;
            }
        } else {
            // Smart Auto-Detect / Fallback untuk impor ZIP manual (tanpa plugin.json)
            $detectedManual = $this->detectManualModuleInZip($zip);
            if (!$detectedManual) {
                $zip->close();
                $this->json(false, 'File manifest "plugin.json" tidak ditemukan dan tidak dapat mendeteksi modul yang valid di dalam file ZIP. Pastikan file ZIP berisi berkas utama modul PHP (contoh: NamaModul.php yang mendefinisikan class NamaModul extends Database, serta berkas pasangan NamaModul.js).');
            }

            $isManual = true;
            $isBundle = false;
            $bundleModules = array();
            $bundleModuleNames = array();
            $bundleModuleDirs = array();

            $moduleName = $detectedManual['module_name'];
            $manualPrefix = $detectedManual['prefix'];

            if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $moduleName)) {
                $zip->close();
                $this->json(false, 'Nama modul hasil deteksi tidak valid: "' . htmlspecialchars($moduleName) . '"');
            }

            if ($this->isReservedCoreModule($moduleName)) {
                $zip->close();
                $this->json(false, 'Modul "' . htmlspecialchars($moduleName) . '" merupakan modul inti sistem yang dicadangkan dan tidak boleh digunakan / ditimpa');
            }

            $pluginId = strtolower($moduleName);
            $pluginName = $this->formatModuleTitle($moduleName);
            $version = '1.0.0';
            $author = $currentUser ?: 'Manual Import';

            // Resolusi Target Menu
            $targetMenu = '';
            $stmtCheckMenu = $this->dbFw->prepare('SELECT menu FROM modules WHERE lower(module) = lower(:mname) OR lower(module_id) = lower(:mid) LIMIT 1');
            $stmtCheckMenu->execute(array(':mname' => $moduleName, ':mid' => $pluginId));
            $existingMenu = $stmtCheckMenu->fetchColumn();
            if ($existingMenu && trim($existingMenu) !== '') {
                $targetMenu = trim($existingMenu);
            } elseif (!empty($params['target_menu'])) {
                $targetMenu = trim($params['target_menu']);
            } else {
                $stmtHasTab = $this->dbFw->prepare("SELECT 1 FROM modules WHERE menu = '030;Manajemen Tabel/' LIMIT 1");
                $stmtHasTab->execute();
                if ($stmtHasTab->fetchColumn()) {
                    $targetMenu = '030;Manajemen Tabel/';
                } else {
                    $targetMenu = '030;Administrator/';
                }
            }

            $tables = $this->filterProtectedTables($this->detectTablesInZip($zip, $manualPrefix));
            $targetModuleDir = $this->modulesBaseDir . DIRECTORY_SEPARATOR . $moduleName;
        }

        // 5. Cek Overwrite & Skip Data / Include Data
        $overwrite = isset($params['overwrite']) && in_array($params['overwrite'], array(1, '1', true, 'true'), true);
        if (isset($params['include_data'])) {
            $includeData = in_array($params['include_data'], array(1, '1', true, 'true'), true);
            $skipData = !$includeData;
        } elseif (isset($params['skip_data'])) {
            $skipData = in_array($params['skip_data'], array(1, '1', true, 'true'), true);
        } else {
            $skipData = false;
        }

        $stmtCheck = $this->dbFw->prepare('SELECT id, plugin_id FROM installed_plugins WHERE plugin_id = :pid LIMIT 1');
        $stmtCheck->execute(array(':pid' => $pluginId));
        $existingPlugin = $stmtCheck->fetch(PDO::FETCH_ASSOC);

        $hasExistingDir = false;
        if ($isBundle) {
            foreach ($bundleModuleDirs as $bDir) {
                if (is_dir($bDir)) {
                    $hasExistingDir = true;
                    break;
                }
            }
        } else {
            $hasExistingDir = is_dir($targetModuleDir);
        }

        if (($hasExistingDir || $existingPlugin) && !$overwrite) {
            $zip->close();
            $this->json(false, 'Plugin "' . htmlspecialchars($pluginName) . '" atau folder modul yang terkait sudah terpasang. Centang opsi "Izinkan Timpa (Overwrite)" jika ingin memperbarui.');
        }

        // 6. Eksekusi Instalasi dalam Atomic Transaction
        $createdDirs = array();
        $this->dbFw->beginTransaction();

        try {
            // A. Eksekusi install.sql jika ada
            $installSqlContent = false;
            if (!$isManual) {
                $installSqlContent = $zip->getFromName('install.sql');
            } else {
                if ($manualPrefix !== '' && $zip->locateName($manualPrefix . 'install.sql') !== false) {
                    $installSqlContent = $zip->getFromName($manualPrefix . 'install.sql');
                } elseif ($zip->locateName('install.sql') !== false) {
                    $installSqlContent = $zip->getFromName('install.sql');
                }
            }

            $hasInstallSql = ($installSqlContent !== false && trim($installSqlContent) !== '');
            if ($hasInstallSql) {
                $this->executeSqlScript($installSqlContent, $skipData, $tables);
            } elseif ($skipData && !empty($tables)) {
                $this->emptyBusinessTables($tables, $tables);
            }

            // B. Ekstrak file modul
            $extractedFilesCount = 0;

            if ($isBundle) {
                // Ekstraksi untuk bundle: files/{ModuleName}/... -> modules/{ModuleName}/...
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entryName = $zip->getNameIndex($i);
                    if (strpos($entryName, 'files/') === 0) {
                        $rel = substr($entryName, strlen('files/'));
                        if ($rel === '') continue;

                        $parts = explode('/', $rel, 2);
                        $mName = $parts[0];
                        $mSub = isset($parts[1]) ? $parts[1] : '';

                        // Validasi SEC-01: Pastikan $mName terdaftar di bundleModuleNames
                        if (!in_array($mName, $bundleModuleNames, true)) {
                            throw new Exception('Modul "' . $mName . '" dalam berkas ZIP tidak terdaftar di dalam manifest bundle.');
                        }

                        // Validasi SEC-01: Pastikan tidak menimpa modul inti sistem yang dicadangkan
                        if ($this->isReservedCoreModule($mName)) {
                            throw new Exception('Modul "' . $mName . '" merupakan modul inti sistem yang dicadangkan dan tidak boleh ditimpa.');
                        }

                        if (strpos($rel, '..') !== false || strpos($rel, "\0") !== false) {
                            throw new Exception('Keamanan: Berkas ditolak karena mengandung path traversal (' . htmlspecialchars($rel) . ')');
                        }

                        $modDestBase = $this->modulesBaseDir . DIRECTORY_SEPARATOR . $mName;
                        if (!is_dir($modDestBase)) {
                            if (!@mkdir($modDestBase, 0777, true)) {
                                throw new Exception('Gagal membuat direktori modul: ' . $modDestBase);
                            }
                            $createdDirs[] = $modDestBase;
                        }

                        if ($mSub === '' || substr($mSub, -1) === '/') {
                            if ($mSub !== '') {
                                $subDir = $modDestBase . DIRECTORY_SEPARATOR . rtrim(str_replace('/', DIRECTORY_SEPARATOR, $mSub), DIRECTORY_SEPARATOR);
                                $normSubDir = str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $subDir);
                                $normBase = rtrim(str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $modDestBase), DIRECTORY_SEPARATOR);
                                if (strpos($normSubDir, $normBase . DIRECTORY_SEPARATOR) !== 0) {
                                    throw new Exception('Keamanan: Deteksi path traversal pada ekstraksi direktori bundle: ' . $rel);
                                }
                                if (!is_dir($subDir)) {
                                    @mkdir($subDir, 0777, true);
                                }
                            }
                            continue;
                        }

                        $destFile = $modDestBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $mSub);

                        // Secondary Boundary Confinement: Pastikan $normDest selalu diawali $normBase
                        $normBase = rtrim(str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $modDestBase), DIRECTORY_SEPARATOR);
                        $normDest = str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $destFile);
                        if (strpos($normDest, $normBase . DIRECTORY_SEPARATOR) !== 0) {
                            throw new Exception('Keamanan: Deteksi path traversal pada ekstraksi berkas bundle: ' . $rel);
                        }

                        $destDir = dirname($destFile);
                        if (!is_dir($destDir)) {
                            @mkdir($destDir, 0777, true);
                        }

                        $content = $zip->getFromIndex($i);
                        if ($content === false || file_put_contents($destFile, $content) === false) {
                            throw new Exception('Gagal menulis berkas modul: ' . $rel);
                        }
                        $extractedFilesCount++;
                    }
                }
            } elseif (!$isManual) {
                // Ekstraksi untuk single module standar: files/... -> modules/{moduleName}/...
                if ($this->isReservedCoreModule($moduleName)) {
                    throw new Exception('Modul "' . $moduleName . '" merupakan modul inti sistem yang dicadangkan dan tidak boleh ditimpa.');
                }

                if (!is_dir($targetModuleDir)) {
                    if (!@mkdir($targetModuleDir, 0777, true)) {
                        throw new Exception('Gagal membuat direktori modul: ' . $targetModuleDir);
                    }
                    $createdDirs[] = $targetModuleDir;
                }

                $normBase = rtrim(str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $targetModuleDir), DIRECTORY_SEPARATOR);

                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entryName = $zip->getNameIndex($i);
                    if (strpos($entryName, 'files/') === 0) {
                        $relativeFilePath = substr($entryName, strlen('files/'));
                        if ($relativeFilePath === '') continue;

                        if (strpos($relativeFilePath, '..') !== false || strpos($relativeFilePath, "\0") !== false) {
                            throw new Exception('Keamanan: Berkas ditolak karena mengandung path traversal (' . htmlspecialchars($relativeFilePath) . ')');
                        }

                        $destFile = $targetModuleDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeFilePath);

                        // Secondary Boundary Confinement: Pastikan $normDest selalu diawali $normBase
                        $normDest = str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $destFile);
                        if (strpos($normDest, $normBase . DIRECTORY_SEPARATOR) !== 0) {
                            throw new Exception('Keamanan: Deteksi path traversal pada ekstraksi berkas: ' . $relativeFilePath);
                        }

                        if (substr($relativeFilePath, -1) === '/') {
                            if (!is_dir($destFile)) {
                                @mkdir($destFile, 0777, true);
                            }
                            continue;
                        }

                        $destDir = dirname($destFile);
                        if (!is_dir($destDir)) {
                            @mkdir($destDir, 0777, true);
                        }

                        $content = $zip->getFromIndex($i);
                        if ($content === false || file_put_contents($destFile, $content) === false) {
                            throw new Exception('Gagal menulis berkas modul: ' . $relativeFilePath);
                        }
                        $extractedFilesCount++;
                    }
                }
            } else {
                // Ekstraksi untuk modul manual (Skenario A & Skenario B)
                if ($this->isReservedCoreModule($moduleName)) {
                    throw new Exception('Modul "' . $moduleName . '" merupakan modul inti sistem yang dicadangkan dan tidak boleh ditimpa.');
                }

                if (!is_dir($targetModuleDir)) {
                    if (!@mkdir($targetModuleDir, 0777, true)) {
                        throw new Exception('Gagal membuat direktori modul: ' . $targetModuleDir);
                    }
                    $createdDirs[] = $targetModuleDir;
                }

                $normalizedTargetDir = rtrim(str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $targetModuleDir), DIRECTORY_SEPARATOR);

                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entryName = $zip->getNameIndex($i);

                    // Normalisasi path sesuai skenario
                    if ($manualPrefix !== '') {
                        if (strpos($entryName, $manualPrefix) !== 0) {
                            continue;
                        }
                        $rel = substr($entryName, strlen($manualPrefix));
                    } else {
                        $rel = $entryName;
                    }

                    if ($rel === '' || $rel === false) {
                        continue;
                    }

                    // Lewati berkas metadata MacOS atau hidden files
                    if (strpos($rel, '__MACOSX/') === 0 || basename($rel) === '.DS_Store' || basename($rel) === 'Thumbs.db') {
                        continue;
                    }

                    // Lewati manifest atau install.sql di root modul manual jika ada
                    if ($rel === 'plugin.json' || $rel === 'install.sql') {
                        continue;
                    }

                    // Proteksi Zip Slip
                    if (strpos($rel, '..') !== false || strpos($rel, "\0") !== false) {
                        throw new Exception('Keamanan: Berkas ditolak karena mengandung path traversal (' . htmlspecialchars($rel) . ')');
                    }

                    $destFile = $targetModuleDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                    $normalizedDest = str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $destFile);
                    if (strpos($normalizedDest, $normalizedTargetDir . DIRECTORY_SEPARATOR) !== 0) {
                        throw new Exception('Keamanan: Deteksi path traversal pada ekstraksi berkas: ' . $rel);
                    }

                    if (substr($rel, -1) === '/') {
                        if (!is_dir($destFile)) {
                            @mkdir($destFile, 0777, true);
                        }
                        continue;
                    }

                    $destDir = dirname($destFile);
                    if (!is_dir($destDir)) {
                        @mkdir($destDir, 0777, true);
                    }

                    $content = $zip->getFromIndex($i);
                    if ($content === false || file_put_contents($destFile, $content) === false) {
                        throw new Exception('Gagal menulis berkas modul: ' . $rel);
                    }
                    $extractedFilesCount++;
                }
            }

            // Ekstraksi berkas tambahan (extra_files/...) langsung ke root project basefw-og/{path}
            $projectRootDir = dirname($this->modulesBaseDir);
            $normalizedProjectRoot = rtrim(str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $projectRootDir), DIRECTORY_SEPARATOR);

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if (strpos($entryName, 'extra_files/') === 0) {
                    $relPath = substr($entryName, strlen('extra_files/'));
                    if ($relPath === '' || $relPath === false) {
                        continue;
                    }

                    // Proteksi path traversal & null-byte
                    if (strpos($relPath, '..') !== false || strpos($relPath, "\0") !== false) {
                        throw new Exception('Keamanan: Berkas extra ditolak karena mengandung path traversal (' . htmlspecialchars($relPath) . ')');
                    }

                    // Cek path absolut
                    if (preg_match('/^([a-zA-Z]:|\/|\\\\)/', $relPath)) {
                        throw new Exception('Keamanan: Berkas extra ditolak karena mengandung path absolut');
                    }

                    $destFile = $normalizedProjectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
                    $normDest = str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $destFile);

                    // Boundary confinement check: pastikan selalu di dalam project root
                    if (strpos($normDest, $normalizedProjectRoot . DIRECTORY_SEPARATOR) !== 0) {
                        throw new Exception('Keamanan: Deteksi path traversal pada ekstraksi berkas ekstra: ' . $relPath);
                    }

                    if (substr($relPath, -1) === '/') {
                        if (!is_dir($destFile)) {
                            @mkdir($destFile, 0777, true);
                        }
                        continue;
                    }

                    $destDir = dirname($destFile);
                    if (!is_dir($destDir)) {
                        @mkdir($destDir, 0777, true);
                    }

                    $content = $zip->getFromIndex($i);
                    if ($content === false || file_put_contents($destFile, $content) === false) {
                        throw new Exception('Gagal menulis berkas ekstra: ' . $relPath);
                    }
                    $extractedFilesCount++;
                }
            }

            // Pindai berkas migrasi di dalam arsip ZIP (migrations/*.sql)
            $zipMigrationFiles = array();
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if (strpos($entryName, 'migrations/') === 0 && strtolower(substr($entryName, -4)) === '.sql') {
                    $relMigrationPath = substr($entryName, strlen('migrations/'));
                    if ($relMigrationPath === '' || strpos($relMigrationPath, '..') !== false || strpos($relMigrationPath, "\0") !== false) {
                        continue;
                    }
                    $baseMigrationFilename = basename($relMigrationPath);
                    if ($baseMigrationFilename === '' || $baseMigrationFilename[0] === '.') {
                        continue;
                    }
                    $migContent = $zip->getFromIndex($i);
                    if ($migContent !== false) {
                        $zipMigrationFiles[] = array(
                            'filename' => $baseMigrationFilename,
                            'content' => $migContent
                        );
                    }
                }
            }

            $zip->close();

            // Auto-provisioning direktori upload & aset
            $installedModuleDirs = $isBundle ? $bundleModuleDirs : array($targetModuleDir);
            $reqDirsManifest = (!empty($manifest['required_directories']) && is_array($manifest['required_directories'])) ? $manifest['required_directories'] : array();
            $provisionedDirs = $this->autoProvisionDirectories($installedModuleDirs, $reqDirsManifest);

            // C. Auto-registrasi tabel modules & actions jika install.sql tidak ada
            if ($isManual && !$hasInstallSql) {
                // 1. Tentukan actual module_id
                $stmtMid = $this->dbFw->prepare('SELECT module_id FROM modules WHERE lower(module)=lower(:mname) OR lower(module_id)=lower(:mid) LIMIT 1');
                $stmtMid->execute(array(':mname' => $moduleName, ':mid' => $pluginId));
                $actualModuleId = $stmtMid->fetchColumn() ?: $pluginId;

                // 2. Daftarkan ke tabel modules
                $stmtModReg = $this->dbFw->prepare('
                    INSERT INTO modules (module_id, module, name, description, menu, iconcls, icon, active, onmenu, onview)
                    VALUES (:module_id, :module, :name, :description, :menu, :iconcls, :icon, 1, 1, :onview)
                    ON DUPLICATE KEY UPDATE
                        module = VALUES(module),
                        name = VALUES(name),
                        description = VALUES(description),
                        menu = VALUES(menu),
                        iconcls = VALUES(iconcls),
                        icon = VALUES(icon),
                        active = 1,
                        onmenu = 1,
                        onview = VALUES(onview)
                ');
                $stmtModReg->execute(array(
                    ':module_id' => $actualModuleId,
                    ':module' => $moduleName,
                    ':name' => $pluginName,
                    ':description' => 'Modul ' . $pluginName,
                    ':menu' => $targetMenu,
                    ':iconcls' => 'angle-double-right',
                    ':icon' => 'extension',
                    ':onview' => 'tabpanel'
                ));

                // 3. Pindai method pada {ModuleName}.php yang diawali admin_
                $phpFilePath = $targetModuleDir . DIRECTORY_SEPARATOR . $moduleName . '.php';
                $phpCode = file_exists($phpFilePath) ? file_get_contents($phpFilePath) : ($detectedManual['php_content'] ?? '');

                $actionsToRegister = array();
                if (preg_match_all('/(?:public\s+)?function\s+(admin_[a-zA-Z0-9_]+)\s*\(/i', $phpCode, $mMatches)) {
                    foreach (array_unique($mMatches[1]) as $fnName) {
                        $act = substr($fnName, 6);
                        $actionsToRegister[$fnName] = array(
                            'action_id' => $fnName,
                            'option' => 'admin',
                            'action' => $act,
                            'description' => ucfirst($act) . ' ' . $pluginName,
                            'log' => 1
                        );
                    }
                }

                // Fallback ke aksi standar jika tidak ada method admin_*
                if (empty($actionsToRegister)) {
                    $standardActions = array('list', 'add', 'update', 'delete');
                    foreach ($standardActions as $std) {
                        $fnName = 'admin_' . $std;
                        $actionsToRegister[$fnName] = array(
                            'action_id' => $fnName,
                            'option' => 'admin',
                            'action' => $std,
                            'description' => ucfirst($std) . ' ' . $pluginName,
                            'log' => 1
                        );
                    }
                }

                // Daftarkan ke tabel actions
                $stmtActReg = $this->dbFw->prepare('
                    INSERT INTO actions (module_id, action_id, `option`, `action`, description, log)
                    VALUES (:module_id, :action_id, :option, :action, :description, :log)
                    ON DUPLICATE KEY UPDATE
                        `option` = VALUES(`option`),
                        `action` = VALUES(`action`),
                        description = VALUES(description),
                        log = VALUES(log)
                ');

                foreach ($actionsToRegister as $act) {
                    $stmtActReg->execute(array(
                        ':module_id' => $actualModuleId,
                        ':action_id' => $act['action_id'],
                        ':option' => $act['option'],
                        ':action' => $act['action'],
                        ':description' => $act['description'],
                        ':log' => $act['log']
                    ));
                }
            }

            // D. Simpan riwayat di installed_plugins
            $tables = $this->filterProtectedTables($tables);
            $tablesJson = json_encode($tables);
            $modNameStored = $isBundle ? implode(', ', $bundleModuleNames) : $moduleName;
            $isBundleVal = $isBundle ? 1 : 0;
            $modulesJsonVal = $isBundle ? json_encode($bundleModuleNames) : null;

            if ($existingPlugin) {
                $stmtPlugin = $this->dbFw->prepare('
                    UPDATE installed_plugins SET
                        module_name = :module_name,
                        name = :name,
                        version = :version,
                        author = :author,
                        target_menu = :target_menu,
                        tables_json = :tables_json,
                        installed_by = :installed_by,
                        updated_at = NOW(),
                        status = 1,
                        is_bundle = :is_bundle,
                        modules_json = :modules_json
                    WHERE id = :id
                ');
                $stmtPlugin->execute(array(
                    ':module_name' => $modNameStored,
                    ':name' => $pluginName,
                    ':version' => $version,
                    ':author' => $author,
                    ':target_menu' => $targetMenu,
                    ':tables_json' => $tablesJson,
                    ':installed_by' => $currentUser,
                    ':is_bundle' => $isBundleVal,
                    ':modules_json' => $modulesJsonVal,
                    ':id' => $existingPlugin['id']
                ));
            } else {
                $stmtPlugin = $this->dbFw->prepare('
                    INSERT INTO installed_plugins
                        (plugin_id, module_name, name, version, author, target_menu, tables_json, installed_by, installed_at, updated_at, status, is_bundle, modules_json)
                    VALUES
                        (:plugin_id, :module_name, :name, :version, :author, :target_menu, :tables_json, :installed_by, NOW(), NOW(), 1, :is_bundle, :modules_json)
                ');
                $stmtPlugin->execute(array(
                    ':plugin_id' => $pluginId,
                    ':module_name' => $modNameStored,
                    ':name' => $pluginName,
                    ':version' => $version,
                    ':author' => $author,
                    ':target_menu' => $targetMenu,
                    ':tables_json' => $tablesJson,
                    ':installed_by' => $currentUser,
                    ':is_bundle' => $isBundleVal,
                    ':modules_json' => $modulesJsonVal
                ));
            }

            // E. Pastikan modul aktif dan permission admin terdaftar
            if ($isBundle) {
                foreach ($bundleModules as $bm) {
                    $stmtModUpdate = $this->dbFw->prepare('
                        UPDATE modules SET active = 1, onmenu = 1 
                        WHERE lower(module) = lower(:mname) OR lower(module_id) = lower(:mid)
                    ');
                    $stmtModUpdate->execute(array(':mname' => $bm['module_name'], ':mid' => $bm['module_id']));

                    $stmtGetMid = $this->dbFw->prepare('SELECT module_id FROM modules WHERE lower(module)=lower(:mname) OR lower(module_id)=lower(:mid) LIMIT 1');
                    $stmtGetMid->execute(array(':mname' => $bm['module_name'], ':mid' => $bm['module_id']));
                    $actualModuleId = $stmtGetMid->fetchColumn() ?: $bm['module_id'];

                    $this->dbFw->exec("
                        INSERT INTO group_has_modules (group_id, module_id)
                        SELECT 'admin', " . $this->dbFw->quote($actualModuleId) . "
                        WHERE NOT EXISTS (SELECT 1 FROM group_has_modules WHERE group_id='admin' AND module_id=" . $this->dbFw->quote($actualModuleId) . ");
                    ");

                    $this->dbFw->exec("
                        INSERT INTO group_has_actions (group_id, module_id, action_id)
                        SELECT 'admin', a.module_id, a.action_id
                        FROM actions a
                        WHERE a.module_id = " . $this->dbFw->quote($actualModuleId) . "
                          AND NOT EXISTS (
                              SELECT 1 FROM group_has_actions gha
                              WHERE gha.group_id='admin' AND gha.module_id=a.module_id AND gha.action_id=a.action_id
                          );
                    ");
                }
            } else {
                $stmtModUpdate = $this->dbFw->prepare('
                    UPDATE modules SET active = 1, onmenu = 1 
                    WHERE lower(module) = lower(:mname) OR lower(module_id) = lower(:mid)
                ');
                $stmtModUpdate->execute(array(':mname' => $moduleName, ':mid' => $pluginId));

                $stmtGetMid = $this->dbFw->prepare('SELECT module_id FROM modules WHERE lower(module)=lower(:mname) OR lower(module_id)=lower(:mid) LIMIT 1');
                $stmtGetMid->execute(array(':mname' => $moduleName, ':mid' => $pluginId));
                $actualModuleId = $stmtGetMid->fetchColumn() ?: $pluginId;

                $this->dbFw->exec("
                    INSERT INTO group_has_modules (group_id, module_id)
                    SELECT 'admin', " . $this->dbFw->quote($actualModuleId) . "
                    WHERE NOT EXISTS (SELECT 1 FROM group_has_modules WHERE group_id='admin' AND module_id=" . $this->dbFw->quote($actualModuleId) . ");
                ");

                $this->dbFw->exec("
                    INSERT INTO group_has_actions (group_id, module_id, action_id)
                    SELECT 'admin', a.module_id, a.action_id
                    FROM actions a
                    WHERE a.module_id = " . $this->dbFw->quote($actualModuleId) . "
                          AND NOT EXISTS (
                              SELECT 1 FROM group_has_actions gha
                              WHERE gha.group_id='admin' AND gha.module_id=a.module_id AND gha.action_id=a.action_id
                          );
                 ");
            }

            // F. Auto-Discovery Aksi Pasca-Ekstraksi (100% method controller admin_* terdaftar)
            if ($isBundle) {
                foreach ($bundleModules as $bm) {
                    $this->autoDiscoverAndRegisterActions($bm['module_name'], $bm['module_id']);
                }
            } else {
                $this->autoDiscoverAndRegisterActions($moduleName, $pluginId);
            }

            // Commit atomic transaction if still open
            if ($this->dbFw->inTransaction()) {
                $this->dbFw->commit();
            }

            // Sinkronisasi berkas migrasi ke folder migrations/ jika install.sql ada atau terdapat berkas migrasi di dalam ZIP
            $syncResult = null;
            if (!empty($zipMigrationFiles) || ($hasInstallSql && $installSqlContent !== false && trim($installSqlContent) !== '')) {
                $syncResult = $this->syncMigrationFile($pluginId, $installSqlContent !== false ? $installSqlContent : '', $version, $zipMigrationFiles);
            }

            // Catat berkas migrasi ke tabel installed_plugins
            $syncedFiles = array();
            if (is_array($syncResult)) {
                if (!empty($syncResult['files']) && is_array($syncResult['files'])) {
                    $syncedFiles = $syncResult['files'];
                } elseif (!empty($syncResult['file'])) {
                    $syncedFiles = array($syncResult['file']);
                }
            }

            if (!empty($syncedFiles)) {
                $stmtMig = $this->dbFw->prepare("UPDATE installed_plugins SET migration_files = :mf WHERE plugin_id = :pid");
                $stmtMig->execute(array(':mf' => json_encode(array_values(array_unique($syncedFiles))), ':pid' => $pluginId));
            }

            $successMsg = '';
            if ($isBundle) {
                $successMsg = 'Bundle plugin "' . $pluginName . '" (' . count($bundleModules) . ' modul) versi ' . $version . ' berhasil diinstal!';
            } elseif ($isManual) {
                $successMsg = 'Modul manual "' . $pluginName . '" (' . $moduleName . ') berhasil dideteksi dan diinstal otomatis!';
            } else {
                $successMsg = 'Plugin "' . $pluginName . '" versi ' . $version . ' berhasil diinstal!';
            }

            $this->json(true, $successMsg, array(
                'plugin_id' => $pluginId,
                'module_name' => $modNameStored,
                'is_bundle' => $isBundle,
                'is_manual' => $isManual,
                'modules_count' => $isBundle ? count($bundleModules) : 1,
                'version' => $version,
                'files_extracted' => $extractedFilesCount,
                'provisioned_directories' => $provisionedDirs,
                'migration_synced' => is_array($syncResult) ? ($syncResult['synced'] || $syncResult['skipped']) : false,
                'migration_file' => is_array($syncResult) ? $syncResult['file'] : null,
                'migration_files' => array_values(array_unique($syncedFiles))
            ));

        } catch (Exception $e) {
            if ($this->dbFw->inTransaction()) {
                $this->dbFw->rollBack();
            }

            // Hapus direktori yang sempat dibuat jika error
            foreach ($createdDirs as $cDir) {
                if (is_dir($cDir)) {
                    $this->deleteDirectory($cDir);
                }
            }

            $this->json(false, 'Gagal menginstal plugin: ' . $e->getMessage());
        }
    }

    public function admin_toggleStatus()
    {
        $params = !empty($_POST) ? $_POST : $_GET;
        $pluginId = isset($params['plugin_id']) ? trim($params['plugin_id']) : '';
        $newStatus = isset($params['status']) ? (int)$params['status'] : 0;

        if ($pluginId === '') {
            $this->json(false, 'Parameter plugin_id tidak boleh kosong');
        }

        // Ambil data plugin
        $stmt = $this->dbFw->prepare('SELECT * FROM installed_plugins WHERE plugin_id = :pid LIMIT 1');
        $stmt->execute(array(':pid' => $pluginId));
        $plugin = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$plugin) {
            $this->json(false, 'Plugin tidak ditemukan');
        }

        $isBundle = (int)($plugin['is_bundle'] ?? 0) === 1 || !empty($plugin['modules_json']);
        $moduleList = array();
        if ($isBundle) {
            if (!empty($plugin['modules_json'])) {
                $decoded = json_decode($plugin['modules_json'], true);
                if (is_array($decoded)) {
                    $moduleList = $decoded;
                }
            }
            if (empty($moduleList)) {
                $moduleList = array_filter(array_map('trim', explode(',', $plugin['module_name'])));
            }
        } else {
            $moduleList = array($plugin['module_name']);
        }

        $this->dbFw->beginTransaction();
        try {
            // Update installed_plugins
            $stmtUp = $this->dbFw->prepare('UPDATE installed_plugins SET status = :status, updated_at = NOW() WHERE plugin_id = :pid');
            $stmtUp->execute(array(':status' => $newStatus, ':pid' => $pluginId));

            // Update modules
            foreach ($moduleList as $modItem) {
                $mName = trim(is_array($modItem) ? ($modItem['module_name'] ?? $modItem['module'] ?? '') : (string)$modItem);
                if ($mName !== '') {
                    $stmtMod = $this->dbFw->prepare('UPDATE modules SET active = :status1, onmenu = :status2 WHERE lower(module) = lower(:mname) OR lower(module_id) = lower(:mid)');
                    $stmtMod->execute(array(':status1' => $newStatus, ':status2' => $newStatus, ':mname' => $mName, ':mid' => $mName));
                }
            }

            if ($this->dbFw->inTransaction()) {
                $this->dbFw->commit();
            }

            $statusLabel = ($newStatus === 1) ? 'diaktifkan' : 'dinonaktifkan';
            $this->json(true, 'Plugin "' . $plugin['name'] . '" berhasil ' . $statusLabel);
        } catch (Exception $e) {
            if ($this->dbFw->inTransaction()) {
                $this->dbFw->rollBack();
            }
            $this->json(false, 'Gagal mengubah status plugin: ' . $e->getMessage());
        }
    }

    public function admin_uninstall()
    {
        $params = !empty($_POST) ? $_POST : $_GET;
        $pluginId = isset($params['plugin_id']) ? trim($params['plugin_id']) : '';
        $dropTables = isset($params['drop_tables']) && in_array($params['drop_tables'], array(1, '1', true, 'true'), true);

        if ($pluginId === '') {
            $this->json(false, 'Parameter plugin_id tidak boleh kosong');
        }

        // Jangan izinkan uninstall core modules sistem
        if ($this->isReservedCoreModule($pluginId)) {
            $this->json(false, 'Modul sistem inti tidak dapat dihapus');
        }

        $stmt = $this->dbFw->prepare('SELECT * FROM installed_plugins WHERE plugin_id = :pid LIMIT 1');
        $stmt->execute(array(':pid' => $pluginId));
        $plugin = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$plugin) {
            $this->json(false, 'Plugin tidak ditemukan');
        }

        $recordedFiles = array();
        if (!empty($plugin['migration_files'])) {
            $decodedMf = json_decode($plugin['migration_files'], true);
            if (is_array($decodedMf)) {
                $recordedFiles = $decodedMf;
            } elseif (is_string($plugin['migration_files'])) {
                $recordedFiles = array($plugin['migration_files']);
            }
        }

        $isBundle = (int)($plugin['is_bundle'] ?? 0) === 1 || !empty($plugin['modules_json']);
        $moduleList = array();
        if ($isBundle) {
            if (!empty($plugin['modules_json'])) {
                $decoded = json_decode($plugin['modules_json'], true);
                if (is_array($decoded)) {
                    $moduleList = $decoded;
                }
            }
            if (empty($moduleList)) {
                $moduleList = array_filter(array_map('trim', explode(',', $plugin['module_name'])));
            }
        } else {
            $moduleList = array($plugin['module_name']);
        }

        $tables = array();
        if (!empty($plugin['tables_json'])) {
            $decoded = json_decode($plugin['tables_json'], true);
            if (is_array($decoded)) {
                $tables = $decoded;
            }
        }

        $protectedTables = array('modules', 'actions', 'group_has_modules', 'group_has_actions', 'user_has_modules', 'user_has_actions', 'installed_plugins', 'sessions', 'users', 'groups');
        $tables = array_values(array_filter($tables, function ($tbl) use ($protectedTables) {
            $tblClean = strtolower(trim((string)$tbl));
            return $tblClean !== '' && !in_array($tblClean, $protectedTables, true);
        }));

        $this->dbFw->beginTransaction();
        try {
            // 1. Drop tabel jika diminta
            if ($dropTables && !empty($tables)) {
                $this->dbFw->exec('SET FOREIGN_KEY_CHECKS=0;');
                foreach ($tables as $tbl) {
                    $tbl = preg_replace('/[^a-zA-Z0-9_]/', '', $tbl);
                    if ($tbl !== '' && !in_array(strtolower($tbl), $protectedTables, true)) {
                        $this->dbFw->exec('DROP TABLE IF EXISTS `' . $tbl . '`;');
                    }
                }
                $this->dbFw->exec('SET FOREIGN_KEY_CHECKS=1;');
            }

            // 2. Bersihkan hak akses & registrasi aksi/modul untuk setiap modul
            foreach ($moduleList as $modItem) {
                $mName = trim(is_array($modItem) ? ($modItem['module_name'] ?? $modItem['module'] ?? '') : (string)$modItem);
                if ($mName === '') continue;
                if ($this->isReservedCoreModule($mName)) continue;

                $stmtMid = $this->dbFw->prepare('SELECT module_id FROM modules WHERE lower(module)=lower(:mname) OR lower(module_id)=lower(:mid) LIMIT 1');
                $stmtMid->execute(array(':mname' => $mName, ':mid' => $mName));
                $actualModuleId = $stmtMid->fetchColumn() ?: $mName;

                $this->dbFw->exec('DELETE FROM group_has_actions WHERE module_id = ' . $this->dbFw->quote($actualModuleId));
                $this->dbFw->exec('DELETE FROM user_has_actions WHERE module_id = ' . $this->dbFw->quote($actualModuleId));
                $this->dbFw->exec('DELETE FROM actions WHERE module_id = ' . $this->dbFw->quote($actualModuleId));

                $this->dbFw->exec('DELETE FROM group_has_modules WHERE module_id = ' . $this->dbFw->quote($actualModuleId));
                $this->dbFw->exec('DELETE FROM user_has_modules WHERE module_id = ' . $this->dbFw->quote($actualModuleId));
                $this->dbFw->exec('DELETE FROM modules WHERE module_id = ' . $this->dbFw->quote($actualModuleId));
            }

            // 3. Hapus dari installed_plugins
            $this->dbFw->exec('DELETE FROM installed_plugins WHERE plugin_id = ' . $this->dbFw->quote($pluginId));

            if ($this->dbFw->inTransaction()) {
                $this->dbFw->commit();
            }

            // 4. Hapus direktori modul dari disk
            foreach ($moduleList as $modItem) {
                $mName = trim(is_array($modItem) ? ($modItem['module_name'] ?? $modItem['module'] ?? '') : (string)$modItem);
                if ($mName === '') continue;
                if ($this->isReservedCoreModule($mName)) continue;
                $targetModuleDir = $this->modulesBaseDir . DIRECTORY_SEPARATOR . $mName;
                if (is_dir($targetModuleDir)) {
                    $this->deleteDirectory($targetModuleDir);
                }
            }

            // 5. Bersihkan berkas migrasi modul/plugin dari direktori migrations/
            $deletedMigrations = $this->cleanMigrationFiles($pluginId, $recordedFiles, $moduleList);

            $this->json(true, 'Plugin "' . $plugin['name'] . '" berhasil dihapus secara bersih!', array(
                'migrations_deleted' => $deletedMigrations
            ));
        } catch (Exception $e) {
            if ($this->dbFw->inTransaction()) {
                $this->dbFw->rollBack();
            }
            $this->json(false, 'Gagal mencopot plugin: ' . $e->getMessage());
        }
    }

    /**
     * Normalisasi script SQL untuk perbandingan konten migrasi (mengabaikan komentar dan spasi kosong).
     *
     * @param string $sql
     * @return string
     */
    public function normalizeMigrationSql($sql)
    {
        if (empty($sql) || !is_string($sql)) {
            return '';
        }
        $sql = ltrim($sql, "\xEF\xBB\xBF");
        // Hapus block comments /* ... */
        $sql = preg_replace('!/\*.*?\*/!s', '', $sql);
        $lines = explode("\n", str_replace(array("\r\n", "\r"), "\n", $sql));
        $normalized = array();
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || strpos($trimmed, '--') === 0 || strpos($trimmed, '#') === 0) {
                continue;
            }
            $normalized[] = $trimmed;
        }
        return implode("\n", $normalized);
    }

    /**
     * Mengambil path direktori migrations/ di root proyek.
     *
     * @return string
     */
    public function getMigrationsDir()
    {
        return dirname($this->modulesBaseDir) . DIRECTORY_SEPARATOR . 'migrations';
    }

    /**
     * Sanitasi ID plugin ke format snake_case untuk penamaan berkas migrasi:
     * - Huruf kecil (lowercase)
     * - Dash '-' dan karakter non-alfanumerik diubah menjadi underscore '_'
     * - Multiple underscore dirapikan menjadi single underscore
     *
     * @param string $pluginId
     * @return string
     */
    public function sanitizeMigrationPluginId($pluginId)
    {
        $snake = strtolower((string)$pluginId);
        $snake = preg_replace('/[^a-z0-9]+/', '_', $snake);
        $snake = trim(preg_replace('/_+/', '_', $snake), '_');
        return $snake !== '' ? $snake : 'plugin';
    }

    /**
     * Menghasilkan nama berkas migrasi dengan format standar:
     * YYYY_MM_DD_NN_{plugin_id_snake}_install.sql
     * Sequence NN (2 digit) dihitung dari nomor urut terbesar untuk tanggal tersebut + 1.
     *
     * @param string $pluginId
     * @param string|null $date
     * @param string|null $customMigrationsDir
     * @return string
     */
    public function generateMigrationFilename($pluginId, $date = null, $customMigrationsDir = null)
    {
        $safePluginId = $this->sanitizeMigrationPluginId($pluginId);
        $dateStr = (!empty($date) && is_string($date)) ? trim($date) : date('Y_m_d');
        if (!preg_match('/^\d{4}_\d{2}_\d{2}$/', $dateStr)) {
            $dateStr = date('Y_m_d');
        }

        $migrationsDir = $customMigrationsDir ?: $this->getMigrationsDir();
        $maxSeq = 0;

        if (is_dir($migrationsDir)) {
            $pattern = str_replace('\\', '/', $migrationsDir) . '/' . $dateStr . '_*';
            $files = glob($pattern);
            if (!empty($files) && is_array($files)) {
                foreach ($files as $file) {
                    $baseName = basename($file);
                    if (preg_match('/^' . preg_quote($dateStr, '/') . '_(\d{2})_/', $baseName, $matches)) {
                        $seq = (int)$matches[1];
                        if ($seq > $maxSeq) {
                            $maxSeq = $seq;
                        }
                    }
                }
            }
        }

        $nextSeq = sprintf('%02d', $maxSeq + 1);
        return $dateStr . '_' . $nextSeq . '_' . $safePluginId . '_install.sql';
    }

    /**
     * Menyimpan dan menyinkronkan berkas migrasi ke folder migrations/ di root proyek saat instalasi plugin.
     * - Jika terdapat berkas migrasi di dalam berkas ZIP (migrations/*.sql), simpan berkas asli tersebut.
     * - Jika tidak ada (ZIP model lama), buat otomatis berkas migrasi dengan format YYYY_MM_DD_NN_{plugin_id_snake}_install.sql.
     * - Idempoten: Cek apakah berkas dengan nama atau hash identik sudah ada, jika ya dilewati (skip).
     *
     * @param string $pluginId
     * @param string $installSql
     * @param string $version
     * @param array $zipMigrationFiles
     * @param string|null $customMigrationsDir
     * @return array|false
     */
    public function syncMigrationFile($pluginId, $installSql, $version = '1.0.0', $zipMigrationFiles = array(), $customMigrationsDir = null)
    {
        $safePluginId = $this->sanitizeMigrationPluginId($pluginId);
        $migrationsDir = $customMigrationsDir ?: $this->getMigrationsDir();
        if (!is_dir($migrationsDir)) {
            if (!@mkdir($migrationsDir, 0777, true) && !is_dir($migrationsDir)) {
                return false;
            }
        }

        // KASUS A: Berkas migrasi ditemukan di dalam berkas ZIP (format baru)
        if (!empty($zipMigrationFiles) && is_array($zipMigrationFiles)) {
            $lastResult = false;
            $anySynced = false;
            $anySkipped = false;
            $lastFile = null;
            $lastPath = null;
            $handledFiles = array();

            foreach ($zipMigrationFiles as $zFile) {
                $migFilename = basename($zFile['filename']);
                $migContent = $zFile['content'];
                $targetPath = $migrationsDir . DIRECTORY_SEPARATOR . $migFilename;
                $lastFile = $migFilename;
                $lastPath = $targetPath;

                $normNew = $this->normalizeMigrationSql($migContent);
                $newMd5 = md5($normNew);
                $rawMd5 = md5($migContent);

                // Cek idempotensi 1: apakah berkas dengan nama yang sama persis sudah ada dan isinya identik
                if (file_exists($targetPath)) {
                    $existingRaw = file_get_contents($targetPath);
                    if ($existingRaw !== false) {
                        if (md5($existingRaw) === $rawMd5 || $this->normalizeMigrationSql($existingRaw) === $normNew) {
                            $anySkipped = true;
                            $handledFiles[] = $migFilename;
                            $lastResult = array(
                                'synced' => false,
                                'skipped' => true,
                                'file' => $migFilename,
                                'path' => $targetPath,
                                'reason' => 'identical_file_exists'
                            );
                            continue;
                        }
                    }
                }

                // Cek idempotensi 2: apakah berkas migrasi lain untuk plugin ini memiliki SQL identik
                $pattern = str_replace('\\', '/', $migrationsDir) . '/*_' . $safePluginId . '_install.sql';
                $existingFiles = glob($pattern);
                $foundIdentical = false;

                if (!empty($existingFiles) && is_array($existingFiles)) {
                    foreach ($existingFiles as $ef) {
                        if (!is_file($ef)) {
                            continue;
                        }
                        $existingContent = file_get_contents($ef);
                        if ($existingContent === false) {
                            continue;
                        }
                        if (md5($existingContent) === $rawMd5) {
                            $anySkipped = true;
                            $foundIdentical = true;
                            $lastFile = basename($ef);
                            $lastPath = $ef;
                            $handledFiles[] = basename($ef);
                            $lastResult = array(
                                'synced' => false,
                                'skipped' => true,
                                'file' => basename($ef),
                                'path' => $ef,
                                'reason' => 'identical_content'
                            );
                            break;
                        }
                        $normExisting = $this->normalizeMigrationSql($existingContent);
                        if ($normExisting !== '' && md5($normExisting) === $newMd5) {
                            $anySkipped = true;
                            $foundIdentical = true;
                            $lastFile = basename($ef);
                            $lastPath = $ef;
                            $handledFiles[] = basename($ef);
                            $lastResult = array(
                                'synced' => false,
                                'skipped' => true,
                                'file' => basename($ef),
                                'path' => $ef,
                                'reason' => 'identical_sql'
                            );
                            break;
                        }
                    }
                }

                if ($foundIdentical) {
                    continue;
                }

                // Simpan berkas asli dari ZIP
                if (@file_put_contents($targetPath, $migContent, LOCK_EX) !== false) {
                    $anySynced = true;
                    $handledFiles[] = $migFilename;
                    $lastResult = array(
                        'synced' => true,
                        'skipped' => false,
                        'file' => $migFilename,
                        'path' => $targetPath
                    );
                }
            }

            if ($lastResult !== false) {
                $lastResult['synced'] = $anySynced;
                $lastResult['skipped'] = $anySkipped && !$anySynced;
                $lastResult['files'] = array_values(array_unique($handledFiles));
                return $lastResult;
            }

            return false;
        }

        // KASUS B: Fallback ZIP model lama (tidak ada folder migrations/ di dalam ZIP)
        if (empty($installSql) || !is_string($installSql) || trim($installSql) === '') {
            return false;
        }

        $versionStr = (!empty($version) && is_string($version)) ? trim($version) : '1.0.0';
        $versionStr = preg_replace('/[^0-9a-zA-Z._-]/', '', $versionStr);
        if ($versionStr === '') {
            $versionStr = '1.0.0';
        }

        $now = date('Y-m-d H:i:s');
        $header = "-- ========================================================\n"
            . "-- Migration File: " . $safePluginId . "\n"
            . "-- Generated: " . $now . "\n"
            . "-- Plugin ID: " . $safePluginId . "\n"
            . "-- Version: " . $versionStr . "\n"
            . "-- Description: Imported by BaseFW Plugin Manager\n"
            . "-- ========================================================\n\n";

        $fullContent = $header . ltrim($installSql);
        $normNew = $this->normalizeMigrationSql($installSql);
        $newMd5 = md5($normNew);

        // Cek idempotensi: cari berkas dengan pola *_{plugin_id_snake}_install.sql
        $pattern = str_replace('\\', '/', $migrationsDir) . '/*_' . $safePluginId . '_install.sql';
        $existingFiles = glob($pattern);

        if (!empty($existingFiles) && is_array($existingFiles)) {
            foreach ($existingFiles as $ef) {
                if (!is_file($ef)) {
                    continue;
                }
                $existingContent = file_get_contents($ef);
                if ($existingContent === false) {
                    continue;
                }
                if (md5($existingContent) === md5($fullContent)) {
                    return array('synced' => false, 'skipped' => true, 'file' => basename($ef), 'path' => $ef, 'content' => $existingContent, 'reason' => 'identical_content', 'files' => array(basename($ef)));
                }
                $normExisting = $this->normalizeMigrationSql($existingContent);
                if ($normExisting !== '' && md5($normExisting) === $newMd5) {
                    return array('synced' => false, 'skipped' => true, 'file' => basename($ef), 'path' => $ef, 'content' => $existingContent, 'reason' => 'identical_sql', 'files' => array(basename($ef)));
                }
            }
        }

        $filename = $this->generateMigrationFilename($safePluginId, null, $migrationsDir);
        $filePath = $migrationsDir . DIRECTORY_SEPARATOR . $filename;

        if (@file_put_contents($filePath, $fullContent, LOCK_EX) !== false) {
            return array('synced' => true, 'skipped' => false, 'file' => $filename, 'path' => $filePath, 'content' => $fullContent, 'files' => array($filename));
        }

        return false;
    }

    /**
     * Membersihkan berkas migrasi plugin dari direktori migrations/ saat uninstall.
     * Menggunakan pendekatan ganda (Dual-Strategy):
     * 1. Recorded Files: membaca daftar berkas yang tercatat pada kolom migration_files.
     * 2. Pattern Matching (Fallback): mencari berkas dengan pola *_{safePluginId}_install.sql
     *    dan *_{safePluginId}.sql (serta pattern modul untuk bundle).
     *
     * Keamanan Ketat:
     * - basename() pada setiap nama file.
     * - Regex whitelist: /^[a-zA-Z0-9._-]+\.sql$/i
     * - Cegah path traversal (.. atau null byte).
     * - Pastikan realpath target berada di dalam realpath migrationsDir.
     * - Blacklist berkas core framework agar tidak pernah terhapus.
     *
     * @param string $pluginId
     * @param array $recordedFiles
     * @param array $moduleList
     * @param string|null $customMigrationsDir
     * @return array Daftar nama berkas migrasi yang berhasil dihapus
     */
    public function cleanMigrationFiles($pluginId, array $recordedFiles = array(), array $moduleList = array(), $customMigrationsDir = null)
    {
        $migrationsDir = $customMigrationsDir ?: $this->getMigrationsDir();
        if (!is_dir($migrationsDir)) {
            return array();
        }

        $realMigrationsDir = realpath($migrationsDir);
        if ($realMigrationsDir === false) {
            return array();
        }

        $safePluginId = $this->sanitizeMigrationPluginId($pluginId);
        $candidates = array();

        // 1. Recorded Files
        if (!empty($recordedFiles) && is_array($recordedFiles)) {
            foreach ($recordedFiles as $rf) {
                if (is_string($rf) && trim($rf) !== '') {
                    $candidates[] = trim($rf);
                }
            }
        }

        // 2. Pattern Matching (Fallback)
        if ($safePluginId !== '' && !$this->isReservedCoreModule($safePluginId) && !$this->isReservedCoreModule($pluginId)) {
            $normMigrationsDir = str_replace('\\', '/', $migrationsDir);
            $patterns = array(
                $normMigrationsDir . '/*_' . $safePluginId . '_install.sql',
                $normMigrationsDir . '/*_' . $safePluginId . '.sql'
            );

            if (!empty($moduleList) && is_array($moduleList)) {
                foreach ($moduleList as $modItem) {
                    $mName = trim(is_array($modItem) ? ($modItem['module_name'] ?? $modItem['module'] ?? '') : (string)$modItem);
                    if ($mName === '' || $this->isReservedCoreModule($mName)) {
                        continue;
                    }
                    $safeModName = $this->sanitizeMigrationPluginId($mName);
                    if ($safeModName !== '' && !$this->isReservedCoreModule($safeModName)) {
                        $patterns[] = $normMigrationsDir . '/*_' . $safeModName . '_install.sql';
                        $patterns[] = $normMigrationsDir . '/*_' . $safeModName . '.sql';
                    }
                }
            }

            foreach ($patterns as $pattern) {
                $globbed = glob($pattern);
                if (!empty($globbed) && is_array($globbed)) {
                    foreach ($globbed as $gf) {
                        $candidates[] = basename($gf);
                    }
                }
            }
        }

        $deleted = array();
        $processed = array();

        foreach ($candidates as $cand) {
            if (!is_string($cand) || trim($cand) === '') {
                continue;
            }

            // Cegah path traversal (.. atau null byte)
            if (strpos($cand, '..') !== false || strpos($cand, "\0") !== false) {
                continue;
            }

            $baseName = basename(trim($cand));

            // Hindari proses ganda
            if (isset($processed[$baseName])) {
                continue;
            }
            $processed[$baseName] = true;

            // Validasi regex whitelist
            if (!preg_match('/^[a-zA-Z0-9._-]+\.sql$/i', $baseName)) {
                continue;
            }

            // Blacklist Core Migrations
            if ($this->isCoreMigration($baseName)) {
                continue;
            }

            $targetPath = $migrationsDir . DIRECTORY_SEPARATOR . $baseName;
            if (!file_exists($targetPath) || !is_file($targetPath)) {
                continue;
            }

            $realTarget = realpath($targetPath);
            if ($realTarget === false) {
                continue;
            }

            // Pastikan realpath target berada tepat di dalam realpath migrationsDir
            $normTarget = rtrim(str_replace('\\', '/', $realTarget), '/');
            $normBaseDir = rtrim(str_replace('\\', '/', $realMigrationsDir), '/');

            if (strpos($normTarget, $normBaseDir . '/') !== 0) {
                continue;
            }

            if (@unlink($realTarget)) {
                $deleted[] = $baseName;
            }
        }

        return $deleted;
    }
}