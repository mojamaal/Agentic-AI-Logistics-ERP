<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('finance.view');
$pdo = db(); $id = input_int($_GET, 'id'); $s = $pdo->prepare('SELECT je.*, u.full_name FROM journal_entries je LEFT JOIN users u ON u.id = je.created_by WHERE je.id = :i'); $s->execute([':i' => $id]); $je = $s->fetch();
if (!$je) { flash('error', 'Entry not found.'); redirect('/finance/journal.php'); }
$ls = $pdo->prepare('SELECT jl.*, a.code, a.name FROM journal_lines jl JOIN accounts a ON a.id = jl.account_id WHERE jl.entry_id = :i ORDER BY jl.id'); $ls->execute([':i' => $id]); $ls = $ls->fetchAll(); $l = journal_ref_link($je['ref_type'], $je['ref_id']);
$pageTitle = $je['je_no'];
require __DIR__ . '/../includes/header.php';
page_header($je['je_no'], e($je['description']), $l ? btn_link($l, 'Source document', 'file-text') : '', [['Journal', '/finance/journal.php'], [$je['je_no'], null]]);
nav_finance();
?>
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Account</th><th>Memo</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead><tbody><?php foreach ($ls as $x): ?><tr><td><a class="link" href="<?= e(app_url('/finance/ledger.php?account=' . $x['code'])) ?>"><span class="mono"><?= e($x['code']) ?></span> · <?= e($x['name']) ?></a></td><td class="text-secondary"><?= e($x['memo']) ?></td><td class="num"><?= $x['debit'] > 0 ? number_format($x['debit'], 2) : '' ?></td><td class="num"><?= $x['credit'] > 0 ? number_format($x['credit'], 2) : '' ?></td></tr><?php endforeach; ?></tbody>
<tfoot><tr><td colspan="2">Total</td><td class="num"><?= number_format(array_sum(array_column($ls, 'debit')), 2) ?></td><td class="num"><?= number_format(array_sum(array_column($ls, 'credit')), 2) ?></td></tr></tfoot></table></div></div>
<p class="text-muted text-sm mt-3">Posted <?= e(fmt_date($je['entry_date'])) ?> by <?= e($je['full_name'] ?: 'System') ?> · reference <?= e($je['ref_no'] ?: '—') ?></p>
<?php require __DIR__ . '/../includes/footer.php'; ?>
