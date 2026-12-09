<?php
require_once __DIR__ . '/../includes/bootstrap.php';
crud_page([
    'table' => 'charge_codes', 'entity' => 'charge_code', 'title' => 'Charge codes', 'subtitle' => 'The standard charges used on quotations, job cost sheets and invoices — each posts to its own revenue and cost account.', 'singular' => 'Charge code', 'icon' => 'list',
    'perm' => 'masterdata.manage', 'view_perm' => 'masterdata.manage', 'nav' => 'nav_master', 'search' => ['t.code', 't.name'], 'order' => 't.category, t.code',
    'select' => 't.*, tc.code AS tax_code', 'from' => '`charge_codes` t LEFT JOIN tax_codes tc ON tc.id = t.tax_code_id',
    'filters' => [['category', 'All categories', 't.category', 'charge_categories']],
    'columns' => [['code', 'Code', 'mono'], ['name', 'Charge'], ['category', 'Category', 'text', 'fmt' => fn($r) => e(charge_categories()[$r['category']] ?? $r['category'])], ['basis', 'Basis', 'text', 'fmt' => fn($r) => e(charge_bases()[$r['basis']] ?? $r['basis'])],
        ['tax_code', 'Tax'], ['rev_account', 'Revenue a/c', 'mono'], ['cost_account', 'Cost a/c', 'mono'], ['is_active', 'Active', 'bool']],
    'fields' => [
        ['name' => 'code', 'label' => 'Code', 'required' => true], ['name' => 'name', 'label' => 'Charge name', 'required' => true],
        ['name' => 'category', 'label' => 'Category', 'type' => 'select', 'options' => 'charge_categories', 'required' => true], ['name' => 'basis', 'label' => 'Default basis', 'type' => 'select', 'options' => 'charge_bases', 'required' => true],
        ['name' => 'tax_code_id', 'label' => 'Default tax', 'type' => 'select', 'options' => fn() => rows_to_pairs(db()->query('SELECT id, CONCAT(code, " – ", name) name FROM tax_codes WHERE is_active = 1')->fetchAll()), 'hint' => 'Disbursements carry no tax.'],
        ['name' => 'rev_account', 'label' => 'Revenue account', 'type' => 'select', 'options' => fn() => rows_to_pairs(db()->query("SELECT code id, CONCAT(code, ' · ', name) name FROM accounts WHERE type = 'revenue' OR code = '1150' ORDER BY code")->fetchAll()), 'required' => true],
        ['name' => 'cost_account', 'label' => 'Cost account', 'type' => 'select', 'options' => fn() => rows_to_pairs(db()->query("SELECT code id, CONCAT(code, ' · ', name) name FROM accounts WHERE type = 'cogs' OR code = '1150' ORDER BY code")->fetchAll()), 'required' => true],
    ],
    'before_save' => function (&$v, $old) { $v['code'] = strtoupper($v['code']); return null; },
]);
