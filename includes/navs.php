<?php
/** Module tab bars. Each entry: [href, label, permission, icon, [alias scripts]] */

function nav_crm(): void
{
    render_subnav([
        ['/crm/leads.php', 'Leads & pipeline', 'crm.view', 'target', ['/crm/lead_form.php', '/crm/lead_view.php']],
        ['/crm/customers.php', 'Customers', 'crm.view', 'contact', ['/crm/customer_form.php', '/crm/customer_view.php']],
        ['/sales/quotations.php', 'Quotations', 'quotes.view', 'file-text'],
    ]);
}
function nav_sales(): void
{
    render_subnav([
        ['/sales/quotations.php', 'Quotations', 'quotes.view', 'file-text', ['/sales/quote_form.php', '/sales/quote_view.php']],
        ['/crm/leads.php', 'Leads & pipeline', 'crm.view', 'target'],
        ['/pricing/rates.php', 'Rates & tariffs', 'rates.view', 'tags'],
    ]);
}
function nav_pricing(): void
{
    render_subnav([
        ['/pricing/rates.php', 'Buying & selling rates', 'rates.view', 'tags', ['/pricing/rate_form.php']],
        ['/pricing/calculator.php', 'Rate & weight calculator', 'rates.view', 'calculator'],
        ['/pricing/agreements.php', 'Customer agreements', 'rates.view', 'handshake'],
    ]);
}
function nav_ops(): void
{
    render_subnav([
        ['/ops/shipments.php', 'Shipments / jobs', 'shipments.view', 'ship', ['/ops/shipment_form.php', '/ops/shipment_view.php']],
        ['/ops/tracking.php', 'Tracking board', 'shipments.view', 'map-pin'],
        ['/ops/consolidations.php', 'Consolidations', 'shipments.view', 'boxes', ['/ops/consol_view.php']],
        ['/ops/containers.php', 'Containers', 'shipments.view', 'container'],
        ['/ops/demurrage.php', 'Demurrage & detention', 'shipments.view', 'timer'],
    ]);
}
function nav_docs(): void
{
    render_subnav([
        ['/docs/documents.php', 'All documents', 'docs.view', 'files', ['/docs/doc_view.php']],
        ['/customs/clearances.php', 'Customs clearance', 'customs.view', 'landmark', ['/customs/clearance_view.php']],
    ]);
}
function nav_transport(): void
{
    render_subnav([
        ['/transport/trips.php', 'Trips', 'transport.view', 'truck', ['/transport/trip_form.php', '/transport/trip_view.php']],
        ['/transport/vehicles.php', 'Vehicles', 'transport.view', 'car', ['/transport/vehicle_view.php']],
        ['/transport/drivers.php', 'Drivers', 'transport.view', 'id-card'],
        ['/transport/maintenance.php', 'Maintenance & fuel', 'transport.view', 'wrench'],
    ]);
}
function nav_warehouse(): void
{
    render_subnav([
        ['/warehouse/receipts.php', 'Cargo receipts', 'warehouse.view', 'package-plus', ['/warehouse/receive.php', '/warehouse/cargo_view.php']],
        ['/warehouse/stock.php', 'Cargo in storage', 'warehouse.view', 'warehouse'],
        ['/warehouse/warehouses.php', 'Warehouses', 'warehouse.view', 'building-2'],
        ['/warehouse/locations.php', 'Locations', 'warehouse.view', 'map-pin'],
    ]);
}
function nav_partners(): void
{
    render_subnav([
        ['/partners/partners.php', 'All partners', 'partners.view', 'handshake', ['/partners/partner_view.php']],
    ]);
}
function nav_claims(): void
{
    render_subnav([
        ['/claims/claims.php', 'Claims', 'claims.view', 'siren', ['/claims/claim_form.php', '/claims/claim_view.php']],
        ['/claims/insurance.php', 'Cargo insurance', 'claims.view', 'umbrella'],
    ]);
}
function nav_finance_ar(): void
{
    render_subnav([
        ['/finance/invoices.php', 'Invoices', 'invoices.view', 'receipt', ['/finance/invoice_view.php', '/finance/invoice_create.php']],
        ['/finance/credit_notes.php', 'Credit notes', 'finance.view', 'undo-2'],
        ['/finance/payments.php', 'Receipts', 'finance.view', 'hand-coins', ['/finance/payment_form.php']],
        ['/finance/receivables.php', 'Receivables ageing', 'finance.view', 'hourglass'],
    ]);
}
function nav_finance_ap(): void
{
    render_subnav([
        ['/finance/bills.php', 'Supplier bills', 'finance.view', 'file-spreadsheet', ['/finance/bill_form.php', '/finance/bill_view.php']],
        ['/finance/bill_payments.php', 'Supplier payments', 'finance.view', 'banknote', ['/finance/bill_payment_form.php']],
        ['/finance/payables.php', 'Payables ageing', 'finance.view', 'hourglass'],
        ['/partners/partners.php', 'Partners & agents', 'partners.view', 'handshake'],
    ]);
}
function nav_finance(): void
{
    render_subnav([
        ['/finance/cashbook.php', 'Cash & bank', 'finance.view', 'banknote'],
        ['/finance/reconcile.php', 'Bank reconciliation', 'finance.view', 'check-check'],
        ['/finance/ledger.php', 'General ledger', 'finance.view', 'book-open'],
        ['/finance/journal.php', 'Journal entries', 'finance.view', 'notebook-pen', ['/finance/journal_view.php']],
        ['/finance/assets.php', 'Fixed assets', 'finance.view', 'building'],
        ['/finance/tax.php', 'Tax (VAT)', 'finance.view', 'percent'],
        ['/finance/statements.php', 'Financial statements', 'reports.finance', 'scale'],
    ]);
}
function nav_reports(): void
{
    render_subnav([
        ['/reports/index.php', 'Overview', 'reports.view', 'layout-grid'],
        ['/reports/profitability.php', 'Job profitability', 'reports.view', 'trending-up'],
        ['/reports/sales.php', 'Sales & customers', 'reports.view', 'target'],
        ['/reports/operations.php', 'Operations & volumes', 'reports.view', 'ship'],
        ['/reports/finance.php', 'Receivables & payables', 'reports.view', 'wallet'],
    ]);
}
function nav_master(): void
{
    render_subnav([
        ['/master/index.php', 'Overview', 'masterdata.manage', 'layout-grid'],
        ['/master/ports.php', 'Ports & airports', 'masterdata.manage', 'anchor'],
        ['/master/charge_codes.php', 'Charge codes', 'masterdata.manage', 'list'],
        ['/master/currencies.php', 'Currencies', 'masterdata.manage', 'coins'],
        ['/master/tax_codes.php', 'Tax codes', 'masterdata.manage', 'percent'],
        ['/master/branches.php', 'Branches', 'masterdata.manage', 'building-2'],
        ['/master/requirements.php', 'Required documents', 'masterdata.manage', 'file-check'],
        ['/master/workflows.php', 'Workflows', 'masterdata.manage', 'workflow'],
    ]);
}
