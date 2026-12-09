<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('crm.view');
$pdo = db(); $id = input_int($_GET, 'id'); $today = app_today();
$s = $pdo->prepare('SELECT c.*, u.full_name AS owner_name, b.name AS branch_name FROM customers c LEFT JOIN users u ON u.id = c.owner_id LEFT JOIN branches b ON b.id = c.branch_id WHERE c.id = :i'); $s->execute([':i' => $id]); $c = $s->fetch();
if (!$c) { flash('error', 'Customer not found.'); redirect('/crm/customers.php'); }

if (is_post()) {
    verify_csrf(); $a = input($_POST, 'action');
    try {
        if ($a === 'contact_add' && can('crm.edit')) {
            $n = input($_POST, 'name'); if ($n === '') throw new RuntimeException('Enter the contact name.');
            if (!empty($_POST['is_primary'])) $pdo->prepare('UPDATE customer_contacts SET is_primary = 0 WHERE customer_id = :c')->execute([':c' => $id]);
            $pdo->prepare('INSERT INTO customer_contacts (customer_id, name, role, email, phone, is_primary) VALUES (:c,:n,:r,:e,:p,:pr)')->execute([':c' => $id, ':n' => $n, ':r' => input($_POST, 'role') ?: null, ':e' => input($_POST, 'email') ?: null, ':p' => input($_POST, 'phone') ?: null, ':pr' => !empty($_POST['is_primary']) ? 1 : 0]);
            log_activity('customer_contact_add', "Added contact $n to {$c['name']}", 'customer', $id); flash('success', 'Contact added.');
        } elseif ($a === 'contact_del' && can('crm.edit')) { $pdo->prepare('DELETE FROM customer_contacts WHERE id = :i AND customer_id = :c')->execute([':i' => input_int($_POST, 'cid'), ':c' => $id]); flash('success', 'Contact removed.'); }
        elseif ($a === 'agreement_save' && can('rates.manage')) {
            $rate = input_float($_POST, 'sell_rate'); $from = input_date($_POST, 'valid_from'); $to = input_date($_POST, 'valid_to');
            if ($rate <= 0) throw new RuntimeException('Enter the agreed selling rate.'); if (!$from || !$to || $to < $from) throw new RuntimeException('Enter a valid period.');
            $aid = input_int($_POST, 'aid');
            $vals = [':c' => $id, ':m' => input($_POST, 'mode', 'sea'), ':o' => input_int($_POST, 'origin_port_id') ?: null, ':d' => input_int($_POST, 'dest_port_id') ?: null, ':e' => input($_POST, 'equipment') ?: null, ':cc' => input_int($_POST, 'charge_code_id') ?: null,
                ':r' => $rate, ':cu' => input($_POST, 'currency', 'USD'), ':mc' => input_float($_POST, 'min_charge'), ':f' => $from, ':t' => $to, ':n' => input($_POST, 'notes') ?: null];
            if ($aid) { $old = $pdo->query('SELECT * FROM customer_agreements WHERE id = ' . $aid . ' AND customer_id = ' . $id)->fetch(); $pdo->prepare('UPDATE customer_agreements SET mode=:m, origin_port_id=:o, dest_port_id=:d, equipment=:e, charge_code_id=:cc, sell_rate=:r, currency=:cu, min_charge=:mc, valid_from=:f, valid_to=:t, notes=:n WHERE id=:id AND customer_id=:c')->execute($vals + [':id' => $aid]);
                if ($old && (float) $old['sell_rate'] !== $rate) log_change('agreement_rate_change', 'Agreed selling rate', fmt_ccy($old['sell_rate'], $old['currency']), fmt_ccy($rate, $vals[':cu']), 'customer', $id, $c['name']); }
            else { $pdo->prepare('INSERT INTO customer_agreements (customer_id, mode, origin_port_id, dest_port_id, equipment, charge_code_id, sell_rate, currency, min_charge, valid_from, valid_to, notes, created_by) VALUES (:c,:m,:o,:d,:e,:cc,:r,:cu,:mc,:f,:t,:n,:u)')->execute($vals + [':u' => current_user()['id']]);
                log_activity('agreement_create', "Pricing agreement for {$c['name']}: " . fmt_ccy($rate, $vals[':cu']), 'customer', $id); }
            flash('success', 'Pricing agreement saved.');
        } elseif ($a === 'agreement_del' && can('rates.manage')) { $pdo->prepare('DELETE FROM customer_agreements WHERE id = :i AND customer_id = :c')->execute([':i' => input_int($_POST, 'aid'), ':c' => $id]); log_activity('agreement_delete', "Removed pricing agreement for {$c['name']}", 'customer', $id); flash('success', 'Agreement removed.'); }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/crm/customer_view.php?id=' . $id . '&tab=' . urlencode(input($_GET, 'tab', 'overview')));
}
$stats = $pdo->prepare("SELECT COUNT(*) jobs, SUM(s.status IN ('booked','in_progress','in_transit','arrived')) active, COALESCE(SUM(pf.rev),0) rev, COALESCE(SUM(pf.cost),0) cost FROM shipments s LEFT JOIN " . job_profit_sub() . " pf ON pf.shipment_id = s.id WHERE s.customer_id = :c AND s.status <> 'cancelled'");
$stats->execute([':c' => $id]); $stats = $stats->fetch();
$outstanding = customer_exposure($id);
$overdue = $pdo->prepare("SELECT COALESCE(SUM((total - paid - credited) * exchange_rate),0) FROM invoices WHERE customer_id = :c AND status IN ('issued','partial') AND due_date < :t"); $overdue->execute([':c' => $id, ':t' => $today]); $overdue = (float) $overdue->fetchColumn();
$lim = (float) $c['credit_limit']; $pct = $lim > 0 ? min(100, max(0, $outstanding) / $lim * 100) : 0;
$profit = (float) $stats['rev'] - (float) $stats['cost'];

$pageTitle = $c['name'];
require __DIR__ . '/../includes/header.php';
$act = (can('crm.edit') ? btn_link('/crm/customer_form.php?id=' . $id, 'Edit', 'pencil') . ' ' . btn_link('/crm/lead_form.php?customer_id=' . $id, 'New inquiry', 'target') : '') . (can('quotes.create') ? ' ' . btn_link('/sales/quote_form.php?customer_id=' . $id, 'New quotation', 'file-text', 'btn btn-primary') : '');
page_header($c['name'], '<span class="mono">' . e($c['code']) . '</span> · ' . e(customer_types()[$c['customer_type']]) . ' · ' . status_badge($c['is_active'] ? 'active' : 'inactive') . ' · ' . e($c['city'] . ', ' . $c['country']), $act, [['Customers', '/crm/customers.php'], [$c['name'], null]]);
?>
<div class="stat-strip">
  <div><div class="sl">Shipments</div><div class="sv"><?= (int) $stats['jobs'] ?></div><div class="text-muted text-sm"><?= (int) $stats['active'] ?> active</div></div>
  <div><div class="sl">Revenue (all jobs)</div><div class="sv"><?= format_money_short($stats['rev']) ?></div></div>
  <?php if (can('profit.view')): ?><div><div class="sl">Gross profit</div><div class="sv <?= $profit < 0 ? 'text-error' : 'text-success' ?>"><?= format_money_short($profit) ?></div><div class="text-muted text-sm"><?= $stats['rev'] > 0 ? number_format($profit / $stats['rev'] * 100, 1) . '% margin' : '' ?></div></div><?php endif; ?>
  <div><div class="sl">Outstanding</div><div class="sv"><?= format_money_short($outstanding) ?></div><div class="text-sm <?= $overdue > 0 ? 'text-error' : 'text-muted' ?>"><?= $overdue > 0 ? format_money_short($overdue) . ' overdue' : 'Nothing overdue' ?></div></div>
  <div><div class="sl">Credit limit</div><div class="sv"><?= $lim > 0 ? format_money_short($lim) : 'None' ?></div><?php if ($lim > 0): ?><div class="meter mt-1 <?= $outstanding > $lim ? 'bad' : ($pct > 80 ? 'warn' : '') ?>"><span style="width:<?= round($pct) ?>%"></span></div><?php endif; ?></div>
</div>
<?php
$nQuotes = (int) $pdo->query("SELECT COUNT(*) FROM quotations WHERE customer_id = $id AND status <> 'revised'")->fetchColumn();
$tab = render_tabs(['overview' => ['Overview', 'layout-grid'], 'shipments' => ['Shipment history', 'ship', (int) $stats['jobs']], 'quotes' => ['Quotations', 'file-text', $nQuotes], 'accounts' => ['Invoices & payments', 'receipt'], 'agreements' => ['Pricing agreements', 'handshake'], 'contacts' => ['Contacts', 'users']], 'overview', ['id' => $id]);

if ($tab === 'overview'):
    $lanes = $pdo->prepare("SELECT s.mode, s.direction, po.name AS o, pd.name AS d, COUNT(*) jobs, COALESCE(SUM(s.volume_cbm),0) cbm, COALESCE(SUM(s.chargeable_kg),0) kg, COALESCE(SUM(pf.rev),0) rev, COALESCE(SUM(pf.rev - pf.cost),0) profit, MAX(s.created_at) last_job
        FROM shipments s LEFT JOIN ports po ON po.id = s.origin_port_id LEFT JOIN ports pd ON pd.id = s.dest_port_id LEFT JOIN " . job_profit_sub() . " pf ON pf.shipment_id = s.id WHERE s.customer_id = :c AND s.status <> 'cancelled' GROUP BY s.mode, s.direction, po.name, pd.name ORDER BY jobs DESC LIMIT 8");
    $lanes->execute([':c' => $id]); $lanes = $lanes->fetchAll(); ?>
<div class="layout-2-1">
  <div class="grid-gap">
    <div class="card flush"><div class="card-head"><div><h3>Routes they ship</h3><div class="sub">Previous routes, volumes, revenue and profitability</div></div></div>
      <div class="table-wrap"><table class="data-table"><thead><tr><th>Route</th><th>Flow</th><th class="num">Jobs</th><th class="num">Volume</th><th class="num">Revenue</th><?php if (can('profit.view')): ?><th class="num">Profit</th><?php endif; ?><th>Last</th></tr></thead><tbody>
      <?php foreach ($lanes as $l): ?><tr><td><?= icon(mode_icon($l['mode']), 14) ?> <?= route_html($l['o'], $l['d']) ?></td><td><?= e(ucfirst($l['direction'])) ?></td><td class="num"><?= (int) $l['jobs'] ?></td>
        <td class="num"><?= $l['mode'] === 'air' ? number_format($l['kg']) . ' kg' : number_format($l['cbm'], 1) . ' CBM' ?></td><td class="num"><?= format_money_short($l['rev']) ?></td><?php if (can('profit.view')): ?><td class="num <?= $l['profit'] < 0 ? 'text-error' : '' ?>"><?= format_money_short($l['profit']) ?></td><?php endif; ?><td class="text-secondary"><?= e(fmt_date($l['last_job'])) ?></td></tr><?php endforeach; ?></tbody></table>
      <?php if (!$lanes) echo empty_state('route', 'No shipments yet', 'Routes appear here after the first booking.'); ?></div></div>
  </div>
  <div class="grid-gap">
    <div class="card"><h3 class="mb-3">Details</h3><dl class="kv">
      <dt>Contact</dt><dd><?= e($c['contact_person'] ?: '—') ?></dd><dt>Phone</dt><dd><?= e($c['phone'] ?: '—') ?></dd><dt>E-mail</dt><dd><?= e($c['email'] ?: '—') ?></dd><dt>Address</dt><dd><?= e($c['address'] ?: '—') ?></dd>
      <dt>Registration</dt><dd><?= e($c['reg_no'] ?: '—') ?></dd><dt>Tax no.</dt><dd><?= e($c['tax_no'] ?: '—') ?></dd><dt>Billing</dt><dd><?= e($c['billing_address'] ?: 'Same as address') ?><br><?= e($c['billing_email']) ?></dd></dl></div>
    <div class="card"><h3 class="mb-3">Commercial terms</h3><dl class="kv"><dt>Payment terms</dt><dd><?= (int) $c['payment_terms_days'] ? (int) $c['payment_terms_days'] . ' days' : 'Advance payment' ?></dd><dt>Credit limit</dt><dd><?= $lim > 0 ? format_money($lim) : 'None' ?></dd><dt>Currency</dt><dd><?= e($c['currency']) ?></dd><dt>Account manager</dt><dd><?= e($c['owner_name'] ?: '—') ?></dd><dt>Branch</dt><dd><?= e($c['branch_name'] ?: 'Shared') ?></dd></dl>
      <?php if ($c['notes']): ?><div class="callout mt-3"><?= e($c['notes']) ?></div><?php endif; ?></div>
  </div></div>
<?php elseif ($tab === 'shipments'):
    $sh = $pdo->prepare("SELECT s.*, po.name AS origin_name, pd.name AS dest_name, pf.rev, pf.cost FROM shipments s LEFT JOIN ports po ON po.id = s.origin_port_id LEFT JOIN ports pd ON pd.id = s.dest_port_id LEFT JOIN " . job_profit_sub() . " pf ON pf.shipment_id = s.id WHERE s.customer_id = :c ORDER BY s.id DESC LIMIT 100");
    $sh->execute([':c' => $id]); $sh = $sh->fetchAll(); ?>
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Job</th><th>Route</th><th>Cargo</th><th>Status</th><th class="num">Revenue</th><?php if (can('profit.view')): ?><th class="num">Profit</th><th class="num">Margin</th><?php endif; ?></tr></thead><tbody>
<?php foreach ($sh as $x): $pr = (float) $x['rev'] - (float) $x['cost']; ?><tr><td><?= shipment_link($x) ?><div class="cell-sub"><?= e(fmt_date($x['created_at'])) ?></div></td><td><?= icon(mode_icon($x['mode']), 13) ?> <?= route_html($x['origin_name'], $x['dest_name']) ?><div class="cell-sub"><?= e(ucfirst($x['direction'])) ?> · <?= e($x['shipment_type']) ?></div></td>
  <td class="text-secondary"><?= e(mb_strimwidth((string) $x['cargo_desc'], 0, 36, '…')) ?><div class="cell-sub"><?= $x['mode'] === 'air' ? e(fmt_kg($x['chargeable_kg'])) : e(fmt_cbm($x['volume_cbm'])) ?></div></td><td><?= status_badge($x['status']) ?></td><td class="num"><?= format_money($x['rev']) ?></td>
  <?php if (can('profit.view')): ?><td class="num <?= $pr < 0 ? 'text-error' : '' ?>"><?= format_money($pr) ?></td><td class="num"><?= $x['rev'] > 0 ? margin_badge($pr / $x['rev'] * 100) : '—' ?></td><?php endif; ?></tr><?php endforeach; ?></tbody></table>
<?php if (!$sh) echo empty_state('ship', 'No shipments yet'); ?></div></div>
<?php elseif ($tab === 'quotes'):
    $qs = $pdo->prepare("SELECT q.*, po.name AS o, pd.name AS d FROM quotations q LEFT JOIN ports po ON po.id = q.origin_port_id LEFT JOIN ports pd ON pd.id = q.dest_port_id WHERE q.customer_id = :c ORDER BY q.id DESC"); $qs->execute([':c' => $id]); $qs = $qs->fetchAll(); ?>
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Quotation</th><th>Route</th><th>Status</th><th class="num">Total</th><th class="num">Margin</th><th>Valid until</th></tr></thead><tbody>
<?php foreach ($qs as $q): ?><tr class="<?= $q['status'] === 'revised' ? 'row-muted' : '' ?>"><td><a class="link mono" href="<?= e(app_url('/sales/quote_view.php?id=' . $q['id'])) ?>"><?= e($q['quote_no']) ?> Rev <?= (int) $q['revision'] ?></a><div class="cell-sub"><?= e(fmt_date($q['created_at'])) ?></div></td><td><?= route_html($q['o'], $q['d']) ?></td><td><?= status_badge($q['status']) ?></td><td class="num"><?= fmt_ccy($q['total_sell'], $q['currency']) ?></td><td class="num"><?= can('profit.view') ? margin_badge((float) $q['margin_pct']) : '—' ?></td><td><?= e(fmt_date($q['validity_date'])) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$qs) echo empty_state('file-text', 'No quotations yet'); ?></div></div>
<?php elseif ($tab === 'accounts'):
    $inv = $pdo->prepare('SELECT * FROM invoices WHERE customer_id = :c AND status <> \'draft\' ORDER BY invoice_date DESC, id DESC LIMIT 60'); $inv->execute([':c' => $id]); $inv = $inv->fetchAll();
    $pay = $pdo->prepare('SELECT * FROM payments WHERE customer_id = :c ORDER BY pay_date DESC, id DESC LIMIT 30'); $pay->execute([':c' => $id]); $pay = $pay->fetchAll(); ?>
<div class="grid-gap">
<div class="card flush"><div class="card-head"><h3>Invoices</h3></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Invoice</th><th>Date</th><th>Due</th><th>Status</th><th class="num">Total</th><th class="num">Balance</th></tr></thead><tbody>
<?php foreach ($inv as $i): ?><tr><td><a class="link mono" href="<?= e(app_url('/finance/invoice_view.php?id=' . $i['id'])) ?>"><?= e($i['invoice_no']) ?></a></td><td><?= e(fmt_date($i['invoice_date'])) ?></td><td><?= e(fmt_date($i['due_date'])) ?></td><td><?= invoice_status_badge($i) ?></td><td class="num"><?= fmt_ccy($i['total'], $i['currency']) ?></td><td class="num strong"><?= $i['status'] === 'void' ? '—' : fmt_ccy(invoice_outstanding($i), $i['currency']) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$inv) echo empty_state('receipt', 'No invoices yet'); ?></div></div>
<div class="card flush"><div class="card-head"><h3>Payments received</h3></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Receipt</th><th>Date</th><th>Method</th><th>Reference</th><th class="num">Amount</th><th class="num">Unallocated</th></tr></thead><tbody>
<?php foreach ($pay as $p): ?><tr><td class="mono"><?= e($p['receipt_no']) ?></td><td><?= e(fmt_date($p['pay_date'])) ?></td><td><?= e(method_label($p['method'])) ?></td><td><?= e($p['reference']) ?></td><td class="num"><?= fmt_ccy($p['amount'], $p['currency']) ?></td><td class="num"><?= ($p['amount'] - $p['allocated']) > 0.004 ? fmt_ccy($p['amount'] - $p['allocated'], $p['currency']) : '—' ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$pay) echo empty_state('hand-coins', 'No payments yet'); ?></div></div></div>
<?php elseif ($tab === 'agreements'):
    $ag = $pdo->prepare("SELECT a.*, po.name AS o, pd.name AS d, cc.name AS ccn FROM customer_agreements a LEFT JOIN ports po ON po.id = a.origin_port_id LEFT JOIN ports pd ON pd.id = a.dest_port_id LEFT JOIN charge_codes cc ON cc.id = a.charge_code_id WHERE a.customer_id = :c ORDER BY a.valid_to DESC"); $ag->execute([':c' => $id]); $ag = $ag->fetchAll(); ?>
