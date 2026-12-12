<?php
require_once __DIR__ . '/lib/forms.php';
require_role([]);

require_login();

$dir = $_GET['direction'] ?? '';
$where = '1=1'; $params = [];
if (in_array($dir, ['inbound', 'outbound'], true)) { $where = 'p.direction = ?'; $params[] = $dir; }

$rows = qa("SELECT p.*, c.name AS contact_name,
    CASE p.ref_type WHEN 'invoice' THEN (SELECT invoice_no FROM invoices WHERE id = p.ref_id)
                    WHEN 'bill' THEN (SELECT bill_no FROM bills WHERE id = p.ref_id) END AS doc_no,
    CASE p.ref_type WHEN 'invoice' THEN 'invoice_view.php' WHEN 'bill' THEN 'bill_view.php' END AS doc_href,
    u.full_name
    FROM payments p
    JOIN contacts c ON c.id = p.contact_id
    LEFT JOIN users u ON u.id = p.created_by
    WHERE $where ORDER BY p.payment_date DESC, p.id DESC LIMIT 300", $params);

$inTotal = 0.0; $outTotal = 0.0;
foreach ($rows as $r) {
    if ($r['direction'] === 'inbound') $inTotal += (float) $r['amount'];
    else $outTotal += (float) $r['amount'];
}

page_header('Payments', 'payments',
    '<a class="btn btn-ghost" href="' . BASE_URL . '/invoices.php">Invoices</a>'
    . '<a class="btn btn-ghost" href="' . BASE_URL . '/bills.php">Bills</a>',
    'All cash in and out. Record payments from an invoice or bill page.');
?>
<div class="kpis">
  <div class="kpi"><div class="kpi-label">Received (shown)</div><div class="kpi-value" style="color:var(--ok)"><?= money($inTotal) ?></div></div>
  <div class="kpi" style="animation-delay:80ms"><div class="kpi-label">Paid out (shown)</div><div class="kpi-value" style="color:var(--danger)"><?= money($outTotal) ?></div></div>
  <div class="kpi" style="animation-delay:160ms"><div class="kpi-label">Net</div><div class="kpi-value"><?= money($inTotal - $outTotal) ?></div></div>
</div>

<div class="card">
  <div class="card-body">
    <form class="filters" method="get">
      <div class="field">
        <label for="direction">Direction</label>
        <select id="direction" name="direction" onchange="this.form.submit()">
          <option value="">All</option>
          <option value="inbound" <?= $dir === 'inbound' ? 'selected' : '' ?>>Received</option>
          <option value="outbound" <?= $dir === 'outbound' ? 'selected' : '' ?>>Paid out</option>
        </select>
      </div>
    </form>
    <div class="table-wrap"><table class="grid">
      <thead><tr><th>Date</th><th>Direction</th><th>Contact</th><th>Document</th><th>Method</th><th>Reference</th><th class="num">Amount</th><th>By</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="8"><div class="empty">
          <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1"><path d="M2 8h20v12H2zM2 8l2-4h16l2 4M12 12v4"/></svg>
          <p>No payments recorded yet.</p>
          <a class="btn btn-primary" href="<?= BASE_URL ?>/invoices.php">Open invoices to record one</a>
        </div></td></tr>
      <?php else: foreach ($rows as $r): ?>
        <tr>
          <td class="mono"><?= e($r['payment_date']) ?></td>
          <td><span class="badge <?= $r['direction'] === 'inbound' ? 'ok' : 'danger' ?>"><?= $r['direction'] === 'inbound' ? 'in' : 'out' ?></span></td>
          <td><?= e($r['contact_name']) ?></td>
          <td>
            <?php if ($r['doc_no']): ?>
              <a class="mono" href="<?= BASE_URL ?>/<?= e($r['doc_href']) ?>?id=<?= (int) $r['ref_id'] ?>"><?= e($r['doc_no']) ?></a>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td><?= e($r['method']) ?></td>
          <td class="mono" style="font-size:.75rem"><?= e($r['reference'] ?? '—') ?></td>
          <td class="num"><?= money($r['amount']) ?></td>
          <td style="font-size:.8rem;color:var(--muted)"><?= e($r['full_name'] ?? '—') ?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </div>
</div>
<?php page_footer(); ?>
