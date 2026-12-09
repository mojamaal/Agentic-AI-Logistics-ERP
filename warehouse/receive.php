<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('warehouse.manage');
$pdo = db(); $errors = []; $sid = input_int($_GET, 'shipment_id'); $sh = $sid ? shipment_get($sid) : null;
$d = ['customer_id' => $sh['customer_id'] ?? '', 'shipment_id' => $sid ?: '', 'description' => $sh['cargo_desc'] ?? '', 'packages' => '', 'weight_kg' => '', 'volume_cbm' => ''];
if (is_post()) {
    verify_csrf();
    $f = ['warehouse_id' => input_int($_POST, 'warehouse_id'), 'location_id' => input_int($_POST, 'location_id') ?: null, 'shipment_id' => input_int($_POST, 'shipment_id') ?: null, 'customer_id' => input_int($_POST, 'customer_id'), 'description' => input($_POST, 'description') ?: null,
        'packages' => input_int($_POST, 'packages'), 'package_type' => input($_POST, 'package_type', 'Cartons'), 'weight_kg' => input_float($_POST, 'weight_kg'), 'volume_cbm' => input_float($_POST, 'volume_cbm'), 'condition_status' => input($_POST, 'condition_status', 'good'),
        'condition_notes' => input($_POST, 'condition_notes') ?: null, 'free_days' => input_int($_POST, 'free_days', 7), 'storage_rate' => input_float($_POST, 'storage_rate'), 'storage_currency' => input($_POST, 'storage_currency', 'USD'), 'notes' => input($_POST, 'notes') ?: null];
    $expected = input_int($_POST, 'expected_packages');
    if (!$f['warehouse_id']) $errors[] = 'Choose the warehouse.'; if (!$f['customer_id']) $errors[] = 'Choose the customer who owns the cargo.'; if ($f['packages'] <= 0) $errors[] = 'Enter the number of packages received.';
    if ($f['condition_status'] !== 'good' && !$f['condition_notes']) $errors[] = 'Describe the damage / shortage / condition.';
    if ($f['shipment_id']) { $c = $pdo->query('SELECT customer_id FROM shipments WHERE id = ' . (int) $f['shipment_id'])->fetchColumn(); if ($c && (int) $c !== (int) $f['customer_id']) $errors[] = 'The selected job belongs to a different customer.'; }
    if (!$errors) {
        $pdo->beginTransaction();
        try {
            $no = next_no('grn', 'GRN'); $rec = date('Y-m-d H:i:s', strtotime(input($_POST, 'received_at') ?: 'now'));
            $pdo->prepare("INSERT INTO cargo_receipts (grn_no, warehouse_id, location_id, shipment_id, customer_id, received_at, received_by, description, packages, package_type, weight_kg, volume_cbm, condition_status, condition_notes, packages_on_hand, status, free_days, storage_rate, storage_currency, storage_billed_until, notes)
                VALUES (:g,:w,:l,:s,:c,:r,:u,:d,:p,:pt,:wt,:v,:cs,:cn,:p2,'in_storage',:fd,:sr,:sc,:bu,:n)")->execute([':g' => $no, ':w' => $f['warehouse_id'], ':l' => $f['location_id'], ':s' => $f['shipment_id'], ':c' => $f['customer_id'], ':r' => $rec, ':u' => current_user()['id'], ':d' => $f['description'], ':p' => $f['packages'], ':pt' => $f['package_type'], ':wt' => $f['weight_kg'], ':v' => $f['volume_cbm'],
                ':cs' => $f['condition_status'], ':cn' => $f['condition_notes'], ':p2' => $f['packages'], ':fd' => $f['free_days'], ':sr' => $f['storage_rate'], ':sc' => $f['storage_currency'], ':bu' => date('Y-m-d', strtotime($rec . ' +' . $f['free_days'] . ' days')), ':n' => $f['notes']]);
            $rid = (int) $pdo->lastInsertId();
            $pdo->prepare("INSERT INTO warehouse_movements (receipt_id, move_type, packages, to_location_id, note, user_id) VALUES (:r,'receive',:p,:l,:n,:u)")->execute([':r' => $rid, ':p' => $f['packages'], ':l' => $f['location_id'], ':n' => 'Received ' . $f['packages'] . ' pkgs · ' . $f['condition_status'], ':u' => current_user()['id']]);
            if ($expected > 0 && $expected !== $f['packages']) { $pdo->prepare("INSERT INTO warehouse_movements (receipt_id, move_type, packages, note, user_id) VALUES (:r,'adjust',:p,:n,:u)")->execute([':r' => $rid, ':p' => $f['packages'] - $expected, ':n' => 'Count differs from the expected ' . $expected . ' packages', ':u' => current_user()['id']]); }
            if ($f['shipment_id']) {
                tracking_add((int) $f['shipment_id'], $rec, null, 'Cargo received at warehouse (' . $no . '): ' . $f['packages'] . ' packages, ' . $f['condition_status'], 'manual', true);
                $mid = $pdo->prepare("SELECT id FROM shipment_milestones WHERE shipment_id = :s AND code IN ('CARGO_RECEIVED','CARGO_RECEIVED_ORIGIN') AND status <> 'completed' ORDER BY seq LIMIT 1"); $mid->execute([':s' => $f['shipment_id']]);
                if ($m = $mid->fetchColumn()) { try { milestone_complete((int) $m, substr($rec, 0, 10) > app_today() ? app_today() : substr($rec, 0, 10), 'Received ' . $no); } catch (RuntimeException $e) { flash('warning', $e->getMessage()); } }
            }
            if ($f['condition_status'] !== 'good') notify(null, 'operations', null, 'Cargo ' . $f['condition_status'] . ' on receipt ' . $no, (string) $f['condition_notes'], '/warehouse/cargo_view.php?id=' . $rid, 'warning');
            log_activity('cargo_receive', "$no · {$f['packages']} packages received", 'shipment', $f['shipment_id'] ?: null);
            $pdo->commit(); flash('success', "Cargo received — $no. The customer-owned goods are now in storage."); redirect('/warehouse/cargo_view.php?id=' . $rid);
        } catch (RuntimeException $e) { $pdo->rollBack(); $errors[] = $e->getMessage(); }
    }
    $d = array_merge($d, $f);
}
$locs = $pdo->query('SELECT l.id, CONCAT(w.name, " · ", l.code) AS name, l.warehouse_id FROM warehouse_locations l JOIN warehouses w ON w.id = l.warehouse_id WHERE l.is_active = 1 ORDER BY w.name, l.code')->fetchAll();
$open = rows_to_pairs($pdo->query("SELECT s.id, CONCAT(s.job_no, ' · ', c.name) AS name FROM shipments s JOIN customers c ON c.id = s.customer_id WHERE s.status NOT IN ('closed','cancelled','delivered') ORDER BY s.id DESC LIMIT 150")->fetchAll());
$pageTitle = 'Receive cargo';
require __DIR__ . '/../includes/header.php';
page_header('Receive cargo', 'Record cargo arriving at the warehouse / CFS — count, condition and storage location. This is the customer’s cargo, not company stock.', btn_link('/warehouse/receipts.php', 'Cancel'));
nav_warehouse();
foreach ($errors as $er) echo '<div class="alert alert-error">' . icon('alert-circle', 18) . '<span>' . e($er) . '</span></div>';
?>
<form method="post"><?= csrf_field() ?><div class="grid grid-2 mb-4">
  <div class="card"><h3 class="mb-4">Whose cargo?</h3><?= sel('Customer', 'customer_id', customer_pairs(), $d['customer_id'], 'Choose…', 'required') ?><?= sel('Shipment / job', 'shipment_id', $open, $d['shipment_id'], '— not linked yet —', '', 'Linking completes the “cargo received” milestone.', true) ?>
    <?= fld('Description', 'description', $d['description'], 'text', 'maxlength="200"') ?><div class="form-row"><?= sel('Warehouse', 'warehouse_id', rows_to_pairs($pdo->query('SELECT id, name FROM warehouses WHERE is_active = 1 ORDER BY name')->fetchAll()), input_int($_POST, 'warehouse_id') ?: '', 'Choose…', 'required id="whSel"') ?>
      <div class="form-group"><label>Location</label><select class="form-control" name="location_id" id="locSel"><option value="">— assign later —</option><?php foreach ($locs as $l) echo '<option value="' . (int) $l['id'] . '" data-wh="' . (int) $l['warehouse_id'] . '">' . e($l['name']) . '</option>'; ?></select></div></div>
    <?= fld('Received at', 'received_at', date('Y-m-d\TH:i'), 'datetime-local') ?></div>
  <div class="card"><h3 class="mb-4">Count & condition</h3><div class="form-row"><?= fld('Packages expected', 'expected_packages', '', 'number', 'min="0"', '', true) ?><?= fld('Packages received', 'packages', $d['packages'], 'number', 'min="1" required') ?></div>
    <div class="form-row"><?= sel('Package type', 'package_type', package_types(), 'Cartons', null) ?><?= fld('Weight (kg)', 'weight_kg', $d['weight_kg'], 'number', 'step="0.01"') ?></div><div class="form-row"><?= fld('Volume (CBM)', 'volume_cbm', $d['volume_cbm'], 'number', 'step="0.001"') ?><?= sel('Condition', 'condition_status', ['good' => 'Good', 'damaged' => 'Damaged', 'short' => 'Short / missing', 'wet' => 'Wet'], 'good', null) ?></div>
    <?= fld('Condition notes', 'condition_notes', '', 'text', 'maxlength="255" placeholder="Describe any damage or shortage"', 'Required when the condition is not good.', true) ?>
    <h4 class="mt-3 mb-3">Storage terms</h4><div class="form-row"><?= fld('Free days', 'free_days', '7', 'number', 'min="0"') ?><?= fld('Rate / CBM / day after free days', 'storage_rate', '0.50', 'number', 'step="0.01"') ?><?= sel('Currency', 'storage_currency', rows_to_pairs(array_map(fn($k) => ['id' => $k, 'name' => $k], array_keys(currency_rates()))), 'USD', null) ?></div></div></div>
<div class="action-bar"><span class="text-muted text-sm">A goods-received number (GRN) is generated automatically.</span><button class="btn btn-primary btn-lg" type="submit"><?= icon('package-plus', 16) ?> Receive cargo</button></div></form>
<script>(function(){var w=document.getElementById('whSel'),l=document.getElementById('locSel');function f(){Array.from(l.options).forEach(function(o){o.hidden=o.value&&w.value&&o.dataset.wh!==w.value;});if(l.selectedOptions[0]&&l.selectedOptions[0].hidden)l.value='';}w.addEventListener('change',f);f();})();</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
