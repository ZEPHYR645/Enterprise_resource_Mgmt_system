<?php
require_once __DIR__ . '/lib/forms.php';
require_role([]);

$u = require_login();
$s = settings();
$id = (int) ($_GET['id'] ?? 0);
$errors = [];

$bill = $id ? qr('SELECT * FROM bills WHERE id = ?', [$id]) : null;
if ($id && !$bill) { http_response_code(404); exit('Bill not found.'); }
if ($bill && $bill['status'] === 'void') { flash('error', 'Void bills are locked.'); redirect(BASE_URL . '/bills.php'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    csrf_check();
    $contactId = (int) ($_POST['contact_id'] ?? 0);
    [$items, $sub, $tax, $total] = parse_items($_POST['items'] ?? [], false);

    if (!$contactId) $errors[] = 'Supplier is required.';
    if (!$items) $errors[] = 'Add at least one line.';

    if (!$errors) {
        $bdate = post_date('bill_date', today());
        $due = post_date('due_date');
        $notes = trim($_POST['notes'] ?? '') ?: null;
        try {
            $id = tx(function () use ($id, $contactId, $bdate, $due, $notes, $sub, $tax, $total, $items) {
                if ($id) {
                    qx('UPDATE bills SET contact_id=?, bill_date=?, due_date=?, subtotal=?, tax_amount=?, total=? WHERE id=?',
                        [$contactId, $bdate, $due, $sub, $tax, $total, $id]);
                    qx('DELETE FROM bill_items WHERE bill_id = ?', [$id]);
                } else {
                    $no = next_doc_no('bill');
                    $id = qi('INSERT INTO bills (bill_no, contact_id, bill_date, due_date, status, subtotal, tax_amount, total, notes, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)',
                        [$no, $contactId, $bdate, $due, 'unpaid', $sub, $tax, $total, $notes, $u['id']]);
                }
                if ($notes !== null) qx('UPDATE bills SET notes = ? WHERE id = ?', [$notes, $id]);
                foreach ($items as $it) {
                    qx('INSERT INTO bill_items (bill_id, product_id, description, qty, unit_price, tax_rate, line_total) VALUES (?,?,?,?,?,?,?)',
                        [$id, $it['product_id'], $it['description'], $it['qty'], $it['unit_price'], $it['tax_rate'], $it['line_total']]);
                }
                post_bill($id); // (re)posts the journal entry
                return $id;
            });
            audit($bill ? 'bill.update' : 'bill.create', 'id=' . $id);
            flash('success', 'Bill saved and posted to the ledger.');
            redirect(BASE_URL . '/bill_view.php?id=' . $id);
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
    $bill = $id ? qr('SELECT * FROM bills WHERE id = ?', [$id]) : $bill;
}

// ------------------------------------------------------------------ list --
$mode = $_GET['action'] ?? 'list';
if ($mode === 'list') {
    $status = $_GET['status'] ?? '';
    $where = ['1=1']; $params = [];
    if (in_array($status, ['unpaid', 'partial', 'paid', 'void'], true)) { $where[] = 'b.status = ?'; $params[] = $status; }
    $rows = qa('SELECT b.*, c.name AS contact_name,
        DATEDIFF(CASE WHEN b.due_date IS NULL THEN b.bill_date ELSE b.due_date END, CURDATE()) AS days_left
        FROM bills b JOIN contacts c ON c.id = b.contact_id
        WHERE ' . implode(' AND ', $where) . ' ORDER BY b.id DESC LIMIT 300', $params);

    $tot = 0.0; $due = 0.0;
    foreach ($rows as $r) {
        if ($r['status'] !== 'void') { $tot += (float) $r['total']; $due += (float) $r['total'] - (float) $r['amount_paid']; }
    }

    page_header('Bills', 'bills',
        '<a class="btn btn-ghost" href="' . BASE_URL . '/purchase_orders.php">Purchasing</a>'
        . '<a class="btn btn-primary" href="' . BASE_URL . '/bill_form.php">+ New bill</a>',
        'Supplier invoices to pay');
    ?>
    <div class="kpis">
      <div class="kpi"><div class="kpi-label">Bills shown</div><div class="kpi-value"><?= count($rows) ?></div></div>
      <div class="kpi" style="animation-delay:80ms"><div class="kpi-label">Gross total</div><div class="kpi-value"><?= money($tot) ?></div></div>
      <div class="kpi" style="animation-delay:160ms"><div class="kpi-label">Still owed</div><div class="kpi-value" style="color:<?= $due > 0.005 ? 'var(--danger)' : 'inherit' ?>"><?= money($due) ?></div></div>
    </div>
    <div class="card">
      <div class="card-body">
        <form class="filters" method="get">
          <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status" onchange="this.form.submit()">
              <option value="">All</option>
              <?php foreach (['unpaid', 'partial', 'paid', 'void'] as $st): ?>
                <option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </form>
        <div class="table-wrap"><table class="grid">
          <thead><tr><th>No.</th><th>Supplier</th><th>Date</th><th>Due</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Balance</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="9"><div class="empty">
              <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6"/></svg>
              <p>No bills recorded.</p>
              <a class="btn btn-primary" href="<?= BASE_URL ?>/bill_form.php">+ New bill</a>
            </div></td></tr>
          <?php else: foreach ($rows as $r): $bal = (float) $r['total'] - (float) $r['amount_paid']; ?>
            <tr>
              <td><a class="mono" href="<?= BASE_URL ?>/bill_view.php?id=<?= (int) $r['id'] ?>"><?= e($r['bill_no']) ?></a></td>
              <td><?= e($r['contact_name']) ?></td>
              <td class="mono"><?= e($r['bill_date']) ?></td>
              <td class="mono">
                <?= e($r['due_date'] ?? '—') ?>
                <?php if (in_array($r['status'], ['unpaid', 'partial'], true) && $r['due_date'] && $r['due_date'] < today()): ?>
                  <span class="badge danger">+<?= days_between($r['due_date'], today()) ?>d</span>
                <?php endif; ?>
              </td>
              <td class="num"><?= money($r['total']) ?></td>
              <td class="num"><?= money($r['amount_paid']) ?></td>
              <td class="num"><?= $bal > 0.005 ? '<strong>' . money($bal) . '</strong>' : money($bal) ?></td>
              <td><?= status_badge($r['status']) ?></td>
              <td class="num"><a class="btn btn-ghost btn-sm" href="<?= BASE_URL ?>/bill_view.php?id=<?= (int) $r['id'] ?>">Open</a></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table></div>
      </div>
    </div>
    <?php
    page_footer();
    exit;
}

// ------------------------------------------------------------------ form --
$items = $id ? qa('SELECT * FROM bill_items WHERE bill_id = ?', [$id]) : [];
$contactPrefill = $bill['contact_id'] ?? ((int) ($_GET['contact_id'] ?? 0) ?: null);

page_header($id ? 'Edit ' . $bill['bill_no'] : 'New bill', 'bills',
    '<a class="btn btn-ghost" href="' . BASE_URL . '/bills.php">Back</a>',
    'Supplier bill — posts Inventory + Tax receivable vs A/P');
?>
<form method="post" action="<?= BASE_URL ?>/bill_form.php<?= $id ? '?id=' . $id : '' ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <div class="card">
    <div class="card-body">
      <?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
      <div class="form-grid">
        <div class="field">
          <label for="contact_id">Supplier <span class="req">*</span></label>
          <select id="contact_id" name="contact_id" required><?= contact_options('supplier', $contactPrefill) ?></select>
        </div>
        <div class="field">
          <label for="bill_date">Bill date</label>
          <input type="date" id="bill_date" name="bill_date" class="mono" value="<?= e($bill['bill_date'] ?? today()) ?>">
        </div>
        <div class="field">
          <label for="due_date">Due date</label>
          <input type="date" id="due_date" name="due_date" class="mono" value="<?= e($bill['due_date'] ?? date('Y-m-d', strtotime('+30 days'))) ?>">
        </div>
      </div>
    </div>
  </div>
  <div class="card">
    <div class="card-head"><h3>Line items</h3></div>
    <div class="card-body">
      <?php items_table($items, 'items-editor', '#add-item-btn', false, true); ?>
      <div class="field" style="margin-top:8px">
        <label for="notes">Notes</label>
        <textarea id="notes" name="notes"><?= e($bill['notes'] ?? '') ?></textarea>
      </div>
    </div>
  </div>
  <div class="form-row-actions">
    <button class="btn btn-primary" type="submit"><?= $id ? 'Save bill' : 'Create bill' ?></button>
    <a class="btn btn-ghost" href="<?= BASE_URL ?>/bills.php">Cancel</a>
  </div>
</form>
<?php page_footer(); ?>
