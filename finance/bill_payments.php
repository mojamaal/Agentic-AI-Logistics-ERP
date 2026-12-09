<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('finance.view');
$pdo = db(); $period = resolve_report_period('this_year'); $hl = input_int($_GET, 'highlight');
$st = $pdo->prepare("SELECT p.*, pa.name AS partner, (SELECT GROUP_CONCAT(b.bill_no SEPARATOR ', ') FROM supplier_payment_allocations a JOIN supplier_bills b ON b.id = a.bill_id WHERE a.payment_id = p.id) AS bills FROM supplier_payments p JOIN partners pa ON pa.id = p.partner_id WHERE p.pay_date BETWEEN :f AND :t ORDER BY p.pay_date DESC, p.id DESC LIMIT 200"); $st->execute([':f' => $period['from'], ':t' => $period['to']]); $rows = $st->fetchAll();
$tot = array_sum(array_map(fn($r) => $r['amount'] * $r['exchange_rate'], $rows));
$pageTitle = 'Supplier Payments';
require __DIR__ . '/../includes/header.php';
page_header('Supplier payments', 'Payments made to carriers, agents and other suppliers.', can('supplier.pay') ? btn_link('/finance/bill_payment_form.php', 'Pay supplier', 'plus', 'btn btn-primary') : '');
nav_finance_ap(); render_period_filter($period);
?>
<div class="stat-strip"><div><div class="sl">Paid (<?= e($period['label']) ?>)</div><div class="sv"><?= format_money_short($tot) ?></div></div><div><div class="sl">Payments</div><div class="sv"><?= count($rows) ?></div></div></div>
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Payment</th><th>Supplier</th><th>Date</th><th>Method</th><th>Bills settled</th><th class="num">Amount</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr class="<?= $hl === (int) $r['id'] ? 'row-warn' : '' ?>"><td class="mono strong"><?= e($r['pay_no']) ?><div class="cell-sub"><?= e($r['reference']) ?></div></td><td><?= e($r['partner']) ?></td><td><?= e(fmt_date($r['pay_date'])) ?></td><td><?= e(method_label($r['method'])) ?></td><td class="text-secondary"><?= e($r['bills']) ?></td><td class="num strong"><?= fmt_ccy($r['amount'], $r['currency']) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('banknote', 'No payments in this period'); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
