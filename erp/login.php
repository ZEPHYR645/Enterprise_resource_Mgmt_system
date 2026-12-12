<?php
require_once __DIR__ . '/lib/auth.php';

// Already signed in? Straight to dashboard.
if (current_user()) redirect(BASE_URL . '/dashboard.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (login(trim($_POST['username'] ?? ''), $_POST['password'] ?? '')) {
        redirect(BASE_URL . '/dashboard.php');
    }
    $error = 'Invalid username or password.';
    usleep(300000); // blunt brute-force slowing
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in — <?= APP_NAME ?></title>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/app.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-art">
    <div class="crumb"><span class="tick"></span>SHEET LOGIN · A-00</div>
    <h1>NEON COSMO</h1>
    <p class="tagline">Inventory, sales, purchasing and double-entry accounting for a Lusaka workshop —
    amounts in Zambian Kwacha, VAT at 16%.</p>
    <div class="dims">◄——— ZMW · ZRA VAT 16% · AFRICA/LUSAKA ———►</div>
    <svg class="plan" width="340" height="150" viewBox="0 0 340 150" fill="none" stroke="currentColor" stroke-width="1">
      <rect x="1" y="1" width="338" height="148"/>
      <path d="M1 45h338M130 45v105M240 1v44" stroke-dasharray="4 3"/>
      <circle cx="65" cy="98" r="20"/><path d="M45 98h40M65 78v40"/>
      <rect x="160" y="68" width="46" height="64"/>
      <path d="M258 68h64v56h-64zM258 96h64"/>
    </svg>
  </div>
  <div class="login-form-side">
    <form class="login-form" method="post">
      <?= csrf_field() ?>
      <div class="crumb"><span class="tick"></span>AUTHENTICATION</div>
      <h2 style="margin-bottom:18px">Sign in</h2>
      <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
      <div class="field">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" autofocus autocomplete="username" required>
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" autocomplete="current-password" required>
      </div>
      <button class="btn btn-primary" type="submit" style="width:100%;justify-content:center;margin-top:8px">Sign in</button>
      <p style="color:var(--muted);font-size:.8rem;margin-top:16px">
        First run? Open <a href="<?= BASE_URL ?>/install.php">install.php</a> to set up the database.
      </p>
      <p style="color:var(--muted);font-size:.8rem;margin-top:10px">
        By signing in you agree to the
        <a href="<?= BASE_URL ?>/legal.php?doc=terms">Terms of Service</a> and
        <a href="<?= BASE_URL ?>/legal.php?doc=privacy">Privacy Policy</a>.
      </p>
    </form>
  </div>
</div>
</body>
</html>
