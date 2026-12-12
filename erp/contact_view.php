<?php
require_once __DIR__ . '/lib/posting.php';
require_role([]);

$id = (int) ($_GET['id'] ?? 0);
$c = $id ? qr('SELECT * FROM contacts WHERE id = ?', [$id]) : null;
if (!$c) { http_response_code(404); exit('Contact not found.'); }

$invoices = qa('SELECT * FROM invoices WHERE contact_id = ? ORDER BY issue_date DESC, id DESC LIMIT 15', [$id]);
$bills = qa('SELECT * FROM bills WHERE contact_id = ? ORDER BY bill_date DESC, id DESC LIMIT 15', [$id]);
$quotes = qa('SELECT * FROM quotes WHERE contact_id = ? ORDER BY issue_date DESC, id DESC LIMIT 10', [$id]);
$balance = (float) (qv('SELECT COALESCE(SUM(total - amount_paid),0) FROM invoices WHERE contact_id = ? AND status IN ("sent","partial")', [$id]) ?? 0);
$payable = (float) (qv('SELECT COALESCE(SUM(total - amount_paid),0) FROM bills WHERE contact_id = ? AND status IN ("unpaid","partial")', [$id]) ?? 0);

page_header($c['name'], 'contacts',
    '<a class="btn btn-ghost" href="' . BASE_URL . '/contacts.php">Back</a>'
    . '<a class="btn btn-primary" href="' . BASE_URL . '/contacts.php?action=edit&id=' . $id . '">Edit</a>',
    ($c['company'] ? $c['company'] . ' · ' : '') . strtoupper($c['type']));
?>
<div class="cols-3-1">
  <div>
    <div class="card">
      <div class="card-head"><h3>Invoices</h3><span class="label-tag"><?= count($invoices) ?> recent</span></div>
      <div class="card-body tight">
        <div class="table-wrap"><table class="grid">
          <thead><tr><th>No.</th><th>Date</th><th>Due</th><th class="num">Total</th><th class="num">Balance</th><th>Status</th></tr></thead>
          <tbody>
          <?php if (!$invoices): ?><tr><td colspan="6" style="color:var(--muted)">No invoices.</td></tr><?php else: foreach ($invoices as $r): ?>
            <tr>
              <td><a class="mono" href="<?= BASE_URL ?>/invoice_view.php?id=<?= (int) $r['id'] ?>"><?= e($r['invoice_no']) ?></a></td>
              <td class="mono"><?= e($r['issue_date']) ?></td>
              <td class="mono"><?= e($r['due_date'] ?? '—') ?></td>
              <td class="num"><?= money($r['total']) ?></td>
              <td class="num"><?= money((float) $r['total'] - (float) $r['amount_paid']) ?></td>
              <td><?= status_badge($r['status']) ?></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table></div>
      </div>
    </div>

    <?php if ($c['type'] !== 'customer'): ?>
    <div class="card">
      <div class="card-head"><h3>Bills</h3></div>
      <div class="card-body tight">
        <div class="table-wrap"><table class="grid">
          <thead><tr><th>No.</th><th>Date</th><th class="num">Total</th><th>Status</th></tr></thead>
          <tbody>
          <?php if (!$bills): ?><tr><td colspan="4" style="color:var(--muted)">No bills.</td></tr><?php else: foreach ($bills as $r): ?>
            <tr>
              <td><a class="mono" href="<?= BASE_URL ?>/bill_view.php?id=<?= (int) $r['id'] ?>"><?= e($r['bill_no']) ?></a></td>
              <td class="mono"><?= e($r['bill_date']) ?></td>
              <td class="num"><?= money($r['total']) ?></td>
              <td><?= status_badge($r['status']) ?></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table></div>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <div>
    <div class="card">
      <div class="card-head"><h3>Details</h3></div>
      <div class="card-body">
        <table class="grid" style="font-size:.85rem">
          <tbody>
            <tr><td style="color:var(--muted)">Type</td><td><?= e($c['type']) ?></td></tr>
            <tr><td style="color:var(--muted)">Email</td><td><?= e($c['email'] ?? '—') ?></td></tr>
            <tr><td style="color:var(--muted)">Phone</td><td><?= e($c['phone'] ?? '—') ?></td></tr>
            <tr><td style="color:var(--muted)">Address</td><td><?= e(trim(($c['address'] ?? '') . ' ' . ($c['city'] ?? ''))) ?: '—' ?></td></tr>
            <tr><td style="color:var(--muted)">Country</td><td><?= e($c['country'] ?? '—') ?></td></tr>
            <tr><td style="color:var(--muted)">Tax no.</td><td class="mono"><?= e($c['tax_number'] ?? '—') ?></td></tr>
            <tr><td style="color:var(--muted)">Terms</td><td><?= (int) $c['payment_terms_days'] ?> days</td></tr>
            <tr><td style="color:var(--muted)">Status</td><td><?= $c['active'] ? '<span class="badge ok">active</span>' : '<span class="badge">inactive</span>' ?></td></tr>
          </tbody>
        </table>
      </div>
    </div>
    <div class="card">
      <div class="card-head"><h3>Balances</h3></div>
      <div class="card-body">
        <div class="kpi" style="box-shadow:none;margin-bottom:12px">
          <div class="kpi-label">They owe you</div>
          <div class="kpi-value" style="color:<?= $balance > 0 ? 'var(--danger)' : 'inherit' ?>"><?= money($balance) ?></div>
        </div>
        <div class="kpi" style="box-shadow:none">
          <div class="kpi-label">You owe them</div>
          <div class="kpi-value"><?= money($payable) ?></div>
        </div>
      </div>
    </div>
    <?php if ($quotes): ?>
    <div class="card">
      <div class="card-head"><h3>Recent quotes</h3></div>
      <div class="card-body tight">
        <table class="grid">
          <tbody>
          <?php foreach ($quotes as $r): ?>
            <tr>
              <td><a class="mono" href="<?= BASE_URL ?>/quote_view.php?id=<?= (int) $r['id'] ?>"><?= e($r['quote_no']) ?></a></td>
              <td class="num"><?= money($r['total']) ?></td>
              <td><?= status_badge($r['status']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
    <form method="post" action="<?= BASE_URL ?>/contacts.php" data-confirm="Delete <?= e($c['name']) ?>? Documents on file prevent deletion.">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="id" value="<?= $id ?>">
      <button class="btn btn-danger" type="submit" style="width:100%">Delete contact</button>
    </form>
  </div>
</div>
<?php page_footer(); ?>
