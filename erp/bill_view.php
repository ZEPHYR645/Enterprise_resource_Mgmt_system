<?php
require_once __DIR__ . '/lib/forms.php';
require_role([]);

$u = require_login();
$id = (int) ($_GET['id'] ?? 0);
$bill = $id ? qr('SELECT b.*, c.name AS contact_name, c.company, c.address, c.city, c.country
    FROM bills b JOIN contacts c ON c.id = b.contact_id WHERE b.id = ?', [$id]) : null;
if (!$bill) { http_response_code(404); exit('Bill not found.'); }
$s = settings();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'void') {
        if ((float) $bill['amount_paid'] > 0.005) {
            flash('error', 'Cannot void a bill with payments recorded.');
        } else {
            try {
                tx(function () use ($id) {
                    unpost_document('bill', $id);
                    qx('UPDATE bills SET status = "void" WHERE id = ?', [$id]);
                });
                audit('bill.void', 'id=' . $id);
                flash('success', 'Bill voided; journal entry removed.');
            } catch (Throwable $e) {
                flash('error', 'Void failed: ' . $e->getMessage());
            }
        }
        redirect(BASE_URL . '/bill_view.php?id=' . $id);
    }

    if ($action === 'payment') {
        $amount = round((float) ($_POST['amount'] ?? 0), 2);
        $method = in_array($_POST['method'] ?? '', ['cash', 'bank', 'card', 'transfer', 'cheque', 'mobile_money'], true) ? $_POST['method'] : 'bank';
        $pdate = post_date('payment_date', today());
        $reference = trim($_POST['reference'] ?? '') ?: null;
        $balance = (float) $bill['total'] - (float) $bill['amount_paid'];
        if ($amount <= 0) {
            flash('error', 'Payment amount must be positive.');
        } elseif ($amount > $balance + 0.005) {
            flash('error', 'Amount exceeds open balance of ' . money($balance) . '.');
        } elseif (!in_array($bill['status'], ['unpaid', 'partial'], true)) {
            flash('error', 'Payments can only be recorded on unpaid or partial bills.');
        } else {
            try {
                tx(function () use ($bill, $amount, $method, $pdate, $reference) {
                    $pid = qi('INSERT INTO payments (direction, contact_id, ref_type, ref_id, payment_date, method, account_id, amount, reference, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)',
                        ['outbound', $bill['contact_id'], 'bill', $bill['id'], $pdate, $method, null, $amount, $reference, $_SESSION['user_id']]);
                    post_payment($pid);
                    qx('UPDATE bills SET amount_paid = amount_paid + ? WHERE id = ?', [$amount, $bill['id']]);
                });
                refresh_bill_status($id);
                audit('bill.payment', 'bill=' . $id . ' amount=' . $amount);
                flash('success', 'Payment of ' . money($amount) . ' recorded.');
            } catch (Throwable $e) {
                flash('error', 'Payment failed: ' . $e->getMessage());
            }
        }
        redirect(BASE_URL . '/bill_view.php?id=' . $id);
    }
}

