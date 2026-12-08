<?php
// di Javascript di variable MyApp.serverUrl
require_once dirname(__FILE__).'/lib/server/class.os.php';
require_once dirname(__FILE__).'/lib/server/class.database.php';
require_once dirname(__FILE__).'/lib/SettingsHelper.php';
// ini_set("display_errors",1);
// error_reporting(E_ALL);

function basefw_json_error($msg)
{
    die(json_encode(array('success' => false, 'msg' => $msg)));
}

function basefw_safe_module_class($module)
{
    $module = (string)$module;
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $module)) {
        return '';
    }
    return $module;
}

function basefw_module_file($module, $extension)
{
    $module = basefw_safe_module_class($module);
    if ($module === '') {
        return '';
    }

    $modulesDir = realpath(dirname(__FILE__) . '/modules');
    $candidate = realpath($modulesDir . DIRECTORY_SEPARATOR . $module . DIRECTORY_SEPARATOR . $module . '.' . $extension);
    if ($modulesDir === false || $candidate === false) {
        return '';
    }

    $modulesDir = rtrim($modulesDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (strpos($candidate, $modulesDir) !== 0) {
        return '';
    }

    return $candidate;
}

function basefw_public_action_allowed($action)
{
    $allowed = array(
        'list',
        'detail',
        'listPrint',
        'pdf',
        'moduleList',
        'actionList',
        'sample',
        'cekNomorHp',
        'saveKunjungan',
        'addComment',
    );

    return in_array($action, $allowed, true);
}

if (isset($_GET['_init'])) {
    if (!Security::verifyCsrf()) {
        basefw_json_error('Token keamanan tidak valid, silahkan refresh halaman');
    }

    require_once './lib/server/class.module.php';
    $modl = new Module();
    $resl = $modl->checkOtoritas($_GET['_init']);
    // $os->logActivity($theModule, 'view', 'view module');
    if(empty($resl)) {
        echo '{"success": false, "msg" : "Maaf anda tidak boleh mengakses modul ini"}';
    } else {
        // User boleh mengakses modul
        // Load template file (html)
        $data = $resl['data'];
        $modCls = $data->module;
        $tplFile = basefw_module_file($modCls, 'html');
        if ($tplFile === '') {
            basefw_json_error('Template module tidak valid atau tidak ditemukan');
        }
        $resl['tpl'] = file_get_contents($tplFile);
        $osLog = new Os();
        $osLog->logActivity($data->module_id, 'view', json_encode(array('_init' => $_GET['_init'])));
        echo json_encode($resl);
    }
} else {
    $paramsApp = !empty($_POST) ? $_POST : $_GET;

    $Module = isset($paramsApp['Module']) ? basefw_safe_module_class($paramsApp['Module']) : '';
    $option = isset($paramsApp['option']) ? (string)$paramsApp['option'] : '';
    $action = isset($paramsApp['action']) ? (string)$paramsApp['action'] : '';
    if ($Module === '' || $option === '' || $action === '') {
        basefw_json_error('Parameter module/option/action tidak valid');
    }
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $option) || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $action)) {
        basefw_json_error('Parameter option/action tidak valid');
    }
    $skipped = ($option === 'PUBLIC');

    $os = new Os();
    $mod = $os->getModuleId(strtolower($Module));
    if (!$mod) {
        basefw_json_error('Module tidak terdaftar');
    }
    if (!SettingsHelper::isDeveloperModeEnabled() && $os->isDeveloperModule($mod)) {
        die('{"success" : false, "msg":"Mode developer sedang nonaktif"}');
    }
    if ($skipped && !basefw_public_action_allowed($action)) {
        basefw_json_error('Aksi publik tidak diizinkan');
    }
    if (!$skipped && !Security::verifyCsrf()) {
        basefw_json_error('Token keamanan tidak valid, silahkan refresh halaman');
    }
