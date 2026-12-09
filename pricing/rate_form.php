<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('rates.manage');
$pdo = db(); $id = input_int($_GET, 'id'); $r = null; $errors = []; $today = app_today();
if ($id) { $s = $pdo->prepare('SELECT * FROM rates WHERE id = :i'); $s->execute([':i' => $id]); $r = $s->fetch(); if (!$r) { flash('error', 'Rate not found.'); redirect('/pricing/rates.php'); } }
$breaks = $id ? $pdo->query('SELECT * FROM rate_breaks WHERE rate_id = ' . $id . ' ORDER BY min_qty')->fetchAll() : [];
$surs = $id ? $pdo->query('SELECT * FROM rate_surcharges WHERE rate_id = ' . $id . ' ORDER BY id')->fetchAll() : [];

if (is_post()) {
    verify_csrf();
    $d = ['partner_id' => input_int($_POST, 'partner_id'), 'mode' => input($_POST, 'mode', 'sea'), 'service' => input($_POST, 'service') ?: null, 'origin_port_id' => input_int($_POST, 'origin_port_id'), 'dest_port_id' => input_int($_POST, 'dest_port_id'),
        'equipment' => input($_POST, 'equipment', '40HC'), 'basis' => input($_POST, 'basis', 'container'), 'currency' => input($_POST, 'currency', 'USD'), 'buy_rate' => input_float($_POST, 'buy_rate'), 'sell_rate' => input_float($_POST, 'sell_rate'),
        'min_charge' => input_float($_POST, 'min_charge'), 'transit_days' => input_int($_POST, 'transit_days') ?: null, 'valid_from' => input_date($_POST, 'valid_from'), 'valid_to' => input_date($_POST, 'valid_to'), 'notes' => input($_POST, 'notes') ?: null];
    if (!$d['partner_id']) $errors[] = 'Choose the carrier / supplier.';
    if (!$d['origin_port_id'] || !$d['dest_port_id']) $errors[] = 'Choose the origin and destination.';
    if ($d['origin_port_id'] && $d['origin_port_id'] === $d['dest_port_id']) $errors[] = 'Origin and destination cannot be the same.';
    if ($d['buy_rate'] <= 0) $errors[] = 'Enter the buying rate.';
    if ($d['sell_rate'] <= 0) $errors[] = 'Enter the selling rate.';
    if ($d['sell_rate'] < $d['buy_rate']) $errors[] = 'The selling rate is below the buying rate — that would sell at a loss.';
    if (!$d['valid_from'] || !$d['valid_to'] || $d['valid_to'] < $d['valid_from']) $errors[] = 'Enter a valid period.';
    if (!$errors) {
        $pdo->beginTransaction();
        try {
            if ($id) {
                $pdo->prepare('UPDATE rates SET partner_id=:partner_id, mode=:mode, service=:service, origin_port_id=:origin_port_id, dest_port_id=:dest_port_id, equipment=:equipment, basis=:basis, currency=:currency, buy_rate=:buy_rate, sell_rate=:sell_rate, min_charge=:min_charge, transit_days=:transit_days, valid_from=:valid_from, valid_to=:valid_to, notes=:notes WHERE id=:id')->execute($d + ['id' => $id]);
                if ((float) $r['buy_rate'] !== $d['buy_rate']) log_change('rate_buy_change', 'Buying rate', fmt_ccy($r['buy_rate'], $r['currency']), fmt_ccy($d['buy_rate'], $d['currency']), 'rate', $id, 'Rate #' . $id);
                if ((float) $r['sell_rate'] !== $d['sell_rate']) log_change('rate_sell_change', 'Selling rate', fmt_ccy($r['sell_rate'], $r['currency']), fmt_ccy($d['sell_rate'], $d['currency']), 'rate', $id, 'Rate #' . $id);
            } else {
                $n = array_keys($d);
                $pdo->prepare('INSERT INTO rates (' . implode(',', $n) . ', created_by) VALUES (' . implode(',', array_map(fn($x) => ':' . $x, $n)) . ', :cb)')->execute($d + ['cb' => current_user()['id']]);
                $id = (int) $pdo->lastInsertId();
                log_activity('rate_create', 'New rate ' . fmt_ccy($d['buy_rate'], $d['currency']) . ' buy / ' . fmt_ccy($d['sell_rate'], $d['currency']) . ' sell', 'rate', $id);
            }
            $pdo->prepare('DELETE FROM rate_breaks WHERE rate_id = :r')->execute([':r' => $id]);
            $pdo->prepare('DELETE FROM rate_surcharges WHERE rate_id = :r')->execute([':r' => $id]);
            foreach ($_POST['brk_min'] ?? [] as $i => $mn) {
                if ((float) $mn > 0 && (float) ($_POST['brk_buy'][$i] ?? 0) > 0) $pdo->prepare('INSERT INTO rate_breaks (rate_id, min_qty, buy_rate, sell_rate) VALUES (:r,:m,:b,:s)')->execute([':r' => $id, ':m' => (float) $mn, ':b' => (float) $_POST['brk_buy'][$i], ':s' => (float) ($_POST['brk_sell'][$i] ?? 0)]);
            }
            foreach ($_POST['sur_code'] ?? [] as $i => $cc) {
                if ((int) $cc > 0) $pdo->prepare('INSERT INTO rate_surcharges (rate_id, charge_code_id, basis, buy_amount, sell_amount, side) VALUES (:r,:c,:b,:bu,:su,:sd)')->execute([':r' => $id, ':c' => (int) $cc, ':b' => $_POST['sur_basis'][$i] ?? 'container', ':bu' => (float) ($_POST['sur_buy'][$i] ?? 0), ':su' => (float) ($_POST['sur_sell'][$i] ?? 0), ':sd' => $_POST['sur_side'][$i] ?? 'origin']);
            }
            $pdo->commit();
            flash('success', 'Rate saved.');
            redirect('/pricing/rates.php');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log($e->getMessage());
            $errors[] = 'Could not save the rate.';
        }
    }
    $r = array_merge($r ?? [], $d);
}
$v = fn($k, $dflt = '') => $r[$k] ?? $dflt;
$ccs = charge_code_pairs();
$cur = rows_to_pairs(array_map(fn($k) => ['id' => $k, 'name' => $k], array_keys(currency_rates())));
$pageTitle = $id ? 'Edit rate' : 'New rate';
require __DIR__ . '/../includes/header.php';
page_header($id ? 'Edit rate' : 'New rate', 'Enter what the carrier charges (buying) and what we sell it for. Add surcharges and weight breaks if the carrier quotes them.', btn_link('/pricing/rates.php', 'Cancel'), [['Rates', '/pricing/rates.php'], [$id ? 'Edit' : 'New', null]]);
foreach ($errors as $er) echo '<div class="alert alert-error">' . icon('alert-circle', 18) . '<span>' . e($er) . '</span></div>';
?>
<form method="post"><?= csrf_field() ?>
<div class="grid grid-2 mb-4">
  <div class="card"><h3 class="mb-4">Lane & carrier</h3>
    <div class="form-row"><?= sel('Mode', 'mode', modes(), $v('mode', 'sea'), null, 'id="rMode"') ?><?= sel('Carrier / supplier', 'partner_id', partner_pairs(['shipping_line', 'airline', 'trucking', 'agent']), $v('partner_id'), 'Choose…', 'required') ?></div>
    <div class="form-row"><?= sel('Origin', 'origin_port_id', port_pairs(), $v('origin_port_id'), 'Choose…', 'required') ?><?= sel('Destination', 'dest_port_id', port_pairs(), $v('dest_port_id'), 'Choose…', 'required') ?></div>
    <div class="form-row"><?= sel('Equipment / unit', 'equipment', equipment_types(), $v('equipment', '40HC'), null, 'id="rEq"') ?><?= sel('Priced per', 'basis', ['container' => 'Container', 'cbm' => 'CBM', 'kg' => 'Kilogram (chargeable)', 'shipment' => 'Shipment'], $v('basis', 'container'), null, 'id="rBasis"') ?></div>
    <?= fld('Service / routing', 'service', $v('service'), 'text', 'placeholder="e.g. Direct, via Singapore"', '', true) ?></div>
  <div class="card"><h3 class="mb-4">Rates & validity</h3>
    <div class="form-row"><?= sel('Currency', 'currency', $cur, $v('currency', 'USD'), null) ?><?= fld('Minimum charge', 'min_charge', $v('min_charge', '0'), 'number', 'step="0.01" min="0"', '', true) ?></div>
    <div class="form-row"><?= fld('Buying rate (we pay)', 'buy_rate', $v('buy_rate'), 'number', 'step="0.01" min="0" required id="rBuy"') ?><?= fld('Selling rate (customer pays)', 'sell_rate', $v('sell_rate'), 'number', 'step="0.01" min="0" required id="rSell"') ?></div>
    <div class="callout mb-3" id="rMargin">Margin appears here.</div>
    <div class="form-row"><?= fld('Valid from', 'valid_from', $v('valid_from', $today), 'date', 'required') ?><?= fld('Valid to', 'valid_to', $v('valid_to', date('Y-m-d', strtotime($today . ' +30 days'))), 'date', 'required') ?></div>
    <div class="form-row"><?= fld('Transit time (days)', 'transit_days', $v('transit_days'), 'number', 'min="0"', '', true) ?><?= fld('Notes', 'notes', $v('notes'), 'text', 'maxlength="255"', '', true) ?></div></div>
