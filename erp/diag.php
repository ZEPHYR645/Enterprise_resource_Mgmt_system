<?php
/**
 * Self-contained hosting diagnostic.
 *
 * Deliberately includes nothing from the application: if the app is throwing a
 * blank HTTP 500 because of a syntax version problem, a missing include or a
 * missing extension, this page still loads and says which one it is.
 *
 * Open /diag.php in a browser, read the FAILED lines, delete the file when the
 * site works.
 */

if (isset($_GET['errors'])) {
    @ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

$rows = array();
function diag_row(&$rows, $label, $ok, $detail)
{
    $rows[] = array('label' => $label, 'ok' => $ok, 'detail' => $detail);
}

$phpOk = version_compare(PHP_VERSION, '8.0', '>=');
diag_row($rows, 'PHP version', $phpOk, PHP_VERSION . ($phpOk ? '' : ' — the app needs 8.0 or newer; set the PHP version in your hosting control panel'));
diag_row($rows, 'pdo_mysql extension', extension_loaded('pdo_mysql'), extension_loaded('pdo_mysql') ? 'loaded' : 'missing — enable the MySQL PDO driver');
diag_row($rows, 'PDO class', class_exists('PDO'), class_exists('PDO') ? 'available' : 'missing');
diag_row($rows, 'mbstring extension', extension_loaded('mbstring'), extension_loaded('mbstring') ? 'loaded' : 'missing (optional, recommended)');
diag_row($rows, 'openssl extension', extension_loaded('openssl'), extension_loaded('openssl') ? 'loaded' : 'missing (needed by password hashing on some builds)');

// Sessions: a non-writable save path breaks sign-in.
$sessionPath = session_save_path();
if ($sessionPath === '' || strpos($sessionPath, ';') !== false) {
    $parts = explode(';', $sessionPath);
    $sessionPath = end($parts);
}
$sessionPath = $sessionPath !== '' ? $sessionPath : sys_get_temp_dir();
$writable = is_dir($sessionPath) && is_writable($sessionPath);
diag_row($rows, 'Session storage', $writable, $sessionPath . ($writable ? ' (writable)' : ' (not writable — sign-in will fail)'));

// Application files.
$root = dirname(__FILE__);
$required = array('config.php', 'lib/db.php', 'lib/helpers.php', 'lib/auth.php', 'lib/layout.php', 'schema.sql', 'install.php', 'login.php', 'assets/css/app.css');
$missing = array();
foreach ($required as $f) {
    if (!is_file($root . DIRECTORY_SEPARATOR . $f)) {
        $missing[] = $f;
    }
}
diag_row($rows, 'Application files', count($missing) === 0, count($missing) === 0 ? 'all present' : 'missing: ' . implode(', ', $missing));
diag_row($rows, 'config.local.php', true, is_file($root . '/config.local.php') ? 'present (database overrides loaded)' : 'absent — XAMPP defaults in use; on shared hosting this file is what points the app at your real database');

// Database: read the overrides the same way config.php does, but never include
// config.php itself (it may be the thing that is failing).
define('DIAG_DEFAULT_HOST', '127.0.0.1');
define('DIAG_DEFAULT_PORT', '3306');
define('DIAG_DEFAULT_NAME', 'erp_db');
define('DIAG_DEFAULT_USER', 'root');
define('DIAG_DEFAULT_PASS', '');
$host = DIAG_DEFAULT_HOST;
$port = DIAG_DEFAULT_PORT;
$name = DIAG_DEFAULT_NAME;
$user = DIAG_DEFAULT_USER;
$pass = DIAG_DEFAULT_PASS;
$localFile = $root . '/config.local.php';
if (is_file($localFile)) {
    // Only define() statements are expected here; extract them textually so a
    // broken config cannot take this page down with it.
    $src = file_get_contents($localFile);
    foreach (array('DB_HOST' => 'host', 'DB_PORT' => 'port', 'DB_NAME' => 'name', 'DB_USER' => 'user', 'DB_PASS' => 'pass') as $const => $var) {
        if (preg_match("/define\\(\\s*'" . $const . "'\\s*,\\s*'([^']*)'\\s*\\)/", $src, $m)) {
            $$var = $m[1];
        }
    }
}
$env = getenv('DB_NAME');
if ($env !== false && $env !== '') {
    $name = $env;
}

$dbOk = false;
$dbDetail = '';
if (!class_exists('PDO')) {
    $dbDetail = 'PDO is not available on this PHP build';
} else {
    try {
        $dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $name . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $user, $pass, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5));
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $dbOk = true;
        $dbDetail = 'connected to "' . $name . '" — ' . count($tables) . ' table(s)';
        if (count($tables) === 0) {
            $dbDetail .= '. Empty database: open install.php to create the schema.';
        }
    } catch (Exception $e) {
        $dbDetail = $e->getMessage();
        $code = (string) $e->getCode();
        if ($code === '1044') {
            $dbDetail .= ' — the user cannot use that database. Shared hosting prefixes the database name with your account id (e.g. if0_42335533_erp_db).';
        } elseif ($code === '1045') {
            $dbDetail .= ' — wrong database username or password.';
        } elseif ($code === '1049') {
            $dbDetail .= ' — database does not exist; create it in the control panel.';
        } elseif ($code === '2002' || $code === '2005') {
            $dbDetail .= ' — host/port not reachable. On shared hosting the database host is not 127.0.0.1; copy the host from the control panel.';
        }
    }
}
diag_row($rows, 'Database', $dbOk, $dbDetail);

