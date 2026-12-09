<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('finance.view');
$pdo = db(); $code = input($_GET, 'account', '1010'); if (!isset(bank_account_codes()[$code])) $code = '1010'; $aid = acct_id($code); $today = app_today();
if (is_post() && can('expenses.manage')) {
    verify_csrf();
    try {
        $ids = array_map('intval', $_POST['clear'] ?? []); $stmtBal = input_float($_POST, 'statement_balance'); $date = input_date($_POST, 'statement_date', $today);
        $prev = (float) $pdo->query("SELECT COALESCE(SUM(jl.debit - jl.credit),0) FROM journal_lines jl WHERE jl.account_id = $aid AND jl.reconciled_id IS NOT NULL")->fetchColumn();
        $sel = 0.0; if ($ids) $sel = (float) $pdo->query('SELECT COALESCE(SUM(debit - credit),0) FROM journal_lines WHERE account_id = ' . $aid . ' AND reconciled_id IS NULL AND id IN (' . implode(',', $ids) . ')')->fetchColumn();
        $cleared = round2($prev + $sel);
        if (abs($cleared - $stmtBal) > 0.009) throw new RuntimeException('Cleared balance ' . number_format($cleared, 2) . ' does not equal the statement balance ' . number_format($stmtBal, 2) . ' (difference ' . number_format($stmtBal - $cleared, 2) . '). Tick the items that appear on the statement.');
        $pdo->prepare('INSERT INTO bank_reconciliations (account_code, statement_date, statement_balance, cleared_balance, completed_by) VALUES (:a,:d,:s,:c,:u)')->execute([':a' => $code, ':d' => $date, ':s' => $stmtBal, ':c' => $cleared, ':u' => current_user()['id']]); $rid = (int) $pdo->lastInsertId();
        if ($ids) $pdo->exec("UPDATE journal_lines SET reconciled_id = $rid WHERE account_id = $aid AND reconciled_id IS NULL AND id IN (" . implode(',', $ids) . ')');
        log_activity('bank_reconcile', bank_account_codes()[$code] . ' reconciled to statement ' . number_format($stmtBal, 2) . ' as at ' . fmt_date($date), 'account', null); flash('success', 'Reconciliation completed — ' . count($ids) . ' item(s) cleared.');
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/finance/reconcile.php?account=' . $code);
}
$items = $pdo->query("SELECT jl.id, jl.debit, jl.credit, je.entry_date, je.description, je.je_no FROM journal_lines jl JOIN journal_entries je ON je.id = jl.entry_id WHERE jl.account_id = $aid AND jl.reconciled_id IS NULL ORDER BY je.entry_date, jl.id")->fetchAll();
$prev = (float) $pdo->query("SELECT COALESCE(SUM(jl.debit - jl.credit),0) FROM journal_lines jl WHERE jl.account_id = $aid AND jl.reconciled_id IS NOT NULL")->fetchColumn();
$hist = $pdo->query("SELECT r.*, u.full_name FROM bank_reconciliations r LEFT JOIN users u ON u.id = r.completed_by WHERE r.account_code = '$code' ORDER BY r.id DESC LIMIT 6")->fetchAll();
$pageTitle = 'Bank Reconciliation';
require __DIR__ . '/../includes/header.php';
page_header('Bank reconciliation', 'Tick the transactions that appear on your bank statement and enter the statement’s closing balance. The difference must be zero.');
nav_finance();
?>
<form method="get" class="filter-bar"><?= filter_chips('account', bank_account_codes(), $code) ?></form>
<form method="post" id="recForm"><?= csrf_field() ?><div class="layout-2-1"><div class="card flush"><div class="card-head"><div><h3>Unreconciled items — <?= e(bank_account_codes()[$code]) ?></h3><div class="sub">Previously reconciled balance: <?= format_money($prev) ?></div></div><label class="check"><input type="checkbox" id="chkAll"> Select all</label></div>
  <div class="table-wrap"><table class="data-table"><thead><tr><th style="width:36px"></th><th>Date</th><th>Entry</th><th>Description</th><th class="num">Deposit</th><th class="num">Withdrawal</th></tr></thead><tbody><?php foreach ($items as $i): ?><tr><td><input type="checkbox" class="rc" name="clear[]" value="<?= (int) $i['id'] ?>" data-net="<?= e((string) ($i['debit'] - $i['credit'])) ?>"></td><td><?= e(fmt_date($i['entry_date'])) ?></td><td class="mono"><?= e($i['je_no']) ?></td><td><?= e($i['description']) ?></td><td class="num"><?= $i['debit'] > 0 ? number_format($i['debit'], 2) : '' ?></td><td class="num"><?= $i['credit'] > 0 ? number_format($i['credit'], 2) : '' ?></td></tr><?php endforeach; ?></tbody></table>
  <?php if (!$items) echo empty_state('check-check', 'Everything is reconciled'); ?></div></div>
<div class="grid-gap"><div class="card"><h3 class="mb-3">Statement</h3><?= fld('Statement date', 'statement_date', $today, 'date', 'max="' . $today . '"') ?><?= fld('Statement closing balance', 'statement_balance', '', 'number', 'step="0.01" required id="stBal"') ?>
  <dl class="desc-list mb-3"><dt>Reconciled so far</dt><dd><?= number_format($prev, 2) ?></dd><dt>Ticked items</dt><dd id="selNet">0.00</dd><dt>Cleared balance</dt><dd id="clrBal"><?= number_format($prev, 2) ?></dd><dt class="strong">Difference</dt><dd class="strong" id="difBal">—</dd></dl>
  <?php if (can('expenses.manage')): ?><button class="btn btn-primary btn-block" <?= $items ? '' : 'disabled' ?>>Complete reconciliation</button><?php endif; ?></div>
  <div class="card"><h3 class="mb-3">Past reconciliations</h3><?php foreach ($hist as $h): ?><div class="flex-between" style="padding:5px 0"><span><?= e(fmt_date($h['statement_date'])) ?></span><span class="strong"><?= number_format($h['statement_balance'], 2) ?></span></div><?php endforeach; if (!$hist) echo '<div class="text-muted text-sm">None yet.</div>'; ?></div></div></div></form>
<script>(function(){var prev=<?= json_encode($prev) ?>;function u(){var s=0;document.querySelectorAll('.rc:checked').forEach(function(c){s+=parseFloat(c.dataset.net)||0;});document.getElementById('selNet').textContent=s.toFixed(2);var cl=prev+s;document.getElementById('clrBal').textContent=cl.toFixed(2);var st=parseFloat(document.getElementById('stBal').value);var d=document.getElementById('difBal');if(isNaN(st)){d.textContent='—';return;}var df=st-cl;d.textContent=df.toFixed(2);d.className='strong '+(Math.abs(df)<0.01?'text-success':'text-error');}
document.querySelectorAll('.rc').forEach(function(c){c.addEventListener('change',u);});document.getElementById('stBal').addEventListener('input',u);document.getElementById('chkAll').addEventListener('change',function(){var v=this.checked;document.querySelectorAll('.rc').forEach(function(c){c.checked=v;});u();});})();</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
