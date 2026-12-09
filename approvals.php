<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_permission('tasks.view');
$pdo = db(); $me = current_user();

if (is_post()) {
    verify_csrf();
    try {
        approval_decide(input_int($_POST, 'id'), input($_POST, 'decision') === 'approve', input($_POST, 'note'));
        flash('success', input($_POST, 'decision') === 'approve' ? 'Approved.' : 'Rejected.');
    } catch (Throwable $e) { flash('error', $e->getMessage()); }
    redirect('/approvals.php');
}
$status = input($_GET, 'status', 'pending');
$mineOnly = $me['role'] !== 'owner';
$where = $status === 'all' ? '1=1' : "a.status = " . $pdo->quote($status === 'pending' ? 'pending' : 'approved');
if ($status === 'history') $where = "a.status <> 'pending'";
if ($mineOnly && !can('audit.view')) $where .= ' AND (a.approver_role = ' . $pdo->quote($me['role']) . ' OR a.requested_by = ' . (int) $me['id'] . ')';
$rows = $pdo->query("SELECT a.*, ur.full_name AS requester, ud.full_name AS decider, r.label FROM approvals a LEFT JOIN users ur ON ur.id = a.requested_by LEFT JOIN users ud ON ud.id = a.decided_by LEFT JOIN approval_rules r ON r.rule_key = a.rule_key WHERE $where ORDER BY a.status = 'pending' DESC, a.id DESC LIMIT 150")->fetchAll();
$pageTitle = 'Approvals';
require __DIR__ . '/includes/header.php';
page_header('Approvals', 'Decisions waiting for a manager — what to approve is configured in Settings → Approval rules.');
?>
<div class="card flush">
  <div style="padding:16px 16px 0;"><div class="filter-bar"><?= filter_chips('status', ['pending' => 'Waiting', 'history' => 'Decided', 'all' => 'All'], $status) ?></div></div>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Request</th><th>Type</th><th>Requested</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $a): ?>
    <tr><td><a class="strong link" href="<?= e(app_url($a['link'] ?: '/approvals.php')) ?>"><?= e($a['title']) ?></a><div class="cell-sub"><?= e($a['details']) ?></div></td>
      <td class="text-secondary"><?= e($a['label']) ?><div class="cell-sub">Approver: <?= e(role_label($a['approver_role'])) ?></div></td>
      <td class="text-secondary nowrap"><?= e($a['requester'] ?: '—') ?><div class="cell-sub"><?= e(fmt_datetime($a['created_at'])) ?></div></td>
      <td><?= status_badge($a['status']) ?><?php if ($a['status'] !== 'pending'): ?><div class="cell-sub"><?= e($a['decider']) ?> · <?= e(fmt_date($a['decided_at'])) ?><?= $a['decision_note'] ? ' — ' . e($a['decision_note']) : '' ?></div><?php endif; ?></td>
      <td class="actions"><?php if ($a['status'] === 'pending' && can_decide_approval($a)): ?>
        <?= modal_btn('dec' . $a['id'], 'Decide', 'gavel', 'btn btn-primary btn-sm') ?>
        <?php modal_start('dec' . $a['id'], 'Decide: ' . $a['title'], 'sm'); ?><p class="text-secondary"><?= e($a['details']) ?></p>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><?= fld('Note', 'note', '', 'text', 'maxlength="250"', 'Required when rejecting.', true) ?>
            <div class="modal-footer"><button class="btn btn-danger-outline" name="decision" value="reject" type="submit" data-no-busy>Reject</button><button class="btn btn-success" name="decision" value="approve" type="submit" data-no-busy>Approve</button></div></form><?php modal_end(); ?>
        <?php elseif ($a['status'] === 'pending'): ?><span class="text-muted text-sm">Waiting for <?= e(role_label($a['approver_role'])) ?></span><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php if (!$rows) echo empty_state('shield-check', 'No approvals here', 'Quotations below target margin, dangerous goods, credit overrides and supplier variances appear here.'); ?></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
