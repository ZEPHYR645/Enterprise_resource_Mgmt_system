<?php
// NEON COSMO ERP — configuration
//
// Database credentials are read in this order:
//   1. environment variables (DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS)
//   2. config.local.php in this folder (copy config.local.example.php) — for
//      shared hosting such as InfinityFree, where the database is named
//      <account>_<db>, e.g. if0_42335533_erp_db
//   3. XAMPP defaults below
//
// NOTE: shared hosts usually give you the database already created. You cannot
// CREATE DATABASE there, so DB_NAME must be exactly the name shown in the
// hosting control panel (including the account prefix).

$__local = __DIR__ . '/config.local.php';
if (is_file($__local)) {
    require_once $__local;
}

if (!defined('DB_HOST')) define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
if (!defined('DB_PORT')) define('DB_PORT', getenv('DB_PORT') ?: '3306');
if (!defined('DB_NAME')) define('DB_NAME', getenv('DB_NAME') ?: 'erp_db');
if (!defined('DB_USER')) define('DB_USER', getenv('DB_USER') ?: 'root');
if (!defined('DB_PASS')) define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

define('APP_NAME', 'NEON COSMO');
define('APP_LEGAL_NAME', 'Neon Cosmo Holdings Limited');
define('APP_ROOT', __DIR__);

// Terms of Service / Privacy Policy version — bump when the text changes and
// every user will be asked to accept the new version once.
define('TERMS_VERSION', '1.0');

// Base URL of this app, e.g. http://localhost/erp
if (!defined('BASE_URL')) {
    define('BASE_URL', rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/'));
}

date_default_timezone_set('Africa/Lusaka');

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('log_errors', '1');

// Shared hosts hide PHP errors and answer with a blank HTTP 500. Render the
// real message instead (see lib/fatal.php).
require_once __DIR__ . '/lib/fatal.php';
nc_install_error_handlers();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
