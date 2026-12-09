<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('docs.view');
$pdo = db(); $filter = input($_GET, 'filter'); $type = input($_GET, 'type'); $status = input($_GET, 'status'); $q = input($_GET, 'q'); $today = app_today();
$page = max(1, input_int($_GET, 'page', 1)); $per = 40; $p = []; $sc = shipment_scope($p, 's');
if ($filter === 'missing') {
    $st = $pdo->prepare("SELECT s.*, c.name AS customer_name FROM shipments s JOIN customers c ON c.id = s.customer_id WHERE s.status IN ('booked','in_progress','in_transit','arrived') $sc ORDER BY COALESCE(s.etd, s.eta) LIMIT 300"); $st->execute($p);
    $miss = []; foreach ($st->fetchAll() as $s) { $m = missing_documents($s); if ($m) $miss[] = ['s' => $s, 'm' => $m, 'due' => count(array_filter($m, fn($x) => $x['due']))]; }
    usort($miss, fn($a, $b) => $b['due'] <=> $a['due']);
}
if ($filter !== 'missing') {
    $where = "d.status <> 'void'" . $sc;
    if ($type) { $where .= ' AND d.doc_type = :t'; $p[':t'] = $type; } if ($status) { $where .= ' AND d.status = :st'; $p[':st'] = $status; }
    if ($filter === 'approval') $where .= " AND d.status = 'pending_approval'"; if ($filter === 'expiring') { $where .= ' AND d.expiry_date IS NOT NULL AND d.expiry_date <= :ex'; $p[':ex'] = date('Y-m-d', strtotime($today . ' +30 days')); }
    if ($q !== '') { $where .= ' AND (d.doc_no LIKE :q OR d.title LIKE :q2 OR s.job_no LIKE :q3 OR c.name LIKE :q4)'; $p[':q'] = $p[':q2'] = $p[':q3'] = $p[':q4'] = "%$q%"; }
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM documents d JOIN shipments s ON s.id = d.shipment_id JOIN customers c ON c.id = s.customer_id WHERE $where"); $cnt->execute($p); $total = (int) $cnt->fetchColumn();
    $st = $pdo->prepare("SELECT d.*, s.job_no, s.id AS sid, c.name AS customer_name FROM documents d JOIN shipments s ON s.id = d.shipment_id JOIN customers c ON c.id = s.customer_id WHERE $where ORDER BY d.updated_at DESC LIMIT $per OFFSET " . (($page - 1) * $per)); $st->execute($p); $rows = $st->fetchAll();
}
$pageTitle = 'Documents';
require __DIR__ . '/../includes/header.php';
page_header('Documents', 'Every shipping document across all jobs — generated from the shipment record, versioned and approved.');
nav_docs();
?>
<div class="card flush"><div style="padding:16px 16px 0;"><form method="get" class="filter-bar">
  <div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Document no., job or customer"></div>
  <select class="form-control" name="type" onchange="this.form.submit()"><option value="">All types</option><?= pair_options(doc_types(), $type) ?></select>
  <?= filter_chips('filter', ['' => 'All documents', 'missing' => 'Missing documents', 'approval' => 'Awaiting approval', 'expiring' => 'Expiring (30d)'], $filter) ?></form></div>
<?php if ($filter === 'missing'): ?><div class="table-wrap"><table class="data-table"><thead><tr><th>Job</th><th>Customer</th><th>ETD / ETA</th><th>Missing documents</th></tr></thead><tbody>
  <?php foreach ($miss as $x): $s = $x['s']; ?><tr><td><?= shipment_link($s) ?><div class="cell-sub"><?= e(ucfirst($s['direction'])) ?> · <?= e($s['mode']) ?></div></td><td><?= e($s['customer_name']) ?></td><td class="nowrap"><?= e(fmt_date($s['etd'])) ?> / <?= e(fmt_date($s['eta'])) ?></td>
    <td><?php foreach ($x['m'] as $m) echo '<span class="badge badge-' . ($m['due'] ? 'error' : 'warning') . '" style="margin:2px">' . e($m['label']) . '</span>'; ?></td></tr><?php endforeach; ?></tbody></table>
  <?php if (!$miss) echo empty_state('file-check', 'No missing documents', 'Every active job has its required documents.'); ?></div>
<?php else: ?><div class="table-wrap"><table class="data-table"><thead><tr><th>Document</th><th>Job / customer</th><th>Number</th><th>Version</th><th>Status</th><th>Updated</th></tr></thead><tbody>
  <?php foreach ($rows as $d): ?><tr><td><a class="strong link" href="<?= e(app_url('/docs/doc_view.php?id=' . $d['id'])) ?>"><?= e($d['title']) ?></a><div class="cell-sub"><?= e($d['source']) ?><?= $d['expiry_date'] ? ' · expires ' . e(fmt_date($d['expiry_date'])) : '' ?></div></td><td><?= shipment_link(['id' => $d['sid'], 'job_no' => $d['job_no']]) ?><div class="cell-sub"><?= e($d['customer_name']) ?></div></td><td class="mono"><?= e($d['doc_no']) ?></td><td>v<?= (int) $d['version'] ?></td><td><?= status_badge($d['status']) ?></td><td class="text-secondary nowrap"><?= e(fmt_datetime($d['updated_at'])) ?></td></tr><?php endforeach; ?></tbody></table>
  <?php if (!$rows) echo empty_state('files', 'No documents found'); ?></div><?php render_pagination($page, $per, $total); endif; ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
