<?php
/** Monthly payroll with overtime, no-pay, EPF / ETF (percentages configurable) and gross-profit commission. */
require_once __DIR__ . '/../includes/ai/core.php';
require_permission('hr.payroll');
$period = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', input($_GET, 'period')) ? input($_GET, 'period') : date('Y-m');
$rates = ['epf_employee_pct' => ['EPF employee %', '8'], 'epf_employer_pct' => ['EPF employer %', '12'], 'etf_pct' => ['ETF %', '3'], 'ot_hour_divisor' => ['OT: basic ÷ this = hourly rate', '200'], 'ot_multiplier' => ['OT multiplier', '1.5']];
if (is_post()) {
    verify_csrf();
    try {
        $a = input($_POST, 'action');
        if ($a === 'rates') {
            foreach ($rates as $k => $r) { $v = input_float($_POST, $k); need($v >= 0 && $v <= 1000, 'Check the percentages.'); q_run('INSERT INTO settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', [$k, $v]); }
            log_activity('payroll_rates', 'Payroll rates changed'); flash('success', 'Rates saved. Recalculate the draft payroll.');
        } elseif ($a === 'calculate') {
            $run = q_row('SELECT * FROM payroll_runs WHERE period = ?', [$period]);
            need(!$run || $run['status'] === 'draft', 'This month is already paid.');
            $pct = fn($k) => (float) setting($k, $rates[$k][1]);
            $commission = array_column(ai_sales_targets($period), 'commission', 'employee');
            db()->beginTransaction();
            $rid = $run ? (int) $run['id'] : q_insert('payroll_runs', ['period' => $period, 'created_by' => me_id()]);
            q_run('DELETE FROM payroll_lines WHERE run_id = ?', [$rid]);
            $net = 0; $cost = 0;
            foreach (q_all("SELECT * FROM employees WHERE status = 'active'") as $e) {
                $att = q_row("SELECT COALESCE(SUM(ot_hours),0) ot, COALESCE(SUM(status = 'absent') + 0.5 * SUM(status = 'half_day'),0) absent FROM attendance WHERE employee_id = ? AND DATE_FORMAT(work_date, '%Y-%m') = ?", [$e['id'], $period]);
                $basic = (float) $e['basic_salary']; $nopay = round($basic / 30 * (float) $att['absent'], 2);
                $ot = round($basic / max(1, $pct('ot_hour_divisor')) * $pct('ot_multiplier') * (float) $att['ot'], 2);
                $com = (float) ($commission[$e['full_name']] ?? 0);
                $liable = max(0, $basic - $nopay);
                $epf = round($liable * $pct('epf_employee_pct') / 100, 2); $epfr = round($liable * $pct('epf_employer_pct') / 100, 2); $etf = round($liable * $pct('etf_pct') / 100, 2);
                $n = round($basic + $e['allowances'] + $ot + $com - $nopay - $epf, 2);
                q_insert('payroll_lines', ['run_id' => $rid, 'employee_id' => $e['id'], 'basic' => $basic, 'allowances' => $e['allowances'], 'ot_amount' => $ot, 'commission' => $com, 'no_pay' => $nopay, 'epf_employee' => $epf, 'epf_employer' => $epfr, 'etf' => $etf, 'net' => $n]);
                $net += $n; $cost += $n + $epf + $epfr + $etf;
            }
            q_run('UPDATE payroll_runs SET total_net = ?, total_cost = ? WHERE id = ?', [$net, $cost, $rid]);
            db()->commit();
            log_activity('payroll_calculate', "Payroll $period calculated", 'payroll', $rid); flash('success', 'Payroll calculated. Check it before marking it paid.');
        } elseif ($a === 'paid') {
            need(q_run("UPDATE payroll_runs SET status = 'paid', paid_at = NOW() WHERE period = ? AND status = 'draft'", [$period]) > 0, 'Calculate the payroll first.');
            log_activity('payroll_paid', "Payroll $period marked paid"); flash('success', 'Marked as paid. Record the bank payment under Finance → Expenses.');
        }
    } catch (RuntimeException $e) { if (db()->inTransaction()) db()->rollBack(); flash('error', $e->getMessage()); }
    redirect('/hr/payroll.php?period=' . $period);
}
$run = q_row('SELECT * FROM payroll_runs WHERE period = ?', [$period]);
$lines = $run ? q_all('SELECT l.*, e.full_name, e.emp_no FROM payroll_lines l JOIN employees e ON e.id = l.employee_id WHERE run_id = ? ORDER BY e.full_name', [$run['id']]) : [];
$pageTitle = 'Payroll & commission';
require __DIR__ . '/../includes/header.php';
page_header('Payroll & commission', 'Commission is paid on the gross profit of each salesperson\'s jobs, not on invoice value.',
    (!$run || $run['status'] === 'draft' ? post_btn('calculate', [], $run ? 'Recalculate' : 'Calculate payroll', 'btn btn-primary', '', 'calculator') : '') . ($run && $run['status'] === 'draft' ? ' ' . post_btn('paid', [], 'Mark paid', 'btn btn-secondary', 'Mark this payroll as paid? It can no longer be recalculated.') : ''));
