<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_permission('dashboard.view');

$pdo = db();
$period = resolve_report_period('this_month');
$modeF = input($_GET, 'mode'); $branchF = input_int($_GET, 'branch');
$canProfit = can('profit.view'); $canFin = can('invoices.view');

// ---- shared scope for shipment queries ------------------------------------
$sp = []; $scope = shipment_scope($sp, 's');
if ($modeF && isset(modes()[$modeF])) { $scope .= ' AND s.mode = :_mode'; $sp[':_mode'] = $modeF; }
if ($branchF && can('branches.all')) { $scope .= ' AND s.branch_id = :_br'; $sp[':_br'] = $branchF; }
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };
$row = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetch(); };
$all = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(); };
$pp = []; $inPeriod = created_between($period, $pp);
$today = app_today();

// ---- shipments ---------------------------------------------------------------
$byStatus = array_column($all("SELECT s.status, COUNT(*) n FROM shipments s WHERE 1=1 $scope GROUP BY s.status", $sp), 'n', 'status');
$active = array_sum(array_intersect_key($byStatus, array_flip(['booked', 'in_progress', 'in_transit', 'arrived'])));
$delayedList = delayed_shipments(200); $delayed = count($delayedList);
$completed = (int) $one("SELECT COUNT(*) FROM shipments s WHERE s.status IN ('delivered','closed') AND s.delivered_at BETWEEN :f AND :t $scope", [':f' => $period['from'], ':t' => $period['to']] + $sp);
$booked = (int) $one("SELECT COUNT(*) FROM shipments s WHERE 1=1 $inPeriod $scope", $pp + $sp);
$pendingTasks = (int) $one("SELECT COUNT(*) FROM tasks WHERE status = 'open' AND (assigned_user_id = :u OR assigned_role = :r OR :own = 1)", [':u' => $user['id'] ?? current_user()['id'], ':r' => current_user()['role'], ':own' => current_user()['role'] === 'owner' ? 1 : 0]);

// ---- sales -----------------------------------------------------------------------
$qp = []; $qInPeriod = created_between($period, $qp, 'q.created_at');
$leadsNew = (int) $one("SELECT COUNT(*) FROM leads l WHERE l.created_at >= :_f AND l.created_at < :_t", $qp);
$quotes = $row("SELECT COUNT(*) n, COALESCE(SUM(q.total_sell * IF(q.currency = :b, 1, COALESCE((SELECT rate_to_base FROM currencies c WHERE c.code = q.currency), 1))),0) v FROM quotations q WHERE q.status <> 'revised' $qInPeriod", $qp + [':b' => base_currency()]);
$won = (int) $one("SELECT COUNT(*) FROM quotations q WHERE q.status IN ('accepted','converted') $qInPeriod", $qp);
$decided = (int) $one("SELECT COUNT(*) FROM quotations q WHERE q.status IN ('accepted','converted','rejected','expired') $qInPeriod", $qp);
$conversion = $decided > 0 ? $won / $decided * 100 : 0;
$openQuotes = (int) $one("SELECT COUNT(*) FROM quotations WHERE status IN ('draft','pending_approval','approved','sent')");

// ---- sea / air ---------------------------------------------------------------------
$sea = $row("SELECT SUM(s.shipment_type = 'FCL') fcl, SUM(s.shipment_type = 'LCL') lcl, COALESCE(SUM(s.volume_cbm),0) cbm FROM shipments s WHERE s.mode = 'sea' AND s.status <> 'cancelled' $inPeriod $scope", $pp + $sp);
$containersN = (int) $one("SELECT COUNT(DISTINCT sc.container_id) FROM shipment_containers sc JOIN shipments s ON s.id = sc.shipment_id WHERE s.status <> 'cancelled' $inPeriod $scope", $pp + $sp);
$air = $row("SELECT COUNT(*) n, COALESCE(SUM(s.chargeable_kg),0) kg FROM shipments s WHERE s.mode = 'air' AND s.status <> 'cancelled' $inPeriod $scope", $pp + $sp);

