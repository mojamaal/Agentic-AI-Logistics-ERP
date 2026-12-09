<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('finance.view');
$pdo = db(); $period = resolve_report_period('this_month'); $code = input($_GET, 'account');
$accts = $pdo->query('SELECT code, name, type FROM accounts WHERE is_active = 1 ORDER BY code')->fetchAll();
$pageTitle = 'General Ledger';
require __DIR__ . '/../includes/header.php';
page_header('General ledger', 'Chart of accounts with balances; open any account for its full transaction list.');
nav_finance(); render_period_filter($period, ['account' => $code]);
if ($code !== ''): $led = ledger_lines($code, $period['from'], $period['to']); if (!$led['account']) { echo '<div class="alert alert-error">Account not found.</div>'; } if ($led['account']): ?>
<div class="card flush"><div class="card-head"><div><h3><?= e($code . ' · ' . $led['account']['name']) ?></h3><div class="sub">Opening balance <?= format_money($led['opening']) ?></div></div><a class="btn btn-secondary btn-sm" href="<?= e(query_with(['account' => null])) ?>">← All accounts</a></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Date</th><th>Entry</th><th>Description</th><th class="num">Debit</th><th class="num">Credit</th><th class="num">Balance</th></tr></thead><tbody>
<?php foreach ($led['lines'] as $l): $lnk = journal_ref_link($l['ref_type'], $l['ref_id']); ?><tr><td><?= e(fmt_date($l['entry_date'])) ?></td><td class="mono"><a class="link" href="<?= e(app_url('/finance/journal_view.php?id=' . $l['entry_id'])) ?>"><?= e($l['je_no']) ?></a></td><td><?= $lnk ? '<a class="link" href="' . e(app_url($lnk)) . '">' . e($l['description']) . '</a>' : e($l['description']) ?><div class="cell-sub"><?= e($l['memo']) ?></div></td><td class="num"><?= $l['debit'] > 0 ? number_format($l['debit'], 2) : '' ?></td><td class="num"><?= $l['credit'] > 0 ? number_format($l['credit'], 2) : '' ?></td><td class="num strong"><?= number_format($l['balance'], 2) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$led['lines']) echo empty_state('book-open', 'No postings in this period'); ?></div></div>
<?php endif; else: $bal = account_balances($period['from'], $period['to']); $tb = account_balances(null, $period['to']); $td = $tc = 0; ?>
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Account</th><th>Type</th><th class="num">Period debit</th><th class="num">Period credit</th><th class="num">Balance at <?= e(fmt_date($period['to'])) ?></th></tr></thead><tbody>
<?php foreach ($accts as $a): $x = $bal[$a['code']]; $y = $tb[$a['code']]; if (abs($x['debit']) + abs($x['credit']) + abs($y['balance']) < 0.005) continue; ?><tr><td><a class="link" href="<?= e(query_with(['account' => $a['code']])) ?>"><span class="mono"><?= e($a['code']) ?></span> · <?= e($a['name']) ?></a></td><td class="text-secondary"><?= e(ucfirst($a['type'])) ?></td><td class="num"><?= number_format($x['debit'], 2) ?></td><td class="num"><?= number_format($x['credit'], 2) ?></td><td class="num strong"><?= number_format($y['balance'], 2) ?></td></tr><?php $td += $x['debit']; $tc += $x['credit']; endforeach; ?></tbody><tfoot><tr><td colspan="2">Totals</td><td class="num"><?= number_format($td, 2) ?></td><td class="num"><?= number_format($tc, 2) ?></td><td></td></tr></tfoot></table></div></div>
<?php endif; require __DIR__ . '/../includes/footer.php'; ?>
