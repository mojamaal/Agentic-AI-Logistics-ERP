<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('quotes.create');
$pdo = db(); $id = input_int($_GET, 'id'); $q = null; $lines = []; $errors = []; $today = app_today();
if ($id) {
    $s = $pdo->prepare('SELECT * FROM quotations WHERE id = :i'); $s->execute([':i' => $id]); $q = $s->fetch();
    if (!$q) { flash('error', 'Quotation not found.'); redirect('/sales/quotations.php'); }
    if (!in_array($q['status'], ['draft', 'approved'], true)) { flash('warning', 'Only draft quotations can be edited — create a revision instead.'); redirect('/sales/quote_view.php?id=' . $id); }
    $ls = $pdo->prepare('SELECT * FROM quotation_lines WHERE quotation_id = :i ORDER BY sort'); $ls->execute([':i' => $id]); $lines = $ls->fetchAll();
}
$prefRate = 0;
if (!$q) {
    $q = ['direction' => 'import', 'mode' => 'sea', 'shipment_type' => 'FCL', 'currency' => 'USD', 'validity_date' => date('Y-m-d', strtotime($today . ' +' . (int) setting('quote_validity_days', '14') . ' days')), 'payment_terms' => '', 'packages' => '', 'gross_kg' => '', 'volume_cbm' => ''];
    if ($lid = input_int($_GET, 'lead_id')) {
        $l = $pdo->prepare('SELECT * FROM leads WHERE id = :i'); $l->execute([':i' => $lid]); $l = $l->fetch();
        if ($l) {
            if (!$l['customer_id']) { flash('warning', 'Create the customer record for this lead first, then quote.'); redirect('/crm/lead_view.php?id=' . $lid); }
            $q = array_merge($q, ['lead_id' => $lid, 'customer_id' => $l['customer_id'], 'direction' => $l['direction'], 'mode' => $l['mode'], 'shipment_type' => $l['shipment_type'] ?: ($l['mode'] === 'air' ? 'AIR' : ($l['mode'] === 'road' ? 'ROAD' : 'FCL')),
                'origin_port_id' => $l['origin_port_id'], 'dest_port_id' => $l['dest_port_id'], 'cargo_desc' => $l['cargo_desc'], 'gross_kg' => $l['est_weight_kg'], 'volume_cbm' => $l['est_cbm']]);
        }
    }
    if ($cid = input_int($_GET, 'customer_id')) { $q['customer_id'] = $cid; $cu = $pdo->query('SELECT payment_terms_days, currency FROM customers WHERE id = ' . $cid)->fetch(); if ($cu) { $q['payment_terms'] = $cu['payment_terms_days'] ? 'Net ' . $cu['payment_terms_days'] . ' days' : 'Advance payment'; $q['currency'] = $cu['currency']; } }
    if ($rid = input_int($_GET, 'rate_id')) {
        $r = $pdo->prepare('SELECT * FROM rates WHERE id = :i'); $r->execute([':i' => $rid]); $r = $r->fetch();
        if ($r) { $prefRate = $rid; $q = array_merge($q, ['mode' => $r['mode'], 'shipment_type' => $r['mode'] === 'air' ? 'AIR' : ($r['mode'] === 'road' ? 'ROAD' : ($r['equipment'] === 'LCL' ? 'LCL' : 'FCL')), 'origin_port_id' => $r['origin_port_id'], 'dest_port_id' => $r['dest_port_id'], 'carrier_id' => $r['partner_id'], 'rate_id' => $rid, 'currency' => $r['currency'], 'transit_days' => $r['transit_days'], 'equipment_desc' => $r['equipment']]);
            foreach (['kg' => 'gross_kg', 'cbm' => 'volume_cbm', 'packages' => 'packages'] as $g => $k) if (input($_GET, $g) !== '' && (float) input($_GET, $g) > 0) $q[$k] = input($_GET, $g); }
    }
}

