<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('crm.edit');
$pdo = db(); $id = input_int($_GET, 'id'); $l = null; $errors = [];
if ($id) { $s = $pdo->prepare('SELECT * FROM leads WHERE id = :i'); $s->execute([':i' => $id]); $l = $s->fetch(); if (!$l) { flash('error', 'Lead not found.'); redirect('/crm/leads.php'); } }
$prefCust = input_int($_GET, 'customer_id');
if (!$l && $prefCust) { $c = $pdo->query('SELECT * FROM customers WHERE id = ' . $prefCust)->fetch(); if ($c) $l = ['customer_id' => $c['id'], 'company_name' => $c['name'], 'contact_person' => $c['contact_person'], 'email' => $c['email'], 'phone' => $c['phone']]; }

if (is_post()) {
    verify_csrf();
    $d = ['customer_id' => input_int($_POST, 'customer_id') ?: null, 'company_name' => input($_POST, 'company_name'), 'contact_person' => input($_POST, 'contact_person') ?: null, 'email' => input($_POST, 'email') ?: null, 'phone' => input($_POST, 'phone') ?: null,
        'source' => input($_POST, 'source') ?: null, 'direction' => input($_POST, 'direction', 'import'), 'mode' => input($_POST, 'mode', 'sea'), 'shipment_type' => input($_POST, 'shipment_type') ?: null,
        'origin_port_id' => input_int($_POST, 'origin_port_id') ?: null, 'dest_port_id' => input_int($_POST, 'dest_port_id') ?: null, 'cargo_desc' => input($_POST, 'cargo_desc') ?: null,
        'est_weight_kg' => input($_POST, 'est_weight_kg') !== '' ? input_float($_POST, 'est_weight_kg') : null, 'est_cbm' => input($_POST, 'est_cbm') !== '' ? input_float($_POST, 'est_cbm') : null,
        'est_value' => input($_POST, 'est_value') !== '' ? input_float($_POST, 'est_value') : null, 'expected_close' => input_date($_POST, 'expected_close'), 'owner_id' => input_int($_POST, 'owner_id') ?: null];
    if ($d['customer_id'] && $d['company_name'] === '') { $d['company_name'] = (string) $pdo->query('SELECT name FROM customers WHERE id = ' . (int) $d['customer_id'])->fetchColumn(); }
    if ($d['company_name'] === '') $errors[] = 'Enter the company name (or pick an existing customer).';
    if ($d['email'] && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid e-mail address.';
    if (!isset(modes()[$d['mode']])) $errors[] = 'Choose a transport mode.';
    if (!$errors) {
        try {
            if ($id) {
                $pdo->prepare('UPDATE leads SET customer_id=:customer_id, company_name=:company_name, contact_person=:contact_person, email=:email, phone=:phone, source=:source, direction=:direction, mode=:mode, shipment_type=:shipment_type, origin_port_id=:origin_port_id, dest_port_id=:dest_port_id, cargo_desc=:cargo_desc, est_weight_kg=:est_weight_kg, est_cbm=:est_cbm, est_value=:est_value, expected_close=:expected_close, owner_id=:owner_id WHERE id=:id')->execute($d + ['id' => $id]);
                log_activity('lead_update', "Updated lead {$l['lead_no']}", 'lead', $id);
            } else {
                $no = next_no('lead', 'LD'); $d['lead_no'] = $no; $d['branch_id'] = current_user()['branch_id'] ?? null; $d['owner_id'] = $d['owner_id'] ?: current_user()['id'];
                $names = array_keys($d);
                $pdo->prepare('INSERT INTO leads (' . implode(',', $names) . ') VALUES (' . implode(',', array_map(fn($n) => ':' . $n, $names)) . ')')->execute($d);
                $id = (int) $pdo->lastInsertId();
                $pdo->prepare('INSERT INTO lead_activities (lead_id, activity_type, note, user_id) VALUES (:l, \'stage\', \'Lead created\', :u)')->execute([':l' => $id, ':u' => current_user()['id']]);
                task_create('Follow up with ' . $d['company_name'], 'Inquiry ' . $no . ' — prepare the quotation and contact the customer.', date('Y-m-d', strtotime(app_today() . ' +2 days')), $d['owner_id'], null, 'lead', $id, '/crm/lead_view.php?id=' . $id, 'normal', 'lead:' . $id . ':first');
                log_activity('lead_create', "New lead $no · {$d['company_name']}", 'lead', $id);
            }
            flash('success', 'Lead saved.'); redirect('/crm/lead_view.php?id=' . $id);
        } catch (PDOException $e) { error_log($e->getMessage()); $errors[] = 'Could not save the lead.'; }
    }
    $l = array_merge($l ?? [], $d);
}
$v = fn($k, $d = '') => $l[$k] ?? $d;
$pageTitle = $id ? 'Edit lead' : 'New lead';
require __DIR__ . '/../includes/header.php';
page_header($id ? 'Edit lead' : 'New lead', 'What does the customer want to move? Capture it now — you can quote straight from here.', btn_link($id ? '/crm/lead_view.php?id=' . $id : '/crm/leads.php', 'Cancel'), [['Leads', '/crm/leads.php'], [$id ? $l['lead_no'] : 'New lead', null]]);
foreach ($errors as $er) echo '<div class="alert alert-error">' . icon('alert-circle', 18) . '<span>' . e($er) . '</span></div>';
?>
<form method="post"><?= csrf_field() ?>
<div class="grid grid-2 mb-4">
  <div class="card"><h3 class="mb-4">Who is asking?</h3>
    <?= sel('Existing customer', 'customer_id', customer_pairs(), $v('customer_id'), '— new prospect —', 'id="custSel"', 'Pick a customer to reuse their details.', true) ?>
    <?= fld('Company name', 'company_name', $v('company_name'), 'text', 'maxlength="150" id="coName"') ?>
    <div class="form-row"><?= fld('Contact person', 'contact_person', $v('contact_person')) ?><?= fld('Phone', 'phone', $v('phone'), 'tel') ?></div>
    <?= fld('E-mail', 'email', $v('email'), 'email') ?>
    <div class="form-row"><?= sel('How did they find us?', 'source', ['Website' => 'Website', 'Referral' => 'Referral', 'Phone' => 'Phone call', 'E-mail' => 'E-mail', 'Walk-in' => 'Walk-in', 'Trade show' => 'Trade show', 'Existing customer' => 'Existing customer', 'Portal' => 'Customer portal'], $v('source'), '—', '', '', true)
       ?><?= sel('Lead owner', 'owner_id', user_pairs(['sales', 'sales_manager']), $v('owner_id', current_user()['id'])) ?></div></div>
  <div class="card"><h3 class="mb-4">What do they want to ship?</h3>
    <div class="form-row"><div class="form-group"><label>Direction</label><?= seg('direction', directions(), $v('direction', 'import')) ?></div><div class="form-group"><label>Mode</label><?= seg('mode', ['sea' => 'Sea', 'air' => 'Air', 'road' => 'Road'], $v('mode', 'sea')) ?></div></div>
    <div class="form-row"><?= sel('Origin', 'origin_port_id', port_pairs(), $v('origin_port_id'), '—', '', '', true) ?><?= sel('Destination', 'dest_port_id', port_pairs(), $v('dest_port_id'), '—', '', '', true) ?></div>
    <?= fld('Cargo description', 'cargo_desc', $v('cargo_desc'), 'text', 'maxlength="255" placeholder="e.g. Electronic accessories, 40 cartons"') ?>
    <div class="form-row"><?= fld('Est. weight (kg)', 'est_weight_kg', $v('est_weight_kg'), 'number', 'step="0.01" min="0"', '', true) ?><?= fld('Est. volume (CBM)', 'est_cbm', $v('est_cbm'), 'number', 'step="0.001" min="0"', '', true) ?></div>
    <div class="form-row"><?= fld('Expected revenue (' . base_currency() . ')', 'est_value', $v('est_value'), 'number', 'step="100" min="0"', 'For pipeline reporting.', true) ?><?= fld('Expected decision date', 'expected_close', $v('expected_close'), 'date', '', '', true) ?></div>
  </div>
</div>
<div class="action-bar"><span class="text-muted text-sm">A follow-up task is created automatically for the lead owner.</span><button class="btn btn-primary btn-lg" type="submit"><?= icon('save', 16) ?> Save lead</button></div>
</form>
<script>document.getElementById('custSel').addEventListener('change', function(){ var o=this.options[this.selectedIndex]; if(this.value){ var n=o.text.replace(/\s*\([^)]*\)\s*$/,''); document.getElementById('coName').value=n; } });</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
