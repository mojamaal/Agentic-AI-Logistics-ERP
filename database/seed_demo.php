<?php
/**
 * Demo data for the `caliship-ai` database: staff, partners, customers, rates, leads, quotations, shipments in every
 * lifecycle stage, consolidations, containers, customs, transport, warehouse, documents, invoices, bills, payments,
 * claims and a posted general ledger. Everything goes through the real engines so the books balance.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
$pdo = db();
$today = date('Y-m-d');
$D = fn(int $o) => date('Y-m-d', strtotime("$today " . ($o >= 0 ? '+' : '') . "$o days"));
$_SESSION['user'] = $pdo->query("SELECT * FROM users WHERE username = 'admin'")->fetch();
$GLOBALS['demo_errors'] = [];
$try = function (string $label, callable $fn) { try { return $fn(); } catch (Throwable $e) { $GLOBALS['demo_errors'][] = "$label: " . $e->getMessage(); echo "  ! $label: " . $e->getMessage() . "\n"; return null; } };
$ins = function (string $table, array $row) use ($pdo) { $c = array_keys($row); $pdo->prepare("INSERT INTO `$table` (`" . implode('`,`', $c) . '`) VALUES (' . implode(',', array_map(fn($x) => ':' . $x, $c)) . ')')->execute($row); return (int) $pdo->lastInsertId(); };
$id1 = fn(string $sql, array $p = []) => (function () use ($pdo, $sql, $p) { $s = $pdo->prepare($sql); $s->execute($p); return ($v = $s->fetchColumn()) === false ? null : (int) $v; })();
$PORT = fn(string $c) => $id1('SELECT id FROM ports WHERE code = :c', [':c' => $c]);
$PART = fn(string $c) => $id1('SELECT id FROM partners WHERE code = :c', [':c' => $c]);
$CUST = fn(string $c) => $id1('SELECT id FROM customers WHERE code = :c', [':c' => $c]);
$USR = fn(string $u) => $id1('SELECT id FROM users WHERE username = :u', [':u' => $u]);
$CC = fn(string $c) => $id1('SELECT id FROM charge_codes WHERE code = :c', [':c' => $c]);
$BR = fn(string $c) => $id1('SELECT id FROM branches WHERE code = :c', [':c' => $c]);
$pw = password_hash('demo123', PASSWORD_DEFAULT);

echo "Seeding staff, partners, customers…\n";
// ---- Staff -----------------------------------------------------------------------
foreach ([['nimal', 'Nimal Perera', 'sales_manager', 'CMB'], ['kasun', 'Kasun Fernando', 'sales', 'CMB'], ['dilani', 'Dilani Silva', 'sales', 'KDY'], ['ruwan', 'Ruwan Jayasinghe', 'ops_manager', 'CMB'], ['sanduni', 'Sanduni Wickramasinghe', 'operations', 'CMB'],
    ['chamara', 'Chamara Bandara', 'operations', 'KAT'], ['nadeesha', 'Nadeesha Gunawardena', 'documentation', 'CMB'], ['pradeep', 'Pradeep Kumara', 'customs', 'CMB'], ['mahesh', 'Mahesh Rathnayake', 'transport', 'CMB'], ['ishara', 'Ishara Dissanayake', 'warehouse', 'CMB'], ['ayesha', 'Ayesha Rahman', 'accountant', 'CMB']] as [$u, $n, $r, $b])
    $ins('users', ['username' => $u, 'password_hash' => $pw, 'full_name' => $n, 'email' => "$u@caliship.lk", 'role' => $r, 'branch_id' => $BR($b), 'phone' => '+94 77 ' . random_int(1000000, 9999999)]);

// ---- Partners ----------------------------------------------------------------------
$partners = [
    ['MAEU', 'Maersk Line (Lanka)', 'shipping_line', 'Sri Lanka', 'Colombo', 'Shipping line', 30, 'USD', 5], ['MSCU', 'MSC Mediterranean Shipping', 'shipping_line', 'Sri Lanka', 'Colombo', 'Shipping line', 30, 'USD', 4], ['CMDU', 'CMA CGM Lanka', 'shipping_line', 'Sri Lanka', 'Colombo', 'Shipping line', 30, 'USD', 3],
    ['ONEY', 'Ocean Network Express', 'shipping_line', 'Singapore', 'Singapore', 'Shipping line', 30, 'USD', 4], ['EK', 'Emirates SkyCargo', 'airline', 'UAE', 'Dubai', 'Air cargo', 14, 'USD', 5], ['UL', 'SriLankan Cargo', 'airline', 'Sri Lanka', 'Katunayake', 'Air cargo', 14, 'USD', 4], ['QR', 'Qatar Airways Cargo', 'airline', 'Qatar', 'Doha', 'Air cargo', 14, 'USD', 4],
    ['GZA', 'Pearl River Logistics (Guangzhou)', 'agent', 'China', 'Guangzhou', 'Cargo collection, consolidation, export customs, CFS', 30, 'USD', 4], ['SHA', 'Huangpu Global Freight (Shanghai)', 'agent', 'China', 'Shanghai', 'FCL / LCL, warehousing', 30, 'USD', 5], ['DXA', 'Gulf Gateway FZE (Dubai)', 'agent', 'UAE', 'Dubai', 'Air & sea consolidation', 30, 'USD', 4],
    ['LON', 'Thames Cargo Partners (London)', 'agent', 'United Kingdom', 'London', 'Destination handling, UK delivery', 30, 'GBP', 5], ['SGA', 'Straits Freight Services (Singapore)', 'agent', 'Singapore', 'Singapore', 'Transhipment, consolidation', 30, 'USD', 3],
    ['LHT', 'Lanka Haulage & Transport', 'trucking', 'Sri Lanka', 'Colombo', 'Container haulage, trucking', 30, 'LKR', 4], ['CTS', 'Ceylon Trucking Services', 'trucking', 'Sri Lanka', 'Gampaha', 'Trucking, tail-lift', 21, 'LKR', 3], ['CCH', 'Ceylon Clearing House (Pvt) Ltd', 'customs_broker', 'Sri Lanka', 'Colombo', 'Customs clearance, permits', 14, 'LKR', 5],
    ['SAGT', 'South Asia Gateway Terminal', 'terminal', 'Sri Lanka', 'Colombo', 'Port & terminal charges', 14, 'LKR', 3], ['CMI', 'Ceylon Marine Insurance', 'insurer', 'Sri Lanka', 'Colombo', 'Marine cargo insurance', 30, 'LKR', 4],
];
foreach ($partners as [$c, $n, $t, $co, $ci, $sv, $terms, $cur, $rt]) $ins('partners', ['code' => $c, 'name' => $n, 'partner_type' => $t, 'country' => $co, 'city' => $ci, 'services' => $sv, 'payment_terms_days' => $terms, 'currency' => $cur, 'rating' => $rt, 'contact_person' => 'Accounts Desk', 'email' => strtolower($c) . '@example.com', 'phone' => '+94 11 ' . random_int(2000000, 2999999), 'bank_details' => "Bank: Example Bank\nA/C: " . random_int(100000000, 999999999) . "\nSWIFT: EXMPLKLX"]);

// ---- Customers ---------------------------------------------------------------------
$customers = [
    ['C0001', 'ABC Furniture (Pvt) Ltd', 'importer', 'Mr. Anil Gunasekara', 'Colombo', 'USD', 30, 2500000, 'kasun', 'CMB'], ['C0002', 'Colombo Electronics Importers', 'importer', 'Ms. Priya Nadarajah', 'Colombo', 'USD', 30, 4000000, 'kasun', 'CMB'], ['C0003', 'Lanka Apparel Exports (Pvt) Ltd', 'exporter', 'Mr. Tharindu Peiris', 'Katunayake', 'USD', 45, 6000000, 'nimal', 'KAT'],
    ['C0004', 'Silk Route Traders', 'trading_company', 'Mr. Rizwan Hussain', 'Colombo', 'USD', 30, 1500000, 'kasun', 'CMB'], ['C0005', 'Island Tea Exporters', 'exporter', 'Ms. Malsha Ranasinghe', 'Colombo', 'USD', 30, 3000000, 'nimal', 'CMB'], ['C0006', 'Ceylon Gems & Jewellery', 'exporter', 'Mr. Suresh Menon', 'Ratnapura', 'USD', 0, 0, 'dilani', 'KDY'],
    ['C0007', 'Pearl Garments Ltd', 'manufacturer', 'Ms. Sachini Alwis', 'Biyagama', 'USD', 45, 5000000, 'nimal', 'KAT'], ['C0008', 'TechZone Importers', 'importer', 'Mr. Dinesh Karunaratne', 'Colombo', 'USD', 30, 2000000, 'kasun', 'CMB'], ['C0009', 'Green Leaf Spices', 'exporter', 'Mr. Janaka Weerasekara', 'Matale', 'USD', 30, 1200000, 'dilani', 'KDY'],
    ['C0010', 'Kandy Crafts & Gifts', 'retailer', 'Ms. Nilmini Herath', 'Kandy', 'USD', 0, 0, 'dilani', 'KDY'], ['C0011', 'Royal Hardware Supplies', 'importer', 'Mr. Faizal Marikar', 'Colombo', 'USD', 30, 1800000, 'kasun', 'CMB'], ['C0012', 'Sunrise Foods (Pvt) Ltd', 'importer', 'Ms. Kavindi Ekanayake', 'Negombo', 'USD', 30, 2200000, 'kasun', 'CMB'],
    ['C0013', 'MedLife Pharma Distributors', 'importer', 'Dr. Amal Seneviratne', 'Colombo', 'USD', 30, 3500000, 'nimal', 'CMB'], ['C0014', 'Blue Ocean Fisheries', 'exporter', 'Mr. Roshan Fonseka', 'Negombo', 'USD', 14, 900000, 'dilani', 'CMB'],
];
foreach ($customers as [$c, $n, $t, $cp, $city, $cur, $terms, $lim, $owner, $br]) {
    $cid = $ins('customers', ['code' => $c, 'name' => $n, 'customer_type' => $t, 'contact_person' => $cp, 'email' => 'info@' . preg_replace('/[^a-z]/', '', strtolower(explode(' ', $n)[0])) . '.lk', 'phone' => '+94 11 ' . random_int(2000000, 2999999), 'address' => 'No. ' . random_int(5, 220) . ', Main Street, ' . $city, 'city' => $city, 'country' => 'Sri Lanka',
        'reg_no' => 'PV' . random_int(10000, 99999), 'tax_no' => random_int(100000000, 199999999) . '-7000', 'currency' => $cur, 'payment_terms_days' => $terms, 'credit_limit' => $lim, 'owner_id' => $USR($owner), 'branch_id' => $BR($br), 'created_by' => 1]);
    $ins('customer_contacts', ['customer_id' => $cid, 'name' => $cp, 'role' => 'Logistics / Purchasing', 'email' => 'logistics@example.lk', 'phone' => '+94 77 ' . random_int(1000000, 9999999), 'is_primary' => 1]);
}
// portal logins
foreach ([['abcfurniture', 'Anil Gunasekara', 'C0001'], ['lankaapparel', 'Tharindu Peiris', 'C0003']] as [$u, $n, $c]) $ins('users', ['username' => $u, 'password_hash' => $pw, 'full_name' => $n, 'email' => "$u@example.lk", 'role' => 'customer', 'customer_id' => $CUST($c), 'branch_id' => null]);

echo "Seeding rates & agreements…\n";
$CMB = $PORT('LKCMB'); $CMBA = $PORT('CMB');
// [carrier, mode, origin, dest, equipment, basis, buy, sell, min, transit, service, surcharges[[code, side, basis, buy, sell]], breaks[[min,buy,sell]], validity from, to]
$rates = [
    ['MAEU', 'sea', 'CNCAN', 'LKCMB', '40HC', 'container', 1350, 1650, 0, 18, 'Direct via Singapore', [['THC-O', 'origin', 'container', 120, 150], ['DOC-O', 'origin', 'shipment', 40, 60], ['ISPS', 'origin', 'container', 15, 20]], []],
    ['MSCU', 'sea', 'CNCAN', 'LKCMB', '40HC', 'container', 1200, 1500, 0, 20, 'Via Port Klang', [['THC-O', 'origin', 'container', 120, 150], ['DOC-O', 'origin', 'shipment', 40, 60]], []],
    ['CMDU', 'sea', 'CNCAN', 'LKCMB', '40HC', 'container', 1150, 1480, 0, 22, 'Via Singapore', [['THC-O', 'origin', 'container', 110, 150], ['DOC-O', 'origin', 'shipment', 35, 60]], []],
    ['MAEU', 'sea', 'CNCAN', 'LKCMB', '20GP', 'container', 780, 980, 0, 18, 'Direct via Singapore', [['THC-O', 'origin', 'container', 90, 120], ['DOC-O', 'origin', 'shipment', 40, 60]], []],
    ['MAEU', 'sea', 'CNSHA', 'LKCMB', '40HC', 'container', 1200, 1500, 0, 20, 'Direct', [['THC-O', 'origin', 'container', 120, 150], ['DOC-O', 'origin', 'shipment', 40, 60]], []],
    ['MSCU', 'sea', 'CNSHA', 'LKCMB', '40GP', 'container', 1150, 1450, 0, 21, 'Via Singapore', [['THC-O', 'origin', 'container', 110, 140]], []],
    ['ONEY', 'sea', 'CNSHA', 'LKCMB', '20GP', 'container', 720, 920, 0, 21, 'Via Singapore', [], []],
    ['MSCU', 'sea', 'CNCAN', 'LKCMB', 'LCL', 'cbm', 48, 65, 60, 22, 'Consolidated weekly', [['CFS', 'destination', 'cbm', 6, 9], ['DOC-O', 'origin', 'shipment', 25, 40]], []],
    ['CMDU', 'sea', 'CNSHA', 'LKCMB', 'LCL', 'cbm', 52, 70, 60, 23, 'Consolidated weekly', [['CFS', 'destination', 'cbm', 6, 9]], []],
    ['MAEU', 'sea', 'SGSIN', 'LKCMB', '40HC', 'container', 700, 950, 0, 7, 'Feeder', [['THC-O', 'origin', 'container', 100, 130]], []],
    ['MAEU', 'sea', 'AEJEA', 'LKCMB', '40HC', 'container', 950, 1250, 0, 12, 'Direct', [], []],
    ['MSCU', 'sea', 'INNSA', 'LKCMB', '20GP', 'container', 420, 600, 0, 8, 'Direct', [], []],
    ['MAEU', 'sea', 'LKCMB', 'GBFXT', '40HC', 'container', 1650, 2050, 0, 28, 'Via Salalah', [['THC-O', 'origin', 'container', 115, 150], ['DOC-O', 'origin', 'shipment', 26, 40]], []],
    ['CMDU', 'sea', 'LKCMB', 'GBFXT', '20GP', 'container', 1050, 1350, 0, 29, 'Via Singapore', [], []],
    ['ONEY', 'sea', 'LKCMB', 'USNYC', '40HC', 'container', 2950, 3600, 0, 36, 'Via Singapore', [], []],
    ['MSCU', 'sea', 'LKCMB', 'NLRTM', '40HC', 'container', 1800, 2250, 0, 27, 'Direct', [], []],
    ['MAEU', 'sea', 'LKCMB', 'AEJEA', '40HC', 'container', 650, 900, 0, 10, 'Direct', [], []],
    ['EK', 'air', 'CAN', 'CMB', 'AIR', 'kg', 3.00, 4.00, 120, 4, 'Via Dubai', [['FSC', 'freight', 'kg', 0.45, 0.60], ['SSC', 'freight', 'kg', 0.12, 0.18], ['AWB-FEE', 'origin', 'shipment', 25, 40]], [[45, 2.70, 3.60], [100, 2.50, 3.40], [300, 2.30, 3.15]]],
    ['QR', 'air', 'CAN', 'CMB', 'AIR', 'kg', 3.20, 4.30, 120, 3, 'Via Doha', [['FSC', 'freight', 'kg', 0.40, 0.55], ['AWB-FEE', 'origin', 'shipment', 25, 40]], [[100, 2.80, 3.70]]],
    ['UL', 'air', 'HKG', 'CMB', 'AIR', 'kg', 2.60, 3.50, 100, 2, 'Direct', [['FSC', 'freight', 'kg', 0.35, 0.50], ['AWB-FEE', 'origin', 'shipment', 20, 35]], [[100, 2.40, 3.25]]],
    ['EK', 'air', 'DXB', 'CMB', 'AIR', 'kg', 1.60, 2.20, 80, 1, 'Direct', [['FSC', 'freight', 'kg', 0.25, 0.35]], []],
    ['UL', 'air', 'CMB', 'LHR', 'AIR', 'kg', 2.80, 3.80, 150, 2, 'Direct freighter', [['FSC', 'freight', 'kg', 0.40, 0.55], ['SSC', 'freight', 'kg', 0.15, 0.20], ['AWB-FEE', 'origin', 'shipment', 20, 35]], [[100, 2.55, 3.50], [300, 2.30, 3.20]]],
    ['EK', 'air', 'CMB', 'LHR', 'AIR', 'kg', 3.10, 4.10, 150, 2, 'Via Dubai', [['FSC', 'freight', 'kg', 0.40, 0.55]], [[100, 2.85, 3.80], [300, 2.60, 3.50]]],
    ['QR', 'air', 'CMB', 'FRA', 'AIR', 'kg', 3.30, 4.40, 150, 3, 'Via Doha', [['FSC', 'freight', 'kg', 0.40, 0.55]], [[100, 3.00, 4.00]]],
    ['UL', 'air', 'CMB', 'JFK', 'AIR', 'kg', 4.20, 5.40, 200, 3, 'Via Dubai', [['FSC', 'freight', 'kg', 0.50, 0.70]], []],
    ['LHT', 'road', 'LKCMB', 'LKKDY', 'FTL', 'shipment', 45000, 62000, 0, 1, 'Colombo → Kandy 20ft', [], []],
];
foreach ($rates as $r) {
    [$car, $mode, $o, $d, $eq, $basis, $buy, $sell, $min, $tr, $svc, $sur, $brk] = $r;
    $cur = $car === 'LHT' ? 'LKR' : 'USD';
    $rid = $ins('rates', ['partner_id' => $PART($car), 'mode' => $mode, 'service' => $svc, 'origin_port_id' => $PORT($o), 'dest_port_id' => $PORT($d), 'equipment' => $eq, 'basis' => $basis, 'currency' => $cur, 'buy_rate' => $buy, 'sell_rate' => $sell, 'min_charge' => $min, 'transit_days' => $tr, 'valid_from' => $D(-45), 'valid_to' => $D($car === 'CMDU' && $eq === '40HC' ? 9 : 60), 'created_by' => 1]);
    foreach ($sur as $s) $ins('rate_surcharges', ['rate_id' => $rid, 'charge_code_id' => $CC($s[0]), 'basis' => $s[2], 'buy_amount' => $s[3], 'sell_amount' => $s[4], 'side' => $s[1]]);
    foreach ($brk as $b) $ins('rate_breaks', ['rate_id' => $rid, 'min_qty' => $b[0], 'buy_rate' => $b[1], 'sell_rate' => $b[2]]);
}
// one expired rate to show validity handling
$ins('rates', ['partner_id' => $PART('MSCU'), 'mode' => 'sea', 'service' => 'Old contract', 'origin_port_id' => $PORT('CNCAN'), 'dest_port_id' => $PORT('LKCMB'), 'equipment' => '40HC', 'basis' => 'container', 'currency' => 'USD', 'buy_rate' => 1900, 'sell_rate' => 2200, 'valid_from' => $D(-200), 'valid_to' => $D(-60)]);
foreach ([['C0001', 'sea', 'CNCAN', 'LKCMB', '40HC', 1580], ['C0002', 'air', 'CAN', 'CMB', 'AIR', 3.75], ['C0003', 'air', 'CMB', 'LHR', 'AIR', 3.35]] as [$c, $m, $o, $d, $e, $rate])
    $ins('customer_agreements', ['customer_id' => $CUST($c), 'mode' => $m, 'origin_port_id' => $PORT($o), 'dest_port_id' => $PORT($d), 'equipment' => $e, 'sell_rate' => $rate, 'currency' => 'USD', 'valid_from' => $D(-120), 'valid_to' => $D(240), 'notes' => 'Annual volume agreement', 'created_by' => 1]);

echo "Seeding fleet & warehouses…\n";
$vehicles = [['WP LA-4521', 'Prime mover + trailer', 'Tata Prima 4028', 28000, 70, 'own', 'available', 184200, 90, 120], ['WP LB-7788', 'Container carrier', 'Ashok Leyland 3718', 25000, 60, 'own', 'available', 156800, 200, 25], ['WP CAB-3321', 'Lorry', 'Isuzu FTR', 8000, 35, 'own', 'available', 98450, 150, 200],
    ['WP KC-1120', 'Lorry', 'Mitsubishi Canter', 4500, 22, 'own', 'available', 71200, 12, 50], ['WP PH-5599', 'Cab / van', 'Toyota Hiace', 1200, 9, 'own', 'available', 64300, 300, 18], ['WP LC-9034', 'Prime mover + trailer', 'Tata Prima 4028', 28000, 70, 'own', 'maintenance', 201500, 60, 80], ['SP BDF-2210', 'Container carrier', 'Hired — Lanka Haulage', 25000, 60, 'third_party', 'available', 0, 400, 400], ['WP NB-6671', 'Lorry', 'Isuzu NPR', 5000, 28, 'own', 'available', 52800, 280, 150]];
foreach ($vehicles as [$reg, $type, $mk, $kg, $cbm, $own, $st, $odo, $ins_, $lic]) $ins('vehicles', ['reg_no' => $reg, 'vehicle_type' => $type, 'make_model' => $mk, 'capacity_kg' => $kg, 'capacity_cbm' => $cbm, 'ownership' => $own, 'partner_id' => $own === 'third_party' ? $PART('LHT') : null, 'branch_id' => $BR('CMB'), 'status' => $st, 'odometer' => $odo, 'insurance_no' => 'POL-' . random_int(100000, 999999), 'insurance_expiry' => $D($ins_), 'licence_expiry' => $D($lic), 'emission_expiry' => $D(180)]);
foreach ([['Sunil Kumara', 'B1234567', 'CE', 400], ['Lalith Perera', 'B2234568', 'CE', 15], ['Anura Silva', 'B3234569', 'C1', 600], ['Mohamed Rizwan', 'B4234570', 'CE', 250], ['Priyantha Jayawardena', 'B5234571', 'C1', 90], ['Nuwan Pathirana', 'B6234572', 'B', 700], ['Kamal Dias', 'B7234573', 'CE', 320]] as [$n, $l, $cls, $exp])
    $ins('drivers', ['name' => $n, 'phone' => '+94 71 ' . random_int(1000000, 9999999), 'nic' => random_int(700000000, 999999999) . 'V', 'licence_no' => $l, 'licence_class' => $cls, 'licence_expiry' => $D($exp), 'employment' => 'employee', 'status' => 'active']);
foreach ([['WP LC-9034', -3, 'Gearbox overhaul', 185000, 'Lanka Auto Works', 'scheduled', null], ['WP LA-4521', -40, 'Full service + brake pads', 78500, 'Tata Service Centre', 'completed', 25], ['WP CAB-3321', -70, 'Oil & filters', 24500, 'Isuzu Colombo', 'completed', 18]] as [$reg, $off, $type, $cost, $ws, $stt, $next])
    $ins('vehicle_maintenance', ['vehicle_id' => $id1('SELECT id FROM vehicles WHERE reg_no = :r', [':r' => $reg]), 'service_date' => $D($off), 'service_type' => $type, 'cost' => $cost, 'workshop' => $ws, 'next_due_date' => $next ? $D($next) : null, 'odometer' => 180000, 'status' => $stt]);
$w1 = $ins('warehouses', ['code' => 'CMB-WH1', 'name' => 'Colombo Main Warehouse (Orugodawatta)', 'wh_type' => 'warehouse', 'branch_id' => $BR('CMB'), 'capacity_cbm' => 1800, 'address' => 'Orugodawatta, Colombo 14']);
$w2 = $ins('warehouses', ['code' => 'CMB-CFS', 'name' => 'Colombo CFS (Port)', 'wh_type' => 'cfs', 'branch_id' => $BR('CMB'), 'capacity_cbm' => 900, 'address' => 'Port Access Road, Colombo 15']);
$w3 = $ins('warehouses', ['code' => 'KAT-AIR', 'name' => 'Katunayake Air Cargo Shed', 'wh_type' => 'warehouse', 'branch_id' => $BR('KAT'), 'capacity_cbm' => 600, 'address' => 'Air Cargo Village, Katunayake']);
foreach ([[$w1, ['A-01', 'A-02', 'A-03', 'B-01', 'B-02']], [$w2, ['CFS-1', 'CFS-2', 'CFS-3']], [$w3, ['AIR-1', 'AIR-2']]] as [$w, $locs]) foreach ($locs as $l) $ins('warehouse_locations', ['warehouse_id' => $w, 'code' => $l, 'zone' => substr($l, 0, 1), 'capacity_cbm' => 60]);

require __DIR__ . '/seed_demo_ops.php';
