<?php
require_once __DIR__ . '/lib/forms.php';
require_role([]);

$u = require_login();
$s = settings();

// ------------------------------------------------------------- actions ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'save') {
        $contactId = (int) ($_POST['contact_id'] ?? 0);
        [$items, $sub, $tax, $total] = parse_items($_POST['items'] ?? []);
        $errors = [];
        if (!$contactId) $errors[] = 'Customer is required.';
        if (!$items) $errors[] = 'Add at least one line.';
        if ($errors) {
            flash('error', implode(' ', $errors));
        } else {
            $issue = post_date('issue_date', today());
            $valid = post_date('valid_until');
            $notes = trim($_POST['notes'] ?? '') ?: null;
            if ($id) {
                $q = qr('SELECT quote_no, status FROM quotes WHERE id = ?', [$id]);
                if (!$q) { http_response_code(404); exit('Quote not found.'); }
                if (in_array($q['status'], ['converted', 'void'], true)) {
                    flash('error', 'Converted or void quotes are locked.');
                    redirect(BASE_URL . '/quotes.php');
                }
                tx(function () use ($id, $contactId, $issue, $valid, $notes, $sub, $tax, $total, $items) {
                    qx('UPDATE quotes SET contact_id=?, issue_date=?, valid_until=?, notes=?, subtotal=?, tax_amount=?, total=? WHERE id=?',
                        [$contactId, $issue, $valid, $notes, $sub, $tax, $total, $id]);
                    qx('DELETE FROM quote_items WHERE quote_id = ?', [$id]);
                    foreach ($items as $it) {
                        qx('INSERT INTO quote_items (quote_id, product_id, description, qty, unit_price, discount, tax_rate, line_total) VALUES (?,?,?,?,?,?,?,?)',
                            [$id, $it['product_id'], $it['description'], $it['qty'], $it['unit_price'], $it['discount'], $it['tax_rate'], $it['line_total']]);
                    }
                });
                audit('quote.update', 'id=' . $id);
                flash('success', 'Quote updated.');
            } else {
                $id = tx(function () use ($contactId, $issue, $valid, $notes, $sub, $tax, $total, $items) {
                    $no = next_doc_no('quote');
                    $qid = qi('INSERT INTO quotes (quote_no, contact_id, issue_date, valid_until, subtotal, tax_amount, total, notes, created_by) VALUES (?,?,?,?,?,?,?,?,?)',
                        [$no, $contactId, $issue, $valid, $notes, $sub, $tax, $total, $_SESSION['user_id']]);
                    foreach ($items as $it) {
                        qx('INSERT INTO quote_items (quote_id, product_id, description, qty, unit_price, discount, tax_rate, line_total) VALUES (?,?,?,?,?,?,?,?)',
                            [$qid, $it['product_id'], $it['description'], $it['qty'], $it['unit_price'], $it['discount'], $it['tax_rate'], $it['line_total']]);
                    }
                    return $qid;
                });
                audit('quote.create', 'id=' . $id);
                flash('success', 'Quote created.');
            }
            redirect(BASE_URL . '/quote_view.php?id=' . $id);
        }
    }

    if ($action === 'status' && $id) {
        $status = in_array($_POST['status'] ?? '', ['draft', 'sent', 'accepted', 'rejected', 'void'], true) ? $_POST['status'] : 'draft';
        $q = qr('SELECT status FROM quotes WHERE id = ?', [$id]);
        if ($q && !in_array($q['status'], ['converted', 'void'], true)) {
            qx('UPDATE quotes SET status = ? WHERE id = ?', [$status, $id]);
            flash('success', 'Quote marked ' . $status . '.');
        }
        redirect(BASE_URL . '/quote_view.php?id=' . $id);
    }

    if ($action === 'convert' && $id) {
        // Quote → invoice. Copies lines, marks quote converted.
        $q = qr('SELECT * FROM quotes WHERE id = ?', [$id]);
        if (!$q || in_array($q['status'], ['converted', 'void'], true)) {
            flash('error', 'This quote cannot be converted.');
            redirect(BASE_URL . '/quotes.php');
        }
        $invoiceId = tx(function () use ($q) {
            $no = next_doc_no('invoice');
            $due = date('Y-m-d', strtotime($q['issue_date'] . ' +' . (int) qr('SELECT payment_terms_days FROM contacts WHERE id = ?', [$q['contact_id']])['payment_terms_days'] . ' days'));
            $iid = qi('INSERT INTO invoices (invoice_no, quote_id, contact_id, issue_date, due_date, status, subtotal, tax_amount, total, notes, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                [$no, $q['id'], $q['contact_id'], today(), $due, 'draft', $q['subtotal'], $q['tax_amount'], $q['total'], $q['notes'], $_SESSION['user_id']]);
            foreach (qa('SELECT * FROM quote_items WHERE quote_id = ?', [$q['id']]) as $it) {
                $cost = $it['product_id'] ? (float) (qv('SELECT cost_price FROM products WHERE id = ?', [$it['product_id']]) ?? 0) : 0;
                qx('INSERT INTO invoice_items (invoice_id, product_id, description, qty, unit_price, discount, tax_rate, cost_price, line_total) VALUES (?,?,?,?,?,?,?,?,?)',
                    [$iid, $it['product_id'], $it['description'], $it['qty'], $it['unit_price'], $it['discount'], $it['tax_rate'], $cost, $it['line_total']]);
            }
            qx('UPDATE quotes SET status = "converted" WHERE id = ?', [$q['id']]);
            return $iid;
        });
        audit('quote.convert', 'quote=' . $id . ' invoice=' . $invoiceId);
        flash('success', 'Quote converted to draft invoice.');
        redirect(BASE_URL . '/invoice_form.php?id=' . $invoiceId);
    }
}

