<?php
require_once __DIR__ . '/posting.php';

/**
 * Effects of posting an invoice: stock out + journal entries.
 * Idempotent: clears previous moves/entries for this invoice first.
 */
function invoice_post_effects(int $invoiceId, string $issueDate): void {
    // Reset prior effects (re-post after edit).
    $moves = qa('SELECT * FROM stock_moves WHERE ref_type = "invoice" AND ref_id = ?', [$invoiceId]);
    foreach ($moves as $m) stock_move((int) $m['product_id'], -(float) $m['qty'], 'invoice', 'invoice', $invoiceId, 'Reversal (re-post)');
    foreach ($moves as $m) qx('DELETE FROM stock_moves WHERE id = ?', [(int) $m['id']]);

    foreach (qa('SELECT * FROM invoice_items WHERE invoice_id = ?', [$invoiceId]) as $it) {
        if ($it['product_id'] && (float) $it['qty'] > 0) {
            $tracked = (int) (qv('SELECT track_inventory FROM products WHERE id = ?', [$it['product_id']]) ?? 0);
            if ($tracked) stock_move((int) $it['product_id'], -(float) $it['qty'], 'invoice', 'invoice', $invoiceId, 'Invoice ' . $invoiceId);
        }
    }
    post_invoice($invoiceId);
}
