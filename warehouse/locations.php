<?php
require_once __DIR__ . '/../includes/bootstrap.php';
crud_page([
    'table' => 'warehouse_locations', 'entity' => 'warehouse_location', 'title' => 'Warehouse locations', 'subtitle' => 'Racks, bins and zones inside each warehouse — used when cargo is received and moved.', 'singular' => 'Location', 'icon' => 'map-pin',
    'perm' => 'warehouse.manage', 'view_perm' => 'warehouse.view', 'nav' => 'nav_warehouse', 'search' => ['t.code', 't.zone'], 'order' => 'w.name, t.code', 'select' => 't.*, w.name AS warehouse, (SELECT COUNT(*) FROM cargo_receipts r WHERE r.location_id = t.id AND r.status IN (\'in_storage\',\'partial\')) AS lots', 'from' => '`warehouse_locations` t JOIN warehouses w ON w.id = t.warehouse_id',
    'filters' => [['warehouse', 'All warehouses', 't.warehouse_id', fn() => partner_pairs_wh()]],
    'columns' => [['warehouse', 'Warehouse'], ['code', 'Location', 'mono'], ['zone', 'Zone'], ['capacity_cbm', 'Capacity (CBM)', 'num'], ['lots', 'Lots stored', 'num'], ['is_active', 'Active', 'bool']],
    'fields' => [['name' => 'warehouse_id', 'label' => 'Warehouse', 'type' => 'select', 'options' => fn() => partner_pairs_wh(), 'required' => true], ['name' => 'code', 'label' => 'Location code', 'required' => true, 'hint' => 'e.g. A-01-02'], ['name' => 'zone', 'label' => 'Zone'], ['name' => 'capacity_cbm', 'label' => 'Capacity (CBM)', 'type' => 'number', 'step' => '0.1']],
    'before_save' => function (&$v, $old) { $v['code'] = strtoupper($v['code']); return null; },
]);
function partner_pairs_wh(): array { return rows_to_pairs(db()->query('SELECT id, name FROM warehouses WHERE is_active = 1 ORDER BY name')->fetchAll()); }
