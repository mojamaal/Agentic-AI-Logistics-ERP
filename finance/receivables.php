<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('finance.view');
$pdo = db(); $today = app_today(); $labels = ageing_labels();
$rows = $pdo->query("SELECT i.*, c.name AS customer, c.credit_limit FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE i.status IN ('issued','partial') ORDER BY c.name, i.due_date")->fetchAll();
$by = []; $tot = array_fill_keys(array_keys($labels), 0.0);
foreach ($rows as $r) { $bal = invoice_outstanding($r) * (float) $r['exchange_rate']; $b = ageing_bucket((int) floor((strtotime($today) - strtotime($r['due_date'])) / 86400)); $by[$r['customer_id']]['name'] = $r['customer']; $by[$r['customer_id']]['limit'] = $r['credit_limit']; $by[$r['customer_id']]['b'][$b] = ($by[$r['customer_id']]['b'][$b] ?? 0) + $bal; $by[$r['customer_id']]['inv'][] = $r; $tot[$b] += $bal; }
uasort($by, fn($a, $b) => array_sum($b['b']) <=> array_sum($a['b']));
$grand = array_sum($tot);
if (input($_GET, 'csv')) { $o = []; foreach ($by as $cid => $c) $o[] = array_merge([$c['name']], array_map(fn($k) => round($c['b'][$k] ?? 0, 2), array_keys($labels)), [round(array_sum($c['b']), 2)]); csv_download('receivables-ageing.csv', array_merge(['Customer'], array_values($labels), ['Total']), $o); }
$pageTitle = 'Receivables Ageing';
require __DIR__ . '/../includes/header.php';
page_header('Receivables ageing', 'What customers owe, by how overdue it is (' . e(base_currency()) . ').', '<a class="btn btn-secondary" href="?csv=1">' . icon('download', 15) . ' Export CSV</a>');
nav_finance_ar();
?>
<div class="card mb-4"><div class="age-bar"><?php foreach (array_keys($labels) as $n => $k): if ($grand > 0 && $tot[$k] > 0): ?><span class="age-<?= $n ?>" style="width:<?= $tot[$k] / $grand * 100 ?>%"></span><?php endif; endforeach; ?></div>
  <div class="age-legend mt-3"><?php foreach (array_keys($labels) as $n => $k): ?><span><i class="age-<?= $n ?>"></i><?= e($labels[$k]) ?>: <strong><?= format_money_short($tot[$k]) ?></strong></span><?php endforeach; ?><span>Total: <strong><?= format_money_short($grand) ?></strong></span></div></div>
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Customer</th><?php foreach ($labels as $l): ?><th class="num"><?= e($l) ?></th><?php endforeach; ?><th class="num">Total</th><th class="num">Credit limit</th></tr></thead><tbody>
<?php foreach ($by as $cid => $c): $t = array_sum($c['b']); ?><tr><td><a class="link strong" href="<?= e(app_url('/crm/customer_view.php?tab=accounts&id=' . $cid)) ?>"><?= e($c['name']) ?></a></td><?php foreach (array_keys($labels) as $k): $v = $c['b'][$k] ?? 0; ?><td class="num <?= $v > 0 && $k !== 'current' ? 'text-error' : '' ?>"><?= $v > 0.004 ? number_format($v, 2) : '—' ?></td><?php endforeach; ?><td class="num strong"><?= number_format($t, 2) ?></td><td class="num <?= $c['limit'] > 0 && $t > $c['limit'] ? 'text-error strong' : 'text-muted' ?>"><?= $c['limit'] > 0 ? number_format($c['limit']) : '—' ?></td></tr><?php endforeach; ?></tbody>
<tfoot><tr><td>Total</td><?php foreach (array_keys($labels) as $k): ?><td class="num"><?= number_format($tot[$k], 2) ?></td><?php endforeach; ?><td class="num"><?= number_format($grand, 2) ?></td><td></td></tr></tfoot></table>
<?php if (!$by) echo empty_state('check-circle-2', 'No outstanding invoices'); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
