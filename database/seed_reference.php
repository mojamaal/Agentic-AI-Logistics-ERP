<?php
/**
 * Reference data every installation needs: chart of accounts, currencies, tax codes, charge codes,
 * ports, workflows, required documents, approval rules, settings, branches and the owner login.
 * Included by install.php ($pdo is connected to the caliship-ai database).
 */
$ins = function (string $table, array $rows) use ($pdo) {
    foreach ($rows as $r) {
        $cols = array_keys($r);
        $pdo->prepare("INSERT INTO `$table` (`" . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_map(fn($c) => ':' . $c, $cols)) . ')')->execute($r);
    }
};

// ---- Branches -----------------------------------------------------------
$ins('branches', [
    ['code' => 'CMB', 'name' => 'Colombo (Head Office)', 'city' => 'Colombo', 'address' => '45 Sir Baron Jayatilaka Mawatha, Colombo 01', 'phone' => '+94 11 234 5678'],
    ['code' => 'KAT', 'name' => 'Katunayake (Airport)', 'city' => 'Katunayake', 'address' => 'Air Cargo Village, Bandaranaike Int. Airport, Katunayake', 'phone' => '+94 11 225 7788'],
    ['code' => 'KDY', 'name' => 'Kandy', 'city' => 'Kandy', 'address' => '12 Peradeniya Road, Kandy', 'phone' => '+94 81 223 4455'],
]);

// ---- Currencies & tax -----------------------------------------------------
$ins('currencies', [
    ['code' => 'LKR', 'name' => 'Sri Lankan Rupee', 'symbol' => 'Rs.', 'rate_to_base' => 1, 'is_base' => 1],
    ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'rate_to_base' => 305.50, 'is_base' => 0],
    ['code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'rate_to_base' => 332.00, 'is_base' => 0],
    ['code' => 'GBP', 'name' => 'British Pound', 'symbol' => '£', 'rate_to_base' => 389.00, 'is_base' => 0],
    ['code' => 'CNY', 'name' => 'Chinese Yuan', 'symbol' => '¥', 'rate_to_base' => 42.10, 'is_base' => 0],
    ['code' => 'AED', 'name' => 'UAE Dirham', 'symbol' => 'د.إ', 'rate_to_base' => 83.20, 'is_base' => 0],
    ['code' => 'SGD', 'name' => 'Singapore Dollar', 'symbol' => 'S$', 'rate_to_base' => 228.00, 'is_base' => 0],
    ['code' => 'INR', 'name' => 'Indian Rupee', 'symbol' => '₹', 'rate_to_base' => 3.65, 'is_base' => 0],
]);
$ins('tax_codes', [
    ['code' => 'VAT', 'name' => 'VAT (standard)', 'rate' => 18],
    ['code' => 'ZERO', 'name' => 'Zero-rated (international transport / exports)', 'rate' => 0],
    ['code' => 'EXEMPT', 'name' => 'Exempt / no tax', 'rate' => 0],
]);
$vat = (int) $pdo->query("SELECT id FROM tax_codes WHERE code = 'VAT'")->fetchColumn();
$zero = (int) $pdo->query("SELECT id FROM tax_codes WHERE code = 'ZERO'")->fetchColumn();

