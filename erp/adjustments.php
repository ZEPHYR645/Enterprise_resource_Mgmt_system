<?php
require_once __DIR__ . '/lib/posting.php';
require_role([]);

require_login();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'save') {
        $date = post_date('adjustment_date', today());
        $reason = in_array($_POST['reason'] ?? '', ['damage', 'count_correction', 'theft', 'other'], true) ? $_POST['reason'] : 'other';
        $notes = trim($_POST['notes'] ?? '') ?: null;
        $items = $_POST['items'] ?? [];

        $clean = [];
        foreach ($items as $it) {
            $pid = (int) ($it['product_id'] ?? 0);
            $delta = (float) ($it['qty_delta'] ?? 0);
            if ($pid && $delta != 0) $clean[] = ['product_id' => $pid, 'qty_delta' => $delta];
        }
        if (!$clean) $errors[] = 'Add at least one line with a non-zero quantity change.';

        if (!$errors) {
            try {
                tx(function () use ($date, $reason, $notes, $clean) {
                    $no = next_doc_no('adjustment');
                    $adjId = qi('INSERT INTO stock_adjustments (adjustment_no, adjustment_date, reason, notes, created_by) VALUES (?,?,?,?,?)',
                        [$no, $date, $reason, $notes, $_SESSION['user_id']]);
                    foreach ($clean as $it) {
                        $cost = (float) (qv('SELECT cost_price FROM products WHERE id = ?', [$it['product_id']]) ?? 0);
                        qx('INSERT INTO stock_adjustment_items (adjustment_id, product_id, qty_delta, unit_cost) VALUES (?,?,?,?)',
                            [$adjId, $it['product_id'], $it['qty_delta'], $cost]);
                        stock_move($it['product_id'], $it['qty_delta'], 'adjustment', 'adjustment', $adjId, $reason);
                    }
                    post_adjustment($adjId);
                    return $adjId;
                });
                audit('adjustment.create', 'reason=' . $reason);
                flash('success', 'Stock adjustment posted.');
                redirect(BASE_URL . '/adjustments.php');
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
    }

    if ($action === 'delete' && $id) {
        $adj = qr('SELECT * FROM stock_adjustments WHERE id = ?', [$id]);
        if ($adj) {
            try {
                tx(function () use ($id) {
                    // Reverse the stock moves and drop the journal entries.
                    $moves = qa('SELECT * FROM stock_moves WHERE ref_type = "adjustment" AND ref_id = ?', [$id]);
                    foreach ($moves as $m) {
                        stock_move((int) $m['product_id'], -(float) $m['qty'], 'adjustment', 'adjustment', $id, 'Reversal of adjustment');
                    }
                    unpost_document('adjustment', $id);
                    qx('DELETE FROM stock_adjustments WHERE id = ?', [$id]);
                });
                audit('adjustment.delete', 'id=' . $id);
                flash('success', 'Adjustment reversed and deleted.');
            } catch (Throwable $e) {
                flash('error', 'Could not delete: ' . $e->getMessage());
            }
        }
        redirect(BASE_URL . '/adjustments.php');
    }
}

$mode = $_GET['action'] ?? 'list';
if ($mode === 'list' || $mode === 'delete') {
    $rows = qa('SELECT a.*, u.full_name, (SELECT COUNT(*) FROM stock_adjustment_items WHERE adjustment_id = a.id) AS line_count
        FROM stock_adjustments a LEFT JOIN users u ON u.id = a.created_by
        ORDER BY a.id DESC LIMIT 200');

    page_header('Stock adjustments', 'adjustments',
        '<a class="btn btn-primary" href="' . BASE_URL . '/adjustments.php?action=new">+ New adjustment</a>',
        'Corrections, damage and count reconciliations');
    ?>
    <div class="card">
      <div class="card-body tight">
        <div class="table-wrap"><table class="grid">
          <thead><tr><th>No.</th><th>Date</th><th>Reason</th><th class="num">Lines</th><th>Notes</th><th>By</th><th></th></tr></thead>
          <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="7"><div class="empty">
              <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1"><path d="M12 20V4M4 12h16M7 9l-3 3 3 3M17 9l3 3-3 3"/></svg>
              <p>No stock adjustments recorded.</p>
              <a class="btn btn-primary" href="<?= BASE_URL ?>/adjustments.php?action=new">+ New adjustment</a>
            </div></td></tr>
          <?php else: foreach ($rows as $r): ?>
            <tr>
              <td class="mono"><?= e($r['adjustment_no']) ?></td>
              <td class="mono"><?= e($r['adjustment_date']) ?></td>
              <td><span class="badge"><?= e(str_replace('_', ' ', $r['reason'])) ?></span></td>
              <td class="num"><?= (int) $r['line_count'] ?></td>
              <td><?= e($r['notes'] ?? '—') ?></td>
              <td><?= e($r['full_name'] ?? '—') ?></td>
              <td class="num">
                <form method="post" action="<?= BASE_URL ?>/adjustments.php" data-confirm="Reverse adjustment <?= e($r['adjustment_no']) ?>? Stock moves will be undone.">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                  <button class="btn btn-danger btn-sm" type="submit">Reverse</button>
                </form>
              </td>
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

// ----------------------------------------------------------------- form ---
$products = qa('SELECT id, sku, name, unit, cost_price FROM products WHERE active = 1 AND track_inventory = 1 ORDER BY name');

page_header('New adjustment', 'adjustments',
    '<a class="btn btn-ghost" href="' . BASE_URL . '/adjustments.php">Back</a>',
    'Signed quantities: positive adds stock, negative removes');
?>
<?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
<div class="card">
  <div class="card-body">
    <form method="post" action="<?= BASE_URL ?>/adjustments.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <div class="form-grid" style="margin-bottom:20px">
        <div class="field">
          <label for="adjustment_date">Date</label>
          <input type="date" id="adjustment_date" name="adjustment_date" class="mono" value="<?= today() ?>">
        </div>
        <div class="field">
          <label for="reason">Reason</label>
          <select id="reason" name="reason">
            <option value="count_correction">Count correction</option>
            <option value="damage">Damage</option>
            <option value="theft">Theft / loss</option>
            <option value="other">Other</option>
          </select>
        </div>
        <div class="field">
          <label for="notes">Notes</label>
          <input type="text" id="notes" name="notes">
        </div>
      </div>

      <table class="grid items-editor" id="items-editor">
        <thead><tr><th style="width:40%">Product</th><th class="num">Qty Δ</th><th></th></tr></thead>
        <tbody>
          <tr class="item-row">
            <td>
              <select name="items[0][product_id]" class="i-product">
                <option value="">— select product —</option>
                <?php foreach ($products as $p): ?>
                  <option value="<?= (int) $p['id'] ?>"><?= e($p['sku']) ?> — <?= e($p['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <input type="hidden" name="items[0][qty_delta]" class="i-qty-delta" value="0">
            </td>
            <td class="num"><input type="number" step="0.001" name="items[0][_qty]" class="i-qty mono" value="0" style="width:120px;text-align:right" oninput="this.closest('tr').querySelector('.i-qty-delta').value=this.value"></td>
            <td class="num"><button type="button" class="btn btn-danger btn-sm i-remove">×</button></td>
          </tr>
        </tbody>
      </table>
      <div style="margin:14px 0 20px">
        <button class="btn btn-ghost btn-sm" id="add-item" type="button">+ Add line</button>
      </div>

      <div class="form-row-actions">
        <button class="btn btn-primary" type="submit">Post adjustment</button>
        <a class="btn btn-ghost" href="<?= BASE_URL ?>/adjustments.php">Cancel</a>
      </div>
    </form>
  </div>
</div>

<template id="item-row-tpl">
  <tr class="item-row">
    <td>
      <select name="items[__IDX__][product_id]" class="i-product">
        <option value="">— select product —</option>
        <?php foreach ($products as $p): ?>
          <option value="<?= (int) $p['id'] ?>"><?= e($p['sku']) ?> — <?= e($p['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="hidden" name="items[__IDX__][qty_delta]" class="i-qty-delta" value="0">
    </td>
    <td class="num"><input type="number" step="0.001" name="items[__IDX__][_qty]" class="i-qty mono" value="0" style="width:120px;text-align:right" oninput="this.closest('tr').querySelector('.i-qty-delta').value=this.value"></td>
    <td class="num"><button type="button" class="btn btn-danger btn-sm i-remove">×</button></td>
  </tr>
</template>

<script>
// Adjustments editor uses i-qty as the delta input directly.
document.addEventListener('input', function (ev) {
  if (ev.target.classList && ev.target.classList.contains('i-qty') && ev.target.closest('.items-editor')) {
    var tr = ev.target.closest('tr');
    var d = tr.querySelector('.i-qty-delta');
    if (d) d.value = ev.target.value;
  }
});
</script>
<?php page_footer(); ?>
