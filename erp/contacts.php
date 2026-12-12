<?php
require_once __DIR__ . '/lib/posting.php';
require_role([]);

$u = require_login();
$mode = $_GET['action'] ?? 'list';
$id = (int) ($_GET['id'] ?? 0);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $mode = $_POST['action'] ?? $mode;
    $id = (int) ($_POST['id'] ?? $id);
}

// ---------------------------------------------------------------- save ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($mode, ['save', 'save_new'], true)) {
    $d = [
        'type' => in_array($_POST['type'] ?? '', ['customer', 'supplier', 'both'], true) ? $_POST['type'] : 'customer',
        'name' => trim($_POST['name'] ?? ''),
        'company' => trim($_POST['company'] ?? '') ?: null,
        'email' => trim($_POST['email'] ?? '') ?: null,
        'phone' => trim($_POST['phone'] ?? '') ?: null,
        'address' => trim($_POST['address'] ?? '') ?: null,
        'city' => trim($_POST['city'] ?? '') ?: null,
        'country' => trim($_POST['country'] ?? '') ?: null,
        'tax_number' => trim($_POST['tax_number'] ?? '') ?: null,
        'payment_terms_days' => (int) ($_POST['payment_terms_days'] ?? 30),
        'notes' => trim($_POST['notes'] ?? '') ?: null,
        'active' => isset($_POST['active']) ? 1 : 0,
    ];
    if ($d['name'] === '') $errors['name'] = 'Name is required.';
    if ($d['email'] && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Invalid email address.';

    if (!$errors) {
        if ($id) {
            qx('UPDATE contacts SET type=?, name=?, company=?, email=?, phone=?, address=?, city=?, country=?, tax_number=?, payment_terms_days=?, notes=?, active=? WHERE id=?',
                [$d['type'], $d['name'], $d['company'], $d['email'], $d['phone'], $d['address'], $d['city'], $d['country'], $d['tax_number'], $d['payment_terms_days'], $d['notes'], $d['active'], $id]);
            audit('contact.update', $d['name']);
            flash('success', 'Contact updated.');
        } else {
            $id = qi('INSERT INTO contacts (type, name, company, email, phone, address, city, country, tax_number, payment_terms_days, notes, active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                [$d['type'], $d['name'], $d['company'], $d['email'], $d['phone'], $d['address'], $d['city'], $d['country'], $d['tax_number'], $d['payment_terms_days'], $d['notes'], $d['active']]);
            audit('contact.create', $d['name']);
            flash('success', 'Contact created.');
        }
        if ($mode === 'save_new') redirect(BASE_URL . '/contacts.php?action=new');
        redirect(BASE_URL . '/contact_view.php?id=' . $id);
    }
    $mode = $id ? 'edit' : 'new';
}

// ---------------------------------------------------------------- delete --
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mode === 'delete') {
    $name = qv('SELECT name FROM contacts WHERE id = ?', [$id]);
    $used = (int) (qv('SELECT (SELECT COUNT(*) FROM invoices WHERE contact_id=?) + (SELECT COUNT(*) FROM bills WHERE contact_id=?) + (SELECT COUNT(*) FROM quotes WHERE contact_id=?) + (SELECT COUNT(*) FROM purchase_orders WHERE contact_id=?)', [$id, $id, $id, $id]) ?? 0);
    if ($used > 0) {
        qx('UPDATE contacts SET active = 0 WHERE id = ?', [$id]);
        flash('success', 'Contact has documents on file — deactivated instead of deleted.');
    } else {
        qx('DELETE FROM contacts WHERE id = ?', [$id]);
        audit('contact.delete', (string) $name);
        flash('success', 'Contact deleted.');
    }
    redirect(BASE_URL . '/contacts.php');
}

