CREATE TABLE IF NOT EXISTS installed_plugins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    plugin_id VARCHAR(80) NOT NULL UNIQUE,
    module_name VARCHAR(80) NOT NULL,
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
    KEY installed_plugins_module_idx (module_name),
    KEY installed_plugins_status_idx (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO modules (module_id, module, name, description, menu, iconcls, icon, active, onmenu, onview)
VALUES 
    ('export-plugin', 'ExportPlugin', 'Export Plugin', 'Ekspor dan kemas modul aplikasi menjadi paket plugin ZIP', '025;Developer/', 'angle-double-right', 'package', 1, 1, 'tabpanel'),
    ('plugin', 'Plugin', 'Plugin', 'Manajemen dan instalasi modul plugin sistem', '030;Administrator/', 'angle-double-right', 'extension', 1, 1, 'tabpanel')
ON DUPLICATE KEY UPDATE 
    module=VALUES(module), 
    name=VALUES(name), 
    description=VALUES(description), 
    menu=VALUES(menu), 
    iconcls=VALUES(iconcls), 
    icon=VALUES(icon), 
    active=VALUES(active), 
    onmenu=VALUES(onmenu), 
    onview=VALUES(onview);

INSERT INTO actions (module_id, action_id, `option`, `action`, description, log)
VALUES
    ('export-plugin', 'admin_list', 'admin', 'list', 'Halaman utama Export Plugin', 1),
    ('export-plugin', 'admin_getModules', 'admin', 'getModules', 'Ambil daftar modul untuk export', 1),
    ('export-plugin', 'admin_getMenuGroups', 'admin', 'getMenuGroups', 'Ambil daftar grup menu', 1),
    ('export-plugin', 'admin_getGroupDetails', 'admin', 'getGroupDetails', 'Ambil detail file dan modul dalam grup menu', 1),
    ('export-plugin', 'admin_getModuleDetails', 'admin', 'getModuleDetails', 'Ambil detail file dan tabel modul', 1),
    ('export-plugin', 'admin_getTables', 'admin', 'getTables', 'Ambil daftar tabel database', 1),
    ('export-plugin', 'admin_buildPackage', 'admin', 'buildPackage', 'Generate paket plugin ZIP', 1),
    ('export-plugin', 'admin_download', 'admin', 'download', 'Download paket plugin ZIP', 1),
    ('plugin', 'admin_list', 'admin', 'list', 'Daftar plugin terpasang', 1),
    ('plugin', 'admin_upload', 'admin', 'upload', 'Upload file paket plugin', 1),
    ('plugin', 'admin_install', 'admin', 'install', 'Instalasi paket plugin', 1),
    ('plugin', 'admin_toggleStatus', 'admin', 'toggleStatus', 'Ubah status aktif plugin', 1),
    ('plugin', 'admin_uninstall', 'admin', 'uninstall', 'Uninstall dan hapus plugin', 1)
ON DUPLICATE KEY UPDATE 
    `option`=VALUES(`option`), 
    `action`=VALUES(`action`), 
    description=VALUES(description), 
    log=VALUES(log);

INSERT INTO group_has_modules (group_id, module_id)
SELECT 'admin', 'export-plugin'
WHERE NOT EXISTS (SELECT 1 FROM group_has_modules WHERE group_id='admin' AND module_id='export-plugin');

INSERT INTO group_has_modules (group_id, module_id)
SELECT 'admin', 'plugin'
WHERE NOT EXISTS (SELECT 1 FROM group_has_modules WHERE group_id='admin' AND module_id='plugin');

INSERT INTO group_has_actions (group_id, module_id, action_id)
SELECT 'admin', a.module_id, a.action_id
FROM actions a
WHERE a.module_id IN ('export-plugin', 'plugin')
  AND NOT EXISTS (
      SELECT 1 FROM group_has_actions gha
      WHERE gha.group_id='admin' AND gha.module_id=a.module_id AND gha.action_id=a.action_id
  );