$fails = 0;
foreach ($rows as $r) {
    if (!$r['ok']) {
        $fails++;
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Diagnostics</title>
<style>
body { margin:0; background:#F9F9F9; color:#222; font:16px/1.6 "Helvetica Neue",Helvetica,Arial,sans-serif; }
main { max-width:820px; margin:0 auto; padding:48px 24px 64px; }
.kick { font-family:Consolas,monospace; font-size:.72rem; letter-spacing:.18em; color:#808080; }
h1 { font-size:1.4rem; margin:6px 0 4px; }
p.sub { color:#808080; margin:0 0 22px; font-size:.9rem; }
table { width:100%; border-collapse:collapse; background:#FCFCFC; border:1px solid #D9D9D9; border-radius:8px; }
td { padding:11px 14px; border-bottom:1px solid #ECECEC; vertical-align:top; font-size:.9rem; }
td.label { font-weight:600; width:210px; }
td.state { width:76px; font-family:Consolas,monospace; font-size:.78rem; font-weight:700; }
.ok { color:#4E8C6A; } .bad { color:#C0564F; }
code { font-family:Consolas,monospace; font-size:.85rem; }
.box { margin-top:22px; padding:14px 16px; border:1px solid #D9D9D9; border-radius:8px; background:#FCFCFC; font-size:.88rem; }
a { color:#2F6FB8; }
</style>
</head>
<body>
<main>
  <div class="kick">NEON COSMO · HOSTING DIAGNOSTIC</div>
  <h1><?php echo $fails === 0 ? 'Everything the app needs is available' : $fails . ' check(s) failed'; ?></h1>
  <p class="sub"><?php echo htmlspecialchars($_SERVER['HTTP_HOST'], ENT_QUOTES, 'UTF-8'); ?> · <?php echo htmlspecialchars($root, ENT_QUOTES, 'UTF-8'); ?></p>

  <table>
    <?php foreach ($rows as $r): ?>
    <tr>
      <td class="label"><?php echo htmlspecialchars($r['label'], ENT_QUOTES, 'UTF-8'); ?></td>
      <td class="state <?php echo $r['ok'] ? 'ok' : 'bad'; ?>"><?php echo $r['ok'] ? 'OK' : 'FAILED'; ?></td>
      <td><?php echo htmlspecialchars($r['detail'], ENT_QUOTES, 'UTF-8'); ?></td>
    </tr>
    <?php endforeach; ?>
  </table>

  <div class="box">
    <p style="margin:0 0 8px"><strong>Database settings in use</strong></p>
    <p style="margin:0;font-family:Consolas,monospace;font-size:.82rem">
      host <?php echo htmlspecialchars($host, ENT_QUOTES, 'UTF-8'); ?>:<?php echo htmlspecialchars($port, ENT_QUOTES, 'UTF-8'); ?> ·
      database <?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?> ·
      user <?php echo htmlspecialchars($user, ENT_QUOTES, 'UTF-8'); ?> ·
      password <?php echo $pass === '' ? '(empty)' : '(set)'; ?>
    </p>
  </div>

  <div class="box">
    <p style="margin:0 0 8px"><strong>Next steps</strong></p>
    <ul style="margin:0;padding-left:18px">
      <li>PHP below 8.0: change it in the hosting control panel (InfinityFree: PHP Configuration), then reload this page.</li>
      <li>Database FAILED: put the exact control-panel values in <code>config.local.php</code> (copy <code>config.local.example.php</code>). The database name includes your account prefix, and the host is <code>sql###.infinityfree.com</code>, not <code>127.0.0.1</code>.</li>
      <li>Everything OK but the site still 500s: add <code>?errors=1</code> to this URL, then open <a href="install.php">install.php</a> — errors are printed there.</li>
      <li>Delete this file once the app works. It does not print your password.</li>
    </ul>
  </div>
</main>
</body>
</html>
