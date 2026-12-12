<?php
require_once __DIR__ . '/lib/posting.php';
require_role([]);

$u = require_login();
$mode = $_GET['action'] ?? 'list';
$id = (int) ($_GET['id'] ?? 0);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $mode = $_POST['action'] ?? $mode;
    $id = (int) ($_POST['id'] ?? $id);
}

// ---------------------------------------------------------------- save ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mode === 'save') {
    $d = [
        'sku' => strtoupper(trim($_POST['sku'] ?? '')),
        'name' => trim($_POST['name'] ?? ''),
        'category_id' => (int) ($_POST['category_id'] ?? 0) ?: null,
        'unit' => trim($_POST['unit'] ?? 'pcs') ?: 'pcs',
        'cost_price' => round((float) ($_POST['cost_price'] ?? 0), 4),
        'sell_price' => round((float) ($_POST['sell_price'] ?? 0), 4),
        'tax_rate' => $_POST['tax_rate'] === '' ? null : round((float) $_POST['tax_rate'], 2),
        'track_inventory' => isset($_POST['track_inventory']) ? 1 : 0,
        'reorder_level' => (float) ($_POST['reorder_level'] ?? 0),
        'active' => isset($_POST['active']) ? 1 : 0,
    ];
    if ($d['sku'] === '') $errors['sku'] = 'SKU is required.';
    if ($d['name'] === '') $errors['name'] = 'Name is required.';
    $dupe = qr('SELECT id FROM products WHERE sku = ?' . ($id ? ' AND id <> ' . $id : ''), [$d['sku']]);
    if ($dupe) $errors['sku'] = 'That SKU is already in use.';

    if (!$errors) {
        if ($id) {
            qx('UPDATE products SET sku=?, name=?, category_id=?, unit=?, cost_price=?, sell_price=?, tax_rate=?, track_inventory=?, reorder_level=?, active=? WHERE id=?',
                [$d['sku'], $d['name'], $d['category_id'], $d['unit'], $d['cost_price'], $d['sell_price'], $d['tax_rate'], $d['track_inventory'], $d['reorder_level'], $d['active'], $id]);
            audit('product.update', $d['sku']);
        } else {
            $id = qi('INSERT INTO products (sku, name, category_id, unit, cost_price, sell_price, tax_rate, track_inventory, reorder_level, active) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$d['sku'], $d['name'], $d['category_id'], $d['unit'], $d['cost_price'], $d['sell_price'], $d['tax_rate'], $d['track_inventory'], $d['reorder_level'], $d['active']]);
            // Opening stock, if given.
            $open = (float) ($_POST['opening_stock'] ?? 0);
            if ($d['track_inventory'] && $open > 0) {
                stock_move($id, $open, 'opening', 'product', $id, 'Opening stock on install');
                post_journal(today(), 'Opening stock ' . $d['sku'], [['1200', $open * $d['cost_price'], 0], ['3000', 0, $open * $d['cost_price']]]);
            }
            audit('product.create', $d['sku']);
        }
        flash('success', 'Product saved.');
        redirect(BASE_URL . '/products.php');
    }
    $mode = $id ? 'edit' : 'new';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mode === 'delete') {
    $sku = qv('SELECT sku FROM products WHERE id = ?', [$id]);
    $used = (int) (qv('SELECT (SELECT COUNT(*) FROM invoice_items WHERE product_id=?) + (SELECT COUNT(*) FROM bill_items WHERE product_id=?) + (SELECT COUNT(*) FROM stock_moves WHERE product_id=?)', [$id, $id, $id]) ?? 0);
    if ($used > 0) {
        qx('UPDATE products SET active = 0 WHERE id = ?', [$id]);
        flash('success', 'Product has activity on file — deactivated instead of deleted.');
    } else {
        qx('DELETE FROM products WHERE id = ?', [$id]);
        audit('product.delete', (string) $sku);
        flash('success', 'Product deleted.');
    }
    redirect(BASE_URL . '/products.php');
}