// ---- customs / transport ---------------------------------------------------------------
$cusPending = (int) $one("SELECT COUNT(*) FROM customs_clearances WHERE status NOT IN ('released','cargo_released','cancelled')");
$cusDelayed = (int) $one("SELECT COUNT(*) FROM customs_clearances c JOIN shipments s ON s.id = c.shipment_id WHERE c.status NOT IN ('released','cargo_released','cancelled') AND s.ata IS NOT NULL AND s.ata <= :d", [':d' => date('Y-m-d', strtotime($today . ' -3 days'))]);
$tp = []; $tIn = created_between($period, $tp, 't.created_at');
$trips = $row("SELECT COUNT(*) n, SUM(t.status = 'delivered') d FROM transport_jobs t WHERE t.status <> 'cancelled' $tIn", $tp);
$veh = $row("SELECT COUNT(*) n, SUM(status = 'on_trip') busy FROM vehicles WHERE status <> 'inactive'");
$util = $veh['n'] > 0 ? $veh['busy'] / $veh['n'] * 100 : 0;

// ---- finance ---------------------------------------------------------------------------
$fp = [':f' => $period['from'], ':t' => $period['to']];
$revSql = "SELECT COALESCE(SUM(l.amount * i.exchange_rate),0) FROM invoice_lines l JOIN invoices i ON i.id = l.invoice_id WHERE l.account_code <> '1150' AND i.status IN ('issued','partial','paid') AND ";
$revenue = (float) $one($revSql . 'i.invoice_date BETWEEN :f AND :t', $fp);
$ar = (float) $one("SELECT COALESCE(SUM((total - paid - credited) * exchange_rate),0) FROM invoices WHERE status IN ('issued','partial')");
$arOver = (float) $one("SELECT COALESCE(SUM((total - paid - credited) * exchange_rate),0) FROM invoices WHERE status IN ('issued','partial') AND due_date < :t", [':t' => $today]);
$ap = (float) $one("SELECT COALESCE(SUM((total - paid) * exchange_rate),0) FROM supplier_bills WHERE status IN ('approved','partial')");
$pnl = can('reports.finance') ? gl_pnl($period['from'], $period['to']) : null;
$jobProfit = $row("SELECT COALESCE(SUM(pf.rev),0) rev, COALESCE(SUM(pf.cost),0) cost FROM shipments s LEFT JOIN " . job_profit_sub() . " pf ON pf.shipment_id = s.id WHERE s.status <> 'cancelled' $inPeriod $scope", $pp + $sp);
$jp = (float) $jobProfit['rev'] - (float) $jobProfit['cost'];

// monthly revenue chart (last 6 months)
$labels = []; $vals = []; $tips = [];
for ($i = 5; $i >= 0; $i--) {
    $m = date('Y-m', strtotime(date('Y-m-01', strtotime($today)) . " -$i months"));
    $v = (float) $one($revSql . "DATE_FORMAT(i.invoice_date, '%Y-%m') = :m", [':m' => $m]);
    $labels[] = date('M', strtotime($m . '-01')); $vals[] = round($v); $tips[] = date('F Y', strtotime($m . '-01'));
}

