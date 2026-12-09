<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
header('Content-Type: application/json');
$q = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($q) < 2) { echo json_encode([]); exit; }
$pdo = db(); $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%'; $out = [];
$run = function (string $sql, array $p) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(); };

if (can('shipments.view')) {
    $sp = []; $sc = shipment_scope($sp, 's');
    $rows = $run("SELECT DISTINCT s.id, s.job_no, s.status, s.booking_ref, s.master_doc_no, s.house_doc_no, c.name FROM shipments s JOIN customers c ON c.id = s.customer_id
        LEFT JOIN shipment_containers sc ON sc.shipment_id = s.id LEFT JOIN containers ct ON ct.id = sc.container_id
        WHERE (s.job_no LIKE :q1 OR s.booking_ref LIKE :q2 OR s.master_doc_no LIKE :q3 OR s.house_doc_no LIKE :q4 OR s.consignee_name LIKE :q5 OR s.shipper_name LIKE :q6 OR s.cargo_desc LIKE :q7 OR ct.container_no LIKE :q8 OR c.name LIKE :q9) $sc
        ORDER BY s.id DESC LIMIT 6", [':q1' => $like, ':q2' => $like, ':q3' => $like, ':q4' => $like, ':q5' => $like, ':q6' => $like, ':q7' => $like, ':q8' => $like, ':q9' => $like] + $sp);
    foreach ($rows as $r) $out['shipments'][] = ['title' => $r['job_no'], 'sub' => $r['name'] . ($r['house_doc_no'] ? ' · ' . $r['house_doc_no'] : ''), 'meta' => ucfirst(str_replace('_', ' ', $r['status'])), 'url' => app_url('/ops/shipment_view.php?id=' . $r['id'])];
}
if (can('crm.view')) {
    foreach ($run('SELECT id, code, name, city, contact_person FROM customers WHERE name LIKE :a OR code LIKE :b OR contact_person LIKE :c OR email LIKE :d ORDER BY name LIMIT 5', [':a' => $like, ':b' => $like, ':c' => $like, ':d' => $like]) as $r)
        $out['customers'][] = ['title' => $r['name'], 'sub' => $r['code'] . ' · ' . ($r['contact_person'] ?: $r['city']), 'url' => app_url('/crm/customer_view.php?id=' . $r['id'])];
    foreach ($run('SELECT id, lead_no, company_name, stage FROM leads WHERE lead_no LIKE :a OR company_name LIKE :b ORDER BY id DESC LIMIT 4', [':a' => $like, ':b' => $like]) as $r)
        $out['leads'][] = ['title' => $r['lead_no'] . ' · ' . $r['company_name'], 'meta' => ucfirst($r['stage']), 'url' => app_url('/crm/lead_view.php?id=' . $r['id'])];
}
if (can('quotes.view')) {
    foreach ($run('SELECT q.id, q.quote_no, q.revision, q.status, c.name FROM quotations q JOIN customers c ON c.id = q.customer_id WHERE q.quote_no LIKE :a OR c.name LIKE :b ORDER BY q.id DESC LIMIT 5', [':a' => $like, ':b' => $like]) as $r)
        $out['quotations'][] = ['title' => $r['quote_no'] . ' Rev ' . $r['revision'], 'sub' => $r['name'], 'meta' => ucfirst(str_replace('_', ' ', $r['status'])), 'url' => app_url('/sales/quote_view.php?id=' . $r['id'])];
}
if (can('invoices.view')) {
    foreach ($run('SELECT i.id, i.invoice_no, i.status, i.total, i.currency, c.name FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE i.invoice_no LIKE :a OR c.name LIKE :b ORDER BY i.id DESC LIMIT 5', [':a' => $like, ':b' => $like]) as $r)
        $out['invoices'][] = ['title' => $r['invoice_no'], 'sub' => $r['name'], 'meta' => fmt_ccy($r['total'], $r['currency']), 'url' => app_url('/finance/invoice_view.php?id=' . $r['id'])];
}
if (can('partners.view')) {
    foreach ($run('SELECT id, name, partner_type, country FROM partners WHERE name LIKE :a OR code LIKE :b ORDER BY name LIMIT 5', [':a' => $like, ':b' => $like]) as $r)
        $out['partners'][] = ['title' => $r['name'], 'sub' => partner_types()[$r['partner_type']] . ' · ' . $r['country'], 'url' => app_url('/partners/partner_view.php?id=' . $r['id'])];
}
if (can('docs.view')) {
    foreach ($run('SELECT d.id, d.doc_no, d.title, s.job_no FROM documents d JOIN shipments s ON s.id = d.shipment_id WHERE d.doc_no LIKE :a OR d.file_name LIKE :b ORDER BY d.id DESC LIMIT 4', [':a' => $like, ':b' => $like]) as $r)
        $out['documents'][] = ['title' => ($r['doc_no'] ?: $r['title']), 'sub' => $r['title'] . ' · ' . $r['job_no'], 'url' => app_url('/docs/doc_view.php?id=' . $r['id'])];
}
if (can('shipments.view')) {
    foreach ($run('SELECT id, container_no, type_code, status FROM containers WHERE container_no LIKE :a ORDER BY id DESC LIMIT 4', [':a' => $like]) as $r)
        $out['containers'][] = ['title' => $r['container_no'], 'sub' => $r['type_code'], 'meta' => ucfirst(str_replace('_', ' ', $r['status'])), 'url' => app_url('/ops/containers.php?q=' . urlencode($r['container_no']))];
}
echo json_encode($out);
