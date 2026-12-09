<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('reports.finance');
$period = resolve_report_period('this_month'); $tab = input($_GET, 'tab', 'pnl'); $from = $period['from']; $to = $period['to'];
$bs = account_balances(null, $to); $pnl = gl_pnl($from, $to);
$ytdFrom = substr($to, 0, 4) . '-01-01';
$groups = ['asset' => 'Assets', 'liability' => 'Liabilities', 'equity' => 'Equity'];
$ret = 0.0; foreach ($bs as $r) if (in_array($r['type'], ['revenue', 'cogs', 'expense'])) $ret += in_array($r['type'], ['revenue']) ? $r['balance'] : -$r['balance'];
if (input($_GET, 'csv') && $tab === 'tb') { $o = []; foreach ($bs as $r) if (abs($r['debit']) + abs($r['credit']) > 0.004) $o[] = [$r['code'], $r['name'], round($r['debit'], 2), round($r['credit'], 2)]; csv_download('trial-balance.csv', ['Code', 'Account', 'Debit', 'Credit'], $o); }
$pageTitle = 'Financial Statements';
require __DIR__ . '/../includes/header.php';
page_header('Financial statements', 'Generated from the general ledger in ' . e(base_currency()) . '.', '<button class="btn btn-secondary" onclick="window.print()">' . icon('printer', 15) . ' Print</button>');
nav_finance(); render_period_filter($period, ['tab' => $tab]);
echo '<div class="mb-3">' . filter_chips('tab', ['pnl' => 'Profit & loss', 'bs' => 'Balance sheet', 'cf' => 'Cash flow', 'tb' => 'Trial balance'], $tab) . '</div>';
$line = fn($l, $v, $cls = '') => '<tr class="' . $cls . '"><td>' . $l . '</td><td class="num">' . number_format($v, 2) . '</td></tr>';
if ($tab === 'pnl'): ?>
<div class="card flush" style="max-width:760px"><div class="card-head"><div><h3>Profit &amp; loss</h3><div class="sub"><?= e(fmt_date($from)) ?> – <?= e(fmt_date($to)) ?></div></div></div><div class="table-wrap"><table class="data-table"><tbody>
<tr><td colspan="2" class="strong" style="background:var(--surface-soft)">Revenue</td></tr><?php foreach ($pnl['revenue_lines'] as $r) echo $line('&nbsp;&nbsp;' . e($r['name']), $r['balance']); echo $line('<strong>Total revenue</strong>', $pnl['revenue'], 'strong'); ?>
<tr><td colspan="2" class="strong" style="background:var(--surface-soft)">Direct job costs</td></tr><?php foreach ($pnl['cogs_lines'] as $r) echo $line('&nbsp;&nbsp;' . e($r['name']), $r['balance']); echo $line('<strong>Total direct costs</strong>', $pnl['cogs'], 'strong'); ?>
<tr style="background:#F2FBF6"><td class="strong">Gross profit <span class="text-muted">(<?= number_format($pnl['gross_margin'], 1) ?>%)</span></td><td class="num strong"><?= number_format($pnl['gross_profit'], 2) ?></td></tr>
<tr><td colspan="2" class="strong" style="background:var(--surface-soft)">Operating expenses</td></tr><?php foreach ($pnl['opex'] as $r) echo $line('&nbsp;&nbsp;' . e($r['name']), $r['balance']); echo $line('<strong>Total operating expenses</strong>', $pnl['opex_total'], 'strong'); ?>
<?php foreach ($pnl['other_lines'] as $r) echo $line(e($r['name']), $r['balance']); ?>
<tr style="background:var(--surface-soft)"><td class="strong">Net profit <span class="text-muted">(<?= number_format($pnl['net_margin'], 1) ?>%)</span></td><td class="num strong <?= $pnl['net_profit'] < 0 ? 'text-error' : 'text-success' ?>"><?= number_format($pnl['net_profit'], 2) ?></td></tr></tbody></table></div></div>
<?php elseif ($tab === 'bs'): ?>
<div class="card flush" style="max-width:760px"><div class="card-head"><div><h3>Balance sheet</h3><div class="sub">As at <?= e(fmt_date($to)) ?></div></div></div><div class="table-wrap"><table class="data-table"><tbody>
<?php foreach ($groups as $t => $lbl): $sum = 0; echo '<tr><td colspan="2" class="strong" style="background:var(--surface-soft)">' . $lbl . '</td></tr>'; foreach ($bs as $r) { if ($r['type'] !== $t || abs($r['balance']) < 0.005) continue; $sum += $r['balance']; echo $line('&nbsp;&nbsp;' . e($r['code'] . ' · ' . $r['name']), $r['balance']); }
  if ($t === 'equity') { echo $line('&nbsp;&nbsp;Current & retained earnings (all periods to date)', $ret); $sum += $ret; } echo $line('<strong>Total ' . strtolower($lbl) . '</strong>', $sum, 'strong'); $tot[$t] = $sum; endforeach; ?>
