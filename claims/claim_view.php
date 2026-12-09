<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('claims.view');
$pdo = db(); $id = input_int($_GET, 'id'); $canManage = can('claims.manage');
$load = function () use ($pdo, $id) { $s = $pdo->prepare('SELECT c.*, s.job_no, cu.name AS customer, i.policy_no, i.insured_value, i.currency AS ins_ccy, pa.name AS insurer FROM claims c JOIN shipments s ON s.id = c.shipment_id JOIN customers cu ON cu.id = c.customer_id LEFT JOIN cargo_insurance i ON i.id = c.insurance_id LEFT JOIN partners pa ON pa.id = i.insurer_id WHERE c.id = :i'); $s->execute([':i' => $id]); return $s->fetch(); };
$c = $load(); if (!$c) { flash('error', 'Claim not found.'); redirect('/claims/claims.php'); }
if (is_post() && $canManage) {
    verify_csrf(); $a = input($_POST, 'action');
    try {
        if ($a === 'status') {
            $new = input($_POST, 'status'); if (!in_array($new, ['open', 'investigating', 'submitted', 'settled', 'rejected', 'closed'])) throw new RuntimeException('Unknown status.');
            $set = input_float($_POST, 'settled_amount');
            if ($new === 'settled' && $set <= 0) throw new RuntimeException('Enter the settled amount.'); if (in_array($new, ['settled', 'rejected', 'closed']) && input($_POST, 'resolution') === '') throw new RuntimeException('Record the resolution.');
            $pdo->prepare('UPDATE claims SET status = :s, settled_amount = IF(:s2 = \'settled\', :a, settled_amount), resolution = COALESCE(:r, resolution), resolved_at = IF(:s3 IN (\'settled\',\'rejected\',\'closed\'), CURDATE(), resolved_at) WHERE id = :i')->execute([':s' => $new, ':s2' => $new, ':a' => $set, ':r' => input($_POST, 'resolution') ?: null, ':s3' => $new, ':i' => $id]);
            log_change('claim_status', 'Claim status', $c['status'], $new, 'shipment', (int) $c['shipment_id'], $c['claim_no'], input($_POST, 'resolution') ?: null); flash('success', 'Claim updated.');
        } elseif ($a === 'file') { foreach (($_FILES['files']['name'] ?? []) as $i => $n) { if ($n === '') continue; $f = ['name' => $n, 'tmp_name' => $_FILES['files']['tmp_name'][$i], 'error' => $_FILES['files']['error'][$i], 'size' => $_FILES['files']['size'][$i]]; $up = save_upload($f, 'claims/' . date('Ym'), ['png', 'jpg', 'jpeg', 'pdf']); if (is_string($up)) throw new RuntimeException($up); if ($up) attachment_add('claim', $id, $up, input($_POST, 'kind', 'photo'), input($_POST, 'caption') ?: null); } flash('success', 'Files added.'); }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/claims/claim_view.php?id=' . $id);
}
$c = $load(); $files = attachment_list('claim', $id);
$hist = $pdo->prepare("SELECT a.*, u.full_name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.entity_type = 'shipment' AND a.entity_id = :s AND a.details LIKE :c ORDER BY a.id DESC"); $hist->execute([':s' => $c['shipment_id'], ':c' => '%' . $c['claim_no'] . '%']); $hist = $hist->fetchAll();
$flow = ['open' => 'Open', 'investigating' => 'Investigating', 'submitted' => 'Submitted', 'settled' => 'Settled'];
$pageTitle = $c['claim_no'];
require __DIR__ . '/../includes/header.php';
page_header($c['claim_no'], e(ucfirst($c['claim_type'])) . ' claim · job ' . shipment_link(['id' => $c['shipment_id'], 'job_no' => $c['job_no']]) . ' · ' . status_badge($c['status']), '', [['Claims', '/claims/claims.php'], [$c['claim_no'], null]]);
nav_claims(); if (!in_array($c['status'], ['rejected', 'closed'])) echo workflow_steps($flow, $c['status']);
?>
<div class="layout-2-1"><div class="grid-gap">
  <div class="card"><h3 class="mb-3">What happened</h3><p><?= nl2br(e($c['description'])) ?></p><dl class="kv mt-3"><dt>Customer</dt><dd><?= e($c['customer']) ?></dd><dt>Discovered</dt><dd><?= e(fmt_date($c['discovered_date'])) ?> · <?= e($c['discovered_location'] ?: '—') ?></dd><dt>Responsible party</dt><dd><?= e($c['responsible_party'] ?: 'Not established') ?></dd><dt>Claimed</dt><dd class="strong"><?= fmt_ccy($c['claim_amount'], $c['currency']) ?></dd><dt>Settled</dt><dd><?= $c['settled_amount'] !== null ? fmt_ccy($c['settled_amount'], $c['currency']) : '—' ?></dd><dt>Resolution</dt><dd><?= e($c['resolution'] ?: '—') ?></dd></dl></div>
  <div class="card"><div class="card-head"><h3>Photos & reports</h3></div><div class="grid grid-3"><?php foreach ($files as $f): $img = str_starts_with((string) $f['mime'], 'image/'); ?><a href="<?= e(file_url('att', (int) $f['id'])) ?>" target="_blank" class="card tight" style="text-align:center"><?= $img ? '<img src="' . e(file_url('att', (int) $f['id'])) . '" alt="" style="max-width:100%;max-height:120px;border-radius:8px">' : icon('file-text', 36) ?><div class="text-sm mt-2"><?= e($f['orig_name']) ?></div><div class="text-muted text-sm"><?= e($f['kind']) ?></div></a><?php endforeach; ?></div><?php if (!$files) echo '<div class="text-muted text-sm">No files attached yet.</div>'; ?>
    <?php if ($canManage): ?><form method="post" enctype="multipart/form-data" class="mt-4"><?= csrf_field() ?><input type="hidden" name="action" value="file"><div class="form-row"><div class="form-group"><label>Add files</label><input class="form-control" type="file" name="files[]" multiple accept=".png,.jpg,.jpeg,.pdf" required></div><?= sel('Type', 'kind', ['photo' => 'Photo', 'inspection' => 'Inspection report', 'other' => 'Other'], 'photo', null) ?></div><button class="btn btn-secondary btn-sm">Upload</button></form><?php endif; ?></div>
</div><div class="grid-gap">
  <div class="card"><h3 class="mb-3">Insurance</h3><?php if ($c['policy_no']): ?><dl class="kv"><dt>Policy</dt><dd class="mono"><?= e($c['policy_no']) ?></dd><dt>Insurer</dt><dd><?= e($c['insurer'] ?: '—') ?></dd><dt>Insured value</dt><dd><?= fmt_ccy($c['insured_value'], $c['ins_ccy']) ?></dd></dl><?php else: ?><div class="callout warn">No insurance policy on this shipment — recovery depends on the responsible party.</div><?php endif; ?></div>
  <?php if ($canManage && !in_array($c['status'], ['settled', 'rejected', 'closed'])): ?><div class="card"><h3 class="mb-3">Update claim</h3><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="status"><?= sel('Status', 'status', ['open' => 'Open', 'investigating' => 'Investigating', 'submitted' => 'Submitted to insurer / carrier', 'settled' => 'Settled', 'rejected' => 'Rejected', 'closed' => 'Closed'], $c['status'], null) ?><?= fld('Settled amount (' . $c['currency'] . ')', 'settled_amount', '', 'number', 'step="0.01"', '', true) ?><?= fld('Resolution / note', 'resolution', '', 'text', 'maxlength="500"', 'Required when settling, rejecting or closing.', true) ?><button class="btn btn-primary btn-sm btn-block">Update</button></form></div><?php endif; ?>
  <div class="card"><h3 class="mb-3">History</h3><ul class="timeline"><?php foreach ($hist as $h): ?><li><span class="t-dot"></span><div><div class="strong"><?= e($h['details']) ?></div><div class="text-muted text-sm"><?= e($h['full_name']) ?> · <?= e(fmt_datetime($h['created_at'])) ?></div></div></li><?php endforeach; ?></ul></div>
</div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
