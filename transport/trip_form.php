<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('transport.manage');
$pdo = db(); $id = input_int($_GET, 'id'); $t = null; $errors = [];
if ($id) { $s = $pdo->prepare('SELECT * FROM transport_jobs WHERE id = :i'); $s->execute([':i' => $id]); $t = $s->fetch(); if (!$t) { flash('error', 'Trip not found.'); redirect('/transport/trips.php'); } if (in_array($t['status'], ['delivered', 'cancelled'])) { flash('warning', 'This trip is finished and cannot be edited.'); redirect('/transport/trip_view.php?id=' . $id); } }
$shipId = input_int($_GET, 'shipment_id') ?: (int) ($t['shipment_id'] ?? 0); $sh = $shipId ? shipment_get($shipId) : null;
if (!$t && $sh) { $imp = $sh['direction'] === 'import'; $t = ['shipment_id' => $shipId, 'trip_type' => $imp ? 'delivery' : 'pickup', 'cargo_desc' => $sh['cargo_desc'], 'packages' => $sh['packages'], 'pickup_address' => $imp ? ($sh['dest_name'] . ' port / terminal') : ($sh['shipper_address'] ?: $sh['shipper_name']), 'delivery_address' => $imp ? ($sh['consignee_address'] ?: $sh['consignee_name']) : 'CFS / ' . $sh['origin_name'], 'cost_currency' => 'LKR']; }
if (is_post()) {
    verify_csrf();
    $d = ['shipment_id' => input_int($_POST, 'shipment_id') ?: null, 'trip_type' => input($_POST, 'trip_type', 'delivery'), 'vehicle_id' => input_int($_POST, 'vehicle_id') ?: null, 'driver_id' => input_int($_POST, 'driver_id') ?: null, 'partner_id' => input_int($_POST, 'partner_id') ?: null, 'container_id' => input_int($_POST, 'container_id') ?: null,
        'pickup_address' => input($_POST, 'pickup_address') ?: null, 'delivery_address' => input($_POST, 'delivery_address') ?: null, 'scheduled_at' => input($_POST, 'scheduled_at') ? str_replace('T', ' ', input($_POST, 'scheduled_at')) . ':00' : null, 'cargo_desc' => input($_POST, 'cargo_desc') ?: null,
        'packages' => input_int($_POST, 'packages') ?: null, 'distance_km' => input_float($_POST, 'distance_km') ?: null, 'cost_amount' => input_float($_POST, 'cost_amount'), 'cost_currency' => input($_POST, 'cost_currency', 'LKR'), 'notes' => input($_POST, 'notes') ?: null];
    if (!$d['pickup_address'] || !$d['delivery_address']) $errors[] = 'Enter the pickup and delivery addresses.';
    if (!$d['scheduled_at']) $errors[] = 'Choose the scheduled pickup date and time.';
    if (!$d['vehicle_id'] && !$d['partner_id']) $errors[] = 'Assign one of our vehicles or an outsourced haulier.';
    if ($d['vehicle_id']) {
        $v = $pdo->query('SELECT * FROM vehicles WHERE id = ' . (int) $d['vehicle_id'])->fetch();
        if ($v && in_array($v['status'], ['maintenance', 'inactive'])) $errors[] = 'Vehicle ' . $v['reg_no'] . ' is ' . $v['status'] . '.';
        if ($v && $d['scheduled_at']) { if (($v['insurance_expiry'] && $v['insurance_expiry'] < substr($d['scheduled_at'], 0, 10)) || ($v['licence_expiry'] && $v['licence_expiry'] < substr($d['scheduled_at'], 0, 10))) $errors[] = 'Vehicle ' . $v['reg_no'] . ' has expired insurance or revenue licence on that date.'; }
        $clash = $pdo->prepare("SELECT trip_no FROM transport_jobs WHERE vehicle_id = :v AND status IN ('planned','assigned','in_transit') AND DATE(scheduled_at) = :d AND id <> :i LIMIT 1"); $clash->execute([':v' => $d['vehicle_id'], ':d' => substr((string) $d['scheduled_at'], 0, 10), ':i' => $id]); if ($cn = $clash->fetchColumn()) $errors[] = 'That vehicle is already on trip ' . $cn . ' that day.';
    }
    if ($d['driver_id']) { $dr = $pdo->query('SELECT * FROM drivers WHERE id = ' . (int) $d['driver_id'])->fetch(); if ($dr && $dr['licence_expiry'] && $dr['licence_expiry'] < substr((string) $d['scheduled_at'], 0, 10)) $errors[] = 'The driver’s licence expires before the trip date.'; }
    if (!$errors) {
        $status = ($d['vehicle_id'] && $d['driver_id']) || $d['partner_id'] ? 'assigned' : 'planned';
        if ($id) { $pdo->prepare('UPDATE transport_jobs SET shipment_id=:shipment_id, trip_type=:trip_type, vehicle_id=:vehicle_id, driver_id=:driver_id, partner_id=:partner_id, container_id=:container_id, pickup_address=:pickup_address, delivery_address=:delivery_address, scheduled_at=:scheduled_at, cargo_desc=:cargo_desc, packages=:packages, distance_km=:distance_km, cost_amount=:cost_amount, cost_currency=:cost_currency, notes=:notes, status=IF(status IN (\'planned\',\'assigned\'), :st, status) WHERE id=:id')->execute($d + ['st' => $status, 'id' => $id]); log_activity('trip_update', 'Trip ' . $t['trip_no'] . ' updated', 'trip', $id); }
        else { $no = next_no('trip', 'TRP'); $n = array_keys($d); $pdo->prepare('INSERT INTO transport_jobs (trip_no, status, branch_id, created_by, ' . implode(',', $n) . ') VALUES (:__no, :__st, :__b, :__u, ' . implode(',', array_map(fn($x) => ':' . $x, $n)) . ')')->execute($d + ['__no' => $no, '__st' => $status, '__b' => current_user()['branch_id'] ?? null, '__u' => current_user()['id']]); $id = (int) $pdo->lastInsertId(); log_activity('trip_create', "Trip $no scheduled", 'trip', $id); }
        flash('success', 'Trip saved.'); redirect('/transport/trip_view.php?id=' . $id);
    }
    $t = array_merge($t ?? [], $d);
}
$v = fn($k, $dflt = '') => $t[$k] ?? $dflt;
$vehicles = rows_to_pairs($pdo->query("SELECT id, CONCAT(reg_no, ' · ', vehicle_type, ' · ', COALESCE(capacity_kg,0), ' kg', IF(status <> 'available', CONCAT(' (', status, ')'), '')) AS name FROM vehicles WHERE status <> 'inactive' ORDER BY reg_no")->fetchAll());
$drivers = rows_to_pairs($pdo->query("SELECT id, name FROM drivers WHERE status = 'active' ORDER BY name")->fetchAll());
$shipments = rows_to_pairs($pdo->query("SELECT s.id, CONCAT(s.job_no, ' · ', c.name) AS name FROM shipments s JOIN customers c ON c.id = s.customer_id WHERE s.status NOT IN ('closed','cancelled') ORDER BY s.id DESC LIMIT 150")->fetchAll());
$pageTitle = $id ? 'Edit trip' : 'New trip';
require __DIR__ . '/../includes/header.php';
page_header($id ? 'Edit trip ' . $t['trip_no'] : 'New trip', 'Assign a truck and driver to a job and schedule the pickup. Expiring insurance / licences and double-bookings are caught for you.', btn_link($id ? '/transport/trip_view.php?id=' . $id : '/transport/trips.php', 'Cancel'), [['Trips', '/transport/trips.php'], [$id ? $t['trip_no'] : 'New', null]]);
foreach ($errors as $er) echo '<div class="alert alert-error">' . icon('alert-circle', 18) . '<span>' . e($er) . '</span></div>';
?>
<form method="post"><?= csrf_field() ?><div class="grid grid-2 mb-4">
  <div class="card"><h3 class="mb-4">What & where</h3><?= sel('Shipment / job', 'shipment_id', $shipments, $v('shipment_id'), '— not linked to a job —', '', '', true) ?>
    <div class="form-row"><?= sel('Trip type', 'trip_type', ['pickup' => 'Pick-up from customer', 'port_haulage' => 'Port haulage', 'delivery' => 'Delivery to consignee', 'transfer' => 'Transfer'], $v('trip_type', 'delivery'), null) ?><?= fld('Scheduled pickup', 'scheduled_at', $v('scheduled_at') ? date('Y-m-d\TH:i', strtotime($v('scheduled_at'))) : date('Y-m-d\T08:00', strtotime(app_today() . ' +1 day')), 'datetime-local', 'required') ?></div>
    <?= fld('Pickup address', 'pickup_address', $v('pickup_address'), 'text', 'required maxlength="255"') ?><?= fld('Delivery address', 'delivery_address', $v('delivery_address'), 'text', 'required maxlength="255"') ?>
    <?= fld('Cargo', 'cargo_desc', $v('cargo_desc'), 'text', 'maxlength="200"', '', true) ?><div class="form-row"><?= fld('Packages', 'packages', $v('packages'), 'number', '', '', true) ?><?= fld('Distance (km)', 'distance_km', $v('distance_km'), 'number', 'step="0.1"', '', true) ?></div></div>
  <div class="card"><h3 class="mb-4">Vehicle, driver & cost</h3><?= sel('Our vehicle', 'vehicle_id', $vehicles, $v('vehicle_id'), '— none / outsourced —', '', '', true) ?><?= sel('Driver', 'driver_id', $drivers, $v('driver_id'), '—', '', '', true) ?>
    <?= sel('…or outsourced haulier', 'partner_id', partner_pairs('trucking'), $v('partner_id'), '—', '', 'Use a third-party transporter when no own vehicle is available.', true) ?>
    <div class="form-row"><?= fld('Trip cost', 'cost_amount', $v('cost_amount', 0), 'number', 'step="0.01" min="0"', 'Posted to the job cost sheet when the trip is delivered.') ?><?= sel('Currency', 'cost_currency', rows_to_pairs(array_map(fn($k) => ['id' => $k, 'name' => $k], array_keys(currency_rates()))), $v('cost_currency', 'LKR'), null) ?></div>
    <?= fld('Notes', 'notes', $v('notes'), 'text', 'maxlength="255"', '', true) ?></div></div>
<div class="action-bar"><span class="text-muted text-sm"></span><button class="btn btn-primary btn-lg" type="submit"><?= icon('save', 16) ?> Save trip</button></div></form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