// top customers & workload
$topCust = $all("SELECT c.id, c.name, COUNT(s.id) jobs, COALESCE(SUM(pf.rev),0) rev, COALESCE(SUM(pf.rev - pf.cost),0) profit FROM shipments s JOIN customers c ON c.id = s.customer_id LEFT JOIN " . job_profit_sub() . " pf ON pf.shipment_id = s.id
    WHERE s.status <> 'cancelled' $inPeriod $scope GROUP BY c.id ORDER BY profit DESC, jobs DESC LIMIT 6", $pp + $sp);
$workload = $all("SELECT u.full_name, u.role, (SELECT COUNT(*) FROM shipments s WHERE s.owner_id = u.id AND s.status IN ('booked','in_progress','in_transit','arrived')) jobs,
    (SELECT COUNT(*) FROM tasks t WHERE t.assigned_user_id = u.id AND t.status = 'open') tasks, (SELECT COUNT(*) FROM tasks t WHERE t.assigned_user_id = u.id AND t.status = 'open' AND t.due_date < CURDATE()) late
    FROM users u WHERE u.is_active = 1 AND u.role IN ('operations','ops_manager','sales','sales_manager','customs','documentation','transport') ORDER BY jobs DESC, tasks DESC LIMIT 8");
$myTasks = $all("SELECT * FROM tasks WHERE status = 'open' AND (assigned_user_id = :u OR (assigned_user_id IS NULL AND assigned_role = :r)) ORDER BY due_date IS NULL, due_date LIMIT 6", [':u' => current_user()['id'], ':r' => current_user()['role']]);
$arrivals = $all("SELECT s.id, s.job_no, s.eta, s.status, c.name AS customer_name, pd.name AS dest_name FROM shipments s JOIN customers c ON c.id = s.customer_id LEFT JOIN ports pd ON pd.id = s.dest_port_id
    WHERE s.status = 'in_transit' AND s.eta BETWEEN :a AND :b $scope ORDER BY s.eta LIMIT 6", [':a' => $today, ':b' => date('Y-m-d', strtotime($today . ' +10 days'))] + $sp);

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
$first = explode(' ', current_user()['full_name'])[0];
page_header('Good ' . (date('G') < 12 ? 'morning' : (date('G') < 17 ? 'afternoon' : 'evening')) . ', ' . $first, 'Company-wide operations and finance for <strong>' . e($period['label']) . '</strong>.');
?>
<form method="get" class="filter-bar" style="justify-content:space-between;">
  <div class="chip-group">
    <?php foreach ($period['presets'] as $key => $p): ?><a class="chip <?= $period['preset'] === $key ? 'active' : '' ?>" href="<?= e(query_with(['preset' => $key, 'from' => null, 'to' => null])) ?>"><?= e($p['label']) ?></a><?php endforeach; ?>
  </div>
  <div class="flex gap-2 items-center">
    <input type="hidden" name="preset" value="<?= e($period['preset']) ?>">
    <?php if (!$period['preset']): ?><input type="hidden" name="from" value="<?= e($period['from']) ?>"><input type="hidden" name="to" value="<?= e($period['to']) ?>"><?php endif; ?>
    <select class="form-control" name="mode" onchange="this.form.submit()"><option value="">All modes</option><?= pair_options(modes(), $modeF) ?></select>
    <?php if (can('branches.all')): ?><select class="form-control" name="branch" onchange="this.form.submit()"><option value="">All branches</option><?= pair_options(branch_pairs(), $branchF) ?></select><?php endif; ?>
  </div>
</form>

<div class="kpi-grid">
  <?= kpi('Active shipments', number_format($active), 'ship', 'blue', (int) ($byStatus['booked'] ?? 0) . ' booked · ' . (int) ($byStatus['in_transit'] ?? 0) . ' in transit', '/ops/shipments.php?filter=active') ?>
  <?= kpi('Delayed / at risk', number_format($delayed), 'alarm-clock', $delayed ? 'red' : 'green', $delayed ? 'Missed ETD, late ETA or delayed milestones' : 'Everything is on schedule', '/ops/tracking.php?filter=delayed') ?>
  <?= kpi('Jobs booked', number_format($booked), 'package-check', 'blue', $completed . ' completed in period', '/ops/shipments.php') ?>
  <?php if ($canFin): ?><?= kpi('Revenue invoiced', format_money_short($revenue), 'trending-up', 'green', $canProfit ? 'Job profit: ' . format_money_short($jp) . ' (' . ($jobProfit['rev'] > 0 ? number_format($jp / $jobProfit['rev'] * 100, 1) : '0.0') . '%)' : 'Excl. tax', '/finance/invoices.php') ?>
  <?= kpi('Receivables', format_money_short($ar), 'hand-coins', $arOver > 0 ? 'amber' : 'green', $arOver > 0 ? format_money_short($arOver) . ' overdue' : 'Nothing overdue', '/finance/invoices.php?filter=overdue') ?>
  <?= kpi('Payables', format_money_short($ap), 'file-clock', 'purple', 'Approved supplier bills unpaid', '/finance/bills.php') ?><?php else: ?>
  <?= kpi('Open quotations', number_format($openQuotes), 'file-text', 'purple', 'Conversion ' . number_format($conversion, 0) . '% this period', '/sales/quotations.php') ?>
  <?= kpi('My open tasks', number_format($pendingTasks), 'list-checks', 'amber', 'Assigned to you or your team', '/tasks.php') ?><?php endif; ?>
</div>

<div class="layout-2-1 mb-4">
  <div class="grid-gap">
    <div class="card flush">
      <div class="card-head"><div><h3>Needs attention</h3><div class="sub">Shipments that are late, delayed or at risk</div></div><a class="btn btn-secondary btn-sm" href="<?= e(app_url('/ops/tracking.php?filter=delayed')) ?>">Open tracking board</a></div>
      <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Job</th><th>Customer</th><th>Route</th><th>Status</th><th>Why</th></tr></thead><tbody>
        <?php foreach (array_slice($delayedList, 0, 7) as $s):
            $why = $s['status'] === 'in_transit' && $s['eta'] < $today ? 'ETA ' . fmt_date($s['eta']) . ' passed' : (in_array($s['status'], ['booked', 'in_progress']) && $s['etd'] && $s['etd'] < $today && !$s['atd'] ? 'ETD ' . fmt_date($s['etd']) . ' missed' : ($s['delivery_due'] && $s['delivery_due'] < $today ? 'Delivery due ' . fmt_date($s['delivery_due']) : 'Delayed milestone')); ?>
          <tr><td><?= shipment_link($s) ?></td><td><?= e($s['customer_name']) ?></td><td><?= route_html($s['origin_name'], $s['dest_name']) ?></td><td><?= status_badge($s['status']) ?></td><td class="text-warning strong"><?= e($why) ?></td></tr>
        <?php endforeach; ?></tbody></table>
        <?php if (!$delayedList) echo empty_state('check-circle-2', 'No delayed shipments', 'Every active job is running to plan.'); ?></div>
    </div>
    <?php if ($canFin): ?>
    <div class="card">
      <div class="card-head"><div><h3>Revenue — last 6 months</h3><div class="sub">Invoiced revenue excluding tax and disbursements</div></div></div>
      <div class="chart-wrap" data-chart='<?= e(json_encode(['labels' => $labels, 'values' => $vals, 'tips' => $tips, 'title' => 'Revenue'])) ?>'></div>
    </div>
    <?php endif; ?>
  </div>
  <div class="grid-gap">
    <div class="card">
      <div class="card-head"><h3>My work</h3><a class="link text-sm" href="<?= e(app_url('/tasks.php')) ?>">All tasks</a></div>
      <?php foreach ($myTasks as $t): ?>
        <a class="notif-item" style="padding-left:0;padding-right:0;" href="<?= e(app_url($t['link'] ?: '/tasks.php')) ?>"><span class="icon-tile sm <?= $t['due_date'] && $t['due_date'] < $today ? 'red' : 'blue' ?>"><?= icon('check-square', 15) ?></span><div><div class="nt"><?= e($t['title']) ?></div><div class="ns"><?= $t['due_date'] ? 'Due ' . e(fmt_date($t['due_date'])) : 'No due date' ?></div></div></a>
      <?php endforeach; if (!$myTasks) echo '<div class="text-muted text-sm">No open tasks — nice.</div>'; ?>
    </div>
    <div class="card">
      <div class="card-head"><h3>Arriving in 10 days</h3></div>
      <?php foreach ($arrivals as $a): ?><div class="flex-between" style="padding:7px 0;border-bottom:1px solid var(--border)"><div><?= shipment_link($a) ?><div class="text-muted text-sm"><?= e($a['customer_name']) ?> · <?= e($a['dest_name']) ?></div></div><div class="text-sm strong"><?= e(fmt_date($a['eta'])) ?></div></div><?php endforeach;
      if (!$arrivals) echo '<div class="text-muted text-sm">No arrivals due.</div>'; ?>
    </div>
  </div>
</div>

<div class="section-title">Department snapshot · <?= e($period['label']) ?></div>
<div class="grid grid-3 mb-4">
  <div class="card tight"><h4 class="mb-3"><?= icon('target', 14) ?> Sales</h4>
    <dl class="desc-list"><dt>New leads</dt><dd><?= $leadsNew ?></dd><dt>Quotations issued</dt><dd><?= (int) $quotes['n'] ?> · <?= format_money_short($quotes['v']) ?></dd><dt>Won / decided</dt><dd><?= $won ?> / <?= $decided ?></dd><dt>Conversion rate</dt><dd><?= number_format($conversion, 0) ?>%</dd></dl></div>
  <div class="card tight"><h4 class="mb-3"><?= icon('ship', 14) ?> Sea freight</h4>
    <dl class="desc-list"><dt>FCL jobs</dt><dd><?= (int) $sea['fcl'] ?></dd><dt>LCL jobs</dt><dd><?= (int) $sea['lcl'] ?></dd><dt>Containers handled</dt><dd><?= $containersN ?></dd><dt>CBM handled</dt><dd><?= number_format((float) $sea['cbm'], 1) ?></dd></dl></div>
  <div class="card tight"><h4 class="mb-3"><?= icon('plane', 14) ?> Air freight</h4>
    <dl class="desc-list"><dt>Air shipments</dt><dd><?= (int) $air['n'] ?></dd><dt>Chargeable weight</dt><dd><?= number_format((float) $air['kg'], 0) ?> kg</dd><dt>Avg. per shipment</dt><dd><?= $air['n'] ? number_format($air['kg'] / $air['n'], 0) : 0 ?> kg</dd></dl></div>
  <div class="card tight"><h4 class="mb-3"><?= icon('landmark', 14) ?> Customs</h4>
    <dl class="desc-list"><dt>Pending clearances</dt><dd><?= $cusPending ?></dd><dt>Delayed releases (3d+)</dt><dd class="<?= $cusDelayed ? 'text-error' : '' ?>"><?= $cusDelayed ?></dd></dl></div>
  <div class="card tight"><h4 class="mb-3"><?= icon('truck', 14) ?> Transport</h4>
    <dl class="desc-list"><dt>Trips</dt><dd><?= (int) $trips['n'] ?></dd><dt>Delivered</dt><dd><?= (int) $trips['d'] ?></dd><dt>Vehicle utilisation</dt><dd><?= number_format($util, 0) ?>% (<?= (int) $veh['busy'] ?>/<?= (int) $veh['n'] ?>)</dd></dl></div>
  <?php if ($pnl || $canProfit): ?><div class="card tight"><h4 class="mb-3"><?= icon('wallet', 14) ?> Finance</h4>
    <dl class="desc-list">
      <dt>Job revenue (est.)</dt><dd><?= format_money_short($jobProfit['rev']) ?></dd><dt>Job costs</dt><dd><?= format_money_short($jobProfit['cost']) ?></dd><dt>Gross job profit</dt><dd class="<?= $jp < 0 ? 'text-error' : 'text-success' ?>"><?= format_money_short($jp) ?></dd>
      <?php if ($pnl): ?><dt>Net profit (ledger)</dt><dd class="<?= $pnl['net_profit'] < 0 ? 'text-error' : '' ?>"><?= format_money_short($pnl['net_profit']) ?></dd><?php endif; ?></dl></div><?php endif; ?>
</div>

<div class="grid grid-2">
  <div class="card flush"><div class="card-head"><div><h3>Top customers</h3><div class="sub">By job profit this period</div></div></div>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>Customer</th><th class="num">Jobs</th><th class="num">Revenue</th><?php if ($canProfit): ?><th class="num">Profit</th><?php endif; ?></tr></thead><tbody>
    <?php foreach ($topCust as $c): ?><tr><td><a class="link" href="<?= e(app_url('/crm/customer_view.php?id=' . $c['id'])) ?>"><?= e($c['name']) ?></a></td><td class="num"><?= (int) $c['jobs'] ?></td><td class="num"><?= format_money_short($c['rev']) ?></td><?php if ($canProfit): ?><td class="num <?= $c['profit'] < 0 ? 'text-error' : '' ?>"><?= format_money_short($c['profit']) ?></td><?php endif; ?></tr><?php endforeach; ?></tbody></table>
    <?php if (!$topCust) echo empty_state('users', 'No jobs in this period'); ?></div></div>
  <div class="card flush"><div class="card-head"><div><h3>Team workload</h3><div class="sub">Open jobs and tasks per employee</div></div></div>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>Employee</th><th class="num">Active jobs</th><th class="num">Open tasks</th><th class="num">Overdue</th></tr></thead><tbody>
    <?php foreach ($workload as $w): ?><tr><td class="strong"><?= e($w['full_name']) ?><div class="cell-sub"><?= e(role_label($w['role'])) ?></div></td><td class="num"><?= (int) $w['jobs'] ?></td><td class="num"><?= (int) $w['tasks'] ?></td><td class="num <?= $w['late'] ? 'text-error strong' : 'text-muted' ?>"><?= (int) $w['late'] ?></td></tr><?php endforeach; ?></tbody></table></div></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
