<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('crm.view');
$pdo = db(); $id = input_int($_GET, 'id'); $me = current_user();
$s = $pdo->prepare('SELECT l.*, u.full_name AS owner_name, po.name AS origin_name, pd.name AS dest_name, c.name AS customer_name FROM leads l LEFT JOIN users u ON u.id = l.owner_id LEFT JOIN ports po ON po.id = l.origin_port_id LEFT JOIN ports pd ON pd.id = l.dest_port_id LEFT JOIN customers c ON c.id = l.customer_id WHERE l.id = :i');
$s->execute([':i' => $id]); $l = $s->fetch();
if (!$l) { flash('error', 'Lead not found.'); redirect('/crm/leads.php'); }

if (is_post() && can('crm.edit')) {
    verify_csrf(); $a = input($_POST, 'action');
    try {
        $act = fn($type, $note) => $pdo->prepare('INSERT INTO lead_activities (lead_id, activity_type, note, user_id) VALUES (:l,:t,:n,:u)')->execute([':l' => $id, ':t' => $type, ':n' => mb_substr($note, 0, 500), ':u' => $me['id']]);
        if ($a === 'note') {
            $n = input($_POST, 'note'); if ($n === '') throw new RuntimeException('Write a short note.');
            $act(input($_POST, 'type', 'note'), $n);
            $fu = input_date($_POST, 'follow_up');
            if ($fu) { task_create('Follow up with ' . $l['company_name'], $n, $fu, $l['owner_id'], null, 'lead', $id, '/crm/lead_view.php?id=' . $id, 'normal'); if (!in_array($l['stage'], ['won', 'lost', 'follow_up'])) $pdo->prepare("UPDATE leads SET stage = 'follow_up' WHERE id = :i")->execute([':i' => $id]); }
            $pdo->prepare("UPDATE tasks SET status = 'done', completed_at = NOW() WHERE entity_type = 'lead' AND entity_id = :i AND status = 'open' AND due_date <= CURDATE()")->execute([':i' => $id]);
            flash('success', 'Activity recorded.');
        } elseif ($a === 'stage') {
            $st = input($_POST, 'stage');
            if (!isset(lead_stages()[$st])) throw new RuntimeException('Unknown stage.');
            if ($st === 'lost') { $r = input($_POST, 'lost_reason'); if ($r === '') throw new RuntimeException('Record why the lead was lost.'); $pdo->prepare("UPDATE leads SET stage = 'lost', lost_reason = :r WHERE id = :i")->execute([':r' => $r, ':i' => $id]); $act('stage', 'Marked as lost — ' . $r); $pdo->prepare("UPDATE tasks SET status = 'cancelled' WHERE entity_type = 'lead' AND entity_id = :i AND status = 'open'")->execute([':i' => $id]); }
            else { $pdo->prepare('UPDATE leads SET stage = :s, lost_reason = NULL WHERE id = :i')->execute([':s' => $st, ':i' => $id]); $act('stage', 'Stage changed to ' . lead_stages()[$st]); }
            log_change('lead_stage', 'Lead stage', lead_stages()[$l['stage']], lead_stages()[$st], 'lead', $id, $l['lead_no']);
            flash('success', 'Stage updated.');
        } elseif ($a === 'to_customer') {
            if ($l['customer_id']) throw new RuntimeException('This lead is already linked to a customer.');
            $code = 'C' . str_pad((string) ((int) $pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(code, 2) AS UNSIGNED)),0) FROM customers WHERE code REGEXP '^C[0-9]+$'")->fetchColumn() + 1), 4, '0', STR_PAD_LEFT);
            $pdo->prepare("INSERT INTO customers (code, name, customer_type, contact_person, email, phone, owner_id, branch_id, created_by, currency) VALUES (:c,:n,:t,:cp,:e,:p,:o,:b,:u,'USD')")
                ->execute([':c' => $code, ':n' => $l['company_name'], ':t' => $l['direction'] === 'export' ? 'exporter' : 'importer', ':cp' => $l['contact_person'], ':e' => $l['email'], ':p' => $l['phone'], ':o' => $l['owner_id'], ':b' => $me['branch_id'], ':u' => $me['id']]);
            $cid = (int) $pdo->lastInsertId();
            $pdo->prepare('UPDATE leads SET customer_id = :c WHERE id = :i')->execute([':c' => $cid, ':i' => $id]);
            log_activity('customer_create', "Customer {$l['company_name']} ($code) created from lead {$l['lead_no']}", 'customer', $cid);
            flash('success', 'Customer record created — complete their credit terms and billing details.'); redirect('/crm/customer_form.php?id=' . $cid);
        }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/crm/lead_view.php?id=' . $id);
}
$acts = $pdo->prepare('SELECT a.*, u.full_name FROM lead_activities a LEFT JOIN users u ON u.id = a.user_id WHERE a.lead_id = :i ORDER BY a.id DESC'); $acts->execute([':i' => $id]); $acts = $acts->fetchAll();
$quotes = $pdo->prepare('SELECT * FROM quotations WHERE lead_id = :i ORDER BY id DESC'); $quotes->execute([':i' => $id]); $quotes = $quotes->fetchAll();
$tasks = $pdo->prepare("SELECT * FROM tasks WHERE entity_type = 'lead' AND entity_id = :i AND status = 'open' ORDER BY due_date"); $tasks->execute([':i' => $id]); $tasks = $tasks->fetchAll();
$flow = ['new' => 'New', 'qualified' => 'Qualified', 'quoted' => 'Quoted', 'follow_up' => 'Follow-up', 'won' => 'Won'];
$pageTitle = $l['lead_no'];
require __DIR__ . '/../includes/header.php';
$acts_html = '';
if (can('crm.edit')) $acts_html = btn_link('/crm/lead_form.php?id=' . $id, 'Edit', 'pencil') . ' ' . (can('quotes.create') && $l['stage'] !== 'lost' ? btn_link('/sales/quote_form.php?lead_id=' . $id, 'Create quotation', 'file-text', 'btn btn-primary') : '');
page_header($l['company_name'], '<span class="mono">' . e($l['lead_no']) . '</span> · ' . status_badge($l['stage']) . ' · owner ' . e($l['owner_name'] ?: '—'), $acts_html, [['Leads', '/crm/leads.php'], [$l['lead_no'], null]]);
if ($l['stage'] === 'lost') echo '<div class="callout bad mb-4"><strong>Lost:</strong> ' . e($l['lost_reason']) . '</div>';
else echo workflow_steps($flow, $l['stage']);
$next = null;
if ($l['stage'] === 'new' || $l['stage'] === 'qualified') $next = next_step('file-text', 'Next: prepare the quotation', 'Use the rate library — the quotation is pre-filled from this lead.', can('quotes.create') ? btn_link('/sales/quote_form.php?lead_id=' . $id, 'Create quotation', 'file-text', 'btn btn-primary btn-sm') : '');
elseif ($l['stage'] === 'quoted') $next = next_step('phone-call', 'Quotation sent — follow up', 'Record the customer’s response below, then mark the lead as won or lost.');
if ($next) echo $next;
?>
<div class="layout-2-1">
<div class="grid-gap">
  <div class="card"><h3 class="mb-3">Inquiry</h3>
    <div class="facts">
      <div class="fact"><div class="fl">Customer</div><div class="fv"><?= $l['customer_id'] ? '<a class="link" href="' . e(app_url('/crm/customer_view.php?id=' . $l['customer_id'])) . '">' . e($l['customer_name']) . '</a>' : 'New prospect' ?></div></div>
      <div class="fact"><div class="fl">Contact</div><div class="fv"><?= e($l['contact_person'] ?: '—') ?><div class="text-muted text-sm"><?= e($l['phone']) ?> <?= e($l['email']) ?></div></div></div>
      <div class="fact"><div class="fl">Flow · Mode</div><div class="fv"><?= e(ucfirst($l['direction'])) ?> · <?= icon(mode_icon($l['mode']), 14) ?> <?= e(mode_label($l['mode'])) ?></div></div>
      <div class="fact"><div class="fl">Route</div><div class="fv"><?= route_html($l['origin_name'], $l['dest_name']) ?></div></div>
      <div class="fact"><div class="fl">Cargo</div><div class="fv"><?= e($l['cargo_desc'] ?: '—') ?><div class="text-muted text-sm"><?= $l['est_weight_kg'] ? e(fmt_kg($l['est_weight_kg'])) : '' ?> <?= $l['est_cbm'] ? e(fmt_cbm($l['est_cbm'])) : '' ?></div></div></div>
      <div class="fact"><div class="fl">Expected revenue</div><div class="fv"><?= $l['est_value'] ? format_money($l['est_value']) : '—' ?></div></div>
      <div class="fact"><div class="fl">Source</div><div class="fv"><?= e($l['source'] ?: '—') ?></div></div>
      <div class="fact"><div class="fl">Decision by</div><div class="fv"><?= $l['expected_close'] ? due_badge($l['expected_close']) : '—' ?></div></div>
    </div></div>
  <?php if ($quotes): ?><div class="card flush"><div class="card-head"><h3>Quotations</h3></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Quotation</th><th>Status</th><th class="num">Total</th><th>Valid until</th></tr></thead><tbody>
    <?php foreach ($quotes as $q): ?><tr><td><a class="link mono" href="<?= e(app_url('/sales/quote_view.php?id=' . $q['id'])) ?>"><?= e($q['quote_no']) ?> Rev <?= (int) $q['revision'] ?></a></td><td><?= status_badge($q['status']) ?></td><td class="num"><?= fmt_ccy($q['total_sell'], $q['currency']) ?></td><td><?= e(fmt_date($q['validity_date'])) ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
  <div class="card"><h3 class="mb-3">Activity</h3>
    <?php if (can('crm.edit')): ?><form method="post" class="mb-4"><?= csrf_field() ?><input type="hidden" name="action" value="note">
      <div class="form-row"><?= sel('Type', 'type', ['note' => 'Note', 'call' => 'Phone call', 'email' => 'E-mail', 'meeting' => 'Meeting'], 'call') ?><?= fld('Schedule next follow-up', 'follow_up', '', 'date', 'min="' . app_today() . '"', '', true) ?></div>
      <?= fld('What happened?', 'note', '', 'text', 'maxlength="500" required placeholder="e.g. Customer wants 40HC rates for February — sent indicative price"') ?><button class="btn btn-secondary btn-sm" type="submit"><?= icon('plus', 14) ?> Log activity</button></form><?php endif; ?>
    <ul class="timeline"><?php foreach ($acts as $a): ?><li><span class="t-dot"></span><div><div class="strong"><?= e($a['note']) ?></div><div class="text-muted text-sm"><?= e(ucfirst($a['activity_type'])) ?> · <?= e($a['full_name'] ?: 'System') ?> · <?= e(fmt_datetime($a['created_at'])) ?></div></div></li><?php endforeach; ?></ul></div>