</div>
<div class="grid grid-2 mb-4">
  <div class="card"><div class="card-head"><div><h3>Surcharges</h3><div class="sub">BAF, THC, documentation, security and other carrier / local charges tied to this rate.</div></div><button type="button" class="btn btn-secondary btn-sm" id="addSur"><?= icon('plus', 14) ?> Add</button></div>
    <table class="data-table line-editor"><thead><tr><th>Charge</th><th>Where</th><th>Per</th><th>Buy</th><th>Sell</th><th></th></tr></thead><tbody id="surRows">
    <?php foreach ($surs ?: [[]] as $s): ?><tr><td><select class="form-control" name="sur_code[]"><option value="">—</option><?= pair_options($ccs, $s['charge_code_id'] ?? '') ?></select></td>
      <td><select class="form-control" name="sur_side[]"><?= pair_options(['origin' => 'Origin', 'freight' => 'Freight', 'destination' => 'Destination'], $s['side'] ?? 'origin') ?></select></td>
      <td><select class="form-control" name="sur_basis[]"><?= pair_options(charge_bases(), $s['basis'] ?? 'container') ?></select></td>
      <td><input class="form-control num-input" style="width:84px" type="number" step="0.01" min="0" name="sur_buy[]" value="<?= e((string) ($s['buy_amount'] ?? '')) ?>"></td><td><input class="form-control num-input" style="width:84px" type="number" step="0.01" min="0" name="sur_sell[]" value="<?= e((string) ($s['sell_amount'] ?? '')) ?>"></td>
      <td><button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('tr').remove()">&times;</button></td></tr><?php endforeach; ?></tbody></table></div>
  <div class="card" id="breakCard"><div class="card-head"><div><h3>Weight breaks <span class="text-muted text-sm" style="font-weight:500">(air)</span></h3><div class="sub">Lower per-kg rates for heavier shipments, e.g. +45 kg, +100 kg, +300 kg.</div></div><button type="button" class="btn btn-secondary btn-sm" id="addBrk"><?= icon('plus', 14) ?> Add</button></div>
    <table class="data-table line-editor"><thead><tr><th>From (kg)</th><th>Buy / kg</th><th>Sell / kg</th><th></th></tr></thead><tbody id="brkRows">
    <?php foreach ($breaks ?: [[]] as $b): ?><tr><td><input class="form-control num-input" type="number" step="1" min="0" name="brk_min[]" value="<?= e((string) ($b['min_qty'] ?? '')) ?>"></td><td><input class="form-control num-input" type="number" step="0.01" min="0" name="brk_buy[]" value="<?= e((string) ($b['buy_rate'] ?? '')) ?>"></td><td><input class="form-control num-input" type="number" step="0.01" min="0" name="brk_sell[]" value="<?= e((string) ($b['sell_rate'] ?? '')) ?>"></td><td><button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('tr').remove()">&times;</button></td></tr><?php endforeach; ?></tbody></table></div>
