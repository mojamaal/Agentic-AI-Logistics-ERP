<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('shipments.view');
$pdo = db(); $status = input($_GET, 'status'); $canManage = can('consol.manage');
if (is_post() && $canManage) {
    verify_csrf();
    try {
        $mode = input($_POST, 'mode', 'sea'); $o = input_int($_POST, 'origin_port_id'); $d = input_int($_POST, 'dest_port_id');
        if (!$o || !$d) throw new RuntimeException('Choose origin and destination.');
        $no = next_no('consol', $mode === 'air' ? 'ACN' : 'CON');
        $pdo->prepare('INSERT INTO consolidations (consol_no, mode, direction, master_doc_no, carrier_id, vessel, voyage, origin_port_id, dest_port_id, etd, eta, alloc_method, capacity_cbm, capacity_kg, branch_id, created_by) VALUES (:n,:m,:di,:mb,:c,:v,:vo,:o,:d,:etd,:eta,:am,:cc,:ck,:b,:u)')
            ->execute([':n' => $no, ':m' => $mode, ':di' => input($_POST, 'direction', 'import'), ':mb' => input($_POST, 'master_doc_no') ?: null, ':c' => input_int($_POST, 'carrier_id') ?: null, ':v' => input($_POST, 'vessel') ?: null, ':vo' => input($_POST, 'voyage') ?: null, ':o' => $o, ':d' => $d,
                ':etd' => input_date($_POST, 'etd'), ':eta' => input_date($_POST, 'eta'), ':am' => $mode === 'air' ? 'kg' : 'cbm', ':cc' => $mode === 'sea' ? (input_float($_POST, 'capacity') ?: 67) : null, ':ck' => $mode === 'air' ? (input_float($_POST, 'capacity') ?: null) : null, ':b' => current_user()['branch_id'] ?? null, ':u' => current_user()['id']]);
        $cid = (int) $pdo->lastInsertId();
        log_activity('consol_create', "Created consolidation $no", 'consolidation', $cid);
        flash('success', "Consolidation $no created — add customer shipments to it.");
        redirect('/ops/consol_view.php?id=' . $cid);
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
}
$where = '1=1'; $p = [];
if ($status !== '') { $where .= ' AND c.status = :s'; $p[':s'] = $status; }
$st = $pdo->prepare("SELECT c.*, po.name AS o, pd.name AS d, pa.name AS carrier, ct.container_no, (SELECT COUNT(*) FROM shipments s WHERE s.consolidation_id = c.id) AS n, (SELECT COALESCE(SUM(volume_cbm),0) FROM shipments s WHERE s.consolidation_id = c.id) AS cbm, (SELECT COALESCE(SUM(gross_kg),0) FROM shipments s WHERE s.consolidation_id = c.id) AS kg
    FROM consolidations c LEFT JOIN ports po ON po.id = c.origin_port_id LEFT JOIN ports pd ON pd.id = c.dest_port_id LEFT JOIN partners pa ON pa.id = c.carrier_id LEFT JOIN containers ct ON ct.id = c.container_id WHERE $where ORDER BY c.id DESC LIMIT 100");
$st->execute($p); $rows = $st->fetchAll();
$pageTitle = 'Consolidations';
require __DIR__ . '/../includes/header.php';
page_header('Consolidations', 'LCL and air consolidations — several customers’ shipments sharing one container or master air waybill.', $canManage ? modal_btn('newConsol', 'New consolidation', 'plus', 'btn btn-primary') : '');
nav_ops();
?>
<div class="card flush"><div style="padding:16px 16px 0;"><div class="filter-bar"><?= filter_chips('status', ['' => 'All', 'open' => 'Open', 'closed' => 'Closed', 'departed' => 'Departed', 'arrived' => 'Arrived', 'deconsolidated' => 'Deconsolidated'], $status) ?></div></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Consolidation</th><th>Route</th><th>Master doc</th><th>Container / flight</th><th class="num">Shipments</th><th style="width:160px">Load</th><th>ETD</th><th>Status</th></tr></thead><tbody>
<?php foreach ($rows as $c): $cap = $c['mode'] === 'sea' ? (float) $c['capacity_cbm'] : (float) $c['capacity_kg']; $used = $c['mode'] === 'sea' ? (float) $c['cbm'] : (float) $c['kg']; $pct = $cap > 0 ? min(100, $used / $cap * 100) : 0; ?>
  <tr><td><a class="strong link mono" href="<?= e(app_url('/ops/consol_view.php?id=' . $c['id'])) ?>"><?= e($c['consol_no']) ?></a><div class="cell-sub"><?= icon(mode_icon($c['mode']), 12) ?> <?= e(ucfirst($c['direction'])) ?> · <?= e($c['carrier']) ?></div></td><td><?= route_html($c['o'], $c['d']) ?></td><td class="mono"><?= e($c['master_doc_no'] ?: '—') ?></td><td class="text-secondary"><?= e($c['container_no'] ?: $c['flight_no'] ?: trim($c['vessel'] . ' ' . $c['voyage']) ?: '—') ?></td><td class="num"><?= (int) $c['n'] ?></td>
  <td><div class="text-sm"><?= $c['mode'] === 'sea' ? number_format($used, 1) . ' / ' . number_format($cap, 0) . ' CBM' : number_format($used, 0) . ' / ' . number_format($cap, 0) . ' kg' ?></div><div class="meter mt-1 <?= $pct > 95 ? 'warn' : '' ?>"><span style="width:<?= round($pct) ?>%"></span></div></td><td><?= e(fmt_date($c['etd'])) ?></td><td><?= status_badge($c['status']) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('boxes', 'No consolidations yet', 'Create one, then add the LCL / air shipments that travel together.'); ?></div></div>
<?php if ($canManage): modal_start('newConsol', 'New consolidation', 'lg'); ?><form method="post"><?= csrf_field() ?><div class="form-grid-2">
  <div class="form-group"><label>Mode</label><?= seg('mode', ['sea' => 'Sea (LCL)', 'air' => 'Air'], 'sea') ?></div><div class="form-group"><label>Direction</label><?= seg('direction', directions(), 'import') ?></div>
  <?= sel('Origin', 'origin_port_id', port_pairs(), '', 'Choose…', 'required') ?><?= sel('Destination', 'dest_port_id', port_pairs(), '', 'Choose…', 'required') ?>
  <?= sel('Carrier / airline', 'carrier_id', partner_pairs(['shipping_line', 'airline']), '', '—', '', '', true) ?><?= fld('Master B/L or MAWB no.', 'master_doc_no', '', 'text', '', '', true) ?>
  <?= fld('Vessel / flight', 'vessel', '', 'text', '', '', true) ?><?= fld('Voyage', 'voyage', '', 'text', '', '', true) ?><?= fld('ETD', 'etd', '', 'date', '', '', true) ?><?= fld('ETA', 'eta', '', 'date', '', '', true) ?>
  <?= fld('Capacity (CBM for sea · kg for air)', 'capacity', '', 'number', 'step="0.1"', 'Sea default: 67 CBM (40HC).', true) ?></div>
  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary">Create</button></div></form><?php modal_end(); endif; require __DIR__ . '/../includes/footer.php'; ?>
