-- Migration: 2026_11_04_01_register_plugin_inspect_action.sql
-- Description: Register admin_inspect action for plugin module and grant permission to admin group

INSERT INTO actions (module_id, action_id, `option`, `action`, description, log)
VALUES ('plugin', 'admin_inspect', 'admin', 'inspect', 'Inspeksi pratinjau paket plugin ZIP', 1)
ON DUPLICATE KEY UPDATE
    `option` = VALUES(`option`),
    `action` = VALUES(`action`),
    description = VALUES(description),
    log = VALUES(log);

INSERT INTO group_has_actions (group_id, module_id, action_id)
SELECT 'admin', 'plugin', 'admin_inspect'
WHERE NOT EXISTS (
    SELECT 1
    FROM group_has_actions
    WHERE group_id = 'admin'
      AND module_id = 'plugin'
      AND action_id = 'admin_inspect'
);