?>
<form class="flex gap-2 items-center mb-4"><label class="strong" for="period">Month</label><input class="form-control" type="month" id="period" name="period" value="<?= e($period) ?>" style="width:180px" onchange="this.form.submit()"><?= $run ? status_badge($run['status'] === 'paid' ? 'paid' : 'draft') : '' ?></form>
<?php if ($run): ?><div class="kpi-grid"><?= kpi('Net pay', format_money_short($run['total_net']), 'banknote', 'blue') ?><?= kpi('Total cost to company', format_money_short($run['total_cost']), 'wallet', 'amber', 'Including employer EPF and ETF') ?><?= kpi('Commission', format_money_short(array_sum(array_column($lines, 'commission'))), 'percent', 'green') ?></div><?php endif; ?>
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Employee</th><th class="num">Basic</th><th class="num">Allow.</th><th class="num">OT</th><th class="num">Commission</th><th class="num">No pay</th><th class="num">EPF (emp.)</th><th class="num">Net</th><th class="num">EPF + ETF (co.)</th></tr></thead><tbody>
<?php foreach ($lines as $l): ?><tr><td><?= e($l['full_name']) ?><div class="cell-sub mono"><?= e($l['emp_no']) ?></div></td><?php foreach (['basic', 'allowances', 'ot_amount', 'commission', 'no_pay', 'epf_employee'] as $k): ?><td class="num"><?= number_format((float) $l[$k], 2) ?></td><?php endforeach; ?><td class="num strong"><?= number_format((float) $l['net'], 2) ?></td><td class="num"><?= number_format($l['epf_employer'] + $l['etf'], 2) ?></td></tr><?php endforeach; ?></tbody></table><?php if (!$lines) echo empty_state('banknote', 'Not calculated yet', 'Press “Calculate payroll” for this month.'); ?></div></div>
<div class="layout-2-1 mt-3">
  <div class="card flush"><div class="card-head"><h3>Sales targets & commission · <?= e($period) ?></h3></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Employee</th><th class="num">Jobs</th><th class="num">Gross profit</th><th class="num">Target</th><th class="num">Achieved</th><th class="num">Commission</th></tr></thead><tbody><?php foreach (ai_sales_targets($period) as $t): ?><tr><td><?= e($t['employee']) ?></td><td class="num"><?= $t['jobs'] ?></td><td class="num"><?= format_money_short($t['gross_profit']) ?></td><td class="num"><?= format_money_short($t['target']) ?></td><td class="num"><?= $t['achieved_pct'] === null ? '—' : $t['achieved_pct'] . '%' ?></td><td class="num strong"><?= format_money($t['commission']) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="rates"><div class="card-head"><div><h3>Statutory & overtime rates</h3><div class="sub">Confirm these against current Sri Lankan rules.</div></div></div><?php foreach ($rates as $k => [$label, $def]) echo fld($label, $k, setting($k, $def), 'number', 'step="0.01" min="0" required'); ?><button class="btn btn-secondary btn-sm">Save rates</button></form>
</div>
<?php require __DIR__ . '/../includes/footer.php';
