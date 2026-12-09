<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('shipments.view');
$pdo = db(); $id = input_int($_GET, 'id'); $today = app_today(); $canManage = can('consol.manage');
$load = function () use ($pdo, $id) { $s = $pdo->prepare('SELECT c.*, po.name AS o, pd.name AS d, po.code AS oc, pd.code AS dc, pa.name AS carrier, ct.container_no, ct.type_code, ct.seal_no FROM consolidations c LEFT JOIN ports po ON po.id = c.origin_port_id LEFT JOIN ports pd ON pd.id = c.dest_port_id LEFT JOIN partners pa ON pa.id = c.carrier_id LEFT JOIN containers ct ON ct.id = c.container_id WHERE c.id = :i'); $s->execute([':i' => $id]); return $s->fetch(); };
$c = $load(); if (!$c) { flash('error', 'Consolidation not found.'); redirect('/ops/consolidations.php'); }

/** Allocate every unallocated consolidation cost across the member shipments (by CBM, kg or equally) as buying charges on each job. */
function consol_allocate(array $c): int
{
    $pdo = db();
    $ships = $pdo->prepare("SELECT id, volume_cbm, gross_kg, job_no FROM shipments WHERE consolidation_id = :c AND status <> 'cancelled' ORDER BY id"); $ships->execute([':c' => $c['id']]); $ships = $ships->fetchAll();
    if (!$ships) throw new RuntimeException('Add shipments to the consolidation before allocating costs.');
    $basis = array_map(fn($s) => $c['alloc_method'] === 'kg' ? (float) $s['gross_kg'] : ($c['alloc_method'] === 'equal' ? 1.0 : (float) $s['volume_cbm']), $ships);
    $tot = array_sum($basis); if ($tot <= 0) { $basis = array_fill(0, count($ships), 1.0); $tot = count($ships); }
    $costs = $pdo->prepare('SELECT * FROM consol_costs WHERE consolidation_id = :c AND allocated_at IS NULL'); $costs->execute([':c' => $c['id']]); $n = 0;
    foreach ($costs->fetchAll() as $k) {
        $left = (float) $k['amount']; $last = count($ships) - 1;
        foreach ($ships as $i => $s) {
            $share = $i === $last ? $left : round2((float) $k['amount'] * $basis[$i] / $tot); $left -= $share;
            if ($share <= 0) continue;
            charge_save((int) $s['id'], 'buy', ['charge_code_id' => $k['charge_code_id'], 'description' => $k['description'] . ' (' . $c['consol_no'] . ' share ' . number_format($basis[$i] / $tot * 100, 1) . '%)', 'partner_id' => $k['partner_id'], 'qty' => 1, 'unit_price' => $share, 'currency' => $k['currency'], 'source' => 'consolidation', 'consol_cost_id' => $k['id']]);
        }
        $pdo->prepare('UPDATE consol_costs SET allocated_at = NOW() WHERE id = :i')->execute([':i' => $k['id']]); $n++;
    }
    log_activity('consol_allocate', "{$c['consol_no']} · $n cost(s) allocated by {$c['alloc_method']}", 'consolidation', (int) $c['id']);
    return $n;
}

