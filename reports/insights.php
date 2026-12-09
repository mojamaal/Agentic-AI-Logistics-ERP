<?php
/** Management insights: risk, profitability, performance, utilisation, leakage and exposure on one page. */
require_once __DIR__ . '/../includes/ai/core.php';
require_permission('reports.view');
$run = fn(string $tool, array $args = []) => can_any((array) ai_tools()[$tool]['perm']) ? (ai_tools()[$tool]['run'])($args) : [];
$table = function (string $title, array $rows, string $question = '') {
    echo '<div class="card flush"><div class="card-head"><h3>' . e($title) . '</h3>' . ($question ? '<button type="button" class="btn btn-ghost btn-sm" data-copilot-ask="' . e($question) . '">' . icon('sparkles', 14) . ' Explain</button>' : '') . '</div><div class="table-wrap">';
    if (!$rows) { echo empty_state('check-circle-2', 'Nothing to show') . '</div></div>'; return; }
    $cols = array_values(array_diff(array_keys($rows[0]), ['link', 'sid', 'branch_id', 'accrued_base']));
    echo '<table class="data-table"><thead><tr>';
    foreach ($cols as $c) echo '<th>' . e(ucfirst(str_replace(['_lkr', '_'], ['', ' '], $c))) . '</th>';
    echo '</tr></thead><tbody>';
    foreach (array_slice($rows, 0, 10) as $r) {
        echo '<tr>';
        foreach ($cols as $i => $c) {
            $v = $r[$c] ?? null;
            $text = $v === null || $v === '' ? '—' : (str_ends_with($c, '_lkr') || in_array($c, ['gross_profit', 'commission', 'target'], true) ? format_money_short($v) : (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? fmt_date($v) : (string) $v));
            echo '<td>' . ($i === 0 && !empty($r['link']) ? '<a class="link" href="' . e(app_url($r['link'])) . '">' . e($text) . '</a>' : e($text)) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div></div>';
};
$biz = $run('business_overview'); $unbilled = $run('unbilled_work'); $wh = $run('warehouse_status');
$pageTitle = 'Management insights';
require __DIR__ . '/../includes/header.php';
page_header('Management insights', 'Where the business is at risk, where it earns and who performs.', btn_link('/reports/index.php', 'All reports', 'bar-chart-3'));
?>
<div class="grid grid-2">
<?php
$table('Shipments at risk', $run('find_shipments', ['when' => 'delayed'])['shipments'] ?? [], 'Which shipments are at risk and why?');
$table('Containers near end of free time', ai_free_time(5), 'Which containers are at risk of demurrage?');
$table('Revenue by customer (90 days)', $biz['top_customers_90d'] ?? [], 'Which customers bring the most profit?');
$table('Profit by route', $run('job_profitability', ['group_by' => 'route'])['rows'] ?? [], 'Which routes are most profitable and why?');
$table('Least profitable shipments', $run('job_profitability', ['worst_first' => true])['rows'] ?? [], 'Which shipments are losing money?');
$table('Carrier performance', $run('partner_performance', ['type' => 'shipping_line'])['partners'] ?? []);
$table('Overseas agent performance', $run('partner_performance', ['type' => 'agent'])['partners'] ?? []);
$table('Sales representative performance (this month)', ai_sales_targets(date('Y-m')));
$table('Container utilisation', $biz['containers'] ?? []);
$table('Warehouse utilisation', $wh['warehouses'] ?? []);
$table('Unbilled charges', $unbilled['ready_to_invoice'] ?? [], 'What work is delivered but not invoiced?');
$table('Receivables', $run('receivables')['customers'] ?? [], 'Which customers have overdue invoices?');
$table('Payables', $run('payables')['bills'] ?? []);
$table('Currency exposure — to collect', $biz['receivable_exposure_by_currency'] ?? []);
$table('Currency exposure — to pay', $biz['payable_exposure_by_currency'] ?? []);
?>
</div>
<?php require __DIR__ . '/../includes/footer.php';
