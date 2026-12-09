<?php
/** Sailings and flights: cut-offs, transshipment, verified gross mass and chargeable weight. */
require_once __DIR__ . '/../includes/ai/core.php';
require_permission('shipments.view');
if (is_post()) {
    verify_csrf();
    try {
        need(can('shipments.edit') || can('containers.manage'), 'Your role cannot change this.');
        $s = shipment_get(input_int($_POST, 'sid')); need((bool) $s, 'Job not found.');
        if (input($_POST, 'action') === 'vgm') {
            $kg = input_float($_POST, 'vgm_kg'); need($kg > 0, 'Enter the verified gross mass in kg.');
            q_run('UPDATE shipment_containers SET vgm_kg = ? WHERE shipment_id = ? AND container_id = ?', [$kg, $s['id'], input_int($_POST, 'cid')]);
            log_activity('vgm', $s['job_no'] . ' · VGM ' . $kg . ' kg recorded', 'shipment', (int) $s['id']);
        } else {
            q_run('UPDATE shipments SET transship_via = ?, cutoff_date = ? WHERE id = ?', [mb_substr(input($_POST, 'via'), 0, 80) ?: null, input_date($_POST, 'cutoff'), $s['id']]);
            log_activity('schedule_change', $s['job_no'] . ' · cut-off / transshipment updated', 'shipment', (int) $s['id']);
        }
        flash('success', 'Saved.');
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/ops/schedules.php?tab=' . (input($_GET, 'tab') === 'air' ? 'air' : 'sea'));
}
$pageTitle = 'Sailings, flights & VGM';
require __DIR__ . '/../includes/header.php';
page_header('Sailings, flights & VGM', 'Departures still to happen and cargo on the way.');
$tab = render_tabs(['sea' => ['Ocean', 'ship'], 'air' => ['Air', 'plane']], 'sea');
$rows = ai_ship_list("s.mode = ? AND s.status IN ('booked','in_progress','in_transit')", [$tab], 100, 'COALESCE(s.etd, s.created_at)');
$edit = can('shipments.edit');
?>
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Job</th><th>Route</th><th><?= $tab === 'sea' ? 'Vessel / voyage' : 'Flight' ?></th><th>ETD</th><th>ETA</th><th><?= $tab === 'sea' ? 'Cut-off &amp; transshipment' : 'Gross / chargeable' ?></th><th><?= $tab === 'sea' ? 'Containers &amp; VGM' : 'MAWB / HAWB' ?></th></tr></thead><tbody>
<?php foreach ($rows as $s): ?>
<tr><td><?= shipment_link($s) ?><div class="cell-sub"><?= e($s['customer_name']) ?></div></td><td><?= route_html($s['origin_name'], $s['dest_name']) ?></td>
  <td><?= e(trim($tab === 'sea' ? "{$s['vessel']} {$s['voyage']}" : (string) $s['flight_no']) ?: '—') ?><div class="cell-sub"><?= e($s['carrier_name']) ?></div></td>
  <td><?= $s['atd'] ? e(fmt_date($s['atd'])) . '<div class="cell-sub">confirmed</div>' : due_badge($s['etd']) . '<div class="cell-sub">estimated</div>' ?></td><td><?= e(fmt_date($s['eta'])) ?><div class="cell-sub">estimated</div></td>
  <?php if ($tab === 'sea'): ?>
    <td><?php if ($edit): ?><form method="post" action="?tab=sea" class="flex gap-2 items-center"><?= csrf_field() ?><input type="hidden" name="sid" value="<?= (int) $s['id'] ?>"><input type="hidden" name="action" value="route"><input class="form-control" type="date" name="cutoff" value="<?= e($s['cutoff_date']) ?>" aria-label="Cut-off date" style="width:140px"><input class="form-control" name="via" value="<?= e($s['transship_via']) ?>" placeholder="Via…" maxlength="80" aria-label="Transshipment port" style="width:100px"><button class="btn btn-ghost btn-sm" title="Save"><?= icon('check', 14) ?></button></form><?php else: ?><?= e(fmt_date($s['cutoff_date'])) ?> <?= $s['transship_via'] ? 'via ' . e($s['transship_via']) : '' ?><?php endif; ?></td>
    <td><?php foreach (q_all('SELECT c.id, c.container_no, x.vgm_kg FROM shipment_containers x JOIN containers c ON c.id = x.container_id WHERE x.shipment_id = ?', [$s['id']]) as $c): ?>
      <form method="post" action="?tab=sea" class="flex gap-2 items-center" style="margin-bottom:4px"><?= csrf_field() ?><input type="hidden" name="sid" value="<?= (int) $s['id'] ?>"><input type="hidden" name="cid" value="<?= (int) $c['id'] ?>"><input type="hidden" name="action" value="vgm"><span class="mono"><?= e($c['container_no']) ?></span><input class="form-control" type="number" step="0.1" name="vgm_kg" value="<?= e($c['vgm_kg']) ?>" placeholder="VGM kg" aria-label="VGM kg" style="width:100px"><button class="btn btn-ghost btn-sm" title="Save VGM"><?= icon('check', 14) ?></button></form>
    <?php endforeach; ?></td>
  <?php else: ?>
    <td><?= fmt_kg($s['gross_kg']) ?><div class="cell-sub">chargeable <?= fmt_kg($s['chargeable_kg']) ?></div></td><td class="mono"><?= e($s['master_doc_no'] ?: 'MAWB missing') ?><div class="cell-sub"><?= e($s['house_doc_no'] ?: 'HAWB missing') ?></div></td>
  <?php endif; ?></tr>
<?php endforeach; ?></tbody></table><?php if (!$rows) echo empty_state('calendar-clock', 'No open ' . ($tab === 'sea' ? 'sailings' : 'flights')); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php';
