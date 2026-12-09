<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_permission('tasks.view');
$pdo = db(); $me = current_user(); $today = app_today();

if (is_post()) {
    verify_csrf();
    $action = input($_POST, 'action');
    try {
        if ($action === 'done') { $pdo->prepare("UPDATE tasks SET status = 'done', completed_at = NOW() WHERE id = :i AND (assigned_user_id = :u OR assigned_role = :r OR assigned_user_id IS NULL OR :o = 1)")->execute([':i' => input_int($_POST, 'id'), ':u' => $me['id'], ':r' => $me['role'], ':o' => $me['role'] === 'owner' ? 1 : 0]); flash('success', 'Task completed.'); }
        elseif ($action === 'reopen') { $pdo->prepare("UPDATE tasks SET status = 'open', completed_at = NULL WHERE id = :i")->execute([':i' => input_int($_POST, 'id')]); }
        elseif ($action === 'create') {
            $title = input($_POST, 'title'); if ($title === '') throw new RuntimeException('Enter what needs to be done.');
            $assignee = input_int($_POST, 'assigned_user_id') ?: null;
            task_create($title, input($_POST, 'description') ?: null, input_date($_POST, 'due_date'), $assignee, null, null, null, null, input($_POST, 'priority', 'normal'));
            if ($assignee && $assignee !== (int) $me['id']) notify($assignee, null, null, 'New task from ' . $me['full_name'], $title, '/tasks.php');
            flash('success', 'Task created.');
        } elseif ($action === 'read_all') { $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :u')->execute([':u' => $me['id']]); }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/tasks.php' . ($_GET ? '?' . http_build_query($_GET) : ''));
}

$filter = input($_GET, 'filter', 'mine');
$where = "t.status = 'open'"; $p = [];
if ($filter === 'mine') { $where .= ' AND (t.assigned_user_id = :u OR (t.assigned_user_id IS NULL AND t.assigned_role = :r))'; $p = [':u' => $me['id'], ':r' => $me['role']]; }
elseif ($filter === 'overdue') { $where .= ' AND t.due_date < :t AND (t.assigned_user_id = :u OR (t.assigned_user_id IS NULL AND t.assigned_role = :r))'; $p = [':t' => $today, ':u' => $me['id'], ':r' => $me['role']]; }
elseif ($filter === 'done') { $where = "t.status = 'done' AND (t.assigned_user_id = :u OR t.assigned_role = :r)"; $p = [':u' => $me['id'], ':r' => $me['role']]; }
elseif ($filter === 'all' && can('branches.all')) { /* everything open */ }
else { $filter = 'mine'; $where .= ' AND (t.assigned_user_id = :u OR (t.assigned_user_id IS NULL AND t.assigned_role = :r))'; $p = [':u' => $me['id'], ':r' => $me['role']]; }
$st = $pdo->prepare("SELECT t.*, u.full_name AS assignee FROM tasks t LEFT JOIN users u ON u.id = t.assigned_user_id WHERE $where ORDER BY t.status, t.due_date IS NULL, t.due_date, t.priority = 'high' DESC, t.id DESC LIMIT 200");
$st->execute($p); $tasks = $st->fetchAll();
$notes = $pdo->prepare('SELECT * FROM notifications WHERE user_id = :u ORDER BY id DESC LIMIT 12'); $notes->execute([':u' => $me['id']]); $notes = $notes->fetchAll();

$pageTitle = 'My Work';
require __DIR__ . '/includes/header.php';
page_header('My work', 'Everything assigned to you or your team — each task opens the shipment or document it relates to.', modal_btn('taskModal', 'New task', 'plus', 'btn btn-primary'));
?>
<div class="layout-2-1">
  <div class="card flush">
    <div style="padding:16px 16px 0;"><div class="filter-bar"><?= filter_chips('filter', ['mine' => 'Mine & my team', 'overdue' => 'Overdue', 'done' => 'Completed'] + (can('branches.all') ? ['all' => 'Everyone'] : []), $filter) ?></div></div>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>Task</th><th>Due</th><th>Assigned to</th><th></th></tr></thead><tbody>
    <?php foreach ($tasks as $t): $late = $t['status'] === 'open' && $t['due_date'] && $t['due_date'] < $today; ?>
      <tr class="<?= $late ? 'row-warn' : '' ?>">
        <td><?php if ($t['link']): ?><a class="strong link" href="<?= e(app_url($t['link'])) ?>"><?= e($t['title']) ?></a><?php else: ?><span class="strong"><?= e($t['title']) ?></span><?php endif; ?>
          <?php if ($t['priority'] === 'high'): ?> <span class="badge badge-error">High</span><?php endif; ?><?php if ($t['description']): ?><div class="cell-sub"><?= e($t['description']) ?></div><?php endif; ?></td>
        <td class="nowrap"><?= due_badge($t['due_date'], $t['status'] !== 'open') ?></td>
        <td class="text-secondary"><?= e($t['assignee'] ?: ($t['assigned_role'] ? role_label($t['assigned_role']) . ' team' : 'Anyone')) ?></td>
        <td class="actions"><?= $t['status'] === 'open' ? post_btn('done', ['id' => $t['id']], 'Done', 'btn btn-secondary btn-sm', '', 'check') : post_btn('reopen', ['id' => $t['id']], 'Reopen', 'btn btn-ghost btn-sm') ?></td></tr>
    <?php endforeach; ?></tbody></table>
    <?php if (!$tasks) echo empty_state('check-circle-2', $filter === 'done' ? 'Nothing completed yet' : 'You are all caught up', 'Tasks are created automatically as shipments move through their workflow.'); ?></div>
  </div>
  <div class="card">
    <div class="card-head"><h3>Notifications</h3><?= $notes ? post_btn('read_all', [], 'Mark all read', 'btn btn-ghost btn-sm') : '' ?></div>
    <?php foreach ($notes as $n): ?><a class="notif-item" style="padding-left:0;padding-right:0;<?= $n['is_read'] ? 'opacity:.6' : '' ?>" href="<?= e(app_url($n['link'] ?: '/tasks.php')) ?>"><span class="icon-tile sm <?= ['success' => 'green', 'warning' => 'amber', 'danger' => 'red', 'info' => 'blue'][$n['severity']] ?>"><?= icon('bell', 14) ?></span><div><div class="nt"><?= e($n['title']) ?></div><div class="ns"><?= e($n['body']) ?> · <?= e(fmt_datetime($n['created_at'])) ?></div></div></a><?php endforeach;
    if (!$notes) echo '<div class="text-muted text-sm">No notifications.</div>'; ?>
  </div>
</div>
<?php modal_start('taskModal', 'New task'); ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
  <?= fld('What needs to be done?', 'title', '', 'text', 'required maxlength="200"') ?>
  <div class="form-row"><?= fld('Due date', 'due_date', '', 'date', '', '', true) ?><?= sel('Priority', 'priority', ['normal' => 'Normal', 'high' => 'High', 'low' => 'Low'], 'normal') ?></div>
  <?= sel('Assign to', 'assigned_user_id', user_pairs(), $me['id'], 'Anyone') ?>
  <?= txt('Notes', 'description', '', 2) ?>
  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit">Create task</button></div>
</form>
<?php modal_end(); require __DIR__ . '/includes/footer.php'; ?>
