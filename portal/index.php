<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('portal.access');
$pdo = db(); $cid = (int) current_user()['customer_id'];
if (is_post()) { verify_csrf(); if (input($_POST, 'action') === 'read_all') $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE customer_id = :c')->execute([':c' => $cid]); redirect('/portal/index.php'); }
$act = $pdo->prepare("SELECT s.*, po.name AS o, pd.name AS d, (SELECT m.title FROM shipment_milestones m WHERE m.shipment_id = s.id AND m.customer_visible = 1 AND m.status IN ('pending','in_progress','delayed') ORDER BY m.seq LIMIT 1) AS next_ms FROM shipments s LEFT JOIN ports po ON po.id = s.origin_port_id LEFT JOIN ports pd ON pd.id = s.dest_port_id WHERE s.customer_id = :c AND s.status IN ('booked','in_progress','in_transit','arrived') ORDER BY COALESCE(s.eta, s.etd)"); $act->execute([':c' => $cid]); $act = $act->fetchAll();
$out = customer_exposure($cid);
$ov = $pdo->prepare("SELECT COUNT(*) FROM invoices WHERE customer_id = :c AND status IN ('issued','partial') AND due_date < CURDATE()"); $ov->execute([':c' => $cid]); $ov = (int) $ov->fetchColumn();
$notes = $pdo->prepare('SELECT * FROM notifications WHERE customer_id = :c ORDER BY id DESC LIMIT 10'); $notes->execute([':c' => $cid]); $notes = $notes->fetchAll();
$done = $pdo->prepare("SELECT COUNT(*) FROM shipments WHERE customer_id = :c AND status IN ('delivered','closed')"); $done->execute([':c' => $cid]); $done = (int) $done->fetchColumn();
$pageTitle = 'Home';
require __DIR__ . '/../includes/portal_header.php';
?>
<div class="hero-banner"><h1>Welcome back, <?= e(explode(' ', $pu['full_name'])[0]) ?></h1><p>Track your cargo, download documents, check invoices and request new quotes — all in one place.</p>
  <div class="flex gap-2 mt-4 flex-wrap"><a class="btn btn-primary" style="background:#fff;color:#312E81;border-color:#fff" href="<?= e(app_url('/portal/request.php?type=quote')) ?>"><?= icon('file-plus', 16) ?> Request a quote</a><a class="btn btn-secondary" href="<?= e(app_url('/portal/request.php?type=booking')) ?>"><?= icon('ship', 16) ?> Submit a booking</a></div></div>
<div class="kpi-grid"><?= kpi('Active shipments', (string) count($act), 'ship', 'blue', 'In progress or in transit', '/portal/shipments.php') ?><?= kpi('Delivered', (string) $done, 'check-circle-2', 'green', 'Completed shipments', '/portal/shipments.php?status=done') ?><?= kpi('Outstanding balance', format_money($out), 'receipt', $ov ? 'red' : 'amber', $ov ? $ov . ' invoice(s) overdue' : 'Nothing overdue', '/portal/invoices.php') ?></div>
<div class="layout-2-1"><div class="card flush"><div class="card-head"><h3>Your active shipments</h3></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Shipment</th><th>Route</th><th>Status</th><th>Next step</th><th>ETA</th></tr></thead><tbody>
<?php foreach ($act as $s): ?><tr><td><a class="link strong mono" href="<?= e(app_url('/portal/shipment.php?id=' . $s['id'])) ?>"><?= e($s['job_no']) ?></a><div class="cell-sub"><?= icon(mode_icon($s['mode']), 12) ?> <?= e(mb_strimwidth((string) $s['cargo_desc'], 0, 30, '…')) ?></div></td><td><?= route_html($s['o'], $s['d']) ?></td><td><?= status_badge($s['status']) ?></td><td class="text-secondary"><?= e($s['next_ms'] ?: '—') ?></td><td class="nowrap"><?= e(fmt_date($s['eta'])) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$act) echo empty_state('ship', 'No active shipments', 'Request a quote to get started.'); ?></div></div>
<div class="card" id="notes"><div class="card-head"><h3>Notifications</h3><?= $notes ? post_btn('read_all', [], 'Mark all read', 'btn btn-ghost btn-sm') : '' ?></div>
<?php foreach ($notes as $n): ?><a class="notif-item" style="padding-left:0;padding-right:0;<?= $n['is_read'] ? 'opacity:.6' : '' ?>" href="<?= e(app_url($n['link'] ?: '/portal/index.php')) ?>"><span class="icon-tile sm <?= ['success' => 'green', 'warning' => 'amber', 'danger' => 'red', 'info' => 'blue'][$n['severity']] ?>"><?= icon('bell', 14) ?></span><div><div class="nt"><?= e($n['title']) ?></div><div class="ns"><?= e($n['body']) ?> · <?= e(fmt_datetime($n['created_at'])) ?></div></div></a><?php endforeach; if (!$notes) echo '<div class="text-muted text-sm">No notifications yet.</div>'; ?></div></div>
</main></body></html>
