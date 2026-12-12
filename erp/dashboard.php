<?php
require_once __DIR__ . '/lib/posting.php';

$user = require_login();

$s = settings();
$today = today();
$monthStart = date('Y-m-01');
$prevMonthStart = date('Y-m-01', strtotime('-1 month'));
$prevMonthEnd = date('Y-m-t', strtotime('-1 month'));

// KPIs
$salesMonth   = (float) (qv("SELECT COALESCE(SUM(total),0) FROM invoices WHERE status <> 'void' AND issue_date >= ?", [$monthStart]) ?? 0);
$salesPrev    = (float) (qv("SELECT COALESCE(SUM(total),0) FROM invoices WHERE status <> 'void' AND issue_date BETWEEN ? AND ?", [$prevMonthStart, $prevMonthEnd]) ?? 0);
$receivables  = (float) (qv("SELECT COALESCE(SUM(total - amount_paid),0) FROM invoices WHERE status IN ('sent','partial')") ?? 0);
$payables     = (float) (qv("SELECT COALESCE(SUM(total - amount_paid),0) FROM bills WHERE status IN ('unpaid','partial')") ?? 0);
$cash         = (float) (qv("SELECT COALESCE(SUM(debit - credit),0) FROM journal_lines WHERE account_id IN (?, ?)", [account_id('1000'), account_id('1010')]) ?? 0);
$inventoryVal = (float) (qv("SELECT COALESCE(SUM(t.qty * COALESCE(p.cost_price,0)),0) FROM (SELECT product_id, SUM(qty) qty FROM stock_moves GROUP BY product_id) t JOIN products p ON p.id = t.product_id") ?? 0);
$overdue      = (float) (qv("SELECT COALESCE(SUM(total - amount_paid),0) FROM invoices WHERE status IN ('sent','partial') AND due_date < ?", [$today]) ?? 0);
$lowStock     = (int) (qv("SELECT COUNT(*) FROM (SELECT product_id, SUM(qty) q FROM stock_moves GROUP BY product_id) t JOIN products p ON p.id = t.product_id WHERE p.track_inventory = 1 AND p.active = 1 AND t.q <= p.reorder_level") ?? 0);

// Monthly sales chart, last 7 months
$chart = [];
for ($i = 6; $i >= 0; $i--) {
    $start = date('Y-m-01', strtotime("-$i months"));
    $end = date('Y-m-t', strtotime("-$i months"));
    $v = (float) (qv("SELECT COALESCE(SUM(total),0) FROM invoices WHERE status <> 'void' AND issue_date BETWEEN ? AND ?", [$start, $end]) ?? 0);
    $chart[] = ['label' => date('M', strtotime($start)), 'value' => $v];
}
$maxBar = max(array_column($chart, 'value'));
$maxBar = $maxBar > 0 ? $maxBar : 1;

$recentInvoices = qa("SELECT i.*, c.name AS contact_name FROM invoices i JOIN contacts c ON c.id = i.contact_id ORDER BY i.id DESC LIMIT 6");
$lowStockRows = qa("SELECT p.sku, p.name, p.reorder_level, t.q FROM (SELECT product_id, SUM(qty) q FROM stock_moves GROUP BY product_id) t JOIN products p ON p.id = t.product_id WHERE p.track_inventory = 1 AND p.active = 1 AND t.q <= p.reorder_level ORDER BY (t.q - p.reorder_level) ASC LIMIT 6");
$overdueRows = qa("SELECT i.invoice_no, i.due_date, i.total - i.amount_paid AS due, c.name FROM invoices i JOIN contacts c ON c.id = i.contact_id WHERE i.status IN ('sent','partial') AND i.due_date < ? ORDER BY i.due_date ASC LIMIT 6", [$today]);

$delta = $salesPrev > 0 ? (($salesMonth - $salesPrev) / $salesPrev) * 100 : ($salesMonth > 0 ? 100.0 : 0.0);

page_header('Dashboard', 'dashboard', '', 'Operational overview for ' . date('F Y'));
?>

