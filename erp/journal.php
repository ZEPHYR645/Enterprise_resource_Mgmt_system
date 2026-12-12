<?php
require_once __DIR__ . '/lib/forms.php';
require_role([]);

require_login();
$accounts = qa('SELECT * FROM accounts WHERE active = 1 ORDER BY code');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'manual') {
        $date = post_date('entry_date', today());
        $memo = trim($_POST['memo'] ?? '');
        $lines = $_POST['jl'] ?? [];
        $errors = [];
        $clean = [];
        $dr = 0.0; $cr = 0.0;
        foreach ($lines as $ln) {
            $acc = (int) ($ln['account_id'] ?? 0);
            $d = round((float) ($ln['debit'] ?? 0), 2);
            $c = round((float) ($ln['credit'] ?? 0), 2);
            if (!$acc || ($d <= 0 && $c <= 0)) continue;
            if ($d > 0 && $c > 0) { $errors[] = 'A line cannot have both a debit and a credit.'; }
            $clean[] = [$acc, $d, $c];
            $dr += $d; $cr += $c;
        }
        if (count($clean) < 2) $errors[] = 'A journal entry needs at least two lines.';
        if (abs($dr - $cr) > 0.005) $errors[] = sprintf('Entry is not balanced: DR %.2f vs CR %.2f.', $dr, $cr);
        if ($memo === '') $errors[] = 'Memo is required.';

        if (!$errors) {
            try {
                tx(function () use ($date, $memo, $clean) {
                    $uid = $_SESSION['user_id'];
                    $entryId = qi('INSERT INTO journal_entries (entry_date, memo, ref_type, created_by) VALUES (?,?,?,?)',
                        [$date, $memo, 'manual', $uid]);
                    $st = db()->prepare('INSERT INTO journal_lines (entry_id, account_id, debit, credit) VALUES (?,?,?,?)');
                    foreach ($clean as [$acc, $d, $c]) $st->execute([$entryId, $acc, $d, $c]);
                });
                audit('journal.manual', $memo);
                flash('success', 'Journal entry posted.');
                redirect(BASE_URL . '/journal.php');
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
        foreach ($errors as $er) flash('error', $er);
        redirect(BASE_URL . '/journal.php#manual');
    }
}

// --------------------------------------------------------------- list ----
$account = (int) ($_GET['account_id'] ?? 0);
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$where = ['1=1']; $params = [];
if ($account) { $where[] = 'EXISTS (SELECT 1 FROM journal_lines jl WHERE jl.entry_id = je.id AND jl.account_id = ?)'; $params[] = $account; }
if ($from) { $where[] = 'je.entry_date >= ?'; $params[] = $from; }
if ($to) { $where[] = 'je.entry_date <= ?'; $params[] = $to; }

$entries = qa('SELECT je.*, u.full_name FROM journal_entries je LEFT JOIN users u ON u.id = je.created_by
    WHERE ' . implode(' AND ', $where) . ' ORDER BY je.entry_date DESC, je.id DESC LIMIT 200', $params);
$entryIds = array_column($entries, 'id');
$linesByEntry = [];
if ($entryIds) {
    $in = implode(',', array_map('intval', $entryIds));
    foreach (qa("SELECT jl.*, a.code, a.name FROM journal_lines jl JOIN accounts a ON a.id = jl.account_id WHERE jl.entry_id IN ($in) ORDER BY a.code") as $l) {
        $linesByEntry[(int) $l['entry_id']][] = $l;
    }
}

page_header('Journal', 'journal',
    '<a class="btn btn-ghost" href="' . BASE_URL . '/ledger.php">Ledger</a>'
    . '<a class="btn btn-primary" href="#manual">+ Manual entry</a>',
    'Every posting, auto and manual');
?>
<div class="card">
  <div class="card-body">
    <form class="filters" method="get">
      <div class="field">
        <label for="account_id">Contains account</label>
        <select id="account_id" name="account_id" onchange="this.form.submit()">
          <option value="0">All accounts</option>
          <?php foreach ($accounts as $a): ?>
            <option value="<?= (int) $a['id'] ?>" <?= $account === (int) $a['id'] ? 'selected' : '' ?>><?= e($a['code']) ?> <?= e($a['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label for="from">From</label><input type="date" id="from" name="from" class="mono" value="<?= e($from) ?>"></div>
      <div class="field"><label for="to">To</label><input type="date" id="to" name="to" class="mono" value="<?= e($to) ?>"></div>
      <button class="btn btn-ghost" type="submit">Filter</button>
    </form>

    <div class="table-wrap"><table class="grid">
      <thead><tr><th>Date</th><th>Memo</th><th>Ref</th><th>Account</th><th class="num">Debit</th><th class="num">Credit</th><th>By</th></tr></thead>
      <tbody>
      <?php if (!$entries): ?>
        <tr><td colspan="7"><div class="empty"><p>No journal entries match.</p></div></td></tr>
      <?php else: foreach ($entries as $en): ?>
        <tr style="background:#F4F7FB">
          <td class="mono"><?= e($en['entry_date']) ?></td>
          <td colspan="4"><strong><?= e($en['memo']) ?></strong>
            <?php if ($en['ref_type']): ?><span class="badge"><?= e($en['ref_type']) ?> #<?= (int) $en['ref_id'] ?></span><?php endif; ?>
          </td>
          <td class="num mono">#<?= (int) $en['id'] ?></td>
          <td style="font-size:.78rem;color:var(--muted)"><?= e($en['full_name'] ?? '—') ?></td>
        </tr>
        <?php foreach ($linesByEntry[(int) $en['id']] ?? [] as $l): ?>
          <tr>
            <td></td>
            <td></td>
            <td></td>
            <td class="mono"><?= e($l['code']) ?> <?= e($l['name']) ?></td>
            <td class="num"><?= (float) $l['debit'] > 0 ? money($l['debit']) : '' ?></td>
            <td class="num"><?= (float) $l['credit'] > 0 ? money($l['credit']) : '' ?></td>
            <td></td>
          </tr>
        <?php endforeach; ?>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </div>
</div>

<div class="card" id="manual">
  <div class="card-head"><h3>Manual journal entry</h3><span class="label-tag">must balance</span></div>
  <div class="card-body">
    <form method="post" action="<?= BASE_URL ?>/journal.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="manual">
      <div class="form-grid" style="margin-bottom:18px">
        <div class="field">
          <label for="entry_date">Date</label>
          <input type="date" id="entry_date" name="entry_date" class="mono" value="<?= today() ?>">
        </div>
        <div class="field">
          <label for="memo">Memo <span class="req">*</span></label>
          <input type="text" id="memo" name="memo" placeholder="e.g. Monthly rent" required>
        </div>
      </div>
      <table class="grid" id="jl-editor">
        <thead><tr><th style="width:50%">Account</th><th class="num" style="width:140px">Debit</th><th class="num" style="width:140px">Credit</th><th style="width:40px"></th></tr></thead>
        <tbody>
          <?php for ($i = 0; $i < 2; $i++): ?>
          <tr class="item-row">
            <td>
              <select name="jl[<?= $i ?>][account_id]">
                <option value="">— account —</option>
                <?php foreach ($accounts as $a): ?>
                  <option value="<?= (int) $a['id'] ?>"><?= e($a['code']) ?> — <?= e($a['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </td>
            <td class="num"><input type="number" step="0.01" min="0" name="jl[<?= $i ?>][debit]" class="mono" style="width:140px;text-align:right"></td>
            <td class="num"><input type="number" step="0.01" min="0" name="jl[<?= $i ?>][credit]" class="mono" style="width:140px;text-align:right"></td>
            <td></td>
          </tr>
          <?php endfor; ?>
        </tbody>
      </table>
      <button class="btn btn-ghost btn-sm" type="button" style="margin:12px 0" onclick="journalAddRow()">+ Add line</button>
      <div class="form-row-actions">
        <button class="btn btn-primary" type="submit">Post entry</button>
      </div>
    </form>
  </div>
</div>

<script>
function journalAddRow() {
  var tb = document.querySelector('#jl-editor tbody');
  var i = tb.querySelectorAll('tr').length;
  var tr = document.createElement('tr');
  tr.className = 'item-row';
  var opts = document.querySelector('#jl-editor select').innerHTML;
  tr.innerHTML = '<td><select name="jl[' + i + '][account_id]">' + opts + '</select></td>'
    + '<td class="num"><input type="number" step="0.01" min="0" name="jl[' + i + '][debit]" class="mono" style="width:140px;text-align:right"></td>'
    + '<td class="num"><input type="number" step="0.01" min="0" name="jl[' + i + '][credit]" class="mono" style="width:140px;text-align:right"></td>'
    + '<td class="num"><button type="button" class="btn btn-danger btn-sm" onclick="this.closest(\'tr\').remove()">×</button></td>';
  tb.appendChild(tr);
}
</script>
<?php page_footer(); ?>