// ---- Charge codes ---------------------------------------------------------
$cc = [
    // code, name, category, basis, tax, revenue acct, cost acct
    ['FRT-OCN', 'Ocean freight', 'freight', 'container', $zero, '4000', '5000'],
    ['FRT-LCL', 'LCL ocean freight', 'freight', 'cbm', $zero, '4000', '5000'],
    ['FRT-AIR', 'Air freight', 'freight', 'kg', $zero, '4000', '5000'],
    ['FRT-ROAD', 'Road freight', 'freight', 'shipment', $vat, '4000', '5000'],
    ['BAF', 'Bunker adjustment factor (BAF)', 'freight', 'container', $zero, '4000', '5000'],
    ['FSC', 'Fuel surcharge', 'freight', 'kg', $zero, '4000', '5000'],
    ['SSC', 'Security surcharge', 'freight', 'kg', $zero, '4000', '5000'],
    ['THC-O', 'Origin terminal handling (THC)', 'origin', 'container', $zero, '4010', '5010'],
    ['THC-D', 'Destination terminal handling (THC)', 'destination', 'container', $vat, '4010', '5010'],
    ['DOC-O', 'Origin documentation fee', 'origin', 'shipment', $zero, '4050', '5090'],
    ['DOC-D', 'Destination documentation / D.O. fee', 'destination', 'shipment', $vat, '4050', '5090'],
    ['AWB-FEE', 'AWB / airline documentation fee', 'documentation', 'shipment', $zero, '4050', '5090'],
    ['ISPS', 'Security (ISPS) charge', 'origin', 'container', $zero, '4010', '5010'],
    ['CFS', 'CFS / cargo handling charges', 'destination', 'cbm', $vat, '4010', '5010'],
    ['AGT-FEE', 'Overseas agent handling', 'origin', 'shipment', $zero, '4010', '5050'],
    ['CUS-FEE', 'Customs clearance service fee', 'customs', 'shipment', $vat, '4020', '5020'],
    ['CUS-DUTY', 'Customs duty & taxes (paid on behalf)', 'disbursement', 'shipment', null, '1150', '1150'],
    ['PORT-STO', 'Port storage charges (paid on behalf)', 'disbursement', 'day', null, '1150', '1150'],
    ['TRK-O', 'Origin trucking / pick-up', 'transport', 'shipment', $vat, '4030', '5030'],
    ['TRK-D', 'Delivery trucking', 'transport', 'shipment', $vat, '4030', '5030'],
    ['WH-STO', 'Warehouse storage', 'warehouse', 'cbm', $vat, '4040', '5040'],
    ['WH-HAN', 'Warehouse handling / loading', 'warehouse', 'shipment', $vat, '4040', '5040'],
    ['INS', 'Cargo insurance premium', 'insurance', 'shipment', $vat, '4050', '5060'],
    ['DEM', 'Demurrage', 'destination', 'day', $zero, '4050', '5090'],
    ['DET', 'Detention', 'destination', 'day', $zero, '4050', '5090'],
    ['SCREEN', 'Cargo screening / X-ray', 'origin', 'kg', $zero, '4010', '5010'],
    ['OTH', 'Other charges', 'other', 'shipment', $vat, '4050', '5090'],
];
foreach ($cc as [$code, $name, $cat, $basis, $tax, $rev, $cost]) $ins('charge_codes', [['code' => $code, 'name' => $name, 'category' => $cat, 'basis' => $basis, 'tax_code_id' => $tax, 'rev_account' => $rev, 'cost_account' => $cost]]);

// ---- Ports & airports -----------------------------------------------------
$ports = [
    ['LKCMB', 'Colombo', 'Sri Lanka', 'seaport'], ['LKHBA', 'Hambantota', 'Sri Lanka', 'seaport'], ['CMB', 'Bandaranaike Int. Airport (Katunayake)', 'Sri Lanka', 'airport'], ['LKKDY', 'Kandy (inland)', 'Sri Lanka', 'inland'],
    ['CNCAN', 'Guangzhou (Nansha)', 'China', 'seaport'], ['CNSHA', 'Shanghai', 'China', 'seaport'], ['CNSZX', 'Shenzhen (Yantian)', 'China', 'seaport'], ['CNNGB', 'Ningbo', 'China', 'seaport'],
    ['CAN', 'Guangzhou Baiyun Airport', 'China', 'airport'], ['PVG', 'Shanghai Pudong Airport', 'China', 'airport'], ['HKG', 'Hong Kong Airport', 'Hong Kong', 'airport'],
    ['SGSIN', 'Singapore', 'Singapore', 'seaport'], ['SIN', 'Singapore Changi Airport', 'Singapore', 'airport'], ['MYPKG', 'Port Klang', 'Malaysia', 'seaport'],
    ['AEJEA', 'Jebel Ali (Dubai)', 'UAE', 'seaport'], ['DXB', 'Dubai Int. Airport', 'UAE', 'airport'], ['INNSA', 'Nhava Sheva (Mumbai)', 'India', 'seaport'], ['INMAA', 'Chennai', 'India', 'seaport'], ['MAA', 'Chennai Airport', 'India', 'airport'],
    ['GBFXT', 'Felixstowe', 'United Kingdom', 'seaport'], ['LHR', 'London Heathrow', 'United Kingdom', 'airport'], ['NLRTM', 'Rotterdam', 'Netherlands', 'seaport'], ['DEHAM', 'Hamburg', 'Germany', 'seaport'], ['FRA', 'Frankfurt Airport', 'Germany', 'airport'],
    ['USNYC', 'New York / New Jersey', 'USA', 'seaport'], ['USLAX', 'Los Angeles', 'USA', 'seaport'], ['JFK', 'New York JFK Airport', 'USA', 'airport'], ['AUSYD', 'Sydney (Botany)', 'Australia', 'seaport'], ['JPYOK', 'Yokohama', 'Japan', 'seaport'],
];
foreach ($ports as [$code, $name, $country, $type]) $ins('ports', [['code' => $code, 'name' => $name, 'country' => $country, 'port_type' => $type]]);

