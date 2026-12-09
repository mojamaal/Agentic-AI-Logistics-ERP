<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('rates.view');
$pdo = db(); $today = app_today(); $f = input($_GET, 'filter', 'live');
$where = $f === 'expired' ? 'a.valid_to < :t' : ($f === 'expiring' ? 'a.valid_to BETWEEN :t AND DATE_ADD(:t2, INTERVAL 30 DAY)' : ($f === 'all' ? '1=1 AND :t = :t' : ':t BETWEEN a.valid_from AND a.valid_to'));
$p = [':t' => $today]; if ($f === 'expiring') $p[':t2'] = $today;
$st = $pdo->prepare("SELECT a.*, c.name AS customer, c.id AS cid, po.name AS o, pd.name AS d, cc.name AS ccn FROM customer_agreements a JOIN customers c ON c.id = a.customer_id LEFT JOIN ports po ON po.id = a.origin_port_id LEFT JOIN ports pd ON pd.id = a.dest_port_id LEFT JOIN charge_codes cc ON cc.id = a.charge_code_id WHERE $where ORDER BY c.name, a.valid_to DESC");
$st->execute($p); $rows = $st->fetchAll();
$pageTitle = 'Customer Agreements';
require __DIR__ . '/../includes/header.php';
page_header('Customer pricing agreements', 'Special selling rates agreed with individual customers. They override the standard tariff when you quote them. Add or edit them on the customer’s page.');
nav_pricing();
?>
<div class="card flush"><div style="padding:16px 16px 0;"><div class="filter-bar"><?= filter_chips('filter', ['live' => 'Active now', 'expiring' => 'Expiring in 30 days', 'expired' => 'Expired', 'all' => 'All'], $f) ?></div></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Customer</th><th>Lane</th><th>Equipment</th><th>Applies to</th><th class="num">Agreed rate</th><th>Valid</th></tr></thead><tbody>
<?php foreach ($rows as $a): ?><tr><td><a class="link strong" href="<?= e(app_url('/crm/customer_view.php?tab=agreements&id=' . $a['cid'])) ?>"><?= e($a['customer']) ?></a></td><td><?= icon(mode_icon($a['mode']), 13) ?> <?= route_html($a['o'] ?: 'Any origin', $a['d'] ?: 'Any destination') ?></td><td><?= e($a['equipment'] ?: 'Any') ?></td><td><?= e($a['ccn'] ?: 'Main freight') ?></td><td class="num strong"><?= fmt_ccy($a['sell_rate'], $a['currency']) ?></td><td class="nowrap"><?= e(fmt_date($a['valid_from'])) ?> – <?= e(fmt_date($a['valid_to'])) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('handshake', 'No agreements here'); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
