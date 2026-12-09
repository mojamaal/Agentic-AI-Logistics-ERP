<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('rates.view');
$pdo = db();
$mode = input($_GET, 'mode', 'air'); $type = input($_GET, 'type', $mode === 'air' ? 'AIR' : ($mode === 'road' ? 'ROAD' : 'LCL'));
$o = input_int($_GET, 'origin'); $d = input_int($_GET, 'dest'); $cust = input_int($_GET, 'customer_id'); $eq = input($_GET, 'equipment'); $cont = max(1, input_int($_GET, 'containers', 1));
$lines = [];
foreach ($_GET['pcs'] ?? [] as $i => $pcs) {
    $pcs = (int) $pcs; if ($pcs <= 0) continue;
    $lines[] = ['pcs' => $pcs, 'l' => (float) ($_GET['l'][$i] ?? 0), 'w' => (float) ($_GET['w'][$i] ?? 0), 'h' => (float) ($_GET['h'][$i] ?? 0), 'kg' => (float) ($_GET['kg'][$i] ?? 0)];
}
$calc = isset($_GET['go']);
$actual = 0.0; $volu = 0.0; $cbm = 0.0; $pk = 0;
foreach ($lines as $l) { $actual += $l['kg'] * $l['pcs']; $volu += volumetric_from_dims($l['l'], $l['w'], $l['h'], $l['pcs']); $cbm += $l['l'] * $l['w'] * $l['h'] * $l['pcs'] / 1000000; $pk += $l['pcs']; }
if (!$lines) { $actual = input_float($_GET, 'tkg'); $cbm = input_float($_GET, 'tcbm'); $volu = volumetric_from_cbm($cbm); }
$chargeable = $mode === 'air' ? round(max($actual, $volu), 2) : chargeable_for($mode, $type, $actual, $cbm);
$options = [];
if ($calc && $o && $d) {
    $cargo = ['containers' => $cont, 'kg' => $actual, 'cbm' => $cbm, 'chargeable' => $chargeable, 'packages' => $pk ?: 1];
    foreach (rates_find($mode, $o, $d, $mode === 'sea' && $type === 'FCL' ? ($eq ?: null) : ($mode === 'sea' ? 'LCL' : null)) as $r) {
        $ls = rate_quote_lines($r, $cargo, $cust ?: null); $buy = 0; $sell = 0; foreach ($ls as $x) { $buy += $x['qty'] * $x['buy_unit']; $sell += $x['qty'] * $x['sell_unit']; }
        $options[] = ['rate' => $r, 'lines' => $ls, 'buy' => $buy, 'sell' => $sell];
    }
    usort($options, fn($a, $b) => $a['sell'] <=> $b['sell']);
}
$pageTitle = 'Rate Calculator';
require __DIR__ . '/../includes/header.php';
page_header('Rate & weight calculator', 'Enter the cargo and lane — see chargeable weight and every available carrier price, with margin.');
nav_pricing();
?>
<form method="get" class="card mb-4"><input type="hidden" name="go" value="1">
  <div class="grid grid-3">
    <div><div class="form-group"><label>Mode</label><?= seg('mode', modes(), $mode) ?></div>
      <div class="form-group"><label>Shipment type</label><select class="form-control" name="type"><?= pair_options(shipment_types(), $type) ?></select></div>
      <?= sel('Customer (applies agreed rates)', 'customer_id', customer_pairs(), $cust, '— none —', '', '', true) ?></div>
    <div><?= sel('Origin', 'origin', port_pairs(), $o, 'Choose…', 'required') ?><?= sel('Destination', 'dest', port_pairs(), $d, 'Choose…', 'required') ?>
      <div class="form-row"><?= sel('Container (FCL)', 'equipment', container_types(), $eq, 'Any', '', '', true) ?><?= fld('No. of containers', 'containers', $cont, 'number', 'min="1"') ?></div></div>
    <div><label class="label">Cargo lines <span class="label-opt">(pieces · L×W×H cm · kg per piece)</span></label>
      <table class="data-table line-editor"><tbody id="cl">
      <?php foreach ($lines ?: [['pcs' => '', 'l' => '', 'w' => '', 'h' => '', 'kg' => '']] as $l): ?><tr><td><input class="form-control" style="width:52px" type="number" min="1" name="pcs[]" placeholder="Pcs" value="<?= e((string) $l['pcs']) ?>"></td>
        <td><input class="form-control" style="width:58px" type="number" step="0.1" name="l[]" placeholder="L" value="<?= e((string) $l['l']) ?>"></td><td><input class="form-control" style="width:58px" type="number" step="0.1" name="w[]" placeholder="W" value="<?= e((string) $l['w']) ?>"></td><td><input class="form-control" style="width:58px" type="number" step="0.1" name="h[]" placeholder="H" value="<?= e((string) $l['h']) ?>"></td><td><input class="form-control" style="width:64px" type="number" step="0.01" name="kg[]" placeholder="kg" value="<?= e((string) $l['kg']) ?>"></td></tr><?php endforeach; ?></tbody></table>
      <button type="button" class="btn btn-ghost btn-sm" onclick="var b=document.getElementById('cl'),t=b.lastElementChild.cloneNode(true);t.querySelectorAll('input').forEach(function(i){i.value=''});b.appendChild(t)"><?= icon('plus', 13) ?> Add line</button>
      <div class="form-row mt-3"><?= fld('…or total kg', 'tkg', input($_GET, 'tkg'), 'number', 'step="0.01" min="0"', '', true) ?><?= fld('…or total CBM', 'tcbm', input($_GET, 'tcbm'), 'number', 'step="0.001" min="0"', '', true) ?></div></div>
  </div>
  <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('calculator', 15) ?> Calculate</button></div>