if (is_post() && $canManage) {
    verify_csrf(); $a = input($_POST, 'action');
    try {
        $open = in_array($c['status'], ['open']);
        switch ($a) {
            case 'details':
                $pdo->prepare('UPDATE consolidations SET master_doc_no=:m, carrier_id=:c, vessel=:v, voyage=:vo, flight_no=:f, etd=:etd, eta=:eta, alloc_method=:am, capacity_cbm=:cc, capacity_kg=:ck WHERE id=:i')->execute([':m' => input($_POST, 'master_doc_no') ?: null, ':c' => input_int($_POST, 'carrier_id') ?: null, ':v' => input($_POST, 'vessel') ?: null, ':vo' => input($_POST, 'voyage') ?: null, ':f' => input($_POST, 'flight_no') ?: null, ':etd' => input_date($_POST, 'etd'), ':eta' => input_date($_POST, 'eta'),
                    ':am' => input($_POST, 'alloc_method', 'cbm'), ':cc' => input_float($_POST, 'capacity_cbm') ?: null, ':ck' => input_float($_POST, 'capacity_kg') ?: null, ':i' => $id]);
                $pdo->prepare('UPDATE shipments SET master_doc_no = :m, carrier_id = COALESCE(:c, carrier_id), vessel = COALESCE(:v, vessel), voyage = COALESCE(:vo, voyage), etd = COALESCE(:etd, etd), eta = COALESCE(:eta, eta) WHERE consolidation_id = :i')
                    ->execute([':m' => input($_POST, 'master_doc_no') ?: null, ':c' => input_int($_POST, 'carrier_id') ?: null, ':v' => input($_POST, 'vessel') ?: null, ':vo' => input($_POST, 'voyage') ?: null, ':etd' => input_date($_POST, 'etd'), ':eta' => input_date($_POST, 'eta'), ':i' => $id]);
                log_activity('consol_update', "{$c['consol_no']} details updated (master " . input($_POST, 'master_doc_no') . ')', 'consolidation', $id); flash('success', 'Consolidation updated — member shipments share the master document and schedule.'); break;
            case 'add_ship':
                if (!$open) throw new RuntimeException('Only an open consolidation can take more shipments.');
                $sid = input_int($_POST, 'shipment_id'); $sh = shipment_get($sid);
                if (!$sh || $sh['consolidation_id'] || $sh['mode'] !== $c['mode'] || !in_array($sh['status'], ['booked', 'in_progress'])) throw new RuntimeException('That shipment cannot be added.');
                $cap = $c['mode'] === 'sea' ? (float) $c['capacity_cbm'] : (float) $c['capacity_kg'];
                $used = (float) $pdo->query('SELECT COALESCE(SUM(' . ($c['mode'] === 'sea' ? 'volume_cbm' : 'gross_kg') . '),0) FROM shipments WHERE consolidation_id = ' . $id)->fetchColumn();
                $add = $c['mode'] === 'sea' ? (float) $sh['volume_cbm'] : (float) $sh['gross_kg'];
                if ($cap > 0 && $used + $add > $cap + 0.0001) throw new RuntimeException('Adding this shipment would exceed the capacity (' . number_format($used + $add, 1) . ' of ' . number_format($cap, 1) . ').');
                $pdo->prepare('UPDATE shipments SET consolidation_id = :c, master_doc_no = COALESCE(:m, master_doc_no), carrier_id = COALESCE(carrier_id, :ca), vessel = COALESCE(vessel, :v), voyage = COALESCE(voyage, :vo), etd = COALESCE(etd, :etd), eta = COALESCE(eta, :eta) WHERE id = :s')->execute([':c' => $id, ':m' => $c['master_doc_no'], ':ca' => $c['carrier_id'], ':v' => $c['vessel'], ':vo' => $c['voyage'], ':etd' => $c['etd'], ':eta' => $c['eta'], ':s' => $sid]);
                if ($c['container_id']) $pdo->prepare('INSERT IGNORE INTO shipment_containers (shipment_id, container_id, packages, weight_kg, volume_cbm) VALUES (:s,:c,:p,:w,:v)')->execute([':s' => $sid, ':c' => $c['container_id'], ':p' => $sh['packages'], ':w' => $sh['gross_kg'], ':v' => $sh['volume_cbm']]);
                log_activity('consol_add', "{$sh['job_no']} added to {$c['consol_no']}", 'consolidation', $id); log_activity('consol_add', "Added to consolidation {$c['consol_no']}", 'shipment', $sid); flash('success', $sh['job_no'] . ' added to the consolidation.'); break;
            case 'remove_ship':
                if (!$open) throw new RuntimeException('Shipments can only be removed while the consolidation is open.');
                $sid = input_int($_POST, 'shipment_id');
                if ((int) $pdo->query("SELECT COUNT(*) FROM shipment_charges WHERE shipment_id = $sid AND source = 'consolidation'")->fetchColumn()) throw new RuntimeException('Costs were already allocated to this shipment — they must be reversed first.');
                $pdo->prepare('UPDATE shipments SET consolidation_id = NULL WHERE id = :s AND consolidation_id = :c')->execute([':s' => $sid, ':c' => $id]);
                if ($c['container_id']) $pdo->prepare('DELETE FROM shipment_containers WHERE shipment_id = :s AND container_id = :c')->execute([':s' => $sid, ':c' => $c['container_id']]);
                flash('success', 'Shipment removed.'); break;
            case 'container':
                $no = strtoupper(preg_replace('/\s+/', '', input($_POST, 'container_no'))); if (!preg_match('/^[A-Z]{4}\d{6,7}$/', $no)) throw new RuntimeException('Container numbers look like MSKU1234567.');
                $x = $pdo->prepare('SELECT id FROM containers WHERE container_no = :n'); $x->execute([':n' => $no]); $cid = (int) $x->fetchColumn();
                if (!$cid) { $pdo->prepare("INSERT INTO containers (container_no, type_code, line_id, seal_no, status, location, consolidation_id) VALUES (:n,:t,:l,:s,'booked',:loc,:c)")->execute([':n' => $no, ':t' => input($_POST, 'type_code', '40HC'), ':l' => $c['carrier_id'], ':s' => input($_POST, 'seal_no') ?: null, ':loc' => $c['o'], ':c' => $id]); $cid = (int) $pdo->lastInsertId(); }
                else $pdo->prepare('UPDATE containers SET consolidation_id = :c, seal_no = COALESCE(:s, seal_no) WHERE id = :i')->execute([':c' => $id, ':s' => input($_POST, 'seal_no') ?: null, ':i' => $cid]);
                $pdo->prepare('UPDATE consolidations SET container_id = :c WHERE id = :i')->execute([':c' => $cid, ':i' => $id]);
                foreach ($pdo->query('SELECT id, packages, gross_kg, volume_cbm FROM shipments WHERE consolidation_id = ' . $id)->fetchAll() as $m) $pdo->prepare('INSERT IGNORE INTO shipment_containers (shipment_id, container_id, packages, weight_kg, volume_cbm) VALUES (:s,:c,:p,:w,:v)')->execute([':s' => $m['id'], ':c' => $cid, ':p' => $m['packages'], ':w' => $m['gross_kg'], ':v' => $m['volume_cbm']]);
                log_activity('consol_container', "{$c['consol_no']} · container $no assigned", 'consolidation', $id); flash('success', "Container $no carries this consolidation (linked to every member shipment)."); break;
            case 'cost':
                $amt = input_float($_POST, 'amount'); $desc = input($_POST, 'description'); if ($amt <= 0 || $desc === '') throw new RuntimeException('Enter the cost description and amount.');
                $pdo->prepare('INSERT INTO consol_costs (consolidation_id, charge_code_id, description, partner_id, currency, amount) VALUES (:c,:cc,:d,:p,:cu,:a)')->execute([':c' => $id, ':cc' => input_int($_POST, 'charge_code_id') ?: null, ':d' => $desc, ':p' => input_int($_POST, 'partner_id') ?: null, ':cu' => input($_POST, 'currency', 'USD'), ':a' => $amt]);
                flash('success', 'Consolidation cost recorded — allocate it to the customers when ready.'); break;
            case 'cost_del': $pdo->prepare('DELETE FROM consol_costs WHERE id = :i AND consolidation_id = :c AND allocated_at IS NULL')->execute([':i' => input_int($_POST, 'cost_id'), ':c' => $id]); flash('success', 'Cost removed.'); break;
            case 'allocate': $n = consol_allocate($c); flash($n ? 'success' : 'info', $n ? "$n cost(s) allocated to the customers’ job cost sheets." : 'No unallocated costs.'); break;
            case 'close': if (!$open) throw new RuntimeException('Already closed.'); if (!(int) $pdo->query('SELECT COUNT(*) FROM shipments WHERE consolidation_id = ' . $id)->fetchColumn()) throw new RuntimeException('The consolidation is empty.'); $pdo->prepare("UPDATE consolidations SET status = 'closed' WHERE id = :i")->execute([':i' => $id]); log_activity('consol_close', "{$c['consol_no']} closed for loading", 'consolidation', $id); flash('success', 'Consolidation closed — no more cargo can be added.'); break;
            case 'depart':
                if (!in_array($c['status'], ['open', 'closed'])) throw new RuntimeException('Already departed.');
                $d = input_date($_POST, 'date', $today); $pdo->prepare("UPDATE consolidations SET status = 'departed', atd = :d WHERE id = :i")->execute([':d' => $d, ':i' => $id]);
                if ($c['container_id']) $pdo->prepare("UPDATE containers SET status = 'in_transit' WHERE id = :i")->execute([':i' => $c['container_id']]);
                foreach ($pdo->query("SELECT m.id FROM shipment_milestones m JOIN shipments s ON s.id = m.shipment_id WHERE s.consolidation_id = $id AND m.code = 'DEPARTED' AND m.status <> 'completed'")->fetchAll(PDO::FETCH_COLUMN) as $mid) milestone_complete((int) $mid, $d, 'Consolidation ' . $c['consol_no'] . ' departed');
                flash('success', 'Departure recorded for the consolidation and every house shipment.'); break;
            case 'arrive':
                if ($c['status'] !== 'departed') throw new RuntimeException('Record the departure first.');
                $d = input_date($_POST, 'date', $today); $pdo->prepare("UPDATE consolidations SET status = 'arrived', ata = :d WHERE id = :i")->execute([':d' => $d, ':i' => $id]);
                if ($c['container_id']) $pdo->prepare("UPDATE containers SET status = 'at_port', discharge_date = :d, location = :l WHERE id = :i")->execute([':d' => $d, ':l' => $c['d'], ':i' => $c['container_id']]);
                foreach ($pdo->query("SELECT m.id FROM shipment_milestones m JOIN shipments s ON s.id = m.shipment_id WHERE s.consolidation_id = $id AND m.code = 'ARRIVED' AND m.status <> 'completed'")->fetchAll(PDO::FETCH_COLUMN) as $mid) milestone_complete((int) $mid, $d, 'Consolidation ' . $c['consol_no'] . ' arrived');
                flash('success', 'Arrival recorded — deconsolidate when the container is stripped.'); break;
            case 'deconsolidate':
                if ($c['status'] !== 'arrived') throw new RuntimeException('The consolidation must have arrived first.');
                $pdo->prepare("UPDATE consolidations SET status = 'deconsolidated', deconsolidated_at = NOW() WHERE id = :i")->execute([':i' => $id]);
                foreach ($pdo->query("SELECT id FROM shipments WHERE consolidation_id = $id")->fetchAll(PDO::FETCH_COLUMN) as $sid) { tracking_add((int) $sid, date('Y-m-d H:i:s'), $c['d'], 'Container stripped — cargo deconsolidated and ready for clearance', 'manual', true); log_activity('deconsolidated', "Deconsolidated from {$c['consol_no']}", 'shipment', (int) $sid); }
                if ($c['container_id']) $pdo->prepare("UPDATE containers SET status = 'delivered', gate_out_date = :d WHERE id = :i")->execute([':d' => $today, ':i' => $c['container_id']]);
                log_activity('consol_deconsolidate', "{$c['consol_no']} deconsolidated", 'consolidation', $id); flash('success', 'Deconsolidated — each customer’s shipment now continues on its own.'); break;
        }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/ops/consol_view.php?id=' . $id);
}
$c = $load();
$ships = $pdo->prepare('SELECT s.*, cu.name AS customer_name FROM shipments s JOIN customers cu ON cu.id = s.customer_id WHERE s.consolidation_id = :c ORDER BY s.id'); $ships->execute([':c' => $id]); $ships = $ships->fetchAll();
$costs = $pdo->prepare('SELECT k.*, p.name AS partner FROM consol_costs k LEFT JOIN partners p ON p.id = k.partner_id WHERE k.consolidation_id = :c ORDER BY k.id'); $costs->execute([':c' => $id]); $costs = $costs->fetchAll();
$sum = ['pk' => array_sum(array_column($ships, 'packages')), 'kg' => array_sum(array_column($ships, 'gross_kg')), 'cbm' => array_sum(array_column($ships, 'volume_cbm'))];
$cap = $c['mode'] === 'sea' ? (float) $c['capacity_cbm'] : (float) $c['capacity_kg']; $used = $c['mode'] === 'sea' ? $sum['cbm'] : $sum['kg']; $pct = $cap > 0 ? min(100, $used / $cap * 100) : 0;
$eligible = []; if ($c['status'] === 'open') { $e = $pdo->prepare("SELECT s.id, s.job_no, cu.name FROM shipments s JOIN customers cu ON cu.id = s.customer_id WHERE s.consolidation_id IS NULL AND s.mode = :m AND s.direction = :d AND s.status IN ('booked','in_progress') AND (:o = 0 OR s.origin_port_id = :o2) AND (:de = 0 OR s.dest_port_id = :de2) ORDER BY s.id DESC LIMIT 50"); $e->execute([':m' => $c['mode'], ':d' => $c['direction'], ':o' => (int) $c['origin_port_id'], ':o2' => (int) $c['origin_port_id'], ':de' => (int) $c['dest_port_id'], ':de2' => (int) $c['dest_port_id']]); $eligible = $e->fetchAll(); }
$pageTitle = $c['consol_no'];
require __DIR__ . '/../includes/header.php';
page_header($c['consol_no'], icon(mode_icon($c['mode']), 14) . ' ' . e($c['o'] ?? '') . ' → ' . e($c['d'] ?? '') . ' · ' . status_badge($c['status']), $canManage ? modal_btn('detModal', 'Edit details', 'pencil') : '', [['Consolidations', '/ops/consolidations.php'], [$c['consol_no'], null]]);
nav_ops();
$flow = ['open' => 'Open', 'closed' => 'Closed', 'departed' => 'Departed', 'arrived' => 'Arrived', 'deconsolidated' => 'Deconsolidated']; echo workflow_steps($flow, $c['status']);
if ($canManage) {
    $btns = [ 'open' => post_btn('close', [], 'Close for loading', 'btn btn-primary btn-sm', 'Close this consolidation? No more cargo can be added.', 'lock'),
        'closed' => '<form method="post" class="flex gap-2">' . csrf_field() . '<input type="hidden" name="action" value="depart"><input class="form-control sm" type="date" name="date" value="' . $today . '" max="' . $today . '"><button class="btn btn-primary btn-sm">Record departure</button></form>',
        'departed' => '<form method="post" class="flex gap-2">' . csrf_field() . '<input type="hidden" name="action" value="arrive"><input class="form-control sm" type="date" name="date" value="' . $today . '" max="' . $today . '"><button class="btn btn-primary btn-sm">Record arrival</button></form>',
        'arrived' => post_btn('deconsolidate', [], 'Deconsolidate', 'btn btn-primary btn-sm', 'Mark the container as stripped and release each customer’s cargo?', 'package-open')][$c['status']] ?? '';
    $msg = ['open' => 'Add each customer’s shipment, assign the container, record the costs, then close the consolidation.', 'closed' => 'Allocate the costs, then record the departure — all house shipments update together.', 'departed' => 'Record the arrival when the vessel / flight lands.', 'arrived' => 'When the container is stripped, deconsolidate so each customer’s shipment continues separately.', 'deconsolidated' => 'Complete. Each shipment is now handled individually for clearance and delivery.'][$c['status']] ?? '';
    echo next_step('boxes', 'Master vs house', $msg, $btns);
}
?>
<div class="stat-strip"><div><div class="sl">Master <?= $c['mode'] === 'air' ? 'AWB' : 'B/L' ?></div><div class="sv mono" style="font-size:15px"><?= e($c['master_doc_no'] ?: 'Not set') ?></div></div><div><div class="sl">Container / flight</div><div class="sv" style="font-size:15px"><?= e($c['container_no'] ? $c['container_no'] . ' (' . $c['type_code'] . ')' : ($c['flight_no'] ?: ($c['vessel'] ?: '—'))) ?></div></div>
  <div><div class="sl">Customers</div><div class="sv"><?= count($ships) ?></div></div><div><div class="sl">Packages / weight / volume</div><div class="sv" style="font-size:15px"><?= (int) $sum['pk'] ?> · <?= number_format($sum['kg'], 0) ?> kg · <?= number_format($sum['cbm'], 2) ?> CBM</div></div>
  <div><div class="sl">Load</div><div class="sv" style="font-size:15px"><?= $cap > 0 ? round($pct) . '% of ' . number_format($cap, 0) . ($c['mode'] === 'sea' ? ' CBM' : ' kg') : '—' ?></div><?php if ($cap > 0): ?><div class="meter mt-1"><span style="width:<?= round($pct) ?>%"></span></div><?php endif; ?></div></div>
<div class="layout-2-1">
<div class="grid-gap">
  <div class="card flush"><div class="card-head"><div><h3>House shipments</h3><div class="sub">Each customer keeps their own job, house document, charges and invoice.</div></div>
    <?php if ($canManage && $c['status'] === 'open'): ?><form method="post" class="flex gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="add_ship"><select class="form-control sm" name="shipment_id" required><option value="">Add shipment…</option><?php foreach ($eligible as $x) echo '<option value="' . (int) $x['id'] . '">' . e($x['job_no'] . ' · ' . $x['name']) . '</option>'; ?></select><button class="btn btn-primary btn-sm">Add</button></form><?php endif; ?></div>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>Job</th><th>Customer</th><th><?= $c['mode'] === 'air' ? 'HAWB' : 'HBL' ?></th><th class="num">Pkgs</th><th class="num">kg</th><th class="num">CBM</th><th class="num">Share</th><th>Status</th><th></th></tr></thead><tbody>
    <?php $tot = $c['alloc_method'] === 'kg' ? $sum['kg'] : ($c['alloc_method'] === 'equal' ? count($ships) : $sum['cbm']); foreach ($ships as $s): $b = $c['alloc_method'] === 'kg' ? (float) $s['gross_kg'] : ($c['alloc_method'] === 'equal' ? 1 : (float) $s['volume_cbm']); ?>
      <tr><td><?= shipment_link($s) ?></td><td><?= e($s['customer_name']) ?></td><td class="mono"><?= e($s['house_doc_no'] ?: '—') ?></td><td class="num"><?= (int) $s['packages'] ?></td><td class="num"><?= number_format($s['gross_kg'], 1) ?></td><td class="num"><?= number_format($s['volume_cbm'], 2) ?></td><td class="num"><?= $tot > 0 ? number_format($b / $tot * 100, 1) . '%' : '—' ?></td><td><?= status_badge($s['status']) ?></td>
      <td class="actions"><?= $canManage && $c['status'] === 'open' ? post_btn('remove_ship', ['shipment_id' => $s['id']], '×', 'btn btn-ghost btn-sm', 'Remove from the consolidation?') : '' ?></td></tr><?php endforeach; ?></tbody></table>
    <?php if (!$ships) echo empty_state('package', 'No shipments in this consolidation', 'Add booked ' . $c['mode'] . ' shipments on the same lane.'); ?></div></div>
  <div class="card flush"><div class="card-head"><div><h3>Consolidation costs</h3><div class="sub">Container / master air freight and handling — split across customers by <?= e(['cbm' => 'CBM', 'kg' => 'weight', 'equal' => 'equal shares'][$c['alloc_method']]) ?>.</div></div>
    <div class="flex gap-2"><?= $canManage ? modal_btn('costModal', 'Add cost', 'plus', 'btn btn-secondary btn-sm') : '' ?><?php if ($canManage && array_filter($costs, fn($k) => !$k['allocated_at'])): ?><?= post_btn('allocate', [], 'Allocate to customers', 'btn btn-primary btn-sm', 'Allocate all pending costs to the customers’ cost sheets?', 'split') ?><?php endif; ?></div></div>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>Cost</th><th>Supplier</th><th class="num">Amount</th><th>Allocation</th><th></th></tr></thead><tbody><?php foreach ($costs as $k): ?><tr><td><?= e($k['description']) ?></td><td class="text-secondary"><?= e($k['partner'] ?: '—') ?></td><td class="num strong"><?= fmt_ccy($k['amount'], $k['currency']) ?></td><td><?= $k['allocated_at'] ? '<span class="badge badge-success">Allocated ' . e(fmt_date($k['allocated_at'])) . '</span>' : '<span class="badge badge-warning">Pending</span>' ?></td><td class="actions"><?= $canManage && !$k['allocated_at'] ? post_btn('cost_del', ['cost_id' => $k['id']], '×', 'btn btn-ghost btn-sm', 'Remove this cost?') : '' ?></td></tr><?php endforeach; ?></tbody></table>
    <?php if (!$costs) echo empty_state('wallet', 'No costs recorded yet'); ?></div></div>
</div>
<div class="grid-gap">
  <div class="card"><h3 class="mb-3">Details</h3><dl class="kv"><dt>Carrier</dt><dd><?= e($c['carrier'] ?: '—') ?></dd><dt>Vessel / flight</dt><dd><?= e($c['mode'] === 'air' ? $c['flight_no'] : trim($c['vessel'] . ' ' . $c['voyage'])) ?: '—' ?></dd><dt>ETD</dt><dd><?= e(fmt_date($c['atd'] ?: $c['etd'])) ?></dd><dt>ETA</dt><dd><?= e(fmt_date($c['ata'] ?: $c['eta'])) ?></dd><dt>Allocation</dt><dd><?= e(['cbm' => 'By CBM', 'kg' => 'By weight', 'equal' => 'Equal'][$c['alloc_method']]) ?></dd><?php if ($c['deconsolidated_at']): ?><dt>Deconsolidated</dt><dd><?= e(fmt_datetime($c['deconsolidated_at'])) ?></dd><?php endif; ?></dl></div>
  <?php if ($canManage && $c['mode'] === 'sea' && !$c['container_id']): ?><div class="card"><h3 class="mb-3">Assign container</h3><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="container"><?= fld('Container no.', 'container_no', '', 'text', 'required maxlength="11" placeholder="MSKU1234567"') ?><div class="form-row"><?= sel('Type', 'type_code', container_types(), '40HC', null) ?><?= fld('Seal', 'seal_no', '', 'text', '', '', true) ?></div><button class="btn btn-secondary btn-sm">Assign</button></form></div><?php endif; ?>
</div></div>
<?php if ($canManage): modal_start('detModal', 'Consolidation details', 'lg'); ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="details"><div class="form-grid-2">
  <?= fld('Master B/L or MAWB no.', 'master_doc_no', $c['master_doc_no'], 'text', '', '', true) ?><?= sel('Carrier', 'carrier_id', partner_pairs(['shipping_line', 'airline']), $c['carrier_id'], '—', '', '', true) ?><?= fld('Vessel', 'vessel', $c['vessel'], 'text', '', '', true) ?><?= fld('Voyage', 'voyage', $c['voyage'], 'text', '', '', true) ?><?= fld('Flight no.', 'flight_no', $c['flight_no'], 'text', '', '', true) ?><?= sel('Cost allocation', 'alloc_method', ['cbm' => 'By CBM', 'kg' => 'By weight', 'equal' => 'Equal shares'], $c['alloc_method'], null) ?>
  <?= fld('ETD', 'etd', $c['etd'], 'date', '', '', true) ?><?= fld('ETA', 'eta', $c['eta'], 'date', '', '', true) ?><?= fld('Capacity (CBM)', 'capacity_cbm', $c['capacity_cbm'], 'number', 'step="0.1"', '', true) ?><?= fld('Capacity (kg)', 'capacity_kg', $c['capacity_kg'], 'number', 'step="1"', '', true) ?></div>
  <div class="callout">The master document and schedule are copied to every member shipment.</div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary">Save</button></div></form><?php modal_end();
modal_start('costModal', 'Add consolidation cost', 'sm'); ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="cost"><?= sel('Charge', 'charge_code_id', charge_code_pairs(), '', '— custom —', '', '', true) ?><?= fld('Description', 'description', '', 'text', 'required maxlength="200"') ?><?= sel('Supplier', 'partner_id', partner_pairs(), $c['carrier_id'], '—', '', '', true) ?><div class="form-row"><?= fld('Amount', 'amount', '', 'number', 'step="0.01" min="0" required') ?><?= sel('Currency', 'currency', rows_to_pairs(array_map(fn($k) => ['id' => $k, 'name' => $k], array_keys(currency_rates()))), 'USD', null) ?></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary">Add cost</button></div></form><?php modal_end(); endif; require __DIR__ . '/../includes/footer.php'; ?>
