<?php
require_once __DIR__ . '/lib/forms.php';
require_role([]);

require_login();
$accounts = qa('SELECT * FROM accounts WHERE active = 1 ORDER BY code');

$accountId = (int) ($_GET['account_id'] ?? 0);
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$account = $accountId ? qr('SELECT * FROM accounts WHERE id = ?', [$accountId]) : null;

if ($account) {
    // Opening balance: everything before $from.
    $opening = 0.0;
    $opParams = [$accountId];
    $opSql = 'SELECT COALESCE(SUM(jl.debit - jl.credit),0) FROM journal_lines jl JOIN journal_entries je ON je.id = jl.entry_id WHERE jl.account_id = ?';
    if ($from) { $opSql .= ' AND je.entry_date < ?'; $opParams[] = $from; }
    $opening = (float) (qv($opSql, $opParams) ?? 0);

    $where = 'jl.account_id = ?'; $params = [$accountId];
    if ($from) { $where .= ' AND je.entry_date >= ?'; $params[] = $from; }
    if ($to) { $where .= ' AND je.entry_date <= ?'; $params[] = $to; }
    $rows = qa("SELECT jl.debit, jl.credit, je.entry_date, je.memo, je.ref_type, je.ref_id, je.id AS entry_id
        FROM journal_lines jl JOIN journal_entries je ON je.id = jl.entry_id
        WHERE $where ORDER BY je.entry_date, je.id, jl.id", $params);

    $drTotal = 0.0; $crTotal = 0.0;
    $running = $opening;
    foreach ($rows as &$r) {
        $drTotal += (float) $r['debit'];
        $crTotal += (float) $r['credit'];
        $running += (float) $r['debit'] - (float) $r['credit'];
        $r['balance'] = $running;
    }
    unset($r);

    $debitNormal = in_array($account['type'], ['asset', 'expense'], true);
} else {
    $rows = []; $drTotal = $crTotal = $running = 0.0; $opening = 0.0; $debitNormal = true;
}

page_header('Ledger', 'ledger',
    '<a class="btn btn-ghost" href="' . BASE_URL . '/journal.php">Journal</a>'
    . '<button class="btn btn-ghost" type="button" data-print>Print</button>',
    $account ? $account['code'] . ' · ' . $account['name'] . ' (' . $account['type'] . ')' : 'Select an account to view its ledger');
?>
<div class="card">
  <div class="card-body">
    <form class="filters" method="get">
      <div class="field" style="min-width:280px">
        <label for="account_id">Account</label>
        <select id="account_id" name="account_id" onchange="this.form.submit()">
          <option value="0">— select account —</option>
          <?php foreach ($accounts as $a): ?>
            <option value="<?= (int) $a['id'] ?>" <?= $accountId === (int) $a['id'] ? 'selected' : '' ?>><?= e($a['code']) ?> — <?= e($a['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label for="from">From</label><input type="date" id="from" name="from" class="mono" value="<?= e($from) ?>"></div>
      <div class="field"><label for="to">To</label><input type="date" id="to" name="to" class="mono" value="<?= e($to) ?>"></div>
      <button class="btn btn-ghost" type="submit">Apply</button>
    </form>

    <?php if ($account): ?>
      <div class="kpis" style="margin-bottom:18px">
        <div class="kpi">
          <div class="kpi-label">Opening balance (<?= e($from ?: 'all time') ?>)</div>
          <div class="kpi-value"><?= money($opening) ?></div>
        </div>
        <div class="kpi" style="animation-delay:80ms">
          <div class="kpi-label">Period movement</div>
          <div class="kpi-value"><?= money($drTotal - $crTotal) ?></div>
          <div class="kpi-note">DR <?= money($drTotal) ?> · CR <?= money($crTotal) ?></div>
        </div>
        <div class="kpi" style="animation-delay:160ms">
          <div class="kpi-label">Closing balance</div>
          <div class="kpi-value"><?= money(abs($running)) ?> <?= $running < 0 ? ($debitNormal ? 'CR' : 'DR') : ($debitNormal ? 'DR' : 'CR') ?></div>
        </div>
      </div>

      <div class="table-wrap"><table class="grid">
        <thead><tr><th>Date</th><th>Entry</th><th>Memo</th><th class="num">Debit</th><th class="num">Credit</th><th class="num">Balance</th></tr></thead>
        <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="6"><div class="empty"><p>No postings in this period.</p></div></td></tr>
        <?php else: foreach ($rows as $r): ?>
          <tr>
            <td class="mono"><?= e($r['entry_date']) ?></td>
            <td class="mono">#<?= (int) $r['entry_id'] ?><?= $r['ref_type'] ? ' <span class="badge">' . e($r['ref_type']) . '</span>' : '' ?></td>
            <td><?= e($r['memo']) ?></td>
            <td class="num"><?= (float) $r['debit'] > 0 ? money($r['debit']) : '' ?></td>
            <td class="num"><?= (float) $r['credit'] > 0 ? money($r['credit']) : '' ?></td>
            <td class="num"><strong><?= money(abs($r['balance'])) ?> <?= $r['balance'] < 0 ? 'CR' : 'DR' ?></strong></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table></div>
    <?php else: ?>
      <div class="empty">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
        <p>Choose an account above to inspect its ledger.</p>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php page_footer(); ?>
