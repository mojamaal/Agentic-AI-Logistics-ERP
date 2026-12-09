<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('finance.view');
$pdo = db(); $period = resolve_report_period('this_month'); $q = input($_GET, 'q'); $page = max(1, input_int($_GET, 'page', 1)); $per = 50;
if (is_post() && can('expenses.manage')) {
    verify_csrf();
    try {
        $lines = []; foreach ($_POST['acct'] ?? [] as $i => $a) { $d = (float) ($_POST['dr'][$i] ?? 0); $c = (float) ($_POST['cr'][$i] ?? 0); if ($a !== '' && ($d > 0 || $c > 0)) $lines[] = [$a, $d, $c, $_POST['memo'][$i] ?? null]; }
        if (count($lines) < 2) throw new RuntimeException('A manual journal needs at least two lines.'); $desc = input($_POST, 'description'); if ($desc === '') throw new RuntimeException('Enter a description.');
        $pdo->beginTransaction(); $id = post_journal($pdo, input_date($_POST, 'entry_date', app_today()), $desc, 'journal', null, null, $lines); $pdo->commit(); log_activity('journal_manual', 'Manual journal: ' . $desc, 'journal', $id); flash('success', 'Journal posted.');
    } catch (RuntimeException $e) { if ($pdo->inTransaction()) $pdo->rollBack(); flash('error', $e->getMessage()); }
    redirect('/finance/journal.php');
}
$where = 'je.entry_date BETWEEN :f AND :t'; $p = [':f' => $period['from'], ':t' => $period['to']]; if ($q !== '') { $where .= ' AND (je.description LIKE :q OR je.je_no LIKE :q2 OR je.ref_no LIKE :q3)'; $p[':q'] = $p[':q2'] = $p[':q3'] = "%$q%"; }
$cnt = $pdo->prepare("SELECT COUNT(*) FROM journal_entries je WHERE $where"); $cnt->execute($p); $total = (int) $cnt->fetchColumn();
$st = $pdo->prepare("SELECT je.*, (SELECT SUM(debit) FROM journal_lines WHERE entry_id = je.id) AS amt FROM journal_entries je WHERE $where ORDER BY je.entry_date DESC, je.id DESC LIMIT $per OFFSET " . (($page - 1) * $per)); $st->execute($p); $rows = $st->fetchAll();
$accts = rows_to_pairs($pdo->query("SELECT code AS id, CONCAT(code, ' · ', name) AS name FROM accounts WHERE is_active = 1 ORDER BY code")->fetchAll());
$pageTitle = 'Journal Entries';
require __DIR__ . '/../includes/header.php';
page_header('Journal entries', 'Every posting in the ledger — automatic from invoices, bills and payments, or manual adjustments.', can('expenses.manage') ? modal_btn('jvModal', 'Manual journal', 'plus', 'btn btn-primary') : '');
nav_finance(); render_period_filter($period, ['q' => $q]);
?>
<div class="card flush"><div style="padding:16px 16px 0;"><form method="get" class="filter-bar"><input type="hidden" name="from" value="<?= e($period['from']) ?>"><input type="hidden" name="to" value="<?= e($period['to']) ?>"><div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Description, JV no. or reference"></div></form></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Entry</th><th>Date</th><th>Description</th><th>Source</th><th class="num">Amount</th></tr></thead><tbody><?php foreach ($rows as $r): $l = journal_ref_link($r['ref_type'], $r['ref_id']); ?><tr><td><a class="link mono strong" href="<?= e(app_url('/finance/journal_view.php?id=' . $r['id'])) ?>"><?= e($r['je_no']) ?></a></td><td><?= e(fmt_date($r['entry_date'])) ?></td><td><?= e($r['description']) ?></td><td><?= $l ? '<a class="link" href="' . e(app_url($l)) . '">' . e($r['ref_no'] ?: $r['ref_type']) . '</a>' : '<span class="tag">' . e($r['ref_type'] ?: 'manual') . '</span>' ?></td><td class="num"><?= number_format($r['amt'], 2) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('notebook-pen', 'No entries'); ?></div><?php render_pagination($page, $per, $total); ?></div>
<?php if (can('expenses.manage')): modal_start('jvModal', 'Manual journal', 'lg'); ?><form method="post"><?= csrf_field() ?><div class="form-row"><?= fld('Date', 'entry_date', app_today(), 'date') ?><?= fld('Description', 'description', '', 'text', 'required maxlength="200"') ?></div>
<table class="data-table line-editor"><thead><tr><th>Account</th><th>Debit</th><th>Credit</th><th>Memo</th></tr></thead><tbody><?php for ($i = 0; $i < 4; $i++): ?><tr><td><select class="form-control" name="acct[]"><option value="">—</option><?= pair_options($accts) ?></select></td><td><input class="form-control num-input" type="number" step="0.01" min="0" name="dr[]"></td><td><input class="form-control num-input" type="number" step="0.01" min="0" name="cr[]"></td><td><input class="form-control" name="memo[]"></td></tr><?php endfor; ?></tbody></table>
<div class="callout mt-3">Debits must equal credits. Manual journals are audited.</div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary">Post journal</button></div></form><?php modal_end(); endif; require __DIR__ . '/../includes/footer.php'; ?>
