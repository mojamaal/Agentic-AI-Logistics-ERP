<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('finance.view');
$pdo = db(); $q = input($_GET, 'q'); $period = resolve_report_period('this_year'); $hl = input_int($_GET, 'highlight');
$p = [':f' => $period['from'], ':t' => $period['to']]; $where = 'p.pay_date BETWEEN :f AND :t';
if ($q !== '') { $where .= ' AND (p.receipt_no LIKE :q OR c.name LIKE :q2 OR p.reference LIKE :q3)'; $p[':q'] = $p[':q2'] = $p[':q3'] = "%$q%"; }
$st = $pdo->prepare("SELECT p.*, c.name AS customer, (SELECT GROUP_CONCAT(i.invoice_no SEPARATOR ', ') FROM payment_allocations a JOIN invoices i ON i.id = a.invoice_id WHERE a.payment_id = p.id) AS invs FROM payments p JOIN customers c ON c.id = p.customer_id WHERE $where ORDER BY p.pay_date DESC, p.id DESC LIMIT 200"); $st->execute($p); $rows = $st->fetchAll();
$tot = array_sum(array_map(fn($r) => $r['amount'] * $r['exchange_rate'], $rows));
$pageTitle = 'Receipts';
require __DIR__ . '/../includes/header.php';
page_header('Receipts', 'Money received from customers, allocated to invoices. Unallocated amounts are held as customer advances.', can('payments.receive') ? btn_link('/finance/payment_form.php', 'Record receipt', 'plus', 'btn btn-primary') : '');
nav_finance_ar(); render_period_filter($period, ['q' => $q]);
?>
<div class="stat-strip"><div><div class="sl">Received (<?= e($period['label']) ?>)</div><div class="sv"><?= format_money_short($tot) ?></div></div><div><div class="sl">Receipts</div><div class="sv"><?= count($rows) ?></div></div></div>
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Receipt</th><th>Customer</th><th>Date</th><th>Method</th><th>Applied to</th><th class="num">Amount</th><th class="num">Unallocated</th></tr></thead><tbody>
<?php foreach ($rows as $r): $free = $r['amount'] - $r['allocated']; ?><tr class="<?= $hl === (int) $r['id'] ? 'row-warn' : '' ?>"><td class="mono strong"><?= e($r['receipt_no']) ?><div class="cell-sub"><?= e($r['reference']) ?></div></td><td><?= e($r['customer']) ?></td><td><?= e(fmt_date($r['pay_date'])) ?></td><td><?= e(method_label($r['method'])) ?></td><td class="text-secondary"><?= e($r['invs'] ?: '—') ?></td><td class="num strong"><?= fmt_ccy($r['amount'], $r['currency']) ?><?= $r['currency'] !== base_currency() ? '<div class="cell-sub">@ ' . rtrim(rtrim(number_format($r['exchange_rate'], 4), '0'), '.') . '</div>' : '' ?></td><td class="num"><?= $free > 0.004 ? '<span class="text-warning strong">' . fmt_ccy($free, $r['currency']) . '</span>' : '—' ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('hand-coins', 'No receipts in this period'); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
