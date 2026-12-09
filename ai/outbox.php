<?php
/** Messages drafted by staff or agents. Nothing is sent until a person presses Send. */
require_once __DIR__ . '/../includes/ai/core.php';
require_permission('ai.use');
$mine = in_array(current_user()['role'], ['owner', 'ops_manager', 'sales_manager', 'accountant'], true) ? '' : ' AND m.created_by = ' . me_id();
if (is_post()) {
    verify_csrf();
    $m = q_row("SELECT * FROM message_drafts m WHERE m.id = ? AND m.status = 'draft' $mine", [input_int($_POST, 'id')]);
    try {
        need((bool) $m, 'Draft not found.');
        if (input($_POST, 'action') === 'discard') { q_run("UPDATE message_drafts SET status = 'discarded' WHERE id = ?", [$m['id']]); flash('success', 'Draft discarded.'); }
        else {
            $to = input($_POST, 'to_email'); $subject = input($_POST, 'subject'); $body = input($_POST, 'body');
            need($subject !== '' && $body !== '', 'Subject and message are required.');
            q_run('UPDATE message_drafts SET to_email = ?, subject = ?, body = ? WHERE id = ?', [$to ?: null, mb_substr($subject, 0, 200), $body, $m['id']]);
            if (input($_POST, 'action') === 'send') {
                $status = send_logged_mail($to, $subject, $body, 'message_draft', (int) $m['id']);
                need($status !== 'failed', 'The mail server rejected the message.');
                q_run("UPDATE message_drafts SET status = 'sent', sent_at = NOW() WHERE id = ?", [$m['id']]);
                log_activity('message_send', 'Sent: ' . $subject, 'message_draft', (int) $m['id']);
                flash('success', $status === 'sent' ? 'Sent.' : 'Recorded in the e-mail log (outgoing mail is not enabled yet).');
            } else flash('success', 'Draft saved.');
        }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/ai/outbox.php');
}
$tab = input($_GET, 'status', 'draft'); if (!in_array($tab, ['draft', 'sent', 'discarded'], true)) $tab = 'draft';
$rows = q_all("SELECT m.*, c.name customer, p.name partner, s.job_no FROM message_drafts m LEFT JOIN customers c ON c.id = m.customer_id LEFT JOIN partners p ON p.id = m.partner_id LEFT JOIN shipments s ON s.id = m.shipment_id WHERE m.status = ? $mine ORDER BY m.id DESC LIMIT 60", [$tab]);
$pageTitle = 'Outbox';
require __DIR__ . '/../includes/header.php';
page_header('Outbox', 'Customer updates, reminders, pre-alerts and rate requests. Review, edit, then send.');
echo filter_chips('status', ['draft' => 'To review', 'sent' => 'Sent', 'discarded' => 'Discarded'], $tab);
foreach ($rows as $m): ?>
<form method="post" class="card mt-3"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
  <div class="card-head"><div><h3><?= e($m['subject']) ?></h3><div class="sub"><?= e(ucfirst(str_replace('_', ' ', $m['kind']))) ?> · <?= e($m['customer'] ?: $m['partner'] ?: '—') ?><?= $m['job_no'] ? ' · ' . e($m['job_no']) : '' ?> · <?= e(fmt_datetime($m['sent_at'] ?: $m['created_at'])) ?></div></div></div>
  <?php if ($tab === 'draft'): ?>
    <div class="form-row"><?= fld('To', 'to_email', $m['to_email'], 'email') ?><?= fld('Subject', 'subject', $m['subject']) ?></div><?= txt('Message', 'body', $m['body'], 9, '', false) ?>
    <button class="btn btn-primary btn-sm" name="action" value="send" data-no-busy><?= icon('send', 14) ?> Send</button> <button class="btn btn-secondary btn-sm" name="action" value="save" data-no-busy>Save</button> <button class="btn btn-ghost btn-sm" name="action" value="discard" data-no-busy>Discard</button>
  <?php else: ?><div class="text-secondary" style="white-space:pre-wrap"><?= e($m['body']) ?></div><?php endif; ?>
</form>
<?php endforeach;
if (!$rows) echo '<div class="card mt-3">' . empty_state('send', 'Nothing here', 'Ask the copilot to draft a customer update, reminder or rate request.') . '</div>';
require __DIR__ . '/../includes/footer.php';
