<?php
/**
 * CLI Runner to import a plugin or bundle ZIP into basefw-og using Plugin module logic
 * Usage: php tools/import_bundle.php <path-to-zip> [--overwrite]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Forbidden\n";
    exit(1);
}

$zipPath = isset($argv[1]) ? trim($argv[1]) : '';
if ($zipPath === '' || !file_exists($zipPath)) {
    echo "Error: File ZIP tidak ditemukan: $zipPath\n";
    echo "Usage: php tools/import_bundle.php <path-to-zip> [--overwrite]\n";
    exit(1);
}

$overwrite = in_array('--overwrite', $argv, true) || in_array('-f', $argv, true);

require_once dirname(__DIR__) . '/lib/server/config.php';
require_once dirname(__DIR__) . '/lib/server/class.os.php';
require_once dirname(__DIR__) . '/lib/server/class.database.php';
require_once dirname(__DIR__) . '/modules/Plugin/Plugin.php';

// Prepare mock $_FILES and $_POST
$_FILES = [
    'plugin_zip' => [
        'name' => basename($zipPath),
        'type' => 'application/zip',
        'tmp_name' => realpath($zipPath),
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($zipPath)
    ]
];

$_POST = [
    'overwrite' => $overwrite ? '1' : '0'
];

echo "Importing plugin bundle from: " . $zipPath . " ...\n";
// Pass true ($apiCall = true) so Database::__construct does not require web session
$plugin = new Plugin(true);
$plugin->admin_install();
