<?php
/**
 * Demo data for a fresh install — contacts, products with opening stock,
 * and a few months of quotes / invoices / POs / bills, all properly posted.
 * Included from install.php inside the schema transaction context.
 */
require_once __DIR__ . '/lib/posting.php';

$_SESSION['user_id'] = (int) (qv('SELECT id FROM users WHERE username = "admin"') ?? 1);

// ---------------------------------------------------------------- contacts -
$customers = [
    ['Copperbelt Retail Ltd', 'Mutale Banda', 'mutale@copperbeltretail.co.zm', 'customer', 14],
    ['Lusaka Interiors', 'Chanda Mwansa', 'accounts@lusakainteriors.co.zm', 'customer', 30],
    ['Zambezi Lodge', 'Nakapenda Phiri', 'reservations@zambezilodge.co.zm', 'customer', 30],
    ['Kabwata Community Clinic', 'Grace Tembo', 'facilities@kabwataclinic.co.zm', 'customer', 14],
];
$suppliers = [
    ['Copperbelt Timber Ltd', 'Joseph Mwila', 'sales@copperbelttimber.co.zm', 30],
    ['Ndola Hardware Supplies', 'Sibongile Daka', 'orders@ndolahardware.co.zm', 30],
    ['Zambezi Freight Services', 'Ops Desk', 'billing@zambezifreight.co.zm', 15],
];
$contactIds = [];
foreach ($customers as [$company, $name, $email, $type, $terms]) {
    $contactIds[$company] = qi('INSERT INTO contacts (type, name, company, email, city, country, payment_terms_days, address) VALUES (?,?,?,?,?,?,?,?)',
        [$type, $name, $company, $email, 'Lusaka', 'Zambia', $terms, 'Plot ' . rand(100, 9999) . ', Great East Road']);
}
foreach ($suppliers as [$company, $name, $email, $terms]) {
    $contactIds[$company] = qi('INSERT INTO contacts (type, name, company, email, city, country, payment_terms_days, address) VALUES (?,?,?,?,?,?,?,?)',
        ['supplier', $name, $company, $email, 'Kitwe', 'Zambia', $terms, 'Plot ' . rand(100, 999) . ', President Avenue']);
}

// ---------------------------------------------------------------- products -
$catHardware = (int) qv('SELECT id FROM categories WHERE name = "Hardware"');
$catConsum = (int) qv('SELECT id FROM categories WHERE name = "Consumables"');
$catServices = (int) qv('SELECT id FROM categories WHERE name = "Services"');

$taxRate = (float) (settings()['tax_rate'] ?? 16.00);

$products = [
    ['MUK-PLN-18', 'Mukwa plank 18mm × 2m', $catHardware, 'pcs', 320.00, 545.00, 20, 120],
    ['TEAK-PLN-18', 'Teak plank 18mm × 2m', $catHardware, 'pcs', 610.00, 980.00, 10, 40],
    ['BRK-90L', 'Structural bracket 90mm', $catHardware, 'pcs', 24.00, 58.00, 200, 600],
    ['SCR-4X40', 'Screw 4×40mm (box 200)', $catConsum, 'box', 85.00, 155.00, 50, 150],
    ['GLU-PVA-1L', 'PVA wood glue 1L', $catConsum, 'btl', 110.00, 195.00, 30, 90],
    ['FIN-OIL-250', 'Hardwax oil 250ml', $catConsum, 'btl', 170.00, 300.00, 24, 60],
    ['TBL-FRM-STD', 'Workbench frame (flat pack)', $catHardware, 'set', 2100.00, 3750.00, 6, 18],
    ['SHF-WAL-3', 'Wall shelf 3-tier', $catHardware, 'set', 480.00, 890.00, 8, 24],
    ['SRV-ASMB', 'Assembly service (per hour)', $catServices, 'hr', 0, 380.00, 0, 0],
    ['SRV-DELIV', 'Local delivery (Lusaka)', $catServices, 'trip', 0, 250.00, 0, 0],
];
$productIds = [];
foreach ($products as [$sku, $name, $cat, $unit, $cost, $sell, $reorder, $stock]) {
    $pid = qi('INSERT INTO products (sku, name, category_id, unit, cost_price, sell_price, tax_rate, track_inventory, reorder_level) VALUES (?,?,?,?,?,?,?,?,?)',
        [$sku, $name, $cat, $unit, $cost, $sell, $taxRate, $cat === $catServices ? 0 : 1, $reorder]);
    $productIds[$sku] = $pid;
    if ($stock > 0) {
        stock_move($pid, $stock, 'opening', 'product', $pid, 'Opening stock');
        post_journal('2026-01-01', 'Opening stock ' . $sku, [['1200', $stock * $cost, 0], ['3000', 0, $stock * $cost]]);
    }
}

