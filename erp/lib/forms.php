<?php
require_once __DIR__ . '/posting.php';

/** <option> list for customers (type customer or both). */
function contact_options(string $type = 'customer', ?int $selected = null): string {
    $rows = qa('SELECT id, name, company FROM contacts WHERE active = 1 AND type IN (?, "both") ORDER BY name', [$type]);
    $html = '<option value="">— select —</option>';
    foreach ($rows as $r) {
        $label = $r['name'] . ($r['company'] ? ' · ' . $r['company'] : '');
        $html .= '<option value="' . (int) $r['id'] . '"' . ($selected === (int) $r['id'] ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $html;
}

/** <option> list for products with pricing/tax data attributes for the JS line editor.
 *  $forPurchase uses cost price instead of sell price. */
function product_options(?int $selected = null, bool $forPurchase = false): string {
    $priceCol = $forPurchase ? 'cost_price' : 'sell_price';
    $rows = qa("SELECT id, sku, name, $priceCol AS price, tax_rate, track_inventory FROM products WHERE active = 1 ORDER BY name");
    $defTax = (float) (settings()['tax_rate'] ?? 0);
    $html = '<option value="">— none (free text) —</option>';
    foreach ($rows as $r) {
        $tax = $r['tax_rate'] === null ? $defTax : (float) $r['tax_rate'];
        $html .= '<option value="' . (int) $r['id'] . '"'
            . ($selected === (int) $r['id'] ? ' selected' : '')
            . ' data-name="' . e($r['name']) . '"'
            . ' data-price="' . e((string) $r['price']) . '"'
            . ' data-tax="' . e((string) $tax) . '">'
            . e($r['sku']) . ' — ' . e($r['name']) . '</option>';
    }
    return $html;
}

/**
 * Render the line-item editor table.
 * $items — existing rows (array of arrays with product_id, description, qty, unit_price, discount, tax_rate)
 * $namePrefix — input name prefix, e.g. 'items'
 */
function items_table(array $items, string $idAttr = 'items-editor', string $addBtn = '#add-item-btn', bool $allowDiscount = true, bool $forPurchase = false): void {
    if (!$items) $items = [['product_id' => null, 'description' => '', 'qty' => 1, 'unit_price' => '', 'discount' => 0, 'tax_rate' => settings()['tax_rate'] ?? 0]];
    ?>
    <div class="table-wrap">
    <table class="grid items-editor" id="<?= e($idAttr) ?>" data-add-btn="<?= e($addBtn) ?>">
      <thead>
        <tr>
          <th style="width:26%">Product</th>
          <th>Description</th>
          <th class="num" style="width:90px">Qty</th>
          <th class="num" style="width:110px">Unit price</th>
          <?php if ($allowDiscount): ?><th class="num" style="width:80px">Disc %</th><?php endif; ?>
          <th class="num" style="width:80px">Tax %</th>
          <th class="num" style="width:110px">Line total</th>
          <th style="width:40px"></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($items as $i => $it): $i = (int) $i; ?>
        <tr class="item-row">
          <td><select name="items[<?= $i ?>][product_id]" class="i-product"><?= product_options($it['product_id'] ?? null, $forPurchase) ?></select></td>
          <td><input type="text" name="items[<?= $i ?>][description]" class="i-desc" value="<?= e($it['description'] ?? '') ?>"></td>
          <td class="num"><input type="number" step="0.001" min="0" name="items[<?= $i ?>][qty]" class="i-qty mono" value="<?= e((string) ($it['qty'] ?? 1)) ?>"></td>
          <td class="num"><input type="number" step="0.0001" min="0" name="items[<?= $i ?>][unit_price]" class="i-price mono" value="<?= e((string) ($it['unit_price'] ?? '')) ?>"></td>
          <?php if ($allowDiscount): ?>
          <td class="num"><input type="number" step="0.01" min="0" max="100" name="items[<?= $i ?>][discount]" class="i-disc mono" value="<?= e((string) ($it['discount'] ?? 0)) ?>"></td>
          <?php endif; ?>
          <td class="num"><input type="number" step="0.01" min="0" name="items[<?= $i ?>][tax_rate]" class="i-tax mono" value="<?= e((string) ($it['tax_rate'] ?? 0)) ?>"></td>
          <td class="num i-total">0.00</td>
          <td class="num"><button type="button" class="btn btn-danger btn-sm i-remove">×</button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr><td colspan="<?= $allowDiscount ? 6 : 5 ?>" style="text-align:right;color:var(--muted)">Subtotal</td><td class="num"><strong data-sum="subtotal">0.00</strong></td><td></td></tr>
        <tr><td colspan="<?= $allowDiscount ? 6 : 5 ?>" style="text-align:right;color:var(--muted)">Tax</td><td class="num" data-sum="tax">0.00</td><td></td></tr>
        <tr class="total-row"><td colspan="<?= $allowDiscount ? 6 : 5 ?>" style="text-align:right">Total</td><td class="num"><strong data-sum="total">0.00</strong></td><td></td></tr>
      </tfoot>
    </table>
    </div>
    <div style="margin:14px 0">
      <button class="btn btn-ghost btn-sm" type="button" id="<?= e(ltrim($addBtn, '#')) ?>">+ Add line</button>
    </div>

    <template id="item-row-tpl">
      <tr class="item-row">
        <td><select name="items[__IDX__][product_id]" class="i-product"><?= product_options(null, $forPurchase) ?></select></td>
        <td><input type="text" name="items[__IDX__][description]" class="i-desc" value=""></td>
        <td class="num"><input type="number" step="0.001" min="0" name="items[__IDX__][qty]" class="i-qty mono" value="1"></td>
        <td class="num"><input type="number" step="0.0001" min="0" name="items[__IDX__][unit_price]" class="i-price mono" value=""></td>
        <?php if ($allowDiscount): ?>
        <td class="num"><input type="number" step="0.01" min="0" max="100" name="items[__IDX__][discount]" class="i-disc mono" value="0"></td>
        <?php endif; ?>
        <td class="num"><input type="number" step="0.01" min="0" name="items[__IDX__][tax_rate]" class="i-tax mono" value="<?= e((string) (settings()['tax_rate'] ?? 0)) ?>"></td>
        <td class="num i-total">0.00</td>
        <td class="num"><button type="button" class="btn btn-danger btn-sm i-remove">×</button></td>
      </tr>
    </template>
    <?php
}

/** Parse POSTed items into clean rows; returns [rows, subtotal, tax, total]. */
function parse_items(array $raw, bool $withDiscount = true): array {
    $rows = []; $sub = 0.0; $tax = 0.0;
    foreach ($raw as $it) {
        $pid = (int) ($it['product_id'] ?? 0) ?: null;
        $desc = trim((string) ($it['description'] ?? ''));
        $qty = round((float) ($it['qty'] ?? 0), 3);
        $price = round((float) ($it['unit_price'] ?? 0), 4);
        $disc = $withDiscount ? min(100, max(0, (float) ($it['discount'] ?? 0))) : 0.0;
        $rate = max(0, (float) ($it['tax_rate'] ?? 0));
        if ($pid) {
            $p = qr('SELECT name FROM products WHERE id = ?', [$pid]);
            if ($p && $desc === '') $desc = $p['name'];
        }
        if ($qty <= 0 || ($price <= 0 && $desc === '')) continue;
        $line = $qty * $price * (1 - $disc / 100);
        $lineTax = $line * $rate / 100;
        $rows[] = [
            'product_id' => $pid, 'description' => $desc ?: 'Item', 'qty' => $qty,
            'unit_price' => $price, 'discount' => $disc, 'tax_rate' => $rate,
            'line_total' => round($line + $lineTax, 2),
        ];
        $sub += $line;
        $tax += $lineTax;
    }
    return [$rows, round($sub, 2), round($tax, 2), round($sub + $tax, 2)];
}