// ---------------------------------------------------------------- list ----
if ($mode === 'list' || $mode === 'delete') {
    $type = $_GET['type'] ?? '';
    $q = trim($_GET['q'] ?? '');
    $where = []; $params = [];
    if (in_array($type, ['customer', 'supplier', 'both'], true)) { $where[] = 'type IN (?, "both")'; $params[] = $type; }
    if ($q !== '') { $where[] = '(name LIKE ? OR company LIKE ? OR email LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); }
    $sql = 'SELECT c.*, (SELECT COUNT(*) FROM invoices WHERE contact_id = c.id AND status <> "void") inv_count,
            (SELECT COALESCE(SUM(total - amount_paid),0) FROM invoices WHERE contact_id = c.id AND status IN ("sent","partial")) balance
            FROM contacts c' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY c.name';
    $rows = qa($sql, $params);

    page_header('Contacts', 'contacts',
        '<a class="btn btn-primary" href="' . BASE_URL . '/contacts.php?action=new">+ New contact</a>',
        'Customers and suppliers on file');
    ?>
    <div class="card">
      <div class="card-body">
        <form class="filters" method="get">
          <div class="field">
            <label for="type">Type</label>
            <select id="type" name="type">
              <option value="">All types</option>
              <option value="customer" <?= $type === 'customer' ? 'selected' : '' ?>>Customers</option>
              <option value="supplier" <?= $type === 'supplier' ? 'selected' : '' ?>>Suppliers</option>
            </select>
          </div>
          <div class="field" style="flex:1;min-width:220px">
            <label for="q">Search</label>
            <input type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="Name, company or email…">
          </div>
          <button class="btn btn-ghost" type="submit">Filter</button>
        </form>
        <div class="table-wrap">
          <table class="grid">
            <thead>
              <tr><th>Name</th><th>Company</th><th>Type</th><th>Email</th><th class="num">Invoices</th><th class="num">Open balance</th><th></th></tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
              <tr><td colspan="7"><div class="empty">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 7a4 4 0 1 0 0 8 4 4 0 0 0 0-8M22 21v-2a4 4 0 0 0-3-3.87"/></svg>
                <p>No contacts match. Add your first customer or supplier.</p>
                <a class="btn btn-primary" href="<?= BASE_URL ?>/contacts.php?action=new">+ New contact</a>
              </div></td></tr>
            <?php else: foreach ($rows as $r): ?>
              <tr>
                <td>
                  <a href="<?= BASE_URL ?>/contact_view.php?id=<?= (int) $r['id'] ?>"><strong><?= e($r['name']) ?></strong></a>
                  <?php if (!$r['active']): ?><span class="badge">inactive</span><?php endif; ?>
                </td>
                <td><?= e($r['company'] ?? '—') ?></td>
                <td><span class="badge <?= $r['type'] === 'supplier' ? 'info' : '' ?>"><?= e($r['type']) ?></span></td>
                <td><?= e($r['email'] ?? '—') ?></td>
                <td class="num"><?= (int) $r['inv_count'] ?></td>
                <td class="num"><?= (float) $r['balance'] > 0 ? '<span style="color:var(--danger)">' . money($r['balance']) . '</span>' : money($r['balance']) ?></td>
                <td class="num"><a class="btn btn-ghost btn-sm" href="<?= BASE_URL ?>/contacts.php?action=edit&id=<?= (int) $r['id'] ?>">Edit</a></td>
              </tr>
            <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <?php
    page_footer();
    exit;
}

// ---------------------------------------------------------------- form ----
$c = $id ? qr('SELECT * FROM contacts WHERE id = ?', [$id]) : null;
if ($id && !$c) { http_response_code(404); exit('Contact not found.'); }

page_header($c ? 'Edit contact' : 'New contact', 'contacts',
    '<a class="btn btn-ghost" href="' . BASE_URL . '/contacts.php">Back to list</a>',
    $c ? $c['name'] : 'Create a customer or supplier record');
?>
<div class="card">
  <div class="card-body">
    <form method="post" action="<?= BASE_URL ?>/contacts.php" style="max-width:860px">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <?php if ($id): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
      <div class="form-grid">
        <div class="field">
          <label for="type">Type</label>
          <select id="type" name="type">
            <?php foreach (['customer' => 'Customer', 'supplier' => 'Supplier', 'both' => 'Both'] as $v => $l): ?>
              <option value="<?= $v ?>" <?= ($c['type'] ?? 'customer') === $v ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="name">Contact name <span class="req">*</span></label>
          <input type="text" id="name" name="name" value="<?= e($c['name'] ?? '') ?>" required>
          <?php if (isset($errors['name'])): ?><span class="err"><?= e($errors['name']) ?></span><?php endif; ?>
        </div>
        <div class="field">
          <label for="company">Company</label>
          <input type="text" id="company" name="company" value="<?= e($c['company'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="email">Email</label>
          <input type="email" id="email" name="email" value="<?= e($c['email'] ?? '') ?>">
          <?php if (isset($errors['email'])): ?><span class="err"><?= e($errors['email']) ?></span><?php endif; ?>
        </div>
        <div class="field">
          <label for="phone">Phone</label>
          <input type="tel" id="phone" name="phone" value="<?= e($c['phone'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="tax_number">TPIN / VAT number</label>
          <input type="text" id="tax_number" name="tax_number" class="mono" value="<?= e($c['tax_number'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="address">Address</label>
          <input type="text" id="address" name="address" value="<?= e($c['address'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="city">City</label>
          <input type="text" id="city" name="city" value="<?= e($c['city'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="country">Country</label>
          <input type="text" id="country" name="country" value="<?= e($c['country'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="payment_terms_days">Payment terms (days)</label>
          <input type="number" id="payment_terms_days" name="payment_terms_days" class="mono" min="0" value="<?= (int) ($c['payment_terms_days'] ?? 30) ?>">
        </div>
      </div>
      <div class="field" style="margin-top:16px">
        <label for="notes">Notes</label>
        <textarea id="notes" name="notes"><?= e($c['notes'] ?? '') ?></textarea>
      </div>
      <?php if ($c): ?>
      <div class="field" style="flex-direction:row;align-items:center;gap:8px;margin-top:12px">
        <input type="checkbox" name="active" id="active" value="1" <?= ($c['active'] ?? 1) ? 'checked' : '' ?> style="width:auto">
        <label for="active" style="font-weight:400">Active</label>
      </div>
      <?php endif; ?>
      <div class="form-row-actions">
        <button class="btn btn-primary" type="submit"><?= $id ? 'Save changes' : 'Create contact' ?></button>
        <?php if (!$id): ?><button class="btn btn-ghost" type="submit" name="action" value="save_new">Create &amp; add another</button><?php endif; ?>
        <a class="btn btn-ghost" href="<?= BASE_URL ?>/contacts.php">Cancel</a>
      </div>
    </form>
  </div>
</div>
<?php page_footer(); ?>