</div>
<div class="grid-gap">
  <?php if (can('crm.edit') && !in_array($l['stage'], ['won', 'lost'])): ?><div class="card"><h3 class="mb-3">Move this lead</h3>
    <?php foreach (['qualified' => 'Qualified', 'quoted' => 'Quoted', 'follow_up' => 'In follow-up', 'won' => 'Customer accepted — won'] as $k => $lbl): if ($k === $l['stage']) continue; ?><div class="mb-2"><?= post_btn('stage', ['stage' => $k], $lbl, 'btn btn-secondary btn-sm btn-block') ?></div><?php endforeach; ?>
    <?= modal_btn('lostModal', 'Mark as lost', 'x-circle', 'btn btn-danger-outline btn-sm btn-block') ?></div><?php endif; ?>
  <?php if (can('crm.edit') && !$l['customer_id']): ?><div class="card"><h3 class="mb-2">Not a customer yet</h3><p class="text-muted text-sm">Create a customer record from this lead to quote and book.</p><?= post_btn('to_customer', [], 'Create customer record', 'btn btn-primary btn-sm btn-block', '', 'user-plus') ?></div><?php endif; ?>
  <div class="card"><h3 class="mb-3">Open follow-ups</h3><?php foreach ($tasks as $t): ?><div class="flex-between" style="padding:6px 0"><span class="text-sm"><?= e($t['title']) ?></span><?= due_badge($t['due_date']) ?></div><?php endforeach; if (!$tasks) echo '<div class="text-muted text-sm">None scheduled.</div>'; ?></div>
</div></div>
<?php modal_start('lostModal', 'Why was the lead lost?', 'sm'); ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="stage"><input type="hidden" name="stage" value="lost">
<?= sel('Reason', 'lost_reason', ['Price too high' => 'Price too high', 'Chose another forwarder' => 'Chose another forwarder', 'Shipment cancelled' => 'Shipment cancelled', 'No response' => 'No response', 'Service not available' => 'Service not available', 'Other' => 'Other'], '', null, 'required') ?>
<div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-danger" type="submit">Mark as lost</button></div></form><?php modal_end(); require __DIR__ . '/../includes/footer.php'; ?>
