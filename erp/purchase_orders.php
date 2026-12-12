<?php
require_once __DIR__ . '/lib/forms.php';
require_role([]);

$u = require_login();
$s = settings();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'save') {
        $contactId = (int) ($_POST['contact_id'] ?? 0);
        [$items, $sub, $tax, $total] = parse_items($_POST['items'] ?? []);
        $errors = [];
        if (!$contactId) $errors[] = 'Supplier is required.';
        if (!$items) $errors[] = 'Add at least one line.';
        if ($errors) {
            flash('error', implode(' ', $errors));
        } else {
            $issue = post_date('issue_date', today());
            $expected = post_date('expected_date');
            $notes = trim($_POST['notes'] ?? '') ?: null;
            if ($id) {
                $po = qr('SELECT status FROM purchase_orders WHERE id = ?', [$id]);
                if (!$po) { http_response_code(404); exit('PO not found.'); }
                if (in_array($po['status'], ['received', 'billed', 'cancelled'], true)) {
                    flash('error', 'Received, billed or cancelled POs are locked.');
                    redirect(BASE_URL . '/purchase_orders.php');
                }
                tx(function () use ($id, $contactId, $issue, $expected, $notes, $sub, $tax, $total, $items) {
                    qx('UPDATE purchase_orders SET contact_id=?, issue_date=?, expected_date=?, notes=?, subtotal=?, tax_amount=?, total=? WHERE id=?',
                        [$contactId, $issue, $expected, $notes, $sub, $tax, $total, $id]);
                    // Preserve received quantities where the product line still exists.
                    $received = [];
                    foreach (qa('SELECT product_id, qty_received FROM purchase_order_items WHERE po_id = ?', [$id]) as $old) {
                        if ($old['product_id']) $received[(int) $old['product_id']] = (float) $old['qty_received'];
                    }
                    qx('DELETE FROM purchase_order_items WHERE po_id = ?', [$id]);
                    foreach ($items as $it) {
                        $qr = $it['product_id'] ? min($received[(int) $it['product_id']] ?? 0, (float) $it['qty']) : 0;
                        qx('INSERT INTO purchase_order_items (po_id, product_id, description, qty, qty_received, unit_price, tax_rate, line_total) VALUES (?,?,?,?,?,?,?,?)',
                            [$id, $it['product_id'], $it['description'], $it['qty'], $qr, $it['unit_price'], $it['tax_rate'], $it['line_total']]);
                    }
                });
                audit('po.update', 'id=' . $id);
                flash('success', 'Purchase order updated.');
            } else {
                $id = tx(function () use ($contactId, $issue, $expected, $notes, $sub, $tax, $total, $items) {
                    $no = next_doc_no('po');
                    $pid = qi('INSERT INTO purchase_orders (po_no, contact_id, issue_date, expected_date, status, subtotal, tax_amount, total, notes, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)',
                        [$no, $contactId, $issue, $expected, 'draft', $sub, $tax, $total, $notes, $_SESSION['user_id']]);
                    foreach ($items as $it) {
                        qx('INSERT INTO purchase_order_items (po_id, product_id, description, qty, qty_received, unit_price, tax_rate, line_total) VALUES (?,?,?,?,?,?,?,?)',
                            [$pid, $it['product_id'], $it['description'], $it['qty'], 0, $it['unit_price'], $it['tax_rate'], $it['line_total']]);
                    }
                    return $pid;
                });
                audit('po.create', 'id=' . $id);
                flash('success', 'Purchase order created.');
            }
            redirect(BASE_URL . '/po_view.php?id=' . $id);
        }
    }

    if ($action === 'cancel' && $id) {
        $po = qr('SELECT status FROM purchase_orders WHERE id = ?', [$id]);
        if ($po && !in_array($po['status'], ['received', 'billed'], true)) {
            qx('UPDATE purchase_orders SET status = "cancelled" WHERE id = ?', [$id]);
            audit('po.cancel', 'id=' . $id);
            flash('success', 'Purchase order cancelled.');
        }
        redirect(BASE_URL . '/po_view.php?id=' . $id);
    }
}

