<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('rates.view');
$pdo = db(); $today = app_today(); $canManage = can('rates.manage');
if (is_post() && $canManage) {
    verify_csrf(); $a = input($_POST, 'action'); $rid = input_int($_POST, 'id');
    if ($a === 'toggle') { $pdo->prepare('UPDATE rates SET is_active = 1 - is_active WHERE id = :i')->execute([':i' => $rid]); log_activity('rate_toggle', 'Rate #' . $rid . ' toggled', 'rate', $rid); flash('success', 'Rate updated.'); }
    elseif ($a === 'extend') { $to = input_date($_POST, 'valid_to'); if ($to) { $old = $pdo->query('SELECT valid_to FROM rates WHERE id = ' . $rid)->fetchColumn(); $pdo->prepare('UPDATE rates SET valid_to = :t WHERE id = :i')->execute([':t' => $to, ':i' => $rid]); log_change('rate_validity', 'Rate validity', $old, $to, 'rate', $rid); flash('success', 'Validity extended.'); } }
    redirect('/pricing/rates.php' . ($_GET ? '?' . http_build_query($_GET) : ''));
}
$mode = input($_GET, 'mode'); $o = input_int($_GET, 'origin'); $d = input_int($_GET, 'dest'); $car = input_int($_GET, 'carrier'); $eq = input($_GET, 'equipment'); $v = input($_GET, 'validity', 'valid');
$where = '1=1'; $p = [];
if ($mode) { $where .= ' AND r.mode = :m'; $p[':m'] = $mode; } if ($o) { $where .= ' AND r.origin_port_id = :o'; $p[':o'] = $o; } if ($d) { $where .= ' AND r.dest_port_id = :d'; $p[':d'] = $d; }
if ($car) { $where .= ' AND r.partner_id = :c'; $p[':c'] = $car; } if ($eq) { $where .= ' AND r.equipment = :e'; $p[':e'] = $eq; }
if ($v === 'valid') { $where .= ' AND r.is_active = 1 AND :t BETWEEN r.valid_from AND r.valid_to'; $p[':t'] = $today; } elseif ($v === 'expiring') { $where .= ' AND r.is_active = 1 AND r.valid_to BETWEEN :t AND DATE_ADD(:t2, INTERVAL 14 DAY)'; $p[':t'] = $p[':t2'] = $today; } elseif ($v === 'expired') { $where .= ' AND (r.valid_to < :t OR r.is_active = 0)'; $p[':t'] = $today; }
$st = $pdo->prepare("SELECT r.*, pa.name AS carrier, po.name AS origin_name, po.code AS origin_code, pd.name AS dest_name, pd.code AS dest_code, (SELECT COUNT(*) FROM rate_surcharges x WHERE x.rate_id = r.id) AS sc
    FROM rates r JOIN partners pa ON pa.id = r.partner_id JOIN ports po ON po.id = r.origin_port_id JOIN ports pd ON pd.id = r.dest_port_id WHERE $where ORDER BY r.mode, po.name, pd.name, r.equipment, r.buy_rate LIMIT 400");
$st->execute($p); $rates = $st->fetchAll();
$best = []; foreach ($rates as $r) { $k = $r['origin_port_id'] . '-' . $r['dest_port_id'] . '-' . $r['equipment'] . '-' . $r['currency']; if (!isset($best[$k]) || $r['buy_rate'] < $best[$k]) if ($r['valid_to'] >= $today && $r['is_active']) $best[$k] = (float) $r['buy_rate']; }
$pageTitle = 'Rates & Tariffs';
require __DIR__ . '/../includes/header.php';
page_header('Rates & tariffs', 'What carriers charge us (buying) and what we charge customers (selling) — per lane, equipment and validity.', $canManage ? btn_link('/pricing/rate_form.php', 'Add rate', 'plus', 'btn btn-primary') : '');
nav_pricing();
?>
<div class="card flush">
  <div style="padding:16px 16px 0;"><form method="get" class="filter-bar">
    <select class="form-control" name="mode" onchange="this.form.submit()"><option value="">All modes</option><?= pair_options(modes(), $mode) ?></select>
    <select class="form-control" name="origin" onchange="this.form.submit()"><option value="">Any origin</option><?= pair_options(port_pairs(), $o) ?></select>
    <select class="form-control" name="dest" onchange="this.form.submit()"><option value="">Any destination</option><?= pair_options(port_pairs(), $d) ?></select>
    <select class="form-control" name="carrier" onchange="this.form.submit()"><option value="">All carriers</option><?= pair_options(partner_pairs(['shipping_line', 'airline', 'trucking']), $car) ?></select>
    <select class="form-control" name="equipment" onchange="this.form.submit()"><option value="">Any equipment</option><?= pair_options(equipment_types(), $eq) ?></select>
    <?= filter_chips('validity', ['valid' => 'Valid now', 'expiring' => 'Expiring (14d)', 'expired' => 'Expired / inactive', 'all' => 'All'], $v) ?></form></div>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Lane</th><th>Carrier</th><th>Equipment</th><th class="num">Buying</th><th class="num">Selling</th><th class="num">Margin</th><th>Transit</th><th>Valid</th><th></th></tr></thead><tbody>
  <?php foreach ($rates as $r): $mg = $r['sell_rate'] > 0 ? ($r['sell_rate'] - $r['buy_rate']) / $r['sell_rate'] * 100 : 0; $live = $r['is_active'] && $r['valid_from'] <= $today && $r['valid_to'] >= $today; $k = $r['origin_port_id'] . '-' . $r['dest_port_id'] . '-' . $r['equipment'] . '-' . $r['currency']; $cheapest = $live && isset($best[$k]) && abs($best[$k] - (float) $r['buy_rate']) < 0.005 && count(array_filter($rates, fn($x) => $x['origin_port_id'] == $r['origin_port_id'] && $x['dest_port_id'] == $r['dest_port_id'] && $x['equipment'] == $r['equipment'])) > 1; ?>
    <tr class="<?= $live ? '' : 'row-muted' ?>"><td><?= icon(mode_icon($r['mode']), 14) ?> <span class="strong"><?= e($r['origin_name']) ?> → <?= e($r['dest_name']) ?></span><div class="cell-sub mono"><?= e($r['origin_code']) ?> → <?= e($r['dest_code']) ?><?= $r['service'] ? ' · ' . e($r['service']) : '' ?></div></td>
      <td><?= e($r['carrier']) ?><?= $cheapest ? ' <span class="badge badge-success">Lowest buy</span>' : '' ?></td><td><?= e($r['equipment']) ?><div class="cell-sub">per <?= e($r['basis']) ?></div></td>
      <td class="num"><?= fmt_ccy($r['buy_rate'], $r['currency']) ?></td><td class="num strong"><?= fmt_ccy($r['sell_rate'], $r['currency']) ?></td><td class="num"><?= margin_badge($mg) ?></td><td class="text-secondary"><?= $r['transit_days'] ? (int) $r['transit_days'] . ' d' : '—' ?></td>
      <td class="nowrap"><?= e(fmt_date($r['valid_from'])) ?> – <?= e(fmt_date($r['valid_to'])) ?><?php if (!$live): ?> <span class="badge badge-neutral"><?= $r['is_active'] ? 'Expired' : 'Off' ?></span><?php elseif ($r['valid_to'] <= date('Y-m-d', strtotime($today . ' +14 days'))): ?> <span class="badge badge-warning">Expiring</span><?php endif; ?><?= $r['sc'] ? '<div class="cell-sub">+ ' . (int) $r['sc'] . ' surcharge(s)</div>' : '' ?></td>
      <td class="actions"><?php if (can('quotes.create') && $live): ?><a class="btn btn-secondary btn-sm" href="<?= e(app_url('/sales/quote_form.php?rate_id=' . $r['id'])) ?>">Quote</a><?php endif; ?><?php if ($canManage): ?> <a class="btn btn-ghost btn-sm" href="<?= e(app_url('/pricing/rate_form.php?id=' . $r['id'])) ?>">Edit</a><?= post_btn('toggle', ['id' => $r['id']], $r['is_active'] ? 'Disable' : 'Enable', 'btn btn-ghost btn-sm') ?><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php if (!$rates) echo empty_state('tags', 'No rates match', 'Adjust the filters or add a rate from a carrier’s quote.'); ?></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
