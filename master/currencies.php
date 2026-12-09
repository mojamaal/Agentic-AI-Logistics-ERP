<?php
require_once __DIR__ . '/../includes/bootstrap.php';
crud_page([
    'table' => 'currencies', 'pk' => 'code', 'entity' => 'currency', 'title' => 'Currencies & exchange rates', 'subtitle' => 'Rates are expressed as “1 unit of the currency = X in the base currency (' . base_currency() . ')”. Update them whenever the daily rate changes.',
    'singular' => 'Currency', 'icon' => 'coins', 'perm' => 'masterdata.manage', 'view_perm' => 'masterdata.manage', 'nav' => 'nav_master', 'order' => 't.is_base DESC, t.code', 'active_flag' => 'is_active',
    'columns' => [['code', 'Code', 'mono'], ['name', 'Name'], ['symbol', 'Symbol'], ['rate_to_base', 'Rate to ' . base_currency(), 'num', 'fmt' => fn($r) => $r['is_base'] ? '<span class="badge badge-info">Base</span>' : number_format((float) $r['rate_to_base'], 4)], ['updated_at', 'Updated', 'date']],
    'fields' => [
        ['name' => 'code', 'label' => 'ISO code', 'required' => true, 'readonly_edit' => true], ['name' => 'name', 'label' => 'Name', 'required' => true], ['name' => 'symbol', 'label' => 'Symbol', 'required' => true],
        ['name' => 'rate_to_base', 'label' => 'Rate to base currency', 'type' => 'number', 'step' => '0.0001', 'required' => true],
    ],
    'before_save' => function (&$v, $old) { $v['code'] = strtoupper($v['code']); if ((float) $v['rate_to_base'] <= 0) return 'The rate must be greater than zero.'; if ($old && $old['is_base'] && abs((float) $v['rate_to_base'] - 1) > 0.0001) return 'The base currency rate is always 1.'; return null; },
]);
