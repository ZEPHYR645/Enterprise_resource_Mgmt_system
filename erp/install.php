<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/db_error.php';
require_once __DIR__ . '/lib/helpers.php';

$done = false;
$error = '';
$log = [];
$preflight = [];

/**
 * Split schema.sql into statements, skipping comments and the statements a
 * shared host will refuse (CREATE DATABASE / USE). The database already exists
 * on hosting, so those must never run — 1044 is the host saying no.
 */
function schema_statements(string $sql): array
{
    $lines = [];
    foreach (preg_split("/\r?\n/", $sql) as $line) {
        $t = ltrim($line);
        if ($t === '' || strpos($t, '--') === 0 || strpos($t, '#') === 0) continue;
        if (preg_match('/^CREATE\s+DATABASE\b/i', $t)) continue;
        if (preg_match('/^USE\b/i', $t)) continue;
        $lines[] = $line;
    }
    $out = [];
    foreach (preg_split('/;\s*[\r\n]/', implode("\n", $lines)) as $stmt) {
        $stmt = trim($stmt);
        if ($stmt !== '') $out[] = $stmt;
    }
    return $out;
}

/** Connect, creating the database only when the server allows it (local XAMPP). */
function installer_pdo(): PDO
{
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    $base = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4';

    try {
        return new PDO($base . ';dbname=' . DB_NAME, DB_USER, DB_PASS, $opts);
    } catch (PDOException $e) {
        $msg = $e->getMessage();
        $unknownDb = strpos($msg, '1049') !== false || stripos($msg, 'Unknown database') !== false;

        if (!$unknownDb) {
            throw $e;
        }
        // Database missing. Try to create it — works on XAMPP, refused on hosting.
        try {
            $root = new PDO($base, DB_USER, DB_PASS, $opts);
            $root->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', DB_NAME) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        } catch (PDOException $create) {
            throw new PDOException(
                'Database "' . DB_NAME . '" does not exist and this user cannot create it: ' . $create->getMessage(),
                (int) $create->getCode()
            );
        }
        return new PDO($base . ';dbname=' . DB_NAME, DB_USER, DB_PASS, $opts);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['step'] ?? '') === 'install') {
    csrf_check();

    if (empty($_POST['accept_terms'])) {
        $error = 'You must accept the Terms of Service and Privacy Policy to install ' . APP_NAME . '.';
    } else {
        try {
            $pdo = installer_pdo();
            $statements = schema_statements(file_get_contents(__DIR__ . '/schema.sql'));
            foreach ($statements as $stmt) {
                $pdo->exec($stmt);
            }
            $log[] = count($statements) . ' schema statements applied.';

            // Real admin hash + recorded agreement to the terms (schema has a placeholder).
            $hash = password_hash($_POST['admin_pass'] ?? 'admin123', PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE users SET password_hash = ?, full_name = ?, email = ?, terms_accepted_at = NOW(), terms_version = ? WHERE username = "admin"')
                ->execute([$hash, $_POST['admin_name'] ?? 'System Administrator', $_POST['admin_email'] ?? null, TERMS_VERSION]);
            $log[] = 'Administrator account created — terms of service accepted.';

            if (!empty($_POST['demo'])) {
                require_once __DIR__ . '/seed_demo.php';
                $log[] = 'Demo data seeded.';
            }
            $done = true;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

// Preflight report shown before installing.
if (!$done) {
    $preflight[] = ['PHP ' . PHP_VERSION, version_compare(PHP_VERSION, '8.0', '>=')];
    $preflight[] = ['pdo_mysql extension', extension_loaded('pdo_mysql')];
    try {
        installer_pdo();
        $preflight[] = ['Database reachable (' . DB_NAME . ')', true];
    } catch (Throwable $e) {
        $preflight[] = ['Database reachable (' . DB_NAME . ')', false, $e->getMessage()];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Install — <?= APP_NAME ?></title>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/app.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-art">
    <div class="crumb"><span class="tick"></span>SHEET INSTALL · A-00</div>
    <h1>NEON COSMO</h1>
    <p class="tagline">Business suite for a Zambian workshop — inventory, sales, purchasing and
    double-entry accounting. This creates the tables in <span class="mono"><?= e(DB_NAME) ?></span>,
    the chart of accounts, and your administrator login.</p>
    <div class="dims">◄——— STACK: PHP 8 · MYSQL · APACHE ———►</div>
    <svg class="plan" width="320" height="140" viewBox="0 0 320 140" fill="none" stroke="currentColor" stroke-width="1">
      <rect x="1" y="1" width="318" height="138"/>
      <path d="M1 40h318M120 40v99M220 1v39" stroke-dasharray="4 3"/>
      <circle cx="60" cy="90" r="18"/><path d="M42 90h36M60 72v36"/>
      <rect x="150" y="60" width="40" height="60"/>
      <path d="M240 60h60v50h-60z"/>
    </svg>
  </div>
  <div class="login-form-side">
    <div class="login-form">
      <?php if ($done): ?>
        <h2>Installation complete</h2>
        <div class="alert alert-success">
          <ul style="margin:0;padding-left:18px">
            <?php foreach ($log as $l): ?><li><?= e($l) ?></li><?php endforeach; ?>
          </ul>
        </div>
        <p>Sign in with username <span class="mono">admin</span> and the password you set.</p>
        <a class="btn btn-primary" href="<?= BASE_URL ?>/login.php">Go to login</a>
      <?php else: ?>
        <div class="crumb"><span class="tick"></span>SETUP · PREFLIGHT</div>
        <h2 style="margin-bottom:14px">Install</h2>

        <div class="card" style="margin-bottom:18px">
          <div class="card-body mono" style="font-size:.8rem">
            <?php foreach ($preflight as [$label, $ok, $detail]): ?>
              <div style="display:flex;justify-content:space-between;gap:12px;margin-bottom:4px">
                <span><?= e($label) ?></span>
                <span style="color:<?= $ok ? 'var(--ok)' : 'var(--danger)' ?>"><?= $ok ? 'OK' : 'FAILED' ?></span>
              </div>
              <?php if (!empty($detail)): ?>
                <div style="color:var(--danger);margin-bottom:6px;word-break:break-word"><?= e($detail) ?></div>
              <?php endif; ?>
            <?php endforeach; ?>
            <div style="color:var(--muted);margin-top:6px">
              host <?= e(DB_HOST) ?>:<?= e(DB_PORT) ?> · database <?= e(DB_NAME) ?> · user <?= e(DB_USER) ?>
            </div>
          </div>
        </div>

        <?php if ($error): ?><div class="alert alert-error" style="word-break:break-word"><?= e($error) ?></div><?php endif; ?>

        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="step" value="install">
          <div class="field">
            <label for="admin_name">Admin full name</label>
            <input type="text" id="admin_name" name="admin_name" value="System Administrator">
          </div>
          <div class="field">
            <label for="admin_email">Admin email</label>
            <input type="email" id="admin_email" name="admin_email" value="admin@neoncosmo.co.zm">
          </div>
          <div class="field">
            <label for="admin_pass">Admin password <span class="req">*</span></label>
            <input type="password" id="admin_pass" name="admin_pass" value="admin123" required>
            <span class="err">Default is admin123 — change it after first sign-in.</span>
          </div>
          <div class="field" style="flex-direction:row;align-items:center;gap:8px;margin:14px 0">
            <input type="checkbox" name="demo" id="demo" value="1" checked style="width:auto">
            <label for="demo" style="font-weight:400">Load demo data (Zambian contacts, products, documents)</label>
          </div>
          <div class="field" style="flex-direction:row;align-items:flex-start;gap:8px;margin:14px 0">
            <input type="checkbox" name="accept_terms" id="accept_terms" value="1" required style="width:auto;margin-top:5px">
            <label for="accept_terms" style="font-weight:400">
              I have read and accept the
              <a href="<?= BASE_URL ?>/legal.php?doc=terms" target="_blank" rel="noopener">Terms of Service</a> and
              <a href="<?= BASE_URL ?>/legal.php?doc=privacy" target="_blank" rel="noopener">Privacy Policy</a>
              <span class="req">*</span>
            </label>
          </div>
          <button class="btn btn-primary" type="submit">Run installation</button>
        </form>
        <p style="margin-top:18px;color:var(--muted);font-size:.8rem">
          Drops and recreates all ERP tables in <?= e(DB_NAME) ?>. Existing data in those tables is lost.
          On shared hosting the database must already exist and its name must include your account prefix.
        </p>
      <?php endif; ?>
    </div>
  </div>
</div>
</body>
</html>
