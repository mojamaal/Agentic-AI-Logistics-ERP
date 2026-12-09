<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('masterdata.manage');
$pdo = db();
$cnt = fn($t) => (int) $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
$cards = [
    ['/master/ports.php', 'Ports & airports', 'anchor', 'blue', $cnt('ports') . ' locations', 'Origins and destinations for rates, quotes and jobs.'],
    ['/master/charge_codes.php', 'Charge codes', 'list', 'purple', $cnt('charge_codes') . ' charges', 'Standard charges and the accounts they post to.'],
    ['/master/currencies.php', 'Currencies', 'coins', 'green', $cnt('currencies') . ' currencies', 'Exchange rates to ' . base_currency() . '.'],
    ['/master/tax_codes.php', 'Tax codes', 'percent', 'amber', $cnt('tax_codes') . ' codes', 'VAT, zero-rated and exempt.'],
    ['/master/branches.php', 'Branches', 'building-2', 'blue', $cnt('branches') . ' branches', 'Offices and branch-level access.'],
    ['/master/requirements.php', 'Required documents', 'file-check', 'red', $cnt('document_requirements') . ' rules', 'Drives missing-document alerts.'],
    ['/master/workflows.php', 'Import & export workflows', 'workflow', 'purple', $cnt('workflow_steps') . ' steps', 'Milestones each job goes through.'],
    ['/partners/partners.php', 'Carriers, agents & suppliers', 'handshake', 'green', $cnt('partners') . ' partners', 'Shipping lines, airlines, agents and vendors.'],
    ['/warehouse/warehouses.php', 'Warehouses & locations', 'warehouse', 'amber', $cnt('warehouses') . ' sites', 'Storage sites and bin locations.'],
    ['/settings.php', 'Settings & approval rules', 'settings', 'gray', '', 'Company details, defaults, approvals.'],
];
$pageTitle = 'Master Data';
require __DIR__ . '/../includes/header.php';
page_header('Master data', 'The reference lists the whole ERP is built on. Set them up once; every module reuses them.');
nav_master();
?>
<div class="grid grid-3">
<?php foreach ($cards as [$href, $t, $ic, $tone, $meta, $desc]): ?>
  <a class="card" href="<?= e(app_url($href)) ?>"><div class="icon-tile <?= $tone ?> mb-3"><?= icon($ic, 20) ?></div><h3><?= e($t) ?></h3><div class="text-muted mt-1"><?= e($desc) ?></div><?php if ($meta): ?><div class="mt-3 strong text-sm"><?= e($meta) ?></div><?php endif; ?></a>
<?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
