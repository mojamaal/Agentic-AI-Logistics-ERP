<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$depts = ['sales' => 'Sales', 'operations' => 'Operations', 'documentation' => 'Documentation', 'customs' => 'Customs', 'transport' => 'Transport', 'warehouse' => 'Warehouse', 'accounts' => 'Accounts'];
crud_page([
    'table' => 'workflow_steps', 'entity' => 'workflow_step', 'title' => 'Import & export workflows', 'singular' => 'Step', 'icon' => 'workflow',
    'subtitle' => 'Each new job gets these milestones, with expected dates calculated from the booking date, ETD or ETA. Imports and exports have separate steps. Codes DEPARTED, ARRIVED, DELIVERED and CUSTOMS_CLEARED update the job status automatically. Changes apply to new jobs only.',
    'perm' => 'masterdata.manage', 'view_perm' => 'masterdata.manage', 'nav' => 'nav_master', 'order' => 't.direction, FIELD(t.mode, \'sea\',\'air\',\'road\',\'all\'), t.seq', 'can_delete' => true,
    'filters' => [['direction', 'Import & export', 't.direction', ['import' => 'Import', 'export' => 'Export']], ['mode', 'All modes', 't.mode', ['sea' => 'Sea', 'air' => 'Air', 'all' => 'Road / other']]],
    'columns' => [['direction', 'Flow', 'badge'], ['mode', 'Mode', 'text', 'fmt' => fn($r) => $r['mode'] === 'all' ? 'Road / other' : e(ucfirst($r['mode']))], ['seq', '#', 'num'], ['title', 'Milestone'], ['code', 'Code', 'mono'],
        ['dept', 'Department', 'text', 'fmt' => fn($r) => e(ucfirst($r['dept']))], ['anchor', 'Expected date', 'text', 'fmt' => fn($r) => e(strtoupper($r['anchor'] === 'booking' ? 'booking' : $r['anchor'])) . ' ' . ($r['offset_days'] >= 0 ? '+' : '') . (int) $r['offset_days'] . 'd'],
        ['customer_visible', 'Shown to customer', 'bool'], ['is_active', 'Active', 'bool']],
    'fields' => [
        ['name' => 'direction', 'label' => 'Flow', 'type' => 'select', 'options' => ['import' => 'Import', 'export' => 'Export'], 'required' => true],
        ['name' => 'mode', 'label' => 'Applies to', 'type' => 'select', 'options' => ['sea' => 'Sea freight', 'air' => 'Air freight', 'all' => 'Road / other'], 'required' => true],
        ['name' => 'seq', 'label' => 'Order (1 = first)', 'type' => 'number', 'step' => '1', 'required' => true], ['name' => 'title', 'label' => 'Milestone title', 'required' => true],
        ['name' => 'code', 'label' => 'Code', 'required' => true, 'hint' => 'UPPER_SNAKE_CASE, e.g. CARGO_RECEIVED'], ['name' => 'dept', 'label' => 'Responsible department', 'type' => 'select', 'options' => $depts, 'required' => true],
        ['name' => 'anchor', 'label' => 'Expected date based on', 'type' => 'select', 'options' => ['booking' => 'Booking date', 'etd' => 'ETD (departure)', 'eta' => 'ETA (arrival)'], 'required' => true],
        ['name' => 'offset_days', 'label' => 'Days from that date (− before, + after)', 'type' => 'number', 'step' => '1', 'required' => true],
        ['name' => 'customer_visible', 'label' => 'Show in the customer portal', 'type' => 'checkbox', 'default' => 1],
    ],
    'before_save' => function (&$v, $old) { $v['code'] = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '_', $v['code'])); $v['seq'] = max(1, (int) $v['seq']); $v['offset_days'] = (int) $v['offset_days']; return null; },
]);
