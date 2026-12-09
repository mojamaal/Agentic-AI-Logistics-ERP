<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('shipments.create');
$pdo = db(); $id = input_int($_GET, 'id'); $s = null; $errors = [];
if ($id) { $s = shipment_require($id); if (!can('shipments.edit')) deny_access(); }
$d = ['direction' => 'import', 'mode' => 'sea', 'shipment_type' => 'FCL', 'package_type' => 'Cartons', 'declared_currency' => 'USD'];
if (!$s && ($cid = input_int($_GET, 'customer_id'))) $d['customer_id'] = $cid;

if (is_post()) {
    verify_csrf();
    $mode = input($_POST, 'mode', 'sea'); $type = input($_POST, 'shipment_type', 'FCL');
    $h = ['customer_id' => input_int($_POST, 'customer_id'), 'direction' => input($_POST, 'direction', 'import'), 'mode' => $mode, 'shipment_type' => $type, 'incoterm' => input($_POST, 'incoterm') ?: null,
        'shipper_name' => input($_POST, 'shipper_name') ?: null, 'shipper_address' => input($_POST, 'shipper_address') ?: null, 'consignee_name' => input($_POST, 'consignee_name') ?: null, 'consignee_address' => input($_POST, 'consignee_address') ?: null, 'notify_party' => input($_POST, 'notify_party') ?: null,
        'origin_port_id' => input_int($_POST, 'origin_port_id') ?: null, 'dest_port_id' => input_int($_POST, 'dest_port_id') ?: null, 'place_of_receipt' => input($_POST, 'place_of_receipt') ?: null, 'place_of_delivery' => input($_POST, 'place_of_delivery') ?: null,
        'carrier_id' => input_int($_POST, 'carrier_id') ?: null, 'agent_id' => input_int($_POST, 'agent_id') ?: null, 'vessel' => input($_POST, 'vessel') ?: null, 'voyage' => input($_POST, 'voyage') ?: null, 'flight_no' => input($_POST, 'flight_no') ?: null, 'booking_ref' => input($_POST, 'booking_ref') ?: null,
        'cargo_desc' => input($_POST, 'cargo_desc') ?: null, 'hs_code' => input($_POST, 'hs_code') ?: null, 'marks' => input($_POST, 'marks') ?: null, 'packages' => input_int($_POST, 'packages'), 'package_type' => input($_POST, 'package_type', 'Cartons'),
        'gross_kg' => input_float($_POST, 'gross_kg'), 'volume_cbm' => input_float($_POST, 'volume_cbm'), 'declared_value' => input($_POST, 'declared_value') !== '' ? input_float($_POST, 'declared_value') : null, 'declared_currency' => input($_POST, 'declared_currency', 'USD'),
        'is_dg' => isset($_POST['is_dg']) ? 1 : 0, 'dg_class' => input($_POST, 'dg_class') ?: null, 'dg_un_no' => input($_POST, 'dg_un_no') ?: null, 'dg_packing_group' => input($_POST, 'dg_packing_group') ?: null, 'dg_shipping_name' => input($_POST, 'dg_shipping_name') ?: null,
        'cutoff_date' => input_date($_POST, 'cutoff_date'), 'etd' => input_date($_POST, 'etd'), 'eta' => input_date($_POST, 'eta'), 'delivery_due' => input_date($_POST, 'delivery_due'), 'owner_id' => input_int($_POST, 'owner_id') ?: null, 'branch_id' => input_int($_POST, 'branch_id') ?: null, 'notes' => input($_POST, 'notes') ?: null];
    if (!$h['customer_id']) $errors[] = 'Choose the customer.';
    if (!$h['origin_port_id'] || !$h['dest_port_id']) $errors[] = 'Choose the origin and destination.';
    if ($h['etd'] && $h['eta'] && $h['eta'] < $h['etd']) $errors[] = 'The ETA cannot be before the ETD.';
    if ($h['is_dg'] && (!$h['dg_un_no'] || !$h['dg_class'])) $errors[] = 'Dangerous goods need the UN number and hazard class.';
    if (!$errors) {
        try {
            if ($s) {
                $vol = volumetric_from_cbm($h['volume_cbm']); $ch = chargeable_for($mode, $type, $h['gross_kg'], $h['volume_cbm']);
                $cols = array_diff(array_keys($h), ['customer_id', 'direction', 'mode', 'shipment_type']);
                foreach ($cols as $c) if ((string) $s[$c] !== (string) ($h[$c] ?? '') && in_array($c, ['etd', 'eta', 'carrier_id', 'gross_kg', 'volume_cbm', 'packages', 'cargo_desc', 'consignee_name', 'shipper_name'])) log_change('shipment_update', $c, $s[$c], $h[$c], 'shipment', $id, $s['job_no']);
                $pdo->prepare('UPDATE shipments SET ' . implode(', ', array_map(fn($c) => "$c = :$c", $cols)) . ', volumetric_kg = :vol, chargeable_kg = :ch WHERE id = :id')->execute(array_intersect_key($h, array_flip($cols)) + ['vol' => $vol, 'ch' => $ch, 'id' => $id]);
                if ($h['is_dg'] && !$s['is_dg']) { $pdo->prepare("UPDATE shipments SET dg_status = 'pending' WHERE id = :i")->execute([':i' => $id]); approval_request('dg_shipment', 'shipment', $id, 'Dangerous goods: ' . $s['job_no'], ($h['dg_shipping_name'] ?? '') . ' · UN' . $h['dg_un_no'] . ' · class ' . $h['dg_class'], '/ops/shipment_view.php?id=' . $id); }
                if ((string) $s['etd'] !== (string) $h['etd'] || (string) $s['eta'] !== (string) $h['eta']) reschedule_milestones($id);
                flash('success', 'Shipment updated.');
            } else { $id = shipment_create($h); flash('success', 'Booking created — job ' . shipment_get($id)['job_no'] . '.'); }
            redirect('/ops/shipment_view.php?id=' . $id);
        } catch (RuntimeException $e) { $errors[] = $e->getMessage(); }
    }
    $s = array_merge($s ?? [], $h); $d = [];
}
$v = fn($k, $dd = '') => $s[$k] ?? $d[$k] ?? $dd;
$pageTitle = $id ? 'Edit ' . $s['job_no'] : 'New booking';
require __DIR__ . '/../includes/header.php';
page_header($id ? 'Edit ' . $s['job_no'] : 'New booking', $id ? 'Update the job file — documents and tracking use this information.' : 'Create a job directly. (If the customer accepted a quotation, convert it instead — everything is filled in for you.)', btn_link($id ? '/ops/shipment_view.php?id=' . $id : '/ops/shipments.php', 'Cancel'), [['Shipments', '/ops/shipments.php'], [$id ? $s['job_no'] : 'New booking', null]]);
foreach ($errors as $er) echo '<div class="alert alert-error">' . icon('alert-circle', 18) . '<span>' . e($er) . '</span></div>';
$agents = partner_pairs('agent'); $carriers = partner_pairs(['shipping_line', 'airline', 'trucking']);
?>
<form method="post"><?= csrf_field() ?>
<div class="grid grid-2 mb-4">
  <div class="card"><h3 class="mb-4">Customer & service</h3>
    <?= sel('Customer', 'customer_id', customer_pairs(), $v('customer_id'), 'Choose customer…', 'required' . ($id ? ' disabled' : '')) ?>
    <?php if ($id): ?><input type="hidden" name="customer_id" value="<?= (int) $s['customer_id'] ?>"><?php endif; ?>
    <div class="form-row"><div class="form-group"><label>Direction</label><?= seg('direction', directions(), $v('direction', 'import'), $id ? 'disabled' : '') ?></div><div class="form-group"><label>Mode</label><?= seg('mode', ['sea' => 'Sea', 'air' => 'Air', 'road' => 'Road'], $v('mode', 'sea'), $id ? 'disabled' : '') ?></div></div>
    <?php if ($id): ?><input type="hidden" name="direction" value="<?= e($s['direction']) ?>"><input type="hidden" name="mode" value="<?= e($s['mode']) ?>"><?php endif; ?>
    <div class="form-row"><?= sel('Shipment type', 'shipment_type', shipment_types(), $v('shipment_type'), null, $id ? 'disabled' : '') ?><?= sel('Incoterm', 'incoterm', incoterms(), $v('incoterm'), '—', '', '', true) ?></div>
    <?php if ($id): ?><input type="hidden" name="shipment_type" value="<?= e($s['shipment_type']) ?>"><?php endif; ?>
    <div class="form-row"><?= sel('Origin', 'origin_port_id', port_pairs(), $v('origin_port_id'), 'Choose…', 'required') ?><?= sel('Destination', 'dest_port_id', port_pairs(), $v('dest_port_id'), 'Choose…', 'required') ?></div>
    <div class="form-row"><?= fld('Place of receipt', 'place_of_receipt', $v('place_of_receipt'), 'text', '', '', true) ?><?= fld('Place of delivery', 'place_of_delivery', $v('place_of_delivery'), 'text', '', '', true) ?></div>
    <div class="form-row"><?= sel('Job owner', 'owner_id', user_pairs(['operations', 'ops_manager', 'sales', 'sales_manager']), $v('owner_id', current_user()['id'])) ?><?= sel('Branch', 'branch_id', branch_pairs(), $v('branch_id', current_user()['branch_id'] ?? ''), '—') ?></div></div>
  <div class="card"><h3 class="mb-4">Parties</h3>
    <?= fld('Shipper', 'shipper_name', $v('shipper_name'), 'text', 'maxlength="150"', 'Defaults to the customer for exports.', true) ?><?= fld('Shipper address', 'shipper_address', $v('shipper_address'), 'text', '', '', true) ?>
    <?= fld('Consignee', 'consignee_name', $v('consignee_name'), 'text', 'maxlength="150"', 'Defaults to the customer for imports.', true) ?><?= fld('Consignee address', 'consignee_address', $v('consignee_address'), 'text', '', '', true) ?>
    <?= fld('Notify party', 'notify_party', $v('notify_party'), 'text', '', '', true) ?>
    <?= sel('Overseas agent', 'agent_id', $agents, $v('agent_id'), '—', '', 'Origin agent for imports, destination agent for exports.', true) ?></div>
