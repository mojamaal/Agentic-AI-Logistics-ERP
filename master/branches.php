<?php
require_once __DIR__ . '/../includes/bootstrap.php';
crud_page([
    'table' => 'branches', 'entity' => 'branch', 'title' => 'Branches', 'subtitle' => 'Offices and locations. Branch staff see their own branch’s jobs; managers see all branches.', 'singular' => 'Branch', 'icon' => 'building-2',
    'perm' => 'masterdata.manage', 'view_perm' => 'masterdata.manage', 'nav' => 'nav_master', 'order' => 't.id',
    'select' => 't.*, (SELECT COUNT(*) FROM shipments s WHERE s.branch_id = t.id) jobs, (SELECT COUNT(*) FROM users u WHERE u.branch_id = t.id AND u.is_active = 1) staff',
    'columns' => [['code', 'Code', 'mono'], ['name', 'Branch'], ['city', 'City'], ['phone', 'Phone'], ['staff', 'Staff', 'num'], ['jobs', 'Jobs', 'num'], ['is_active', 'Active', 'bool']],
    'fields' => [['name' => 'code', 'label' => 'Code', 'required' => true], ['name' => 'name', 'label' => 'Name', 'required' => true], ['name' => 'city', 'label' => 'City'], ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel'], ['name' => 'address', 'label' => 'Address', 'col' => 2]],
    'before_save' => function (&$v, $old) { $v['code'] = strtoupper($v['code']); return null; },
]);