</form>
<?php if ($calc): ?>
<div class="stat-strip"><div><div class="sl">Actual weight</div><div class="sv"><?= number_format($actual, 2) ?> kg</div></div><div><div class="sl">Volume</div><div class="sv"><?= number_format($cbm, 3) ?> CBM</div></div>
  <div><div class="sl">Volumetric weight</div><div class="sv"><?= number_format($volu, 2) ?> kg</div><div class="text-muted text-sm">÷ <?= (int) volumetric_divisor() ?> (cm³/kg)</div></div>
  <div><div class="sl">Chargeable weight</div><div class="sv text-success"><?= number_format($chargeable, 2) ?> kg</div><div class="text-muted text-sm"><?= $mode === 'air' ? ($volu > $actual ? 'Volumetric is greater' : 'Actual is greater') : ($type === 'LCL' ? 'W/M: greater of kg or CBM×1000' : 'Gross weight') ?></div></div></div>
<?php if ($mode === 'air' && $chargeable > 0): ?><div class="help-card"><?= icon('info', 18) ?><div>Example: <?= number_format($chargeable, 0) ?> kg chargeable × the airline’s per-kg rate. Weight-break rates are applied automatically when the chargeable weight reaches a break.</div></div><?php endif; ?>
<div class="card flush"><div class="card-head"><h3>Available options</h3></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Carrier</th><th>Equipment</th><th>Transit</th><th class="num">Total buying</th><th class="num">Total selling</th><th class="num">Margin</th><th class="num">Margin %</th><th></th></tr></thead><tbody>
<?php foreach ($options as $op): $r = $op['rate']; $m = $op['sell'] - $op['buy']; ?><tr><td class="strong"><?= e($r['partner_name']) ?><div class="cell-sub"><?= e($r['service']) ?> · valid to <?= e(fmt_date($r['valid_to'])) ?></div></td><td><?= e($r['equipment']) ?></td><td><?= $r['transit_days'] ? (int) $r['transit_days'] . ' d' : '—' ?></td>
  <td class="num"><?= fmt_ccy($op['buy'], $r['currency']) ?></td><td class="num strong"><?= fmt_ccy($op['sell'], $r['currency']) ?><?= !empty($op['lines'][0]['agreement']) ? '<div class="cell-sub text-success">customer agreement</div>' : '' ?></td><td class="num"><?= fmt_ccy($m, $r['currency']) ?></td><td class="num"><?= margin_badge($op['sell'] > 0 ? $m / $op['sell'] * 100 : 0) ?></td>
  <td class="actions"><?php if (can('quotes.create')): ?><a class="btn btn-primary btn-sm" href="<?= e(app_url('/sales/quote_form.php?rate_id=' . $r['id'] . '&customer_id=' . $cust . '&containers=' . $cont . '&kg=' . $actual . '&cbm=' . round($cbm, 3) . '&packages=' . $pk)) ?>">Create quotation</a><?php endif; ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$options) echo empty_state('search-x', $o && $d ? 'No valid rates for this lane' : 'Choose an origin and destination', $o && $d ? 'Ask the carrier for a rate and add it under Rates & tariffs.' : ''); ?></div></div>
<?php endif; require __DIR__ . '/../includes/footer.php'; ?>
