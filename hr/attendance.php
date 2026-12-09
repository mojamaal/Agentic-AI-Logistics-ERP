<?php
require_once __DIR__ . '/../includes/ai/core.php';
require_permission('hr.view');
$day = input_date($_GET, 'date', app_today());
if (is_post()) {
    verify_csrf();
    try {
        $a = input($_POST, 'action');
        if ($a === 'attendance') {
            need($day <= app_today(), 'Attendance cannot be recorded for a future date.');
            foreach ((array) ($_POST['status'] ?? []) as $eid => $st) if (in_array($st, ['present', 'absent', 'half_day', 'leave', 'holiday'], true))
                q_run('INSERT INTO attendance (employee_id, work_date, status, ot_hours) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE status = VALUES(status), ot_hours = VALUES(ot_hours)', [(int) $eid, $day, $st, max(0, min(16, (float) ($_POST['ot'][$eid] ?? 0)))]);
            flash('success', 'Attendance saved.');
        } elseif ($a === 'leave') {
            $from = input_date($_POST, 'from'); $to = input_date($_POST, 'to'); need($from && $to && $to >= $from, 'Enter a valid date range.');
            $type = input($_POST, 'leave_type'); need(in_array($type, ['annual', 'casual', 'medical', 'no_pay'], true), 'Choose the leave type.');
            q_insert('leave_requests', ['employee_id' => input_int($_POST, 'employee_id'), 'leave_type' => $type, 'date_from' => $from, 'date_to' => $to, 'days' => days_between($from, $to) + 1, 'reason' => mb_substr(input($_POST, 'reason'), 0, 250) ?: null]);
            flash('success', 'Leave request recorded.');
        } elseif ($a === 'approve' || $a === 'reject') {
            q_run("UPDATE leave_requests SET status = ?, decided_by = ? WHERE id = ? AND status = 'pending'", [$a === 'approve' ? 'approved' : 'rejected', me_id(), input_int($_POST, 'id')]);
            log_activity('leave_' . $a, 'Leave request ' . $a . 'd', 'leave', input_int($_POST, 'id'));
            flash('success', 'Done.');
        }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/hr/attendance.php?date=' . $day);
}
$staff = q_all("SELECT e.id, e.full_name, e.department, e.annual_leave_days, a.status, a.ot_hours,
    (SELECT COALESCE(SUM(days),0) FROM leave_requests l WHERE l.employee_id = e.id AND l.status = 'approved' AND l.leave_type = 'annual' AND YEAR(l.date_from) = YEAR(CURDATE())) used
    FROM employees e LEFT JOIN attendance a ON a.employee_id = e.id AND a.work_date = ? WHERE e.status = 'active' ORDER BY e.full_name", [$day]);
$leave = q_all("SELECT l.*, e.full_name FROM leave_requests l JOIN employees e ON e.id = l.employee_id ORDER BY l.status = 'pending' DESC, l.date_from DESC LIMIT 20");
$pageTitle = 'Attendance & leave';
require __DIR__ . '/../includes/header.php';
page_header('Attendance & leave', 'Daily attendance, overtime and leave requests.');
$opts = ['present' => 'Present', 'absent' => 'Absent', 'half_day' => 'Half day', 'leave' => 'On leave', 'holiday' => 'Holiday'];
?>
<div class="layout-2-1">
<form method="post" action="?date=<?= e($day) ?>" class="card flush"><?= csrf_field() ?><input type="hidden" name="action" value="attendance">
  <div class="card-head"><h3>Attendance · <?= e(fmt_date($day)) ?></h3><input class="form-control" type="date" value="<?= e($day) ?>" max="<?= e(app_today()) ?>" style="width:160px" onchange="location.search='date='+this.value" aria-label="Date"></div>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Employee</th><th>Status</th><th>OT hours</th><th class="num">Annual leave left</th></tr></thead><tbody>
  <?php foreach ($staff as $s): ?><tr><td><?= e($s['full_name']) ?><div class="cell-sub"><?= e(ucfirst($s['department'])) ?></div></td>
    <td><select class="form-control" name="status[<?= (int) $s['id'] ?>]" aria-label="Status"><?= pair_options($opts, $s['status'] ?: 'present') ?></select></td>
    <td><input class="form-control" type="number" step="0.5" min="0" max="16" name="ot[<?= (int) $s['id'] ?>]" value="<?= e((string) (float) $s['ot_hours']) ?>" style="width:90px" aria-label="Overtime hours"></td>
    <td class="num"><?= (float) ($s['annual_leave_days'] - $s['used']) ?></td></tr><?php endforeach; ?></tbody></table></div>
  <div style="padding:14px 20px"><button class="btn btn-primary">Save attendance</button></div></form>
<div class="grid-gap">
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="leave"><div class="card-head"><h3>New leave request</h3></div><?= sel('Employee', 'employee_id', array_column($staff, 'full_name', 'id'), null, 'Choose…', 'required') ?><?= sel('Type', 'leave_type', ['annual' => 'Annual', 'casual' => 'Casual', 'medical' => 'Medical', 'no_pay' => 'No pay'], 'annual') ?><div class="form-row"><?= fld('From', 'from', '', 'date', 'required') ?><?= fld('To', 'to', '', 'date', 'required') ?></div><?= fld('Reason', 'reason', '', 'text', 'maxlength="250"', '', true) ?><button class="btn btn-secondary btn-sm">Submit</button></form>
  <div class="card"><div class="card-head"><h3>Leave requests</h3></div><?php foreach ($leave as $l): ?><div class="alert-row" style="padding:10px 0"><div class="x"><div class="t"><?= e($l['full_name']) ?></div><div class="m"><?= e(ucfirst(str_replace('_', ' ', $l['leave_type']))) ?> · <?= e(fmt_date($l['date_from'])) ?> – <?= e(fmt_date($l['date_to'])) ?> (<?= (float) $l['days'] ?>d)</div></div><div class="go"><?= $l['status'] === 'pending' ? post_btn('approve', ['id' => $l['id']], 'Approve') . post_btn('reject', ['id' => $l['id']], 'Reject', 'btn btn-ghost btn-sm') : status_badge($l['status']) ?></div></div><?php endforeach; ?></div>
</div></div>
<?php require __DIR__ . '/../includes/footer.php';
