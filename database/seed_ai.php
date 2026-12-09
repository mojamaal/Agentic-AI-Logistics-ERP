<?php
/** Demo data for the AI, HR and collections features. Included by install.php after the freight demo data. */
require_once __DIR__ . '/../includes/bootstrap.php';
(function () {
    $pdo = db();
    $day = fn(int $o) => date('Y-m-d', strtotime("$o days"));
    $ins = function (string $t, array $r) use ($pdo) { $c = array_keys($r); $pdo->prepare("INSERT INTO `$t` (`" . implode('`,`', $c) . '`) VALUES (' . implode(',', array_fill(0, count($c), '?')) . ')')->execute(array_values($r)); return (int) $pdo->lastInsertId(); };

    $pdo->exec("INSERT INTO settings (setting_key, setting_value) VALUES ('ai_max_autonomy','trusted'), ('epf_employee_pct','8'), ('epf_employer_pct','12'), ('etf_pct','3'), ('ot_hour_divisor','200'), ('ot_multiplier','1.5') ON DUPLICATE KEY UPDATE setting_value = setting_value");

    // Employees, linked to the demo logins
    $pay = ['admin' => ['management', 'Managing Director', 450000, 0, 0], 'nimal' => ['sales', 'Sales Manager', 260000, 2, 600000], 'kasun' => ['sales', 'Sales Executive', 120000, 5, 350000], 'dilani' => ['sales', 'Sales Executive', 115000, 5, 300000],
        'ruwan' => ['operations', 'Operations Manager', 280000, 0, 0], 'sanduni' => ['operations', 'Operations Executive', 135000, 0, 0], 'chamara' => ['operations', 'Operations Executive', 125000, 0, 0], 'nadeesha' => ['documentation', 'Documentation Officer', 105000, 0, 0],
        'pradeep' => ['customs', 'Customs Executive', 140000, 0, 0], 'mahesh' => ['transport', 'Transport Coordinator', 110000, 0, 0], 'ishara' => ['warehouse', 'Warehouse Supervisor', 100000, 0, 0], 'ayesha' => ['accounts', 'Accountant', 190000, 0, 0]];
    $n = 1; $emp = [];
    foreach ($pdo->query("SELECT id, username, full_name, branch_id FROM users WHERE role <> 'customer' ORDER BY id")->fetchAll() as $u) {
        if (!isset($pay[$u['username']])) continue;
        [$dept, $title, $basic, $com, $target] = $pay[$u['username']];
        $emp[$u['username']] = $ins('employees', ['emp_no' => sprintf('E%03d', $n++), 'user_id' => $u['id'], 'full_name' => $u['full_name'], 'department' => $dept, 'designation' => $title, 'branch_id' => $u['branch_id'], 'joined_on' => $day(-400 - $n * 35), 'basic_salary' => $basic, 'allowances' => round($basic * 0.12, -2), 'commission_pct' => $com, 'monthly_target' => $target]);
    }
    foreach ($emp as $name => $id) for ($i = 10; $i >= 0; $i--) {
        $d = $day(-$i);
        if (date('N', strtotime($d)) >= 6) continue;
        $ins('attendance', ['employee_id' => $id, 'work_date' => $d, 'status' => ($name === 'chamara' && $i === 4) ? 'absent' : 'present', 'ot_hours' => in_array($name, ['sanduni', 'mahesh', 'ishara'], true) && $i % 3 === 0 ? 2 : 0]);
    }
    if (isset($emp['kasun'])) $ins('leave_requests', ['employee_id' => $emp['kasun'], 'leave_type' => 'annual', 'date_from' => $day(6), 'date_to' => $day(8), 'days' => 3, 'reason' => 'Family event']);
    if (isset($emp['nadeesha'])) $ins('leave_requests', ['employee_id' => $emp['nadeesha'], 'leave_type' => 'medical', 'date_from' => $day(-12), 'date_to' => $day(-11), 'days' => 2, 'status' => 'approved']);

    // Rate types and one price change in history
    $pdo->exec("UPDATE rates r JOIN partners p ON p.id = r.partner_id SET r.rate_type = CASE WHEN p.partner_type = 'agent' THEN 'agent' WHEN p.partner_type IN ('warehouse','terminal') THEN 'terminal' WHEN r.id % 4 = 0 THEN 'spot' ELSE 'contract' END");
    $first = (int) $pdo->query('SELECT MIN(id) FROM rates WHERE is_active = 1 AND valid_to >= CURDATE()')->fetchColumn();
    if ($first) $pdo->exec("UPDATE rates SET buy_rate = buy_rate + 25, sell_rate = sell_rate + 40 WHERE id = $first");

    // Ocean: a transshipment
    $pdo->exec("UPDATE shipments SET transship_via = 'Singapore' WHERE mode = 'sea' AND status = 'in_transit' ORDER BY id DESC LIMIT 1");

    // Collections
    $late = $pdo->query("SELECT customer_id, SUM((total-paid-credited)*exchange_rate) bal FROM invoices WHERE status IN ('issued','partial') AND due_date < CURDATE() GROUP BY customer_id ORDER BY bal DESC LIMIT 2")->fetchAll();
    foreach ($late as $i => $l) $ins('payment_promises', ['customer_id' => $l['customer_id'], 'amount' => round($l['bal'] / 2, 2), 'promise_date' => $day($i === 0 ? -3 : 5), 'note' => $i === 0 ? 'Cheque promised by finance manager' : 'Bank transfer after month end']);
})();
