<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php'; // page_header/page_footer for all module pages

/**
 * Double-entry posting engine.
 * Every business document writes balanced journal entries here.
 *
 * Account codes used (seeded in schema.sql):
 *  1000 Cash · 1010 Bank · 1100 A/R · 1200 Inventory · 1300 Tax Receivable
 *  2000 A/P · 2100 Tax Payable · 3000 Equity
 *  4000 Sales · 4100 Other Income
 *  5000 COGS · 6100 Inventory Adjustments (+ expense accounts)
 */

function account_id(string $code): int {
    static $cache = [];
    if (!isset($cache[$code])) {
        $id = qv('SELECT id FROM accounts WHERE code = ?', [$code]);
        if (!$id) throw new RuntimeException('Unknown account code: ' . $code);
        $cache[$code] = (int) $id;
    }
    return $cache[$code];
}

/**
 * Insert a balanced journal entry.
 * $lines = [ [code, debit, credit], ... ]
 * Returns entry id.
 */
function post_journal(string $date, string $memo, array $lines, ?string $refType = null, ?int $refId = null): int {
    $debit = 0.0; $credit = 0.0;
    foreach ($lines as $l) {
        $debit += (float) $l[1];
        $credit += (float) $l[2];
    }
    if (abs($debit - $credit) > 0.005) {
        throw new RuntimeException(sprintf('Unbalanced journal entry (%.2f vs %.2f): %s', $debit, $credit, $memo));
    }
    if ($debit < 0.005) {
        throw new RuntimeException('Journal entry has no amount: ' . $memo);
    }
    $uid = $_SESSION['user_id'] ?? null;
    $entryId = qi('INSERT INTO journal_entries (entry_date, memo, ref_type, ref_id, created_by) VALUES (?,?,?,?,?)',
        [$date, $memo, $refType, $refId, $uid]);
    $st = db()->prepare('INSERT INTO journal_lines (entry_id, account_id, debit, credit) VALUES (?,?,?,?)');
    foreach ($lines as [$code, $d, $c]) {
        $st->execute([$entryId, account_id($code), round((float) $d, 2), round((float) $c, 2)]);
    }
    return $entryId;
}

/** Remove all journal entries tied to a document (used when a draft is deleted). */
function unpost_document(string $refType, int $refId): void {
    qx('DELETE FROM journal_entries WHERE ref_type = ? AND ref_id = ?', [$refType, $refId]);
}

/** Post a sales invoice: A/R vs Sales + Tax Payable, and COGS vs Inventory. */
function post_invoice(int $invoiceId): void {
    $inv = qr('SELECT * FROM invoices WHERE id = ?', [$invoiceId]);
    if (!$inv) throw new RuntimeException('Invoice not found');
    unpost_document('invoice', $invoiceId);

    $lines = [['1100', (float) $inv['total'], 0]];
    if ((float) $inv['subtotal'] > 0) $lines[] = ['4000', 0, (float) $inv['subtotal']];
    if ((float) $inv['tax_amount'] > 0) $lines[] = ['2100', 0, (float) $inv['tax_amount']];
    post_journal($inv['issue_date'], 'Invoice ' . $inv['invoice_no'], $lines, 'invoice', $invoiceId);

    // COGS from item cost snapshots.
    $cogs = (float) qv('SELECT COALESCE(SUM(qty * cost_price),0) FROM invoice_items WHERE invoice_id = ?', [$invoiceId]);
    if ($cogs > 0.005) {
        post_journal($inv['issue_date'], 'COGS ' . $inv['invoice_no'],
            [['5000', $cogs, 0], ['1200', 0, $cogs]], 'invoice', $invoiceId);
    }
}

/** Post a vendor bill: Inventory + Tax Receivable vs A/P. */
function post_bill(int $billId): void {
    $b = qr('SELECT * FROM bills WHERE id = ?', [$billId]);
    if (!$b) throw new RuntimeException('Bill not found');
    unpost_document('bill', $billId);

    $lines = [];
    if ((float) $b['subtotal'] > 0) $lines[] = ['1200', (float) $b['subtotal'], 0];
    if ((float) $b['tax_amount'] > 0) $lines[] = ['1300', (float) $b['tax_amount'], 0];
    $lines[] = ['2000', 0, (float) $b['total']];
    post_journal($b['bill_date'], 'Bill ' . $b['bill_no'], $lines, 'bill', $billId);
}

