<?php
/**
 * Human-readable database diagnostics. Turns raw PDO driver messages
 * ("SQLSTATE[42000] ... 1044 Access denied ...") into an actionable page,
 * because on shared hosting the cause is almost always a database name or
 * user that does not match the hosting account.
 */
function db_error_hint(Throwable $e): array
{
    $msg = $e->getMessage();
    $code = 0;
    if (preg_match('/\b(1\d{3}|2002|2005|2006)\b/', $msg, $m)) {
        $code = (int) $m[1];
    }

    $hints = [];
    switch ($code) {
        case 1044: // access denied to database
            $hints = [
                'The database user connected, but it is not allowed to use the database "' . DB_NAME . '".',
                'On shared hosting the database name includes your account prefix — e.g. if0_42335533_erp_db, not erp_db.',
                'Create the database in your hosting control panel, then set the exact name in config.local.php.',
                'The installer cannot create databases on shared hosting; error 1044 is the host refusing that.',
            ];
            break;
        case 1045: // access denied for user
            $hints = [
                'The username or password was rejected for user "' . DB_USER . '".',
                'On shared hosting the username is usually the account id (if0_42335533), not root.',
                'Set DB_USER / DB_PASS in config.local.php to the values from your hosting control panel.',
            ];
            break;
        case 1049: // unknown database
            $hints = [
                'The server is reachable, but database "' . DB_NAME . '" does not exist.',
                'Run install.php once, or create the database in your hosting control panel and use its exact name.',
            ];
            break;
        case 2002:
        case 2005:
            $hints = [
                'No MySQL server answered at ' . DB_HOST . ':' . DB_PORT . '.',
                'Locally: start MySQL from the XAMPP Control Panel.',
                'On hosting: DB_HOST must be the host given in your control panel (e.g. sql104.infinityfree.com), not 127.0.0.1.',
            ];
            break;
        case 2006:
            $hints = ['The connection was dropped by the server. Check DB_HOST/DB_PORT and whether remote MySQL is allowed.'];
            break;
    }

    if (!$hints) {
        $hints = ['Check DB_HOST, DB_PORT, DB_NAME, DB_USER and DB_PASS in config.php or config.local.php.'];
    }
    return $hints;
}

/** Full-page database failure notice with a retry link. */
function db_error_page(Throwable $e): void
{
    $hints = db_error_hint($e);
    if (!headers_sent()) {
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
    }
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Database unavailable — <?= htmlspecialchars(APP_NAME, ENT_QUOTES) ?></title>
<link rel="stylesheet" href="<?= htmlspecialchars(BASE_URL, ENT_QUOTES) ?>/assets/css/app.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-art">
    <div class="crumb"><span class="tick"></span>SHEET DB-00 · CONNECTION</div>
    <h1>Database unavailable</h1>
    <p class="tagline">The application could not open its database. Nothing was written.</p>
    <div class="dims">◄——— CHECK CONFIG.LOCAL.PHP ———►</div>
  </div>
  <div class="login-form-side">
    <div class="login-form">
      <div class="alert alert-error mono" style="word-break:break-word">
        <?= htmlspecialchars($e->getMessage(), ENT_QUOTES) ?>
      </div>
      <h3 style="margin:18px 0 8px">What to check</h3>
      <ul style="padding-left:18px;color:var(--ink)">
        <?php foreach ($hints as $h): ?><li style="margin-bottom:8px"><?= htmlspecialchars($h, ENT_QUOTES) ?></li><?php endforeach; ?>
      </ul>
      <div class="card" style="margin-top:18px">
        <div class="card-body mono" style="font-size:.8rem">
          host: <?= htmlspecialchars(DB_HOST, ENT_QUOTES) ?>:<?= htmlspecialchars(DB_PORT, ENT_QUOTES) ?><br>
          database: <?= htmlspecialchars(DB_NAME, ENT_QUOTES) ?><br>
          user: <?= htmlspecialchars(DB_USER, ENT_QUOTES) ?>
        </div>
      </div>
      <p style="margin-top:18px">
        <a class="btn btn-primary" href="<?= htmlspecialchars(BASE_URL, ENT_QUOTES) ?>/install.php">Open installer</a>
        <a class="btn btn-ghost" href="<?= htmlspecialchars(BASE_URL, ENT_QUOTES) ?>/login.php">Retry</a>
      </p>
      <p style="color:var(--muted);font-size:.8rem;margin-top:14px">
        Credentials live in config.local.php (copy config.local.example.php) or in the DB_* environment variables.
      </p>
    </div>
  </div>
</div>
</body>
</html>
<?php
}
