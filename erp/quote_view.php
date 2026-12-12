<?php
require_once __DIR__ . '/lib/forms.php';
require_role([]);

$id = (int) ($_GET['id'] ?? 0);
$q = $id ? qr('SELECT q.*, c.name AS contact_name, c.company, c.email, c.address, c.city, c.country, c.tax_number
    FROM quotes q JOIN contacts c ON c.id = q.contact_id WHERE q.id = ?', [$id]) : null;
if (!$q) { http_response_code(404); exit('Quote not found.'); }
$items = qa('SELECT * FROM quote_items WHERE quote_id = ?', [$id]);
$s = settings();

$locked = in_array($q['status'], ['converted', 'void'], true);
$actions = '<a class="btn btn-ghost" href="' . BASE_URL . '/quotes.php">Back</a>'
    . '<button class="btn btn-ghost" type="button" data-print>Print</button>';
if (!$locked) {
    $actions .= '<a class="btn btn-primary" href="' . BASE_URL . '/quotes.php?action=edit&id=' . $id . '">Edit</a>';
    if ($q['status'] !== 'accepted') {
        $actions .= '<form method="post" action="' . BASE_URL . '/quotes.php" style="display:inline">' . csrf_field()
            . '<input type="hidden" name="action" value="status"><input type="hidden" name="id" value="' . $id . '">'
            . '<input type="hidden" name="status" value="accepted"><button class="btn btn-ghost" type="submit">Mark accepted</button></form>';
    }
    $actions .= '<form method="post" action="' . BASE_URL . '/quotes.php" style="display:inline">' . csrf_field()
        . '<input type="hidden" name="action" value="convert"><input type="hidden" name="id" value="' . $id . '">'
        . '<button class="btn btn-primary" type="submit">Convert to invoice</button></form>';
}

page_header($q['quote_no'], 'quotes', $actions, 'Issued ' . $q['issue_date'] . ($q['valid_until'] ? ' · valid until ' . $q['valid_until'] : ''));
?>
<div class="card print-doc">
  <div class="card-body">
    <div style="display:flex;justify-content:space-between;gap:24px;flex-wrap:wrap;margin-bottom:24px">
      <div>
        <div class="label-tag">Quote</div>
        <h2 class="mono" style="margin:2px 0"><?= e($q['quote_no']) ?></h2>
        <?= status_badge($q['status']) ?>
      </div>
      <div style="text-align:right;font-size:.875rem">
        <strong><?= e($s['company_name']) ?></strong><br>
        <?= e($s['address'] ?? '') ?><br>
        <?= e(trim(($s['city'] ?? '') . ' ' . ($s['country'] ?? ''))) ?><br>
        <?= e($s['email'] ?? '') ?>
      </div>
    </div>

    <div class="dimline">BILL TO</div>
    <div style="font-size:.9rem;margin-bottom:20px">
      <strong><?= e($q['contact_name']) ?></strong><?= $q['company'] ? ' · ' . e($q['company']) : '' ?><br>
      <?= e(trim(($q['address'] ?? '') . ' ' . ($q['city'] ?? ''))) ?><br>
      <?= e($q['country'] ?? '') ?><?= $q['tax_number'] ? ' · VAT ' . e($q['tax_number']) : '' ?>
    </div>

    <div class="table-wrap"><table class="grid">
      <thead><tr><th>Description</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Disc %</th><th class="num">Tax %</th><th class="num">Total</th></tr></thead>
      <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><?= e($it['description']) ?></td>
          <td class="num"><?= num($it['qty'], 3) ?></td>
          <td class="num"><?= money($it['unit_price']) ?></td>
          <td class="num"><?= num($it['discount'], 2) ?></td>
          <td class="num"><?= num($it['tax_rate'], 2) ?></td>
          <td class="num"><?= money($it['line_total']) ?></td>
        </tr>
      <?php endforeach; ?>
        <tr><td colspan="5" style="text-align:right;color:var(--muted)">Subtotal</td><td class="num"><?= money($q['subtotal']) ?></td></tr>
        <tr><td colspan="5" style="text-align:right;color:var(--muted)">Tax</td><td class="num"><?= money($q['tax_amount']) ?></td></tr>
        <tr class="total-row"><td colspan="5" style="text-align:right">Total</td><td class="num"><?= money($q['total']) ?></td></tr>
      </tbody>
    </table></div>

    <?php if ($q['notes']): ?>
      <div class="dimline" style="margin-top:24px">NOTES</div>
      <p style="font-size:.875rem;color:var(--muted);white-space:pre-wrap"><?= e($q['notes']) ?></p>
    <?php endif; ?>
  </div>
</div>
<?php page_footer(); ?>
