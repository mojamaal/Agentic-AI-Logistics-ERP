<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('warehouse.view');
$pdo = db(); $id = input_int($_GET, 'id'); $today = app_today(); $canManage = can('warehouse.manage');
$load = function () use ($pdo, $id) { $s = $pdo->prepare('SELECT r.*, c.name AS customer, s.job_no, w.name AS wh, l.code AS loc, u.full_name AS receiver FROM cargo_receipts r JOIN customers c ON c.id = r.customer_id JOIN warehouses w ON w.id = r.warehouse_id LEFT JOIN warehouse_locations l ON l.id = r.location_id LEFT JOIN shipments s ON s.id = r.shipment_id LEFT JOIN users u ON u.id = r.received_by WHERE r.id = :i'); $s->execute([':i' => $id]); return $s->fetch(); };
$r = $load(); if (!$r) { flash('error', 'Receipt not found.'); redirect('/warehouse/receipts.php'); }
/** Storage fee accrued beyond the free period and not yet billed. */
function storage_due(array $r): array
{
    if (!in_array($r['status'], ['in_storage', 'partial']) || (float) $r['storage_rate'] <= 0) return ['days' => 0, 'amount' => 0.0, 'from' => null];
    $from = $r['storage_billed_until'] ?: date('Y-m-d', strtotime($r['received_at'] . ' +' . (int) $r['free_days'] . ' days'));
    $days = max(0, (int) floor((strtotime(app_today()) - strtotime($from)) / 86400));
    $cbm = (float) $r['volume_cbm'] * ((int) $r['packages_on_hand'] / max(1, (int) $r['packages']));
    return ['days' => $days, 'amount' => round2($days * (float) $r['storage_rate'] * $cbm), 'from' => $from, 'cbm' => $cbm];
}
if (is_post() && $canManage) {
    verify_csrf(); $a = input($_POST, 'action');
    try {
        $mv = fn($type, $pk, $note, $from = null, $to = null) => $pdo->prepare('INSERT INTO warehouse_movements (receipt_id, move_type, packages, from_location_id, to_location_id, ref_text, note, user_id) VALUES (:r,:t,:p,:f,:to,:ref,:n,:u)')->execute([':r' => $id, ':t' => $type, ':p' => $pk, ':f' => $from, ':to' => $to, ':ref' => input($_POST, 'ref') ?: null, ':n' => $note, ':u' => current_user()['id']]);
        $pk = input_int($_POST, 'packages');
        if (in_array($a, ['dispatch', 'load', 'damage', 'loss'])) {
            if ($pk <= 0 || $pk > (int) $r['packages_on_hand']) throw new RuntimeException('Enter a package count between 1 and ' . (int) $r['packages_on_hand'] . '.');
            $left = (int) $r['packages_on_hand'] - $pk;
            $newStatus = $left === 0 ? ($a === 'load' ? 'loaded' : ($a === 'dispatch' ? 'dispatched' : 'dispatched')) : 'partial';
            if (in_array($a, ['damage', 'loss'])) { $newStatus = $left === 0 ? 'dispatched' : $r['status']; }
            $pdo->prepare('UPDATE cargo_receipts SET packages_on_hand = :p, status = :s, dispatched_at = IF(:p2 = 0, NOW(), dispatched_at) WHERE id = :i')->execute([':p' => $left, ':s' => $newStatus, ':p2' => $left, ':i' => $id]);
            $mv($a, -$pk, input($_POST, 'note') ?: ucfirst($a), $r['location_id']);
            if ($a === 'load' && $r['shipment_id']) { tracking_add((int) $r['shipment_id'], date('Y-m-d H:i:s'), $r['wh'], $pk . ' packages loaded to container / carrier from ' . $r['grn_no'], 'manual', true); $m = $pdo->prepare("SELECT id FROM shipment_milestones WHERE shipment_id = :s AND code = 'LOADED' AND status <> 'completed'"); $m->execute([':s' => $r['shipment_id']]); if ($mid = $m->fetchColumn()) { try { milestone_complete((int) $mid, $today, 'Loaded from ' . $r['grn_no']); } catch (RuntimeException $e) { flash('warning', $e->getMessage()); } } }
            if (in_array($a, ['damage', 'loss'])) notify(null, 'operations', null, ucfirst($a) . ' recorded on ' . $r['grn_no'], $pk . ' packages — ' . input($_POST, 'note'), '/warehouse/cargo_view.php?id=' . $id, 'danger');
            log_activity('cargo_' . $a, $r['grn_no'] . ' · ' . $pk . ' packages ' . $a, 'shipment', $r['shipment_id'] ?: null); flash('success', ucfirst($a) . ' recorded.');
        } elseif ($a === 'move') { $to = input_int($_POST, 'location_id'); if (!$to) throw new RuntimeException('Choose the new location.'); $pdo->prepare('UPDATE cargo_receipts SET location_id = :l WHERE id = :i')->execute([':l' => $to, ':i' => $id]); $mv('move', 0, 'Moved to new location', $r['location_id'], $to); flash('success', 'Cargo moved.'); }
        elseif ($a === 'storage') {
            $sd = storage_due($r); if ($sd['amount'] <= 0) throw new RuntimeException('No storage fee is due yet.'); if (!$r['shipment_id']) throw new RuntimeException('Link the receipt to a job to bill storage.');
            $code = (int) $pdo->query("SELECT id FROM charge_codes WHERE code = 'WH-STO'")->fetchColumn(); $desc = 'Warehouse storage ' . $r['grn_no'] . ' · ' . $sd['days'] . ' days × ' . number_format($sd['cbm'], 2) . ' CBM';
            $rate = $sd['days'] * $sd['cbm'];
            charge_save((int) $r['shipment_id'], 'sell', ['charge_code_id' => $code, 'description' => $desc, 'qty' => round($rate, 3), 'unit_price' => $r['storage_rate'], 'currency' => $r['storage_currency'], 'source' => 'warehouse']);
            $pdo->prepare('UPDATE cargo_receipts SET storage_billed_until = :d WHERE id = :i')->execute([':d' => $today, ':i' => $id]); log_activity('storage_charge', $r['grn_no'] . ' · storage ' . fmt_ccy($sd['amount'], $r['storage_currency']) . ' added to the job', 'shipment', (int) $r['shipment_id']); flash('success', 'Storage charge of ' . fmt_ccy($sd['amount'], $r['storage_currency']) . ' added to the job as a selling charge (approve it on the cost sheet).');
        }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/warehouse/cargo_view.php?id=' . $id);
}
$r = $load(); $sd = storage_due($r);
$mvs = $pdo->prepare('SELECT m.*, u.full_name, lf.code AS fromc, lt.code AS toc FROM warehouse_movements m LEFT JOIN users u ON u.id = m.user_id LEFT JOIN warehouse_locations lf ON lf.id = m.from_location_id LEFT JOIN warehouse_locations lt ON lt.id = m.to_location_id WHERE m.receipt_id = :r ORDER BY m.id DESC'); $mvs->execute([':r' => $id]); $mvs = $mvs->fetchAll();
$pageTitle = $r['grn_no'];
require __DIR__ . '/../includes/header.php';
page_header($r['grn_no'], e($r['customer']) . ' · ' . status_badge($r['status']) . ' · ' . status_badge($r['condition_status']), '', [['Cargo receipts', '/warehouse/receipts.php'], [$r['grn_no'], null]]);
nav_warehouse();
$stayed = (int) floor((strtotime($today) - strtotime($r['received_at'])) / 86400);
?>
<div class="callout info mb-4"><?= icon('info', 14) ?> This is <strong>customer-owned cargo</strong> stored on behalf of <?= e($r['customer']) ?> — it is not company inventory and has no stock value on our books.</div>
<div class="stat-strip"><div><div class="sl">On hand</div><div class="sv"><?= (int) $r['packages_on_hand'] ?> <span class="text-muted text-sm">of <?= (int) $r['packages'] ?> pkgs</span></div></div><div><div class="sl">Days in storage</div><div class="sv"><?= $stayed ?></div><div class="text-muted text-sm"><?= (int) $r['free_days'] ?> free</div></div><div><div class="sl">Volume / weight</div><div class="sv" style="font-size:16px"><?= number_format($r['volume_cbm'], 2) ?> CBM · <?= number_format($r['weight_kg'], 0) ?> kg</div></div><div><div class="sl">Storage fee due</div><div class="sv <?= $sd['amount'] > 0 ? 'text-error' : '' ?>"><?= $sd['amount'] > 0 ? fmt_ccy($sd['amount'], $r['storage_currency']) : 'None' ?></div><div class="text-muted text-sm"><?= $sd['days'] ?> day(s) beyond free time</div></div></div>
<div class="layout-2-1"><div class="grid-gap">
  <div class="card flush"><div class="card-head"><h3>Movements</h3></div><div class="table-wrap"><table class="data-table"><thead><tr><th>When</th><th>Type</th><th class="num">Packages</th><th>Details</th><th>By</th></tr></thead><tbody><?php foreach ($mvs as $m): ?><tr><td class="nowrap"><?= e(fmt_datetime($m['created_at'])) ?></td><td><span class="tag"><?= e($m['move_type']) ?></span></td><td class="num"><?= (int) $m['packages'] > 0 ? '+' : '' ?><?= (int) $m['packages'] ?></td><td class="text-secondary"><?= e($m['note']) ?><?= $m['fromc'] || $m['toc'] ? ' · ' . e(($m['fromc'] ?: '—') . ' → ' . ($m['toc'] ?: '—')) : '' ?><?= $m['ref_text'] ? ' · ' . e($m['ref_text']) : '' ?></td><td><?= e($m['full_name']) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
</div><div class="grid-gap">
  <div class="card"><h3 class="mb-3">Receipt</h3><dl class="kv"><dt>Job</dt><dd><?= $r['shipment_id'] ? shipment_link(['id' => $r['shipment_id'], 'job_no' => $r['job_no']]) : 'Not linked' ?></dd><dt>Warehouse</dt><dd><?= e($r['wh']) ?> · <?= e($r['loc'] ?: 'no location') ?></dd><dt>Cargo</dt><dd><?= e($r['description']) ?></dd><dt>Received</dt><dd><?= e(fmt_datetime($r['received_at'])) ?> by <?= e($r['receiver']) ?></dd><dt>Condition</dt><dd><?= e(ucfirst($r['condition_status'])) ?><?= $r['condition_notes'] ? ' — ' . e($r['condition_notes']) : '' ?></dd><dt>Storage terms</dt><dd><?= (int) $r['free_days'] ?> free days, then <?= fmt_ccy($r['storage_rate'], $r['storage_currency']) ?> / CBM / day</dd></dl></div>
  <?php if ($canManage && in_array($r['status'], ['in_storage', 'partial'])): ?><div class="card"><h3 class="mb-3">Handle cargo</h3>
    <form method="post"><?= csrf_field() ?><?= fld('Packages', 'packages', $r['packages_on_hand'], 'number', 'min="1" max="' . (int) $r['packages_on_hand'] . '"') ?><?= fld('Reference / note', 'note', '', 'text', 'maxlength="200" placeholder="Container no., vehicle, reason…"', '', true) ?>
      <div class="grid-gap" style="gap:8px"><button class="btn btn-primary btn-sm btn-block" name="action" value="load" data-no-busy><?= icon('container', 14) ?> Load to container / carrier</button><button class="btn btn-secondary btn-sm btn-block" name="action" value="dispatch" data-no-busy><?= icon('truck', 14) ?> Dispatch to customer</button><button class="btn btn-danger-outline btn-sm btn-block" name="action" value="damage" data-no-busy>Record damaged</button><button class="btn btn-danger-outline btn-sm btn-block" name="action" value="loss" data-no-busy>Record missing</button></div></form></div>
  <div class="card"><h3 class="mb-3">Move location</h3><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="move"><?= sel('New location', 'location_id', rows_to_pairs($pdo->query('SELECT id, code AS name FROM warehouse_locations WHERE warehouse_id = ' . (int) $r['warehouse_id'] . ' AND is_active = 1 ORDER BY code')->fetchAll()), $r['location_id'], 'Choose…') ?><button class="btn btn-secondary btn-sm">Move</button></form></div>
  <?php if ($sd['amount'] > 0): ?><div class="card"><h3 class="mb-2">Storage fee</h3><p class="text-muted text-sm"><?= $sd['days'] ?> day(s) × <?= number_format($sd['cbm'], 2) ?> CBM × <?= fmt_ccy($r['storage_rate'], $r['storage_currency']) ?></p><?= post_btn('storage', [], 'Add ' . fmt_ccy($sd['amount'], $r['storage_currency']) . ' to the job', 'btn btn-primary btn-sm btn-block', '', 'receipt') ?></div><?php endif; endif; ?>
</div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
