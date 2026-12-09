<?php
require_once __DIR__ . '/../includes/bootstrap.php';
crud_page([
    'table' => 'tax_codes', 'entity' => 'tax_code', 'title' => 'Tax codes', 'subtitle' => 'Tax rates applied to charges. Keep these in line with current Sri Lankan tax rules — rates are configurable, nothing is hard-coded.', 'singular' => 'Tax code', 'icon' => 'percent',
    'perm' => 'masterdata.manage', 'view_perm' => 'masterdata.manage', 'nav' => 'nav_master', 'order' => 't.code',
    'columns' => [['code', 'Code', 'mono'], ['name', 'Name'], ['rate', 'Rate %', 'num', 'fmt' => fn($r) => number_format((float) $r['rate'], 2) . '%'], ['is_active', 'Active', 'bool']],
    'fields' => [['name' => 'code', 'label' => 'Code', 'required' => true], ['name' => 'name', 'label' => 'Name', 'required' => true], ['name' => 'rate', 'label' => 'Rate (%)', 'type' => 'number', 'step' => '0.01', 'required' => true]],
    'before_save' => function (&$v, $old) { $v['code'] = strtoupper($v['code']); return ($v['rate'] < 0 || $v['rate'] > 100) ? 'Rate must be between 0 and 100.' : null; },
]);
