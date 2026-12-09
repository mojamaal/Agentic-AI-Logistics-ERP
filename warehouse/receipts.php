<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('warehouse.view');
$pdo = db(); $q = input($_GET, 'q'); $status = input($_GET, 'status'); $wh = input_int($_GET, 'wh'); $page = max(1, input_int($_GET, 'page', 1)); $per = 40;
$where = '1=1'; $p = [];
if ($q !== '') { $where .= ' AND (r.grn_no LIKE :q OR c.name LIKE :q2 OR s.job_no LIKE :q3 OR r.description LIKE :q4)'; $p[':q'] = $p[':q2'] = $p[':q3'] = $p[':q4'] = "%$q%"; }
if ($status !== '') { $where .= ' AND r.status = :s'; $p[':s'] = $status; } if ($wh) { $where .= ' AND r.warehouse_id = :w'; $p[':w'] = $wh; }
$cnt = $pdo->prepare("SELECT COUNT(*) FROM cargo_receipts r JOIN customers c ON c.id = r.customer_id LEFT JOIN shipments s ON s.id = r.shipment_id WHERE $where"); $cnt->execute($p); $total = (int) $cnt->fetchColumn();
$st = $pdo->prepare("SELECT r.*, c.name AS customer, s.job_no, w.name AS wh, l.code AS loc FROM cargo_receipts r JOIN customers c ON c.id = r.customer_id JOIN warehouses w ON w.id = r.warehouse_id LEFT JOIN warehouse_locations l ON l.id = r.location_id LEFT JOIN shipments s ON s.id = r.shipment_id WHERE $where ORDER BY r.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($p); $rows = $st->fetchAll();
$pageTitle = 'Cargo Receipts';
require __DIR__ . '/../includes/header.php';
page_header('Cargo receipts', 'Goods received into warehouses and CFS — every lot is customer-owned cargo tied to a customer and (usually) a job.', can('warehouse.manage') ? btn_link('/warehouse/receive.php', 'Receive cargo', 'package-plus', 'btn btn-primary') : '');
nav_warehouse();
?>
<div class="card flush"><div style="padding:16px 16px 0;"><form method="get" class="filter-bar"><div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="GRN, customer, job or description"></div>
  <select class="form-control" name="wh" onchange="this.form.submit()"><option value="">All warehouses</option><?= pair_options(rows_to_pairs($pdo->query('SELECT id, name FROM warehouses ORDER BY name')->fetchAll()), $wh) ?></select>
  <?= filter_chips('status', ['' => 'All', 'in_storage' => 'In storage', 'partial' => 'Part dispatched', 'loaded' => 'Loaded', 'dispatched' => 'Dispatched'], $status) ?></form></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Receipt</th><th>Customer / job</th><th>Location</th><th class="num">On hand</th><th class="num">CBM</th><th>Condition</th><th>Received</th><th>Status</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><a class="strong link mono" href="<?= e(app_url('/warehouse/cargo_view.php?id=' . $r['id'])) ?>"><?= e($r['grn_no']) ?></a><div class="cell-sub"><?= e(mb_strimwidth((string) $r['description'], 0, 30, '…')) ?></div></td><td><?= e($r['customer']) ?><div class="cell-sub"><?= $r['job_no'] ? e($r['job_no']) : 'No job linked' ?></div></td><td><?= e($r['wh']) ?><div class="cell-sub"><?= e($r['loc']) ?></div></td><td class="num"><?= (int) $r['packages_on_hand'] ?> / <?= (int) $r['packages'] ?></td><td class="num"><?= number_format($r['volume_cbm'], 2) ?></td><td><?= status_badge($r['condition_status']) ?></td><td class="nowrap"><?= e(fmt_datetime($r['received_at'])) ?></td><td><?= status_badge($r['status']) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('package-plus', 'No cargo receipts'); ?></div><?php render_pagination($page, $per, $total); ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