// ---------------------------------------------------------------- list ----
if ($mode === 'list' || $mode === 'delete') {
    $q = trim($_GET['q'] ?? '');
    $cat = (int) ($_GET['category_id'] ?? 0);
    $where = ['p.active = 1']; $params = [];
    if ($q !== '') { $where[] = '(p.name LIKE ? OR p.sku LIKE ?)'; array_push($params, "%$q%", "%$q%"); }
    if ($cat) { $where[] = 'p.category_id = ?'; $params[] = $cat; }
    $rows = qa('SELECT p.*, c.name AS cat_name, COALESCE(t.q, 0) AS on_hand
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN (SELECT product_id, SUM(qty) q FROM stock_moves GROUP BY product_id) t ON t.product_id = p.id
        WHERE ' . implode(' AND ', $where) . ' ORDER BY p.name', $params);
    $cats = qa('SELECT * FROM categories ORDER BY name');

    page_header('Products', 'products',
        '<a class="btn btn-primary" href="' . BASE_URL . '/products.php?action=new">+ New product</a>',
        count($rows) . ' active SKUs');
    ?>
    <div class="card">
      <div class="card-body">
        <form class="filters" method="get">
          <div class="field" style="flex:1;min-width:220px">
            <label for="q">Search</label>
            <input type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="Name or SKU…">
          </div>
          <div class="field">
            <label for="category_id">Category</label>
            <select id="category_id" name="category_id">
              <option value="0">All categories</option>
              <?php foreach ($cats as $c): ?>
                <option value="<?= (int) $c['id'] ?>" <?= $cat === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <button class="btn btn-ghost" type="submit">Filter</button>
        </form>
        <div class="table-wrap">
          <table class="grid">
            <thead><tr><th>SKU</th><th>Name</th><th>Category</th><th class="num">Cost</th><th class="num">Price</th><th class="num">On hand</th><th></th></tr></thead>
            <tbody>
            <?php if (!$rows): ?>
              <tr><td colspan="7"><div class="empty">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1"><path d="M21 16V8l-9-5-9 5v8l9 5 9-5M3.3 7.3 12 12l8.7-4.7M12 22V12"/></svg>
                <p>No products yet. Add the first SKU.</p>
                <a class="btn btn-primary" href="<?= BASE_URL ?>/products.php?action=new">+ New product</a>
              </div></td></tr>
            <?php else: foreach ($rows as $r): ?>
              <tr>
                <td class="mono"><?= e($r['sku']) ?></td>
                <td><a href="<?= BASE_URL ?>/products.php?action=edit&id=<?= (int) $r['id'] ?>"><strong><?= e($r['name']) ?></strong></a></td>
                <td><?= e($r['cat_name'] ?? '—') ?></td>
                <td class="num"><?= money($r['cost_price']) ?></td>
                <td class="num"><?= money($r['sell_price']) ?></td>
                <td class="num">
                  <?php if ($r['track_inventory']): ?>
                    <?php if ((float) $r['on_hand'] <= (float) $r['reorder_level']): ?>
                      <span style="color:var(--danger)"><?= num($r['on_hand'], 0) ?></span>
                    <?php else: ?><?= num($r['on_hand'], 0) ?><?php endif; ?>
                    <span style="color:var(--muted)"> / <?= num($r['reorder_level'], 0) ?></span>
                  <?php else: ?><span style="color:var(--muted)">n/a</span><?php endif; ?>
                </td>
                <td class="num"><a class="btn btn-ghost btn-sm" href="<?= BASE_URL ?>/products.php?action=edit&id=<?= (int) $r['id'] ?>">Edit</a></td>
              </tr>
            <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <?php
    page_footer();
    exit;
}

// ---------------------------------------------------------------- form ----
$p = $id ? qr('SELECT * FROM products WHERE id = ?', [$id]) : null;
if ($id && !$p) { http_response_code(404); exit('Product not found.'); }
$cats = qa('SELECT * FROM categories ORDER BY name');
$defaultTax = settings()['tax_rate'] ?? 10;

page_header($p ? 'Edit product' : 'New product', 'products',
    '<a class="btn btn-ghost" href="' . BASE_URL . '/products.php">Back to list</a>',
    $p ? $p['sku'] . ' · ' . $p['name'] : 'Add a stockable or service item');
?>
<div class="card">
  <div class="card-body">
    <form method="post" action="<?= BASE_URL ?>/products.php" style="max-width:860px">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <?php if ($id): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
      <div class="form-grid">
        <div class="field">
          <label for="sku">SKU <span class="req">*</span></label>
          <input type="text" id="sku" name="sku" class="mono" value="<?= e($p['sku'] ?? '') ?>" required>
          <?php if (isset($errors['sku'])): ?><span class="err"><?= e($errors['sku']) ?></span><?php endif; ?>
        </div>
        <div class="field">
          <label for="name">Name <span class="req">*</span></label>
          <input type="text" id="name" name="name" value="<?= e($p['name'] ?? '') ?>" required>
          <?php if (isset($errors['name'])): ?><span class="err"><?= e($errors['name']) ?></span><?php endif; ?>
        </div>
        <div class="field">
          <label for="category_id">Category</label>
          <select id="category_id" name="category_id">
            <option value="0">— none —</option>
            <?php foreach ($cats as $c): ?>
              <option value="<?= (int) $c['id'] ?>" <?= (int) ($p['category_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="unit">Unit</label>
          <input type="text" id="unit" name="unit" class="mono" value="<?= e($p['unit'] ?? 'pcs') ?>">
        </div>
        <div class="field">
          <label for="cost_price">Cost price</label>
          <input type="number" step="0.0001" min="0" id="cost_price" name="cost_price" class="mono" value="<?= e($p['cost_price'] ?? '0') ?>">
        </div>
        <div class="field">
          <label for="sell_price">Sell price</label>
          <input type="number" step="0.0001" min="0" id="sell_price" name="sell_price" class="mono" value="<?= e($p['sell_price'] ?? '0') ?>">
        </div>
        <div class="field">
          <label for="tax_rate">Tax rate % (blank = default)</label>
          <input type="number" step="0.01" min="0" id="tax_rate" name="tax_rate" class="mono" value="<?= $p['tax_rate'] !== null && $p['tax_rate'] !== '' ? e($p['tax_rate']) : '' ?>" placeholder="<?= e($defaultTax) ?>">
        </div>
        <div class="field">
          <label for="reorder_level">Reorder level</label>
          <input type="number" step="0.001" min="0" id="reorder_level" name="reorder_level" class="mono" value="<?= e($p['reorder_level'] ?? '0') ?>">
        </div>
        <?php if (!$id): ?>
        <div class="field">
          <label for="opening_stock">Opening stock qty</label>
          <input type="number" step="0.001" min="0" id="opening_stock" name="opening_stock" class="mono" value="0">
        </div>
        <?php endif; ?>
      </div>
      <div style="display:flex;gap:24px;margin-top:16px">
        <div class="field" style="flex-direction:row;align-items:center;gap:8px">
          <input type="checkbox" name="track_inventory" id="track_inventory" value="1" <?= ($p['track_inventory'] ?? 1) ? 'checked' : '' ?> style="width:auto">
          <label for="track_inventory" style="font-weight:400">Track inventory for this item</label>
        </div>
        <?php if ($p): ?>
        <div class="field" style="flex-direction:row;align-items:center;gap:8px">
          <input type="checkbox" name="active" id="active" value="1" <?= ($p['active'] ?? 1) ? 'checked' : '' ?> style="width:auto">
          <label for="active" style="font-weight:400">Active</label>
        </div>
        <?php endif; ?>
      </div>
      <div class="form-row-actions">
        <button class="btn btn-primary" type="submit">Save product</button>
        <a class="btn btn-ghost" href="<?= BASE_URL ?>/products.php">Cancel</a>
        <?php if ($id): ?>
          <button class="btn btn-danger" type="submit" name="action" value="delete" formnoconfirm>Delete</button>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>
<?php page_footer(); ?>
