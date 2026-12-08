<?php

class ExportPlugin extends Database
{
    private $exportDir;
    public $returnArray = false;
    private $reservedCoreModules = array(
        'plugin', 'exportplugin', 'export-plugin', 'dashboard', 'user', 'group', 'menu',
        'groupmanagement', 'group-management',
        'usermanagement', 'user-management', 'userotoritas', 'user-otoritas', 'userinfo',
        'user-info', 'setting', 'settingsaplikasi', 'settings-aplikasi', 'logactivity', 'log-activity',
        'loginlock', 'login-lock', 'apiregistry', 'api-registry', 'apilog', 'api-log', 'apiclient', 'api-client',
        'codemodule', 'code-module', 'databasebackup', 'database-backup', 'crudgenerator', 'crud-generator',
        'datainteropapi', 'data-interop-api', 'samplemodule', 'sample-module', 'sampleupload', 'sample-upload',
        'samplewindow', 'sample-window', 'post'
    );
    private $frameworkTables = array(
        'modules',
        'actions',
        'groups',
        'users',
        'group_has_modules',
        'group_has_actions',
        'group_has_users',
        'user_has_modules',
        'user_has_actions',
        'user_has_unit',
        'user_has_instansi',
        'sessions',
        'installed_plugins',
        'settings',
        'login_lock',
        'log_login_failed',
        'log_activity',
        'api_client',
        'api_clients',
        'api_registry',
        'api_log',
        'api_logs',
        'api_access_logs',
        'backup_database',
        'schema_migrations',
        'tm_export'
    );

    public function __construct()
    {
        $args = func_get_args();
        parent::__construct(...$args);
        $this->exportDir = dirname(dirname(__DIR__)) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . 'export';
        if (!is_dir($this->exportDir)) {
            @mkdir($this->exportDir, 0777, true);
        }
    }

    public function isFrameworkTable($table)
    {
        if (empty($table) || !is_string($table)) {
            return false;
        }
        return in_array(strtolower(trim($table)), $this->frameworkTables, true);
    }

    public function getFrameworkTables()
    {
        return $this->frameworkTables;
    }

    public function isCoreModule($nameOrId)
    {
        if (empty($nameOrId) || is_array($nameOrId) || is_object($nameOrId)) {
            return false;
        }
        $raw = strtolower(trim((string)$nameOrId));
        if ($raw === '') {
            return false;
        }
        if (in_array($raw, $this->reservedCoreModules, true)) {
            return true;
        }
        $clean = str_replace(array('-', '_', ' '), '', $raw);
        foreach ($this->reservedCoreModules as $core) {
            $coreClean = str_replace(array('-', '_', ' '), '', strtolower($core));
            if ($clean === $coreClean) {
                return true;
            }
        }
        return false;
    }

    private function json($success, $msg = '', $data = array())
    {
        $response = array_merge(array('success' => (bool)$success, 'msg' => $msg), $data);
        if ($this->returnArray) {
            return $response;
        }
        echo json_encode($response);
        exit;
    }