// ---- Chart of accounts ----------------------------------------------------
$accounts = [
    ['1000', 'Cash on hand', 'asset', 1], ['1010', 'Bank – LKR current account', 'asset', 1], ['1020', 'Bank – USD account', 'asset', 1], ['1100', 'Accounts receivable', 'asset', 0],
    ['1150', 'Duties & disbursements paid on behalf of customers', 'asset', 0], ['1210', 'Input tax recoverable', 'asset', 0], ['1500', 'Fixed assets (cost)', 'asset', 0], ['1510', 'Accumulated depreciation', 'asset', 0],
    ['2000', 'Accounts payable (carriers, agents & suppliers)', 'liability', 0], ['2100', 'Output tax payable', 'liability', 0], ['2300', 'Customer advances', 'liability', 0], ['2200', 'Accrued expenses', 'liability', 0],
    ['3000', "Owner's capital", 'equity', 0], ['3100', 'Retained earnings', 'equity', 0],
    ['4000', 'Freight revenue', 'revenue', 0], ['4010', 'Origin & destination handling revenue', 'revenue', 0], ['4020', 'Customs clearance revenue', 'revenue', 0], ['4030', 'Transportation revenue', 'revenue', 0],
    ['4040', 'Warehousing revenue', 'revenue', 0], ['4050', 'Documentation & other service revenue', 'revenue', 0], ['4100', 'Credit notes & revenue adjustments', 'revenue', 0], ['4900', 'Other income', 'revenue', 0], ['4910', 'Exchange gain (realised)', 'revenue', 0],
    ['5000', 'Freight costs (carriers / airlines)', 'cogs', 0], ['5010', 'Origin & destination handling costs', 'cogs', 0], ['5020', 'Customs clearance costs', 'cogs', 0], ['5030', 'Transportation costs', 'cogs', 0],
    ['5040', 'Warehousing costs', 'cogs', 0], ['5050', 'Overseas agent costs', 'cogs', 0], ['5060', 'Cargo insurance costs', 'cogs', 0], ['5090', 'Other direct job costs', 'cogs', 0],
    ['6000', 'Salaries & wages', 'expense', 0], ['6010', 'Rent', 'expense', 0], ['6020', 'Utilities', 'expense', 0], ['6030', 'Office & stationery', 'expense', 0], ['6040', 'Marketing & promotion', 'expense', 0],
    ['6050', 'Vehicle running (own fleet)', 'expense', 0], ['6060', 'Depreciation', 'expense', 0], ['6070', 'Bank charges', 'expense', 0], ['6080', 'Professional fees', 'expense', 0], ['6085', 'Travel & subsistence', 'expense', 0],
    ['6090', 'Miscellaneous expenses', 'expense', 0], ['6910', 'Exchange loss (realised)', 'expense', 0],
];
foreach ($accounts as [$code, $name, $type, $bank]) $ins('accounts', [['code' => $code, 'name' => $name, 'type' => $type, 'is_bank' => $bank]]);
foreach ([['Salaries & wages', '6000'], ['Rent', '6010'], ['Utilities', '6020'], ['Office & stationery', '6030'], ['Marketing', '6040'], ['Vehicle running', '6050'], ['Bank charges', '6070'], ['Professional fees', '6080'], ['Travel', '6085'], ['Miscellaneous', '6090']] as [$n, $c]) {
    $pdo->prepare('INSERT INTO expense_categories (name, account_id) SELECT :n, id FROM accounts WHERE code = :c')->execute([':n' => $n, ':c' => $c]);
}