/** Post a payment: inbound = Bank/Cash vs A/R, outbound = A/P vs Bank/Cash. */
function post_payment(int $paymentId): void {
    $p = qr('SELECT * FROM payments WHERE id = ?', [$paymentId]);
    if (!$p) throw new RuntimeException('Payment not found');
    unpost_document('payment', $paymentId);

    $cashAcct = $p['method'] === 'cash' ? '1000' : '1010';
    $docNo = $p['ref_type'] === 'invoice'
        ? qv('SELECT invoice_no FROM invoices WHERE id = ?', [$p['ref_id']])
        : qv('SELECT bill_no FROM bills WHERE id = ?', [$p['ref_id']]);

    if ($p['direction'] === 'inbound') {
        $lines = [[$cashAcct, (float) $p['amount'], 0], ['1100', 0, (float) $p['amount']]];
    } else {
        $lines = [['2000', (float) $p['amount'], 0], [$cashAcct, 0, (float) $p['amount']]];
    }
    post_journal($p['payment_date'], 'Payment for ' . $docNo, $lines, 'payment', $paymentId);
}

/** Post a stock adjustment: value delta hits Inventory vs 6100 Inventory Adjustments. */
function post_adjustment(int $adjId): void {
    $adj = qr('SELECT * FROM stock_adjustments WHERE id = ?', [$adjId]);
    if (!$adj) throw new RuntimeException('Adjustment not found');
    unpost_document('adjustment', $adjId);

    $delta = (float) qv('SELECT COALESCE(SUM(qty_delta * unit_cost),0) FROM stock_adjustment_items WHERE adjustment_id = ?', [$adjId]);
    if (abs($delta) < 0.005) return; // quantity-only correction, no value impact
    if ($delta > 0) {
        $lines = [['1200', $delta, 0], ['6100', 0, $delta]];
    } else {
        $lines = [['6100', -$delta, 0], ['1200', 0, -$delta]];
    }
    post_journal($adj['adjustment_date'], 'Stock adjustment ' . $adj['adjustment_no'], $lines, 'adjustment', $adjId);
}

/** Record a stock movement (signed qty). */
function stock_move(int $productId, float $qty, string $reason, ?string $refType = null, ?int $refId = null, ?string $note = null): void {
    qx('INSERT INTO stock_moves (product_id, qty, reason, ref_type, ref_id, note, created_by) VALUES (?,?,?,?,?,?,?)',
        [$productId, $qty, $reason, $refType, $refId, $note, $_SESSION['user_id'] ?? null]);
}

/** Current stock on hand for a product. */
function stock_on_hand(int $productId): float {
    return (float) (qv('SELECT COALESCE(SUM(qty),0) FROM stock_moves WHERE product_id = ?', [$productId]) ?? 0);
}

/** Recompute invoice status from payments. */
function refresh_invoice_status(int $invoiceId): void {
    $inv = qr('SELECT status, total, amount_paid FROM invoices WHERE id = ?', [$invoiceId]);
    if (!$inv || $inv['status'] === 'void' || $inv['status'] === 'draft') return;
    $paid = (float) $inv['amount_paid'];
    $status = $paid >= (float) $inv['total'] - 0.005 ? 'paid' : ($paid > 0 ? 'partial' : 'sent');
    qx('UPDATE invoices SET status = ? WHERE id = ?', [$status, $invoiceId]);
}

/** Recompute bill status from payments. */
function refresh_bill_status(int $billId): void {
    $b = qr('SELECT status, total, amount_paid FROM bills WHERE id = ?', [$billId]);
    if (!$b || $b['status'] === 'void') return;
    $paid = (float) $b['amount_paid'];
    $status = $paid >= (float) $b['total'] - 0.005 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid');
    qx('UPDATE bills SET status = ? WHERE id = ?', [$status, $billId]);
}
