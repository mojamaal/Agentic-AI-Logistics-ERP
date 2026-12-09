<?php
/** Sidebar navigation (grouped, permission-aware). Included by header.php.
 *  Rendered inside a closure so its loop variables never leak into the page. */
(function (array $navBadges) {
$user = current_user();
$script = $_SERVER['SCRIPT_NAME'] ?? '';
$base = rtrim(rawurldecode(parse_url(APP_URL, PHP_URL_PATH) ?: ''), '/');
$rel = substr($script, strlen($base));

// [href, label, icon, permission(s), [active path prefixes], badge key]
$sections = [
    'Overview' => [
        ['/index.php', 'Dashboard', 'layout-grid', 'dashboard.view', ['/index.php']],
        ['/tasks.php', 'My Work', 'list-checks', 'tasks.view', ['/tasks.php'], 'tasks'],
        ['/approvals.php', 'Approvals', 'shield-check', 'tasks.view', ['/approvals.php'], 'approvals'],
    ],
    'AI Workspace' => [
        ['/ai/assistant.php', 'AI Assistant', 'sparkles', 'ai.use', ['/ai/assistant.php']],
        ['/ai/center.php', 'Command Centre', 'radar', 'ai.use', ['/ai/center.php']],
        ['/ai/outbox.php', 'Outbox (drafts)', 'send', 'ai.use', ['/ai/outbox.php']],
    ],
    'Sales & CRM' => [
        ['/crm/leads.php', 'Leads & Pipeline', 'target', 'crm.view', ['/crm/lead']],
        ['/crm/customers.php', 'Customers', 'contact', 'crm.view', ['/crm/customer']],
        ['/sales/quotations.php', 'Quotations', 'file-text', 'quotes.view', ['/sales/quot', '/sales/quote_']],
        ['/pricing/rates.php', 'Rates & Tariffs', 'tags', 'rates.view', ['/pricing/']],
    ],
    'Operations' => [
        ['/ops/shipments.php', 'Shipments / Jobs', 'ship', 'shipments.view', ['/ops/shipments.php', '/ops/shipment_']],
        ['/ops/tracking.php', 'Tracking Board', 'map-pin', 'shipments.view', ['/ops/tracking.php']],
        ['/ops/consolidations.php', 'Consolidations', 'boxes', 'shipments.view', ['/ops/consol']],
        ['/ops/containers.php', 'Containers', 'container', 'shipments.view', ['/ops/containers.php']],
        ['/ops/demurrage.php', 'Demurrage & Detention', 'timer', 'shipments.view', ['/ops/demurrage.php']],
        ['/ops/schedules.php', 'Sailings, Flights & VGM', 'calendar-clock', 'shipments.view', ['/ops/schedules.php']],
    ],
    'Documents & Customs' => [
        ['/docs/documents.php', 'Documents', 'files', 'docs.view', ['/docs/documents.php', '/docs/doc_']],
        ['/customs/clearances.php', 'Customs Clearance', 'landmark', 'customs.view', ['/customs/']],
    ],
    'Transport & Warehouse' => [
        ['/transport/trips.php', 'Transport Trips', 'truck', 'transport.view', ['/transport/trip']],
        ['/transport/vehicles.php', 'Fleet & Drivers', 'car', 'transport.view', ['/transport/vehicle', '/transport/drivers.php', '/transport/maintenance.php']],
        ['/warehouse/receipts.php', 'Cargo Receipts', 'package-plus', 'warehouse.view', ['/warehouse/receipts.php', '/warehouse/receive.php', '/warehouse/cargo_']],
        ['/warehouse/stock.php', 'Cargo In Storage', 'warehouse', 'warehouse.view', ['/warehouse/stock.php', '/warehouse/warehouses.php']],
    ],
    'Partners & Risk' => [
        ['/partners/partners.php', 'Carriers, Agents & Suppliers', 'handshake', 'partners.view', ['/partners/']],
        ['/claims/claims.php', 'Claims', 'siren', 'claims.view', ['/claims/claim']],
        ['/claims/insurance.php', 'Cargo Insurance', 'umbrella', 'claims.view', ['/claims/insurance.php']],
    ],
    'Finance' => [
        ['/finance/invoices.php', 'Customer Invoices', 'receipt', 'invoices.view', ['/finance/invoice', '/finance/credit_notes.php']],
        ['/finance/collections.php', 'Credit & Collections', 'shield-alert', 'invoices.view', ['/finance/collections.php']],
        ['/finance/payments.php', 'Receipts', 'hand-coins', 'finance.view', ['/finance/payments.php', '/finance/payment_form.php']],
        ['/finance/bills.php', 'Supplier Bills', 'file-spreadsheet', 'finance.view', ['/finance/bill']],
        ['/finance/expenses.php', 'Expenses', 'receipt-text', 'finance.view', ['/finance/expenses.php']],
        ['/finance/cashbook.php', 'Cash & Bank', 'banknote', 'finance.view', ['/finance/cashbook.php', '/finance/reconcile.php']],
        ['/finance/ledger.php', 'General Ledger', 'book-open', 'finance.view', ['/finance/ledger.php', '/finance/journal.php', '/finance/assets.php', '/finance/tax.php']],
        ['/finance/statements.php', 'Financial Statements', 'scale', 'reports.finance', ['/finance/statements.php']],
    ],
    'People' => [
        ['/hr/employees.php', 'Employees', 'users', 'hr.view', ['/hr/employees.php']],
        ['/hr/attendance.php', 'Attendance & Leave', 'calendar-check', 'hr.view', ['/hr/attendance.php']],
        ['/hr/payroll.php', 'Payroll & Commission', 'banknote', 'hr.payroll', ['/hr/payroll.php']],
    ],
    'Insights' => [
        ['/reports/insights.php', 'Management Insights', 'line-chart', 'reports.view', ['/reports/insights.php']],
        ['/reports/index.php', 'Reports', 'bar-chart-3', 'reports.view', ['/reports/index.php', '/reports/finance', '/reports/operations', '/reports/profit', '/reports/sales']],
    ],
    'Administration' => [
        ['/master/index.php', 'Master Data', 'database', 'masterdata.manage', ['/master/']],
        ['/users.php', 'Staff & Roles', 'user-cog', 'users.manage', ['/users.php']],
        ['/audit.php', 'Audit Log', 'history', 'audit.view', ['/audit.php']],
        ['/settings.php', 'Settings & Workflows', 'settings', 'settings.manage', ['/settings.php']],
    ],
];
?>
<aside class="sidebar" id="sidebar">
  <div class="brand-block">
    <div class="brutal-logo"><span class="mark">CS</span><span class="word"><?= e(APP_NAME) ?></span></div>
    <span class="brand-sub"><?= e(APP_TAGLINE) ?></span>
  </div>

  <?php foreach ($sections as $heading => $items):
      $visible = array_filter($items, fn($it) => can_any((array) $it[3]));
      if (!$visible) continue; ?>
    <div class="nav-section">
      <div class="nav-heading"><?= e($heading) ?></div>
      <nav class="nav-group">
        <?php foreach ($visible as $it):
            $active = false;
            foreach ($it[4] as $match) { if (str_starts_with($rel, $match)) { $active = true; break; } }
            $badge = isset($it[5]) ? (int) ($navBadges[$it[5]] ?? 0) : 0; ?>
          <a class="nav-item <?= $active ? 'active' : '' ?>" href="<?= e(app_url($it[0])) ?>">
            <?= icon($it[2], 18) ?><span class="nav-label"><?= e($it[1]) ?></span>
            <?php if ($badge > 0): ?><span class="nav-count" title="Needs attention"><?= $badge ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </nav>
    </div>
  <?php endforeach; ?>

  <div class="sidebar-footer">
    <div class="user-chip">
      <div class="avatar"><?= e(strtoupper(substr($user['full_name'] ?? '?', 0, 1))) ?></div>
      <div class="who">
        <div class="name"><?= e($user['full_name'] ?? '') ?></div>
        <div class="role"><?= e(role_label($user['role'] ?? '')) ?></div>
      </div>
    </div>
  </div>
</aside>
<div class="sidebar-backdrop" data-nav-close></div>
<?php })($navBadges ?? []); ?>
