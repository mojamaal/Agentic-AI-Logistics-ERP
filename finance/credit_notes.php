<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('finance.view');
$pdo = db(); $hl = input_int($_GET, 'highlight'); $period = resolve_report_period('this_year');
$st = $pdo->prepare('SELECT n.*, c.name AS customer, i.invoice_no FROM credit_notes n JOIN customers c ON c.id = n.customer_id JOIN invoices i ON i.id = n.invoice_id WHERE n.note_date BETWEEN :f AND :t ORDER BY n.id DESC LIMIT 200'); $st->execute([':f' => $period['from'], ':t' => $period['to']]); $rows = $st->fetchAll();
$pageTitle = 'Credit Notes';
require __DIR__ . '/../includes/header.php';
page_header('Credit notes', 'Credits against issued invoices. Raise one from the invoice page.');
nav_finance_ar(); render_period_filter($period);
?>
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Credit note</th><th>Customer</th><th>Invoice</th><th>Date</th><th>Reason</th><th class="num">Amount</th></tr></thead><tbody><?php foreach ($rows as $n): ?><tr class="<?= $hl === (int) $n['id'] ? 'row-warn' : '' ?>"><td class="mono strong"><?= e($n['cn_no']) ?></td><td><?= e($n['customer']) ?></td><td><a class="link mono" href="<?= e(app_url('/finance/invoice_view.php?id=' . $n['invoice_id'])) ?>"><?= e($n['invoice_no']) ?></a></td><td><?= e(fmt_date($n['note_date'])) ?></td><td class="text-secondary"><?= e($n['reason']) ?></td><td class="num strong"><?= fmt_ccy($n['amount'], $n['currency']) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('undo-2', 'No credit notes in this period'); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