if (is_post()) {
    verify_csrf();
    $h = ['customer_id' => input_int($_POST, 'customer_id'), 'lead_id' => input_int($_POST, 'lead_id') ?: null, 'direction' => input($_POST, 'direction', 'import'), 'mode' => input($_POST, 'mode', 'sea'), 'shipment_type' => input($_POST, 'shipment_type', 'FCL'),
        'incoterm' => input($_POST, 'incoterm') ?: null, 'origin_port_id' => input_int($_POST, 'origin_port_id') ?: null, 'dest_port_id' => input_int($_POST, 'dest_port_id') ?: null, 'carrier_id' => input_int($_POST, 'carrier_id') ?: null, 'rate_id' => input_int($_POST, 'rate_id') ?: null,
        'cargo_desc' => input($_POST, 'cargo_desc') ?: null, 'packages' => input_int($_POST, 'packages') ?: null, 'gross_kg' => input_float($_POST, 'gross_kg'), 'volume_cbm' => input_float($_POST, 'volume_cbm'),
        'equipment_desc' => (input_int($_POST, 'containers', 1) > 0 && input($_POST, 'shipment_type') === 'FCL' ? input_int($_POST, 'containers', 1) . ' x ' . (input($_POST, 'equip_sel') ?: 'container') : (input($_POST, 'equipment_desc') ?: null)),
        'is_dg' => isset($_POST['is_dg']) ? 1 : 0, 'transit_days' => input_int($_POST, 'transit_days') ?: null, 'currency' => input($_POST, 'currency', 'USD'), 'validity_date' => input_date($_POST, 'validity_date'), 'payment_terms' => input($_POST, 'payment_terms') ?: null, 'notes' => input($_POST, 'notes') ?: null];
    $lines = [];
    foreach ($_POST['l_desc'] ?? [] as $i => $desc) $lines[] = ['section' => $_POST['l_section'][$i] ?? 'other', 'charge_code_id' => $_POST['l_code'][$i] ?? null, 'description' => $desc, 'basis' => $_POST['l_basis'][$i] ?? null, 'qty' => $_POST['l_qty'][$i] ?? 1, 'buy_unit' => $_POST['l_buy'][$i] ?? 0, 'sell_unit' => $_POST['l_sell'][$i] ?? 0];
    if (!$h['validity_date'] || $h['validity_date'] < $today) $errors[] = 'The validity date must be today or later.';
    if (!$h['origin_port_id'] || !$h['dest_port_id']) $errors[] = 'Choose the origin and destination.';
    if (!$errors) {
        try { $nid = quote_save($h, $lines, $id ?: null); flash('success', 'Quotation saved.'); redirect('/sales/quote_view.php?id=' . $nid); }
        catch (RuntimeException $e) { $errors[] = $e->getMessage(); }
    }
    $q = array_merge($q, $h); $lines = array_map(fn($l) => $l + ['sell_total' => 0], $lines);
}
$v = fn($k, $d = '') => $q[$k] ?? $d;
$codes = $pdo->query('SELECT id, code, name, basis, category FROM charge_codes WHERE is_active = 1 ORDER BY category, code')->fetchAll();
$codeOpts = function ($sel = '') use ($codes) { $h = '<option value="">— custom —</option>'; foreach ($codes as $c) $h .= '<option value="' . (int) $c['id'] . '" data-name="' . e($c['name']) . '" data-basis="' . e($c['basis']) . '" data-cat="' . e($c['category']) . '"' . ((string) $sel === (string) $c['id'] ? ' selected' : '') . '>' . e($c['code'] . ' · ' . $c['name']) . '</option>'; return $h; };
$lineRow = function (array $l = []) use ($codeOpts) {
    return '<tr class="q-line"><td><select class="form-control" name="l_section[]">' . pair_options(['freight' => 'Freight', 'origin' => 'Origin', 'destination' => 'Destination', 'customs' => 'Customs', 'transport' => 'Transport', 'other' => 'Other'], $l['section'] ?? 'freight') . '</select></td><td><select class="form-control" name="l_code[]" style="max-width:180px">' . $codeOpts($l['charge_code_id'] ?? '') . '</select></td>'
        . '<td><input class="form-control" name="l_desc[]" value="' . e((string) ($l['description'] ?? '')) . '" maxlength="200" placeholder="Description"></td><td><select class="form-control" name="l_basis[]" style="width:104px">' . pair_options(['shipment' => 'Shipment', 'kg' => 'Kg', 'cbm' => 'CBM', 'container' => 'Container', 'package' => 'Package', 'percent' => 'Percent', 'day' => 'Day'], $l['basis'] ?? 'shipment') . '</select></td>'
        . '<td><input class="form-control num-input" style="width:72px" type="number" step="0.001" min="0" name="l_qty[]" value="' . e((string) ($l['qty'] ?? 1)) . '"></td><td><input class="form-control num-input" style="width:90px" type="number" step="0.01" min="0" name="l_buy[]" value="' . e((string) ($l['buy_unit'] ?? '')) . '"></td>'
        . '<td><input class="form-control num-input" style="width:90px" type="number" step="0.01" min="0" name="l_sell[]" value="' . e((string) ($l['sell_unit'] ?? '')) . '"></td><td class="num t-buy" style="min-width:84px">0.00</td><td class="num t-sell strong" style="min-width:84px">0.00</td><td class="num t-margin" style="min-width:78px">0.00</td><td><button type="button" class="btn btn-ghost btn-sm rm-line" title="Remove">&times;</button></td></tr>';
};
$eqSel = ''; if (preg_match('/x\s*(\S+)/', (string) $v('equipment_desc'), $mm)) $eqSel = $mm[1]; $contN = 1; if (preg_match('/^(\d+)\s*x/', (string) $v('equipment_desc'), $mm)) $contN = (int) $mm[1];
$pageTitle = $id ? 'Edit quotation' : 'New quotation';
$pageScripts = [app_url('/assets/js/quote.js') . '?v=1'];
require __DIR__ . '/../includes/header.php';
page_header($id ? 'Edit ' . $q['quote_no'] : 'New quotation', 'Pick the lane, let the rate library fill in the charges, check the margin — the customer gets a clean, professional quote.', btn_link($id ? '/sales/quote_view.php?id=' . $id : '/sales/quotations.php', 'Cancel'), [['Quotations', '/sales/quotations.php'], [$id ? $q['quote_no'] : 'New', null]]);
foreach ($errors as $er) echo '<div class="alert alert-error">' . icon('alert-circle', 18) . '<span>' . e($er) . '</span></div>';
?>
<form method="post" id="quoteForm"><?= csrf_field() ?><input type="hidden" name="lead_id" value="<?= e((string) $v('lead_id')) ?>"><input type="hidden" name="rate_id" value="<?= e((string) $v('rate_id')) ?>"><input type="hidden" name="carrier_id" value="<?= e((string) $v('carrier_id')) ?>">
<div class="grid grid-2 mb-4">
  <div class="card"><h3 class="mb-4">1 · Customer & shipment</h3>
    <?= sel('Customer', 'customer_id', customer_pairs(), $v('customer_id'), 'Choose customer…', 'required') ?>
    <div class="form-row"><div class="form-group"><label>Direction</label><?= seg('direction', directions(), $v('direction', 'import')) ?></div><div class="form-group"><label>Mode</label><?= seg('mode', ['sea' => 'Sea', 'air' => 'Air', 'road' => 'Road'], $v('mode', 'sea')) ?></div></div>
    <div class="form-row"><?= sel('Shipment type', 'shipment_type', shipment_types(), $v('shipment_type', 'FCL'), null) ?><?= sel('Incoterm', 'incoterm', incoterms(), $v('incoterm'), '—', '', '', true) ?></div>
    <div class="form-row"><?= sel('Origin', 'origin_port_id', port_pairs(), $v('origin_port_id'), 'Choose…', 'required') ?><?= sel('Destination', 'dest_port_id', port_pairs(), $v('dest_port_id'), 'Choose…', 'required') ?></div>
    <?= fld('Cargo description', 'cargo_desc', $v('cargo_desc'), 'text', 'maxlength="255" placeholder="e.g. Furniture — 10 CBM"') ?>
    <label class="check"><input type="checkbox" name="is_dg" <?= $v('is_dg') ? 'checked' : '' ?>> Dangerous goods (needs DG declaration and approval at booking)</label></div>
  <div class="card"><h3 class="mb-4">2 · Cargo & weight</h3>
    <div class="form-row"><?= fld('Packages', 'packages', $v('packages'), 'number', 'min="0"', '', true) ?><?= fld('Gross weight (kg)', 'gross_kg', $v('gross_kg'), 'number', 'step="0.01" min="0"') ?></div>
    <div class="form-row"><?= fld('Volume (CBM)', 'volume_cbm', $v('volume_cbm'), 'number', 'step="0.001" min="0"') ?><div id="contRow" class="form-row" style="grid-template-columns:1fr 1.4fr"><?= fld('Containers', 'containers', $contN, 'number', 'min="1"') ?><?= sel('Container type', 'equip_sel', container_types(), $eqSel ?: '40HC', null, 'id="equipSel"') ?></div></div>
    <div class="stat-strip" style="margin-bottom:0"><div><div class="sl">Volumetric</div><div class="sv" id="volumetric" style="font-size:16px">—</div></div><div><div class="sl">Chargeable</div><div class="sv text-success" id="chargeable" style="font-size:16px">—</div></div></div>
    <div class="form-row mt-4"><?= fld('Transit time (days)', 'transit_days', $v('transit_days'), 'number', 'min="0"', '', true) ?><?= sel('Quotation currency', 'currency', rows_to_pairs(array_map(fn($k) => ['id' => $k, 'name' => $k], array_keys(currency_rates()))), $v('currency', 'USD'), null) ?></div>
    <div class="form-row"><?= fld('Valid until', 'validity_date', $v('validity_date'), 'date', 'required min="' . $today . '"') ?><?= fld('Payment terms', 'payment_terms', $v('payment_terms'), 'text', 'maxlength="120" placeholder="e.g. Net 30 days"', '', true) ?></div></div>
