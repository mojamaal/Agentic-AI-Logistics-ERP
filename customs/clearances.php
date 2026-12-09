<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('customs.view');
$pdo = db(); $today = app_today(); $filter = input($_GET, 'filter'); $status = input($_GET, 'status'); $type = input($_GET, 'type'); $q = input($_GET, 'q');
$p = []; $where = '1=1' . shipment_scope($p, 's');
if ($filter === 'pending') $where .= " AND c.status NOT IN ('released','cargo_released','cancelled')";
if ($status !== '') { $where .= ' AND c.status = :st'; $p[':st'] = $status; } if ($type) { $where .= ' AND c.clr_type = :t'; $p[':t'] = $type; }
if ($q !== '') { $where .= ' AND (c.clr_no LIKE :q OR s.job_no LIKE :q2 OR c.declaration_no LIKE :q3 OR cu.name LIKE :q4)'; $p[':q'] = $p[':q2'] = $p[':q3'] = $p[':q4'] = "%$q%"; }
$st = $pdo->prepare("SELECT c.*, s.job_no, s.id AS sid, s.eta, s.ata, s.etd, cu.name AS customer, pa.name AS broker, u.full_name AS assignee, (SELECT COUNT(*) FROM customs_checklist k WHERE k.clearance_id = c.id AND k.item_status = 'missing') AS missing
    FROM customs_clearances c JOIN shipments s ON s.id = c.shipment_id JOIN customers cu ON cu.id = s.customer_id LEFT JOIN partners pa ON pa.id = c.broker_id LEFT JOIN users u ON u.id = c.assigned_to WHERE $where ORDER BY c.status IN ('released','cargo_released','cancelled'), COALESCE(s.ata, s.eta, s.etd) LIMIT 200");
$st->execute($p); $rows = $st->fetchAll();
$cp = []; $cs = shipment_scope($cp, 's'); $cst = $pdo->prepare("SELECT c.status, COUNT(*) n FROM customs_clearances c JOIN shipments s ON s.id = c.shipment_id WHERE 1=1 $cs GROUP BY c.status"); $cst->execute($cp); $counts = array_column($cst->fetchAll(), 'n', 'status');
$waiting = $pdo->prepare("SELECT s.id, s.job_no, s.ata, cu.name FROM shipments s JOIN customers cu ON cu.id = s.customer_id WHERE s.direction = 'import' AND s.status = 'arrived' AND NOT EXISTS (SELECT 1 FROM customs_clearances c WHERE c.shipment_id = s.id AND c.status <> 'cancelled') $cs ORDER BY s.ata"); $waiting->execute($cp); $waiting = $waiting->fetchAll();
$pageTitle = 'Customs Clearance';
require __DIR__ . '/../includes/header.php';
page_header('Customs clearance', 'Import and export clearance records — documents, declaration, duty and release. Filing with Sri Lanka Customs is completed by your team or broker; the ERP tracks every step.');
nav_docs();
if ($waiting): ?><div class="callout warn mb-4"><strong><?= count($waiting) ?> arrived import job(s) have no clearance record yet:</strong> <?php foreach ($waiting as $w): ?><a class="link mono" href="<?= e(app_url('/ops/shipment_view.php?id=' . $w['id'] . '&tab=customs')) ?>"><?= e($w['job_no']) ?></a> <?php endforeach; ?></div><?php endif; ?>
<div class="card flush"><div style="padding:16px 16px 0;"><form method="get" class="filter-bar"><div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Clearance, job, declaration no. or customer"></div>
  <select class="form-control" name="type" onchange="this.form.submit()"><option value="">Import &amp; export</option><?= pair_options(directions(), $type) ?></select>
  <?= filter_chips('filter', ['' => 'All', 'pending' => 'Pending'], $filter) ?></form></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Clearance</th><th>Job / customer</th><th>Type</th><th>Status</th><th>Documents</th><th>Declaration</th><th class="num">Duty & taxes</th><th>Arrival</th></tr></thead><tbody>
<?php foreach ($rows as $c): $late = !in_array($c['status'], ['released', 'cargo_released', 'cancelled']) && $c['ata'] && $c['ata'] <= date('Y-m-d', strtotime($today . ' -3 days')); ?>
  <tr class="<?= $late ? 'row-warn' : '' ?>"><td><a class="strong link mono" href="<?= e(app_url('/customs/clearance_view.php?id=' . $c['id'])) ?>"><?= e($c['clr_no']) ?></a><div class="cell-sub"><?= e($c['broker'] ?: 'In-house') ?></div></td><td><?= shipment_link(['id' => $c['sid'], 'job_no' => $c['job_no']]) ?><div class="cell-sub"><?= e($c['customer']) ?></div></td><td><?= e(ucfirst($c['clr_type'])) ?></td><td><?= status_badge($c['status']) ?></td>
  <td><?= $c['missing'] ? '<span class="text-error">' . (int) $c['missing'] . ' missing</span>' : '<span class="text-success">Complete</span>' ?></td><td class="mono"><?= e($c['declaration_no'] ?: '—') ?><div class="cell-sub"><?= e(fmt_date($c['declaration_date'])) ?></div></td><td class="num"><?= ($c['duty_amount'] + $c['vat_amount'] + $c['other_taxes']) > 0 ? format_money($c['duty_amount'] + $c['vat_amount'] + $c['other_taxes']) : '—' ?></td><td class="nowrap"><?= $c['ata'] ? e(fmt_date($c['ata'])) : e(fmt_date($c['eta'])) ?><?= $late ? '<div class="text-warning text-sm strong">pending 3+ days</div>' : '' ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('landmark', 'No clearances found'); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
