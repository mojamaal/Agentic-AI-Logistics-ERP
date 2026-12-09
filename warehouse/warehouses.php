<?php
require_once __DIR__ . '/../includes/bootstrap.php';
crud_page([
    'table' => 'warehouses', 'entity' => 'warehouse', 'title' => 'Warehouses & CFS', 'subtitle' => 'Storage sites for customer cargo. <a class="link" href="' . e(app_url('/warehouse/locations.php')) . '">Manage rack / bin locations →</a>', 'singular' => 'Warehouse', 'icon' => 'warehouse',
    'perm' => 'warehouse.manage', 'view_perm' => 'warehouse.view', 'nav' => 'nav_warehouse', 'search' => ['t.code', 't.name'], 'order' => 't.name',
    'select' => 't.*, b.name AS branch, (SELECT COALESCE(SUM(r.volume_cbm * r.packages_on_hand / NULLIF(r.packages,0)),0) FROM cargo_receipts r WHERE r.warehouse_id = t.id AND r.status IN (\'in_storage\',\'partial\')) AS used_cbm, (SELECT COUNT(*) FROM cargo_receipts r WHERE r.warehouse_id = t.id AND r.status IN (\'in_storage\',\'partial\')) AS lots',
    'from' => '`warehouses` t LEFT JOIN branches b ON b.id = t.branch_id',
    'columns' => [['code', 'Code', 'mono'], ['name', 'Name'], ['wh_type', 'Type', 'text', 'fmt' => fn($r) => e(['warehouse' => 'Warehouse', 'cfs' => 'Container freight station', 'yard' => 'Yard'][$r['wh_type']])], ['branch', 'Branch'], ['lots', 'Lots in storage', 'num'],
        ['capacity_cbm', 'Utilisation', 'text', 'fmt' => fn($r) => $r['capacity_cbm'] > 0 ? '<div class="text-sm">' . number_format((float) $r['used_cbm'], 1) . ' / ' . number_format((float) $r['capacity_cbm'], 0) . ' CBM</div><div class="cap-bar mt-1"><span style="width:' . min(100, round($r['used_cbm'] / $r['capacity_cbm'] * 100)) . '%"></span></div>' : '—'], ['is_active', 'Active', 'bool']],
    'fields' => [['name' => 'code', 'label' => 'Code', 'required' => true], ['name' => 'name', 'label' => 'Name', 'required' => true], ['name' => 'wh_type', 'label' => 'Type', 'type' => 'select', 'options' => ['warehouse' => 'Warehouse', 'cfs' => 'Container freight station (CFS)', 'yard' => 'Yard'], 'required' => true],
        ['name' => 'branch_id', 'label' => 'Branch', 'type' => 'select', 'options' => 'branch_pairs'], ['name' => 'capacity_cbm', 'label' => 'Capacity (CBM)', 'type' => 'number', 'step' => '1'], ['name' => 'address', 'label' => 'Address', 'col' => 2]],
    'before_save' => function (&$v, $old) { $v['code'] = strtoupper($v['code']); return null; },
]);
