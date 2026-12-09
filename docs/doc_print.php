<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
require_once __DIR__ . '/../includes/print.php';
$id = input_int($_GET, 'id'); $d = doc_get($id); if (!$d) { http_response_code(404); exit('Document not found.'); }
$u = current_user();
if ($u['role'] === 'customer') { $s = shipment_get((int) $d['shipment_id']); if (!$s || (int) $s['customer_id'] !== (int) $u['customer_id'] || !$d['customer_visible']) deny_access(); $back = '/portal/shipment.php?id=' . $s['id']; }
else { require_permission('docs.view'); $s = shipment_require((int) $d['shipment_id']); $back = '/docs/doc_view.php?id=' . $id; }
if ($d['source'] !== 'generated') redirect('/docs/file.php?k=doc&id=' . $id);
doc_start($d['title'], (string) $d['doc_no'], strtoupper($d['title']), ['Job' => $s['job_no'], 'Version' => 'v' . $d['version'], 'Date' => fmt_date($d['issued_at'] ?: $d['created_at'])], $back);
doc_render_body($d, $s);
doc_end($d['status'] === 'issued' ? 'Issued ' . fmt_datetime($d['issued_at']) : 'Status: ' . ucfirst(str_replace('_', ' ', $d['status'])));