</div>
<div class="grid grid-2 mb-4">
  <div class="card"><h3 class="mb-4">Cargo</h3>
    <?= fld('Cargo description', 'cargo_desc', $v('cargo_desc'), 'text', 'maxlength="255" required') ?>
    <div class="form-row"><?= fld('HS code', 'hs_code', $v('hs_code'), 'text', '', '', true) ?><?= fld('Marks & numbers', 'marks', $v('marks'), 'text', '', '', true) ?></div>
    <div class="form-row"><?= fld('Packages', 'packages', $v('packages'), 'number', 'min="0"') ?><?= sel('Package type', 'package_type', package_types(), $v('package_type', 'Cartons'), null) ?></div>
    <div class="form-row"><?= fld('Gross weight (kg)', 'gross_kg', $v('gross_kg'), 'number', 'step="0.01" min="0"') ?><?= fld('Volume (CBM)', 'volume_cbm', $v('volume_cbm'), 'number', 'step="0.001" min="0"') ?></div>
    <div class="form-row"><?= fld('Declared value', 'declared_value', $v('declared_value'), 'number', 'step="0.01"', '', true) ?><?= sel('Currency', 'declared_currency', rows_to_pairs(array_map(fn($k) => ['id' => $k, 'name' => $k], array_keys(currency_rates()))), $v('declared_currency', 'USD'), null) ?></div>
    <label class="check mt-2"><input type="checkbox" name="is_dg" id="dgBox" <?= $v('is_dg') ? 'checked' : '' ?>> Dangerous goods</label>
    <div id="dgFields" class="mt-3" <?= $v('is_dg') ? '' : 'hidden' ?>><div class="callout warn mb-3">DG cargo cannot be loaded or handed to the carrier until the declaration is approved.</div>
      <div class="form-row"><?= fld('UN number', 'dg_un_no', $v('dg_un_no'), 'text', 'maxlength="10" placeholder="e.g. 3481"') ?><?= fld('Hazard class', 'dg_class', $v('dg_class'), 'text', 'maxlength="10" placeholder="e.g. 9"') ?></div><div class="form-row"><?= fld('Packing group', 'dg_packing_group', $v('dg_packing_group'), 'text', '', '', true) ?><?= fld('Proper shipping name', 'dg_shipping_name', $v('dg_shipping_name'), 'text') ?></div></div></div>
  <div class="card"><h3 class="mb-4">Carrier & schedule</h3>
    <?= sel('Carrier / airline', 'carrier_id', $carriers, $v('carrier_id'), '— to be confirmed —', '', '', true) ?>
    <div class="form-row"><?= fld('Vessel', 'vessel', $v('vessel'), 'text', '', 'Sea only', true) ?><?= fld('Voyage', 'voyage', $v('voyage'), 'text', '', '', true) ?></div>
    <div class="form-row"><?= fld('Flight no.', 'flight_no', $v('flight_no'), 'text', '', 'Air only', true) ?><?= fld('Carrier booking ref.', 'booking_ref', $v('booking_ref'), 'text', '', '', true) ?></div>
    <div class="form-row"><?= fld('ETD', 'etd', $v('etd'), 'date', '', '', true) ?><?= fld('ETA', 'eta', $v('eta'), 'date', '', '', true) ?></div>
    <div class="form-row"><?= fld('Cargo cut-off', 'cutoff_date', $v('cutoff_date'), 'date', '', '', true) ?><?= fld('Delivery due', 'delivery_due', $v('delivery_due'), 'date', '', '', true) ?></div>
    <?= fld('Notes', 'notes', $v('notes'), 'text', 'maxlength="500"', '', true) ?>
    <div class="callout">Milestone dates are calculated from the ETD / ETA — update them later and open milestones reschedule automatically.</div></div>
</div>
<div class="action-bar"><span class="text-muted text-sm"><?= $id ? '' : 'The job reference is generated automatically (IMP-/EXP-year-number) and the workflow milestones are created.' ?></span><button class="btn btn-primary btn-lg" type="submit"><?= icon('save', 16) ?> <?= $id ? 'Save changes' : 'Create booking' ?></button></div>
</form>
<script>document.getElementById('dgBox').addEventListener('change',function(){document.getElementById('dgFields').hidden=!this.checked;});</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