// ------------------------------------------------------------- list ------
$mode = $_GET['action'] ?? 'list';
if ($mode === 'list') {
    $status = $_GET['status'] ?? '';
    $where = '1=1'; $params = [];
    if (in_array($status, ['draft', 'sent', 'accepted', 'rejected', 'converted', 'void'], true)) {
        $where = 'q.status = ?'; $params[] = $status;
    }
    $rows = qa("SELECT q.*, c.name AS contact_name FROM quotes q JOIN contacts c ON c.id = q.contact_id WHERE $where ORDER BY q.id DESC LIMIT 200", $params);

    page_header('Quotes', 'quotes',
        '<a class="btn btn-primary" href="' . BASE_URL . '/quotes.php?action=new">+ New quote</a>',
        'Proposals to customers');
    ?>
    <div class="card">
      <div class="card-body">
        <form class="filters" method="get">
          <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status" onchange="this.form.submit()">
              <option value="">All</option>
              <?php foreach (['draft', 'sent', 'accepted', 'rejected', 'converted', 'void'] as $st): ?>
                <option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </form>
        <div class="table-wrap"><table class="grid">
          <thead><tr><th>No.</th><th>Customer</th><th>Issued</th><th>Valid until</th><th class="num">Total</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="7"><div class="empty">
              <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6"/></svg>
              <p>No quotes yet.</p><a class="btn btn-primary" href="<?= BASE_URL ?>/quotes.php?action=new">+ New quote</a>
            </div></td></tr>
          <?php else: foreach ($rows as $r): ?>
            <tr>
              <td><a class="mono" href="<?= BASE_URL ?>/quote_view.php?id=<?= (int) $r['id'] ?>"><?= e($r['quote_no']) ?></a></td>
              <td><?= e($r['contact_name']) ?></td>
              <td class="mono"><?= e($r['issue_date']) ?></td>
              <td class="mono"><?= e($r['valid_until'] ?? '—') ?></td>
              <td class="num"><?= money($r['total']) ?></td>
              <td><?= status_badge($r['status']) ?></td>
              <td class="num"><a class="btn btn-ghost btn-sm" href="<?= BASE_URL ?>/quote_view.php?id=<?= (int) $r['id'] ?>">Open</a></td>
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
$q = $id ? qr('SELECT * FROM quotes WHERE id = ?', [$id]) : null;
if ($id && !$q) { http_response_code(404); exit('Quote not found.'); }
if ($q && in_array($q['status'], ['converted', 'void'], true)) {
    flash('error', 'This quote is locked (' . $q['status'] . ').');
    redirect(BASE_URL . '/quote_view.php?id=' . $id);
}
$items = $id ? qa('SELECT * FROM quote_items WHERE quote_id = ?', [$id]) : [];
$fromContact = (int) ($_GET['contact_id'] ?? ($q['contact_id'] ?? 0)) ?: null;

page_header($q ? 'Edit ' . $q['quote_no'] : 'New quote', 'quotes',
    '<a class="btn btn-ghost" href="' . BASE_URL . '/quotes.php">Back</a>',
    $q ? 'Revise an open quote' : 'Draft a customer proposal');
?>
<form method="post" action="<?= BASE_URL ?>/quotes.php">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <?php if ($id): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>

  <div class="card">
    <div class="card-body">
      <div class="form-grid">
        <div class="field">
          <label for="contact_id">Customer <span class="req">*</span></label>
          <select id="contact_id" name="contact_id" required><?= contact_options('customer', $fromContact) ?></select>
        </div>
        <div class="field">
          <label for="issue_date">Issue date</label>
          <input type="date" id="issue_date" name="issue_date" class="mono" value="<?= e($q['issue_date'] ?? today()) ?>">
        </div>
        <div class="field">
          <label for="valid_until">Valid until</label>
          <input type="date" id="valid_until" name="valid_until" class="mono" value="<?= e($q['valid_until'] ?? date('Y-m-d', strtotime('+30 days'))) ?>">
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
        <textarea id="notes" name="notes"><?= e($q['notes'] ?? '') ?></textarea>
      </div>
    </div>
  </div>

  <div class="form-row-actions">
    <button class="btn btn-primary" type="submit"><?= $id ? 'Save quote' : 'Create quote' ?></button>
    <a class="btn btn-ghost" href="<?= BASE_URL ?>/quotes.php">Cancel</a>
  </div>
</form>
<?php page_footer(); ?>