// ---- Workflows (import and export are configured separately) -------------------
// [direction, mode, [ [code, title, dept, anchor, offset, customer_visible], ... ]]
$wf = [];
$importSteps = fn(string $dep, string $arr, string $handover) => [
    ['BOOKING_CONFIRMED', 'Booking confirmed', 'sales', 'booking', 0, 1], ['ORIGIN_COORD', 'Origin coordination with overseas agent', 'operations', 'booking', 2, 1],
    ['CARGO_RECEIVED_ORIGIN', 'Cargo received at origin', 'operations', 'etd', -4, 1], ['LOADED', $handover, 'operations', 'etd', -1, 1], ['DEPARTED', $dep, 'operations', 'etd', 0, 1],
    ['PRE_ARRIVAL', 'Pre-arrival documents checked', 'documentation', 'eta', -3, 0], ['ARRIVED', $arr, 'operations', 'eta', 0, 1], ['CUSTOMS_CLEARED', 'Customs clearance', 'customs', 'eta', 3, 1],
    ['CARGO_RELEASED', 'Cargo released from port / terminal', 'operations', 'eta', 4, 1], ['DELIVERED', 'Delivered to consignee', 'transport', 'eta', 6, 1],
    ['INVOICED', 'Customer invoiced', 'accounts', 'eta', 7, 0], ['JOB_CLOSED', 'Job reviewed & closed', 'operations', 'eta', 14, 0],
];
$exportSteps = fn(string $dep, string $arr) => [
    ['BOOKING_CONFIRMED', 'Booking confirmed', 'sales', 'booking', 0, 1], ['CARGO_COLLECTION', 'Cargo collected from exporter', 'transport', 'etd', -7, 1],
    ['CARGO_RECEIVED', 'Cargo received & verified at warehouse', 'warehouse', 'etd', -5, 1], ['DOCUMENTATION', 'Shipping documents prepared', 'documentation', 'etd', -4, 0],
    ['EXPORT_CUSTOMS', 'Export customs clearance', 'customs', 'etd', -2, 1], ['CARRIER_HANDOVER', 'Cargo handed over to carrier', 'operations', 'etd', -1, 1], ['DEPARTED', $dep, 'operations', 'etd', 0, 1],
    ['DEST_COORD', 'Destination agent coordination', 'operations', 'eta', -2, 0], ['ARRIVED', $arr, 'operations', 'eta', 0, 1], ['DELIVERED', 'Delivered by destination agent', 'operations', 'eta', 5, 1],
    ['INVOICED', 'Customer invoiced', 'accounts', 'etd', 3, 0], ['JOB_CLOSED', 'Costs, revenue & documents reconciled — job closed', 'operations', 'eta', 14, 0],
];
$road = fn(string $d) => [
    ['BOOKING_CONFIRMED', 'Booking confirmed', 'sales', 'booking', 0, 1], ['CARGO_COLLECTION', 'Cargo collected', 'transport', 'etd', 0, 1], ['DEPARTED', 'Trip departed', 'transport', 'etd', 0, 1],
    ['ARRIVED', 'Arrived at destination', 'transport', 'eta', 0, 1], ['DELIVERED', 'Delivered & POD received', 'transport', 'eta', 1, 1], ['INVOICED', 'Customer invoiced', 'accounts', 'eta', 2, 0], ['JOB_CLOSED', 'Job closed', 'operations', 'eta', 7, 0],
];
$wf[] = ['import', 'sea', $importSteps('Vessel departed origin', 'Vessel arrived at destination port', 'Cargo / container loaded on vessel')];
$wf[] = ['import', 'air', $importSteps('Flight departed origin', 'Flight arrived at destination', 'Cargo accepted & loaded by airline')];
$wf[] = ['import', 'all', $road('import')];
$wf[] = ['export', 'sea', $exportSteps('Vessel departed Sri Lanka', 'Vessel arrived at destination port')];
$wf[] = ['export', 'air', $exportSteps('Flight departed Sri Lanka', 'Flight arrived at destination')];
$wf[] = ['export', 'all', $road('export')];
foreach ($wf as [$dir, $mode, $steps]) foreach ($steps as $i => [$code, $title, $dept, $anchor, $off, $vis])
    $ins('workflow_steps', [['direction' => $dir, 'mode' => $mode, 'seq' => $i + 1, 'code' => $code, 'title' => $title, 'dept' => $dept, 'anchor' => $anchor, 'offset_days' => $off, 'customer_visible' => $vis]]);

