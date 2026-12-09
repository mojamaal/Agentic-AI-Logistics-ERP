<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('shipments.view');
$pdo = db(); $today = app_today();
$q = input($_GET, 'q'); $status = input($_GET, 'status'); $mode = input($_GET, 'mode'); $dir = input($_GET, 'dir'); $cust = input_int($_GET, 'customer'); $owner = input_int($_GET, 'owner');
$filter = input($_GET, 'filter'); $branch = input_int($_GET, 'branch'); $page = max(1, input_int($_GET, 'page', 1)); $per = 40;
$p = []; $where = '1=1' . shipment_scope($p, 's');
if ($q !== '') { $where .= ' AND (s.job_no LIKE :q1 OR c.name LIKE :q2 OR s.booking_ref LIKE :q3 OR s.master_doc_no LIKE :q4 OR s.house_doc_no LIKE :q5 OR s.cargo_desc LIKE :q6 OR s.consignee_name LIKE :q7)'; foreach (range(1, 7) as $i) $p[":q$i"] = "%$q%"; }
if ($status !== '') { $where .= ' AND s.status = :st'; $p[':st'] = $status; }
if ($mode) { $where .= ' AND s.mode = :m'; $p[':m'] = $mode; }
if ($dir) { $where .= ' AND s.direction = :d'; $p[':d'] = $dir; }
if ($cust) { $where .= ' AND s.customer_id = :c'; $p[':c'] = $cust; }
if ($owner) { $where .= ' AND s.owner_id = :o'; $p[':o'] = $owner; }
if ($branch && can('branches.all')) { $where .= ' AND s.branch_id = :b'; $p[':b'] = $branch; }
switch ($filter) {
    case 'active': $where .= " AND s.status IN ('booked','in_progress','in_transit','arrived')"; break;
    case 'missed_etd': $where .= " AND s.status IN ('booked','in_progress') AND s.etd < :t AND s.atd IS NULL"; $p[':t'] = $today; break;
    case 'arrived': $where .= " AND s.status = 'arrived'"; break;
    case 'overdue_delivery': $where .= " AND s.delivery_due < :t AND s.status IN ('arrived','in_transit','in_progress')"; $p[':t'] = $today; break;
    case 'uninvoiced': $where .= " AND s.status IN ('delivered','closed') AND EXISTS (SELECT 1 FROM shipment_charges x WHERE x.shipment_id = s.id AND x.side = 'sell' AND x.status IN ('estimated','approved'))"; break;
}
$cnt = $pdo->prepare("SELECT COUNT(*) FROM shipments s JOIN customers c ON c.id = s.customer_id WHERE $where"); $cnt->execute($p); $total = (int) $cnt->fetchColumn();
$st = $pdo->prepare("SELECT s.*, c.name AS customer_name, po.name AS origin_name, pd.name AS dest_name, ca.name AS carrier_name, u.full_name AS owner_name, pf.rev, pf.cost
    FROM shipments s JOIN customers c ON c.id = s.customer_id LEFT JOIN ports po ON po.id = s.origin_port_id LEFT JOIN ports pd ON pd.id = s.dest_port_id LEFT JOIN partners ca ON ca.id = s.carrier_id LEFT JOIN users u ON u.id = s.owner_id
    LEFT JOIN " . job_profit_sub() . " pf ON pf.shipment_id = s.id WHERE $where ORDER BY s.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($p); $rows = $st->fetchAll();
$cp = []; $cs = shipment_scope($cp, 's');
$cst = $pdo->prepare("SELECT s.status, COUNT(*) n FROM shipments s WHERE 1=1 $cs GROUP BY s.status"); $cst->execute($cp); $counts = array_column($cst->fetchAll(), 'n', 'status');
$pageTitle = 'Shipments';
require __DIR__ . '/../includes/header.php';
page_header('Shipments / jobs', 'Every booking has one job file — operations, documents, customs, transport, charges and invoices all hang off it.', can('shipments.create') ? btn_link('/ops/shipment_form.php', 'New booking', 'plus', 'btn btn-primary') : '');
nav_ops();
?>
<div class="card flush"><div style="padding:16px 16px 0;"><form method="get" class="filter-bar">
  <div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Job no., customer, B/L, AWB, booking ref or cargo"></div>
  <select class="form-control" name="mode" onchange="this.form.submit()"><option value="">All modes</option><?= pair_options(modes(), $mode) ?></select>
  <select class="form-control" name="dir" onchange="this.form.submit()"><option value="">Import &amp; export</option><?= pair_options(directions(), $dir) ?></select>
  <select class="form-control" name="owner" onchange="this.form.submit()"><option value="">All job owners</option><?= pair_options(user_pairs(['operations', 'ops_manager', 'sales', 'sales_manager']), $owner) ?></select>
  <?php if (can('branches.all')): ?><select class="form-control" name="branch" onchange="this.form.submit()"><option value="">All branches</option><?= pair_options(branch_pairs(), $branch) ?></select><?php endif; ?>
  <input type="hidden" name="filter" value="<?= e($filter) ?>">
  <?= filter_chips('status', ['' => 'All', 'booked' => 'Booked', 'in_progress' => 'In progress', 'in_transit' => 'In transit', 'arrived' => 'Arrived', 'delivered' => 'Delivered', 'closed' => 'Closed', 'cancelled' => 'Cancelled'], $status, $counts) ?></form>
  <?php if ($filter): ?><div class="mb-3"><span class="badge badge-info">Filter: <?= e(str_replace('_', ' ', $filter)) ?></span> <a class="link text-sm" href="<?= e(query_with(['filter' => null])) ?>">clear</a></div><?php endif; ?></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Job</th><th>Customer</th><th>Route</th><th>Cargo</th><th>ETD / ETA</th><th>Status</th><th>Owner</th><?php if (can('profit.view')): ?><th class="num">Profit</th><?php endif; ?></tr></thead><tbody>
<?php foreach ($rows as $s): $pr = (float) $s['rev'] - (float) $s['cost']; ?>
  <tr><td><?= shipment_link($s) ?> <?= $s['is_dg'] ? '<span class="badge badge-error" title="Dangerous goods">DG</span>' : '' ?><div class="cell-sub"><?= icon(mode_icon($s['mode']), 12) ?> <?= e(ucfirst($s['direction'])) ?> · <?= e($s['shipment_type']) ?></div></td>
  <td><?= e($s['customer_name']) ?></td><td><?= route_html($s['origin_name'], $s['dest_name']) ?><div class="cell-sub"><?= e($s['carrier_name']) ?></div></td>
  <td class="text-secondary"><?= e(mb_strimwidth((string) $s['cargo_desc'], 0, 30, '…')) ?><div class="cell-sub"><?= (int) $s['packages'] ?> pkgs · <?= $s['mode'] === 'air' ? e(fmt_kg($s['chargeable_kg'])) : e(fmt_cbm($s['volume_cbm'])) ?></div></td>
  <td class="nowrap"><?= $s['atd'] ? '<span class="text-success">' . e(fmt_date($s['atd'])) . '</span>' : due_badge($s['etd'], in_array($s['status'], ['in_transit', 'arrived', 'delivered', 'closed'])) ?><div class="cell-sub">ETA <?= $s['ata'] ? '<span class="text-success">' . e(fmt_date($s['ata'])) . '</span>' : e(fmt_date($s['eta'])) ?></div></td>
  <td><?= status_badge($s['status']) ?></td><td class="text-secondary"><?= e($s['owner_name']) ?></td>
  <?php if (can('profit.view')): ?><td class="num <?= $pr < 0 ? 'text-error' : '' ?>"><?= $s['rev'] > 0 ? format_money_short($pr) . '<div class="cell-sub">' . number_format($pr / $s['rev'] * 100, 0) . '%</div>' : '—' ?></td><?php endif; ?></tr>
<?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('ship', 'No shipments found', 'Convert an accepted quotation or create a booking directly.'); ?></div>
<?php render_pagination($page, $per, $total); ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
