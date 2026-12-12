<?php
require_once __DIR__ . '/lib/forms.php';
require_role([]);

require_login();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'save') {
        $d = [
            'company_name' => trim($_POST['company_name'] ?? '') ?: 'My Company',
            'address' => trim($_POST['address'] ?? '') ?: null,
            'city' => trim($_POST['city'] ?? '') ?: null,
            'country' => trim($_POST['country'] ?? '') ?: null,
            'phone' => trim($_POST['phone'] ?? '') ?: null,
            'email' => trim($_POST['email'] ?? '') ?: null,
            'tax_number' => trim($_POST['tax_number'] ?? '') ?: null,
            'currency' => strtoupper(trim($_POST['currency'] ?? 'ZMW')),
            'currency_symbol' => trim($_POST['currency_symbol'] ?? 'K') ?: 'K',
            'tax_rate' => max(0, min(100, (float) ($_POST['tax_rate'] ?? 0))),
            'invoice_prefix' => trim($_POST['invoice_prefix'] ?? 'INV-') ?: 'INV-',
            'quote_prefix' => trim($_POST['quote_prefix'] ?? 'QT-') ?: 'QT-',
            'po_prefix' => trim($_POST['po_prefix'] ?? 'PO-') ?: 'PO-',
            'bill_prefix' => trim($_POST['bill_prefix'] ?? 'BILL-') ?: 'BILL-',
            'receipt_prefix' => trim($_POST['receipt_prefix'] ?? 'GRN-') ?: 'GRN-',
            'adj_prefix' => trim($_POST['adj_prefix'] ?? 'ADJ-') ?: 'ADJ-',
        ];
        if (strlen($d['currency']) !== 3) $errors[] = 'Currency must be a 3-letter code (e.g. ZMW, USD).';
        if (!$errors) {
            qx('UPDATE settings SET company_name=?, address=?, city=?, country=?, phone=?, email=?, tax_number=?, currency=?, currency_symbol=?, tax_rate=?, invoice_prefix=?, quote_prefix=?, po_prefix=?, bill_prefix=?, receipt_prefix=?, adj_prefix=? WHERE id=1',
                [$d['company_name'], $d['address'], $d['city'], $d['country'], $d['phone'], $d['email'], $d['tax_number'], $d['currency'], $d['currency_symbol'], $d['tax_rate'], $d['invoice_prefix'], $d['quote_prefix'], $d['po_prefix'], $d['bill_prefix'], $d['receipt_prefix'], $d['adj_prefix']]);
            audit('settings.update', 'company settings saved');
            flash('success', 'Settings saved.');
            redirect(BASE_URL . '/settings.php');
        }
    }
}

$s = settings();

page_header('Settings', 'settings',
    '<a class="btn btn-ghost" href="' . BASE_URL . '/users.php">Users</a>',
    'Company identity, currency, tax and document numbering');
?>
<?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
<form method="post" action="<?= BASE_URL ?>/settings.php">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">

  <div class="card">
    <div class="card-head"><h3>Company</h3></div>
    <div class="card-body">
      <div class="form-grid">
        <div class="field">
          <label for="company_name">Company name <span class="req">*</span></label>
          <input type="text" id="company_name" name="company_name" value="<?= e($s['company_name']) ?>" required>
        </div>
        <div class="field">
          <label for="email">Email</label>
          <input type="email" id="email" name="email" value="<?= e($s['email'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="phone">Phone</label>
          <input type="tel" id="phone" name="phone" value="<?= e($s['phone'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="tax_number">TPIN / VAT number (ZRA)</label>
          <input type="text" id="tax_number" name="tax_number" class="mono" value="<?= e($s['tax_number'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="address">Address</label>
          <input type="text" id="address" name="address" value="<?= e($s['address'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="city">City</label>
          <input type="text" id="city" name="city" value="<?= e($s['city'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="country">Country</label>
          <input type="text" id="country" name="country" value="<?= e($s['country'] ?? '') ?>">
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-head"><h3>Money &amp; tax</h3></div>
    <div class="card-body">
      <div class="form-grid">
        <div class="field">
          <label for="currency">Currency code</label>
          <input type="text" id="currency" name="currency" class="mono" maxlength="3" value="<?= e($s['currency']) ?>">
        </div>
        <div class="field">
          <label for="currency_symbol">Symbol</label>
          <input type="text" id="currency_symbol" name="currency_symbol" class="mono" maxlength="4" value="<?= e($s['currency_symbol']) ?>">
        </div>
        <div class="field">
          <label for="tax_rate">Default VAT rate %</label>
          <input type="number" step="0.01" min="0" max="100" id="tax_rate" name="tax_rate" class="mono" value="<?= e($s['tax_rate']) ?>">
          <span class="err" style="color:var(--muted)">Zambia standard rate is 16%. Applies to new document lines.</span>
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-head"><h3>Document numbering</h3><span class="label-tag">prefix + year + sequence</span></div>
    <div class="card-body">
      <div class="form-grid">
        <?php foreach (['invoice_prefix' => 'Invoice', 'quote_prefix' => 'Quote', 'po_prefix' => 'Purchase order', 'bill_prefix' => 'Bill', 'receipt_prefix' => 'Goods receipt', 'adj_prefix' => 'Adjustment'] as $col => $label): ?>
        <div class="field">
          <label for="<?= $col ?>"><?= e($label) ?> prefix</label>
          <input type="text" id="<?= $col ?>" name="<?= $col ?>" class="mono" value="<?= e($s[$col]) ?>">
          <span class="err" style="color:var(--muted)">Example: <?= e($s[$col]) ?><?= date('Y') ?>-0001</span>
        </div>
        <?php endforeach; ?>
      </div>
      <p style="color:var(--muted);font-size:.8rem;margin-top:14px">
        Prefixes apply to new documents only. Existing document numbers are never rewritten.
      </p>
    </div>
  </div>

  <div class="form-row-actions">
    <button class="btn btn-primary" type="submit">Save settings</button>
  </div>
</form>
<?php page_footer(); ?>