// ---- Required documents -------------------------------------------------------
$req = [
    ['import', 'sea', ['commercial_invoice' => 'departure', 'packing_list' => 'departure', 'bl_copy' => 'departure', 'arrival_notice' => 'arrival', 'delivery_order' => 'clearance', 'customs_declaration' => 'clearance']],
    ['import', 'air', ['commercial_invoice' => 'departure', 'packing_list' => 'departure', 'hawb' => 'departure', 'arrival_notice' => 'arrival', 'delivery_order' => 'clearance', 'customs_declaration' => 'clearance']],
    ['export', 'sea', ['commercial_invoice' => 'departure', 'packing_list' => 'departure', 'shipping_instruction' => 'departure', 'hbl' => 'departure', 'customs_declaration' => 'departure']],
    ['export', 'air', ['commercial_invoice' => 'departure', 'packing_list' => 'departure', 'hawb' => 'departure', 'customs_declaration' => 'departure']],
    ['import', 'road', ['commercial_invoice' => 'departure', 'packing_list' => 'departure']],
    ['export', 'road', ['commercial_invoice' => 'departure', 'packing_list' => 'departure']],
];
foreach ($req as [$dir, $mode, $docs]) foreach ($docs as $dt => $by) $ins('document_requirements', [['direction' => $dir, 'mode' => $mode, 'doc_type' => $dt, 'needed_by' => $by]]);

// ---- Approval rules -------------------------------------------------------------
$ins('approval_rules', [
    ['rule_key' => 'quote_margin', 'label' => 'Quotation below minimum margin', 'description' => 'A quotation whose margin is below the threshold must be approved before it is sent.', 'enabled' => 1, 'threshold' => 10, 'threshold_unit' => '% margin', 'approver_role' => 'sales_manager'],
    ['rule_key' => 'booking_credit', 'label' => 'Booking exceeds customer credit limit', 'description' => 'Converting a quotation that pushes the customer over their credit limit needs approval.', 'enabled' => 1, 'threshold' => null, 'threshold_unit' => null, 'approver_role' => 'sales_manager'],
    ['rule_key' => 'dg_shipment', 'label' => 'Dangerous goods shipment', 'description' => 'DG cargo cannot be handed to the carrier until the declaration is approved.', 'enabled' => 1, 'threshold' => null, 'threshold_unit' => null, 'approver_role' => 'ops_manager'],
    ['rule_key' => 'supplier_variance', 'label' => 'Supplier bill above expected cost', 'description' => 'A supplier bill more than the tolerance above the job’s expected cost is held for review.', 'enabled' => 1, 'threshold' => 5, 'threshold_unit' => '% over', 'approver_role' => 'ops_manager'],
    ['rule_key' => 'job_close_loss', 'label' => 'Closing a loss-making job', 'description' => 'A job with a negative margin needs a manager’s sign-off before it can be closed.', 'enabled' => 1, 'threshold' => 0, 'threshold_unit' => '% margin', 'approver_role' => 'owner'],
]);

// ---- Settings ----------------------------------------------------------------------
$settings = [
    'company_name' => 'Caliship Logistics (Pvt) Ltd', 'company_address' => '45 Sir Baron Jayatilaka Mawatha, Colombo 01, Sri Lanka', 'company_city' => 'Colombo', 'company_phone' => '+94 11 234 5678', 'company_email' => 'ops@caliship.lk',
    'tax_name' => 'VAT', 'tax_no' => '114223344-7000', 'base_currency' => 'LKR', 'currency_symbol' => 'Rs.', 'quote_validity_days' => '14', 'min_margin_pct' => '10', 'air_volumetric_divisor' => '6000',
    'mail_enabled' => '0', 'default_terms' => 'Payment within 30 days of invoice. Rates are subject to space and equipment availability and carrier surcharges applicable at the time of shipment.',
    'quote_terms' => 'Quotation valid until the date shown. Rates exclude cargo insurance, customs duties/taxes, demurrage, detention and storage unless stated. Subject to carrier space & equipment availability.',
    'bank_details' => "Bank: Commercial Bank PLC · Branch: Colombo Fort\nA/C name: Caliship Logistics (Pvt) Ltd\nLKR A/C: 1000 2233 44 · USD A/C: 8000 5566 77\nSWIFT: CCEYLKLX",
];
foreach ($settings as $k => $v) $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (:k,:v)')->execute([':k' => $k, ':v' => $v]);

// ---- Owner login ---------------------------------------------------------------------
$pdo->prepare("INSERT INTO users (username, password_hash, full_name, email, role, branch_id) VALUES ('admin', :h, 'Arjuna Mendis', 'owner@caliship.lk', 'owner', 1)")->execute([':h' => password_hash('admin123', PASSWORD_DEFAULT)]);
echo "Reference data loaded (accounts, charge codes, ports, workflows, rules, settings).\n";
