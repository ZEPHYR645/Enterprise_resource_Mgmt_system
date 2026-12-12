<?php
require_once __DIR__ . '/lib/forms.php';
require_role([]);

require_login();

$status = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';

$where = ['1=1']; $params = [];
if (in_array($status, ['draft', 'sent', 'partial', 'paid', 'void'], true)) { $where[] = 'i.status = ?'; $params[] = $status; }
if ($q !== '') { $where[] = '(i.invoice_no LIKE ? OR c.name LIKE ?)'; array_push($params, "%$q%", "%$q%"); }
if ($from) { $where[] = 'i.issue_date >= ?'; $params[] = $from; }
if ($to) { $where[] = 'i.issue_date <= ?'; $params[] = $to; }

$rows = qa('SELECT i.*, c.name AS contact_name,
    DATEDIFF(CASE WHEN i.due_date IS NULL THEN i.issue_date ELSE i.due_date END, CURDATE()) AS days_left
    FROM invoices i JOIN contacts c ON c.id = i.contact_id
    WHERE ' . implode(' AND ', $where) . ' ORDER BY i.id DESC LIMIT 300', $params);

$totals = ['count' => count($rows), 'total' => 0.0, 'due' => 0.0];
foreach ($rows as $r) {
    if ($r['status'] !== 'void') {
        $totals['total'] += (float) $r['total'];
        $totals['due'] += (float) $r['total'] - (float) $r['amount_paid'];
    }
}

page_header('Invoices', 'invoices',
    '<a class="btn btn-ghost" href="' . BASE_URL . '/payments.php">Payments</a>'
    . '<a class="btn btn-primary" href="' . BASE_URL . '/invoice_form.php">+ New invoice</a>',
    'Customer billing');
?>
<div class="kpis">
  <div class="kpi"><div class="kpi-label">Invoices shown</div><div class="kpi-value"><?= $totals['count'] ?></div></div>
  <div class="kpi" style="animation-delay:80ms"><div class="kpi-label">Gross total</div><div class="kpi-value"><?= money($totals['total']) ?></div></div>
  <div class="kpi" style="animation-delay:160ms"><div class="kpi-label">Outstanding</div><div class="kpi-value" style="color:<?= $totals['due'] > 0.005 ? 'var(--danger)' : 'inherit' ?>"><?= money($totals['due']) ?></div></div>
</div>

<div class="card">
  <div class="card-body">
    <form class="filters" method="get">
      <div class="field" style="flex:1;min-width:200px">
        <label for="q">Search</label>
        <input type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="Invoice no. or customer…">
      </div>
      <div class="field">
        <label for="status">Status</label>
        <select id="status" name="status">
          <option value="">All</option>
          <?php foreach (['draft', 'sent', 'partial', 'paid', 'void'] as $st): ?>
            <option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label for="from">From</label><input type="date" id="from" name="from" class="mono" value="<?= e($from) ?>"></div>
      <div class="field"><label for="to">To</label><input type="date" id="to" name="to" class="mono" value="<?= e($to) ?>"></div>
      <button class="btn btn-ghost" type="submit">Filter</button>
    </form>

    <div class="table-wrap"><table class="grid">
      <thead><tr><th>No.</th><th>Customer</th><th>Issued</th><th>Due</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Balance</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="9"><div class="empty">
          <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M9 15l2 2 4-4"/></svg>
          <p>No invoices match. Create the first one.</p>
          <a class="btn btn-primary" href="<?= BASE_URL ?>/invoice_form.php">+ New invoice</a>
        </div></td></tr>
      <?php else: foreach ($rows as $r):
        $balance = (float) $r['total'] - (float) $r['amount_paid'];
        $overdue = !in_array($r['status'], ['paid', 'void', 'draft'], true) && $r['due_date'] && $r['due_date'] < today();
      ?>
        <tr>
          <td><a class="mono" href="<?= BASE_URL ?>/invoice_view.php?id=<?= (int) $r['id'] ?>"><?= e($r['invoice_no']) ?></a></td>
          <td><?= e($r['contact_name']) ?></td>
          <td class="mono"><?= e($r['issue_date']) ?></td>
          <td class="mono">
            <?= e($r['due_date'] ?? '—') ?>
            <?php if ($overdue): ?><span class="badge danger">+<?= days_between($r['due_date'], today()) ?>d</span><?php endif; ?>
          </td>
          <td class="num"><?= money($r['total']) ?></td>
          <td class="num"><?= money($r['amount_paid']) ?></td>
          <td class="num"><?= $balance > 0.005 ? '<strong>' . money($balance) . '</strong>' : money($balance) ?></td>
          <td><?= status_badge($r['status']) ?></td>
          <td class="num"><a class="btn btn-ghost btn-sm" href="<?= BASE_URL ?>/invoice_view.php?id=<?= (int) $r['id'] ?>">Open</a></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </div>
</div>
<?php page_footer(); ?>
