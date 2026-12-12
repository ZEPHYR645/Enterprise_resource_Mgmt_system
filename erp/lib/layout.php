<?php
require_once __DIR__ . '/auth.php';

/**
 * Page shell: header with sidebar nav, then footer.
 * $title  — page heading
 * $active — nav key for highlighting
 * $actions — optional HTML for the page-actions area
 */
function page_header(string $title, string $active, string $actions = '', string $subtitle = ''): void {
    $u = require_login();

    // Terms of Service / Privacy Policy gate: nobody reaches business records
    // without accepting the current version.
    if (empty($u['terms_accepted_at']) || ($u['terms_version'] ?? '') !== TERMS_VERSION) {
        redirect(BASE_URL . '/legal.php?accept=1');
    }

    $flashes = flashes();
    $nav = [
        'dashboard'      => ['Dashboard', 'dashboard.php',      'M3 3h8v8H3zM13 3h8v5h-8zM13 10h8v11h-8zM3 13h8v8H3z'],
        'contacts'       => ['Contacts', 'contacts.php',       'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 7a4 4 0 1 0 0 8 4 4 0 0 0 0-8M22 21v-2a4 4 0 0 0-3-3.87'],
        'products'       => ['Products', 'products.php',       'M21 16V8l-9-5-9 5v8l9 5 9-5M3.3 7.3 12 12l8.7-4.7M12 22V12'],
        'categories'     => ['Categories', 'categories.php',   'M4 6h16M4 12h10M4 18h7'],
        'inventory'      => ['Inventory', 'inventory.php',     'M20 7 12 3 4 7v10l8 4 8-4V7M4 7l8 4 8-4M12 11v10'],
        'adjustments'    => ['Adjustments', 'adjustments.php', 'M12 20V4M4 12h16M7 9l-3 3 3 3M17 9l3 3-3 3'],
        'quotes'         => ['Quotes', 'quotes.php',           'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h5'],
        'invoices'       => ['Invoices', 'invoices.php',       'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M9 15l2 2 4-4'],
        'purchase_orders'=> ['Purchasing', 'purchase_orders.php', 'M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4H6M3 6h18M16 10a4 4 0 0 1-8 0'],
        'bills'          => ['Bills', 'bills.php',             'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 12h8M8 16h8'],
        'payments'       => ['Payments', 'payments.php',       'M2 8h20v12H2zM2 8l2-4h16l2 4M12 12v4M9 14h6'],
        'journal'        => ['Journal', 'journal.php',         'M12 7v10M5 7h14M5 7v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7M9 21h6'],
        'ledger'         => ['Ledger', 'ledger.php',           'M4 19.5A2.5 2.5 0 0 1 6.5 17H20M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z'],
        'reports'        => ['Reports', 'reports.php',         'M3 3v18h18M7 15l4-6 4 3 5-8'],
        'users'          => ['Users', 'users.php',             'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M9 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75'],
        'settings'       => ['Settings', 'settings.php',       'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h.01a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51h.01a1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v.01a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z'],
    ];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — <?= APP_NAME ?></title>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/app.css">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'><rect width='24' height='24' fill='%23F9F9F9'/><path d='M3 3h18v18H3z' fill='none' stroke='%234A90E2' stroke-width='2'/><path d='M3 12h18M12 3v18' stroke='%234A90E2' stroke-width='1' stroke-dasharray='3 2'/></svg>">
</head>
<body>
<div class="app">
  <aside class="sidebar">
    <div class="brand">
      <svg class="brand-mark" viewBox="0 0 24 24" width="26" height="26" aria-hidden="true">
        <rect x="2" y="2" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.5"/>
        <path d="M2 12h20M12 2v20" stroke="currentColor" stroke-width="1" stroke-dasharray="3 2"/>
        <circle cx="12" cy="12" r="3.5" fill="none" stroke="currentColor" stroke-width="1.5"/>
      </svg>
      <div>
        <div class="brand-name">NEON COSMO</div>
        <div class="brand-sub">BUSINESS SUITE · REV A</div>
      </div>
    </div>
    <nav class="nav">
      <?php foreach ($nav as $key => [$label, $href, $icon]): ?>
        <?php if (!can($key)) continue; ?>
        <a class="nav-item<?= $active === $key ? ' active' : '' ?>" href="<?= BASE_URL ?>/<?= $href ?>">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="<?= $icon ?>"/></svg>
          <span><?= e($label) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">
      <div class="who">
        <div class="who-name"><?= e($u['full_name']) ?></div>
        <div class="who-role"><?= e(strtoupper($u['role'])) ?></div>
      </div>
      <a class="nav-item logout" href="<?= BASE_URL ?>/logout.php">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
        <span>Sign out</span>
      </a>
    </div>
  </aside>
  <main class="main">
    <header class="page-head">
      <div>
        <div class="crumb"><span class="tick"></span>SHEET <?= strtoupper(e($active)) ?> · A-01</div>
        <h1><?= e($title) ?></h1>
        <?php if ($subtitle): ?><p class="page-sub"><?= e($subtitle) ?></p><?php endif; ?>
      </div>
      <div class="page-actions"><?= $actions ?></div>
    </header>
    <?php foreach ($flashes as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
    <?php endforeach; ?>
    <div class="content">
<?php }

function page_footer(): void {
    ?>
    </div>
    <footer class="page-foot">
      <span><?= APP_NAME ?> · Lusaka, Zambia · MySQL/<?= DB_NAME ?></span>
      <span>
        <a href="<?= BASE_URL ?>/legal.php?doc=terms">Terms of Service</a> ·
        <a href="<?= BASE_URL ?>/legal.php?doc=privacy">Privacy Policy</a> ·
        <span class="mono"><?= date('Y-m-d H:i') ?></span>
      </span>
    </footer>
  </main>
</div>
<script src="<?= BASE_URL ?>/assets/js/app.js"></script>
</body>
</html>
<?php }