</div>
<div class="action-bar"><span class="text-muted text-sm">Changes to buying and selling rates are recorded in the audit log.</span><button class="btn btn-primary btn-lg" type="submit"><?= icon('save', 16) ?> Save rate</button></div>
</form>
<script>
(function(){
  var eq=document.getElementById('rEq'), basis=document.getElementById('rBasis'), mode=document.getElementById('rMode');
  var map={LCL:'cbm',AIR:'kg',FTL:'shipment'};
  eq.addEventListener('change',function(){ basis.value = map[eq.value] || 'container'; });
  mode.addEventListener('change',function(){ var m=mode.value; if(m==='air'){eq.value='AIR';basis.value='kg';} else if(m==='road'){eq.value='FTL';basis.value='shipment';} document.getElementById('breakCard').style.opacity = m==='air' ? 1 : .55; });
  function margin(){ var b=parseFloat(document.getElementById('rBuy').value)||0, s=parseFloat(document.getElementById('rSell').value)||0, el=document.getElementById('rMargin');
    if(!b||!s){el.textContent='Margin appears here.';return;} var m=s-b, p=m/s*100; el.className='callout '+(m<0?'bad':(p<10?'warn':'good')); el.innerHTML='Gross margin <strong>'+m.toFixed(2)+'</strong> per unit · <strong>'+p.toFixed(1)+'%</strong>'; }
  document.getElementById('rBuy').addEventListener('input',margin); document.getElementById('rSell').addEventListener('input',margin); margin();
  function clone(tbody){ var tr=tbody.querySelector('tr:last-child').cloneNode(true); tr.querySelectorAll('input').forEach(function(i){i.value='';}); tr.querySelectorAll('select').forEach(function(s){s.selectedIndex=0;}); tbody.appendChild(tr); }
  document.getElementById('addSur').onclick=function(){clone(document.getElementById('surRows'));}; document.getElementById('addBrk').onclick=function(){clone(document.getElementById('brkRows'));};
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
