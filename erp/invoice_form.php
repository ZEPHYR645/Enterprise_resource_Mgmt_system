<?php
require_once __DIR__ . '/lib/forms.php';
require_once __DIR__ . '/lib/invoice_fx.php';
require_role([]);

$u = require_login();
$s = settings();
$id = (int) ($_GET['id'] ?? 0);
$errors = [];

$inv = $id ? qr('SELECT * FROM invoices WHERE id = ?', [$id]) : null;
if ($id && !$inv) { http_response_code(404); exit('Invoice not found.'); }
if ($inv && $inv['status'] === 'void') { flash('error', 'Void invoices are locked.'); redirect(BASE_URL . '/invoices.php'); }
if ($inv && (float) $inv['amount_paid'] > 0.005) { flash('error', 'This invoice has payments — create a credit note manually or contact support.'); redirect(BASE_URL . '/invoice_view.php?id=' . $id); }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    csrf_check();
    $contactId = (int) ($_POST['contact_id'] ?? 0);
    [$items, $sub, $tax, $total] = parse_items($_POST['items'] ?? []);
    $post = ($_POST['post'] ?? '') === '1';

    if (!$contactId) $errors[] = 'Customer is required.';
    if (!$items) $errors[] = 'Add at least one line.';

    if (!$errors) {
        $issue = post_date('issue_date', today());
        $due = post_date('due_date');
        $notes = trim($_POST['notes'] ?? '') ?: null;

        try {
            $id = tx(function () use ($id, $contactId, $issue, $due, $notes, $sub, $tax, $total, $items, $post, $u) {
                if ($id) {
                    $old = qr('SELECT * FROM invoices WHERE id = ?', [$id]);
                    qx('UPDATE invoices SET contact_id=?, issue_date=?, due_date=?, subtotal=?, tax_amount=?, total=? WHERE id=?',
                        [$contactId, $issue, $due, $sub, $tax, $total, $id]);
                    qx('DELETE FROM invoice_items WHERE invoice_id = ?', [$id]);
                } else {
                    $no = next_doc_no('invoice');
                    $id = qi('INSERT INTO invoices (invoice_no, contact_id, issue_date, due_date, status, subtotal, tax_amount, total, notes, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)',
                        [$no, $contactId, $issue, $due, 'draft', $sub, $tax, $total, $notes, $u['id']]);
                }
                if ($notes !== null) qx('UPDATE invoices SET notes = ? WHERE id = ?', [$notes, $id]);
                foreach ($items as $it) {
                    $cost = $it['product_id'] ? (float) (qv('SELECT cost_price FROM products WHERE id = ?', [$it['product_id']]) ?? 0) : 0;
                    qx('INSERT INTO invoice_items (invoice_id, product_id, description, qty, unit_price, discount, tax_rate, cost_price, line_total) VALUES (?,?,?,?,?,?,?,?,?)',
                        [$id, $it['product_id'], $it['description'], $it['qty'], $it['unit_price'], $it['discount'], $it['tax_rate'], $cost, $it['line_total']]);
                }
                if ($post) {
                    invoice_post_effects($id, $issue);
                    qx('UPDATE invoices SET status = "sent" WHERE id = ?', [$id]);
                }
                return $id;
            });
            audit($post ? 'invoice.post' : 'invoice.save', 'id=' . $id);
            flash('success', $post ? 'Invoice posted — journal written, stock deducted.' : 'Invoice saved as draft.');
            redirect(BASE_URL . '/invoice_view.php?id=' . $id);
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
    $inv = $id ? qr('SELECT * FROM invoices WHERE id = ?', [$id]) : $inv;
}

// ------------------------------------------------------------------ form --
$items = [];
if ($id) {
    $items = qa('SELECT * FROM invoice_items WHERE invoice_id = ?', [$id]);
} elseif (!empty($_GET['from_quote'])) {
    // Prefill from an accepted quote.
    $qq = qr('SELECT * FROM quotes WHERE id = ?', [(int) $_GET['from_quote']]);
    if ($qq) {
        $contactPrefill = (int) $qq['contact_id'];
        $dueDefault = date('Y-m-d', strtotime(today() . ' +' . (int) (qr('SELECT payment_terms_days FROM contacts WHERE id = ?', [$contactPrefill])['payment_terms_days'] ?? 30) . ' days'));
        $items = qa('SELECT * FROM quote_items WHERE quote_id = ?', [$qq['id']]);
        foreach ($items as $k => $it) {
            $items[$k]['cost_price'] = $it['product_id'] ? (float) (qv('SELECT cost_price FROM products WHERE id = ?', [$it['product_id']]) ?? 0) : 0;
        }
    }
} else {
    $contactPrefill = (int) ($_GET['contact_id'] ?? 0) ?: null;
}

$contactPrefill = $contactPrefill ?? ($inv['contact_id'] ?? null);
$dueDefault = $dueDefault ?? ($inv['due_date'] ?? date('Y-m-d', strtotime(today() . ' +30 days')));

page_header($id ? 'Edit ' . $inv['invoice_no'] : 'New invoice', 'invoices',
    '<a class="btn btn-ghost" href="' . BASE_URL . '/invoices.php">Back</a>',
    $id ? 'Revise before posting' : 'Post to ledger on save, or keep as draft');
?>
<form method="post" action="<?= BASE_URL ?>/invoice_form.php<?= $id ? '?id=' . $id : '' ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">

  <div class="card">
    <div class="card-body">
      <?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
      <div class="form-grid">
        <div class="field">
          <label for="contact_id">Customer <span class="req">*</span></label>
          <select id="contact_id" name="contact_id" required><?= contact_options('customer', $contactPrefill) ?></select>
        </div>
        <div class="field">
          <label for="issue_date">Issue date</label>
          <input type="date" id="issue_date" name="issue_date" class="mono" value="<?= e($inv['issue_date'] ?? today()) ?>">
        </div>
        <div class="field">
          <label for="due_date">Due date</label>
          <input type="date" id="due_date" name="due_date" class="mono" value="<?= e($dueDefault) ?>">
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-head"><h3>Line items</h3></div>
    <div class="card-body">
      <?php items_table($items); ?>
      <div class="field" style="margin-top:8px">
        <label for="notes">Notes</label>
        <textarea id="notes" name="notes"><?= e($inv['notes'] ?? '') ?></textarea>
      </div>
    </div>
  </div>

  <div class="form-row-actions">
    <button class="btn btn-primary" type="submit" name="post" value="1">Save &amp; post</button>
    <button class="btn btn-ghost" type="submit" name="post" value="0">Save as draft</button>
    <a class="btn btn-ghost" href="<?= BASE_URL ?>/invoices.php">Cancel</a>
  </div>
  <p style="color:var(--muted);font-size:.8rem;margin-top:10px">
    Posting writes the journal entry (A/R vs Sales + Tax), records COGS, deducts stock, and sets status to <em>sent</em>.
    Drafts post nothing.
  </p>
</form>
<?php page_footer(); ?>
