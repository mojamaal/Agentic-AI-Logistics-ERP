<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('portal.access');
$pdo = db(); $u = current_user(); $cid = (int) $u['customer_id']; $type = input($_GET, 'type', 'quote'); if (!in_array($type, ['quote', 'booking', 'inquiry'])) $type = 'quote'; $errors = [];
$shipId = input_int($_GET, 'shipment_id'); $ship = $shipId ? $pdo->query('SELECT id, job_no FROM shipments WHERE id = ' . $shipId . ' AND customer_id = ' . $cid)->fetch() : null;
if (is_post()) {
    verify_csrf(); $type = input($_POST, 'type', 'quote');
    $subject = input($_POST, 'subject'); $details = input($_POST, 'details');
    if (!in_array($type, ['quote', 'booking', 'inquiry'])) $errors[] = 'Unknown request type.';
    if ($type === 'inquiry' && ($subject === '' || $details === '')) $errors[] = 'Enter a subject and your message.';
    if ($type !== 'inquiry' && (input($_POST, 'origin') === '' || input($_POST, 'destination') === '' || input($_POST, 'cargo_desc') === '')) $errors[] = 'Enter the origin, destination and a description of the cargo.';
    if (!$errors) {
        $no = next_no('portal_req', 'REQ'); $mode = input($_POST, 'mode'); $dir = input($_POST, 'direction');
        $subj = $subject ?: (($type === 'quote' ? 'Quote request: ' : 'Booking request: ') . input($_POST, 'origin') . ' → ' . input($_POST, 'destination'));
        $pdo->prepare('INSERT INTO portal_requests (req_no, customer_id, user_id, req_type, subject, details, direction, mode, origin, destination, cargo_desc, weight_kg, volume_cbm, ready_date, shipment_id) VALUES (:n,:c,:u,:t,:s,:d,:di,:m,:o,:de,:cd,:w,:v,:r,:sh)')
            ->execute([':n' => $no, ':c' => $cid, ':u' => $u['id'], ':t' => $type, ':s' => $subj, ':d' => $details ?: null, ':di' => in_array($dir, ['import', 'export']) ? $dir : null, ':m' => isset(modes()[$mode]) ? $mode : null, ':o' => input($_POST, 'origin') ?: null, ':de' => input($_POST, 'destination') ?: null, ':cd' => input($_POST, 'cargo_desc') ?: null, ':w' => input_float($_POST, 'weight_kg') ?: null, ':v' => input_float($_POST, 'volume_cbm') ?: null, ':r' => input_date($_POST, 'ready_date'), ':sh' => input_int($_POST, 'shipment_id') ?: null]);
        $rid = (int) $pdo->lastInsertId(); $owner = $pdo->query('SELECT owner_id FROM customers WHERE id = ' . $cid)->fetchColumn() ?: null;
        if ($type !== 'inquiry') {
            $ln = next_no('lead', 'LD'); $cust = $pdo->query('SELECT name, contact_person, email, phone, branch_id FROM customers WHERE id = ' . $cid)->fetch();
            $pdo->prepare("INSERT INTO leads (lead_no, customer_id, company_name, contact_person, email, phone, source, direction, mode, origin_port_id, dest_port_id, cargo_desc, est_weight_kg, est_cbm, stage, owner_id, branch_id) VALUES (:n,:c,:cn,:cp,:e,:p,'Portal',:d,:m,NULL,NULL,:cd,:w,:v,'new',:o,:b)")
                ->execute([':n' => $ln, ':c' => $cid, ':cn' => $cust['name'], ':cp' => $cust['contact_person'], ':e' => $cust['email'], ':p' => $cust['phone'], ':d' => in_array($dir, ['import', 'export']) ? $dir : 'import', ':m' => isset(modes()[$mode]) ? $mode : 'sea', ':cd' => input($_POST, 'cargo_desc') . ' — ' . input($_POST, 'origin') . ' → ' . input($_POST, 'destination'), ':w' => input_float($_POST, 'weight_kg') ?: null, ':v' => input_float($_POST, 'volume_cbm') ?: null, ':o' => $owner, ':b' => $cust['branch_id']]);
            $lid = (int) $pdo->lastInsertId(); $pdo->prepare('UPDATE portal_requests SET lead_id = :l WHERE id = :i')->execute([':l' => $lid, ':i' => $rid]);
            $pdo->prepare("INSERT INTO lead_activities (lead_id, activity_type, note) VALUES (:l,'stage',:n)")->execute([':l' => $lid, ':n' => 'Created from customer portal request ' . $no . ($details ? ': ' . mb_strimwidth($details, 0, 200, '…') : '')]);
            task_create(($type === 'quote' ? 'Quote' : 'Confirm booking for') . ' portal request ' . $no . ' · ' . $cust['name'], $subj, app_today(), $owner, $owner ? null : 'sales', 'lead', $lid, '/crm/lead_view.php?id=' . $lid, 'high', 'portal:' . $rid);
            notify($owner, $owner ? null : 'sales', null, 'Portal ' . $type . ' request · ' . $cust['name'], $subj, '/crm/lead_view.php?id=' . $lid, 'info');
        } else { notify(null, 'operations', null, 'Portal inquiry · ' . $subj, mb_strimwidth($details, 0, 200, '…'), $ship ? '/ops/shipment_view.php?id=' . $ship['id'] : '/tasks.php'); task_create('Reply to inquiry ' . $no, $subj, app_today(), null, 'operations', 'portal_request', $rid, $ship ? '/ops/shipment_view.php?id=' . $ship['id'] : '/tasks.php', 'normal', 'portal:' . $rid); }
        log_activity('portal_request', "Customer portal $type request $no", 'customer', $cid);
        flash('success', "Thank you — request $no has been received. Our team will get back to you shortly."); redirect('/portal/request.php?type=' . $type);
    }
}
$mine = $pdo->prepare('SELECT r.*, q.quote_no, q.id AS qid FROM portal_requests r LEFT JOIN quotations q ON q.lead_id = r.lead_id AND q.status IN (\'sent\',\'accepted\',\'converted\') WHERE r.customer_id = :c ORDER BY r.id DESC LIMIT 15'); $mine->execute([':c' => $cid]); $mine = $mine->fetchAll();
$pageTitle = 'Quotes & bookings';
require __DIR__ . '/../includes/portal_header.php';
?>
<h1 class="page-title mb-4">Quotes, bookings & inquiries</h1>
<div class="chip-group mb-4"><?php foreach (['quote' => 'Request a quote', 'booking' => 'Submit a booking request', 'inquiry' => 'Send an inquiry'] as $k => $l): ?><a class="chip <?= $type === $k ? 'active' : '' ?>" href="?type=<?= $k ?>"><?= e($l) ?></a><?php endforeach; ?></div>
<?php foreach ($errors as $er) echo '<div class="alert alert-error"><span>' . e($er) . '</span></div>'; ?>
<div class="layout-2-1"><form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="type" value="<?= e($type) ?>"><input type="hidden" name="shipment_id" value="<?= (int) ($ship['id'] ?? 0) ?>">
<?php if ($type === 'inquiry'): ?><h3 class="mb-3">Send an inquiry<?= $ship ? ' about ' . e($ship['job_no']) : '' ?></h3><?= fld('Subject', 'subject', $ship ? 'Question about ' . $ship['job_no'] : '', 'text', 'required maxlength="200"') ?><?= txt('Your message', 'details', '', 5, 'required', false) ?>
<?php else: ?><h3 class="mb-3"><?= $type === 'quote' ? 'Tell us what you want to ship' : 'Booking request' ?></h3><div class="form-row"><div class="form-group"><label>Direction</label><?= seg('direction', ['import' => 'Import to Sri Lanka', 'export' => 'Export from Sri Lanka'], 'import') ?></div><div class="form-group"><label>Mode</label><?= seg('mode', ['sea' => 'Sea', 'air' => 'Air'], 'sea') ?></div></div>
<div class="form-row"><?= fld('Origin (city / port)', 'origin', '', 'text', 'required maxlength="120" placeholder="e.g. Guangzhou, China"') ?><?= fld('Destination (city / port)', 'destination', '', 'text', 'required maxlength="120" placeholder="e.g. Colombo"') ?></div><?= fld('Cargo description', 'cargo_desc', '', 'text', 'required maxlength="255" placeholder="e.g. Furniture, 40 cartons"') ?>
<div class="form-row"><?= fld('Approx. weight (kg)', 'weight_kg', '', 'number', 'step="0.1"', '', true) ?><?= fld('Approx. volume (CBM)', 'volume_cbm', '', 'number', 'step="0.01"', '', true) ?><?= fld('Cargo ready date', 'ready_date', '', 'date', '', '', true) ?></div><?= txt('Anything else we should know?', 'details', '', 3) ?><?= fld('Subject', 'subject', '', 'text', 'maxlength="200"', 'Optional.', true) ?><?php endif; ?>
<button class="btn btn-primary mt-2"><?= icon('send', 15) ?> Submit</button></form>
<div class="card flush"><div class="card-head"><h3>Your recent requests</h3></div><div class="table-wrap"><table class="data-table"><tbody><?php foreach ($mine as $r): ?><tr><td><span class="mono strong"><?= e($r['req_no']) ?></span><div class="cell-sub"><?= e(mb_strimwidth($r['subject'], 0, 38, '…')) ?></div></td><td><span class="tag"><?= e($r['req_type']) ?></span></td><td><?= status_badge($r['status']) ?></td></tr><?php endforeach; ?></tbody></table><?php if (!$mine) echo '<div class="empty-state"><div class="hint">No requests yet.</div></div>'; ?></div></div></div>
</main></body></html>