// Opening cash + bank against equity.
post_journal('2026-01-01', 'Opening balances — bank and cash',
    [['1010', 420000.00, 0], ['1000', 15000.00, 0], ['3000', 0, 435000.00]]);

// ---------------------------------------------------------------- helpers -
$mkItems = function (array $lines) use ($productIds, $taxRate) {
    // lines: [sku|null, qty, priceOverride|null, discount]
    $rows = []; $sub = 0.0; $tax = 0.0;
    foreach ($lines as [$sku, $qty, $priceOverride, $disc]) {
        $pid = $sku ? $productIds[$sku] : null;
        $p = $pid ? qr('SELECT name, cost_price, sell_price FROM products WHERE id = ?', [$pid]) : null;
        $price = $priceOverride ?? (float) $p['sell_price'];
        $desc = $p ? $p['name'] : 'Custom item';
        $line = $qty * $price * (1 - $disc / 100);
        $t = $line * $taxRate / 100;
        $rows[] = ['product_id' => $pid, 'description' => $desc, 'qty' => $qty, 'unit_price' => $price,
                   'discount' => $disc, 'tax_rate' => $taxRate, 'line_total' => round($line + $t, 2),
                   'cost' => $pid ? (float) $p['cost_price'] : 0.0];
        $sub += $line; $tax += $t;
    }
    return [$rows, round($sub, 2), round($tax, 2), round($sub + $tax, 2)];
};
$daysAgo = function (int $d) { return date('Y-m-d', strtotime("-$d days")); };

