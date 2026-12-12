<?php
require_once __DIR__ . '/lib/forms.php';
require_once __DIR__ . '/lib/invoice_fx.php';
require_role([]);

$u = require_login();
$s = settings();
$id = (int) ($_GET['id'] ?? 0);
$inv = $id ? qr('SELECT i.*, c.name AS contact_name, c.company, c.email, c.address, c.city, c.country, c.tax_number, c.payment_terms_days
    FROM invoices i JOIN contacts c ON c.id = i.contact_id WHERE i.id = ?', [$id]) : null;
if (!$inv) { http_response_code(404); exit('Invoice not found.'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'post' && $inv['status'] === 'draft') {
        try {
            tx(function () use ($id) {
                invoice_post_effects($id, (string) qr('SELECT issue_date FROM invoices WHERE id = ?', [$id])['issue_date']);
                qx('UPDATE invoices SET status = "sent" WHERE id = ?', [$id]);
            });
            audit('invoice.post', 'id=' . $id);
            flash('success', 'Invoice posted — journal written, stock deducted.');
        } catch (Throwable $e) {
            flash('error', 'Post failed: ' . $e->getMessage());
        }
        redirect(BASE_URL . '/invoice_view.php?id=' . $id);
    }

    if ($action === 'void') {
        if ((float) $inv['amount_paid'] > 0.005) {
            flash('error', 'Cannot void an invoice with payments recorded.');
        } else {
            try {
                tx(function () use ($id) {
                    // Reverse stock moves.
                    foreach (qa('SELECT * FROM stock_moves WHERE ref_type = "invoice" AND ref_id = ?', [$id]) as $m) {
                        stock_move((int) $m['product_id'], -(float) $m['qty'], 'invoice', 'invoice', $id, 'Void reversal');
                    }
                    unpost_document('invoice', $id);
                    qx('UPDATE invoices SET status = "void" WHERE id = ?', [$id]);
                });
                audit('invoice.void', 'id=' . $id);
                flash('success', 'Invoice voided; journal entries and stock moves reversed.');
            } catch (Throwable $e) {
                flash('error', 'Void failed: ' . $e->getMessage());
            }
        }
        redirect(BASE_URL . '/invoice_view.php?id=' . $id);
    }

    if ($action === 'delete' && $inv['status'] === 'draft') {
        qx('DELETE FROM invoices WHERE id = ?', [$id]);
        audit('invoice.delete', 'draft id=' . $id);
        flash('success', 'Draft invoice deleted.');
        redirect(BASE_URL . '/invoices.php');
    }

    if ($action === 'payment') {
        $amount = round((float) ($_POST['amount'] ?? 0), 2);
        $method = in_array($_POST['method'] ?? '', ['cash', 'bank', 'card', 'transfer', 'cheque', 'mobile_money'], true) ? $_POST['method'] : 'bank';
        $pdate = post_date('payment_date', today());
        $reference = trim($_POST['reference'] ?? '') ?: null;
        $balance = (float) $inv['total'] - (float) $inv['amount_paid'];
        if ($amount <= 0) {
            flash('error', 'Payment amount must be positive.');
        } elseif ($amount > $balance + 0.005) {
            flash('error', 'Amount exceeds open balance of ' . money($balance) . '.');
        } elseif (!in_array($inv['status'], ['sent', 'partial'], true)) {
            flash('error', 'Payments can only be recorded on sent or partial invoices.');
        } else {
            try {
                $pid = tx(function () use ($inv, $amount, $method, $pdate, $reference) {
                    $pid = qi('INSERT INTO payments (direction, contact_id, ref_type, ref_id, payment_date, method, account_id, amount, reference, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)',
                        ['inbound', $inv['contact_id'], 'invoice', $inv['id'], $pdate, $method, null, $amount, $reference, $_SESSION['user_id']]);
                    post_payment($pid);
                    qx('UPDATE invoices SET amount_paid = amount_paid + ? WHERE id = ?', [$amount, $inv['id']]);
                    return $pid;
                });
                refresh_invoice_status($id);
                audit('invoice.payment', 'invoice=' . $id . ' amount=' . $amount);
                flash('success', 'Payment of ' . money($amount) . ' recorded.');
            } catch (Throwable $e) {
                flash('error', 'Payment failed: ' . $e->getMessage());
            }
        }
        redirect(BASE_URL . '/invoice_view.php?id=' . $id);
    }
}

$items = qa('SELECT * FROM invoice_items WHERE invoice_id = ?', [$id]);
$payments = qa('SELECT p.*, u.full_name FROM payments p LEFT JOIN users u ON u.id = p.created_by
    WHERE p.ref_type = "invoice" AND p.ref_id = ? ORDER BY p.payment_date DESC, p.id DESC', [$id]);
$entries = qa('SELECT je.*, GROUP_CONCAT(CONCAT(a.code, " ", a.name, "|", jl.debit, "|", jl.credit) SEPARATOR ";") AS entry_lines
    FROM journal_entries je
    JOIN journal_lines jl ON jl.entry_id = je.id
    JOIN accounts a ON a.id = jl.account_id
    WHERE je.ref_type = "invoice" AND je.ref_id = ?
    GROUP BY je.id ORDER BY je.id', [$id]);

$balance = (float) $inv['total'] - (float) $inv['amount_paid'];
$canEdit = $inv['status'] === 'draft' && (float) $inv['amount_paid'] <= 0.005;

$actions = '<a class="btn btn-ghost" href="' . BASE_URL . '/invoices.php">Back</a>'
    . '<button class="btn btn-ghost" type="button" data-print>Print</button>';
if ($canEdit) {
    $actions .= '<a class="btn btn-primary" href="' . BASE_URL . '/invoice_form.php?id=' . $id . '">Edit</a>';
}
if ($inv['status'] === 'draft') {
    $actions .= '<form method="post" action="' . BASE_URL . '/invoice_view.php?id=' . $id . '" style="display:inline">' . csrf_field()
        . '<input type="hidden" name="action" value="post"><button class="btn btn-primary" type="submit">Post invoice</button></form>';
}
if (in_array($inv['status'], ['sent', 'partial'], true)) {
    $actions .= '<form method="post" action="' . BASE_URL . '/invoice_view.php?id=' . $id . '" data-confirm="Void this invoice? Journal and stock effects will be reversed." style="display:inline">' . csrf_field()
        . '<input type="hidden" name="action" value="void"><button class="btn btn-danger" type="submit">Void</button></form>';
}

page_header($inv['invoice_no'], 'invoices', $actions,
    'Issued ' . $inv['issue_date'] . ($inv['due_date'] ? ' · due ' . $inv['due_date'] : ''));
?>
<div class="cols-3-1">
  <div>
    <div class="card print-doc">
      <div class="card-body">
        <div style="display:flex;justify-content:space-between;gap:24px;flex-wrap:wrap;margin-bottom:24px">
          <div>
            <div class="label-tag">Sales invoice</div>
            <h2 class="mono" style="margin:2px 0"><?= e($inv['invoice_no']) ?></h2>
            <?= status_badge($inv['status']) ?>
            <?php if ($inv['due_date'] && !in_array($inv['status'], ['paid', 'void', 'draft'], true) && $inv['due_date'] < today()): ?>
              <span class="badge danger">overdue +<?= days_between($inv['due_date'], today()) ?>d</span>
            <?php endif; ?>
          </div>
          <div style="text-align:right;font-size:.875rem">
            <strong><?= e($s['company_name']) ?></strong><br>
            <?= e($s['address'] ?? '') ?><br>
            <?= e(trim(($s['city'] ?? '') . ' ' . ($s['country'] ?? ''))) ?><br>
            <?= e($s['email'] ?? '') ?><br>
            VAT <?= e($s['tax_number'] ?? '—') ?>
          </div>
        </div>

        <div class="dimline">BILL TO</div>
        <div style="font-size:.9rem;margin-bottom:20px">
          <strong><?= e($inv['contact_name']) ?></strong><?= $inv['company'] ? ' · ' . e($inv['company']) : '' ?><br>
          <?= e(trim(($inv['address'] ?? '') . ' ' . ($inv['city'] ?? ''))) ?><br>
          <?= e($inv['country'] ?? '') ?><?= $inv['tax_number'] ? ' · VAT ' . e($inv['tax_number']) : '' ?>
        </div>

        <div class="table-wrap"><table class="grid">
          <thead><tr><th>Description</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Disc %</th><th class="num">Tax %</th><th class="num">Total</th></tr></thead>
          <tbody>
          <?php foreach ($items as $it): ?>
            <tr>
              <td><?= e($it['description']) ?></td>
              <td class="num"><?= num($it['qty'], 3) ?></td>
              <td class="num"><?= money($it['unit_price']) ?></td>
              <td class="num"><?= num($it['discount'], 2) ?></td>
              <td class="num"><?= num($it['tax_rate'], 2) ?></td>
              <td class="num"><?= money($it['line_total']) ?></td>
            </tr>
          <?php endforeach; ?>
            <tr><td colspan="5" style="text-align:right;color:var(--muted)">Subtotal</td><td class="num"><?= money($inv['subtotal']) ?></td></tr>
            <tr><td colspan="5" style="text-align:right;color:var(--muted)">Tax</td><td class="num"><?= money($inv['tax_amount']) ?></td></tr>
            <tr class="total-row"><td colspan="5" style="text-align:right">Total</td><td class="num"><?= money($inv['total']) ?></td></tr>
            <tr><td colspan="5" style="text-align:right;color:var(--muted)">Paid</td><td class="num"><?= money($inv['amount_paid']) ?></td></tr>
            <tr class="total-row"><td colspan="5" style="text-align:right">Balance due</td><td class="num"><strong><?= money($balance) ?></strong></td></tr>
          </tbody>
        </table></div>

        <?php if ($inv['notes']): ?>
          <div class="dimline" style="margin-top:24px">NOTES</div>
          <p style="font-size:.875rem;color:var(--muted);white-space:pre-wrap"><?= e($inv['notes']) ?></p>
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
                  <?= e($parts[0]) ?>:
                  <?= (float) $parts[1] > 0 ? 'DR ' . money($parts[1]) : 'CR ' . money($parts[2]) ?><br>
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

    <?php if (in_array($inv['status'], ['sent', 'partial'], true) && $balance > 0.005): ?>
    <div class="card">
      <div class="card-head"><h3>Record payment</h3></div>
      <div class="card-body">
        <form method="post" action="<?= BASE_URL ?>/invoice_view.php?id=<?= $id ?>">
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
            <input type="text" id="reference" name="reference" placeholder="Transaction ID…">
          </div>
          <button class="btn btn-primary" type="submit" style="width:100%;justify-content:center">Record payment</button>
        </form>
      </div>
    </div>
    <?php elseif ($inv['status'] === 'draft'): ?>
    <div class="card">
      <div class="card-body">
        <p style="font-size:.875rem;color:var(--muted);margin:0 0 12px">Draft — post it to enable payments and stock deduction.</p>
        <form method="post" action="<?= BASE_URL ?>/invoice_view.php?id=<?= $id ?>" data-confirm="Delete this draft invoice?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <button class="btn btn-danger" type="submit" style="width:100%">Delete draft</button>
        </form>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php page_footer(); ?>
