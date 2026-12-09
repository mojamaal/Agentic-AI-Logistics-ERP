<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('quotes.view');
$pdo = db(); $id = input_int($_GET, 'id'); $me = current_user(); $today = app_today();
function load_quote(int $id): ?array
{
    $s = db()->prepare('SELECT q.*, c.name AS customer_name, c.email AS customer_email, c.contact_person, po.name AS origin_name, po.code AS origin_code, pd.name AS dest_name, pd.code AS dest_code, pa.name AS carrier_name, u.full_name AS owner_name, sh.job_no
        FROM quotations q JOIN customers c ON c.id = q.customer_id LEFT JOIN ports po ON po.id = q.origin_port_id LEFT JOIN ports pd ON pd.id = q.dest_port_id LEFT JOIN partners pa ON pa.id = q.carrier_id LEFT JOIN users u ON u.id = q.owner_id LEFT JOIN shipments sh ON sh.id = q.shipment_id WHERE q.id = :i');
    $s->execute([':i' => $id]); return $s->fetch() ?: null;
}
$q = load_quote($id);
if (!$q) { flash('error', 'Quotation not found.'); redirect('/sales/quotations.php'); }

if (is_post()) {
    verify_csrf(); $a = input($_POST, 'action');
    try {
        if (!can('quotes.create') && !can('quotes.convert') && !can('quotes.approve')) deny_access();
        switch ($a) {
            case 'send':
                if (!in_array($q['status'], ['draft', 'approved'])) throw new RuntimeException('This quotation cannot be sent in its current state.');
                if (quote_needs_approval($q)) {
                    approval_request('quote_margin', 'quotation', $id, 'Low-margin quotation ' . $q['quote_no'] . ' · ' . $q['customer_name'], 'Margin ' . number_format($q['margin_pct'], 1) . '% vs target ' . (float) approval_rule('quote_margin')['threshold'] . '% · total ' . fmt_ccy($q['total_sell'], $q['currency']), '/sales/quote_view.php?id=' . $id);
                    $pdo->prepare("UPDATE quotations SET status = 'pending_approval' WHERE id = :i")->execute([':i' => $id]);
                    flash('warning', 'The margin is below target, so the quotation was sent to the Sales Manager for approval.');
                } else {
                    $pdo->prepare("UPDATE quotations SET status = 'sent', sent_at = NOW() WHERE id = :i")->execute([':i' => $id]);
                    log_activity('quote_sent', "Quotation {$q['quote_no']} marked as sent", 'quotation', $id);
                    task_create('Follow up quotation ' . $q['quote_no'] . ' · ' . $q['customer_name'], 'Ask the customer for a decision before it expires on ' . fmt_date($q['validity_date']), date('Y-m-d', min(strtotime($q['validity_date'] ?: $today), strtotime($today . ' +3 days'))), $q['owner_id'], null, 'quotation', $id, '/sales/quote_view.php?id=' . $id, 'normal', 'qfu:' . $id . ':' . $q['revision']);
                    if ($q['lead_id']) $pdo->prepare("UPDATE leads SET stage = 'quoted' WHERE id = :l AND stage IN ('new','qualified')")->execute([':l' => $q['lead_id']]);
                    flash('success', 'Quotation marked as sent. A follow-up task was created.');
                }
                break;
            case 'email':
                $st = send_logged_mail(input($_POST, 'to'), 'Quotation ' . $q['quote_no'] . ' · ' . setting('company_name'), "Dear " . ($q['contact_person'] ?: 'Sir / Madam') . ",\n\nThank you for your inquiry. Please find our quotation {$q['quote_no']} for " . ($q['origin_name'] ?? '') . ' to ' . ($q['dest_name'] ?? '') . " — total " . fmt_ccy($q['total_sell'], $q['currency']) . ", valid until " . fmt_date($q['validity_date']) . ".\n\nView / print: " . app_url('/sales/quote_print.php?id=' . $id) . "\n\n" . input($_POST, 'message') . "\n\nBest regards,\n{$me['full_name']}\n" . setting('company_name'), 'quotation', $id);
                if (in_array($q['status'], ['draft', 'approved']) && !quote_needs_approval($q)) $pdo->prepare("UPDATE quotations SET status = 'sent', sent_at = NOW() WHERE id = :i")->execute([':i' => $id]);
                log_activity('quote_email', "Quotation {$q['quote_no']} e-mailed to " . input($_POST, 'to') . " ($st)", 'quotation', $id);
                flash($st === 'sent' ? 'success' : 'info', $st === 'sent' ? 'E-mail sent.' : 'E-mail recorded in the e-mail log (outgoing mail is not enabled on this server).');
                break;
            case 'accept':
                if ($q['status'] !== 'sent') throw new RuntimeException('Only a sent quotation can be accepted.');
                $pdo->prepare("UPDATE quotations SET status = 'accepted', decided_at = NOW() WHERE id = :i")->execute([':i' => $id]);
                task_done_by_key('qfu:' . $id . ':' . $q['revision']); log_activity('quote_accept', "Customer accepted {$q['quote_no']}", 'quotation', $id);
                if (!empty($_POST['convert'])) { $sid = quote_convert($id); flash('success', 'Quotation accepted and converted into booking.'); redirect('/ops/shipment_view.php?id=' . $sid); }
                flash('success', 'Quotation marked as accepted — convert it to a booking.');
                break;
            case 'reject':
                $r = input($_POST, 'reason'); if ($r === '') throw new RuntimeException('Record why the quotation was rejected.');
                $pdo->prepare("UPDATE quotations SET status = 'rejected', rejection_reason = :r, decided_at = NOW() WHERE id = :i AND status IN ('sent','accepted','approved','draft')")->execute([':r' => $r, ':i' => $id]);
                task_done_by_key('qfu:' . $id . ':' . $q['revision']); log_activity('quote_reject', "Quotation {$q['quote_no']} rejected — $r", 'quotation', $id);
                if ($q['lead_id']) $pdo->prepare("UPDATE leads SET stage = 'lost', lost_reason = :r WHERE id = :l")->execute([':r' => $r, ':l' => $q['lead_id']]);
                flash('info', 'Quotation marked as rejected.');
                break;
            case 'convert':
                if (!can('quotes.convert')) deny_access();
                $sid = quote_convert($id); flash('success', 'Booking created from the quotation — job ' . shipment_get($sid)['job_no'] . '.'); redirect('/ops/shipment_view.php?id=' . $sid);
            case 'revise':
                $nid = quote_revise($id); flash('success', 'A new revision was created. Adjust it and send it again.'); redirect('/sales/quote_form.php?id=' . $nid);
            case 'followup':
                $d = input_date($_POST, 'due'); if (!$d) throw new RuntimeException('Pick a follow-up date.');
                task_create('Follow up quotation ' . $q['quote_no'] . ' · ' . $q['customer_name'], input($_POST, 'note') ?: null, $d, $q['owner_id'] ?: $me['id'], null, 'quotation', $id, '/sales/quote_view.php?id=' . $id);
                flash('success', 'Follow-up scheduled.');
                break;
            case 'approve_now': case 'reject_approval':
                $ap = $pdo->prepare("SELECT id FROM approvals WHERE entity_type = 'quotation' AND entity_id = :i AND status = 'pending' ORDER BY id DESC LIMIT 1"); $ap->execute([':i' => $id]); $apId = (int) $ap->fetchColumn();
                if (!$apId) throw new RuntimeException('No pending approval.');
                approval_decide($apId, $a === 'approve_now', input($_POST, 'note')); flash('success', 'Decision recorded.');
                break;
        }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/sales/quote_view.php?id=' . $id);
}
expire_quotes(); $q = load_quote($id);
$lines = $pdo->prepare('SELECT ql.*, cc.code FROM quotation_lines ql LEFT JOIN charge_codes cc ON cc.id = ql.charge_code_id WHERE ql.quotation_id = :i ORDER BY ql.sort'); $lines->execute([':i' => $id]); $lines = $lines->fetchAll();
$by = []; foreach ($lines as $l) $by[$l['section']][] = $l;
$hist = $pdo->prepare("SELECT a.*, u.full_name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.entity_type = 'quotation' AND a.entity_id = :i ORDER BY a.id DESC LIMIT 15"); $hist->execute([':i' => $id]); $hist = $hist->fetchAll();
$revs = $pdo->prepare('SELECT id, revision, status, total_sell, currency FROM quotations WHERE quote_no = :n ORDER BY revision DESC'); $revs->execute([':n' => $q['quote_no']]); $revs = $revs->fetchAll();
$flow = ['draft' => 'Draft', 'sent' => 'Sent', 'accepted' => 'Accepted', 'converted' => 'Booked'];
$cur = in_array($q['status'], ['pending_approval', 'approved']) ? 'draft' : ($q['status'] === 'converted' ? 'converted' : $q['status']);
$needsAppr = quote_needs_approval($q); $pendingApproval = approval_status('quote_margin', 'quotation', $id) === 'pending';
$pageTitle = $q['quote_no'];
require __DIR__ . '/../includes/header.php';
$actions = btn_link('/sales/quote_print.php?id=' . $id, 'Print / PDF', 'printer');
if (can('quotes.create') && in_array($q['status'], ['draft', 'approved'])) $actions .= ' ' . btn_link('/sales/quote_form.php?id=' . $id, 'Edit', 'pencil');
page_header($q['quote_no'] . ' · Rev ' . (int) $q['revision'], e($q['customer_name']) . ' · ' . status_badge($q['status']) . ' · valid until ' . e(fmt_date($q['validity_date'])), $actions, [['Quotations', '/sales/quotations.php'], [$q['quote_no'], null]]);
if (!in_array($q['status'], ['rejected', 'expired', 'revised'])) echo workflow_steps($flow, $cur);
// ---- Guidance banner ---
if ($pendingApproval): echo next_step('shield-alert', 'Waiting for manager approval', 'The margin (' . number_format($q['margin_pct'], 1) . '%) is below the ' . (float) approval_rule('quote_margin')['threshold'] . '% target. It can be sent once a Sales Manager approves.', can('quotes.approve') ? '<form method="post" class="flex gap-2">' . csrf_field() . '<input class="form-control sm" name="note" placeholder="Note (required to reject)"><button class="btn btn-danger-outline btn-sm" name="action" value="reject_approval" data-no-busy>Reject</button><button class="btn btn-success btn-sm" name="action" value="approve_now" data-no-busy>Approve</button></form>' : '', 'warn');
elseif (in_array($q['status'], ['draft', 'approved']) && can('quotes.create')): echo next_step('send', $needsAppr ? 'Margin is below target' : 'Ready to send to the customer', $needsAppr ? 'Sending will ask the Sales Manager to approve this quotation first.' : 'Send it by e-mail (or mark it sent after you share the PDF). A follow-up task is created automatically.', modal_btn('mailModal', 'E-mail to customer', 'mail', 'btn btn-primary btn-sm') . post_btn('send', [], $needsAppr ? 'Request approval' : 'Mark as sent', 'btn btn-secondary btn-sm', '', 'send'), $needsAppr ? 'warn' : 'info');
elseif ($q['status'] === 'sent'): echo next_step('phone-call', 'Waiting for the customer', 'Record their decision. Accepting can create the booking immediately — nothing is typed again.', (can('quotes.convert') ? post_btn('accept', ['convert' => 1], 'Accepted — create booking', 'btn btn-success btn-sm', '', 'check-check') : '') . post_btn('accept', [], 'Accepted', 'btn btn-secondary btn-sm') . modal_btn('rejModal', 'Rejected', 'x', 'btn btn-danger-outline btn-sm'));
elseif ($q['status'] === 'accepted' && can('quotes.convert')): echo next_step('ship', 'Accepted — create the booking', 'This creates the shipment job with the cargo, route and all charges from this quotation.', post_btn('convert', [], 'Convert to booking', 'btn btn-primary btn-sm', '', 'ship'), 'good');
elseif ($q['status'] === 'converted'): echo next_step('check-circle-2', 'Converted to booking', 'Job ' . e($q['job_no']) . ' carries this quotation’s charges.', btn_link('/ops/shipment_view.php?id=' . $q['shipment_id'], 'Open job ' . $q['job_no'], 'ship', 'btn btn-primary btn-sm'), 'good');
elseif (in_array($q['status'], ['rejected', 'expired'])): echo next_step('refresh-cw', 'This quotation is ' . $q['status'], ($q['rejection_reason'] ? 'Reason: ' . e($q['rejection_reason']) . '. ' : '') . 'Create a revision with updated rates to try again.', can('quotes.create') ? post_btn('revise', [], 'Create revision', 'btn btn-primary btn-sm', '', 'copy') : '', 'bad'); endif;
?>
<div class="layout-2-1">
<div class="grid-gap">
  <div class="card flush"><div class="card-head"><div><h3>Charges</h3><div class="sub">Currency <?= e($q['currency']) ?> · internal view with buying cost and margin</div></div></div>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>Charge</th><th class="num">Qty</th><th class="num">Buy</th><th class="num">Sell</th><th class="num">Buy total</th><th class="num">Sell total</th><th class="num">Margin</th></tr></thead><tbody>
    <?php foreach (quote_sections() as $sk => $sl): if (empty($by[$sk])) continue; ?><tr class="row-muted"><td colspan="7" class="strong" style="background:var(--surface-soft)"><?= e($sl) ?></td></tr>
      <?php foreach ($by[$sk] as $l): $m = $l['sell_total'] - $l['buy_total']; ?><tr><td><?= e($l['description']) ?><?= $l['code'] ? '<div class="cell-sub mono">' . e($l['code']) . '</div>' : '' ?></td><td class="num"><?= rtrim(rtrim(number_format($l['qty'], 3), '0'), '.') ?> <span class="text-muted text-sm"><?= e($l['basis']) ?></span></td><td class="num"><?= number_format($l['buy_unit'], 2) ?></td><td class="num"><?= number_format($l['sell_unit'], 2) ?></td><td class="num"><?= number_format($l['buy_total'], 2) ?></td><td class="num strong"><?= number_format($l['sell_total'], 2) ?></td><td class="num <?= $m < 0 ? 'text-error' : '' ?>"><?= number_format($m, 2) ?></td></tr><?php endforeach; endforeach; ?></tbody>
    <tfoot><tr><td colspan="4" class="text-right">Total</td><td class="num"><?= number_format($q['total_buy'], 2) ?></td><td class="num"><?= number_format($q['total_sell'], 2) ?></td><td class="num"><?= number_format($q['margin'], 2) ?> · <?= margin_badge((float) $q['margin_pct']) ?></td></tr></tfoot></table></div></div>
  <?php if ($q['notes']): ?><div class="callout"><strong>Notes to customer:</strong> <?= nl2br(e($q['notes'])) ?></div><?php endif; ?>
  <div class="card"><h3 class="mb-3">History</h3><ul class="timeline"><?php foreach ($hist as $h): ?><li><span class="t-dot"></span><div><div class="strong"><?= e($h['details']) ?></div><div class="text-muted text-sm"><?= e($h['full_name'] ?: 'System') ?> · <?= e(fmt_datetime($h['created_at'])) ?></div></div></li><?php endforeach; ?></ul></div>
</div>
<div class="grid-gap">
  <div class="card"><h3 class="mb-3">Shipment</h3><dl class="kv">
    <dt>Route</dt><dd><?= route_html($q['origin_name'], $q['dest_name']) ?></dd><dt>Flow</dt><dd><?= e(ucfirst($q['direction'])) ?> · <?= e(mode_label($q['mode'])) ?> · <?= e($q['shipment_type']) ?></dd><dt>Incoterm</dt><dd><?= e($q['incoterm'] ?: '—') ?></dd>
    <dt>Cargo</dt><dd><?= e($q['cargo_desc'] ?: '—') ?></dd><dt>Quantity</dt><dd><?= (int) $q['packages'] ?: '—' ?> pkgs · <?= e(fmt_kg($q['gross_kg'])) ?> · <?= e(fmt_cbm($q['volume_cbm'])) ?></dd><dt>Chargeable</dt><dd><?= e(fmt_kg($q['chargeable_kg'])) ?></dd>
    <?php if ($q['equipment_desc']): ?><dt>Equipment</dt><dd><?= e($q['equipment_desc']) ?></dd><?php endif; ?><dt>Carrier</dt><dd><?= e($q['carrier_name'] ?: '—') ?></dd><dt>Transit</dt><dd><?= $q['transit_days'] ? (int) $q['transit_days'] . ' days' : '—' ?></dd><dt>Payment</dt><dd><?= e($q['payment_terms'] ?: '—') ?></dd><dt>Prepared by</dt><dd><?= e($q['owner_name']) ?></dd></dl>
    <?php if ($q['is_dg']): ?><div class="callout warn mt-3"><?= icon('flask-conical', 14) ?> Dangerous goods — declaration and approval required at booking.</div><?php endif; ?></div>
  <?php if (count($revs) > 1): ?><div class="card"><h3 class="mb-3">Revisions</h3><?php foreach ($revs as $r): ?><div class="flex-between" style="padding:5px 0"><a class="link" href="<?= e(app_url('/sales/quote_view.php?id=' . $r['id'])) ?>">Rev <?= (int) $r['revision'] ?></a><span><?= status_badge($r['status']) ?> <span class="text-sm"><?= fmt_ccy($r['total_sell'], $r['currency']) ?></span></span></div><?php endforeach; ?></div><?php endif; ?>
  <?php if (can('quotes.create') && in_array($q['status'], ['sent', 'accepted', 'rejected', 'expired', 'approved'])): ?><div class="card"><h3 class="mb-3">Follow-up</h3>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="followup"><?= fld('Follow up on', 'due', date('Y-m-d', strtotime($today . ' +2 days')), 'date', 'required') ?><?= fld('Note', 'note', '', 'text', 'maxlength="200"', '', true) ?><button class="btn btn-secondary btn-sm" type="submit"><?= icon('calendar-plus', 14) ?> Schedule</button></form>
    <?php if ($q['status'] !== 'revised' && can('quotes.create')): ?><div class="mt-3"><?= post_btn('revise', [], 'Create revision', 'btn btn-ghost btn-sm', 'Create a new revision of this quotation?', 'copy') ?></div><?php endif; ?></div><?php endif; ?>
</div></div>
<?php modal_start('mailModal', 'E-mail quotation to customer', 'sm'); ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="email"><?= fld('To', 'to', $q['customer_email'], 'email', 'required') ?><?= txt('Message', 'message', '', 3) ?><div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit"><?= icon('send', 14) ?> Send</button></div></form><?php modal_end();
modal_start('rejModal', 'Why was the quotation rejected?', 'sm'); ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reject"><?= sel('Reason', 'reason', ['Price too high' => 'Price too high', 'Transit time too long' => 'Transit time too long', 'Chose another forwarder' => 'Chose another forwarder', 'Shipment postponed / cancelled' => 'Shipment postponed / cancelled', 'No response' => 'No response', 'Other' => 'Other'], '', null, 'required') ?><div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-danger" type="submit">Mark rejected</button></div></form><?php modal_end(); require __DIR__ . '/../includes/footer.php'; ?>