// ------------------------------------------------------------- list ------
$mode = $_GET['action'] ?? 'list';
if ($mode === 'list') {
    $status = $_GET['status'] ?? '';
    $where = '1=1'; $params = [];
    if (in_array($status, ['draft', 'ordered', 'partial', 'received', 'billed', 'cancelled'], true)) {
        $where = 'po.status = ?'; $params[] = $status;
    }
    $rows = qa("SELECT po.*, c.name AS contact_name,
        (SELECT COALESCE(SUM(qty - qty_received),0) FROM purchase_order_items WHERE po_id = po.id) AS outstanding
        FROM purchase_orders po JOIN contacts c ON c.id = po.contact_id
        WHERE $where ORDER BY po.id DESC LIMIT 200", $params);

    page_header('Purchasing', 'purchase_orders',
        '<a class="btn btn-ghost" href="' . BASE_URL . '/bills.php">Bills</a>'
        . '<a class="btn btn-primary" href="' . BASE_URL . '/purchase_orders.php?action=new">+ New PO</a>',
        'Purchase orders to suppliers');
    ?>
    <div class="card">
      <div class="card-body">
        <form class="filters" method="get">
          <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status" onchange="this.form.submit()">
              <option value="">All</option>
              <?php foreach (['draft', 'ordered', 'partial', 'received', 'billed', 'cancelled'] as $st): ?>
                <option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </form>
        <div class="table-wrap"><table class="grid">
          <thead><tr><th>No.</th><th>Supplier</th><th>Issued</th><th>Expected</th><th class="num">Total</th><th class="num">Outstanding qty</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="8"><div class="empty">
              <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4H6M3 6h18M16 10a4 4 0 0 1-8 0"/></svg>
              <p>No purchase orders yet.</p>
              <a class="btn btn-primary" href="<?= BASE_URL ?>/purchase_orders.php?action=new">+ New PO</a>
            </div></td></tr>
          <?php else: foreach ($rows as $r): ?>
            <tr>
              <td><a class="mono" href="<?= BASE_URL ?>/po_view.php?id=<?= (int) $r['id'] ?>"><?= e($r['po_no']) ?></a></td>
              <td><?= e($r['contact_name']) ?></td>
              <td class="mono"><?= e($r['issue_date']) ?></td>
              <td class="mono"><?= e($r['expected_date'] ?? '—') ?></td>
              <td class="num"><?= money($r['total']) ?></td>
              <td class="num"><?= (float) $r['outstanding'] > 0 ? num($r['outstanding'], 0) : '—' ?></td>
              <td><?= status_badge($r['status']) ?></td>
              <td class="num"><a class="btn btn-ghost btn-sm" href="<?= BASE_URL ?>/po_view.php?id=<?= (int) $r['id'] ?>">Open</a></td>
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

// ------------------------------------------------------------- form ------
$id = (int) ($_GET['id'] ?? 0);
$po = $id ? qr('SELECT * FROM purchase_orders WHERE id = ?', [$id]) : null;
if ($id && !$po) { http_response_code(404); exit('PO not found.'); }
if ($po && in_array($po['status'], ['received', 'billed', 'cancelled'], true)) {
    flash('error', 'This PO is locked (' . $po['status'] . ').');
    redirect(BASE_URL . '/po_view.php?id=' . $id);
}
$items = $id ? qa('SELECT * FROM purchase_order_items WHERE po_id = ?', [$id]) : [];

page_header($po ? 'Edit ' . $po['po_no'] : 'New purchase order', 'purchase_orders',
    '<a class="btn btn-ghost" href="' . BASE_URL . '/purchase_orders.php">Back</a>',
    'Order goods from a supplier');
?>
<form method="post" action="<?= BASE_URL ?>/purchase_orders.php">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <?php if ($id): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>

  <div class="card">
    <div class="card-body">
      <div class="form-grid">
        <div class="field">
          <label for="contact_id">Supplier <span class="req">*</span></label>
          <select id="contact_id" name="contact_id" required><?= contact_options('supplier', $po['contact_id'] ?? null) ?></select>
        </div>
        <div class="field">
          <label for="issue_date">Issue date</label>
          <input type="date" id="issue_date" name="issue_date" class="mono" value="<?= e($po['issue_date'] ?? today()) ?>">
        </div>
        <div class="field">
          <label for="expected_date">Expected date</label>
          <input type="date" id="expected_date" name="expected_date" class="mono" value="<?= e($po['expected_date'] ?? date('Y-m-d', strtotime('+7 days'))) ?>">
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
        <textarea id="notes" name="notes"><?= e($po['notes'] ?? '') ?></textarea>
      </div>
    </div>
  </div>

  <div class="form-row-actions">
    <button class="btn btn-primary" type="submit"><?= $id ? 'Save PO' : 'Create PO' ?></button>
    <a class="btn btn-ghost" href="<?= BASE_URL ?>/purchase_orders.php">Cancel</a>
  </div>
</form>
<?php page_footer(); ?>