<div class="card flush"><div class="card-head"><div><h3>Customer-specific pricing</h3><div class="sub">These selling rates override the standard tariff when quoting this customer — within their validity period.</div></div><?= can('rates.manage') ? modal_btn('agModal', 'Add agreement', 'plus', 'btn btn-primary btn-sm') : '' ?></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Lane</th><th>Equipment</th><th>Applies to</th><th class="num">Agreed rate</th><th>Valid</th><th></th></tr></thead><tbody>
<?php foreach ($ag as $a): $live = $a['valid_from'] <= $today && $a['valid_to'] >= $today; ?><tr class="<?= $live ? '' : 'row-muted' ?>"><td><?= icon(mode_icon($a['mode']), 13) ?> <?= route_html($a['o'] ?: 'Any origin', $a['d'] ?: 'Any destination') ?></td><td><?= e($a['equipment'] ?: 'Any') ?></td><td><?= e($a['ccn'] ?: 'Main freight') ?></td>
  <td class="num strong"><?= fmt_ccy($a['sell_rate'], $a['currency']) ?><?= $a['min_charge'] > 0 ? '<div class="cell-sub">min ' . fmt_ccy($a['min_charge'], $a['currency']) . '</div>' : '' ?></td><td><?= e(fmt_date($a['valid_from'])) ?> – <?= e(fmt_date($a['valid_to'])) ?> <?= $live ? '' : '<span class="badge badge-neutral">Expired</span>' ?></td>
  <td class="actions"><?= can('rates.manage') ? post_btn('agreement_del', ['aid' => $a['id']], 'Remove', 'btn btn-danger-outline btn-sm', 'Remove this agreement?') : '' ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$ag) echo empty_state('handshake', 'No special pricing', 'Standard tariff rates apply to this customer.'); ?></div></div>
