<?php
require_once __DIR__ . '/../includes/bootstrap.php';
crud_page([
    'table' => 'ports', 'entity' => 'port', 'title' => 'Ports & airports', 'subtitle' => 'Seaports, airports and inland points used in rates, quotations and shipments.', 'singular' => 'Port', 'icon' => 'anchor',
    'perm' => 'masterdata.manage', 'view_perm' => 'masterdata.manage', 'nav' => 'nav_master', 'search' => ['t.code', 't.name', 't.country'], 'order' => 't.country, t.name',
    'filters' => [['type', 'All types', 't.port_type', ['seaport' => 'Seaport', 'airport' => 'Airport', 'inland' => 'Inland', 'city' => 'City']]],
    'columns' => [['code', 'Code', 'mono'], ['name', 'Name'], ['country', 'Country'], ['port_type', 'Type', 'badge'], ['is_active', 'Active', 'bool']],
    'fields' => [
        ['name' => 'code', 'label' => 'UN/LOCODE or IATA code', 'required' => true, 'hint' => 'e.g. LKCMB, CNCAN, CMB'],
        ['name' => 'name', 'label' => 'Name', 'required' => true], ['name' => 'country', 'label' => 'Country', 'required' => true],
        ['name' => 'port_type', 'label' => 'Type', 'type' => 'select', 'options' => ['seaport' => 'Seaport', 'airport' => 'Airport', 'inland' => 'Inland point / ICD', 'city' => 'City'], 'required' => true],
    ],
    'before_save' => function (&$v, $old) { $v['code'] = strtoupper($v['code']); return null; },
]);
