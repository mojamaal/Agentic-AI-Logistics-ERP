<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('claims.view');
$pdo = db(); $status = input($_GET, 'status'); $today = app_today(); $where = '1=1'; $p = [];
if ($status === 'expiring') { $where .= " AND i.status = 'active' AND i.coverage_to BETWEEN :t AND DATE_ADD(:t2, INTERVAL 14 DAY)"; $p[':t'] = $p[':t2'] = $today; } elseif ($status !== '') { $where .= ' AND i.status = :s'; $p[':s'] = $status; }
$st = $pdo->prepare("SELECT i.*, s.job_no, c.name AS customer, pa.name AS insurer FROM cargo_insurance i JOIN shipments s ON s.id = i.shipment_id JOIN customers c ON c.id = s.customer_id LEFT JOIN partners pa ON pa.id = i.insurer_id WHERE $where ORDER BY i.id DESC LIMIT 150"); $st->execute($p); $rows = $st->fetchAll();
$prem = $pdo->query("SELECT COALESCE(SUM(premium * IF(currency = '" . base_currency() . "', 1, COALESCE((SELECT rate_to_base FROM currencies x WHERE x.code = cargo_insurance.currency),1))),0) FROM cargo_insurance WHERE status IN ('active','claimed')")->fetchColumn();
$pageTitle = 'Cargo Insurance';
require __DIR__ . '/../includes/header.php';
page_header('Cargo insurance', 'Policies, insured values, premiums and coverage periods across all shipments. Add a policy from the shipment’s Insurance tab.');
nav_claims();
?>
<div class="stat-strip"><div><div class="sl">Policies</div><div class="sv"><?= count($rows) ?></div></div><div><div class="sl">Premium (active)</div><div class="sv"><?= format_money_short($prem) ?></div></div></div>
<div class="card flush"><div style="padding:16px 16px 0;"><div class="filter-bar"><?= filter_chips('status', ['' => 'All', 'active' => 'Active', 'expiring' => 'Expiring (14d)', 'claimed' => 'Claimed', 'expired' => 'Expired'], $status) ?></div></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Policy</th><th>Job / customer</th><th>Insurer</th><th class="num">Insured value</th><th class="num">Premium</th><th>Coverage</th><th>Status</th></tr></thead><tbody><?php foreach ($rows as $i): ?><tr><td class="mono strong"><?= e($i['policy_no']) ?><div class="cell-sub"><?= e($i['coverage_type']) ?></div></td><td><?= shipment_link(['id' => $i['shipment_id'], 'job_no' => $i['job_no']]) ?><div class="cell-sub"><?= e($i['customer']) ?></div></td><td><?= e($i['insurer'] ?: '—') ?></td><td class="num"><?= fmt_ccy($i['insured_value'], $i['currency']) ?></td><td class="num"><?= fmt_ccy($i['premium'], $i['currency']) ?></td><td class="nowrap"><?= e(fmt_date($i['coverage_from'])) ?> – <?= e(fmt_date($i['coverage_to'])) ?></td><td><?= status_badge($i['status']) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('umbrella', 'No insurance policies'); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
