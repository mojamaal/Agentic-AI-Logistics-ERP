<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('docs.view');
$pdo = db(); $id = input_int($_GET, 'id'); $d = doc_get($id);
if (!$d) { flash('error', 'Document not found.'); redirect('/docs/documents.php'); }
$s = shipment_require((int) $d['shipment_id']); $canEdit = can('docs.manage') && $d['status'] !== 'void'; $generated = $d['source'] === 'generated';

if (is_post()) {
    verify_csrf(); $a = input($_POST, 'action');
    try {
        if (!can('docs.manage') && !can('docs.approve')) deny_access();
        switch ($a) {
            case 'save': if (!$canEdit) deny_access(); doc_update($id, $_POST['f'] ?? [], input($_POST, 'doc_no') ?: null, input($_POST, 'note')); flash('success', 'Saved.'); break;
            case 'submit': doc_set_status($id, 'pending_approval'); flash('success', 'Submitted for approval.'); break;
            case 'approve': doc_set_status($id, 'approved'); flash('success', 'Approved.'); break;
            case 'issue': doc_set_status($id, 'issued'); flash('success', 'Issued — it is now the controlled version.'); break;
            case 'void': if (!can('docs.approve')) deny_access(); doc_set_status($id, 'void'); flash('info', 'Document voided.'); redirect('/ops/shipment_view.php?id=' . $s['id'] . '&tab=documents');
            case 'visible': if (!$canEdit) deny_access(); $pdo->prepare('UPDATE documents SET customer_visible = 1 - customer_visible WHERE id = :i')->execute([':i' => $id]); flash('success', 'Customer visibility changed.'); break;
            case 'email': if (!$canEdit) deny_access(); $st = doc_email($id, input($_POST, 'to'), input($_POST, 'message')); flash($st === 'sent' ? 'success' : 'info', $st === 'sent' ? 'Sent.' : 'Recorded in the e-mail log (outgoing mail is not enabled on this server).'); break;
            case 'upload': if (!$canEdit) deny_access(); $up = save_upload($_FILES['file'] ?? null, 'docs/' . $s['id']); if ($up === null) throw new RuntimeException('Choose a file.'); if (is_string($up)) throw new RuntimeException($up); doc_upload((int) $s['id'], $d['doc_type'], $up, $d['title'], null, input_date($_POST, 'expiry'), (bool) $d['customer_visible'], 'staff', $id); flash('success', 'New version uploaded.'); break;
        }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/docs/doc_view.php?id=' . $id);
}
$d = doc_get($id); $data = json_decode((string) $d['data_json'], true) ?: []; $defs = $generated ? doc_field_defs($d['doc_type']) : [];
$vers = $pdo->prepare('SELECT v.*, u.full_name FROM document_versions v LEFT JOIN users u ON u.id = v.created_by WHERE v.document_id = :i ORDER BY v.version DESC'); $vers->execute([':i' => $id]); $vers = $vers->fetchAll();
$mails = $pdo->prepare("SELECT * FROM email_log WHERE entity_type = 'document' AND entity_id = :i ORDER BY id DESC LIMIT 5"); $mails->execute([':i' => $id]); $mails = $mails->fetchAll();
$pageTitle = $d['title'];
require __DIR__ . '/../includes/header.php';
$btns = $generated ? btn_link('/docs/doc_print.php?id=' . $id, 'Preview / Print / PDF', 'printer', 'btn btn-secondary') : '<a class="btn btn-secondary" href="' . e(file_url('doc', $id)) . '">' . icon('download', 15) . ' Open file</a>';
page_header($d['title'], '<span class="mono">' . e($d['doc_no']) . '</span> · v' . (int) $d['version'] . ' · ' . status_badge($d['status']) . ' · job ' . shipment_link($s), $btns, [['Documents', '/docs/documents.php'], [$s['job_no'], '/ops/shipment_view.php?id=' . $s['id'] . '&tab=documents'], [$d['title'], null]]);
$flow = ['draft' => 'Draft', 'pending_approval' => 'Review', 'approved' => 'Approved', 'issued' => 'Issued'];
if ($generated && $d['status'] !== 'void') echo workflow_steps($flow, in_array($d['status'], ['received']) ? 'issued' : $d['status']);
if ($generated && $canEdit || can('docs.approve')) {
    $b = '';
    if ($d['status'] === 'draft') $b = post_btn('submit', [], can('docs.approve') ? 'Submit for approval' : 'Submit for approval', 'btn btn-primary btn-sm') . (can('docs.approve') ? post_btn('approve', [], 'Approve now', 'btn btn-secondary btn-sm') : '');
    elseif ($d['status'] === 'pending_approval' && can('docs.approve')) $b = post_btn('approve', [], 'Approve', 'btn btn-success btn-sm', '', 'check');
    elseif ($d['status'] === 'approved') $b = post_btn('issue', [], 'Issue document', 'btn btn-primary btn-sm', 'Issue this document? It becomes the controlled version.', 'badge-check');
    if ($b && $generated) echo next_step('file-check', ['draft' => 'Check the details, then submit', 'pending_approval' => 'Waiting for approval', 'approved' => 'Approved — ready to issue'][$d['status']] ?? '', 'Any edit after approval creates a new version and needs approval again.', $b);
}
?>
<div class="layout-2-1">
<div class="grid-gap">
<?php if ($generated): ?>
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="save"><div class="card-head"><div><h3>Document fields</h3><div class="sub">Pre-filled from the shipment. Adjust what you need — saving creates a new version.</div></div><?= $canEdit ? '<button class="btn btn-primary btn-sm">' . icon('save', 14) . ' Save changes</button>' : '' ?></div>
    <?= fld('Document number', 'doc_no', $d['doc_no'], 'text', $canEdit ? '' : 'readonly') ?>
    <div class="form-grid-2"><?php foreach ($defs as $k => [$label, $kind]): ?><div class="<?= $kind !== 'text' ? 'span-2' : '' ?>"><div class="form-group"><label><?= e($label) ?></label>
      <?php if ($kind === 'text'): ?><input class="form-control" name="f[<?= e($k) ?>]" value="<?= e($data[$k] ?? '') ?>" <?= $canEdit ? '' : 'readonly' ?>><?php else: ?><textarea class="form-control" name="f[<?= e($k) ?>]" rows="<?= $kind === 'lines' ? 6 : 3 ?>" <?= $canEdit ? '' : 'readonly' ?> <?= $kind === 'lines' ? 'style="font-family:ui-monospace,Consolas,monospace;font-size:12.5px"' : '' ?>><?= e($data[$k] ?? '') ?></textarea><?php endif; ?></div></div><?php endforeach; ?></div>
    <?php if ($canEdit): ?><?= fld('Change note', 'note', '', 'text', 'maxlength="200" placeholder="What changed and why?"', '', true) ?><?php endif; ?></form>
<?php else: ?><div class="card"><h3 class="mb-3">Uploaded file</h3><p><strong><?= e($d['file_name']) ?></strong> · uploaded <?= e(fmt_datetime($d['updated_at'])) ?> by <?= e($d['uploaded_via'] === 'portal' ? 'the customer (portal)' : ($d['created_name'] ?: '—')) ?></p><a class="btn btn-primary btn-sm" href="<?= e(file_url('doc', $id)) ?>"><?= icon('download', 14) ?> Open / download</a>
  <?php if ($canEdit): ?><form method="post" enctype="multipart/form-data" class="mt-4"><?= csrf_field() ?><input type="hidden" name="action" value="upload"><div class="form-row"><div class="form-group"><label>Upload a new version</label><input class="form-control" type="file" name="file" required></div><?= fld('Expiry date', 'expiry', $d['expiry_date'], 'date', '', '', true) ?></div><button class="btn btn-secondary btn-sm">Upload new version</button></form><?php endif; ?></div><?php endif; ?>
  <div class="card flush"><div class="card-head"><h3>Version history</h3></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Version</th><th>When</th><th>By</th><th>Note</th><th></th></tr></thead><tbody><?php foreach ($vers as $v): ?><tr><td>v<?= (int) $v['version'] ?></td><td><?= e(fmt_datetime($v['created_at'])) ?></td><td><?= e($v['full_name'] ?: 'System') ?></td><td class="text-secondary"><?= e($v['note']) ?></td><td class="actions"><?= $v['file_path'] ? '<a class="btn btn-ghost btn-sm" href="' . e(file_url('ver', (int) $v['id'])) . '">Open</a>' : '' ?></td></tr><?php endforeach; ?></tbody></table></div></div>
</div>
<div class="grid-gap">
  <div class="card"><h3 class="mb-3">Details</h3><dl class="kv"><dt>Job</dt><dd><?= shipment_link($s) ?></dd><dt>Customer</dt><dd><?= e($s['customer_name']) ?></dd><dt>Created</dt><dd><?= e($d['created_name']) ?> · <?= e(fmt_date($d['created_at'])) ?></dd><dt>Approved</dt><dd><?= $d['approved_at'] ? e($d['approver_name']) . ' · ' . e(fmt_date($d['approved_at'])) : '—' ?></dd><dt>Issued</dt><dd><?= e(fmt_date($d['issued_at'])) ?></dd><dt>Expiry</dt><dd><?= e(fmt_date($d['expiry_date'])) ?></dd><dt>Customer portal</dt><dd><?= $d['customer_visible'] ? 'Visible' : 'Hidden' ?></dd></dl>
    <?php if ($canEdit): ?><div class="mt-3 flex gap-2 flex-wrap"><?= post_btn('visible', [], $d['customer_visible'] ? 'Hide from customer' : 'Share with customer', 'btn btn-secondary btn-sm') ?><?= modal_btn('mailModal', 'E-mail', 'mail', 'btn btn-secondary btn-sm') ?><?= can('docs.approve') ? post_btn('void', [], 'Void', 'btn btn-danger-outline btn-sm', 'Void this document?') : '' ?></div><?php endif; ?></div>
  <?php if ($mails): ?><div class="card"><h3 class="mb-3">E-mail history</h3><?php foreach ($mails as $m): ?><div style="padding:5px 0" class="text-sm"><strong><?= e($m['to_email']) ?></strong> · <?= status_badge($m['status']) ?><div class="text-muted"><?= e(fmt_datetime($m['created_at'])) ?></div></div><?php endforeach; ?></div><?php endif; ?>
</div></div>
<?php modal_start('mailModal', 'E-mail document', 'sm'); ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="email"><?= fld('To', 'to', $s['customer_email'], 'email', 'required') ?><?= txt('Message', 'message', '', 3) ?><div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary">Send</button></div></form><?php modal_end(); require __DIR__ . '/../includes/footer.php'; ?>