//    $act=array();
    $moduleFile = basefw_module_file($Module, 'php');
    if ($moduleFile === '') {
        basefw_json_error('File module tidak valid atau tidak ditemukan');
    }
    require_once $moduleFile;
    // print_r($paramsApp);exit;

    if (class_exists($Module)) {
        $obj = new $Module();
        $method = $option."_$action";
        if (method_exists($obj, $method)) {
            if ($skipped) {
                $obj->$method();
            } else {
                // cek otoritas
                $act = $os->getAction($mod, $method);

                // Runtime Self-Healing untuk Admin: otomatis daftarkan aksi jika method controller ada
                if ((!is_array($act) || count($act) === 0) && method_exists($obj, $method)) {
                    $isAdminUser = false;
                    if (method_exists($os, 'getUserGroup') && $os->getUserGroup() === 'admin') {
                        $isAdminUser = true;
                    } elseif (method_exists($os, 'isAdmin') && $os->isAdmin()) {
                        $isAdminUser = true;
                    } else {
                        $userLogin = $os->getUserLogin();
                        if ($userLogin !== '') {
                            $checkAdmin = $os->conn->prepare("SELECT 1 FROM group_has_users WHERE user_id = :uid AND group_id = 'admin' UNION SELECT 1 FROM users WHERE user_id = :uid2 AND isadmin = 1 LIMIT 1");
                            $checkAdmin->execute(array(':uid' => $userLogin, ':uid2' => $userLogin));
                            if ($checkAdmin->fetchColumn()) {
                                $isAdminUser = true;
                            }
                        }
                    }

                    if ($isAdminUser) {
                        try {
                            $desc = ucfirst(str_replace('_', ' ', $action)) . ' ' . $Module;
                            $stmtAct = $os->conn->prepare("INSERT INTO actions (module_id, action_id, `option`, `action`, description, log) VALUES (:mid, :aid, :opt, :act, :desc, 1) ON DUPLICATE KEY UPDATE `action`=VALUES(`action`)");
                            $stmtAct->execute(array(
                                ':mid' => $mod,
                                ':aid' => $method,
                                ':opt' => $option,
                                ':act' => $action,
                                ':desc' => $desc
                            ));

                            $stmtGha = $os->conn->prepare("INSERT INTO group_has_actions (group_id, module_id, action_id) VALUES ('admin', :mid, :aid) ON DUPLICATE KEY UPDATE module_id=VALUES(module_id)");
                            $stmtGha->execute(array(
                                ':mid' => $mod,
                                ':aid' => $method
                            ));

                            $userLogin = $os->getUserLogin();
                            if ($userLogin !== '') {
                                $stmtGu = $os->conn->prepare("INSERT IGNORE INTO group_has_users (group_id, user_id) VALUES ('admin', :uid)");
                                $stmtGu->execute(array(':uid' => $userLogin));
                            }

                            // Muat ulang data action
                            $act = $os->getAction($mod, $method);
                        } catch (Exception $e) {
                            // Abaikan error registrasi
                        }
                    }
                }

//            print_r($act.'oke oke oke');exit();
                if (is_array($act) && count($act) > 0) {
                    if ($os->isAllowed($mod, $method)) {
                        // cek apakah merupakan perintah export
                        $export_type = isset($paramsApp['export_type']) ? $paramsApp['export_type'] : '';
                        // khusus untuk export HTML ada opsi apakah akan return as JSON ?
                        // misalnya jika HTML akan di diaplay ke Panel
                        $html_json = isset($paramsApp['html_json']) ? true : false;
                        if ($export_type === 'stream' && !$html_json) {
                            $os->saveAndSendIdExport($paramsApp);
                            exit;
                        }
                        $obj->$method();
                        //Simpan ke log aktivitas
                        if ($act['log'] == 1) {
                            $data_log = '';
                            $params = isset($_GET) ? $_GET : $_POST;
                            $data_log = json_encode($params);
                            $os->logActivity($mod, $method, $data_log);
                        }
                        //////////////
                    } else {
                        die('{"success" : false, "msg":"Anda tidak diperbolehkan melakukan akses modul/aksi ini"}');
                    }
                } else {
                    die('{"success" : false,"msg":"Aksi '.$method.' di module '.$mod.' belum terdaftar"}');
                }
            }
        } else {
            die('{"success" : false,"msg":"Fungsi/method '.$method.' belum ada di module"}');
        }
    } else {
        die('{"success" : false, "msg":"Module tidak ada"}');
    }
}