// ---------------------------------------------------------------- invoices -
$invoiceSpecs = [
    // [customer, daysAgo, statusTarget, lines]
    ['Copperbelt Retail Ltd', 52, 'paid', [['MUK-PLN-18', 12, null, 0], ['SCR-4X40', 6, null, 0], ['SRV-ASMB', 4, null, 0]]],
    ['Lusaka Interiors', 44, 'paid', [['TEAK-PLN-18', 20, null, 5], ['GLU-PVA-1L', 8, null, 0]]],
    ['Zambezi Lodge', 37, 'partial', [['TBL-FRM-STD', 4, null, 0], ['SRV-DELIV', 1, null, 0]]],
    ['Kabwata Community Clinic', 28, 'paid', [['SHF-WAL-3', 10, null, 0], ['FIN-OIL-250', 6, null, 0]]],
    ['Copperbelt Retail Ltd', 20, 'partial', [['TBL-FRM-STD', 2, null, 0], ['SRV-ASMB', 6, null, 0]]],
    ['Zambezi Lodge', 12, 'sent', [['BRK-90L', 150, null, 0], ['SCR-4X40', 10, null, 10]]],
    ['Lusaka Interiors', 6, 'sent', [['MUK-PLN-18', 30, null, 0], ['TEAK-PLN-18', 8, null, 0], ['SRV-DELIV', 2, null, 0]]],
    ['Kabwata Community Clinic', 2, 'sent', [['SHF-WAL-3', 6, null, 0], ['FIN-OIL-250', 4, null, 0]]],
    ['Copperbelt Retail Ltd', 0, 'draft', [['SRV-ASMB', 8, null, 0]]],
];
foreach ($invoiceSpecs as [$customer, $ago, $target, $lines]) {
    [$rows, $sub, $tax, $total] = $mkItems($lines);
    $issue = $daysAgo($ago);
    $due = date('Y-m-d', strtotime($issue . ' +14 days'));
    $no = next_doc_no('invoice');
    $iid = qi('INSERT INTO invoices (invoice_no, contact_id, issue_date, due_date, status, subtotal, tax_amount, total, notes, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$no, $contactIds[$customer], $issue, $due, 'draft', $sub, $tax, $total, null, $_SESSION['user_id']]);
    foreach ($rows as $it) {
        qx('INSERT INTO invoice_items (invoice_id, product_id, description, qty, unit_price, discount, tax_rate, cost_price, line_total) VALUES (?,?,?,?,?,?,?,?,?)',
            [$iid, $it['product_id'], $it['description'], $it['qty'], $it['unit_price'], $it['discount'], $it['tax_rate'], $it['cost'], $it['line_total']]);
    }
    if ($target === 'draft') continue;

    // Post it: stock out + journal + COGS.
    foreach ($rows as $it) {
        if ($it['product_id'] && $it['qty'] > 0) {
            $tracked = (int) (qv('SELECT track_inventory FROM products WHERE id = ?', [$it['product_id']]) ?? 0);
            if ($tracked) stock_move((int) $it['product_id'], -(float) $it['qty'], 'invoice', 'invoice', $iid, 'Invoice ' . $no);
        }
    }
    post_invoice($iid);
    qx('UPDATE invoices SET status = "sent" WHERE id = ?', [$iid]);

    if ($target === 'paid' || $target === 'partial') {
        $amount = $target === 'paid' ? $total : round($total * 0.4, 2);
        $payDate = min(date('Y-m-d', strtotime($issue . ' +3 days')), today());
        $pid = qi('INSERT INTO payments (direction, contact_id, ref_type, ref_id, payment_date, method, amount, reference, created_by) VALUES (?,?,?,?,?,?,?,?,?)',
            ['inbound', $contactIds[$customer], 'invoice', $iid, $payDate, 'bank', $amount, 'SEED-' . $no, $_SESSION['user_id']]);
        post_payment($pid);
        qx('UPDATE invoices SET amount_paid = ? WHERE id = ?', [$amount, $iid]);
        refresh_invoice_status($iid);
    }
}

// ------------------------------------------------------------------- quotes -
foreach ([['Copperbelt Retail Ltd', 9, 'accepted'], ['Kabwata Community Clinic', 4, 'sent'], ['Zambezi Lodge', 2, 'draft']] as [$customer, $ago, $status]) {
    [$rows, $sub, $tax, $total] = $mkItems([['TBL-FRM-STD', 3, null, 0], ['SRV-ASMB', 5, null, 0], ['FIN-OIL-250', 6, null, 0]]);
    $no = next_doc_no('quote');
    $qid = qi('INSERT INTO quotes (quote_no, contact_id, issue_date, valid_until, status, subtotal, tax_amount, total, notes, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$no, $contactIds[$customer], $daysAgo($ago), date('Y-m-d', strtotime($daysAgo($ago) . ' +30 days')), $status, $sub, $tax, $total, 'Demo quote', $_SESSION['user_id']]);
    foreach ($rows as $it) {
        qx('INSERT INTO quote_items (quote_id, product_id, description, qty, unit_price, discount, tax_rate, line_total) VALUES (?,?,?,?,?,?,?,?)',
            [$qid, $it['product_id'], $it['description'], $it['qty'], $it['unit_price'], $it['discount'], $it['tax_rate'], $it['line_total']]);
    }
}

// --------------------------------------------------- purchasing pipeline ---
// PO 1: fully received + billed + partially paid.
[$rows, $sub, $tax, $total] = $mkItems([['MUK-PLN-18', 60, 305.00, 0], ['BRK-90L', 500, 22.00, 0]]);
$no = next_doc_no('po');
$poId = qi('INSERT INTO purchase_orders (po_no, contact_id, issue_date, expected_date, status, subtotal, tax_amount, total, created_by) VALUES (?,?,?,?,?,?,?,?,?)',
    [$no, $contactIds['Copperbelt Timber Ltd'], $daysAgo(30), $daysAgo(20), 'draft', $sub, $tax, $total, $_SESSION['user_id']]);
foreach ($rows as $it) {
    qx('INSERT INTO purchase_order_items (po_id, product_id, description, qty, qty_received, unit_price, tax_rate, line_total) VALUES (?,?,?,?,?,?,?,?)',
        [$poId, $it['product_id'], $it['description'], $it['qty'], 0, $it['unit_price'], $it['tax_rate'], $it['line_total']]);
}
// Receive.
$no = next_doc_no('receipt');
$rid = qi('INSERT INTO receipts (receipt_no, po_id, contact_id, received_date, created_by) VALUES (?,?,?,?,?)',
    [$no, $poId, $contactIds['Copperbelt Timber Ltd'], $daysAgo(20), $_SESSION['user_id']]);
foreach ($rows as $it) {
    qx('INSERT INTO receipt_items (receipt_id, product_id, qty, unit_cost) VALUES (?,?,?,?)',
        [$rid, $it['product_id'], $it['qty'], $it['unit_price']]);
    qx('UPDATE purchase_order_items SET qty_received = ? WHERE po_id = ? AND product_id = ?', [$it['qty'], $poId, $it['product_id']]);
    stock_move((int) $it['product_id'], (float) $it['qty'], 'receipt', 'receipt', $rid, 'GRN ' . $no);
}
qx('UPDATE purchase_orders SET status = "received" WHERE id = ?', [$poId]);
// Bill + pay.
$bid = qi('INSERT INTO bills (bill_no, po_id, contact_id, bill_date, due_date, status, subtotal, tax_amount, total, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)',
    [next_doc_no('bill'), $poId, $contactIds['Copperbelt Timber Ltd'], $daysAgo(20), $daysAgo(5), 'unpaid', $sub, $tax, $total, $_SESSION['user_id']]);
foreach ($rows as $it) {
    qx('INSERT INTO bill_items (bill_id, product_id, description, qty, unit_price, tax_rate, line_total) VALUES (?,?,?,?,?,?,?)',
        [$bid, $it['product_id'], $it['description'], $it['qty'], $it['unit_price'], $it['tax_rate'], $it['line_total']]);
}
post_bill($bid);
$payAmount = round($total * 0.5, 2);
$pid = qi('INSERT INTO payments (direction, contact_id, ref_type, ref_id, payment_date, method, amount, reference, created_by) VALUES (?,?,?,?,?,?,?,?,?)',
    ['outbound', $contactIds['Copperbelt Timber Ltd'], 'bill', $bid, $daysAgo(6), 'bank', $payAmount, 'SEED-PAY', $_SESSION['user_id']]);
post_payment($pid);
qx('UPDATE bills SET amount_paid = ? WHERE id = ?', [$payAmount, $bid]);
refresh_bill_status($bid);

// PO 2: ordered, partially received — keeps the receiving screen interesting.
[$rows, $sub, $tax, $total] = $mkItems([['GLU-PVA-1L', 40, 98.00, 0], ['FIN-OIL-250', 36, 152.00, 0], ['SCR-4X40', 80, 79.00, 0]]);
$poId = qi('INSERT INTO purchase_orders (po_no, contact_id, issue_date, expected_date, status, subtotal, tax_amount, total, created_by) VALUES (?,?,?,?,?,?,?,?,?)',
    [next_doc_no('po'), $contactIds['Ndola Hardware Supplies'], $daysAgo(5), date('Y-m-d', strtotime('+5 days')), 'ordered', $sub, $tax, $total, $_SESSION['user_id']]);
foreach ($rows as $it) {
    qx('INSERT INTO purchase_order_items (po_id, product_id, description, qty, qty_received, unit_price, tax_rate, line_total) VALUES (?,?,?,?,?,?,?,?)',
        [$poId, $it['product_id'], $it['description'], $it['qty'], 0, $it['unit_price'], $it['tax_rate'], $it['line_total']]);
}
// Half-receive the glue line only.
$glueId = (int) qv('SELECT id FROM purchase_order_items WHERE po_id = ? AND product_id = ?', [$poId, $productIds['GLU-PVA-1L']]);
$no = next_doc_no('receipt');
$rid = qi('INSERT INTO receipts (receipt_no, po_id, contact_id, received_date, created_by) VALUES (?,?,?,?,?)',
    [$no, $poId, $contactIds['Ndola Hardware Supplies'], $daysAgo(1), $_SESSION['user_id']]);
qx('INSERT INTO receipt_items (receipt_id, product_id, qty, unit_cost) VALUES (?,?,?,?)',
    [$rid, $productIds['GLU-PVA-1L'], 20, 98.00]);
qx('UPDATE purchase_order_items SET qty_received = 20 WHERE id = ?', [$glueId]);
stock_move((int) $productIds['GLU-PVA-1L'], 20, 'receipt', 'receipt', $rid, 'GRN ' . $no);
qx('UPDATE purchase_orders SET status = "partial" WHERE id = ?', [$poId]);

// ---------------------------------------------------------------- expenses -
foreach ([['Office supplies — Cairo Road', 25, 2400.00, '6030'], ['Workshop rent — Lusaka', 15, 18000.00, '6010'],
          ['ZESCO power — workshop', 10, 3100.00, '6020'], ['Workshop wages', 5, 42000.00, '6000'],
          ['Office supplies — Cairo Road', 1, 965.00, '6030']] as [$memo, $ago, $amt, $code]) {
    post_journal($daysAgo($ago), $memo, [[$code, $amt, 0], ['1010', 0, $amt]]);
}

// A stock correction for realism.
$adjId = qi('INSERT INTO stock_adjustments (adjustment_no, adjustment_date, reason, notes, created_by) VALUES (?,?,?,?,?)',
    [next_doc_no('adjustment'), $daysAgo(8), 'damage', 'Two planks dropped in transit', $_SESSION['user_id']]);
qx('INSERT INTO stock_adjustment_items (adjustment_id, product_id, qty_delta, unit_cost) VALUES (?,?,?,?)',
    [$adjId, $productIds['MUK-PLN-18'], -2, 320.00]);
stock_move((int) $productIds['MUK-PLN-18'], -2, 'adjustment', 'adjustment', $adjId, 'damage');
post_adjustment($adjId);

audit('install.seed', 'Demo data loaded');
