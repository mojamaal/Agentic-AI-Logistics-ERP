<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$exp = fn($d) => !$d ? '<span class="text-muted">—</span>' : (strtotime($d) < strtotime(app_today()) ? '<span class="badge badge-error">Expired ' . e(fmt_date($d)) . '</span>' : (strtotime($d) < strtotime(app_today() . ' +30 days') ? '<span class="badge badge-warning">' . e(fmt_date($d)) . '</span>' : e(fmt_date($d))));
crud_page([
    'table' => 'drivers', 'entity' => 'driver', 'title' => 'Fleet — drivers', 'subtitle' => 'Driver details, licence validity and assignments.', 'singular' => 'Driver', 'icon' => 'id-card',
    'perm' => 'fleet.manage', 'view_perm' => 'transport.view', 'nav' => 'nav_transport', 'active_flag' => null, 'search' => ['t.name', 't.licence_no', 't.phone'], 'order' => 't.name',
    'select' => 't.*, (SELECT COUNT(*) FROM transport_jobs j WHERE j.driver_id = t.id AND j.status = \'delivered\') AS trips, (SELECT COUNT(*) FROM transport_jobs j WHERE j.driver_id = t.id AND j.status IN (\'assigned\',\'in_transit\')) AS open_trips',
    'filters' => [['status', 'All statuses', 't.status', ['active' => 'Active', 'on_leave' => 'On leave', 'inactive' => 'Inactive']]],
    'columns' => [['name', 'Driver', 'text', 'fmt' => fn($r) => '<span class="strong">' . e($r['name']) . '</span><div class="cell-sub">' . e($r['phone']) . '</div>'], ['licence_no', 'Licence', 'text', 'fmt' => fn($r) => '<span class="mono">' . e($r['licence_no']) . '</span><div class="cell-sub">' . e($r['licence_class']) . '</div>'],
        ['licence_expiry', 'Licence expiry', 'text', 'fmt' => fn($r) => $exp($r['licence_expiry'])], ['employment', 'Employment', 'text', 'fmt' => fn($r) => ucfirst($r['employment'])], ['status', 'Status', 'badge'], ['open_trips', 'Open trips', 'num'], ['trips', 'Completed', 'num']],
    'fields' => [['name' => 'name', 'label' => 'Full name', 'required' => true], ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel'], ['name' => 'nic', 'label' => 'NIC'], ['name' => 'licence_no', 'label' => 'Driving licence no.'], ['name' => 'licence_class', 'label' => 'Licence class', 'hint' => 'e.g. C1, CE, B'],
        ['name' => 'licence_expiry', 'label' => 'Licence expiry', 'type' => 'date'], ['name' => 'employment', 'label' => 'Employment', 'type' => 'select', 'options' => ['employee' => 'Employee', 'contract' => 'Contract'], 'required' => true],
        ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['active' => 'Active', 'on_leave' => 'On leave', 'inactive' => 'Inactive'], 'required' => true]],
]);