<?php if (can('rates.manage')): modal_start('agModal', 'New pricing agreement', 'lg'); ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="agreement_save">
  <div class="form-grid-2"><?= sel('Mode', 'mode', modes(), 'sea', null) ?><?= sel('Equipment', 'equipment', equipment_types(), '', 'Any', '', '', true) ?>
  <?= sel('Origin', 'origin_port_id', port_pairs(), '', 'Any origin', '', '', true) ?><?= sel('Destination', 'dest_port_id', port_pairs(), '', 'Any destination', '', '', true) ?>
  <?= sel('Charge', 'charge_code_id', charge_code_pairs(), '', 'Main freight', '', 'Leave as main freight for the base rate.', true) ?><div class="form-row"><?= fld('Agreed selling rate', 'sell_rate', '', 'number', 'step="0.01" min="0" required') ?><?= sel('Currency', 'currency', rows_to_pairs(array_map(fn($k) => ['id' => $k, 'name' => $k], array_keys(currency_rates()))), 'USD', null) ?></div>
  <?= fld('Minimum charge', 'min_charge', '0', 'number', 'step="0.01" min="0"', '', true) ?><div class="form-row"><?= fld('Valid from', 'valid_from', $today, 'date', 'required') ?><?= fld('Valid to', 'valid_to', date('Y-m-d', strtotime($today . ' +1 year')), 'date', 'required') ?></div></div>
  <?= fld('Notes', 'notes', '', 'text', 'maxlength="255"', '', true) ?><div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit">Save agreement</button></div></form><?php modal_end(); endif; ?>
