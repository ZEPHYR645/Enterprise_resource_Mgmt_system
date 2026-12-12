<?php
require_once __DIR__ . '/db.php';

/** HTML-escape. */
function e(?string $s): string {
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** Format money with configured symbol. */
function money($n): string {
    static $sym = null;
    if ($sym === null) $sym = qv('SELECT currency_symbol FROM settings WHERE id = 1') ?: '$';
    return $sym . ' ' . number_format((float) $n, 2);
}

/** Format a number (qty). */
function num($n, int $dec = 2): string {
    return number_format((float) $n, $dec);
}

/** Today's date (Y-m-d). */
function today(): string {
    return date('Y-m-d');
}

/** Client-side redirect + halt. */
function redirect(string $url): void {
    header('Location: ' . $url);
    exit;
}

/** Set a flash message. */
function flash(string $type, string $msg): void {
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

/** Read and clear flash messages. */
function flashes(): array {
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/** CSRF token. */
function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="_csrf" value="' . csrf() . '">';
}

/** Validate CSRF on POST; abort with 400 on mismatch. */
function csrf_check(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $t = $_POST['_csrf'] ?? '';
        if (!is_string($t) || !hash_equals(csrf(), $t)) {
            http_response_code(400);
            exit('Invalid CSRF token. Go back and retry.');
        }
    }
}

/** Audit trail entry. */
function audit(string $action, string $details = ''): void {
    $uid = $_SESSION['user_id'] ?? null;
    qx('INSERT INTO audit_log (user_id, action, details) VALUES (?, ?, ?)', [$uid, $action, $details]);
}

/** Next document number, e.g. INV-2026-0007. */
function next_doc_no(string $type): string {
    $prefixMap = [
        'invoice' => 'invoice_prefix', 'quote' => 'quote_prefix', 'po' => 'po_prefix',
        'bill' => 'bill_prefix', 'receipt' => 'receipt_prefix', 'adjustment' => 'adj_prefix',
    ];
    $col = $prefixMap[$type];
    $prefix = qv("SELECT $col FROM settings WHERE id = 1");
    $year = (int) date('Y');
    qx('INSERT INTO doc_counters (doc_type, year, last_no) VALUES (?, ?, 0)
        ON DUPLICATE KEY UPDATE doc_type = doc_type', [$type, $year]);
    qx('UPDATE doc_counters SET last_no = last_no + 1 WHERE doc_type = ? AND year = ?', [$type, $year]);
    $no = (int) qv('SELECT last_no FROM doc_counters WHERE doc_type = ? AND year = ?', [$type, $year]);
    return sprintf('%s%d-%04d', $prefix, $year, $no);
}

/** Settings row (cached per request). */
function settings(): array {
    static $s = null;
    if ($s === null) $s = qr('SELECT * FROM settings WHERE id = 1') ?: [];
    return $s;
}

/** Days between two Y-m-d dates ($b - $a). */
function days_between(string $a, string $b): int {
    return (int) round((strtotime($b) - strtotime($a)) / 86400);
}

/** Colored status badge for document statuses. */
function status_badge(string $status): string {
    $map = [
        'draft' => '', 'sent' => 'info', 'partial' => 'warn', 'paid' => 'ok',
        'unpaid' => 'warn', 'void' => 'danger', 'accepted' => 'ok', 'rejected' => 'danger',
        'converted' => 'info', 'ordered' => 'info', 'received' => 'ok', 'billed' => 'ok',
        'cancelled' => 'danger',
    ];
    $cls = $map[$status] ?? '';
    return '<span class="badge ' . $cls . '">' . e($status) . '</span>';
}

/** Convert POSTed date (yyyy-mm-dd) or fall back. */
function post_date(string $key, ?string $fallback = null): ?string {
    $v = $_POST[$key] ?? '';
    if ($v && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return $v;
    return $fallback;
}