    private function formatBytes($bytes, $precision = 2)
    {
        $units = array('B', 'KB', 'MB', 'GB', 'TB');
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);
        return round($bytes, $precision) . ' ' . $units[$pow];
    }

    private function sqlQuote($val)
    {
        if ($val === null) {
            return 'NULL';
        }
        return $this->dbFw->quote((string)$val);
    }

    private function getValidTables()
    {
        $sql = 'SELECT TABLE_NAME, TABLE_ROWS, DATA_LENGTH
                FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = :schema AND TABLE_TYPE = "BASE TABLE"
                ORDER BY TABLE_NAME ASC';
        $rows = $this->dbFwSelectAndReturnAll($sql, array('schema' => DB_DATA_NAME), true);
        $tables = array();
        foreach (($rows ?: array()) as $row) {
            $item = (array)$row;
            if ($this->isFrameworkTable($item['TABLE_NAME'])) {
                continue;
            }
            $tables[] = array(
                'name' => $item['TABLE_NAME'],
                'rows' => (int)($item['TABLE_ROWS'] ?? 0),
                'size' => (int)($item['DATA_LENGTH'] ?? 0),
                'size_label' => $this->formatBytes((int)($item['DATA_LENGTH'] ?? 0))
            );
        }
        return $tables;
    }

    private function getValidTableNames()
    {
        $tables = $this->getValidTables();
        $names = array();
        foreach ($tables as $t) {
            $names[] = $t['name'];
        }
        return $names;
    }

    private function getModuleFilesList($moduleName)
    {
        $moduleDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . $moduleName;
        if (!is_dir($moduleDir)) {
            return array();
        }

        $result = array();
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($moduleDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isFile()) {
                $realPath = $item->getRealPath();
                $relPath = str_replace(array('/', '\\'), '/', substr($realPath, strlen($moduleDir) + 1));
                $size = $item->getSize();
                $result[] = array(
                    'path' => $relPath,
                    'full_path' => $realPath,
                    'size' => $size,
                    'size_label' => $this->formatBytes($size)
                );
            }
        }
        return $result;
    }

    private function scanDetectedTables($moduleNames, array $validTableNames, array $extraFiles = array(), $menu = '')
    {
        if (is_string($moduleNames)) {
            $moduleNames = array($moduleNames);
        }

        $allContent = '';
        foreach ($moduleNames as $modName) {
            $files = $this->getModuleFilesList($modName);
            foreach ($files as $f) {
                $ext = strtolower(pathinfo($f['path'], PATHINFO_EXTENSION));
                if (in_array($ext, array('php', 'sql', 'js', 'json', 'html'), true)) {
                    $content = @file_get_contents($f['full_path']);
                    if ($content !== false) {
                        $allContent .= "\n" . $content;
                    }
                }
            }
        }

        foreach ($extraFiles as $fullPath) {
            if (is_file($fullPath)) {
                $content = @file_get_contents($fullPath);
                if ($content !== false) {
                    $allContent .= "\n" . $content;
                }
            }
        }

        $frameworkTables = $this->frameworkTables;

        $detected = array();
        foreach ($validTableNames as $tbl) {
            if ($this->isFrameworkTable($tbl) || in_array($tbl, $frameworkTables, true)) {
                continue;
            }
            // Regex match with word boundary
            $pattern = '/\b' . preg_quote($tbl, '/') . '\b/i';
            if (preg_match($pattern, $allContent)) {
                $detected[] = $tbl;
            }
        }
        return array_values(array_filter(array_unique($detected), function ($tbl) {
            return !$this->isFrameworkTable($tbl);
        }));
    }

    private function scanExternalDependencies(array $moduleNames)
    {
        $projectRootDir = dirname(dirname(__DIR__));
        $normalizedRoot = rtrim(str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $projectRootDir), DIRECTORY_SEPARATOR);
        $modulesDir = $normalizedRoot . DIRECTORY_SEPARATOR . 'modules';

        $extraFiles = array();
        $processedFiles = array();

        $scanFile = function ($filePath) use (&$scanFile, &$extraFiles, &$processedFiles, $normalizedRoot, $modulesDir) {
            $realPath = realpath($filePath);
            if (!$realPath || isset($processedFiles[$realPath]) || !is_file($realPath)) {
                return;
            }
            $processedFiles[$realPath] = true;

            $content = @file_get_contents($realPath);
            if ($content === false) {
                return;
            }

            if (preg_match_all('/(?:require|require_once|include|include_once)\s*\(?\s*([^;]+)\)?\s*;/i', $content, $matches)) {
                foreach ($matches[1] as $expr) {
                    if (preg_match_all('/[\'"]([^\'"]+)[\'"]/', $expr, $strMatches)) {
                        foreach ($strMatches[1] as $strLiteral) {
                            $strClean = trim($strLiteral);
                            if ($strClean === '') continue;

                            $cand1 = realpath(dirname($realPath) . DIRECTORY_SEPARATOR . $strClean);
                            $cand2 = realpath($normalizedRoot . DIRECTORY_SEPARATOR . ltrim(str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $strClean), DIRECTORY_SEPARATOR));

                            $candidate = ($cand1 && is_file($cand1)) ? $cand1 : (($cand2 && is_file($cand2)) ? $cand2 : null);

                            if ($candidate && is_file($candidate)) {
                                $normCand = str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $candidate);

                                if (strpos($normCand, $normalizedRoot . DIRECTORY_SEPARATOR) !== 0) {
                                    continue;
                                }

                                if (strpos($normCand, $modulesDir . DIRECTORY_SEPARATOR) === 0) {
                                    continue;
                                }

                                $coreFiles = array('config.php', 'index.php', 'service.php', 'class.os.php', 'class.database.php', 'SettingsHelper.php');
                                if (in_array(basename($normCand), $coreFiles, true) && dirname($normCand) === $normalizedRoot . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'server') {
                                    continue;
                                }

                                $rel = str_replace(array('/', '\\'), '/', substr($normCand, strlen($normalizedRoot) + 1));
                                if (!isset($extraFiles[$rel])) {
                                    $extraFiles[$rel] = $normCand;
                                    $scanFile($normCand);
                                }
                            }
                        }
                    }
                }
            }
        };

        foreach ($moduleNames as $modName) {
            $modFiles = $this->getModuleFilesList($modName);
            foreach ($modFiles as $mf) {
                if (strtolower(pathinfo($mf['path'], PATHINFO_EXTENSION)) === 'php') {
                    $scanFile($mf['full_path']);
                }
            }
        }

        return $extraFiles;
    }

    private function scanStoredFunctions(array $moduleNames, array $detectedTables = array())
    {
        try {
            $fnRows = $this->dbFw->query("SHOW FUNCTION STATUS WHERE Db = DATABASE()")->fetchAll(PDO::FETCH_ASSOC);
            if (empty($fnRows)) {
                return array();
            }

            $allContent = '';
            foreach ($moduleNames as $modName) {
                $files = $this->getModuleFilesList($modName);
                foreach ($files as $f) {
                    $ext = strtolower(pathinfo($f['path'], PATHINFO_EXTENSION));
                    if (in_array($ext, array('php', 'sql', 'js', 'json', 'html'), true)) {
                        $c = @file_get_contents($f['full_path']);
                        if ($c !== false) {
                            $allContent .= "\n" . $c;
                        }
                    }
                }
            }

            $matchedFunctions = array();
            $allFunctionsMap = array();

            foreach ($fnRows as $row) {
                $name = $row['Name'];
                $allFunctionsMap[strtolower($name)] = $name;
                if (preg_match('/\b' . preg_quote($name, '/') . '\s*\(/i', $allContent)) {
                    $matchedFunctions[strtolower($name)] = $name;
                }
            }

            $toCheck = array_values($matchedFunctions);
            while (!empty($toCheck)) {
                $currName = array_shift($toCheck);
                $stmt = $this->dbFw->prepare("SHOW CREATE FUNCTION `" . $currName . "`");
                $stmt->execute();
                $createRow = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($createRow) {
                    $body = isset($createRow['Create Function']) ? $createRow['Create Function'] : array_values($createRow)[2];
                    foreach ($allFunctionsMap as $lowName => $origName) {
                        if (!isset($matchedFunctions[$lowName])) {
                            if (preg_match('/\b' . preg_quote($origName, '/') . '\s*\(/i', $body)) {
                                $matchedFunctions[$lowName] = $origName;
                                $toCheck[] = $origName;
                            }
                        }
                    }
                }
            }

            $results = array();
            foreach ($matchedFunctions as $fnName) {
                $stmt = $this->dbFw->prepare("SHOW CREATE FUNCTION `" . $fnName . "`");
                $stmt->execute();
                $createRow = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($createRow) {
                    $ddl = isset($createRow['Create Function']) ? $createRow['Create Function'] : array_values($createRow)[2];
                    $cleanDdl = preg_replace('/^CREATE\s+DEFINER=`[^`]+`@`[^`]+`\s+FUNCTION/i', 'CREATE FUNCTION', trim($ddl));
                    $results[] = array(
                        'name' => $fnName,
                        'ddl' => $cleanDdl
                    );
                }
            }

            return $results;
        } catch (Exception $e) {
            return array();
        }
    }

    private function getControllerActionsForModule($modInfo)
    {
        $moduleId = $modInfo['module_id'];
        $moduleName = $modInfo['module'];

        $stmtAct = $this->dbFw->prepare("SELECT * FROM actions WHERE module_id = :mid ORDER BY action_id ASC");
        $stmtAct->execute(array(':mid' => $moduleId));
        $dbActions = $stmtAct->fetchAll(PDO::FETCH_ASSOC) ?: array();

        $actionMap = array();
        foreach ($dbActions as $a) {
            $actionMap[strtolower($a['action_id'])] = $a;
        }

        $moduleDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . $moduleName;
        $phpFile = $moduleDir . DIRECTORY_SEPARATOR . $moduleName . '.php';

        $phpFiles = array();
        if (file_exists($phpFile)) {
            $phpFiles[] = $phpFile;
        } elseif (is_dir($moduleDir)) {
            $scanned = glob($moduleDir . DIRECTORY_SEPARATOR . '*.php');
            if (!empty($scanned)) {
                $phpFiles = $scanned;
            }
        }

        foreach ($phpFiles as $fPath) {
            $content = @file_get_contents($fPath);
            if ($content === false) continue;

            if (preg_match_all('/(?:public\s+)?function\s+(admin_[a-zA-Z0-9_]+)\s*\(/i', $content, $matches)) {
                foreach (array_unique($matches[1]) as $fnName) {
                    $key = strtolower($fnName);
                    if (!isset($actionMap[$key])) {
                        $act = substr($fnName, 6);
                        $modTitle = !empty($modInfo['name']) ? $modInfo['name'] : $moduleName;
                        $actionMap[$key] = array(
                            'module_id' => $moduleId,
                            'action_id' => $fnName,
                            'option' => 'admin',
                            'action' => $act,
                            'description' => ucfirst(str_replace('_', ' ', $act)) . ' ' . $modTitle,
                            'log' => 1
                        );
                    }
                }
            }
        }

        return array_values($actionMap);
    }

    private function scanRequiredDirectories(array $moduleNames)
    {
        $dirs = array();
        foreach ($moduleNames as $modName) {
            $files = $this->getModuleFilesList($modName);
            foreach ($files as $f) {
                $ext = strtolower(pathinfo($f['path'], PATHINFO_EXTENSION));
                if (in_array($ext, array('php', 'js'), true)) {
                    $content = @file_get_contents($f['full_path']);
                    if ($content === false) continue;

                    if (preg_match_all('/[\'"]((?:upload|uploads|public\/uploads)\/[a-zA-Z0-9_\/-]*)[\'"]/i', $content, $matches)) {
                        foreach ($matches[1] as $matchedPath) {
                            $norm = trim(str_replace('\\', '/', $matchedPath), '/ ');
                            if (preg_match('/\.[a-zA-Z0-9]{2,5}$/', $norm)) {
                                $norm = dirname($norm);
                            }
                            if ($norm !== '' && $norm !== '.' && strpos($norm, '..') === false) {
                                $dirs[] = $norm;
                            }
                        }
                    }
                }
            }
        }

        return array_values(array_unique($dirs));
    }

    public function admin_list()
    {
        $this->json(true, 'Export Plugin Module ready');
    }

    public function admin_getModules()
    {
        $sql = 'SELECT module_id, module, name, menu, description, iconcls, icon, active
                FROM modules
                WHERE active = 1
                ORDER BY name ASC';
        $rows = $this->dbFwSelectAndReturnAll($sql, array(), true);
        $list = array();
        foreach (($rows ?: array()) as $r) {
            $item = (array)$r;
            if ($this->isCoreModule($item['module']) || $this->isCoreModule($item['module_id'])) {
                continue;
            }
            $moduleDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . $item['module'];
            $item['dir_exists'] = is_dir($moduleDir);
            $list[] = $item;
        }
        return $this->json(true, 'Data modul berhasil diambil', array('data' => $list));
    }

    public function admin_getMenuGroups()
    {
        $sql = 'SELECT menu, COUNT(*) as total_modules, GROUP_CONCAT(name SEPARATOR ", ") as module_names
                FROM modules
                WHERE active = 1 AND onmenu = 1 AND menu <> "Root"
                GROUP BY menu
                ORDER BY menu';
        $rows = $this->dbFwSelectAndReturnAll($sql, array(), true) ?: array();
        $this->json(true, 'Daftar grup menu berhasil diambil', array('data' => $rows));
    }

    public function admin_getGroupDetails()
    {
        $params = !empty($_POST) ? $_POST : $_GET;
        $menu = isset($params['menu']) ? trim($params['menu']) : '';
        if ($menu === '') {
            $this->json(false, 'Parameter menu tidak boleh kosong');
        }

        $sql = 'SELECT module_id, module, name, menu, description, iconcls, icon, active, onmenu, onview
                FROM modules
                WHERE menu = :menu AND active = 1
                ORDER BY name ASC';
        $rows = $this->dbFwSelectAndReturnAll($sql, array('menu' => $menu), true) ?: array();

        if (empty($rows)) {
            $this->json(false, 'Tidak ada modul aktif yang ditemukan pada grup menu: ' . $menu);
        }

        $validTables = $this->getValidTables();
        $validNames = array();
        foreach ($validTables as $vt) {
            $validNames[] = $vt['name'];
        }

        $modulesData = array();
        $mergedDetectedTables = array();
        $allFiles = array();
        $totalFiles = 0;

        foreach ($rows as $r) {
            $mod = (array)$r;
            $moduleName = $mod['module'];
            $moduleDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . $moduleName;
            $dirExists = is_dir($moduleDir);

            $files = $dirExists ? $this->getModuleFilesList($moduleName) : array();
            $detectedTables = $dirExists ? $this->scanDetectedTables($moduleName, $validNames) : array();

            $sqlActions = 'SELECT action_id, module_id, `option`, `action`, description, log
                           FROM actions
                           WHERE module_id = :mid
                           ORDER BY action_id ASC';
            $actions = $this->dbFwSelectAndReturnAll($sqlActions, array('mid' => $mod['module_id']), true) ?: array();

            $mod['dir_exists'] = $dirExists;
            $mod['files'] = $files;
            $mod['files_count'] = count($files);
            $mod['detected_tables'] = $detectedTables;
            $mod['actions'] = $actions;
            $mod['actions_count'] = count($actions);

            $modulesData[] = $mod;

            foreach ($detectedTables as $dt) {
                $mergedDetectedTables[] = $dt;
            }
            foreach ($files as $f) {
                $f['module'] = $moduleName;
                $allFiles[] = $f;
            }
            $totalFiles += count($files);
        }

        $mergedDetectedTables = array_values(array_unique($mergedDetectedTables));

        $cleanTitle = preg_replace('/^[0-9]+;/', '', $menu);
        $cleanTitle = trim($cleanTitle, '/ ');
        $defaultPluginId = 'bundle-' . strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $cleanTitle));
        $defaultPluginId = trim($defaultPluginId, '-');
        $defaultName = 'Bundle ' . $cleanTitle;

        $this->json(true, 'Detail grup menu berhasil diambil', array(
            'menu' => $menu,
            'clean_title' => $cleanTitle,
            'default_plugin_id' => $defaultPluginId,
            'default_name' => $defaultName,
            'modules' => $modulesData,
            'modules_count' => count($modulesData),
            'total_files' => $totalFiles,
            'all_files' => $allFiles,
            'detected_tables' => $mergedDetectedTables,
            'all_tables' => $validTables
        ));
    }

    public function admin_getModuleDetails($params = array())
    {
        $requestParams = !empty($_POST) ? $_POST : $_GET;
        $params = !empty($params) ? array_merge($requestParams, $params) : $requestParams;
        $modulesParam = isset($params['modules']) ? $params['modules'] : (isset($params['module']) ? $params['module'] : null);
        if (is_string($modulesParam)) {
            $decoded = json_decode($modulesParam, true);
            $moduleKeys = is_array($decoded) ? $decoded : array($modulesParam);
        } elseif (is_array($modulesParam)) {
            $moduleKeys = $modulesParam;
        } else {
            $moduleKeys = array();
        }

        $moduleKeys = array_values(array_filter(array_map('trim', $moduleKeys)));
        if (empty($moduleKeys)) {
            return $this->json(false, 'Parameter module atau modules tidak boleh kosong');
        }

        foreach ($moduleKeys as $mKey) {
            if ($this->isCoreModule($mKey)) {
                return $this->json(false, "Modul '{$mKey}' merupakan modul inti sistem BaseFW dan tidak dapat diekspor sebagai plugin.");
            }
        }

        $placeholders = implode(',', array_fill(0, count($moduleKeys), '?'));
        $sql = "SELECT module_id, module, name, menu, description, iconcls, icon, active, onmenu, onview
                FROM modules
                WHERE module_id IN ($placeholders) OR module IN ($placeholders)
                ORDER BY name ASC";
        $binds = array_merge($moduleKeys, $moduleKeys);
        $stmt = $this->dbFw->prepare($sql);
        $stmt->execute($binds);
        $rawModules = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($rawModules)) {
            return $this->json(false, 'Modul tidak ditemukan di database: ' . implode(', ', $moduleKeys));
        }

        foreach ($rawModules as $mod) {
            if ($this->isCoreModule($mod['module']) || $this->isCoreModule($mod['module_id'])) {
                $coreMod = $mod['module'] ?: $mod['module_id'];
                return $this->json(false, "Modul '{$coreMod}' merupakan modul inti sistem BaseFW dan tidak dapat diekspor sebagai plugin.");
            }
        }

        $validTables = $this->getValidTables();
        $validNames = array();
        foreach ($validTables as $vt) {
            $validNames[] = $vt['name'];
        }

        $modulesData = array();
        $bundleModuleNames = array();
        $allFiles = array();
        $totalFiles = 0;
        $allActions = array();

        foreach ($rawModules as $mod) {
            $moduleName = $mod['module'];
            $bundleModuleNames[] = $moduleName;
            $moduleDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . $moduleName;
            $dirExists = is_dir($moduleDir);
            $files = $dirExists ? $this->getModuleFilesList($moduleName) : array();
            $actions = $this->getControllerActionsForModule($mod);

            $mod['dir_exists'] = $dirExists;
            $mod['files'] = $files;
            $mod['files_count'] = count($files);
            $mod['actions'] = $actions;
            $mod['actions_count'] = count($actions);

            $modulesData[] = $mod;

            foreach ($files as $f) {
                $f['module'] = $moduleName;
                $allFiles[] = $f;
            }
            $totalFiles += count($files);
            foreach ($actions as $act) {
                $allActions[] = $act;
            }
        }

        $extraFiles = $this->scanExternalDependencies($bundleModuleNames);
        $menuContext = count($modulesData) === 1 ? $modulesData[0]['menu'] : '';
        $detectedTables = $this->scanDetectedTables($bundleModuleNames, $validNames, $extraFiles, $menuContext);
        $storedFunctions = $this->scanStoredFunctions($bundleModuleNames, $detectedTables);

        return $this->json(true, 'Detail modul berhasil diambil', array(
            'module' => !empty($modulesData) ? $modulesData[0] : null,
            'modules' => $modulesData,
            'modules_count' => count($modulesData),
            'files' => $allFiles,
            'all_files' => $allFiles,
            'file_count' => $totalFiles,
            'total_files' => $totalFiles,
            'detected_tables' => $detectedTables,
            'all_tables' => $validTables,
            'actions' => $allActions,
            'extra_files' => array_keys($extraFiles),
            'stored_functions' => $storedFunctions
        ));
    }

    public function admin_getTables()
    {
        $tables = $this->getValidTables();
        return $this->json(true, 'Daftar tabel berhasil dimuat', array('tables' => $tables));
    }

    public function admin_buildPackage($params = array())
    {
        @set_time_limit(0);
        $requestParams = !empty($_POST) ? $_POST : $_GET;
        $params = !empty($params) ? array_merge($requestParams, $params) : $requestParams;
        $params['include_data'] = 0;

        $modulesParam = isset($params['modules']) ? $params['modules'] : null;
        if (is_string($modulesParam)) {
            $decoded = json_decode($modulesParam, true);
            if (is_array($decoded)) {
                $modulesParam = $decoded;
            }
        }

        $exportMode = isset($params['export_mode']) ? trim($params['export_mode']) : '';

        if (is_array($modulesParam)) {
            foreach ($modulesParam as $mKey) {
                if ($this->isCoreModule($mKey)) {
                    return $this->json(false, "Modul '{$mKey}' merupakan modul inti sistem BaseFW dan tidak dapat diekspor sebagai plugin.");
                }
            }
            if (count($modulesParam) > 1 || $exportMode === 'bundle') {
                $params['export_mode'] = 'bundle';
                return $this->buildBundlePackage($params);
            } else if (count($modulesParam) === 1) {
                $params['module'] = $modulesParam[0];
                $params['export_mode'] = 'single';
                return $this->buildSinglePackage($params);
            }
        } elseif (!empty($params['module']) && $this->isCoreModule($params['module'])) {
            $mKey = trim($params['module']);
            return $this->json(false, "Modul '{$mKey}' merupakan modul inti sistem BaseFW dan tidak dapat diekspor sebagai plugin.");
        }

        if ($exportMode === 'bundle') {
            return $this->buildBundlePackage($params);
        } else {
            return $this->buildSinglePackage($params);
        }
    }

    public function buildBundlePackage($params)
    {
        $modulesParam = isset($params['modules']) ? $params['modules'] : null;
        if (is_string($modulesParam)) {
            $decoded = json_decode($modulesParam, true);
            $modulesParam = is_array($decoded) ? $decoded : array_filter(array_map('trim', explode(',', $modulesParam)));
        }

        $menu = isset($params['menu']) ? trim($params['menu']) : '';

        if (!empty($modulesParam) && is_array($modulesParam)) {
            $modulesParam = array_values(array_filter(array_map('trim', $modulesParam)));
            foreach ($modulesParam as $modItem) {
                if ($this->isCoreModule($modItem)) {
                    return $this->json(false, "Modul '{$modItem}' merupakan modul inti sistem BaseFW dan tidak dapat diekspor sebagai plugin.");
                }
            }

            $placeholders = implode(',', array_fill(0, count($modulesParam), '?'));
            $sql = "SELECT module_id, module, name, menu, description, iconcls, icon, active, onmenu, onview
                    FROM modules
                    WHERE (module IN ($placeholders) OR module_id IN ($placeholders)) AND active = 1
                    ORDER BY name ASC";
            $binds = array_merge($modulesParam, $modulesParam);
            $stmt = $this->dbFw->prepare($sql);
            $stmt->execute($binds);
            $rawModules = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: array();
            $modules = array();
            foreach ($rawModules as $rm) {
                $modules[] = (array)$rm;
            }
            if (empty($modules)) {
                return $this->json(false, 'Tidak ada modul aktif yang ditemukan dari modul terpilih: ' . implode(', ', $modulesParam));
            }
            foreach ($modules as $m) {
                if ($this->isCoreModule($m['module']) || $this->isCoreModule($m['module_id'])) {
                    $modName = $m['module'] ?: $m['module_id'];
                    return $this->json(false, "Modul '{$modName}' merupakan modul inti sistem BaseFW dan tidak dapat diekspor sebagai plugin.");
                }
            }
        } else {
            if ($menu === '') {
                return $this->json(false, 'Grup menu atau modul harus dipilih');
            }

            $sql = 'SELECT module_id, module, name, menu, description, iconcls, icon, active, onmenu, onview
                    FROM modules
                    WHERE menu = :menu AND active = 1
                    ORDER BY name ASC';
            $rawModules = $this->dbFwSelectAndReturnAll($sql, array('menu' => $menu), true) ?: array();
            $modules = array();
            foreach ($rawModules as $rm) {
                $item = (array)$rm;
                if ($this->isCoreModule($item['module']) || $this->isCoreModule($item['module_id'])) {
                    $modName = $item['module'] ?: $item['module_id'];
                    return $this->json(false, "Modul '{$modName}' merupakan modul inti sistem BaseFW dan tidak dapat diekspor sebagai plugin.");
                }
                $modules[] = $item;
            }

            if (empty($modules)) {
                return $this->json(false, 'Tidak ada modul aktif pada grup menu: ' . $menu);
            }
        }

        $modulesFilesMap = array();
        $totalFiles = 0;
        foreach ($modules as $m) {
            $modName = $m['module'];
            $modDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . $modName;
            if (!is_dir($modDir)) {
                return $this->json(false, 'Direktori modul "' . $modName . '" tidak ditemukan di: ' . $modDir);
            }
            $mFiles = $this->getModuleFilesList($modName);
            $modulesFilesMap[$modName] = $mFiles;
            $totalFiles += count($mFiles);
        }

        $cleanMenuTitle = !empty($menu) ? preg_replace('/^[0-9]+;/', '', $menu) : '';
        $cleanMenuTitle = trim($cleanMenuTitle, '/ ');
        if ($cleanMenuTitle === '') {
            $cleanMenuTitle = !empty($params['name']) ? preg_replace('/[^a-zA-Z0-9]+/', '-', trim($params['name'])) : 'custom-bundle';
            $cleanMenuTitle = trim($cleanMenuTitle, '-');
        }

        $pluginId = isset($params['plugin_id']) ? strtolower(trim($params['plugin_id'])) : '';
        $pluginId = preg_replace('/[^a-z0-9_-]/', '', $pluginId);
        if ($pluginId === '') {
            $pluginId = 'bundle-' . strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $cleanMenuTitle));
            $pluginId = trim($pluginId, '-');
        }

        $pluginName = isset($params['name']) ? trim($params['name']) : ('Bundle ' . $cleanMenuTitle);
        $pluginName = $pluginName ?: ('Bundle ' . $cleanMenuTitle);

        $version = !empty($params['version']) ? trim($params['version']) : '1.0.0';
        if (!preg_match('/^[0-9]+(\.[0-9]+){1,3}$/', $version)) {
            $version = '1.0.0';
        }

        $rawUser = (isset($this->os) && method_exists($this->os, 'getUserData')) ? $this->os->getUserData() : array();
        $userData = is_string($rawUser) ? (json_decode($rawUser, true) ?: array()) : (is_array($rawUser) ? $rawUser : array());
        $author = !empty($params['author']) ? trim($params['author']) : ($userData['real_name'] ?? ($userData['nama'] ?? ($this->getUserLogin() ?: 'Administrator')));

        $description = isset($params['description']) ? trim($params['description']) : ('Bundle ekspor ' . count($modules) . ' modul');
        $targetMenu = isset($params['target_menu']) && trim($params['target_menu']) !== '' ? trim($params['target_menu']) : ($menu ?: (!empty($modules[0]['menu']) ? $modules[0]['menu'] : '030;Administrator/'));

        // Normalize selected tables
        $tablesParam = isset($params['tables']) ? $params['tables'] : array();
        if (is_string($tablesParam)) {
            $decoded = json_decode($tablesParam, true);
            $tablesParam = is_array($decoded) ? $decoded : explode(',', $tablesParam);
        }
        $validTableNames = $this->getValidTableNames();
        $selectedTables = array();
        if (is_array($tablesParam)) {
            foreach ($tablesParam as $tbl) {
                $tbl = trim((string)$tbl);
                if ($tbl !== '' && in_array($tbl, $validTableNames, true) && !$this->isFrameworkTable($tbl)) {
                    $selectedTables[] = $tbl;
                }
            }
        }
        $bundleModuleNames = array();
        foreach ($modules as $m) {
            $bundleModuleNames[] = $m['module'];
        }

        // Pindai dependensi berkas luar modul (extra_files/)
        $extraFiles = $this->scanExternalDependencies($bundleModuleNames);
        if (empty($selectedTables)) {
            $selectedTables = $this->scanDetectedTables($bundleModuleNames, $validTableNames, $extraFiles, $menu);
        }
        $selectedTables = array_values(array_filter(array_unique($selectedTables), function ($tbl) {
            return !$this->isFrameworkTable($tbl);
        }));

        // Pindai MySQL Stored Functions
        $storedFunctions = $this->scanStoredFunctions($bundleModuleNames);

        // Pindai direktori upload yang diperlukan
        $requiredDirectories = $this->scanRequiredDirectories($bundleModuleNames);

        // 1. Generate Manifest plugin.json
        $modulesManifest = array();
        foreach ($modules as $m) {
            $modulesManifest[] = array(
                'module_id' => $m['module_id'],
                'module_name' => $m['module'],
                'name' => $m['name'],
                'description' => $m['description'] ?: '',
                'iconcls' => $m['iconcls'] ?: 'angle-double-right',
                'icon' => $m['icon'] ?: 'extension',
                'onview' => $m['onview'] ?: 'tabpanel'
            );
        }

        $manifest = array(
            'plugin_id' => $pluginId,
            'type' => 'bundle',
            'name' => $pluginName,
            'version' => $version,
            'author' => $author,
            'description' => $description,
            'target_menu' => $targetMenu,
            'modules' => $modulesManifest,
            'tables' => $selectedTables,
            'extra_files' => array_keys($extraFiles),
            'required_directories' => $requiredDirectories,
            'stored_functions' => $storedFunctions,
            'has_data' => false,
            'data_rows_count' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'generator' => 'basefw-plugin-system'
        );
        $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        // 2. Generate install.sql
        $installSql = "-- ========================================================\n";
        $installSql .= "-- Plugin Bundle Install Script: " . $pluginId . "\n";
        $installSql .= "-- Target Menu: " . $targetMenu . "\n";
        $installSql .= "-- Total Modules: " . count($modules) . "\n";
        $installSql .= "-- Version: " . $version . "\n";
        $installSql .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
        $installSql .= "-- ========================================================\n\n";
        $installSql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

        // Stored Functions DDL
        if (!empty($storedFunctions)) {
            $installSql .= "-- --------------------------------------------------------\n";
            $installSql .= "-- Stored Functions (Auto-Detected: " . count($storedFunctions) . " functions)\n";
            $installSql .= "-- --------------------------------------------------------\n\n";

            foreach ($storedFunctions as $sf) {
                $installSql .= "DROP FUNCTION IF EXISTS `" . $sf['name'] . "`;\n";
                $installSql .= "DELIMITER $$\n";
                $installSql .= $sf['ddl'] . "$$\n";
                $installSql .= "DELIMITER ;\n\n";
            }
        }

        if (!empty($selectedTables)) {
            $installSql .= "-- --------------------------------------------------------\n";
            $installSql .= "-- Table Structures (DDL Only)\n";
            $installSql .= "-- --------------------------------------------------------\n\n";

            foreach ($selectedTables as $table) {
                if ($this->isFrameworkTable($table)) {
                    continue;
                }
                $installSql .= "-- Table structure for `" . $table . "`\n";

                $stmtTable = $this->dbFw->prepare("SHOW CREATE TABLE `" . $table . "`");
                $stmtTable->execute();
                $createRow = $stmtTable->fetch(PDO::FETCH_ASSOC);
                if ($createRow) {
                    $createTableSql = isset($createRow['Create Table']) ? $createRow['Create Table'] : (isset($createRow['create table']) ? $createRow['create table'] : array_values($createRow)[1]);
                    $createTableSql = preg_replace('/^CREATE\s+TABLE(\s+IF\s+NOT\s+EXISTS)?\s+/i', 'CREATE TABLE IF NOT EXISTS ', trim($createTableSql));
                    $createTableSql = preg_replace('/\s+AUTO_INCREMENT=\d+/i', '', $createTableSql);
                    $installSql .= $createTableSql . ";\n\n";
                }
            }
        }

        $installSql .= "-- --------------------------------------------------------\n";
        $installSql .= "-- Modules & Actions Registration (Bundle: " . count($modules) . " modules)\n";
        $installSql .= "-- --------------------------------------------------------\n\n";

        foreach ($modules as $m) {
            $modTargetMenu = !empty($targetMenu) ? $targetMenu : (!empty($m['menu']) ? $m['menu'] : '030;Administrator/');
            $installSql .= "-- Module: " . $m['name'] . " (" . $m['module'] . ")\n";
            $installSql .= "INSERT INTO modules (module_id, module, name, description, menu, iconcls, icon, active, onmenu, onview)\n";
            $installSql .= "VALUES (" .
                $this->sqlQuote($m['module_id']) . ", " .
                $this->sqlQuote($m['module']) . ", " .
                $this->sqlQuote($m['name']) . ", " .
                $this->sqlQuote($m['description'] ?: '') . ", " .
                $this->sqlQuote($modTargetMenu) . ", " .
                $this->sqlQuote($m['iconcls'] ?: 'angle-double-right') . ", " .
                $this->sqlQuote($m['icon'] ?: 'extension') . ", 1, 1, " .
                $this->sqlQuote($m['onview'] ?: 'tabpanel') . ")\n";
            $installSql .= "ON DUPLICATE KEY UPDATE module=VALUES(module), name=VALUES(name), description=VALUES(description), menu=VALUES(menu), iconcls=VALUES(iconcls), icon=VALUES(icon), active=VALUES(active), onmenu=VALUES(onmenu), onview=VALUES(onview);\n\n";

            // Pindai seluruh method aksi controller dari file PHP dan database
            $actions = $this->getControllerActionsForModule($m);

            if (!empty($actions)) {
                $installSql .= "INSERT INTO actions (module_id, action_id, `option`, `action`, description, log)\nVALUES\n";
                $actionValues = array();
                foreach ($actions as $act) {
                    $actionValues[] = "    (" .
                        $this->sqlQuote($act['module_id']) . ", " .
                        $this->sqlQuote($act['action_id']) . ", " .
                        $this->sqlQuote($act['option']) . ", " .
                        $this->sqlQuote($act['action']) . ", " .
                        $this->sqlQuote($act['description']) . ", " .
                        (int)$act['log'] . ")";
                }
                $installSql .= implode(",\n", $actionValues) . "\n";
                $installSql .= "ON DUPLICATE KEY UPDATE `option`=VALUES(`option`), `action`=VALUES(`action`), description=VALUES(description), log=VALUES(log);\n\n";
            }

            $installSql .= "INSERT INTO group_has_modules (group_id, module_id)\n";
            $installSql .= "SELECT 'admin', " . $this->sqlQuote($m['module_id']) . "\n";
            $installSql .= "WHERE NOT EXISTS (SELECT 1 FROM group_has_modules WHERE group_id='admin' AND module_id=" . $this->sqlQuote($m['module_id']) . ");\n\n";

            $installSql .= "INSERT INTO group_has_actions (group_id, module_id, action_id)\n";
            $installSql .= "SELECT 'admin', a.module_id, a.action_id\n";
            $installSql .= "FROM actions a\n";
            $installSql .= "WHERE a.module_id = " . $this->sqlQuote($m['module_id']) . "\n";
            $installSql .= "  AND NOT EXISTS (\n";
            $installSql .= "      SELECT 1 FROM group_has_actions gha\n";
            $installSql .= "      WHERE gha.group_id='admin' AND gha.module_id=a.module_id AND gha.action_id=a.action_id\n";
            $installSql .= "  );\n\n";
        }

        $installSql .= "SET FOREIGN_KEY_CHECKS=1;\n";

        // 3. Generate uninstall.sql
        $uninstallSql = "-- ========================================================\n";
        $uninstallSql .= "-- Plugin Bundle Uninstall Script: " . $pluginId . "\n";
        $uninstallSql .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
        $uninstallSql .= "-- ========================================================\n\n";
        $uninstallSql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

        if (!empty($storedFunctions)) {
            foreach ($storedFunctions as $sf) {
                $uninstallSql .= "DROP FUNCTION IF EXISTS `" . $sf['name'] . "`;\n";
            }
            $uninstallSql .= "\n";
        }

        foreach ($selectedTables as $table) {
            if ($this->isFrameworkTable($table)) {
                continue;
            }
            $uninstallSql .= "DROP TABLE IF EXISTS `" . $table . "`;\n";
        }
        $uninstallSql .= "\n";

        foreach ($modules as $m) {
            $uninstallSql .= "DELETE FROM group_has_actions WHERE module_id = " . $this->dbFw->quote($m['module_id']) . ";\n";
            $uninstallSql .= "DELETE FROM user_has_actions WHERE module_id = " . $this->dbFw->quote($m['module_id']) . ";\n";
            $uninstallSql .= "DELETE FROM actions WHERE module_id = " . $this->dbFw->quote($m['module_id']) . ";\n";
            $uninstallSql .= "DELETE FROM group_has_modules WHERE module_id = " . $this->dbFw->quote($m['module_id']) . ";\n";
            $uninstallSql .= "DELETE FROM user_has_modules WHERE module_id = " . $this->dbFw->quote($m['module_id']) . ";\n";
            $uninstallSql .= "DELETE FROM modules WHERE module_id = " . $this->dbFw->quote($m['module_id']) . ";\n";
        }
        $uninstallSql .= "DELETE FROM installed_plugins WHERE plugin_id = " . $this->dbFw->quote($pluginId) . ";\n\n";
        $uninstallSql .= "SET FOREIGN_KEY_CHECKS=1;\n";

        // 4. Build ZIP file via ZipArchive
        $zipFilename = 'plugin_bundle_' . $pluginId . '_v' . str_replace('.', '_', $version) . '_' . date('Ymd_His') . '.zip';
        $zipPath = $this->exportDir . DIRECTORY_SEPARATOR . $zipFilename;

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->json(false, 'Gagal membuat file arsip ZIP di server');
        }

        $zip->addFromString('plugin.json', $manifestJson);
        $zip->addFromString('install.sql', $installSql);
        $zip->addFromString('uninstall.sql', $uninstallSql);

        // Add files from modules/{ModuleName}/ to files/{ModuleName}/...
        foreach ($modules as $m) {
            $modName = $m['module'];
            $mFiles = isset($modulesFilesMap[$modName]) ? $modulesFilesMap[$modName] : array();
            foreach ($mFiles as $mf) {
                $zip->addFile($mf['full_path'], 'files/' . $modName . '/' . $mf['path']);
            }
        }

        // Add extra files (tools/..., etc.)
        foreach ($extraFiles as $relPath => $fullPath) {
            $zip->addFile($fullPath, 'extra_files/' . $relPath);
        }

        // Sinkronisasi berkas migrasi ke migrations/ dan sertakan ke dalam arsip ZIP
        $syncResult = $this->syncMigrationFile($pluginId, $installSql, $version);
        if (is_array($syncResult) && !empty($syncResult['file'])) {
            $migrationFilename = $syncResult['file'];
            $migrationContent = isset($syncResult['content']) ? $syncResult['content'] : $installSql;
            $zip->addFromString('migrations/' . $migrationFilename, $migrationContent);
        }

        $zip->close();

        if (!file_exists($zipPath)) {
            return $this->json(false, 'File paket bundle plugin tidak berhasil disimpan');
        }

        $fileSize = filesize($zipPath);

        return $this->json(true, 'Paket bundle plugin (' . count($modules) . ' modul) berhasil dibuat', array(
            'file_name' => $zipFilename,
            'file_path' => $zipPath,
            'file_size' => $fileSize,
            'file_size_label' => $this->formatBytes($fileSize),
            'tables_count' => count($selectedTables),
            'files_count' => $totalFiles,
            'modules_count' => count($modules),
            'extra_files_count' => count($extraFiles),
            'required_directories_count' => count($requiredDirectories),
            'has_data' => false,
            'data_rows_count' => 0,
            'migration_synced' => is_array($syncResult) ? ($syncResult['synced'] || $syncResult['skipped']) : false,
            'migration_file' => is_array($syncResult) ? $syncResult['file'] : null,
            'download_url' => 'service.php?Module=ExportPlugin&option=admin&action=download&file=' . urlencode($zipFilename)
        ));
    }

    public function buildSinglePackage($params)
    {
        $moduleKey = isset($params['module']) ? trim($params['module']) : '';
        if ($moduleKey === '' && !empty($params['modules'])) {
            $mods = is_array($params['modules']) ? $params['modules'] : json_decode($params['modules'], true);
            if (!empty($mods) && is_array($mods)) {
                $moduleKey = trim($mods[0]);
            }
        }
        if ($moduleKey === '') {
            return $this->json(false, 'Modul harus dipilih');
        }

        if ($this->isCoreModule($moduleKey)) {
            return $this->json(false, "Modul '{$moduleKey}' merupakan modul inti sistem BaseFW dan tidak dapat diekspor sebagai plugin.");
        }

        // Query module info
        $stmt = $this->dbFw->prepare('SELECT * FROM modules WHERE module_id = :mid OR module = :mname LIMIT 1');
        $stmt->execute(array(':mid' => $moduleKey, ':mname' => $moduleKey));
        $modInfo = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$modInfo) {
            return $this->json(false, 'Modul tidak terdaftar dalam database');
        }

        if ($this->isCoreModule($modInfo['module']) || $this->isCoreModule($modInfo['module_id'])) {
            $coreMod = $modInfo['module'] ?: $modInfo['module_id'];
            return $this->json(false, "Modul '{$coreMod}' merupakan modul inti sistem BaseFW dan tidak dapat diekspor sebagai plugin.");
        }

        $moduleName = $modInfo['module'];
        $moduleDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . $moduleName;
        if (!is_dir($moduleDir)) {
            return $this->json(false, 'Direktori modul tidak ditemukan di: ' . $moduleDir);
        }

        // Metadata
        $pluginId = isset($params['plugin_id']) ? strtolower(trim($params['plugin_id'])) : $modInfo['module_id'];
        $pluginId = preg_replace('/[^a-z0-9_-]/', '', $pluginId) ?: $modInfo['module_id'];

        $pluginName = isset($params['name']) ? trim($params['name']) : $modInfo['name'];
        $pluginName = $pluginName ?: $modInfo['name'];

        $version = !empty($params['version']) ? trim($params['version']) : '1.0.0';
        if (!preg_match('/^[0-9]+(\.[0-9]+){1,3}$/', $version)) {
            $version = '1.0.0';
        }

        $rawUser = (isset($this->os) && method_exists($this->os, 'getUserData')) ? $this->os->getUserData() : array();
        $userData = is_string($rawUser) ? (json_decode($rawUser, true) ?: array()) : (is_array($rawUser) ? $rawUser : array());
        $author = !empty($params['author']) ? trim($params['author']) : ($userData['real_name'] ?? ($userData['nama'] ?? ($this->getUserLogin() ?: 'Administrator')));

        $description = isset($params['description']) ? trim($params['description']) : ($modInfo['description'] ?: '');
        $targetMenu = isset($params['target_menu']) ? trim($params['target_menu']) : ($modInfo['menu'] ?: '030;Administrator/');

        // Normalize selected tables
        $tablesParam = isset($params['tables']) ? $params['tables'] : array();
        if (is_string($tablesParam)) {
            $decoded = json_decode($tablesParam, true);
            $tablesParam = is_array($decoded) ? $decoded : explode(',', $tablesParam);
        }
        $validTableNames = $this->getValidTableNames();
        $selectedTables = array();
        if (is_array($tablesParam)) {
            foreach ($tablesParam as $tbl) {
                $tbl = trim((string)$tbl);
                if ($tbl !== '' && in_array($tbl, $validTableNames, true) && !$this->isFrameworkTable($tbl)) {
                    $selectedTables[] = $tbl;
                }
            }
        }
        $singleModuleNames = array($moduleName);
        // Pindai dependensi berkas luar modul (extra_files/)
        $extraFiles = $this->scanExternalDependencies($singleModuleNames);
        if (empty($selectedTables)) {
            $selectedTables = $this->scanDetectedTables($singleModuleNames, $validTableNames, $extraFiles, $targetMenu);
        }
        $selectedTables = array_values(array_filter(array_unique($selectedTables), function ($tbl) {
            return !$this->isFrameworkTable($tbl);
        }));

        // Pindai MySQL Stored Functions
        $storedFunctions = $this->scanStoredFunctions($singleModuleNames);

        // Pindai direktori upload yang diperlukan
        $requiredDirectories = $this->scanRequiredDirectories($singleModuleNames);

        // 1. Generate Manifest plugin.json
        $manifest = array(
            'plugin_id' => $pluginId,
            'type' => 'single',
            'module_name' => $moduleName,
            'name' => $pluginName,
            'version' => $version,
            'author' => $author,
            'description' => $description,
            'target_menu' => $targetMenu,
            'iconcls' => $modInfo['iconcls'] ?: 'angle-double-right',
            'icon' => $modInfo['icon'] ?: 'extension',
            'onview' => $modInfo['onview'] ?: 'tabpanel',
            'tables' => $selectedTables,
            'extra_files' => array_keys($extraFiles),
            'required_directories' => $requiredDirectories,
            'stored_functions' => $storedFunctions,
            'has_data' => false,
            'data_rows_count' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'generator' => 'basefw-plugin-system'
        );
        $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        // 2. Generate install.sql
        $installSql = "-- ========================================================\n";
        $installSql .= "-- Plugin Install Script: " . $pluginId . "\n";
        $installSql .= "-- Module Name: " . $moduleName . "\n";
        $installSql .= "-- Version: " . $version . "\n";
        $installSql .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
        $installSql .= "-- ========================================================\n\n";
        $installSql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

        // Stored Functions DDL
        if (!empty($storedFunctions)) {
            $installSql .= "-- --------------------------------------------------------\n";
            $installSql .= "-- Stored Functions (Auto-Detected: " . count($storedFunctions) . " functions)\n";
            $installSql .= "-- --------------------------------------------------------\n\n";

            foreach ($storedFunctions as $sf) {
                $installSql .= "DROP FUNCTION IF EXISTS `" . $sf['name'] . "`;\n";
                $installSql .= "DELIMITER $$\n";
                $installSql .= $sf['ddl'] . "$$\n";
                $installSql .= "DELIMITER ;\n\n";
            }
        }

        if (!empty($selectedTables)) {
            $installSql .= "-- --------------------------------------------------------\n";
            $installSql .= "-- Table Structures (DDL Only)\n";
            $installSql .= "-- --------------------------------------------------------\n\n";

            foreach ($selectedTables as $table) {
                if ($this->isFrameworkTable($table)) {
                    continue;
                }
                $installSql .= "-- Table structure for `" . $table . "`\n";

                $stmtTable = $this->dbFw->prepare("SHOW CREATE TABLE `" . $table . "`");
                $stmtTable->execute();
                $createRow = $stmtTable->fetch(PDO::FETCH_ASSOC);
                if ($createRow) {
                    $createTableSql = isset($createRow['Create Table']) ? $createRow['Create Table'] : (isset($createRow['create table']) ? $createRow['create table'] : array_values($createRow)[1]);
                    $createTableSql = preg_replace('/^CREATE\s+TABLE(\s+IF\s+NOT\s+EXISTS)?\s+/i', 'CREATE TABLE IF NOT EXISTS ', trim($createTableSql));
                    $createTableSql = preg_replace('/\s+AUTO_INCREMENT=\d+/i', '', $createTableSql);
                    $installSql .= $createTableSql . ";\n\n";
                }
            }
        }

        // Module registration SQL
        $installSql .= "-- --------------------------------------------------------\n";
        $installSql .= "-- Module & Actions Registration\n";
        $installSql .= "-- --------------------------------------------------------\n\n";

        $installSql .= "INSERT INTO modules (module_id, module, name, description, menu, iconcls, icon, active, onmenu, onview)\n";
        $installSql .= "VALUES (" .
            $this->sqlQuote($modInfo['module_id']) . ", " .
            $this->sqlQuote($modInfo['module']) . ", " .
            $this->sqlQuote($pluginName) . ", " .
            $this->sqlQuote($description) . ", " .
            $this->sqlQuote($targetMenu) . ", " .
            $this->sqlQuote($modInfo['iconcls'] ?: 'angle-double-right') . ", " .
            $this->sqlQuote($modInfo['icon'] ?: 'extension') . ", 1, 1, " .
            $this->sqlQuote($modInfo['onview'] ?: 'tabpanel') . ")\n";
        $installSql .= "ON DUPLICATE KEY UPDATE module=VALUES(module), name=VALUES(name), description=VALUES(description), menu=VALUES(menu), iconcls=VALUES(iconcls), icon=VALUES(icon), active=VALUES(active), onmenu=VALUES(onmenu), onview=VALUES(onview);\n\n";

        // Actions registration SQL (pindai seluruh method aksi controller dari file PHP dan database)
        $actions = $this->getControllerActionsForModule($modInfo);

        if (!empty($actions)) {
            $installSql .= "INSERT INTO actions (module_id, action_id, `option`, `action`, description, log)\nVALUES\n";
            $actionValues = array();
            foreach ($actions as $act) {
                $actionValues[] = "    (" .
                    $this->sqlQuote($act['module_id']) . ", " .
                    $this->sqlQuote($act['action_id']) . ", " .
                    $this->sqlQuote($act['option']) . ", " .
                    $this->sqlQuote($act['action']) . ", " .
                    $this->sqlQuote($act['description']) . ", " .
                    (int)$act['log'] . ")";
            }
            $installSql .= implode(",\n", $actionValues) . "\n";
            $installSql .= "ON DUPLICATE KEY UPDATE `option`=VALUES(`option`), `action`=VALUES(`action`), description=VALUES(description), log=VALUES(log);\n\n";
        }

        // Group permissions for admin
        $installSql .= "INSERT INTO group_has_modules (group_id, module_id)\n";
        $installSql .= "SELECT 'admin', " . $this->sqlQuote($modInfo['module_id']) . "\n";
        $installSql .= "WHERE NOT EXISTS (SELECT 1 FROM group_has_modules WHERE group_id='admin' AND module_id=" . $this->sqlQuote($modInfo['module_id']) . ");\n\n";

        $installSql .= "INSERT INTO group_has_actions (group_id, module_id, action_id)\n";
        $installSql .= "SELECT 'admin', a.module_id, a.action_id\n";
        $installSql .= "FROM actions a\n";
        $installSql .= "WHERE a.module_id = " . $this->sqlQuote($modInfo['module_id']) . "\n";
        $installSql .= "  AND NOT EXISTS (\n";
        $installSql .= "      SELECT 1 FROM group_has_actions gha\n";
        $installSql .= "      WHERE gha.group_id='admin' AND gha.module_id=a.module_id AND gha.action_id=a.action_id\n";
        $installSql .= "  );\n\n";

        $installSql .= "SET FOREIGN_KEY_CHECKS=1;\n";

        // 3. Generate uninstall.sql
        $uninstallSql = "-- ========================================================\n";
        $uninstallSql .= "-- Plugin Uninstall Script: " . $pluginId . "\n";
        $uninstallSql .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
        $uninstallSql .= "-- ========================================================\n\n";
        $uninstallSql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

        if (!empty($storedFunctions)) {
            foreach ($storedFunctions as $sf) {
                $uninstallSql .= "DROP FUNCTION IF EXISTS `" . $sf['name'] . "`;\n";
            }
            $uninstallSql .= "\n";
        }

        foreach ($selectedTables as $table) {
            if ($this->isFrameworkTable($table)) {
                continue;
            }
            $uninstallSql .= "DROP TABLE IF EXISTS `" . $table . "`;\n";
        }
        $uninstallSql .= "\n";
        $uninstallSql .= "DELETE FROM group_has_actions WHERE module_id = " . $this->dbFw->quote($modInfo['module_id']) . ";\n";
        $uninstallSql .= "DELETE FROM group_has_modules WHERE module_id = " . $this->dbFw->quote($modInfo['module_id']) . ";\n";
        $uninstallSql .= "DELETE FROM actions WHERE module_id = " . $this->dbFw->quote($modInfo['module_id']) . ";\n";
        $uninstallSql .= "DELETE FROM modules WHERE module_id = " . $this->dbFw->quote($modInfo['module_id']) . ";\n";
        $uninstallSql .= "DELETE FROM installed_plugins WHERE plugin_id = " . $this->dbFw->quote($pluginId) . ";\n\n";
        $uninstallSql .= "SET FOREIGN_KEY_CHECKS=1;\n";

        // 4. Build ZIP file via ZipArchive
        $zipFilename = 'plugin_' . $pluginId . '_v' . str_replace('.', '_', $version) . '_' . date('Ymd_His') . '.zip';
        $zipPath = $this->exportDir . DIRECTORY_SEPARATOR . $zipFilename;

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->json(false, 'Gagal membuat file arsip ZIP di server');
        }

        // Add plugin.json, install.sql, uninstall.sql
        $zip->addFromString('plugin.json', $manifestJson);
        $zip->addFromString('install.sql', $installSql);
        $zip->addFromString('uninstall.sql', $uninstallSql);

        // Add files from modules/{ModuleName}/ to files/
        $moduleFiles = $this->getModuleFilesList($moduleName);
        foreach ($moduleFiles as $mf) {
            $zip->addFile($mf['full_path'], 'files/' . $mf['path']);
        }

        // Add extra files (tools/..., etc.)
        foreach ($extraFiles as $relPath => $fullPath) {
            $zip->addFile($fullPath, 'extra_files/' . $relPath);
        }

        // Sinkronisasi berkas migrasi ke migrations/ dan sertakan ke dalam arsip ZIP
        $syncResult = $this->syncMigrationFile($pluginId, $installSql, $version);
        if (is_array($syncResult) && !empty($syncResult['file'])) {
            $migrationFilename = $syncResult['file'];
            $migrationContent = isset($syncResult['content']) ? $syncResult['content'] : $installSql;
            $zip->addFromString('migrations/' . $migrationFilename, $migrationContent);
        }

        $zip->close();

        if (!file_exists($zipPath)) {
            return $this->json(false, 'File paket plugin tidak berhasil disimpan');
        }

        $fileSize = filesize($zipPath);

        return $this->json(true, 'Paket plugin berhasil dibuat', array(
            'file_name' => $zipFilename,
            'file_path' => $zipPath,
            'file_size' => $fileSize,
            'file_size_label' => $this->formatBytes($fileSize),
            'tables_count' => count($selectedTables),
            'files_count' => count($moduleFiles),
            'extra_files_count' => count($extraFiles),
            'required_directories_count' => count($requiredDirectories),
            'has_data' => false,
            'data_rows_count' => 0,
            'migration_synced' => is_array($syncResult) ? ($syncResult['synced'] || $syncResult['skipped']) : false,
            'migration_file' => is_array($syncResult) ? $syncResult['file'] : null,
            'download_url' => 'service.php?Module=ExportPlugin&option=admin&action=download&file=' . urlencode($zipFilename)
        ));
    }

    public function admin_download()
    {
        $fileParam = '';
        if (isset($_POST['file']) && trim((string)$_POST['file']) !== '') {
            $fileParam = $_POST['file'];
        } elseif (isset($_GET['file']) && trim((string)$_GET['file']) !== '') {
            $fileParam = $_GET['file'];
        }
        $fileName = basename(trim((string)$fileParam));

        if ($fileName === '' || !preg_match('/^[a-zA-Z0-9_.-]+\.zip$/', $fileName)) {
            die('Nama file tidak valid');
        }

        $fullPath = realpath($this->exportDir . DIRECTORY_SEPARATOR . $fileName);
        $baseDir = realpath($this->exportDir);

        if ($fullPath === false || $baseDir === false || strpos($fullPath, $baseDir) !== 0 || !is_file($fullPath)) {
            die('File tidak ditemukan atau akses ditolak');
        }

        header('Content-Description: File Transfer');
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Content-Transfer-Encoding: binary');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');
        header('Content-Length: ' . filesize($fullPath));

        if (ob_get_level() > 0) {
            ob_clean();
        }
        flush();
        readfile($fullPath);
        exit;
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
        return dirname(dirname(__DIR__)) . DIRECTORY_SEPARATOR . 'migrations';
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
     * Menyimpan dan menyinkronkan berkas migrasi ke direktori migrations/ di root proyek.
     * Idempoten: Cek apakah ada file migrasi dengan pola *_{plugin_id_snake}_install.sql yang memiliki konten identik.
     *
     * @param string $pluginId
     * @param string $installSql
     * @param string $version
     * @param string|null $customMigrationsDir
     * @return array|false
     */
    public function syncMigrationFile($pluginId, $installSql, $version = '1.0.0', $customMigrationsDir = null)
    {
        if (empty($installSql) || !is_string($installSql) || trim($installSql) === '') {
            return false;
        }

        $safePluginId = $this->sanitizeMigrationPluginId($pluginId);

        $versionStr = (!empty($version) && is_string($version)) ? trim($version) : '1.0.0';
        $versionStr = preg_replace('/[^0-9a-zA-Z._-]/', '', $versionStr);
        if ($versionStr === '') {
            $versionStr = '1.0.0';
        }

        $migrationsDir = $customMigrationsDir ?: $this->getMigrationsDir();
        if (!is_dir($migrationsDir)) {
            if (!@mkdir($migrationsDir, 0777, true) && !is_dir($migrationsDir)) {
                return false;
            }
        }

        $now = date('Y-m-d H:i:s');
        $header = "-- ========================================================\n"
            . "-- Migration File: " . $safePluginId . "\n"
            . "-- Generated: " . $now . "\n"
            . "-- Plugin ID: " . $safePluginId . "\n"
            . "-- Version: " . $versionStr . "\n"
            . "-- Description: Exported by BaseFW ExportPlugin\n"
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
                // Cek hash persis
                if (md5($existingContent) === md5($fullContent)) {
                    return array('synced' => false, 'skipped' => true, 'file' => basename($ef), 'path' => $ef, 'content' => $existingContent, 'reason' => 'identical_content');
                }
                // Cek hash SQL ternormalisasi (mengabaikan header/timestamp berbeda jika isi SQL identik)
                $normExisting = $this->normalizeMigrationSql($existingContent);
                if ($normExisting !== '' && md5($normExisting) === $newMd5) {
                    return array('synced' => false, 'skipped' => true, 'file' => basename($ef), 'path' => $ef, 'content' => $existingContent, 'reason' => 'identical_sql');
                }
            }
        }

        $filename = $this->generateMigrationFilename($safePluginId, null, $migrationsDir);
        $filePath = $migrationsDir . DIRECTORY_SEPARATOR . $filename;

        if (@file_put_contents($filePath, $fullContent, LOCK_EX) !== false) {
            return array('synced' => true, 'skipped' => false, 'file' => $filename, 'path' => $filePath, 'content' => $fullContent);
        }

        return false;
    }
}