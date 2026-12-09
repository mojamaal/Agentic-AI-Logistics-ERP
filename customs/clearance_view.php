<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('customs.view');
$pdo = db(); $id = input_int($_GET, 'id'); $today = app_today(); $canManage = can('customs.manage');
$load = function () use ($pdo, $id) { $s = $pdo->prepare('SELECT c.*, pa.name AS broker, u.full_name AS assignee FROM customs_clearances c LEFT JOIN partners pa ON pa.id = c.broker_id LEFT JOIN users u ON u.id = c.assigned_to WHERE c.id = :i'); $s->execute([':i' => $id]); return $s->fetch(); };
$c = $load(); if (!$c) { flash('error', 'Clearance not found.'); redirect('/customs/clearances.php'); }
$s = shipment_require((int) $c['shipment_id']);
$flow = ['docs_pending' => 'Documents', 'docs_checked' => 'Checked', 'declaration_prepared' => 'Declaration', 'submitted' => 'Submitted', 'duty_assessed' => 'Duty assessed', 'released' => 'Customs released', 'cargo_released' => 'Cargo released'];

if (is_post() && $canManage) {
    verify_csrf(); $a = input($_POST, 'action');
    try {
        $log = fn($st, $note) => $pdo->prepare('INSERT INTO customs_log (clearance_id, status, note, user_id) VALUES (:c,:s,:n,:u)')->execute([':c' => $id, ':s' => $st, ':n' => mb_substr($note, 0, 500), ':u' => current_user()['id']]);
        if ($a === 'checklist') {
            foreach ($_POST['item'] ?? [] as $k => $v) if (in_array($v, ['missing', 'received', 'checked', 'not_required'])) $pdo->prepare('UPDATE customs_checklist SET item_status = :s, notes = :n WHERE id = :i AND clearance_id = :c')->execute([':s' => $v, ':n' => input($_POST['note'] ?? [], (string) $k) ?: null, ':i' => (int) $k, ':c' => $id]);
            flash('success', 'Checklist updated.');
        } elseif ($a === 'doc_add') { $dt = input($_POST, 'doc_type'); if ($dt !== '') $pdo->prepare("INSERT INTO customs_checklist (clearance_id, doc_type, item_status) VALUES (:c,:d,'missing')")->execute([':c' => $id, ':d' => $dt]); flash('success', 'Item added.'); }
        elseif ($a === 'details') {
            $f = [':b' => input_int($_POST, 'broker_id') ?: null, ':dn' => input($_POST, 'declaration_no') ?: null, ':dd' => input_date($_POST, 'declaration_date'), ':hs' => input($_POST, 'hs_code') ?: null, ':cv' => input($_POST, 'customs_value') !== '' ? input_float($_POST, 'customs_value') : null, ':vc' => input($_POST, 'value_currency', 'USD'),
                ':du' => input_float($_POST, 'duty_amount'), ':va' => input_float($_POST, 'vat_amount'), ':ot' => input_float($_POST, 'other_taxes'), ':qn' => input($_POST, 'query_notes') ?: null, ':as' => input_int($_POST, 'assigned_to') ?: null, ':nt' => input($_POST, 'notes') ?: null];
            foreach (['duty_amount' => ':du', 'vat_amount' => ':va', 'other_taxes' => ':ot'] as $col => $k) if (abs((float) $c[$col] - $f[$k]) > 0.004) log_change('customs_amount', $col, format_money($c[$col]), format_money($f[$k]), 'shipment', (int) $c['shipment_id'], $c['clr_no']);
            $pdo->prepare('UPDATE customs_clearances SET broker_id=:b, declaration_no=:dn, declaration_date=:dd, hs_code=:hs, customs_value=:cv, value_currency=:vc, duty_amount=:du, vat_amount=:va, other_taxes=:ot, query_notes=:qn, assigned_to=:as, notes=:nt WHERE id=:id')->execute($f + [':id' => $id]); flash('success', 'Clearance details saved.');
        } elseif ($a === 'status') {
            $new = input($_POST, 'status'); if (!isset(customs_statuses()[$new])) throw new RuntimeException('Unknown status.');
            if (in_array($new, ['submitted', 'duty_assessed', 'released']) && !$c['declaration_no'] && !input($_POST, 'declaration_no')) throw new RuntimeException('Enter the declaration number (from the Customs system) before moving to this stage.');
            if ($new === 'released' && (int) $pdo->query("SELECT COUNT(*) FROM customs_checklist WHERE clearance_id = $id AND item_status = 'missing'")->fetchColumn()) throw new RuntimeException('Some required documents are still marked missing.');
            $note = input($_POST, 'note');
            $pdo->prepare('UPDATE customs_clearances SET status = :s, declaration_no = COALESCE(:dn, declaration_no), declaration_date = IF(:s2 = \'submitted\' AND declaration_date IS NULL, :t, declaration_date), released_at = IF(:s3 = \'released\', :t2, released_at), cargo_released_at = IF(:s4 = \'cargo_released\', :t3, cargo_released_at), query_notes = IF(:s5 IN (\'query\',\'examination\'), COALESCE(:n, query_notes), query_notes) WHERE id = :i')
                ->execute([':s' => $new, ':dn' => input($_POST, 'declaration_no') ?: null, ':s2' => $new, ':t' => $today, ':s3' => $new, ':t2' => $today, ':s4' => $new, ':t3' => $today, ':s5' => $new, ':n' => $note ?: null, ':i' => $id]);
            $log($new, $note ?: customs_statuses()[$new]); log_change('customs_status', 'Clearance status', customs_statuses()[$c['status']], customs_statuses()[$new], 'shipment', (int) $c['shipment_id'], $c['clr_no']);
            $mcode = ['released' => $c['clr_type'] === 'import' ? 'CUSTOMS_CLEARED' : 'EXPORT_CUSTOMS', 'cargo_released' => 'CARGO_RELEASED'][$new] ?? null;
            if ($mcode) { $mid = $pdo->prepare("SELECT id FROM shipment_milestones WHERE shipment_id = :s AND code = :c AND status <> 'completed'"); $mid->execute([':s' => $s['id'], ':c' => $mcode]); if ($m = $mid->fetchColumn()) milestone_complete((int) $m, $today, $c['clr_no'] . ' ' . customs_statuses()[$new]); }
            if ($new === 'released') { $pdo->prepare("UPDATE shipments SET customs_status = 'cleared' WHERE id = :i")->execute([':i' => $s['id']]); task_done_by_key('clr:' . $id); }
            if (in_array($new, ['query', 'examination'])) notify(null, 'operations', null, $s['job_no'] . ': customs ' . strtolower(customs_statuses()[$new]), $note, '/customs/clearance_view.php?id=' . $id, 'warning');
            flash('success', 'Status updated: ' . customs_statuses()[$new] . '.');
        } elseif ($a === 'pay_duty') {
            $amt = input_float($_POST, 'amount'); if ($amt <= 0) throw new RuntimeException('Enter the amount paid to Customs.');
            $code = (int) $pdo->query("SELECT id FROM charge_codes WHERE code = 'CUS-DUTY'")->fetchColumn(); $desc = 'Customs duty & taxes — declaration ' . ($c['declaration_no'] ?: $c['clr_no']);
            charge_save((int) $s['id'], 'buy', ['charge_code_id' => $code, 'description' => $desc, 'partner_id' => $c['broker_id'], 'qty' => 1, 'unit_price' => $amt, 'currency' => 'LKR', 'is_disbursement' => 1, 'source' => 'customs']);
            if (!empty($_POST['recharge'])) { $sid = charge_save((int) $s['id'], 'sell', ['charge_code_id' => $code, 'description' => $desc . ' (paid on your behalf)', 'qty' => 1, 'unit_price' => $amt, 'currency' => 'LKR', 'is_disbursement' => 1, 'source' => 'customs']); $pdo->prepare("UPDATE shipment_charges SET status = 'approved', approved_by = :u, approved_at = NOW() WHERE id = :i")->execute([':u' => current_user()['id'], ':i' => $sid]); }
            $pdo->prepare('UPDATE customs_clearances SET duty_paid = 1 WHERE id = :i')->execute([':i' => $id]); $log('duty_paid', 'Duty & taxes paid on behalf: ' . format_money($amt));
            flash('success', 'Duty payment recorded on the job as a disbursement' . (!empty($_POST['recharge']) ? ' and recharged to the customer (ready to invoice).' : '.'));
        }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/customs/clearance_view.php?id=' . $id);
}
$c = $load(); $items = $pdo->prepare('SELECT * FROM customs_checklist WHERE clearance_id = :c ORDER BY id'); $items->execute([':c' => $id]); $items = $items->fetchAll();
$logs = $pdo->prepare('SELECT l.*, u.full_name FROM customs_log l LEFT JOIN users u ON u.id = l.user_id WHERE l.clearance_id = :c ORDER BY l.id DESC'); $logs->execute([':c' => $id]); $logs = $logs->fetchAll();
$charges = $pdo->prepare("SELECT * FROM shipment_charges WHERE shipment_id = :s AND (source = 'customs' OR is_disbursement = 1) AND status <> 'void' ORDER BY id"); $charges->execute([':s' => $s['id']]); $charges = $charges->fetchAll();
$cur = in_array($c['status'], ['query', 'examination']) ? 'submitted' : $c['status'];
$pageTitle = $c['clr_no'];
require __DIR__ . '/../includes/header.php';
page_header($c['clr_no'], e(ucfirst($c['clr_type'])) . ' clearance · job ' . shipment_link($s) . ' · ' . status_badge($c['status']), '', [['Customs', '/customs/clearances.php'], [$c['clr_no'], null]]);
echo workflow_steps($flow, $cur, in_array($c['status'], ['query', 'examination']));
$missing = count(array_filter($items, fn($i) => $i['item_status'] === 'missing'));
if ($c['status'] === 'cancelled') echo next_step('x-circle', 'Clearance cancelled', '', '', 'bad');
elseif ($missing) echo next_step('file-warning', $missing . ' document(s) still missing', 'Collect them from the customer, agent or shipper before preparing the declaration.', '', 'warn');
elseif (in_array($c['status'], ['query', 'examination'])) echo next_step('alert-triangle', 'Customs ' . $c['status'], e($c['query_notes'] ?: 'Respond to the query / examination, then update the status.'), '', 'warn');
elseif ($c['status'] === 'docs_pending') echo next_step('file-check', 'All documents in — mark them checked', 'Tick the checklist as checked, then move the clearance to “Documents checked”.');
?>
<div class="layout-2-1"><div class="grid-gap">
  <form method="post" class="card flush"><?= csrf_field() ?><input type="hidden" name="action" value="checklist"><div class="card-head"><div><h3>Document checklist</h3><div class="sub">Received → checked. Documents uploaded to the job are detected automatically when the clearance is opened.</div></div><?= $canManage ? '<button class="btn btn-primary btn-sm">Save checklist</button>' : '' ?></div>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>Document</th><th style="width:180px">Status</th><th>Notes</th></tr></thead><tbody><?php foreach ($items as $i): ?><tr><td class="strong"><?= e(doc_types()[$i['doc_type']] ?? $i['doc_type']) ?></td><td><select class="form-control" name="item[<?= (int) $i['id'] ?>]" <?= $canManage ? '' : 'disabled' ?>><?= pair_options(['missing' => 'Missing', 'received' => 'Received', 'checked' => 'Checked', 'not_required' => 'Not required'], $i['item_status']) ?></select></td><td><input class="form-control" name="note[<?= (int) $i['id'] ?>]" value="<?= e($i['notes']) ?>" <?= $canManage ? '' : 'readonly' ?>></td></tr><?php endforeach; ?></tbody></table></div></form>
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="details"><div class="card-head"><div><h3>Declaration, value & duty</h3><div class="sub">Record the numbers from the Customs declaration. Changes to duty amounts are audited.</div></div><?= $canManage ? '<button class="btn btn-primary btn-sm">Save</button>' : '' ?></div>
    <div class="form-grid-2"><?= fld('Declaration / CusDec no.', 'declaration_no', $c['declaration_no'], 'text', $canManage ? '' : 'readonly', '', true) ?><?= fld('Declaration date', 'declaration_date', $c['declaration_date'], 'date', '', '', true) ?><?= fld('HS code', 'hs_code', $c['hs_code'], 'text', '', '', true) ?>
      <div class="form-row"><?= fld('Customs value', 'customs_value', $c['customs_value'], 'number', 'step="0.01"', '', true) ?><?= sel('Currency', 'value_currency', rows_to_pairs(array_map(fn($k) => ['id' => $k, 'name' => $k], array_keys(currency_rates()))), $c['value_currency'], null) ?></div>
      <?= fld('Customs duty (LKR)', 'duty_amount', $c['duty_amount'], 'number', 'step="0.01" min="0"') ?><?= fld('VAT (LKR)', 'vat_amount', $c['vat_amount'], 'number', 'step="0.01" min="0"') ?><?= fld('Other taxes / levies (LKR)', 'other_taxes', $c['other_taxes'], 'number', 'step="0.01" min="0"') ?><?= sel('Customs broker', 'broker_id', partner_pairs('customs_broker'), $c['broker_id'], 'In-house', '', '', true) ?>
      <?= sel('Assigned to', 'assigned_to', user_pairs(['customs', 'ops_manager', 'operations']), $c['assigned_to'], '—', '', '', true) ?><?= fld('Query / examination notes', 'query_notes', $c['query_notes'], 'text', 'maxlength="500"', '', true) ?></div>
    <?= fld('Internal notes', 'notes', $c['notes'], 'text', 'maxlength="500"', '', true) ?></form>
  <div class="card flush"><div class="card-head"><div><h3>Customs charges & disbursements</h3><div class="sub">Amounts paid to Customs on behalf of the customer flow into the job’s cost sheet and invoice.</div></div><?= $canManage ? modal_btn('dutyModal', 'Record duty payment', 'banknote', 'btn btn-primary btn-sm') : '' ?></div>
    <div class="table-wrap"><table class="data-table"><tbody><?php foreach ($charges as $x): ?><tr><td><?= e($x['description']) ?></td><td><?= $x['side'] === 'sell' ? 'Recharge to customer' : 'Paid out' ?></td><td class="num strong"><?= fmt_ccy($x['amount'], $x['currency']) ?></td><td><?= status_badge($x['status']) ?></td></tr><?php endforeach; ?></tbody></table><?php if (!$charges) echo '<div class="empty-state"><div class="hint">No customs payments recorded.</div></div>'; ?></div></div>
</div>
<div class="grid-gap">
  <?php if ($canManage && !in_array($c['status'], ['cancelled', 'cargo_released'])): ?><div class="card"><h3 class="mb-3">Move the clearance forward</h3><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="status">
    <?= sel('New status', 'status', customs_statuses(), $c['status'], null) ?><?= fld('Declaration no.', 'declaration_no', $c['declaration_no'], 'text', '', 'Required from “Submitted” onward.', true) ?><?= fld('Note', 'note', '', 'text', 'maxlength="250"', '', true) ?><button class="btn btn-primary btn-sm btn-block">Update status</button></form>
    <div class="callout mt-3">Releasing the clearance completes the “Customs clearance” milestone on the job; releasing the cargo completes the terminal-release milestone.</div></div><?php endif; ?>
  <div class="card"><h3 class="mb-3">Shipment</h3><dl class="kv"><dt>Job</dt><dd><?= shipment_link($s) ?></dd><dt>Customer</dt><dd><?= e($s['customer_name']) ?></dd><dt>Cargo</dt><dd><?= e($s['cargo_desc']) ?></dd><dt>Arrival</dt><dd><?= e(fmt_date($s['ata'] ?: $s['eta'])) ?></dd><dt>Broker</dt><dd><?= e($c['broker'] ?: 'In-house') ?></dd><dt>Released</dt><dd><?= e(fmt_date($c['released_at'])) ?></dd></dl></div>
  <div class="card"><h3 class="mb-3">History</h3><ul class="timeline"><?php foreach ($logs as $l): ?><li><span class="t-dot"></span><div><div class="strong"><?= e(customs_statuses()[$l['status']] ?? ucfirst(str_replace('_', ' ', $l['status']))) ?></div><div class="text-sm"><?= e($l['note']) ?></div><div class="text-muted text-sm"><?= e($l['full_name']) ?> · <?= e(fmt_datetime($l['created_at'])) ?></div></div></li><?php endforeach; ?></ul></div>
</div></div>
<?php if ($canManage): modal_start('dutyModal', 'Record duty / tax payment', 'sm'); ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="pay_duty"><?= fld('Amount paid to Customs (LKR)', 'amount', $c['duty_amount'] + $c['vat_amount'] + $c['other_taxes'], 'number', 'step="0.01" min="0" required') ?><label class="check mb-3"><input type="checkbox" name="recharge" checked> Recharge to the customer (disbursement, no margin)</label><div class="callout">Recorded as a disbursement — duty is never counted as company revenue or cost.</div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary">Record payment</button></div></form><?php modal_end(); endif; require __DIR__ . '/../includes/footer.php'; ?>