<?php else:
    $ct = $pdo->prepare('SELECT * FROM customer_contacts WHERE customer_id = :c ORDER BY is_primary DESC, name'); $ct->execute([':c' => $id]); $ct = $ct->fetchAll(); ?>
<div class="layout-2-1"><div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Name</th><th>Role</th><th>E-mail</th><th>Phone</th><th></th></tr></thead><tbody>
<?php foreach ($ct as $x): ?><tr><td class="strong"><?= e($x['name']) ?> <?= $x['is_primary'] ? '<span class="badge badge-info">Primary</span>' : '' ?></td><td><?= e($x['role']) ?></td><td><?= e($x['email']) ?></td><td><?= e($x['phone']) ?></td><td class="actions"><?= can('crm.edit') ? post_btn('contact_del', ['cid' => $x['id']], 'Remove', 'btn btn-ghost btn-sm', 'Remove this contact?') : '' ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$ct) echo empty_state('users', 'No additional contacts'); ?></div></div>
<?php if (can('crm.edit')): ?><div class="card"><h3 class="mb-3">Add contact</h3><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="contact_add"><?= fld('Name', 'name', '', 'text', 'required') ?><?= fld('Role', 'role', '', 'text', 'placeholder="e.g. Logistics manager"', '', true) ?><?= fld('E-mail', 'email', '', 'email', '', '', true) ?><?= fld('Phone', 'phone', '', 'tel', '', '', true) ?>
<label class="check mb-3"><input type="checkbox" name="is_primary"> Primary contact</label><button class="btn btn-primary btn-sm" type="submit">Add contact</button></form></div><?php endif; ?></div>
<?php endif; require __DIR__ . '/../includes/footer.php'; ?>
