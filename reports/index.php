<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('reports.view');
$cards = [
    ['/reports/profitability.php', 'Job profitability', 'trending-up', 'green', 'Revenue, cost and margin per shipment — find the jobs that lose money.', can('profit.view')],
    ['/reports/sales.php', 'Sales & customers', 'target', 'blue', 'Pipeline, quotation conversion, top customers and sales staff performance.', true],
    ['/reports/operations.php', 'Operations & volumes', 'ship', 'purple', 'Shipments by mode, lane, status, delays, containers, CBM and chargeable weight.', true],
    ['/reports/finance.php', 'Receivables & payables', 'wallet', 'amber', 'Outstanding invoices and bills, ageing, branch revenue and cost.', can('invoices.view')],
    ['/finance/statements.php', 'Financial statements', 'scale', 'gray', 'Profit & loss, balance sheet, cash flow and trial balance.', can('reports.finance')],
    ['/finance/tax.php', 'Tax summary', 'percent', 'red', 'Output vs input tax by period.', can('finance.view')],
];
$pageTitle = 'Reports';
require __DIR__ . '/../includes/header.php';
page_header('Reports', 'Management reports, filterable by date, branch, employee, customer, mode, route and direction. Every table can be exported to CSV.');
nav_reports();
?>
<div class="grid grid-3"><?php foreach ($cards as [$href, $t, $ic, $tone, $d, $ok]): if (!$ok) continue; ?><a class="card" href="<?= e(app_url($href)) ?>"><div class="icon-tile <?= $tone ?> mb-3"><?= icon($ic, 20) ?></div><h3><?= e($t) ?></h3><p class="text-muted mt-1"><?= e($d) ?></p></a><?php endforeach; ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
