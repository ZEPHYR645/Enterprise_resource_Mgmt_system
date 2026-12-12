<?php
require_once __DIR__ . '/lib/forms.php';
require_role([]);

require_login();

$tab = $_GET['tab'] ?? 'trial';
$from = $_GET['from'] ?? date('Y-01-01');
$to = $_GET['to'] ?? today();

/** Account balances with movement over an inclusive date range.
 *  Join order matters: filter entries by date first, then attach lines. */
function period_balances(string $from, string $to): array {
    return qa('SELECT a.id, a.code, a.name, a.type,
        COALESCE(SUM(jl.debit), 0) AS dr, COALESCE(SUM(jl.credit), 0) AS cr
        FROM accounts a
        LEFT JOIN journal_entries je ON je.entry_date BETWEEN ? AND ?
        LEFT JOIN journal_lines jl ON jl.entry_id = je.id AND jl.account_id = a.id
        WHERE a.active = 1
        GROUP BY a.id, a.code, a.name, a.type
        ORDER BY a.code', [$from, $to]);
}

$tabs = ['trial' => 'Trial balance', 'pnl' => 'Profit & loss', 'bs' => 'Balance sheet'];
$tabLinks = '';
foreach ($tabs as $k => $label) {
    $tabLinks .= '<a class="btn ' . ($tab === $k ? 'btn-primary' : 'btn-ghost') . '" href="?tab=' . $k . '&from=' . urlencode($from) . '&to=' . urlencode($to) . '">' . e($label) . '</a>';
}

page_header('Reports', 'reports', $tabLinks, 'Generated from the double-entry ledger · ' . $from . ' → ' . $to);
?>
<div class="card">
  <div class="card-body">
    <form class="filters" method="get">
      <input type="hidden" name="tab" value="<?= e($tab) ?>">
      <div class="field"><label for="from">From</label><input type="date" id="from" name="from" class="mono" value="<?= e($from) ?>"></div>
      <div class="field"><label for="to">To</label><input type="date" id="to" name="to" class="mono" value="<?= e($to) ?>"></div>
      <button class="btn btn-ghost" type="submit">Run</button>
      <button class="btn btn-ghost" type="button" data-print>Print</button>
    </form>

    <?php if ($tab === 'trial'): ?>
      <?php
      $rows = period_balances($from, $to);
      $tdr = $tcr = 0.0;
      ?>
      <h3 style="margin-bottom:12px">Trial balance · <?= e($from) ?> → <?= e($to) ?></h3>
      <div class="table-wrap"><table class="grid">
        <thead><tr><th>Code</th><th>Account</th><th>Type</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r):
            $dr = (float) $r['dr']; $cr = (float) $r['cr'];
            if (abs($dr - $cr) < 0.005) continue;
            $tdr += $dr; $tcr += $cr; ?>
          <tr>
            <td class="mono"><?= e($r['code']) ?></td>
            <td><?= e($r['name']) ?></td>
            <td><span class="badge"><?= e($r['type']) ?></span></td>
            <td class="num"><?= $dr > 0 ? money($dr) : '' ?></td>
            <td class="num"><?= $cr > 0 ? money($cr) : '' ?></td>
          </tr>
        <?php endforeach; ?>
          <tr class="total-row">
            <td colspan="3" style="text-align:right">Totals</td>
            <td class="num"><?= money($tdr) ?></td>
            <td class="num"><?= money($tcr) ?></td>
          </tr>
          <?php if (abs($tdr - $tcr) > 0.005): ?>
          <tr><td colspan="5" class="alert alert-error" style="margin:8px 0">Out of balance by <?= money(abs($tdr - $tcr)) ?> — investigate the journal.</td></tr>
          <?php else: ?>
          <tr><td colspan="5" style="color:var(--ok);padding-top:10px">Balanced — total debits equal total credits.</td></tr>
          <?php endif; ?>
        </tbody>
      </table></div>

    <?php elseif ($tab === 'pnl'): ?>
      <?php
      $rows = period_balances($from, $to);
      $income = []; $cogs = []; $opex = [];
      foreach ($rows as $r) {
        $net = (float) $r['dr'] - (float) $r['cr']; // income accounts are credit-normal
        if ($r['type'] !== 'income' && $r['type'] !== 'expense') continue;
        if ($r['type'] === 'income') { $income[] = ['r' => $r, 'v' => -$net]; continue; }
        if ($r['code'] === '5000') { $cogs[] = ['r' => $r, 'v' => $net]; continue; }
        $opex[] = ['r' => $r, 'v' => $net];
      }
      $sum = function ($arr) { $t = 0.0; foreach ($arr as $x) $t += $x['v']; return $t; };
      $totalIncome = $sum($income); $totalCogs = $sum($cogs); $totalOpex = $sum($opex);
      $gross = $totalIncome - $totalCogs;
      $net = $gross - $totalOpex;
      ?>
      <h3 style="margin-bottom:12px">Profit &amp; loss · <?= e($from) ?> → <?= e($to) ?></h3>
      <div class="cols-2">
        <div>
          <div class="dimline">INCOME</div>
          <table class="grid">
            <tbody>
            <?php foreach ($income as $x): ?>
              <tr><td class="mono"><?= e($x['r']['code']) ?></td><td><?= e($x['r']['name']) ?></td><td class="num"><?= money($x['v']) ?></td></tr>
            <?php endforeach; ?>
              <tr class="total-row"><td colspan="2" style="text-align:right">Total income</td><td class="num"><?= money($totalIncome) ?></td></tr>
            </tbody>
          </table>

          <div class="dimline" style="margin-top:24px">COST OF GOODS SOLD</div>
          <table class="grid">
            <tbody>
            <?php foreach ($cogs as $x): ?>
              <tr><td class="mono"><?= e($x['r']['code']) ?></td><td><?= e($x['r']['name']) ?></td><td class="num"><?= money($x['v']) ?></td></tr>
            <?php endforeach; ?>
              <tr class="total-row"><td colspan="2" style="text-align:right">Gross profit</td><td class="num"><?= money($gross) ?></td></tr>
            </tbody>
          </table>
        </div>
        <div>
          <div class="dimline">OPERATING EXPENSES</div>
          <table class="grid">
            <tbody>
            <?php foreach ($opex as $x): ?>
              <tr><td class="mono"><?= e($x['r']['code']) ?></td><td><?= e($x['r']['name']) ?></td><td class="num"><?= money($x['v']) ?></td></tr>
            <?php endforeach; ?>
              <tr class="total-row"><td colspan="2" style="text-align:right">Total expenses</td><td class="num"><?= money($totalOpex) ?></td></tr>
            </tbody>
          </table>
          <div class="kpi" style="margin-top:24px">
            <div class="kpi-label">Net <?= $net >= 0 ? 'profit' : 'loss' ?></div>
            <div class="kpi-value" style="color:<?= $net >= 0 ? 'var(--ok)' : 'var(--danger)' ?>"><?= money(abs($net)) ?></div>
          </div>
        </div>
      </div>

    <?php else: ?>
      <?php
      // Balance sheet: cumulative balances to the period end.
      $rows = qa('SELECT a.id, a.code, a.name, a.type,
            COALESCE(SUM(jl.debit),0) dr, COALESCE(SUM(jl.credit),0) cr
            FROM accounts a
            LEFT JOIN journal_entries je ON je.entry_date <= ?
            LEFT JOIN journal_lines jl ON jl.entry_id = je.id AND jl.account_id = a.id
            WHERE a.active = 1
            GROUP BY a.id, a.code, a.name, a.type ORDER BY a.code', [$to]);
      $byType = ['asset' => [], 'liability' => [], 'equity' => [], 'income' => [], 'expense' => []];
      $netIncome = 0.0;
      foreach ($rows as $r) {
        $net = (float) $r['dr'] - (float) $r['cr'];
        if ($r['type'] === 'income') { $byType['income'][] = ['r' => $r, 'v' => -$net]; $netIncome -= $net; }
        elseif ($r['type'] === 'expense') { $byType['expense'][] = ['r' => $r, 'v' => $net]; $netIncome -= $net; }
        else { $byType[$r['type']][] = ['r' => $r, 'v' => $net]; }
      }
      $sumType = function ($type) use ($byType) {
          $t = 0.0;
          foreach ($byType[$type] as $x) $t += $x['v'];
          return $t;
      };
      // Liability and equity accounts are credit-normal (negative net); flip to positive balances.
      $totalAssets = $sumType('asset');
      $totalLiab = -$sumType('liability');
      $totalEquity = -$sumType('equity') + $netIncome;
      ?>
      <h3 style="margin-bottom:12px">Balance sheet · as of <?= e($to) ?></h3>
      <div class="cols-2">
        <div>
          <div class="dimline">ASSETS</div>
          <table class="grid">
            <tbody>
            <?php foreach ($byType['asset'] as $x): if (abs($x['v']) < 0.005) continue; ?>
              <tr><td class="mono"><?= e($x['r']['code']) ?></td><td><?= e($x['r']['name']) ?></td><td class="num"><?= money($x['v']) ?></td></tr>
            <?php endforeach; ?>
              <tr class="total-row"><td colspan="2" style="text-align:right">Total assets</td><td class="num"><?= money($totalAssets) ?></td></tr>
            </tbody>
          </table>
        </div>
        <div>
          <div class="dimline">LIABILITIES</div>
          <table class="grid">
            <tbody>
            <?php foreach ($byType['liability'] as $x): if (abs($x['v']) < 0.005) continue; ?>
              <tr><td class="mono"><?= e($x['r']['code']) ?></td><td><?= e($x['r']['name']) ?></td><td class="num"><?= money(abs($x['v'])) ?></td></tr>
            <?php endforeach; ?>
              <tr class="total-row"><td colspan="2" style="text-align:right">Total liabilities</td><td class="num"><?= money(abs($totalLiab)) ?></td></tr>
            </tbody>
          </table>
          <div class="dimline" style="margin-top:24px">EQUITY</div>
          <table class="grid">
            <tbody>
            <?php foreach ($byType['equity'] as $x): if (abs($x['v']) < 0.005) continue; ?>
              <tr><td class="mono"><?= e($x['r']['code']) ?></td><td><?= e($x['r']['name']) ?></td><td class="num"><?= money(abs($x['v'])) ?></td></tr>
            <?php endforeach; ?>
              <tr><td></td><td>Net income (<?= e($from) ?> → <?= e($to) ?>)</td><td class="num"><?= money($netIncome) ?></td></tr>
              <tr class="total-row"><td colspan="2" style="text-align:right">Total equity</td><td class="num"><?= money(abs($totalEquity)) ?></td></tr>
            </tbody>
          </table>
          <div class="kpi" style="margin-top:24px">
            <div class="kpi-label">Liabilities + equity</div>
            <div class="kpi-value"><?= money(abs($totalLiab) + abs($totalEquity)) ?></div>
            <div class="kpi-note <?= abs($totalAssets - (abs($totalLiab) + abs($totalEquity))) > 0.01 ? 'neg' : 'pos' ?>">
              <?= abs($totalAssets - (abs($totalLiab) + abs($totalEquity))) > 0.01
                  ? 'off by ' . money(abs($totalAssets - (abs($totalLiab) + abs($totalEquity)))) . ' — check journal'
                  : 'matches total assets' ?>
            </div>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php page_footer(); ?>
