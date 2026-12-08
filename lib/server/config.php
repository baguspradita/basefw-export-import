<?php
// Base framework configuration.
if (!defined('APP_INDEX')) define('APP_INDEX', 'main.php');

require_once dirname(__DIR__) . '/Security.php';
Security::sendHeaders();

$locals = array($_SERVER['HTTP_HOST'] ?? '', $_SERVER['SERVER_NAME'] ?? '', $_SERVER['SERVER_ADDR'] ?? '', $_SERVER['REMOTE_ADDR'] ?? '');
if (php_sapi_name() === 'cli' || in_array('localhost', $locals) || in_array('127.0.0.1', $locals) || in_array('::1', $locals)) {
    if (file_exists(__DIR__ . '/config.localhost.php')) {
        require_once(__DIR__ . '/config.localhost.php');
    } elseif (file_exists(__DIR__ . '/config.localhost.example.php')) {
        @copy(__DIR__ . '/config.localhost.example.php', __DIR__ . '/config.localhost.php');
        if (file_exists(__DIR__ . '/config.localhost.php')) {
            require_once(__DIR__ . '/config.localhost.php');
        } else {
            require_once(__DIR__ . '/config.localhost.example.php');
        }
    } else {
        require_once(__DIR__ . '/config.online.php');
    }
} else {
    require_once(__DIR__ . '/config.online.php');
}

if (!defined('APP_NAME')) define('APP_NAME', 'basefw');
if (!defined('APP_REGION')) define('APP_REGION', 'Base Framework');
if (!defined('APP_REGION_SHORT')) define('APP_REGION_SHORT', 'base');
if (!defined('APP_TITLE')) define('APP_TITLE', '<strong style="color: #42757a">BASEFW</strong><br><span style="font-size: 18px;">Base Framework</span>');

if (!defined('PATH_TEMPLATE')) define('PATH_TEMPLATE', 'template/sneat-1.0.0/');
if (!defined('PUBLIC_TEMPLATE')) define('PUBLIC_TEMPLATE', 'template/public/');

if (!defined('EXP_NAME')) define('EXP_NAME', APP_TITLE);
if (!defined('EXP_CREATOR')) define('EXP_CREATOR', EXP_NAME);
if (!defined('EXP_LAST_MOODIFIED_BY')) define('EXP_LAST_MOODIFIED_BY', EXP_NAME);
if (!defined('EXP_TITLE')) define('EXP_TITLE', EXP_NAME);
if (!defined('EXP_SUBJECT')) define('EXP_SUBJECT', EXP_NAME);
if (!defined('EXP_DESCRIPTION')) define('EXP_DESCRIPTION', EXP_NAME);
if (!defined('EXP_KEYWORDS')) define('EXP_KEYWORDS', EXP_NAME);
if (!defined('EXP_CATEGORY')) define('EXP_CATEGORY', EXP_NAME);

$app_id = sprintf('%s-%s', APP_NAME, APP_REGION_SHORT);
if (!defined('COOKIE_KEY')) define('COOKIE_KEY', "$app_id-key");
if (!defined('COOKIE_UID')) define('COOKIE_UID', "$app_id-uid");
if (!defined('COOKIE_UNIT')) define('COOKIE_UNIT', "$app_id-unit");

if (!defined('SESSION_TIMEOUT')) define('SESSION_TIMEOUT', '1:30');
