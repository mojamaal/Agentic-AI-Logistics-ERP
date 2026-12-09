<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('transport.view');
$pdo = db(); $today = app_today(); $status = input($_GET, 'status'); $q = input($_GET, 'q'); $veh = input_int($_GET, 'vehicle'); $page = max(1, input_int($_GET, 'page', 1)); $per = 40;
$p = []; $where = '1=1' . branch_scope('t.branch_id', $p);
if ($status !== '') { $where .= ' AND t.status = :s'; $p[':s'] = $status; } if ($veh) { $where .= ' AND t.vehicle_id = :v'; $p[':v'] = $veh; }
if ($q !== '') { $where .= ' AND (t.trip_no LIKE :q OR s.job_no LIKE :q2 OR t.pickup_address LIKE :q3 OR t.delivery_address LIKE :q4)'; $p[':q'] = $p[':q2'] = $p[':q3'] = $p[':q4'] = "%$q%"; }
$cnt = $pdo->prepare("SELECT COUNT(*) FROM transport_jobs t LEFT JOIN shipments s ON s.id = t.shipment_id WHERE $where"); $cnt->execute($p); $total = (int) $cnt->fetchColumn();
$st = $pdo->prepare("SELECT t.*, s.job_no, v.reg_no, d.name AS driver, pa.name AS haulier FROM transport_jobs t LEFT JOIN shipments s ON s.id = t.shipment_id LEFT JOIN vehicles v ON v.id = t.vehicle_id LEFT JOIN drivers d ON d.id = t.driver_id LEFT JOIN partners pa ON pa.id = t.partner_id WHERE $where ORDER BY t.status IN ('planned','assigned','in_transit') DESC, t.scheduled_at DESC LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($p); $rows = $st->fetchAll();
$counts = array_column($pdo->query('SELECT status, COUNT(*) n FROM transport_jobs GROUP BY status')->fetchAll(), 'n', 'status');
$avail = (int) $pdo->query("SELECT COUNT(*) FROM vehicles WHERE status = 'available'")->fetchColumn(); $busy = (int) $pdo->query("SELECT COUNT(*) FROM vehicles WHERE status = 'on_trip'")->fetchColumn();
$pageTitle = 'Transport Trips';
require __DIR__ . '/../includes/header.php';
page_header('Transport trips', 'Collections, port haulage and deliveries — each linked to a shipment job.', can('transport.manage') ? btn_link('/transport/trip_form.php', 'New trip', 'plus', 'btn btn-primary') : '');
nav_transport();
?>
<div class="stat-strip"><div><div class="sl">Planned / assigned</div><div class="sv"><?= (int) (($counts['planned'] ?? 0) + ($counts['assigned'] ?? 0)) ?></div></div><div><div class="sl">In transit</div><div class="sv"><?= (int) ($counts['in_transit'] ?? 0) ?></div></div><div><div class="sl">Delivered</div><div class="sv text-success"><?= (int) ($counts['delivered'] ?? 0) ?></div></div><div><div class="sl">Vehicles available / on trip</div><div class="sv"><?= $avail ?> / <?= $busy ?></div></div></div>
<div class="card flush"><div style="padding:16px 16px 0;"><form method="get" class="filter-bar"><div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Trip, job or address"></div>
  <select class="form-control" name="vehicle" onchange="this.form.submit()"><option value="">All vehicles</option><?= pair_options(rows_to_pairs($pdo->query('SELECT id, reg_no AS name FROM vehicles ORDER BY reg_no')->fetchAll()), $veh) ?></select>
  <?= filter_chips('status', ['' => 'All', 'planned' => 'Planned', 'assigned' => 'Assigned', 'in_transit' => 'In transit', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'], $status, $counts) ?></form></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Trip</th><th>Job</th><th>Vehicle / driver</th><th>From → To</th><th>Scheduled</th><th>Status</th><th class="num">Cost</th></tr></thead><tbody>
<?php foreach ($rows as $t): $late = in_array($t['status'], ['planned', 'assigned']) && $t['scheduled_at'] && substr($t['scheduled_at'], 0, 10) < $today; ?><tr class="<?= $late ? 'row-warn' : '' ?>"><td><a class="strong link mono" href="<?= e(app_url('/transport/trip_view.php?id=' . $t['id'])) ?>"><?= e($t['trip_no']) ?></a><div class="cell-sub"><?= e(ucfirst(str_replace('_', ' ', $t['trip_type']))) ?></div></td><td><?= $t['job_no'] ? shipment_link(['id' => $t['shipment_id'], 'job_no' => $t['job_no']]) : '—' ?></td><td><?= e($t['reg_no'] ?: ($t['haulier'] ? $t['haulier'] . ' (3rd party)' : 'Unassigned')) ?><div class="cell-sub"><?= e($t['driver']) ?></div></td>
  <td class="text-secondary"><?= e(mb_strimwidth((string) $t['pickup_address'], 0, 28, '…')) ?><br>→ <?= e(mb_strimwidth((string) $t['delivery_address'], 0, 28, '…')) ?></td><td class="nowrap"><?= e(fmt_datetime($t['scheduled_at'])) ?><?= $late ? '<div class="text-warning text-sm strong">overdue</div>' : '' ?></td><td><?= status_badge($t['status']) ?></td><td class="num"><?= $t['cost_amount'] > 0 ? fmt_ccy($t['cost_amount'], $t['cost_currency']) : '—' ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('truck', 'No trips found'); ?></div><?php render_pagination($page, $per, $total); ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
