<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('portal.access');
$pdo = db(); $cid = (int) current_user()['customer_id'];
$st = $pdo->prepare("SELECT i.*, s.job_no FROM invoices i LEFT JOIN shipments s ON s.id = i.shipment_id WHERE i.customer_id = :c AND i.status NOT IN ('draft','void') ORDER BY i.invoice_date DESC, i.id DESC LIMIT 100"); $st->execute([':c' => $cid]); $rows = $st->fetchAll();
$byCcy = []; foreach ($rows as $r) if (in_array($r['status'], ['issued', 'partial'])) $byCcy[$r['currency']] = ($byCcy[$r['currency']] ?? 0) + invoice_outstanding($r);
$pay = $pdo->prepare('SELECT * FROM payments WHERE customer_id = :c ORDER BY pay_date DESC, id DESC LIMIT 10'); $pay->execute([':c' => $cid]); $pay = $pay->fetchAll();
$pageTitle = 'Invoices';
require __DIR__ . '/../includes/portal_header.php';
?>
<h1 class="page-title mb-4">Invoices & balance</h1>
<div class="stat-strip"><div><div class="sl">Outstanding balance</div><div class="sv"><?= $byCcy ? e(implode(' · ', array_map(fn($c, $v) => fmt_ccy($v, $c), array_keys($byCcy), $byCcy))) : 'Nothing due' ?></div></div><div><div class="sl">Invoices</div><div class="sv"><?= count($rows) ?></div></div></div>
<div class="card flush mb-4"><div class="table-wrap"><table class="data-table"><thead><tr><th>Invoice</th><th>Shipment</th><th>Date</th><th>Due</th><th>Status</th><th class="num">Total</th><th class="num">Balance</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $i): ?><tr><td class="mono strong"><?= e($i['invoice_no']) ?></td><td class="mono"><?= e($i['job_no']) ?></td><td><?= e(fmt_date($i['invoice_date'])) ?></td><td><?= in_array($i['status'], ['issued', 'partial']) ? due_badge($i['due_date']) : e(fmt_date($i['due_date'])) ?></td><td><?= invoice_status_badge($i) ?></td><td class="num"><?= fmt_ccy($i['total'], $i['currency']) ?></td><td class="num strong"><?= fmt_ccy(invoice_outstanding($i), $i['currency']) ?></td><td class="actions"><a class="btn btn-secondary btn-sm" href="<?= e(app_url('/finance/invoice_print.php?id=' . $i['id'])) ?>"><?= icon('download', 13) ?> View</a></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('receipt', 'No invoices yet'); ?></div></div>
<div class="card flush"><div class="card-head"><h3>Payments received</h3></div><div class="table-wrap"><table class="data-table"><tbody><?php foreach ($pay as $p): ?><tr><td class="mono"><?= e($p['receipt_no']) ?></td><td><?= e(fmt_date($p['pay_date'])) ?></td><td><?= e(method_label($p['method'])) ?></td><td class="num"><?= fmt_ccy($p['amount'], $p['currency']) ?></td></tr><?php endforeach; ?></tbody></table><?php if (!$pay) echo '<div class="empty-state"><div class="hint">No payments recorded.</div></div>'; ?></div></div>
</main></body></html>
