<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('portal.access');
$pdo = db(); $cid = (int) current_user()['customer_id']; $status = input($_GET, 'status'); $q = input($_GET, 'q');
$where = 's.customer_id = :c'; $p = [':c' => $cid];
if ($status === 'active') $where .= " AND s.status IN ('booked','in_progress','in_transit','arrived')"; elseif ($status === 'done') $where .= " AND s.status IN ('delivered','closed')";
if ($q !== '') { $where .= ' AND (s.job_no LIKE :q OR s.cargo_desc LIKE :q2 OR s.house_doc_no LIKE :q3 OR s.booking_ref LIKE :q4)'; $p[':q'] = $p[':q2'] = $p[':q3'] = $p[':q4'] = "%$q%"; }
$st = $pdo->prepare("SELECT s.*, po.name AS o, pd.name AS d FROM shipments s LEFT JOIN ports po ON po.id = s.origin_port_id LEFT JOIN ports pd ON pd.id = s.dest_port_id WHERE $where AND s.status <> 'cancelled' ORDER BY s.id DESC LIMIT 100"); $st->execute($p); $rows = $st->fetchAll();
$pageTitle = 'My shipments';
require __DIR__ . '/../includes/portal_header.php';
?>
<h1 class="page-title mb-4">My shipments</h1>
<div class="card flush"><div style="padding:16px 16px 0;"><form method="get" class="filter-bar"><div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Shipment no., cargo, B/L or booking ref"></div><?= filter_chips('status', ['' => 'All', 'active' => 'Active', 'done' => 'Delivered'], $status) ?></form></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Shipment</th><th>Route</th><th>Cargo</th><th>B/L · AWB</th><th>ETD</th><th>ETA</th><th>Status</th></tr></thead><tbody>
<?php foreach ($rows as $s): ?><tr><td><a class="link strong mono" href="<?= e(app_url('/portal/shipment.php?id=' . $s['id'])) ?>"><?= e($s['job_no']) ?></a><div class="cell-sub"><?= icon(mode_icon($s['mode']), 12) ?> <?= e(ucfirst($s['direction'])) ?> · <?= e($s['shipment_type']) ?></div></td><td><?= route_html($s['o'], $s['d']) ?></td><td class="text-secondary"><?= e(mb_strimwidth((string) $s['cargo_desc'], 0, 32, '…')) ?><div class="cell-sub"><?= (int) $s['packages'] ?> pkgs · <?= e(fmt_kg($s['gross_kg'])) ?></div></td><td class="mono"><?= e($s['house_doc_no'] ?: '—') ?></td><td><?= e(fmt_date($s['atd'] ?: $s['etd'])) ?></td><td><?= e(fmt_date($s['ata'] ?: $s['eta'])) ?></td><td><?= status_badge($s['status']) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('ship', 'No shipments found'); ?></div></div></main></body></html>
