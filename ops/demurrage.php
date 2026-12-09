<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('shipments.view');
$pdo = db(); $today = app_today(); $canPost = can('charges.edit');
if (is_post() && $canPost) {
    verify_csrf();
    try {
        $cid = input_int($_POST, 'container_id'); $kind = input($_POST, 'kind') === 'detention' ? 'detention' : 'demurrage';
        $c = $pdo->query('SELECT * FROM containers WHERE id = ' . $cid)->fetch(); if (!$c) throw new RuntimeException('Container not found.');
        $amount = input_float($_POST, 'amount'); $days = input_int($_POST, 'days'); if ($amount <= 0 || $days <= 0) throw new RuntimeException('There is no accrued charge to post.');
        $sh = $pdo->prepare('SELECT s.id, s.job_no FROM shipment_containers sc JOIN shipments s ON s.id = sc.shipment_id WHERE sc.container_id = :c ORDER BY s.id LIMIT 1'); $sh->execute([':c' => $cid]); $sh = $sh->fetch();
        if (!$sh) throw new RuntimeException('This container is not linked to a shipment — attach it to a job first.');
        $code = $pdo->query("SELECT id FROM charge_codes WHERE code = '" . ($kind === 'demurrage' ? 'DEM' : 'DET') . "'")->fetchColumn();
        $desc = ucfirst($kind) . ' ' . $c['container_no'] . ' · ' . $days . ' day(s)';
        charge_save((int) $sh['id'], 'buy', ['charge_code_id' => $code, 'description' => $desc, 'partner_id' => $c['line_id'], 'qty' => $days, 'unit_price' => $amount / $days, 'currency' => $c['rate_currency'], 'source' => 'demurrage']);
        if (!empty($_POST['recharge'])) charge_save((int) $sh['id'], 'sell', ['charge_code_id' => $code, 'description' => $desc . ' (recharge)', 'qty' => $days, 'unit_price' => $amount / $days, 'currency' => $c['rate_currency'], 'source' => 'demurrage']);
        flash('success', ucfirst($kind) . ' of ' . fmt_ccy($amount, $c['rate_currency']) . ' posted to ' . $sh['job_no'] . (!empty($_POST['recharge']) ? ' (and recharged to the customer — approve it on the cost sheet).' : '.'));
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/ops/demurrage.php');
}
$rows = $pdo->query("SELECT c.*, pa.name AS line, (SELECT GROUP_CONCAT(CONCAT(s.id, ':', s.job_no) SEPARATOR ',') FROM shipment_containers sc JOIN shipments s ON s.id = sc.shipment_id WHERE sc.container_id = c.id) AS jobs FROM containers c LEFT JOIN partners pa ON pa.id = c.line_id WHERE c.status <> 'empty_returned' AND (c.discharge_date IS NOT NULL OR c.gate_out_date IS NOT NULL) ORDER BY c.discharge_date")->fetchAll();
$list = [];
foreach ($rows as $c) {
    $dem = null; $det = null;
    if ($c['discharge_date'] && !$c['gate_out_date']) { $free = date('Y-m-d', strtotime($c['discharge_date'] . ' +' . (int) $c['free_days_demurrage'] . ' days')); $left = (int) floor((strtotime($free) - strtotime($today)) / 86400); $over = max(0, -$left); $dem = ['free_to' => $free, 'left' => $left, 'days' => $over, 'amount' => $over * (float) $c['demurrage_rate']]; }
    if ($c['gate_out_date']) { $free = date('Y-m-d', strtotime($c['gate_out_date'] . ' +' . (int) $c['free_days_detention'] . ' days')); $end = $c['empty_return_date'] ?: $today; $left = (int) floor((strtotime($free) - strtotime($end)) / 86400); $over = max(0, -$left); $det = ['free_to' => $free, 'left' => $c['empty_return_date'] ? null : $left, 'days' => $over, 'amount' => $over * (float) $c['detention_rate'], 'returned' => (bool) $c['empty_return_date']]; }
    if ($dem || ($det && !$det['returned'])) $list[] = ['c' => $c, 'dem' => $dem, 'det' => $det && !$det['returned'] ? $det : null];
}
usort($list, fn($a, $b) => min($a['dem']['left'] ?? 99, $a['det']['left'] ?? 99) <=> min($b['dem']['left'] ?? 99, $b['det']['left'] ?? 99));
$exposure = array_sum(array_map(fn($x) => ($x['dem']['amount'] ?? 0) + ($x['det']['amount'] ?? 0), $list)); $critical = count(array_filter($list, fn($x) => min($x['dem']['left'] ?? 99, $x['det']['left'] ?? 99) <= 2));
$pageTitle = 'Demurrage & Detention';
require __DIR__ . '/../includes/header.php';
page_header('Demurrage & detention', 'Free-time clocks for every container still in the carrier’s hands — act before charges start.');
nav_ops();
?>
<div class="stat-strip"><div><div class="sl">Containers on the clock</div><div class="sv"><?= count($list) ?></div></div><div><div class="sl">Expiring / expired (≤ 2 days)</div><div class="sv <?= $critical ? 'text-error' : '' ?>"><?= $critical ?></div></div><div><div class="sl">Accrued exposure</div><div class="sv"><?= $exposure > 0 ? number_format($exposure, 2) : '0.00' ?></div><div class="text-muted text-sm">carrier currency, not yet posted</div></div></div>
<div class="help-card"><?= icon('info', 18) ?><div><strong>Demurrage</strong> runs from discharge at the port until the container leaves the terminal (gate-out). <strong>Detention</strong> runs from gate-out until the empty container is returned. Free days and daily rates come from the carrier’s contract and are set on each container.</div></div>
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Container</th><th>Job(s)</th><th>Clock</th><th>Free until</th><th>Time left</th><th class="num">Accrued</th><th></th></tr></thead><tbody>
<?php foreach ($list as $x): $c = $x['c']; foreach (['dem' => 'Demurrage', 'det' => 'Detention'] as $k => $label): $d = $x[$k]; if (!$d) continue; $left = $d['left']; $cls = $left <= 0 ? 'row-bad' : ($left <= 2 ? 'row-warn' : ''); ?>
  <tr class="<?= $cls ?>"><td class="mono strong"><?= e($c['container_no']) ?><div class="cell-sub"><?= e($c['line']) ?> · <?= e($c['type_code']) ?></div></td><td><?php foreach (array_filter(explode(',', (string) $c['jobs'])) as $j) { [$jid, $jn] = explode(':', $j); echo '<a class="link mono" href="' . e(app_url('/ops/shipment_view.php?id=' . $jid)) . '">' . e($jn) . '</a> '; } ?></td><td><?= $label ?></td><td><?= e(fmt_date($d['free_to'])) ?></td>
    <td><?= $left <= 0 ? '<span class="text-error strong">' . abs($left) . ' day(s) over</span>' : ($left <= 2 ? '<span class="text-warning strong">' . $left . ' day(s)</span>' : $left . ' days') ?></td><td class="num <?= $d['amount'] > 0 ? 'text-error strong' : '' ?>"><?= $d['amount'] > 0 ? fmt_ccy($d['amount'], $c['rate_currency']) . '<div class="cell-sub">' . $d['days'] . ' d × ' . number_format($k === 'dem' ? $c['demurrage_rate'] : $c['detention_rate'], 2) . '</div>' : '—' ?></td>
    <td class="actions"><?php if ($canPost && $d['amount'] > 0): ?><form method="post" class="flex gap-2 items-center justify-end" data-confirm="Post this charge to the job cost sheet?"><?= csrf_field() ?><input type="hidden" name="container_id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="kind" value="<?= $k === 'dem' ? 'demurrage' : 'detention' ?>"><input type="hidden" name="amount" value="<?= e((string) $d['amount']) ?>"><input type="hidden" name="days" value="<?= (int) $d['days'] ?>"><label class="check text-sm"><input type="checkbox" name="recharge"> recharge</label><button class="btn btn-secondary btn-sm">Post to job</button></form><?php elseif (can('containers.manage')): ?><a class="btn btn-ghost btn-sm" href="<?= e(app_url('/ops/containers.php?edit=' . $c['id'])) ?>">Update dates</a><?php endif; ?></td></tr>
<?php endforeach; endforeach; ?></tbody></table>
<?php if (!$list) echo empty_state('timer', 'No containers on the clock', 'Containers appear here once a discharge or gate-out date is recorded.'); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