$items = qa('SELECT * FROM bill_items WHERE bill_id = ?', [$id]);
$payments = qa('SELECT p.* FROM payments p WHERE p.ref_type = "bill" AND p.ref_id = ? ORDER BY p.payment_date DESC, p.id DESC', [$id]);
$entries = qa('SELECT je.*, GROUP_CONCAT(CONCAT(a.code, " ", a.name, "|", jl.debit, "|", jl.credit) SEPARATOR ";") AS entry_lines
    FROM journal_entries je
    JOIN journal_lines jl ON jl.entry_id = je.id
    JOIN accounts a ON a.id = jl.account_id
    WHERE je.ref_type = "bill" AND je.ref_id = ?
    GROUP BY je.id ORDER BY je.id', [$id]);

$balance = (float) $bill['total'] - (float) $bill['amount_paid'];
$po = $bill['po_id'] ? qr('SELECT po_no, id FROM purchase_orders WHERE id = ?', [$bill['po_id']]) : null;

$actions = '<a class="btn btn-ghost" href="' . BASE_URL . '/bills.php">Back</a>'
    . '<button class="btn btn-ghost" type="button" data-print>Print</button>';
if ($bill['status'] === 'unpaid' && (float) $bill['amount_paid'] <= 0.005) {
    $actions .= '<a class="btn btn-primary" href="' . BASE_URL . '/bill_form.php?id=' . $id . '">Edit</a>';
}
if (in_array($bill['status'], ['unpaid', 'partial'], true)) {
    $actions .= '<form method="post" action="' . BASE_URL . '/bill_view.php?id=' . $id . '" data-confirm="Void this bill? The journal entry will be removed." style="display:inline">' . csrf_field()
        . '<input type="hidden" name="action" value="void"><button class="btn btn-danger" type="submit">Void</button></form>';
}

page_header($bill['bill_no'], 'bills', $actions,
    'From ' . $bill['contact_name'] . ' · bill date ' . $bill['bill_date'] . ($po ? ' · PO ' . $po['po_no'] : ''));
?>
<div class="cols-3-1">
  <div>
    <div class="card print-doc">
      <div class="card-body">
        <div style="display:flex;justify-content:space-between;gap:24px;flex-wrap:wrap;margin-bottom:24px">
          <div>
            <div class="label-tag">Supplier bill</div>
            <h2 class="mono" style="margin:2px 0"><?= e($bill['bill_no']) ?></h2>
            <?= status_badge($bill['status']) ?>
          </div>
          <div style="text-align:right;font-size:.875rem">
            <strong><?= e($bill['contact_name']) ?></strong><?= $bill['company'] ? ' · ' . e($bill['company']) : '' ?><br>
            <?= e(trim(($bill['address'] ?? '') . ' ' . ($bill['city'] ?? ''))) ?><br>
            <?= e($bill['country'] ?? '') ?>
          </div>
        </div>
        <div class="table-wrap"><table class="grid">
          <thead><tr><th>Description</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Tax %</th><th class="num">Total</th></tr></thead>
          <tbody>
          <?php foreach ($items as $it): ?>
            <tr>
              <td><?= e($it['description']) ?></td>
              <td class="num"><?= num($it['qty'], 3) ?></td>
              <td class="num"><?= money($it['unit_price']) ?></td>
              <td class="num"><?= num($it['tax_rate'], 2) ?></td>
              <td class="num"><?= money($it['line_total']) ?></td>
            </tr>
          <?php endforeach; ?>
            <tr><td colspan="4" style="text-align:right;color:var(--muted)">Subtotal</td><td class="num"><?= money($bill['subtotal']) ?></td></tr>
            <tr><td colspan="4" style="text-align:right;color:var(--muted)">Tax</td><td class="num"><?= money($bill['tax_amount']) ?></td></tr>
            <tr class="total-row"><td colspan="4" style="text-align:right">Total</td><td class="num"><?= money($bill['total']) ?></td></tr>
            <tr><td colspan="4" style="text-align:right;color:var(--muted)">Paid</td><td class="num"><?= money($bill['amount_paid']) ?></td></tr>
            <tr class="total-row"><td colspan="4" style="text-align:right">Balance due</td><td class="num"><strong><?= money($balance) ?></strong></td></tr>
          </tbody>
        </table></div>
        <?php if ($bill['notes']): ?>
          <div class="dimline" style="margin-top:24px">NOTES</div>
          <p style="font-size:.875rem;color:var(--muted);white-space:pre-wrap"><?= e($bill['notes']) ?></p>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($entries): ?>
    <div class="card no-print">
      <div class="card-head"><h3>Journal entries</h3><span class="label-tag">auto-posted</span></div>
      <div class="card-body tight">
        <table class="grid">
          <thead><tr><th>Date</th><th>Memo</th><th>Lines</th></tr></thead>
          <tbody>
          <?php foreach ($entries as $en): ?>
            <tr>
              <td class="mono"><?= e($en['entry_date']) ?></td>
              <td><?= e($en['memo']) ?></td>
              <td class="mono" style="font-size:.72rem">
                <?php foreach (explode(';', $en['entry_lines']) as $ln): $parts = explode('|', $ln); ?>
                  <?= e($parts[0]) ?>: <?= (float) $parts[1] > 0 ? 'DR ' . money($parts[1]) : 'CR ' . money($parts[2]) ?><br>
                <?php endforeach; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <div class="no-print">
    <div class="card">
      <div class="card-head"><h3>Payments</h3><span class="label-tag"><?= count($payments) ?> recorded</span></div>
      <div class="card-body tight">
        <?php if ($payments): ?>
        <table class="grid">
          <thead><tr><th>Date</th><th>Method</th><th class="num">Amount</th></tr></thead>
          <tbody>
          <?php foreach ($payments as $p): ?>
            <tr>
              <td class="mono"><?= e($p['payment_date']) ?></td>
              <td><?= e($p['method']) ?><?= $p['reference'] ? ' · ' . e($p['reference']) : '' ?></td>
              <td class="num"><?= money($p['amount']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php else: ?>
          <div class="empty" style="padding:24px"><p>No payments yet.</p></div>
        <?php endif; ?>
      </div>
    </div>

    <?php if (in_array($bill['status'], ['unpaid', 'partial'], true) && $balance > 0.005): ?>
    <div class="card">
      <div class="card-head"><h3>Record payment</h3></div>
      <div class="card-body">
        <form method="post" action="<?= BASE_URL ?>/bill_view.php?id=<?= $id ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="payment">
          <div class="field" style="margin-bottom:12px">
            <label for="amount">Amount (balance <?= money($balance) ?>)</label>
            <input type="number" step="0.01" min="0.01" max="<?= $balance ?>" id="amount" name="amount" class="mono" value="<?= number_format($balance, 2, '.', '') ?>" required>
          </div>
          <div class="field" style="margin-bottom:12px">
            <label for="payment_date">Date</label>
            <input type="date" id="payment_date" name="payment_date" class="mono" value="<?= today() ?>">
          </div>
          <div class="field" style="margin-bottom:12px">
            <label for="method">Method</label>
            <select id="method" name="method">
              <option value="bank">Bank transfer</option>
              <option value="mobile_money">Mobile money (MTN / Airtel)</option>
              <option value="cash">Cash</option>
              <option value="card">Card</option>
              <option value="cheque">Cheque</option>
            </select>
          </div>
          <div class="field" style="margin-bottom:16px">
            <label for="reference">Reference</label>
            <input type="text" id="reference" name="reference">
          </div>
          <button class="btn btn-primary" type="submit" style="width:100%;justify-content:center">Record payment</button>
        </form>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php page_footer(); ?>
