<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$exp = fn($d) => !$d ? '<span class="text-muted">—</span>' : (strtotime($d) < strtotime(app_today()) ? '<span class="badge badge-error">Expired ' . e(fmt_date($d)) . '</span>' : (strtotime($d) < strtotime(app_today() . ' +30 days') ? '<span class="badge badge-warning">' . e(fmt_date($d)) . '</span>' : e(fmt_date($d))));
crud_page([
    'table' => 'vehicles', 'entity' => 'vehicle', 'title' => 'Fleet — vehicles', 'subtitle' => 'Own and third-party vehicles with capacity, availability and insurance / licence expiry.', 'singular' => 'Vehicle', 'icon' => 'car',
    'perm' => 'fleet.manage', 'view_perm' => 'transport.view', 'nav' => 'nav_transport', 'active_flag' => null, 'search' => ['t.reg_no', 't.make_model', 't.vehicle_type'], 'order' => 't.reg_no',
    'select' => 't.*, pa.name AS haulier, (SELECT COUNT(*) FROM transport_jobs j WHERE j.vehicle_id = t.id AND j.status = \'delivered\') AS trips', 'from' => '`vehicles` t LEFT JOIN partners pa ON pa.id = t.partner_id',
    'filters' => [['status', 'All statuses', 't.status', ['available' => 'Available', 'on_trip' => 'On trip', 'maintenance' => 'Maintenance', 'inactive' => 'Inactive']], ['ownership', 'Own & third-party', 't.ownership', ['own' => 'Own', 'third_party' => 'Third party']]],
    'columns' => [['reg_no', 'Vehicle', 'text', 'fmt' => fn($r) => '<a class="link strong" href="' . e(app_url('/transport/vehicle_view.php?id=' . $r['id'])) . '">' . e($r['reg_no']) . '</a><div class="cell-sub">' . e($r['vehicle_type'] . ' · ' . $r['make_model']) . '</div>'],
        ['capacity_kg', 'Capacity', 'text', 'fmt' => fn($r) => number_format((float) $r['capacity_kg']) . ' kg' . ($r['capacity_cbm'] ? ' · ' . (float) $r['capacity_cbm'] . ' CBM' : '')], ['ownership', 'Ownership', 'text', 'fmt' => fn($r) => $r['ownership'] === 'own' ? 'Own' : e($r['haulier'] ?: 'Third party')],
        ['status', 'Status', 'badge'], ['insurance_expiry', 'Insurance', 'text', 'fmt' => fn($r) => $exp($r['insurance_expiry'])], ['licence_expiry', 'Revenue licence', 'text', 'fmt' => fn($r) => $exp($r['licence_expiry'])], ['trips', 'Trips', 'num']],
    'fields' => [
        ['name' => 'reg_no', 'label' => 'Registration no.', 'required' => true], ['name' => 'vehicle_type', 'label' => 'Vehicle type', 'type' => 'select', 'options' => ['Lorry' => 'Lorry', 'Prime mover + trailer' => 'Prime mover + trailer', 'Container carrier' => 'Container carrier', 'Cab / van' => 'Cab / van', 'Pickup' => 'Pickup', 'Forklift' => 'Forklift'], 'required' => true],
        ['name' => 'make_model', 'label' => 'Make & model'], ['name' => 'ownership', 'label' => 'Ownership', 'type' => 'select', 'options' => ['own' => 'Own fleet', 'third_party' => 'Third-party'], 'required' => true],
        ['name' => 'partner_id', 'label' => 'Haulier (third-party)', 'type' => 'select', 'options' => fn() => partner_pairs('trucking')], ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['available' => 'Available', 'on_trip' => 'On trip', 'maintenance' => 'In maintenance', 'inactive' => 'Inactive'], 'required' => true],
        ['name' => 'capacity_kg', 'label' => 'Capacity (kg)', 'type' => 'number', 'step' => '1'], ['name' => 'capacity_cbm', 'label' => 'Capacity (CBM)', 'type' => 'number', 'step' => '0.1'], ['name' => 'odometer', 'label' => 'Odometer (km)', 'type' => 'number', 'step' => '1'], ['name' => 'insurance_no', 'label' => 'Insurance policy no.'],
        ['name' => 'insurance_expiry', 'label' => 'Insurance expiry', 'type' => 'date'], ['name' => 'licence_expiry', 'label' => 'Revenue licence expiry', 'type' => 'date'], ['name' => 'emission_expiry', 'label' => 'Emission test expiry', 'type' => 'date'], ['name' => 'branch_id', 'label' => 'Branch', 'type' => 'select', 'options' => 'branch_pairs'],
    ],
    'before_save' => function (&$v, $old) { $v['reg_no'] = strtoupper($v['reg_no']); if ($v['ownership'] === 'own') $v['partner_id'] = null; return null; },
]);
