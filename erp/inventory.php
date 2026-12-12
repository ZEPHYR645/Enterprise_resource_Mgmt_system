<?php
require_once __DIR__ . '/lib/posting.php';
require_role([]);

require_login();

$q = trim($_GET['q'] ?? '');
$filter = $_GET['show'] ?? 'all'; // all | low | out
$where = ['p.active = 1', 'p.track_inventory = 1']; $params = [];
if ($q !== '') { $where[] = '(p.name LIKE ? OR p.sku LIKE ?)'; array_push($params, "%$q%", "%$q%"); }
if ($filter === 'low') { $where[] = 'COALESCE(t.q,0) <= p.reorder_level AND COALESCE(t.q,0) > 0'; }
if ($filter === 'out') { $where[] = 'COALESCE(t.q,0) <= 0'; }

$rows = qa('SELECT p.*, c.name AS cat_name, COALESCE(t.q, 0) AS on_hand, t.last_move
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    LEFT JOIN (SELECT product_id, SUM(qty) q, MAX(created_at) last_move FROM stock_moves GROUP BY product_id) t ON t.product_id = p.id
    WHERE ' . implode(' AND ', $where) . ' ORDER BY p.name', $params);

$totalVal = 0.0;
$allRows = qa('SELECT p.cost_price, COALESCE(t.q,0) q FROM products p
    LEFT JOIN (SELECT product_id, SUM(qty) q FROM stock_moves GROUP BY product_id) t ON t.product_id = p.id
    WHERE p.active = 1 AND p.track_inventory = 1');
foreach ($allRows as $r) $totalVal += (float) $r['q'] * (float) $r['cost_price'];

$lowCount = (int) (qv('SELECT COUNT(*) FROM (SELECT product_id, SUM(qty) q FROM stock_moves GROUP BY product_id) t JOIN products p ON p.id = t.product_id WHERE p.active = 1 AND p.track_inventory = 1 AND t.q <= p.reorder_level') ?? 0);

page_header('Inventory', 'inventory',
    '<a class="btn btn-ghost" href="' . BASE_URL . '/stock_moves.php">Movement log</a>'
    . '<a class="btn btn-ghost" href="' . BASE_URL . '/adjustments.php">Adjustments</a>'
    . '<a class="btn btn-primary" href="' . BASE_URL . '/adjustments.php?action=new">+ Adjust stock</a>',
    'Stock on hand across all tracked SKUs');
?>

<div class="kpis">
  <div class="kpi">
    <div class="kpi-label">Tracked SKUs</div>
    <div class="kpi-value"><?= count($allRows) ?></div>
  </div>
  <div class="kpi" style="animation-delay:80ms">
    <div class="kpi-label">Inventory value (cost)</div>
    <div class="kpi-value"><?= money($totalVal) ?></div>
  </div>
  <div class="kpi" style="animation-delay:160ms">
    <div class="kpi-label">At/below reorder</div>
    <div class="kpi-value" style="color:<?= $lowCount ? 'var(--danger)' : 'inherit' ?>"><?= $lowCount ?></div>
  </div>
</div>

<div class="card">
  <div class="card-body">
    <form class="filters" method="get">
      <div class="field" style="flex:1;min-width:220px">
        <label for="q">Search</label>
        <input type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="Name or SKU…">
      </div>
      <div class="field">
        <label for="show">Show</label>
        <select id="show" name="show">
          <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>All items</option>
          <option value="low" <?= $filter === 'low' ? 'selected' : '' ?>>Low stock</option>
          <option value="out" <?= $filter === 'out' ? 'selected' : '' ?>>Out of stock</option>
        </select>
      </div>
      <button class="btn btn-ghost" type="submit">Filter</button>
    </form>
    <div class="table-wrap">
      <table class="grid">
        <thead><tr><th>SKU</th><th>Item</th><th>Category</th><th class="num">On hand</th><th class="num">Reorder</th><th class="num">Unit cost</th><th class="num">Value</th><th>Last move</th></tr></thead>
        <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="8"><div class="empty">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1"><path d="M20 7 12 3 4 7v10l8 4 8-4V7M4 7l8 4 8-4M12 11v10"/></svg>
            <p>No stock records match this filter.</p>
            <a class="btn btn-primary" href="<?= BASE_URL ?>/products.php?action=new">+ New product</a>
          </div></td></tr>
        <?php else: foreach ($rows as $r): $oh = (float) $r['on_hand']; ?>
          <tr>
            <td class="mono"><?= e($r['sku']) ?></td>
            <td><a href="<?= BASE_URL ?>/stock_moves.php?product_id=<?= (int) $r['id'] ?>"><strong><?= e($r['name']) ?></strong></a></td>
            <td><?= e($r['cat_name'] ?? '—') ?></td>
            <td class="num">
              <?php if ($oh <= 0): ?><span class="badge danger">0</span>
              <?php elseif ($oh <= (float) $r['reorder_level']): ?><span style="color:var(--danger)"><?= num($oh, 0) ?></span>
              <?php else: ?><?= num($oh, 0) ?><?php endif; ?>
            </td>
            <td class="num"><?= num($r['reorder_level'], 0) ?></td>
            <td class="num"><?= money($r['cost_price']) ?></td>
            <td class="num"><?= money($oh * (float) $r['cost_price']) ?></td>
            <td class="mono" style="font-size:.75rem"><?= $r['last_move'] ? e(date('Y-m-d', strtotime($r['last_move']))) : '—' ?></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php page_footer(); ?>