</div>

<div class="card mb-4"><div class="card-head"><div><h3>3 · Find a rate</h3><div class="sub">Searches valid buying/selling rates for this lane and cargo — agreed customer rates are applied automatically.</div></div><button type="button" class="btn btn-secondary" id="findRates"><?= icon('search', 15) ?> Find rates</button></div>
  <div id="rateChosen" class="mb-3 text-sm"><?= $v('rate_id') ? '<span class="badge badge-success">Rate applied</span> ' . e((string) $v('equipment_desc')) : '' ?></div><div id="rateResults"></div></div>

<div class="card mb-4"><div class="card-head"><div><h3>4 · Charges</h3><div class="sub">Freight, origin, destination, customs, transport and other fees. Buying cost stays internal — the customer only sees the selling price.</div></div><button type="button" class="btn btn-secondary btn-sm" id="addLine"><?= icon('plus', 14) ?> Add charge</button></div>
  <div class="table-wrap"><table class="data-table line-editor"><thead><tr><th>Section</th><th>Charge</th><th>Description</th><th>Per</th><th class="num">Qty</th><th class="num">Buy / unit</th><th class="num">Sell / unit</th><th class="num">Buy total</th><th class="num">Sell total</th><th class="num">Margin</th><th></th></tr></thead>
  <tbody id="lineBody" data-min-margin="<?= e(setting('min_margin_pct', '10')) ?>" data-prefill-rate="<?= $prefRate && !$lines ? (int) $prefRate : 0 ?>"><?php foreach ($lines as $l) echo $lineRow($l); ?></tbody>
  <tfoot><tr><td colspan="7" class="text-right">Totals (<span class="strong"><?= e($v('currency', 'USD')) ?></span>)</td><td class="num" id="totBuy">0.00</td><td class="num strong" id="totSell">0.00</td><td class="num" id="totMargin">0.00</td><td></td></tr></tfoot></table></div>
  <template id="lineTpl"><?= $lineRow() ?></template>
  <div class="callout mt-3" id="marginBox"><strong>Margin <span id="totPct">0.0%</span></strong> — <span id="marginMsg">Add charges to see the margin.</span></div></div>
<div class="card mb-4"><?= txt('Notes to the customer (printed on the quotation)', 'notes', $v('notes'), 3) ?></div>
<div class="action-bar"><span class="text-muted text-sm">Saved as a draft — you can send it, revise it and convert it to a booking from the next screen.</span><button class="btn btn-primary btn-lg" type="submit"><?= icon('save', 16) ?> Save quotation</button></div>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
