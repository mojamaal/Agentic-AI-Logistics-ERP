<?php
/** Streams uploaded files after checking the caller may see them. ?k=doc|ver|att|pod|bill|expense&id= */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
$pdo = db(); $kind = input($_GET, 'k'); $id = input_int($_GET, 'id');
$u = current_user(); $isCust = $u['role'] === 'customer'; $path = null; $name = 'file';

$fetch = function (string $sql) use ($pdo, $id) { $s = $pdo->prepare($sql); $s->execute([':i' => $id]); return $s->fetch(); };
switch ($kind) {
    case 'doc': case 'ver':
        $r = $kind === 'doc'
            ? $fetch('SELECT d.file_path, d.file_name, d.customer_visible, s.customer_id FROM documents d JOIN shipments s ON s.id = d.shipment_id WHERE d.id = :i')
            : $fetch('SELECT v.file_path, v.file_name, d.customer_visible, s.customer_id FROM document_versions v JOIN documents d ON d.id = v.document_id JOIN shipments s ON s.id = d.shipment_id WHERE v.id = :i');
        if (!$r) break;
        if ($isCust) { if ((int) $r['customer_id'] !== (int) $u['customer_id'] || !$r['customer_visible']) deny_access(); } elseif (!can('docs.view')) deny_access();
        $path = $r['file_path']; $name = $r['file_name']; break;
    case 'att':
        $r = $fetch('SELECT * FROM attachments WHERE id = :i'); if (!$r) break;
        if ($isCust) deny_access();
        $perm = ['claim' => 'claims.view', 'shipment' => 'shipments.view', 'bill' => 'finance.view'][$r['entity_type']] ?? 'shipments.view';
        if (!can($perm)) deny_access();
        $path = $r['file_path']; $name = $r['orig_name']; break;
    case 'pod':
        $r = $fetch('SELECT t.pod_file, s.customer_id FROM transport_jobs t LEFT JOIN shipments s ON s.id = t.shipment_id WHERE t.id = :i'); if (!$r) break;
        if ($isCust) { if ((int) $r['customer_id'] !== (int) $u['customer_id']) deny_access(); } elseif (!can('transport.view')) deny_access();
        $path = $r['pod_file']; $name = 'proof-of-delivery'; break;
    case 'bill':
        if (!can('finance.view')) deny_access();
        $r = $fetch('SELECT file_path FROM supplier_bills WHERE id = :i'); $path = $r['file_path'] ?? null; $name = 'supplier-bill'; break;
    case 'expense':
        if (!can('finance.view')) deny_access();
        $r = $fetch('SELECT file_path FROM expenses WHERE id = :i'); $path = $r['file_path'] ?? null; $name = 'expense-receipt'; break;
}
$full = $path ? realpath(UPLOAD_DIR . $path) : false;
if (!$full || !str_starts_with($full, realpath(UPLOAD_DIR)) || !is_file($full)) { http_response_code(404); exit('File not found.'); }
$mime = mime_content_type($full) ?: 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Disposition: ' . (str_starts_with($mime, 'image/') || $mime === 'application/pdf' ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^A-Za-z0-9._ -]/', '_', $name) . '"');
header('Content-Length: ' . filesize($full));
header('X-Content-Type-Options: nosniff');
readfile($full);
