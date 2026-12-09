<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('claims.manage');
$pdo = db(); $errors = []; $sid = input_int($_GET, 'shipment_id'); $sh = $sid ? shipment_get($sid) : null;
if (is_post()) {
    verify_csrf(); $sid = input_int($_POST, 'shipment_id'); $sh = $sid ? shipment_get($sid) : null;
    $amount = input_float($_POST, 'claim_amount'); $desc = input($_POST, 'description'); $date = input_date($_POST, 'discovered_date');
    if (!$sh) $errors[] = 'Choose the shipment.'; if ($desc === '') $errors[] = 'Describe what happened.'; if (!$date || $date > app_today()) $errors[] = 'Enter the date the problem was discovered (not in the future).';
    $files = []; foreach (($_FILES['photos']['name'] ?? []) as $i => $n) { if ($n === '') continue; $f = ['name' => $n, 'tmp_name' => $_FILES['photos']['tmp_name'][$i], 'error' => $_FILES['photos']['error'][$i], 'size' => $_FILES['photos']['size'][$i]]; $up = save_upload($f, 'claims/' . date('Ym'), ['png', 'jpg', 'jpeg', 'pdf']); if (is_string($up)) $errors[] = $n . ': ' . $up; elseif ($up) $files[] = $up; }
    if (!$errors) {
        $ins = $pdo->prepare("SELECT id FROM cargo_insurance WHERE shipment_id = :s AND status = 'active' ORDER BY id DESC LIMIT 1"); $ins->execute([':s' => $sid]); $insId = $ins->fetchColumn() ?: null;
        $no = next_no('claim', 'CLM');
        $pdo->prepare("INSERT INTO claims (claim_no, shipment_id, customer_id, claim_type, discovered_date, discovered_location, description, claim_amount, currency, responsible_party, insurance_id, status, created_by) VALUES (:n,:s,:c,:t,:d,:l,:ds,:a,:cu,:rp,:i,'open',:u)")
            ->execute([':n' => $no, ':s' => $sid, ':c' => $sh['customer_id'], ':t' => input($_POST, 'claim_type', 'damage'), ':d' => $date, ':l' => input($_POST, 'discovered_location') ?: null, ':ds' => $desc, ':a' => $amount, ':cu' => input($_POST, 'currency', 'USD'), ':rp' => input($_POST, 'responsible_party') ?: null, ':i' => $insId, ':u' => current_user()['id']]);
        $cid = (int) $pdo->lastInsertId(); foreach ($files as $f) attachment_add('claim', $cid, $f, input($_POST, 'file_kind', 'photo'));
        if ($insId) $pdo->prepare("UPDATE cargo_insurance SET status = 'claimed' WHERE id = :i")->execute([':i' => $insId]);
        notify(null, 'ops_manager', null, 'New claim ' . $no . ' · ' . $sh['job_no'], ucfirst(input($_POST, 'claim_type')) . ' — ' . mb_strimwidth($desc, 0, 120, '…'), '/claims/claim_view.php?id=' . $cid, 'warning');
        log_activity('claim_create', "Claim $no raised for {$sh['job_no']}", 'shipment', $sid); flash('success', "Claim $no recorded."); redirect('/claims/claim_view.php?id=' . $cid);
    }
}
$open = rows_to_pairs($pdo->query("SELECT s.id, CONCAT(s.job_no, ' · ', c.name) AS name FROM shipments s JOIN customers c ON c.id = s.customer_id ORDER BY s.id DESC LIMIT 200")->fetchAll());
$pageTitle = 'Report a claim';
require __DIR__ . '/../includes/header.php';
page_header('Report a claim', 'Capture it properly while the facts are fresh: what, where, when, how much — plus photos.', btn_link('/claims/claims.php', 'Cancel'), [['Claims', '/claims/claims.php'], ['New', null]]);
foreach ($errors as $er) echo '<div class="alert alert-error">' . icon('alert-circle', 18) . '<span>' . e($er) . '</span></div>';
?>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?><div class="grid grid-2 mb-4">
  <div class="card"><h3 class="mb-4">The claim</h3><?= sel('Shipment', 'shipment_id', $open, $sid, 'Choose…', 'required') ?><div class="form-row"><?= sel('Claim type', 'claim_type', ['damage' => 'Damage', 'shortage' => 'Shortage', 'loss' => 'Total loss', 'delay' => 'Delay', 'other' => 'Other'], input($_POST, 'claim_type', 'damage'), null) ?><?= fld('Date discovered', 'discovered_date', input($_POST, 'discovered_date', app_today()), 'date', 'required max="' . app_today() . '"') ?></div>
    <?= fld('Where was it discovered?', 'discovered_location', input($_POST, 'discovered_location'), 'text', 'placeholder="e.g. Consignee warehouse, Kandy"', '', true) ?><?= txt('Description of the damage / loss', 'description', input($_POST, 'description'), 4, 'required', false) ?></div>
  <div class="card"><h3 class="mb-4">Value & evidence</h3><div class="form-row"><?= fld('Claim amount', 'claim_amount', input($_POST, 'claim_amount'), 'number', 'step="0.01" min="0"') ?><?= sel('Currency', 'currency', rows_to_pairs(array_map(fn($k) => ['id' => $k, 'name' => $k], array_keys(currency_rates()))), 'USD', null) ?></div>
    <?= fld('Responsible party (if known)', 'responsible_party', input($_POST, 'responsible_party'), 'text', 'placeholder="Carrier, trucker, packer…"', '', true) ?>
    <div class="form-group"><label>Photos / inspection reports <span class="label-opt">(you can add more later)</span></label><input class="form-control" type="file" name="photos[]" multiple accept=".png,.jpg,.jpeg,.pdf"></div>
    <?= sel('Attachment type', 'file_kind', ['photo' => 'Photographs', 'inspection' => 'Inspection report', 'other' => 'Other'], 'photo', null) ?><div class="callout">If the job has active cargo insurance it is linked automatically.</div></div></div>
<div class="action-bar"><span></span><button class="btn btn-primary btn-lg" type="submit"><?= icon('save', 16) ?> Save claim</button></div></form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
