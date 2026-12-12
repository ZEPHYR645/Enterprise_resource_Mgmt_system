<?php
require_once __DIR__ . '/lib/forms.php';
require_role([]);

$u = require_login();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$po = $id ? qr('SELECT po.*, c.name AS contact_name, c.company, c.address, c.city, c.country, c.email
    FROM purchase_orders po JOIN contacts c ON c.id = po.contact_id WHERE po.id = ?', [$id]) : null;
if (!$po) { http_response_code(404); exit('Purchase order not found.'); }
$s = settings();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    // ------------------------------------------------------------ receive --
    if ($action === 'receive' && !in_array($po['status'], ['cancelled', 'billed', 'received'], true)) {
        // Receiving is allowed from draft/ordered/partial.
        $date = post_date('received_date', today());
        $notes = trim($_POST['notes'] ?? '') ?: null;
        $qtys = $_POST['recv'] ?? []; // item_id => qty

        try {
            $receiptId = tx(function () use ($id, $po, $date, $notes, $qtys) {
                // Auto-send the PO if it was still a draft.
                if ($po['status'] === 'draft') qx('UPDATE purchase_orders SET status = "ordered" WHERE id = ?', [$id]);

                $lines = [];
                foreach (qa('SELECT * FROM purchase_order_items WHERE po_id = ?', [$id]) as $it) {
                    $recv = (float) ($qtys[$it['id']] ?? 0);
                    if ($recv > 0) $lines[] = ['item' => $it, 'qty' => $recv];
                }
                if (!$lines) throw new RuntimeException('Enter at least one received quantity greater than zero.');

                $no = next_doc_no('receipt');
                $rid = qi('INSERT INTO receipts (receipt_no, po_id, contact_id, received_date, notes, created_by) VALUES (?,?,?,?,?,?)',
                    [$no, $id, $po['contact_id'], $date, $notes, $u['id']]);
                foreach ($lines as $ln) {
                    $it = $ln['item'];
                    $qty = $ln['qty'];
                    qx('INSERT INTO receipt_items (receipt_id, product_id, qty, unit_cost) VALUES (?,?,?,?)',
                        [$rid, $it['product_id'], $qty, $it['unit_price']]);
                    // Update received counter on the PO line.
                    qx('UPDATE purchase_order_items SET qty_received = qty_received + ? WHERE id = ?', [$qty, $it['id']]);
                    // Stock in + refresh cost.
                    if ($it['product_id']) {
                        stock_move((int) $it['product_id'], $qty, 'receipt', 'receipt', $rid, 'GRN ' . $no);
                        qx('UPDATE products SET cost_price = ? WHERE id = ?', [$it['unit_price'], $it['product_id']]);
                    }
                }
                // Advance status: all received?
                $outstanding = (float) qv('SELECT COALESCE(SUM(qty - qty_received),0) FROM purchase_order_items WHERE po_id = ?', [$id]);
                $newStatus = $outstanding <= 0.0001 ? 'received' : 'partial';
                qx('UPDATE purchase_orders SET status = ? WHERE id = ?', [$newStatus, $id]);
                return $rid;
            });
            audit('po.receive', 'po=' . $id . ' receipt=' . $receiptId);
            flash('success', 'Goods received — stock added, costs updated.');
        } catch (Throwable $e) {
            flash('error', 'Receiving failed: ' . $e->getMessage());
        }
        redirect(BASE_URL . '/po_view.php?id=' . $id);
    }

    // ------------------------------------------------------- convert bill --
    if ($action === 'bill') {
        if (in_array($po['status'], ['draft', 'cancelled', 'billed'], true)) {
            flash('error', 'Only ordered, partial or received POs can be billed.');
            redirect(BASE_URL . '/po_view.php?id=' . $id);
        }
        try {
            $billId = tx(function () use ($po) {
                $contact = qr('SELECT payment_terms_days FROM contacts WHERE id = ?', [$po['contact_id']]);
                $due = date('Y-m-d', strtotime(today() . ' +' . (int) ($contact['payment_terms_days'] ?? 30) . ' days'));
                $no = next_doc_no('bill');
                $bid = qi('INSERT INTO bills (bill_no, po_id, contact_id, bill_date, due_date, status, subtotal, tax_amount, total, notes, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                    [$no, $po['id'], $po['contact_id'], today(), $due, 'unpaid', $po['subtotal'], $po['tax_amount'], $po['total'], $po['notes'], $_SESSION['user_id']]);
                foreach (qa('SELECT * FROM purchase_order_items WHERE po_id = ?', [$po['id']]) as $it) {
                    qx('INSERT INTO bill_items (bill_id, product_id, description, qty, unit_price, tax_rate, line_total) VALUES (?,?,?,?,?,?,?)',
                        [$bid, $it['product_id'], $it['description'], $it['qty'], $it['unit_price'], $it['tax_rate'], $it['line_total']]);
                }
                post_bill($bid);
                qx('UPDATE purchase_orders SET status = "billed" WHERE id = ?', [$po['id']]);
                return $bid;
            });
            audit('po.bill', 'po=' . $id . ' bill=' . $billId);
            flash('success', 'Bill created and posted to the ledger.');
            redirect(BASE_URL . '/bill_view.php?id=' . $billId);
        } catch (Throwable $e) {
            flash('error', 'Billing failed: ' . $e->getMessage());
            redirect(BASE_URL . '/po_view.php?id=' . $id);
        }
    }
}

$po = qr('SELECT po.*, c.name AS contact_name, c.company, c.address, c.city, c.country, c.email
    FROM purchase_orders po JOIN contacts c ON c.id = po.contact_id WHERE po.id = ?', [$id]);
$items = qa('SELECT * FROM purchase_order_items WHERE po_id = ?', [$id]);
$receipts = qa('SELECT r.*, u.full_name, (SELECT COUNT(*) FROM receipt_items WHERE receipt_id = r.id) AS line_count
    FROM receipts r LEFT JOIN users u ON u.id = r.created_by WHERE r.po_id = ? ORDER BY r.id DESC', [$id]);

$locked = in_array($po['status'], ['cancelled', 'billed', 'received'], true);
$canReceive = !in_array($po['status'], ['cancelled', 'billed', 'received'], true);
$canBill = !in_array($po['status'], ['draft', 'cancelled', 'billed'], true);

$actions = '<a class="btn btn-ghost" href="' . BASE_URL . '/purchase_orders.php">Back</a>'
    . '<button class="btn btn-ghost" type="button" data-print>Print</button>';
if ($po['status'] === 'draft') {
    $actions .= '<a class="btn btn-primary" href="' . BASE_URL . '/purchase_orders.php?action=edit&id=' . $id . '">Edit</a>';
}if ($canBill) {
    $actions .= '<form method="post" action="' . BASE_URL . '/po_view.php?id=' . $id . '" style="display:inline">' . csrf_field()
        . '<input type="hidden" name="action" value="bill"><button class="btn btn-primary" type="submit">Convert to bill</button></form>';
}
if (!in_array($po['status'], ['cancelled', 'billed', 'received'], true)) {
    $actions .= '<form method="post" action="' . BASE_URL . '/po_view.php?id=' . $id . '" data-confirm="Cancel this purchase order?" style="display:inline">' . csrf_field()
        . '<input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="' . $id . '">'
        . '<button class="btn btn-danger" type="submit">Cancel PO</button></form>';
}

page_header($po['po_no'], 'purchase_orders', $actions,
    'To ' . $po['contact_name'] . ' · issued ' . $po['issue_date'] . ($po['expected_date'] ? ' · expected ' . $po['expected_date'] : ''));
?>
<div class="cols-3-1">
  <div>
    <div class="card print-doc">
      <div class="card-body">
        <div style="display:flex;justify-content:space-between;gap:24px;flex-wrap:wrap;margin-bottom:24px">
          <div>
            <div class="label-tag">Purchase order</div>
            <h2 class="mono" style="margin:2px 0"><?= e($po['po_no']) ?></h2>
            <?= status_badge($po['status']) ?>
          </div>
          <div style="text-align:right;font-size:.875rem">
            <strong><?= e($s['company_name']) ?></strong><br>
            <?= e($s['address'] ?? '') ?><br>
            <?= e(trim(($s['city'] ?? '') . ' ' . ($s['country'] ?? ''))) ?>
          </div>
        </div>

        <div class="dimline">SUPPLIER</div>
        <div style="font-size:.9rem;margin-bottom:20px">
          <strong><?= e($po['contact_name']) ?></strong><?= $po['company'] ? ' · ' . e($po['company']) : '' ?><br>
          <?= e(trim(($po['address'] ?? '') . ' ' . ($po['city'] ?? ''))) ?><br>
          <?= e($po['country'] ?? '') ?>
        </div>

        <div class="table-wrap"><table class="grid">
          <thead><tr><th>Description</th><th class="num">Qty</th><th class="num">Received</th><th class="num">Unit cost</th><th class="num">Total</th></tr></thead>
          <tbody>
          <?php foreach ($items as $it): ?>
            <tr>
              <td><?= e($it['description']) ?></td>
              <td class="num"><?= num($it['qty'], 0) ?></td>
              <td class="num">
                <?php $rc = (float) $it['qty_received']; ?>
                <?php if ($rc >= (float) $it['qty'] - 0.0001): ?><span style="color:var(--ok)"><?= num($rc, 0) ?></span>
                <?php elseif ($rc > 0): ?><span style="color:var(--warn)"><?= num($rc, 0) ?></span>
                <?php else: ?>0<?php endif; ?>
              </td>
              <td class="num"><?= money($it['unit_price']) ?></td>
              <td class="num"><?= money($it['line_total']) ?></td>
            </tr>
          <?php endforeach; ?>
            <tr><td colspan="3" style="text-align:right;color:var(--muted)">Subtotal</td><td></td><td class="num"><?= money($po['subtotal']) ?></td></tr>
            <tr><td colspan="3" style="text-align:right;color:var(--muted)">Tax</td><td></td><td class="num"><?= money($po['tax_amount']) ?></td></tr>
            <tr class="total-row"><td colspan="3" style="text-align:right">Total</td><td></td><td class="num"><?= money($po['total']) ?></td></tr>
          </tbody>
        </table></div>
        <?php if ($po['notes']): ?>
          <div class="dimline" style="margin-top:24px">NOTES</div>
          <p style="font-size:.875rem;color:var(--muted);white-space:pre-wrap"><?= e($po['notes']) ?></p>
        <?php endif; ?>
      </div>
    </div>

    <div class="card no-print">
      <div class="card-head"><h3>Goods receipts</h3><span class="label-tag"><?= count($receipts) ?> posted</span></div>
      <div class="card-body tight">
        <?php if ($receipts): ?>
        <table class="grid">
          <thead><tr><th>GRN</th><th>Date</th><th class="num">Lines</th><th>Notes</th><th>By</th></tr></thead>
          <tbody>
          <?php foreach ($receipts as $r): ?>
            <tr>
              <td class="mono"><?= e($r['receipt_no']) ?></td>
              <td class="mono"><?= e($r['received_date']) ?></td>
              <td class="num"><?= (int) $r['line_count'] ?></td>
              <td><?= e($r['notes'] ?? '—') ?></td>
              <td><?= e($r['full_name'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php else: ?>
          <div class="empty" style="padding:24px"><p>No goods received against this order yet.</p></div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="no-print">
    <?php if ($canReceive): ?>
    <div class="card">
      <div class="card-head"><h3>Receive goods</h3></div>
      <div class="card-body">
        <p style="font-size:.82rem;color:var(--muted);margin-top:0">
          Records a goods receipt, adds stock, updates product cost, and advances the PO status.
          <?php if ($po['status'] === 'draft'): ?><strong>Saving will also mark the PO as ordered.</strong><?php endif; ?>
        </p>
        <form method="post" action="<?= BASE_URL ?>/po_view.php?id=<?= $id ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="receive">
          <div class="field" style="margin-bottom:12px">
            <label for="received_date">Received date</label>
            <input type="date" id="received_date" name="received_date" class="mono" value="<?= today() ?>">
          </div>
          <table class="grid" style="font-size:.82rem">
            <thead><tr><th>Item</th><th class="num">Outstanding</th><th class="num">Receiving</th></tr></thead>
            <tbody>
            <?php foreach ($items as $it): $out = (float) $it['qty'] - (float) $it['qty_received']; ?>
              <tr>
                <td><?= e($it['description']) ?></td>
                <td class="num"><?= num($out, 0) ?></td>
                <td class="num">
                  <input type="number" step="0.001" min="0" max="<?= $out ?>"
                         name="recv[<?= (int) $it['id'] ?>]" class="mono" value="<?= $out > 0 ? rtrim(rtrim(number_format($out, 3, '.', ''), '0'), '.') : '0' ?>" style="width:90px;text-align:right">
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          <div class="field" style="margin:12px 0 16px">
            <label for="notes">Notes</label>
            <input type="text" id="notes" name="notes">
          </div>
          <button class="btn btn-primary" type="submit" style="width:100%;justify-content:center">Post goods receipt</button>
        </form>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($po['status'] === 'draft'): ?>
    <div class="card">
      <div class="card-body">
        <p style="font-size:.875rem;color:var(--muted);margin:0 0 12px">Draft — edit and send to the supplier, then receive goods.</p>
        <a class="btn btn-ghost" href="<?= BASE_URL ?>/purchase_orders.php?action=edit&id=<?= $id ?>" style="width:100%;justify-content:center">Edit PO</a>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php page_footer(); ?>
