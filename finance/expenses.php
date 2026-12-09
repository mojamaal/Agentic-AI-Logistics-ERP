<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('finance.view');
$pdo = db(); $period = resolve_report_period('this_month'); $hl = input_int($_GET, 'highlight'); $canManage = can('expenses.manage');
if (is_post() && $canManage) {
    verify_csrf();
    try {
        $up = save_upload($_FILES['file'] ?? null, 'expenses/' . date('Ym')); if (is_string($up)) throw new RuntimeException($up);
        $id = expense_record(input_int($_POST, 'category_id'), input_date($_POST, 'expense_date', app_today()), input_float($_POST, 'amount'), input($_POST, 'method', 'cash'), input($_POST, 'payee') ?: null, input($_POST, 'reference') ?: null, input($_POST, 'description') ?: null, input_int($_POST, 'branch_id') ?: null, $up['path'] ?? null);
        flash('success', 'Expense recorded and posted to the ledger.'); redirect('/finance/expenses.php?highlight=' . $id);
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
}
$st = $pdo->prepare('SELECT e.*, c.name AS category, b.name AS branch FROM expenses e JOIN expense_categories c ON c.id = e.category_id LEFT JOIN branches b ON b.id = e.branch_id WHERE e.expense_date BETWEEN :f AND :t ORDER BY e.expense_date DESC, e.id DESC'); $st->execute([':f' => $period['from'], ':t' => $period['to']]); $rows = $st->fetchAll();
$byCat = []; foreach ($rows as $r) $byCat[$r['category']] = ($byCat[$r['category']] ?? 0) + $r['amount']; arsort($byCat); $tot = array_sum($byCat);
$pageTitle = 'Expenses';
require __DIR__ . '/../includes/header.php';
page_header('Expenses', 'Office and overhead spending. Job-related costs go through supplier bills so they hit the job’s cost sheet.', $canManage ? modal_btn('expModal', 'Record expense', 'plus', 'btn btn-primary') : '');
nav_finance(); render_period_filter($period);
?>
<div class="layout-2-1"><div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Expense</th><th>Category</th><th>Date</th><th>Paid via</th><th class="num">Amount</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr class="<?= $hl === (int) $r['id'] ? 'row-warn' : '' ?>"><td><span class="mono strong"><?= e($r['exp_no']) ?></span><div class="cell-sub"><?= e($r['payee']) ?> <?= e($r['description']) ?><?= $r['file_path'] ? ' · <a class="link" href="' . e(file_url('expense', (int) $r['id'])) . '">receipt</a>' : '' ?></div></td><td><?= e($r['category']) ?><div class="cell-sub"><?= e($r['branch']) ?></div></td><td><?= e(fmt_date($r['expense_date'])) ?></td><td><?= e(method_label($r['method'])) ?></td><td class="num strong"><?= format_money($r['amount']) ?></td></tr><?php endforeach; ?></tbody><tfoot><tr><td colspan="4">Total</td><td class="num"><?= format_money($tot) ?></td></tr></tfoot></table>
<?php if (!$rows) echo empty_state('receipt-text', 'No expenses in this period'); ?></div></div>
<div class="card"><h3 class="mb-3">By category</h3><?php foreach ($byCat as $c => $v): ?><div class="hbar-row" style="grid-template-columns:110px 1fr 80px"><span><?= e($c) ?></span><div class="bar"><span style="width:<?= $tot ? round($v / $tot * 100) : 0 ?>%"></span></div><span class="text-right"><?= format_money_short($v) ?></span></div><?php endforeach; if (!$byCat) echo '<div class="text-muted text-sm">Nothing yet.</div>'; ?></div></div>
<?php if ($canManage): modal_start('expModal', 'Record expense'); ?><form method="post" enctype="multipart/form-data"><?= csrf_field() ?><?= sel('Category', 'category_id', rows_to_pairs($pdo->query('SELECT id, name FROM expense_categories ORDER BY name')->fetchAll()), '', 'Choose…', 'required') ?><div class="form-row"><?= fld('Amount (' . base_currency() . ')', 'amount', '', 'number', 'step="0.01" min="0.01" required') ?><?= fld('Date', 'expense_date', app_today(), 'date', 'max="' . app_today() . '"') ?></div><div class="form-row"><?= sel('Paid from', 'method', ['cash' => 'Cash', 'bank_transfer' => 'Bank', 'cheque' => 'Cheque', 'card' => 'Card'], 'cash', null) ?><?= sel('Branch', 'branch_id', branch_pairs(), current_user()['branch_id'] ?? '', '—', '', '', true) ?></div><?= fld('Payee', 'payee', '', 'text', '', '', true) ?><?= fld('Description', 'description', '', 'text', '', '', true) ?><div class="form-group"><label>Receipt <span class="label-opt">(optional)</span></label><input class="form-control" type="file" name="file"></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary">Save</button></div></form><?php modal_end(); endif; require __DIR__ . '/../includes/footer.php'; ?>
