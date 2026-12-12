<?php
require_once __DIR__ . '/lib/posting.php';
require_role([]);

require_login();

$page = max(1, (int) ($_GET['page'] ?? 1));
$per = 50;
$offset = ($page - 1) * $per;

$product = (int) ($_GET['product_id'] ?? 0);
$where = '1=1'; $params = [];
if ($product) { $where .= ' AND m.product_id = ?'; $params[] = $product; }

$total = (int) (qv("SELECT COUNT(*) FROM stock_moves m WHERE $where", $params) ?? 0);
$rows = qa("SELECT m.*, p.sku, p.name, p.unit, u.full_name
    FROM stock_moves m
    JOIN products p ON p.id = m.product_id
    LEFT JOIN users u ON u.id = m.created_by
    WHERE $where
    ORDER BY m.id DESC LIMIT $per OFFSET $offset", $params);
$pages = max(1, (int) ceil($total / $per));

$prod = $product ? qr('SELECT * FROM products WHERE id = ?', [$product]) : null;
$onHand = $product ? stock_on_hand($product) : null;

$refLabel = function (?string $refType, $refId): string {
    if (!$refType || !$refId) return '—';
    $map = [
        'invoice'     => ['invoices', 'invoice_no', 'invoice_view.php'],
        'receipt'     => ['receipts', 'receipt_no', 'purchase_orders.php'],
        'adjustment'  => ['stock_adjustments', 'adjustment_no', 'adjustments.php'],
        'product'     => ['products', 'sku', 'products.php'],
    ];
    if (!isset($map[$refType])) return e($refType) . ' #' . (int) $refId;
    [$t, $c, $href] = $map[$refType];
    $no = qv("SELECT $c FROM $t WHERE id = ?", [$refId]);
    if (!$no) return e($refType) . ' #' . (int) $refId;
    return '<a class="mono" href="' . BASE_URL . '/' . $href . '?id=' . (int) $refId . '">' . e((string) $no) . '</a>';
};

page_header('Stock movements', 'inventory',
    '<a class="btn btn-ghost" href="' . BASE_URL . '/inventory.php">Stock levels</a>'
    . '<a class="btn btn-ghost" href="' . BASE_URL . '/adjustments.php">Adjustments</a>'
    . ($prod ? '<a class="btn btn-primary" href="' . BASE_URL . '/adjustments.php?action=new">+ Adjust this item</a>' : ''),
    $prod ? $prod['sku'] . ' · ' . $prod['name'] . ' · on hand: ' . num($onHand, 0) . ' ' . $prod['unit'] : 'Every stock in and out, newest first');
?>

<div class="card">
  <div class="card-body">
    <form class="filters" method="get">
      <div class="field" style="flex:1;min-width:240px">
        <label for="product_id">Product</label>
        <select id="product_id" name="product_id" onchange="this.form.submit()">
          <option value="0">All products</option>
          <?php foreach (qa('SELECT id, sku, name FROM products WHERE active = 1 AND track_inventory = 1 ORDER BY name') as $p): ?>
            <option value="<?= (int) $p['id'] ?>" <?= $product === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['sku']) ?> — <?= e($p['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="btn btn-ghost" type="submit">Apply</button>
    </form>

    <div class="table-wrap">
      <table class="grid">
        <thead><tr><th>When</th><th>SKU</th><th>Item</th><th class="num">Qty Δ</th><th>Reason</th><th>Reference</th><th>Note</th><th>By</th></tr></thead>
        <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="8"><div class="empty">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1"><path d="M12 20V4M4 12h16"/></svg>
            <p>No stock movements recorded yet.</p>
          </div></td></tr>
        <?php else: foreach ($rows as $r): ?>
          <tr>
            <td class="mono" style="white-space:nowrap"><?= e(date('Y-m-d H:i', strtotime($r['created_at']))) ?></td>
            <td class="mono"><?= e($r['sku']) ?></td>
            <td><?= e($r['name']) ?></td>
            <td class="num">
              <?php $q = (float) $r['qty']; ?>
              <span style="color:<?= $q >= 0 ? 'var(--ok)' : 'var(--danger)' ?>"><?= $q >= 0 ? '+' : '' ?><?= num($q, 0) ?></span>
            </td>
            <td><span class="badge"><?= e($r['reason']) ?></span></td>
            <td><?= $refLabel($r['ref_type'], $r['ref_id']) ?></td>
            <td style="color:var(--muted);font-size:.8rem"><?= e($r['note'] ?? '—') ?></td>
            <td><?= e($r['full_name'] ?? '—') ?></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

    <?php if ($pages > 1): ?>
      <div style="display:flex;gap:6px;align-items:center;margin-top:16px;flex-wrap:wrap">
        <span class="label-tag">Page <?= $page ?> / <?= $pages ?> · <?= $total ?> rows</span>
        <?php for ($i = max(1, $page - 3); $i <= min($pages, $page + 3); $i++): ?>
          <a class="btn <?= $i === $page ? 'btn-primary' : 'btn-ghost' ?> btn-sm"
             href="?page=<?= $i ?><?= $product ? '&product_id=' . $product : '' ?>"><?= $i ?></a>
        <?php endfor; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php page_footer(); ?>
