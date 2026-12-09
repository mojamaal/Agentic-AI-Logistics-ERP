<?php
/** Credit control and collections: ageing, credit holds, payment promises and reminders. */
require_once __DIR__ . '/../includes/ai/core.php';
require_permission(['invoices.view', 'finance.view']);
if (is_post()) {
    verify_csrf();
    try {
        $c = q_row('SELECT * FROM customers WHERE id = ?', [input_int($_POST, 'cid')]); need((bool) $c, 'Customer not found.');
        switch (input($_POST, 'action')) {
            case 'hold': case 'release':
                need(can('customers.credit'), 'Only authorised staff can change credit holds.');
                $h = input($_POST, 'action') === 'hold' ? 1 : 0;
                q_run('UPDATE customers SET credit_hold = ?, hold_reason = ? WHERE id = ?', [$h, $h ? 'Overdue balance' : null, $c['id']]);
                log_activity($h ? 'credit_hold' : 'credit_release', $c['name'], 'customer', (int) $c['id']);
                flash('success', $h ? 'Customer is on credit hold. New bookings are blocked.' : 'Credit hold released.'); break;
            case 'promise':
                $amt = input_float($_POST, 'amount'); $date = input_date($_POST, 'date'); need($amt > 0 && $date, 'Enter the amount and date promised.');
                q_insert('payment_promises', ['customer_id' => $c['id'], 'amount' => $amt, 'promise_date' => $date, 'note' => mb_substr(input($_POST, 'note'), 0, 250) ?: null, 'created_by' => me_id()]);
                flash('success', 'Payment promise recorded.'); break;
            case 'remind':
                $t = ai_reminder_text($c);
                ai_draft('payment_reminder', ['customer_id' => $c['id'], 'to_email' => $c['billing_email'] ?: $c['email'], 'subject' => $t['subject'], 'body' => $t['body']]);
                flash('success', 'Reminder drafted. Review and send it from the Outbox.'); break;
        }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/finance/collections.php');
}
ai_scan();
$rows = q_all("SELECT c.id, c.name, c.credit_limit, c.credit_hold, c.hold_reason,
    COALESCE(SUM(b),0) total, COALESCE(SUM(IF(age <= 0, b, 0)),0) a0, COALESCE(SUM(IF(age BETWEEN 1 AND 30, b, 0)),0) a30, COALESCE(SUM(IF(age BETWEEN 31 AND 60, b, 0)),0) a60, COALESCE(SUM(IF(age > 60, b, 0)),0) a90
    FROM customers c LEFT JOIN (SELECT customer_id, (total - paid - credited) * exchange_rate b, DATEDIFF(?, due_date) age FROM invoices WHERE status IN ('issued','partial')) i ON i.customer_id = c.id
    WHERE c.is_active = 1 GROUP BY c.id HAVING total > 0 OR c.credit_hold = 1", [app_today()]);
usort($rows, fn($x, $y) => [$y['total'] - $y['a0'], (float) $y['total']] <=> [$x['total'] - $x['a0'], (float) $x['total']]);
$promises = q_all("SELECT p.*, c.name FROM payment_promises p JOIN customers c ON c.id = p.customer_id ORDER BY FIELD(p.status, 'broken','open','kept','cancelled'), p.promise_date LIMIT 30");
$pageTitle = 'Credit & collections';
require __DIR__ . '/../includes/header.php';
page_header('Credit & collections', 'Who owes what, how old it is, and what has been promised.');
$sum = fn($k) => array_sum(array_column($rows, $k));
?>
<div class="kpi-grid"><?= kpi('Outstanding', format_money_short($sum('total')), 'wallet', 'blue') ?><?= kpi('Overdue', format_money_short($sum('a30') + $sum('a60') + $sum('a90')), 'alarm-clock', 'red') ?><?= kpi('Over 60 days', format_money_short($sum('a90')), 'siren', 'amber') ?><?= kpi('On credit hold', (string) count(array_filter($rows, fn($r) => $r['credit_hold'])), 'shield-alert', 'purple') ?></div>
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Customer</th><th class="num">Not due</th><th class="num">1–30</th><th class="num">31–60</th><th class="num">60+</th><th class="num">Total / limit</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($rows as $r): $over = $r['credit_limit'] > 0 && $r['total'] > $r['credit_limit']; ?>
<tr><td><a class="link" href="<?= e(app_url('/crm/customer_view.php?id=' . $r['id'])) ?>"><?= e($r['name']) ?></a><?= $r['credit_hold'] ? '<div><span class="badge badge-error">On hold</span> <span class="cell-sub">' . e($r['hold_reason']) . '</span></div>' : '' ?></td>
  <?php foreach (['a0', 'a30', 'a60', 'a90'] as $k): ?><td class="num"><?= $r[$k] > 0 ? format_money_short($r[$k]) : '—' ?></td><?php endforeach; ?>
  <td class="num strong <?= $over ? 'text-error' : '' ?>"><?= format_money_short($r['total']) ?><div class="cell-sub">limit <?= $r['credit_limit'] > 0 ? format_money_short($r['credit_limit']) : '—' ?></div></td>
  <td><div class="flex gap-2" style="flex-wrap:wrap">
    <?php if ($r['a30'] + $r['a60'] + $r['a90'] > 0) echo post_btn('remind', ['cid' => $r['id']], 'Draft reminder', 'btn btn-secondary btn-sm', '', 'mail'); ?>
    <?php if (can('customers.credit')) echo $r['credit_hold'] ? post_btn('release', ['cid' => $r['id']], 'Release', 'btn btn-secondary btn-sm', 'Release the credit hold?') : post_btn('hold', ['cid' => $r['id']], 'Hold', 'btn btn-ghost btn-sm', 'Put this customer on credit hold? New bookings will be blocked.'); ?>
  </div></td></tr>
<?php endforeach; ?></tbody></table><?php if (!$rows) echo empty_state('check-circle-2', 'Nothing outstanding'); ?></div></div>
<div class="layout-2-1 mt-3">
  <div class="card flush"><div class="card-head"><h3>Payment promises</h3></div><div class="table-wrap"><table class="data-table"><tbody><?php foreach ($promises as $p): ?><tr><td><?= e($p['name']) ?><div class="cell-sub"><?= e($p['note']) ?></div></td><td class="num"><?= format_money($p['amount']) ?></td><td><?= e(fmt_date($p['promise_date'])) ?></td><td><?= status_badge($p['status'] === 'broken' ? 'overdue' : ($p['status'] === 'kept' ? 'done' : $p['status'])) ?></td></tr><?php endforeach; ?></tbody></table><?php if (!$promises) echo empty_state('calendar-check', 'No promises recorded'); ?></div></div>
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="promise"><div class="card-head"><h3>Record a promise</h3></div><?= sel('Customer', 'cid', array_column($rows, 'name', 'id'), null, 'Choose…', 'required') ?><?= fld('Amount (' . base_currency() . ')', 'amount', '', 'number', 'step="0.01" min="1" required') ?><?= fld('Promised date', 'date', '', 'date', 'required') ?><?= fld('Note', 'note', '', 'text', 'maxlength="250"', '', true) ?><button class="btn btn-primary btn-sm">Save</button></form>
</div>
<?php require __DIR__ . '/../includes/footer.php';
