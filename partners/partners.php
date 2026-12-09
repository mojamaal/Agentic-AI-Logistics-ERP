<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$stars = fn($n) => $n ? str_repeat('★', (int) $n) . '<span class="text-muted">' . str_repeat('★', 5 - (int) $n) . '</span>' : '<span class="text-muted">—</span>';
crud_page([
    'table' => 'partners', 'entity' => 'partner', 'title' => 'Carriers, agents & suppliers', 'subtitle' => 'Shipping lines, airlines, overseas agents, hauliers, terminals, brokers and other suppliers — with payment terms, bank details and what we owe.', 'singular' => 'Partner', 'icon' => 'handshake',
    'perm' => 'partners.manage', 'view_perm' => 'partners.view', 'nav' => 'nav_partners', 'search' => ['t.name', 't.code', 't.country', 't.contact_person', 't.services'], 'order' => 't.partner_type, t.name',
    'select' => 't.*, (SELECT COALESCE(SUM((b.total - b.paid) * b.exchange_rate),0) FROM supplier_bills b WHERE b.partner_id = t.id AND b.status IN (\'approved\',\'partial\')) AS owed, (SELECT COUNT(*) FROM shipments s WHERE s.agent_id = t.id OR s.carrier_id = t.id) AS jobs',
    'filters' => [['type', 'All types', 't.partner_type', 'partner_types'], ['country', 'All countries', 't.country', fn() => array_column(db()->query('SELECT DISTINCT country FROM partners WHERE country IS NOT NULL ORDER BY 1')->fetchAll(), 'country', 'country')]],
    'columns' => [['name', 'Partner', 'text', 'fmt' => fn($r) => '<a class="strong link" href="' . e(app_url('/partners/partner_view.php?id=' . $r['id'])) . '">' . e($r['name']) . '</a><div class="cell-sub"><span class="mono">' . e($r['code']) . '</span> · ' . e($r['contact_person']) . '</div>'],
        ['partner_type', 'Type', 'text', 'fmt' => fn($r) => e(partner_types()[$r['partner_type']] ?? $r['partner_type'])], ['country', 'Location', 'text', 'fmt' => fn($r) => e(trim($r['city'] . ', ' . $r['country'], ', '))], ['payment_terms_days', 'Terms', 'text', 'fmt' => fn($r) => (int) $r['payment_terms_days'] . ' days · ' . e($r['currency'])],
        ['rating', 'Performance', 'text', 'fmt' => fn($r) => $stars($r['rating'])], ['jobs', 'Jobs', 'num'], ['owed', 'We owe', 'text', 'fmt' => fn($r) => $r['owed'] > 0.005 ? '<span class="strong">' . format_money($r['owed']) . '</span>' : '<span class="text-muted">—</span>'], ['is_active', 'Active', 'bool']],
    'fields' => [
        ['name' => 'code', 'label' => 'Code', 'required' => true, 'hint' => 'Short unique code, e.g. MAEU, GZ-AGENT'], ['name' => 'name', 'label' => 'Company name', 'required' => true], ['name' => 'partner_type', 'label' => 'Type', 'type' => 'select', 'options' => 'partner_types', 'required' => true],
        ['name' => 'country', 'label' => 'Country'], ['name' => 'city', 'label' => 'City'], ['name' => 'contact_person', 'label' => 'Contact person'], ['name' => 'email', 'label' => 'E-mail', 'type' => 'email'], ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel'],
        ['name' => 'services', 'label' => 'Services offered', 'col' => 2, 'hint' => 'e.g. Cargo collection, consolidation, export customs, warehousing'], ['name' => 'payment_terms_days', 'label' => 'Payment terms (days)', 'type' => 'number', 'step' => '1'],
        ['name' => 'currency', 'label' => 'Billing currency', 'type' => 'select', 'options' => fn() => rows_to_pairs(array_map(fn($k) => ['id' => $k, 'name' => $k], array_keys(currency_rates()))), 'required' => true],
        ['name' => 'rating', 'label' => 'Performance rating (1–5)', 'type' => 'select', 'options' => [1 => '1 – poor', 2 => '2', 3 => '3 – average', 4 => '4', 5 => '5 – excellent']], ['name' => 'address', 'label' => 'Address', 'col' => 2], ['name' => 'bank_details', 'label' => 'Bank details', 'type' => 'textarea'], ['name' => 'notes', 'label' => 'Notes', 'col' => 2],
    ],
    'before_save' => function (&$v, $old) { $v['code'] = strtoupper($v['code']); return null; },
]);