<tr style="background:var(--surface-soft)"><td class="strong">Check: assets − (liabilities + equity)</td><td class="num strong <?= abs($tot['asset'] - $tot['liability'] - $tot['equity']) < 0.01 ? 'text-success' : 'text-error' ?>"><?= number_format($tot['asset'] - $tot['liability'] - $tot['equity'], 2) ?></td></tr></tbody></table></div></div>
<?php elseif ($tab === 'cf'): $cf = cash_flow($from, $to); ?>
<div class="card flush" style="max-width:760px"><div class="card-head"><div><h3>Cash flow statement</h3><div class="sub">Direct method · <?= e(fmt_date($from)) ?> – <?= e(fmt_date($to)) ?></div></div></div><div class="table-wrap"><table class="data-table"><tbody>
<?= $line('Opening cash & bank', $cf['opening'], 'strong') ?><tr><td colspan="2" class="strong" style="background:var(--surface-soft)">Operating activities</td></tr><?php foreach ($cf['operating'] as $l => $v) echo $line('&nbsp;&nbsp;' . e($l), $v); ?>
<tr><td colspan="2" class="strong" style="background:var(--surface-soft)">Investing activities</td></tr><?php foreach ($cf['investing'] as $l => $v) echo $line('&nbsp;&nbsp;' . e($l), $v); ?><tr><td colspan="2" class="strong" style="background:var(--surface-soft)">Financing activities</td></tr><?php foreach ($cf['financing'] as $l => $v) echo $line('&nbsp;&nbsp;' . e($l), $v); ?>
<?= $line('Net change in cash', $cf['net'], 'strong') ?><?= $line('Closing cash & bank', $cf['closing'], 'strong') ?></tbody></table></div></div>
<?php else: $td = $tc = 0; ?>
<div class="card flush" style="max-width:860px"><div class="card-head"><div><h3>Trial balance</h3><div class="sub">As at <?= e(fmt_date($to)) ?></div></div><a class="btn btn-secondary btn-sm" href="<?= e(query_with(['csv' => 1])) ?>">Export CSV</a></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Account</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead><tbody>
<?php foreach ($bs as $r): $net = $r['debit'] - $r['credit']; if (abs($net) < 0.005) continue; $d = $net > 0 ? $net : 0; $c = $net < 0 ? -$net : 0; $td += $d; $tc += $c; ?><tr><td><span class="mono"><?= e($r['code']) ?></span> · <?= e($r['name']) ?></td><td class="num"><?= $d ? number_format($d, 2) : '' ?></td><td class="num"><?= $c ? number_format($c, 2) : '' ?></td></tr><?php endforeach; ?></tbody>
<tfoot><tr><td>Totals</td><td class="num"><?= number_format($td, 2) ?></td><td class="num"><?= number_format($tc, 2) ?></td></tr></tfoot></table></div></div>
<?php endif; require __DIR__ . '/../includes/footer.php'; ?>
