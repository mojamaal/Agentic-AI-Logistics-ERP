<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('shipments.view');
$pdo = db(); $today = app_today(); $filter = input($_GET, 'filter'); $mode = input($_GET, 'mode');
$p = []; $sc = shipment_scope($p, 's'); $where = "s.status IN ('booked','in_progress','in_transit','arrived')" . $sc;
if ($mode) { $where .= ' AND s.mode = :m'; $p[':m'] = $mode; }
$st = $pdo->prepare("SELECT s.*, c.name AS customer_name, po.name AS o, pd.name AS d, ca.name AS carrier,
    (SELECT m.title FROM shipment_milestones m WHERE m.shipment_id = s.id AND m.status IN ('in_progress','delayed') ORDER BY m.seq LIMIT 1) AS cur_ms,
    (SELECT COUNT(*) FROM shipment_milestones m WHERE m.shipment_id = s.id AND m.status = 'delayed') AS delayed_ms,
    (SELECT m.delay_reason FROM shipment_milestones m WHERE m.shipment_id = s.id AND m.status = 'delayed' ORDER BY m.seq LIMIT 1) AS delay_reason,
    (SELECT COUNT(*) FROM shipment_milestones m WHERE m.shipment_id = s.id AND m.status = 'completed') AS done_ms, (SELECT COUNT(*) FROM shipment_milestones m WHERE m.shipment_id = s.id) AS all_ms
    FROM shipments s JOIN customers c ON c.id = s.customer_id LEFT JOIN ports po ON po.id = s.origin_port_id LEFT JOIN ports pd ON pd.id = s.dest_port_id LEFT JOIN partners ca ON ca.id = s.carrier_id WHERE $where ORDER BY COALESCE(s.eta, s.etd, s.created_at)");
$st->execute($p); $all = $st->fetchAll();
$flag = function (array $s) use ($today) {
    $f = [];
    if (in_array($s['status'], ['booked', 'in_progress']) && $s['etd'] && $s['etd'] < $today && !$s['atd']) $f[] = 'Missed ETD ' . fmt_date($s['etd']);
    if ($s['status'] === 'in_transit' && $s['eta'] && $s['eta'] < $today) $f[] = 'ETA passed ' . fmt_date($s['eta']);
    if ($s['delivery_due'] && $s['delivery_due'] < $today) $f[] = 'Delivery overdue';
    if ($s['delayed_ms']) $f[] = 'Delayed: ' . ($s['delay_reason'] ?: 'milestone');
    return $f;
};
foreach ($all as &$s) $s['flags'] = $flag($s); unset($s);
if ($filter === 'delayed') $all = array_values(array_filter($all, fn($s) => $s['flags']));
$cols = ['booked' => 'Booked', 'in_progress' => 'In progress', 'in_transit' => 'In transit', 'arrived' => 'Arrived — clearance & delivery']; $by = []; foreach ($all as $s) $by[$s['status']][] = $s;
$pageTitle = 'Tracking Board';
require __DIR__ . '/../includes/header.php';
page_header('Tracking board', 'Where is every shipment right now — and which ones are late?');
nav_ops();
?>
<form method="get" class="filter-bar"><select class="form-control" name="mode" onchange="this.form.submit()"><option value="">All modes</option><?= pair_options(modes(), $mode) ?></select><?= filter_chips('filter', ['' => 'All active', 'delayed' => 'Delayed / at risk'], $filter) ?></form>
<div class="board" style="grid-auto-columns:minmax(260px,1fr)">
<?php foreach ($cols as $k => $label): $items = $by[$k] ?? []; ?>
  <div class="board-col"><h4><span><?= e($label) ?></span><span class="badge badge-neutral"><?= count($items) ?></span></h4>
  <?php foreach ($items as $s): $pct = $s['all_ms'] ? round($s['done_ms'] / $s['all_ms'] * 100) : 0; ?>
    <a class="board-card" href="<?= e(app_url('/ops/shipment_view.php?id=' . $s['id'] . '&tab=milestones')) ?>" style="<?= $s['flags'] ? 'border-color:#F0D79A' : '' ?>">
      <div class="bc-t mono"><?= e($s['job_no']) ?> <?= $s['is_dg'] ? '<span class="badge badge-error">DG</span>' : '' ?></div>
      <div class="bc-s"><?= e($s['customer_name']) ?></div><div class="bc-s"><?= icon(mode_icon($s['mode']), 12) ?> <?= e(($s['o'] ?: '?') . ' → ' . ($s['d'] ?: '?')) ?></div>
      <div class="meter mt-2"><span style="width:<?= $pct ?>%"></span></div><div class="bc-s mt-1">Next: <?= e($s['cur_ms'] ?: '—') ?></div>
      <div class="bc-f"><span>ETD <?= e(fmt_date($s['atd'] ?: $s['etd'])) ?></span><span>ETA <?= e(fmt_date($s['ata'] ?: $s['eta'])) ?></span></div>
      <?php foreach ($s['flags'] as $f): ?><div class="text-warning text-sm strong mt-1"><?= icon('alert-triangle', 12) ?> <?= e($f) ?></div><?php endforeach; ?></a>
  <?php endforeach; if (!$items) echo '<div class="text-muted text-sm" style="padding:8px">Nothing here</div>'; ?></div>
<?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