<div class="kpis">
  <div class="kpi" style="animation-delay:0ms">
    <div class="kpi-label">Sales this month</div>
    <div class="kpi-value"><?= money($salesMonth) ?></div>
    <div class="kpi-note <?= $delta >= 0 ? 'pos' : 'neg' ?>">
      <?= sprintf('%+.1f%%', $delta) ?> vs last month (<?= money($salesPrev) ?>)
    </div>
  </div>
  <div class="kpi" style="animation-delay:80ms">
    <div class="kpi-label">Receivables</div>
    <div class="kpi-value"><?= money($receivables) ?></div>
    <div class="kpi-note <?= $overdue > 0 ? 'neg' : '' ?>"><?= money($overdue) ?> overdue</div>
  </div>
  <div class="kpi" style="animation-delay:160ms">
    <div class="kpi-label">Payables</div>
    <div class="kpi-value"><?= money($payables) ?></div>
    <div class="kpi-note">owed to suppliers</div>
  </div>
  <div class="kpi" style="animation-delay:240ms">
    <div class="kpi-label">Cash + bank</div>
    <div class="kpi-value"><?= money($cash) ?></div>
    <div class="kpi-note">ledger balance</div>
  </div>
  <div class="kpi" style="animation-delay:320ms">
    <div class="kpi-label">Inventory value</div>
    <div class="kpi-value"><?= money($inventoryVal) ?></div>
    <div class="kpi-note <?= $lowStock > 0 ? 'neg' : '' ?>"><?= $lowStock ?> item<?= $lowStock === 1 ? '' : 's' ?> at/below reorder level</div>
  </div>
</div>

<div class="cols-3-1">
  <div class="card">
    <div class="card-head">
      <h3>Sales trend</h3>
      <span class="label-tag">7-month window · <?= $s['currency'] ?></span>
    </div>
    <div class="card-body">
      <div class="bars">
        <?php foreach ($chart as $i => $c): ?>
          <div class="bar-col">
            <div class="bar-val"><?= $c['value'] > 0 ? number_format($c['value'] / 1000, 1) . 'k' : '0' ?></div>
            <div class="bar <?= $i < 6 ? 'alt' : '' ?>" style="height:<?= max(4, (int) round($c['value'] / $maxBar * 120)) ?>px" title="<?= e($c['label']) ?>: <?= money($c['value']) ?>"></div>
            <div class="bar-label"><?= e(strtoupper($c['label'])) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="dimline" style="margin-top:16px">MONTH ◄———— AXIS 0…<?= number_format($maxBar) ?> ————►</div>
    </div>
  </div>

  <div class="card">
    <div class="card-head"><h3>Stock alerts</h3><span class="label-tag"><?= $lowStockRows ? count($lowStockRows) : 0 ?> listed</span></div>
    <div class="card-body tight">
      <?php if (!$lowStockRows): ?>
        <div class="empty" style="padding:32px 16px">
          <p>All tracked items are above their reorder level.</p>
        </div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="grid">
            <thead><tr><th>SKU</th><th>Item</th><th class="num">On hand</th><th class="num">Reorder</th></tr></thead>
            <tbody>
            <?php foreach ($lowStockRows as $r): ?>
              <tr>
                <td class="mono"><?= e($r['sku']) ?></td>
                <td><?= e($r['name']) ?></td>
                <td class="num" style="color:var(--danger)"><?= num($r['q'], 0) ?></td>
                <td class="num"><?= num($r['reorder_level'], 0) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="cols-2">
  <div class="card">
    <div class="card-head">
      <h3>Recent invoices</h3>
      <a class="btn btn-ghost btn-sm" href="<?= BASE_URL ?>/invoices.php">View all</a>
    </div>
    <div class="card-body tight">
      <div class="table-wrap">
        <table class="grid">
          <thead><tr><th>No.</th><th>Customer</th><th class="num">Total</th><th>Status</th></tr></thead>
          <tbody>
          <?php if (!$recentInvoices): ?>
            <tr><td colspan="4" style="text-align:center;color:var(--muted);padding:28px">No invoices yet — <a href="<?= BASE_URL ?>/invoice_form.php">create the first one</a>.</td></tr>
          <?php else: foreach ($recentInvoices as $r): ?>
            <tr>
              <td><a class="mono" href="<?= BASE_URL ?>/invoice_view.php?id=<?= (int) $r['id'] ?>"><?= e($r['invoice_no']) ?></a></td>
              <td><?= e($r['contact_name']) ?></td>
              <td class="num"><?= money($r['total']) ?></td>
              <td><?= status_badge($r['status']) ?></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-head">
      <h3>Overdue invoices</h3>
      <a class="btn btn-ghost btn-sm" href="<?= BASE_URL ?>/payments.php">Record payment</a>
    </div>
    <div class="card-body tight">
      <div class="table-wrap">
        <table class="grid">
          <thead><tr><th>No.</th><th>Customer</th><th class="num">Due</th><th>Days late</th></tr></thead>
          <tbody>
          <?php if (!$overdueRows): ?>
            <tr><td colspan="4" style="text-align:center;color:var(--muted);padding:28px">Nothing overdue. Good standing.</td></tr>
          <?php else: foreach ($overdueRows as $r): ?>
            <tr>
              <td class="mono"><?= e($r['invoice_no']) ?></td>
              <td><?= e($r['name']) ?></td>
              <td class="num"><?= money($r['due']) ?></td>
              <td><span class="badge danger"><?= days_between($r['due_date'], $today) ?>d</span></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php page_footer(); ?>
