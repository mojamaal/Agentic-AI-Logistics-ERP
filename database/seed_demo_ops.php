<?php
/** Part 2 of the demo seed: CRM pipeline, quotations, shipments through every stage, finance. (included by seed_demo.php) */

echo "Seeding opening balances & leads…\n";
$try('capital', function () use ($D) { fund_transfer('capital_bank', $D(-300), 15000000, 'Opening capital'); fund_transfer('capital_cash', $D(-300), 250000, 'Petty cash float'); fund_transfer('usd_purchase', $D(-290), 6000000, 'Fund USD account'); });

// ---- Leads ----------------------------------------------------------------------------
$leadDefs = [
    ['C0002', 'Colombo Electronics Importers', 'import', 'air', 'CAN', 'CMB', 'Smartphone accessories — 500 kg', 500, 3.2, 1950000, 'quoted', -9, 'kasun', 2],
    ['C0004', 'Silk Route Traders', 'import', 'sea', 'CNSHA', 'LKCMB', 'Textile fabric rolls — 1 x 40HC', 14000, 62, 2600000, 'qualified', -5, 'kasun', 1],
    [null, 'Lanka Craft Exports (new prospect)', 'export', 'sea', 'LKCMB', 'GBFXT', 'Handicrafts — LCL 8 CBM', 1800, 8, 950000, 'new', -2, 'dilani', 0],
    ['C0008', 'TechZone Importers', 'import', 'air', 'HKG', 'CMB', 'Laptops & tablets — 220 kg', 220, 1.4, 1100000, 'follow_up', -14, 'kasun', -1],
    ['C0005', 'Island Tea Exporters', 'export', 'sea', 'LKCMB', 'AEJEA', 'Tea chests — 2 x 40HC', 36000, 110, 1800000, 'won', -30, 'nimal', 0],
    ['C0011', 'Royal Hardware Supplies', 'import', 'sea', 'INNSA', 'LKCMB', 'Steel fasteners — 20GP', 18000, 28, 700000, 'lost', -40, 'kasun', 0],
    [null, 'Hela Organic Foods (new prospect)', 'export', 'air', 'CMB', 'FRA', 'Dried fruit — 600 kg', 600, 4, 1250000, 'qualified', -4, 'nimal', 3],
    ['C0012', 'Sunrise Foods (Pvt) Ltd', 'import', 'sea', 'SGSIN', 'LKCMB', 'Packaged foods — 1 x 40HC', 16000, 55, 1450000, 'quoted', -7, 'kasun', 1],
    ['C0009', 'Green Leaf Spices', 'export', 'air', 'CMB', 'LHR', 'Spices — 350 kg', 350, 2.6, 980000, 'follow_up', -10, 'dilani', -2],
    [null, 'Mahaweli Timber (new prospect)', 'export', 'sea', 'LKCMB', 'AEJEA', 'Timber — 1 x 20GP', 17000, 24, 520000, 'lost', -25, 'dilani', 0],
    ['C0013', 'MedLife Pharma Distributors', 'import', 'air', 'DXB', 'CMB', 'Pharmaceuticals (temp. controlled) — 180 kg', 180, 1.1, 890000, 'new', -1, 'nimal', 2],
    ['C0001', 'ABC Furniture (Pvt) Ltd', 'import', 'sea', 'CNCAN', 'LKCMB', 'Furniture — 10 CBM LCL', 2200, 10, 480000, 'won', -20, 'kasun', 0],
];
foreach ($leadDefs as $i => [$c, $name, $dir, $mode, $o, $d, $cargo, $kg, $cbm, $val, $stage, $created, $owner, $fu]) {
    $no = next_no('lead', 'LD');
    $lid = $ins('leads', ['lead_no' => $no, 'customer_id' => $c ? $CUST($c) : null, 'company_name' => $name, 'contact_person' => 'Procurement', 'email' => 'inquiry@example.lk', 'phone' => '+94 77 ' . random_int(1000000, 9999999), 'source' => ['Website', 'Referral', 'Phone', 'E-mail', 'Existing customer'][$i % 5], 'direction' => $dir, 'mode' => $mode, 'shipment_type' => $mode === 'air' ? 'AIR' : 'FCL', 'origin_port_id' => $PORT($o), 'dest_port_id' => $PORT($d), 'cargo_desc' => $cargo, 'est_weight_kg' => $kg, 'est_cbm' => $cbm, 'est_value' => $val, 'expected_close' => $D($created + 20), 'stage' => $stage, 'lost_reason' => $stage === 'lost' ? ($i % 2 ? 'Price too high' : 'Chose another forwarder') : null, 'owner_id' => $USR($owner), 'branch_id' => $BR('CMB'), 'created_at' => $D($created) . ' 10:15:00', 'updated_at' => $D($created + 2) . ' 11:00:00']);
    $ins('lead_activities', ['lead_id' => $lid, 'activity_type' => 'stage', 'note' => 'Lead created', 'user_id' => $USR($owner), 'created_at' => $D($created) . ' 10:15:00']);
    if ($stage !== 'new') $ins('lead_activities', ['lead_id' => $lid, 'activity_type' => 'call', 'note' => 'Called the customer, confirmed cargo details and shipment timeline.', 'user_id' => $USR($owner), 'created_at' => $D($created + 1) . ' 15:00:00']);
    if (in_array($stage, ['new', 'qualified', 'quoted', 'follow_up'])) task_create('Follow up with ' . $name, 'Inquiry ' . $no, $D($fu), $USR($owner), null, 'lead', $lid, '/crm/lead_view.php?id=' . $lid, 'normal', 'lead:' . $lid . ':first');
}

// ---- Quotations (some sent / pending / rejected; accepted ones become bookings below) -------------
echo "Seeding quotations…\n";
$mkq = function (string $cust, string $dir, string $mode, string $type, string $o, string $d, string $car, string $cargo, array $cg, array $lines, string $status, int $created, string $owner, array $x = []) use ($PORT, $PART, $CUST, $USR, $CC, $D, $pdo, $try) {
    return $try("quote $cust $cargo", function () use ($cust, $dir, $mode, $type, $o, $d, $car, $cargo, $cg, $lines, $status, $created, $owner, $x, $PORT, $PART, $CUST, $USR, $CC, $D, $pdo) {
        $L = array_map(fn($l) => ['section' => $l[0], 'charge_code_id' => $CC($l[1]), 'description' => $l[2], 'basis' => $l[3], 'qty' => $l[4], 'buy_unit' => $l[5], 'sell_unit' => $l[6]], $lines);
        $id = quote_save(['customer_id' => $CUST($cust), 'direction' => $dir, 'mode' => $mode, 'shipment_type' => $type, 'incoterm' => $x['incoterm'] ?? 'FOB', 'origin_port_id' => $PORT($o), 'dest_port_id' => $PORT($d), 'carrier_id' => $PART($car), 'cargo_desc' => $cargo, 'packages' => $cg[0], 'gross_kg' => $cg[1], 'volume_cbm' => $cg[2],
            'equipment_desc' => $x['equip'] ?? null, 'transit_days' => $x['transit'] ?? null, 'currency' => 'USD', 'validity_date' => $D($created + 14), 'payment_terms' => 'Net 30 days', 'mode' => $mode, 'owner_id' => $USR($owner), 'branch_id' => 1, 'created_at' => $D($created) . ' 11:30:00', 'lead_id' => $x['lead'] ?? null], $L);
        if (in_array($status, ['sent', 'accepted', 'rejected', 'expired'])) $pdo->prepare('UPDATE quotations SET status = :s, sent_at = :t, decided_at = IF(:s2 IN (\'accepted\',\'rejected\'), :t2, NULL), rejection_reason = :r WHERE id = :i')->execute([':s' => $status, ':t' => $D($created + 1) . ' 09:00:00', ':s2' => $status, ':t2' => $D($created + 4) . ' 09:00:00', ':r' => $status === 'rejected' ? 'Price too high' : null, ':i' => $id]);
        elseif ($status === 'pending_approval') { $pdo->prepare("UPDATE quotations SET status = 'pending_approval' WHERE id = :i")->execute([':i' => $id]); $q = $pdo->query('SELECT * FROM quotations WHERE id = ' . $id)->fetch(); approval_request('quote_margin', 'quotation', $id, 'Low-margin quotation ' . $q['quote_no'], 'Margin ' . number_format($q['margin_pct'], 1) . '% vs target 10%', '/sales/quote_view.php?id=' . $id); }
        return $id;
    });
};
$q1 = $mkq('C0002', 'import', 'air', 'AIR', 'CAN', 'CMB', 'EK', 'Smartphone accessories', [40, 500, 3.2], [['freight', 'FRT-AIR', 'Air freight CAN → CMB (EK)', 'kg', 535, 2.5, 3.75], ['freight', 'FSC', 'Fuel surcharge', 'kg', 535, 0.45, 0.6], ['origin', 'AWB-FEE', 'AWB fee', 'shipment', 1, 25, 40], ['destination', 'CUS-FEE', 'Customs clearance service', 'shipment', 1, 55, 95], ['transport', 'TRK-D', 'Delivery to Colombo', 'shipment', 1, 140, 210]], 'sent', -9, 'kasun', ['transit' => 4, 'lead' => 1]);
$q2 = $mkq('C0004', 'import', 'sea', 'FCL', 'CNSHA', 'LKCMB', 'MAEU', 'Textile fabric rolls', [260, 14000, 62], [['freight', 'FRT-OCN', 'Ocean freight Shanghai → Colombo (40HC)', 'container', 1, 1200, 1500], ['origin', 'THC-O', 'Origin THC', 'container', 1, 120, 150], ['origin', 'DOC-O', 'Documentation', 'shipment', 1, 40, 60], ['destination', 'THC-D', 'Destination THC', 'container', 1, 125, 160], ['customs', 'CUS-FEE', 'Customs clearance', 'shipment', 1, 70, 120]], 'sent', -5, 'kasun', ['equip' => '1 x 40HC', 'transit' => 20]);
$q3 = $mkq('C0008', 'import', 'air', 'AIR', 'HKG', 'CMB', 'UL', 'Laptops & tablets', [22, 220, 1.4], [['freight', 'FRT-AIR', 'Air freight HKG → CMB', 'kg', 233, 2.6, 2.75], ['freight', 'FSC', 'Fuel surcharge', 'kg', 233, 0.35, 0.4], ['origin', 'AWB-FEE', 'AWB fee', 'shipment', 1, 20, 22]], 'pending_approval', -3, 'kasun', ['transit' => 2]);
$q4 = $mkq('C0012', 'import', 'sea', 'FCL', 'SGSIN', 'LKCMB', 'MAEU', 'Packaged foods', [900, 16000, 55], [['freight', 'FRT-OCN', 'Ocean freight Singapore → Colombo (40HC)', 'container', 1, 700, 950], ['origin', 'THC-O', 'Origin THC', 'container', 1, 100, 130], ['destination', 'THC-D', 'Destination THC', 'container', 1, 125, 160]], 'sent', -7, 'kasun', ['equip' => '1 x 40HC', 'transit' => 7]);
$q5 = $mkq('C0009', 'export', 'air', 'AIR', 'CMB', 'LHR', 'UL', 'Cinnamon & spices', [30, 350, 2.6], [['freight', 'FRT-AIR', 'Air freight CMB → LHR', 'kg', 350, 2.8, 3.8], ['freight', 'FSC', 'Fuel surcharge', 'kg', 350, 0.4, 0.55], ['origin', 'TRK-O', 'Collection from Matale', 'shipment', 1, 90, 140]], 'sent', -10, 'dilani', ['incoterm' => 'EXW', 'transit' => 2]);
$q6 = $mkq('C0011', 'import', 'sea', 'FCL', 'INNSA', 'LKCMB', 'MSCU', 'Steel fasteners', [600, 18000, 28], [['freight', 'FRT-OCN', 'Ocean freight Nhava Sheva → Colombo (20GP)', 'container', 1, 420, 600]], 'rejected', -40, 'kasun', ['equip' => '1 x 20GP']);
$q7 = $mkq('C0007', 'export', 'sea', 'FCL', 'LKCMB', 'GBFXT', 'MAEU', 'Garments (cartons)', [1800, 9000, 60], [['freight', 'FRT-OCN', 'Ocean freight Colombo → Felixstowe (40HC)', 'container', 1, 1650, 2050], ['origin', 'THC-O', 'Origin THC', 'container', 1, 115, 150]], 'expired', -30, 'nimal', ['equip' => '1 x 40HC', 'incoterm' => 'FOB']);
$q8 = $mkq('C0003', 'export', 'air', 'AIR', 'CMB', 'LHR', 'UL', 'Ladies apparel', [120, 300, 2.2], [['freight', 'FRT-AIR', 'Air freight CMB → LHR (agreed rate)', 'kg', 300, 2.55, 3.35], ['freight', 'FSC', 'Fuel surcharge', 'kg', 300, 0.4, 0.55], ['origin', 'AWB-FEE', 'AWB fee', 'shipment', 1, 20, 35], ['origin', 'TRK-O', 'Collection from Katunayake factory', 'shipment', 1, 60, 95]], 'draft', -1, 'nimal', ['incoterm' => 'FCA', 'transit' => 2]);

echo "Seeding shipments through every lifecycle stage…\n";
$notes = [];
$ccyLines = function (array $ls) { return $ls; };
/**
 * Create a job and move it through the workflow. $o keys: cust, dir, mode, type, from, to, car, agent, cargo, pk, kg, cbm, created, etd, eta, owner, branch, stage,
 *  sell[[code,desc,qty,unit,ccy]], buy[[code,desc,qty,unit,ccy,partner]], inco, dg, value, hs, cont[no,type,seal], docs, customs, variance{code=>mult}, pay (full|partial|none), consol, qref
 */
$parties = [
    'CNCAN' => ['Foshan Homeware Manufacturing Co. Ltd', 'Nansha District, Guangzhou, China'], 'CNSHA' => ['Shanghai Precision Industrial Co. Ltd', 'Pudong, Shanghai, China'], 'CAN' => ['Shenzhen BrightTech Electronics Ltd', 'Bao’an District, Shenzhen, China'],
    'HKG' => ['Harbour Digital Supplies Ltd', 'Kwai Chung, Hong Kong'], 'DXB' => ['Falcon Power Systems FZE', 'Dubai Airport Free Zone, UAE'], 'AEJEA' => ['Desert Harvest Trading LLC', 'Jebel Ali Free Zone, Dubai, UAE'], 'SGSIN' => ['Merlion Foods Pte Ltd', 'Jurong, Singapore'],
    'GBFXT' => ['Northgate Fashion Retail Ltd', 'Felixstowe Road, Ipswich, United Kingdom'], 'LHR' => ['Kensington Apparel Imports Ltd', 'Hounslow, London, United Kingdom'],
];
$job = function (array $o) use ($pdo, $try, $D, $PORT, $PART, $CUST, $USR, $CC, $BR, $today, $parties) {
    return $try('job ' . ($o['cargo'] ?? ''), function () use ($o, $pdo, $D, $PORT, $PART, $CUST, $USR, $CC, $BR, $today, $parties) {
        $mode = $o['mode']; $type = $o['type'];
        $sid = shipment_create(['customer_id' => $CUST($o['cust']), 'direction' => $o['dir'], 'mode' => $mode, 'shipment_type' => $type, 'incoterm' => $o['inco'] ?? ($o['dir'] === 'import' ? 'FOB' : 'EXW'), 'origin_port_id' => $PORT($o['from']), 'dest_port_id' => $PORT($o['to']),
            'carrier_id' => isset($o['car']) ? $PART($o['car']) : null, 'agent_id' => isset($o['agent']) ? $PART($o['agent']) : null, 'cargo_desc' => $o['cargo'], 'packages' => $o['pk'], 'gross_kg' => $o['kg'], 'volume_cbm' => $o['cbm'], 'hs_code' => $o['hs'] ?? null,
            'vessel' => $mode === 'sea' ? ($o['vessel'] ?? ['MAEU' => 'MAERSK GENOA', 'MSCU' => 'MSC TINA', 'CMDU' => 'CMA CGM LYRA', 'ONEY' => 'ONE HARBOUR'][$o['car'] ?? ''] ?? null) : null, 'voyage' => $mode === 'sea' ? '24' . random_int(10, 99) . 'E' : null, 'flight_no' => $mode === 'air' ? ($o['flight'] ?? ($o['car'] ?? 'EK') . random_int(340, 650)) : null,
            'booking_ref' => ($mode === 'sea' ? 'BKG' : 'AWB-BK') . random_int(100000, 999999), 'is_dg' => !empty($o['dg']), 'dg_class' => $o['dg'][0] ?? null, 'dg_un_no' => $o['dg'][1] ?? null, 'dg_shipping_name' => $o['dg'][2] ?? null, 'dg_packing_group' => 'II',
            'declared_value' => $o['value'] ?? null, 'declared_currency' => 'USD', 'etd' => $D($o['etd']), 'eta' => $D($o['eta']), 'cutoff_date' => $D($o['etd'] - 2), 'delivery_due' => $D($o['eta'] + 7), 'owner_id' => $USR($o['owner']), 'branch_id' => $BR($o['branch'] ?? 'CMB'), 'created_at' => $D($o['created']) . ' 09:30:00', 'quotation_id' => $o['qid'] ?? null,
            'shipper_name' => $o['dir'] === 'import' ? ($parties[$o['from']][0] ?? null) : null, 'shipper_address' => $o['dir'] === 'import' ? ($parties[$o['from']][1] ?? null) : null,
            'consignee_name' => $o['dir'] === 'export' ? ($parties[$o['to']][0] ?? null) : null, 'consignee_address' => $o['dir'] === 'export' ? ($parties[$o['to']][1] ?? null) : null, 'marks' => strtoupper(substr(preg_replace('/\W/', '', $o['cargo']), 0, 6)) . ' / ' . random_int(100, 999)]);
        if (($o['stage'] ?? 'booked') !== 'booked' && $mode !== 'road') $pdo->prepare('UPDATE shipments SET master_doc_no = :m WHERE id = :s')->execute([':m' => $mode === 'air' ? '176-' . random_int(10000000, 99999999) : ($o['car'] ?? 'MBL') . random_int(1000000, 9999999), ':s' => $sid]);
        if (!empty($o['qid'])) $pdo->prepare("UPDATE quotations SET status = 'converted', shipment_id = :s, decided_at = NOW() WHERE id = :q")->execute([':s' => $sid, ':q' => $o['qid']]);
        // packages detail for air
        if ($mode === 'air') { $pdo->prepare('INSERT INTO shipment_packages (shipment_id, pieces, package_type, length_cm, width_cm, height_cm, weight_kg, volume_cbm, description) VALUES (:s,:p,\'Cartons\',60,50,:h,:w,:v,:d)')->execute([':s' => $sid, ':p' => $o['pk'], ':w' => $o['kg'], ':h' => round($o['cbm'] * 1000000 / ($o['pk'] * 60 * 50), 1), ':v' => $o['cbm'], ':d' => $o['cargo']]); shipment_recalc_cargo($sid); }
        foreach ($o['sell'] ?? [] as $c) charge_save($sid, 'sell', ['charge_code_id' => $CC($c[0]), 'description' => $c[1], 'qty' => $c[2], 'unit_price' => $c[3], 'currency' => $c[4]]);
        foreach ($o['buy'] ?? [] as $c) charge_save($sid, 'buy', ['charge_code_id' => $CC($c[0]), 'description' => $c[1], 'qty' => $c[2], 'unit_price' => $c[3], 'currency' => $c[4], 'partner_id' => $PART($c[5])]);
        if (!empty($o['dg'])) { $ap = $pdo->prepare("SELECT id FROM approvals WHERE entity_type = 'shipment' AND entity_id = :s AND status = 'pending'"); $ap->execute([':s' => $sid]); if (($o['stage'] ?? 'booked') !== 'booked' && ($aid = $ap->fetchColumn())) approval_decide((int) $aid, true, 'DG documents verified'); }
        // containers
        if (!empty($o['cont'])) { [$no, $ct, $seal] = $o['cont']; $cid = $pdo->query("SELECT id FROM containers WHERE container_no = '$no'")->fetchColumn();
            if (!$cid) { $pdo->prepare('INSERT INTO containers (container_no, type_code, line_id, seal_no, status, location, discharge_date, gate_out_date, empty_return_date, free_days_demurrage, free_days_detention, demurrage_rate, detention_rate, gate_in_date, loaded_date) VALUES (:n,:t,:l,:s,:st,:loc,:d,:g,:r,7,5,45,35,:gi,:ld)')
                ->execute([':n' => $no, ':t' => $ct, ':l' => $PART($o['car']), ':s' => $seal, ':st' => $o['cont'][3] ?? 'loaded', ':loc' => $o['cont'][4] ?? null, ':d' => isset($o['disch']) ? $D($o['disch']) : null, ':g' => isset($o['gateout']) ? $D($o['gateout']) : null, ':r' => isset($o['ret']) ? $D($o['ret']) : null, ':gi' => $D($o['etd'] - 3), ':ld' => $D($o['etd'] - 1)]); $cid = (int) $pdo->lastInsertId(); }
            $pdo->prepare('INSERT INTO shipment_containers (shipment_id, container_id, packages, weight_kg, volume_cbm) VALUES (:s,:c,:p,:w,:v)')->execute([':s' => $sid, ':c' => $cid, ':p' => $o['pk'], ':w' => $o['kg'], ':v' => $o['cbm']]); }
        // workflow progression
        $stage = $o['stage'] ?? 'booked';
        $levels = ['booked' => 1, 'origin' => 2, 'transit' => 3, 'arrived' => 4, 'delivered' => 5, 'invoiced' => 6, 'paid' => 7, 'closed' => 8];
        $lv = $levels[$stage];
        $terminal = [2 => $o['dir'] === 'import' ? 'CARGO_RECEIVED_ORIGIN' : 'CARGO_RECEIVED', 3 => 'DEPARTED', 4 => 'ARRIVED', 5 => 'DELIVERED'];
        if ($mode === 'road') $terminal[2] = 'CARGO_COLLECTION';
        $stopCode = $terminal[min($lv, 5)] ?? 'BOOKING_CONFIRMED';
        if ($lv <= 1) $stopCode = 'BOOKING_CONFIRMED';
        $ms = $pdo->query("SELECT * FROM shipment_milestones WHERE shipment_id = $sid ORDER BY seq")->fetchAll();
        foreach ($ms as $m) {
            if (in_array($m['code'], ['INVOICED', 'JOB_CLOSED'])) continue;
            $dt = $m['expected_date'] ?: $D($o['created']); $dt = max(min($dt, $today), $D($o['created']));
            if ($m['code'] === 'DEPARTED') $dt = min($D($o['etd'] + ($o['late'] ?? 0)), $today);
            if ($m['code'] === 'ARRIVED') $dt = min($D($o['eta'] + ($o['late'] ?? 0)), $today);
            if ($m['code'] === 'DELIVERED') $dt = min($D($o['eta'] + 6), $today);
            if ($dt < $D($o['created'])) $dt = $D($o['created']);
            milestone_complete((int) $m['id'], $dt, null);
            if ($m['code'] === $stopCode) break;
        }
        if (!empty($o['delay'])) { $pdo->prepare("UPDATE shipment_milestones SET status = 'delayed', delay_reason = :r, expected_date = :d WHERE shipment_id = :s AND status = 'in_progress'")->execute([':r' => $o['delay'], ':d' => $D(2), ':s' => $sid]); }
        if (isset($o['atd_override'])) $pdo->prepare('UPDATE shipments SET atd = :a WHERE id = :s')->execute([':a' => $D($o['atd_override']), ':s' => $sid]);
        // documents
        $docs = $o['docs'] ?? ($lv >= 2 ? 2 : 0);
        if ($docs >= 1) { $did = doc_generate($sid, 'packing_list'); doc_set_status($did, 'issued'); }
        if ($docs >= 2) {
            $t = $mode === 'air' ? 'hawb' : 'hbl'; $did = doc_generate($sid, $t); doc_set_status($did, 'approved'); doc_set_status($did, 'issued'); $pdo->prepare('UPDATE documents SET customer_visible = 1 WHERE id = :i')->execute([':i' => $did]);
            $dir = __DIR__ . '/../uploads/docs/' . $sid; if (!is_dir($dir)) mkdir($dir, 0775, true); $f = 'seed_commercial_invoice.pdf'; file_put_contents($dir . '/' . $f, "%PDF-1.1\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/MediaBox[0 0 300 100]/Parent 2 0 R>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");
            doc_upload($sid, 'commercial_invoice', ['path' => 'docs/' . $sid . '/' . $f, 'name' => 'Commercial_Invoice_' . $o['cust'] . '.pdf', 'mime' => 'application/pdf', 'size' => 300], 'Commercial Invoice', 'CI-' . random_int(10000, 99999), null, true, 'staff');
            if ($o['dir'] === 'import' && $lv >= 3) { $did2 = doc_generate($sid, 'arrival_notice'); doc_set_status($did2, 'issued'); }
        }
        // customs
        if (isset($o['customs'])) {
            $cid = customs_create($sid, $PART('CCH')); $st = $o['customs']; $duty = round($o['kg'] * 12 + 80000, 2);
            $pdo->prepare('UPDATE customs_checklist SET item_status = \'checked\' WHERE clearance_id = :c AND item_status IN (\'received\',\'missing\') AND doc_type IN (\'commercial_invoice\',\'packing_list\',\'bl_copy\',\'hawb\')')->execute([':c' => $cid]);
            $pdo->prepare('UPDATE customs_clearances SET status = :s, declaration_no = IF(:s2 = \'docs_pending\', NULL, :dn), declaration_date = IF(:s3 = \'docs_pending\', NULL, :dd), duty_amount = :du, vat_amount = :va, other_taxes = :ot, query_notes = :qn, released_at = IF(:s4 IN (\'released\',\'cargo_released\'), :rd, NULL), cargo_released_at = IF(:s5 = \'cargo_released\', :rd2, NULL), assigned_to = :a WHERE id = :i')
                ->execute([':s' => $st, ':s2' => $st, ':dn' => 'C' . random_int(1000000, 9999999), ':s3' => $st, ':dd' => $D($o['eta']), ':du' => $duty, ':va' => round($duty * 0.4, 2), ':ot' => round($duty * 0.1, 2), ':qn' => $st === 'query' ? 'Customs requested the original invoice and HS classification note.' : null, ':s4' => $st, ':rd' => $D(min($o['eta'] + 4, 0)), ':s5' => $st, ':rd2' => $D(min($o['eta'] + 5, 0)), ':a' => $USR('pradeep'), ':i' => $cid]);
            if (in_array($st, ['released', 'cargo_released'])) $pdo->prepare("UPDATE customs_checklist SET item_status = 'checked' WHERE clearance_id = :c AND item_status = 'missing'")->execute([':c' => $cid]);
            $pdo->prepare('UPDATE customs_log SET created_at = :t WHERE clearance_id = :c')->execute([':t' => $D($o['eta'] - 2) . ' 09:00:00', ':c' => $cid]);
            if ($st === 'docs_pending') $pdo->prepare("UPDATE customs_checklist SET item_status = 'missing' WHERE clearance_id = :c AND doc_type = 'commercial_invoice'")->execute([':c' => $cid]);
            $pdo->prepare('INSERT INTO customs_log (clearance_id, status, note, user_id, created_at) VALUES (:c,:s,:n,:u,:t)')->execute([':c' => $cid, ':s' => $st, ':n' => customs_statuses()[$st], ':u' => $USR('pradeep'), ':t' => $D($o['eta']) . ' 14:00:00']);
            if (in_array($st, ['released', 'cargo_released'])) { $dutyCode = $CC('CUS-DUTY'); $tot = round($duty * 1.5, 2); charge_save($sid, 'buy', ['charge_code_id' => $dutyCode, 'description' => 'Customs duty & taxes', 'qty' => 1, 'unit_price' => $tot, 'currency' => 'LKR', 'is_disbursement' => 1, 'partner_id' => $PART('CCH'), 'source' => 'customs']); $x = charge_save($sid, 'sell', ['charge_code_id' => $dutyCode, 'description' => 'Customs duty & taxes (paid on your behalf)', 'qty' => 1, 'unit_price' => $tot, 'currency' => 'LKR', 'is_disbursement' => 1, 'source' => 'customs']); $pdo->prepare('UPDATE customs_clearances SET duty_paid = 1 WHERE id = :i')->execute([':i' => $cid]); }
        }
        // finance
        if ($lv >= 5) {
            $dd = min($D($o['eta'] + 6), $today); charges_approve($sid);
            $sells = $pdo->query("SELECT id, currency FROM shipment_charges WHERE shipment_id = $sid AND side = 'sell' AND status = 'approved'")->fetchAll();
            $byC = []; foreach ($sells as $x) $byC[$x['currency']][] = $x['id'];
            $invoices = [];
            if ($lv >= 6) foreach ($byC as $ccy => $ids) $invoices[] = invoice_create_from_charges($sid, $ids, $D(min($o['eta'] + 7, 0)), true);
            // supplier bills
            $buys = $pdo->query("SELECT * FROM shipment_charges WHERE shipment_id = $sid AND side = 'buy' AND status = 'estimated' AND partner_id IS NOT NULL")->fetchAll(); $byP = [];
            foreach ($buys as $b) $byP[$b['partner_id'] . '|' . $b['currency']][] = $b;
            $bills = [];
            foreach ($byP as $k => $items) { [$pid, $ccy] = explode('|', $k); $lines = []; foreach ($items as $b) { $mult = 1.0; foreach (($o['variance'] ?? []) as $vc => $mv) if (str_contains($b['description'], $vc)) $mult = $mv; $lines[] = ['shipment_id' => $sid, 'charge_id' => $b['id'], 'charge_code_id' => $b['charge_code_id'], 'description' => $b['description'], 'amount' => round($b['amount'] * $mult, 2)]; }
                $bills[] = bill_create((int) $pid, 'SI-' . random_int(100000, 999999), $D(min($o['eta'] + 5, 0)), null, $ccy, $lines); }
            if ($lv >= 7) {
                foreach ($invoices as $iid) { $inv = $pdo->query("SELECT * FROM invoices WHERE id = $iid")->fetch(); $pd = date('Y-m-d', min(strtotime($today), strtotime($inv['invoice_date'] . ' +' . random_int(14, 28) . ' days'))); $amt = ($o['pay'] ?? 'full') === 'partial' ? round(invoice_outstanding($inv) * 0.6, 2) : invoice_outstanding($inv);
                    payment_record((int) $inv['customer_id'], $pd, ['bank_transfer', 'cheque'][random_int(0, 1)], $inv['currency'], $inv['currency'] === 'USD' ? round(fx_rate('USD') + random_int(-300, 300) / 100, 2) : 1, $amt, [$iid => $amt], 'TRF' . random_int(100000, 999999)); }
                foreach ($bills as $bid) { $b = $pdo->query("SELECT * FROM supplier_bills WHERE id = $bid")->fetch(); if ($b['status'] !== 'approved') continue; $pd = date('Y-m-d', min(strtotime($today), strtotime($b['bill_date'] . ' +' . random_int(10, 25) . ' days'))); supplier_payment_record((int) $b['partner_id'], $pd, 'bank_transfer', $b['currency'], $b['currency'] === 'USD' ? round(fx_rate('USD') + random_int(-200, 200) / 100, 2) : 1, (float) $b['total'], [$bid => (float) $b['total']], 'PAY' . random_int(100000, 999999)); }
            }
            if ($lv >= 8) shipment_close($sid, true);
        }
        return $sid;
    });
};

// ---- Jobs -------------------------------------------------------------------------------------------
$S = [];  // name => id
// 1. ABC Furniture — the spec's example: Guangzhou → Colombo 10 CBM LCL furniture (in transit)
$S['abc_lcl'] = $job(['cust' => 'C0001', 'dir' => 'import', 'mode' => 'sea', 'type' => 'LCL', 'from' => 'CNCAN', 'to' => 'LKCMB', 'car' => 'MSCU', 'agent' => 'GZA', 'cargo' => 'Furniture — dining sets', 'pk' => 62, 'kg' => 2200, 'cbm' => 10, 'created' => -14, 'etd' => -8, 'eta' => 9, 'owner' => 'sanduni', 'stage' => 'transit', 'hs' => '9403.60', 'value' => 18500, 'inco' => 'FOB',
    'sell' => [['FRT-LCL', 'LCL ocean freight', 10, 65, 'USD'], ['DOC-O', 'Origin handling & documentation', 1, 100, 'USD'], ['CFS', 'Destination handling', 10, 15, 'USD'], ['DOC-D', 'Delivery order & documentation', 1, 50, 'USD']],
    'buy' => [['AGT-FEE', 'Origin agent handling', 1, 70, 'USD', 'GZA'], ['CFS', 'Destination CFS handling', 10, 9, 'USD', 'SAGT'], ['DOC-D', 'Delivery order fee', 1, 20, 'USD', 'MSCU']]]);
// 2. Machinery FCL import — arrived, customs in progress
$S['mach'] = $job(['cust' => 'C0011', 'dir' => 'import', 'mode' => 'sea', 'type' => 'FCL', 'from' => 'CNSHA', 'to' => 'LKCMB', 'car' => 'MAEU', 'agent' => 'SHA', 'cargo' => 'Machinery spare parts', 'pk' => 120, 'kg' => 16500, 'cbm' => 52, 'created' => -34, 'etd' => -26, 'eta' => -3, 'owner' => 'ruwan', 'stage' => 'arrived', 'customs' => 'submitted', 'hs' => '8483.40', 'value' => 42000, 'cont' => ['MSKU7364512', '40HC', 'ML3321904', 'at_port', 'Colombo South Terminal'], 'disch' => -3,
    'sell' => [['FRT-OCN', 'Ocean freight Shanghai → Colombo (40HC)', 1, 1500, 'USD'], ['THC-O', 'Origin THC', 1, 150, 'USD'], ['DOC-O', 'Origin documentation', 1, 60, 'USD'], ['THC-D', 'Destination THC', 1, 48000, 'LKR'], ['CUS-FEE', 'Customs clearance service fee', 1, 32000, 'LKR'], ['TRK-D', 'Delivery to Ratmalana factory', 1, 58000, 'LKR']],
    'buy' => [['FRT-OCN', 'Ocean freight', 1, 1200, 'USD', 'MAEU'], ['THC-O', 'Origin THC', 1, 120, 'USD', 'SHA'], ['THC-D', 'Destination THC', 1, 38000, 'LKR', 'SAGT'], ['CUS-FEE', 'Clearing agent fee', 1, 18000, 'LKR', 'CCH'], ['TRK-D', 'Trucking', 1, 44000, 'LKR', 'LHT']]]);
// 3. Electronics air import — delivered & invoiced, unpaid (overdue)
$S['elec'] = $job(['cust' => 'C0002', 'dir' => 'import', 'mode' => 'air', 'type' => 'AIR', 'from' => 'CAN', 'to' => 'CMB', 'car' => 'EK', 'agent' => 'GZA', 'cargo' => 'Electronic accessories', 'pk' => 48, 'kg' => 500, 'cbm' => 3.2, 'created' => -62, 'etd' => -56, 'eta' => -52, 'owner' => 'chamara', 'branch' => 'KAT', 'stage' => 'invoiced', 'customs' => 'cargo_released', 'value' => 28000, 'hs' => '8517.62', 'late' => 1,
    'sell' => [['FRT-AIR', 'Air freight CAN → CMB', 535, 3.75, 'USD'], ['FSC', 'Fuel surcharge', 535, 0.6, 'USD'], ['AWB-FEE', 'AWB fee', 1, 40, 'USD'], ['CUS-FEE', 'Customs clearance service fee', 1, 28000, 'LKR'], ['TRK-D', 'Delivery to Colombo 03', 1, 22000, 'LKR']],
    'buy' => [['FRT-AIR', 'Air freight', 535, 2.7, 'USD', 'EK'], ['FSC', 'Fuel surcharge', 535, 0.45, 'USD', 'EK'], ['AWB-FEE', 'AWB fee', 1, 25, 'USD', 'EK'], ['CUS-FEE', 'Clearing fee', 1, 15000, 'LKR', 'CCH'], ['TRK-D', 'Trucking', 1, 17000, 'LKR', 'CTS']]]);
// 4. Garments air export — closed & paid, profitable
$S['garm'] = $job(['cust' => 'C0003', 'dir' => 'export', 'mode' => 'air', 'type' => 'AIR', 'from' => 'CMB', 'to' => 'LHR', 'car' => 'UL', 'agent' => 'LON', 'cargo' => 'Ladies apparel (2,000 pcs)', 'pk' => 120, 'kg' => 300, 'cbm' => 1.98, 'created' => -88, 'etd' => -80, 'eta' => -78, 'owner' => 'chamara', 'branch' => 'KAT', 'stage' => 'closed', 'customs' => 'cargo_released', 'value' => 36000, 'hs' => '6204.43', 'inco' => 'FCA',
    'sell' => [['FRT-AIR', 'Air freight CMB → LHR (agreed rate)', 330, 3.35, 'USD'], ['FSC', 'Fuel surcharge', 330, 0.55, 'USD'], ['AWB-FEE', 'AWB fee', 1, 35, 'USD'], ['TRK-O', 'Collection from factory', 1, 28000, 'LKR'], ['CUS-FEE', 'Export clearance fee', 1, 22000, 'LKR']],
    'buy' => [['FRT-AIR', 'Air freight', 330, 2.55, 'USD', 'UL'], ['FSC', 'Fuel surcharge', 330, 0.4, 'USD', 'UL'], ['AWB-FEE', 'AWB fee', 1, 20, 'USD', 'UL'], ['TRK-O', 'Trucking', 1, 19000, 'LKR', 'LHT'], ['CUS-FEE', 'Clearing fee', 1, 11000, 'LKR', 'CCH']]]);
// 5. Tea export FCL — closed & paid
$S['tea'] = $job(['cust' => 'C0005', 'dir' => 'export', 'mode' => 'sea', 'type' => 'FCL', 'from' => 'LKCMB', 'to' => 'AEJEA', 'car' => 'MAEU', 'agent' => 'DXA', 'cargo' => 'Ceylon black tea in chests', 'pk' => 1000, 'kg' => 18000, 'cbm' => 55, 'created' => -96, 'etd' => -84, 'eta' => -74, 'owner' => 'sanduni', 'stage' => 'closed', 'customs' => 'cargo_released', 'hs' => '0902.40', 'value' => 64000, 'cont' => ['MSKU4410288', '40HC', 'ML5502841', 'delivered'],
    'sell' => [['FRT-OCN', 'Ocean freight Colombo → Jebel Ali (40HC)', 1, 900, 'USD'], ['THC-O', 'Origin THC', 1, 42000, 'LKR'], ['DOC-O', 'Documentation', 1, 12000, 'LKR'], ['CUS-FEE', 'Export clearance', 1, 24000, 'LKR'], ['TRK-O', 'Haulage — Colombo factory to port', 1, 36000, 'LKR']],
    'buy' => [['FRT-OCN', 'Ocean freight', 1, 650, 'USD', 'MAEU'], ['THC-O', 'Terminal handling', 1, 32000, 'LKR', 'SAGT'], ['DOC-O', 'Documentation', 1, 6000, 'LKR', 'MAEU'], ['CUS-FEE', 'Clearing', 1, 13000, 'LKR', 'CCH'], ['TRK-O', 'Haulage', 1, 27000, 'LKR', 'LHT']]]);
// 6. Pearl Garments sea export — in transit
$S['pearl'] = $job(['cust' => 'C0007', 'dir' => 'export', 'mode' => 'sea', 'type' => 'FCL', 'from' => 'LKCMB', 'to' => 'GBFXT', 'car' => 'MAEU', 'agent' => 'LON', 'cargo' => 'Men’s shirts (cartons)', 'pk' => 1800, 'kg' => 9000, 'cbm' => 60, 'created' => -26, 'etd' => -14, 'eta' => 14, 'owner' => 'ruwan', 'stage' => 'transit', 'customs' => 'cargo_released', 'hs' => '6205.20', 'value' => 95000, 'cont' => ['MSKU9023451', '40HC', 'ML7712034', 'in_transit'],
    'sell' => [['FRT-OCN', 'Ocean freight Colombo → Felixstowe (40HC)', 1, 2050, 'USD'], ['THC-O', 'Origin THC', 1, 150, 'USD'], ['CUS-FEE', 'Export clearance', 1, 24000, 'LKR'], ['TRK-O', 'Factory to port haulage', 1, 45000, 'LKR']],
    'buy' => [['FRT-OCN', 'Ocean freight', 1, 1650, 'USD', 'MAEU'], ['THC-O', 'Origin THC', 1, 115, 'USD', 'MAEU'], ['CUS-FEE', 'Clearing', 1, 14000, 'LKR', 'CCH'], ['TRK-O', 'Haulage', 1, 34000, 'LKR', 'LHT']]]);
// 7. Loss-making import: delivered, invoiced, supplier charged more (variance, pending review)
$S['loss'] = $job(['cust' => 'C0004', 'dir' => 'import', 'mode' => 'sea', 'type' => 'FCL', 'from' => 'CNCAN', 'to' => 'LKCMB', 'car' => 'CMDU', 'agent' => 'GZA', 'cargo' => 'Plastic housewares', 'pk' => 700, 'kg' => 11000, 'cbm' => 58, 'created' => -52, 'etd' => -44, 'eta' => -24, 'owner' => 'sanduni', 'stage' => 'invoiced', 'customs' => 'cargo_released', 'hs' => '3924.10', 'value' => 21000, 'cont' => ['CMAU6612048', '40HC', 'CM2210984', 'delivered', 'Delivered', 'disch' => -24], 'disch' => -24, 'gateout' => -19, 'ret' => -14, 'variance' => ['Ocean freight' => 1.22, 'Destination THC' => 1.3],
    'sell' => [['FRT-OCN', 'Ocean freight Guangzhou → Colombo (40HC)', 1, 1480, 'USD'], ['THC-D', 'Destination THC', 1, 42000, 'LKR'], ['CUS-FEE', 'Customs clearance fee', 1, 26000, 'LKR']],
    'buy' => [['FRT-OCN', 'Ocean freight', 1, 1150, 'USD', 'CMDU'], ['THC-D', 'Destination THC', 1, 38000, 'LKR', 'SAGT'], ['CUS-FEE', 'Clearing', 1, 24000, 'LKR', 'CCH']]]);
// 8. Pharma import with DG-like handling — pending DG approval (booked)
$S['dg'] = $job(['cust' => 'C0013', 'dir' => 'import', 'mode' => 'air', 'type' => 'AIR', 'from' => 'DXB', 'to' => 'CMB', 'car' => 'EK', 'agent' => 'DXA', 'cargo' => 'Lithium battery packs (UN3481)', 'pk' => 30, 'kg' => 180, 'cbm' => 1.2, 'created' => -2, 'etd' => 3, 'eta' => 5, 'owner' => 'chamara', 'branch' => 'KAT', 'stage' => 'booked', 'dg' => ['9', '3481', 'Lithium-ion batteries packed with equipment'], 'value' => 15000, 'docs' => 0,
    'sell' => [['FRT-AIR', 'Air freight DXB → CMB', 200, 2.2, 'USD'], ['AWB-FEE', 'AWB & DG handling', 1, 60, 'USD']], 'buy' => [['FRT-AIR', 'Air freight', 200, 1.6, 'USD', 'EK'], ['AWB-FEE', 'DG handling', 1, 45, 'USD', 'EK']]]);
// 9. Missed ETD (still booked)
$S['missed'] = $job(['cust' => 'C0008', 'dir' => 'import', 'mode' => 'sea', 'type' => 'FCL', 'from' => 'CNCAN', 'to' => 'LKCMB', 'car' => 'MSCU', 'agent' => 'GZA', 'cargo' => 'LED panels & fittings', 'pk' => 540, 'kg' => 9800, 'cbm' => 61, 'created' => -12, 'etd' => -3, 'eta' => 18, 'owner' => 'sanduni', 'stage' => 'origin', 'docs' => 1, 'value' => 31000, 'delay' => 'Cargo not ready at supplier — factory delayed production',
    'sell' => [['FRT-OCN', 'Ocean freight (40HC)', 1, 1500, 'USD'], ['THC-D', 'Destination THC', 1, 48000, 'LKR']], 'buy' => [['FRT-OCN', 'Ocean freight', 1, 1200, 'USD', 'MSCU'], ['THC-D', 'Destination THC', 1, 38000, 'LKR', 'SAGT']]]);
// 10. Demurrage-risk container: discharged 6 days ago
$S['dem'] = $job(['cust' => 'C0012', 'dir' => 'import', 'mode' => 'sea', 'type' => 'FCL', 'from' => 'SGSIN', 'to' => 'LKCMB', 'car' => 'MAEU', 'agent' => 'SGA', 'cargo' => 'Packaged foods & beverages', 'pk' => 900, 'kg' => 16000, 'cbm' => 55, 'created' => -22, 'etd' => -14, 'eta' => -6, 'owner' => 'ruwan', 'stage' => 'arrived', 'customs' => 'query', 'value' => 27000, 'cont' => ['MRKU3318720', '40HC', 'ML9981203', 'at_port', 'Colombo International Container Terminal'], 'disch' => -6, 'docs' => 2,
    'sell' => [['FRT-OCN', 'Ocean freight (40HC)', 1, 950, 'USD'], ['THC-D', 'Destination THC', 1, 48000, 'LKR'], ['CUS-FEE', 'Customs clearance', 1, 30000, 'LKR']], 'buy' => [['FRT-OCN', 'Ocean freight', 1, 700, 'USD', 'MAEU'], ['THC-D', 'Destination THC', 1, 38000, 'LKR', 'SAGT'], ['CUS-FEE', 'Clearing', 1, 19000, 'LKR', 'CCH']]]);
// 11-14: more history for the dashboard & reports
$S['h1'] = $job(['cust' => 'C0001', 'dir' => 'import', 'mode' => 'sea', 'type' => 'FCL', 'from' => 'CNCAN', 'to' => 'LKCMB', 'car' => 'MAEU', 'agent' => 'GZA', 'cargo' => 'Office furniture', 'pk' => 380, 'kg' => 12500, 'cbm' => 64, 'created' => -128, 'etd' => -118, 'eta' => -98, 'owner' => 'sanduni', 'stage' => 'closed', 'customs' => 'cargo_released', 'value' => 38000, 'cont' => ['TGHU5521983', '40HC', 'ML1100291', 'empty_returned', null, 'disch' => -98, 'gateout' => -95, 'ret' => -91], 'disch' => -98, 'gateout' => -95, 'ret' => -91,
    'sell' => [['FRT-OCN', 'Ocean freight (agreed rate)', 1, 1580, 'USD'], ['THC-O', 'Origin THC', 1, 150, 'USD'], ['THC-D', 'Destination THC', 1, 48000, 'LKR'], ['CUS-FEE', 'Customs clearance', 1, 30000, 'LKR'], ['TRK-D', 'Delivery to Moratuwa', 1, 52000, 'LKR']], 'buy' => [['FRT-OCN', 'Ocean freight', 1, 1350, 'USD', 'MAEU'], ['THC-O', 'Origin THC', 1, 120, 'USD', 'GZA'], ['THC-D', 'Destination THC', 1, 38000, 'LKR', 'SAGT'], ['CUS-FEE', 'Clearing', 1, 18000, 'LKR', 'CCH'], ['TRK-D', 'Trucking', 1, 40000, 'LKR', 'LHT']]]);
$S['h2'] = $job(['cust' => 'C0002', 'dir' => 'import', 'mode' => 'air', 'type' => 'AIR', 'from' => 'HKG', 'to' => 'CMB', 'car' => 'UL', 'agent' => 'GZA', 'cargo' => 'Mobile phones', 'pk' => 22, 'kg' => 220, 'cbm' => 1.38, 'created' => -105, 'etd' => -101, 'eta' => -99, 'owner' => 'chamara', 'branch' => 'KAT', 'stage' => 'closed', 'customs' => 'cargo_released', 'value' => 54000,
    'sell' => [['FRT-AIR', 'Air freight HKG → CMB', 230, 3.5, 'USD'], ['FSC', 'Fuel surcharge', 230, 0.5, 'USD'], ['CUS-FEE', 'Customs clearance', 1, 28000, 'LKR']], 'buy' => [['FRT-AIR', 'Air freight', 230, 2.6, 'USD', 'UL'], ['FSC', 'Fuel surcharge', 230, 0.35, 'USD', 'UL'], ['CUS-FEE', 'Clearing', 1, 15000, 'LKR', 'CCH']]]);
$S['h3'] = $job(['cust' => 'C0009', 'dir' => 'export', 'mode' => 'air', 'type' => 'AIR', 'from' => 'CMB', 'to' => 'LHR', 'car' => 'EK', 'agent' => 'LON', 'cargo' => 'Cinnamon quills & spices', 'pk' => 35, 'kg' => 350, 'cbm' => 2.0, 'created' => -70, 'etd' => -64, 'eta' => -62, 'owner' => 'chamara', 'branch' => 'KAT', 'stage' => 'paid', 'customs' => 'cargo_released', 'value' => 28000,
    'sell' => [['FRT-AIR', 'Air freight CMB → LHR', 350, 3.8, 'USD'], ['FSC', 'Fuel surcharge', 350, 0.55, 'USD'], ['TRK-O', 'Collection from Matale', 1, 32000, 'LKR']], 'buy' => [['FRT-AIR', 'Air freight', 350, 3.1, 'USD', 'EK'], ['FSC', 'Fuel surcharge', 350, 0.4, 'USD', 'EK'], ['TRK-O', 'Trucking', 1, 26000, 'LKR', 'CTS']]]);
$S['h4'] = $job(['cust' => 'C0014', 'dir' => 'export', 'mode' => 'sea', 'type' => 'FCL', 'from' => 'LKCMB', 'to' => 'AEJEA', 'car' => 'MSCU', 'agent' => 'DXA', 'cargo' => 'Frozen tuna (reefer)', 'pk' => 800, 'kg' => 16000, 'cbm' => 40, 'created' => -41, 'etd' => -33, 'eta' => -22, 'owner' => 'sanduni', 'stage' => 'delivered', 'customs' => 'cargo_released', 'value' => 72000, 'cont' => ['MSCU8801234', '20RF', 'ML0071345', 'delivered'],
    'sell' => [['FRT-OCN', 'Ocean freight Colombo → Jebel Ali (reefer)', 1, 1250, 'USD'], ['THC-O', 'Origin THC', 1, 42000, 'LKR'], ['CUS-FEE', 'Export clearance', 1, 24000, 'LKR']], 'buy' => [['FRT-OCN', 'Ocean freight', 1, 950, 'USD', 'MSCU'], ['THC-O', 'Terminal handling', 1, 32000, 'LKR', 'SAGT'], ['CUS-FEE', 'Clearing', 1, 13000, 'LKR', 'CCH']]]);
$S['h5'] = $job(['cust' => 'C0007', 'dir' => 'export', 'mode' => 'sea', 'type' => 'FCL', 'from' => 'LKCMB', 'to' => 'GBFXT', 'car' => 'MAEU', 'agent' => 'LON', 'cargo' => 'Knitwear (cartons)', 'pk' => 1500, 'kg' => 8000, 'cbm' => 58, 'created' => -75, 'etd' => -66, 'eta' => -38, 'owner' => 'ruwan', 'stage' => 'paid', 'customs' => 'cargo_released', 'value' => 88000, 'pay' => 'partial', 'cont' => ['MSKU6677012', '40HC', 'ML2205512', 'delivered'],
    'sell' => [['FRT-OCN', 'Ocean freight Colombo → Felixstowe', 1, 2050, 'USD'], ['THC-O', 'Origin THC', 1, 150, 'USD'], ['CUS-FEE', 'Export clearance', 1, 24000, 'LKR']], 'buy' => [['FRT-OCN', 'Ocean freight', 1, 1650, 'USD', 'MAEU'], ['THC-O', 'Origin THC', 1, 115, 'USD', 'MAEU'], ['CUS-FEE', 'Clearing', 1, 14000, 'LKR', 'CCH']]]);
$S['h6'] = $job(['cust' => 'C0001', 'dir' => 'import', 'mode' => 'sea', 'type' => 'LCL', 'from' => 'CNCAN', 'to' => 'LKCMB', 'car' => 'MSCU', 'agent' => 'GZA', 'cargo' => 'Bedroom furniture', 'pk' => 40, 'kg' => 1500, 'cbm' => 7, 'created' => -46, 'etd' => -38, 'eta' => -17, 'owner' => 'sanduni', 'stage' => 'invoiced', 'customs' => 'cargo_released', 'value' => 9800,
    'sell' => [['FRT-LCL', 'LCL freight', 7, 65, 'USD'], ['CFS', 'Destination handling', 7, 9, 'USD'], ['CUS-FEE', 'Customs clearance', 1, 26000, 'LKR']], 'buy' => [['FRT-LCL', 'LCL freight', 7, 48, 'USD', 'MSCU'], ['CFS', 'CFS handling', 7, 6, 'USD', 'SAGT'], ['CUS-FEE', 'Clearing', 1, 15000, 'LKR', 'CCH']]]);
// in-flight variety
$S['t1'] = $job(['cust' => 'C0008', 'dir' => 'import', 'mode' => 'air', 'type' => 'AIR', 'from' => 'HKG', 'to' => 'CMB', 'car' => 'UL', 'agent' => 'GZA', 'cargo' => 'Computer peripherals', 'pk' => 18, 'kg' => 160, 'cbm' => 1.02, 'created' => -6, 'etd' => -3, 'eta' => 0, 'owner' => 'chamara', 'branch' => 'KAT', 'stage' => 'transit', 'value' => 22000,
    'sell' => [['FRT-AIR', 'Air freight HKG → CMB', 170, 3.5, 'USD'], ['FSC', 'Fuel surcharge', 170, 0.5, 'USD']], 'buy' => [['FRT-AIR', 'Air freight', 170, 2.6, 'USD', 'UL'], ['FSC', 'Fuel surcharge', 170, 0.35, 'USD', 'UL']]]);
$S['t2'] = $job(['cust' => 'C0004', 'dir' => 'import', 'mode' => 'sea', 'type' => 'FCL', 'from' => 'AEJEA', 'to' => 'LKCMB', 'car' => 'MAEU', 'agent' => 'DXA', 'cargo' => 'Date fruit & dry goods', 'pk' => 800, 'kg' => 15500, 'cbm' => 50, 'created' => -15, 'etd' => -9, 'eta' => 3, 'owner' => 'ruwan', 'stage' => 'transit', 'value' => 19000, 'cont' => ['MSKU5502318', '40HC', 'ML8802311', 'in_transit'],
    'sell' => [['FRT-OCN', 'Ocean freight Jebel Ali → Colombo', 1, 1250, 'USD'], ['THC-D', 'Destination THC', 1, 48000, 'LKR']], 'buy' => [['FRT-OCN', 'Ocean freight', 1, 950, 'USD', 'MAEU'], ['THC-D', 'Destination THC', 1, 38000, 'LKR', 'SAGT']]]);
$S['b1'] = $job(['cust' => 'C0005', 'dir' => 'export', 'mode' => 'sea', 'type' => 'FCL', 'from' => 'LKCMB', 'to' => 'AEJEA', 'car' => 'MAEU', 'agent' => 'DXA', 'cargo' => 'Ceylon tea (retail packs)', 'pk' => 1200, 'kg' => 14000, 'cbm' => 50, 'created' => -3, 'etd' => 6, 'eta' => 16, 'owner' => 'sanduni', 'stage' => 'booked', 'value' => 58000, 'docs' => 0,
    'sell' => [['FRT-OCN', 'Ocean freight Colombo → Jebel Ali (40HC)', 1, 900, 'USD'], ['THC-O', 'Origin THC', 1, 42000, 'LKR']], 'buy' => [['FRT-OCN', 'Ocean freight', 1, 650, 'USD', 'MAEU'], ['THC-O', 'Terminal handling', 1, 32000, 'LKR', 'SAGT']]]);
$S['b2'] = $job(['cust' => 'C0003', 'dir' => 'export', 'mode' => 'air', 'type' => 'AIR', 'from' => 'CMB', 'to' => 'LHR', 'car' => 'UL', 'agent' => 'LON', 'cargo' => 'Summer collection apparel', 'pk' => 140, 'kg' => 420, 'cbm' => 2.64, 'created' => -4, 'etd' => 2, 'eta' => 4, 'owner' => 'chamara', 'branch' => 'KAT', 'stage' => 'origin', 'value' => 46000, 'docs' => 1,
    'sell' => [['FRT-AIR', 'Air freight CMB → LHR (agreed rate)', 440, 3.35, 'USD'], ['FSC', 'Fuel surcharge', 440, 0.55, 'USD'], ['TRK-O', 'Collection', 1, 28000, 'LKR']], 'buy' => [['FRT-AIR', 'Air freight', 440, 2.55, 'USD', 'UL'], ['FSC', 'Fuel surcharge', 440, 0.4, 'USD', 'UL'], ['TRK-O', 'Trucking', 1, 19000, 'LKR', 'LHT']]]);
$S['road'] = $job(['cust' => 'C0010', 'dir' => 'import', 'mode' => 'road', 'type' => 'ROAD', 'from' => 'LKCMB', 'to' => 'LKKDY', 'car' => 'LHT', 'cargo' => 'Imported gift items — Colombo to Kandy', 'pk' => 60, 'kg' => 3200, 'cbm' => 14, 'created' => -5, 'etd' => -4, 'eta' => -3, 'owner' => 'ruwan', 'branch' => 'KDY', 'stage' => 'delivered', 'docs' => 1,
    'sell' => [['FRT-ROAD', 'Road freight Colombo → Kandy (20ft)', 1, 195000, 'LKR']], 'buy' => [['FRT-ROAD', 'Haulage', 1, 145000, 'LKR', 'LHT']]]);

echo "Seeding consolidations…\n";
// LCL import consolidation (departed): three customers share a 40HC from Guangzhou
$try('consol1', function () use ($pdo, $ins, $D, $PORT, $PART, $CUST, $USR, $CC, $S, $job, $BR) {
    $cid = $ins('consolidations', ['consol_no' => next_no('consol', 'CON'), 'mode' => 'sea', 'direction' => 'import', 'master_doc_no' => 'MSCUGZ449021', 'carrier_id' => $PART('MSCU'), 'vessel' => 'MSC TINA', 'voyage' => '2447W', 'origin_port_id' => $PORT('CNCAN'), 'dest_port_id' => $PORT('LKCMB'), 'etd' => $D(-6), 'eta' => $D(12), 'atd' => $D(-6), 'status' => 'departed', 'alloc_method' => 'cbm', 'capacity_cbm' => 67, 'branch_id' => $BR('CMB'), 'created_by' => 1]);
    $ids = [$S['abc_lcl']];
    $ids[] = $job(['cust' => 'C0002', 'dir' => 'import', 'mode' => 'sea', 'type' => 'LCL', 'from' => 'CNCAN', 'to' => 'LKCMB', 'car' => 'MSCU', 'agent' => 'GZA', 'cargo' => 'Home appliances (LCL)', 'pk' => 80, 'kg' => 4100, 'cbm' => 18, 'created' => -15, 'etd' => -6, 'eta' => 12, 'owner' => 'sanduni', 'stage' => 'transit', 'value' => 21000, 'sell' => [['FRT-LCL', 'LCL freight', 18, 65, 'USD'], ['CFS', 'Destination handling', 18, 9, 'USD']], 'buy' => []]);
    $ids[] = $job(['cust' => 'C0010', 'dir' => 'import', 'mode' => 'sea', 'type' => 'LCL', 'from' => 'CNCAN', 'to' => 'LKCMB', 'car' => 'MSCU', 'agent' => 'GZA', 'cargo' => 'Handicraft supplies & decor', 'pk' => 55, 'kg' => 2300, 'cbm' => 12, 'created' => -13, 'etd' => -6, 'eta' => 12, 'owner' => 'sanduni', 'branch' => 'KDY', 'stage' => 'transit', 'value' => 7400, 'sell' => [['FRT-LCL', 'LCL freight', 12, 70, 'USD'], ['CFS', 'Destination handling', 12, 9, 'USD']], 'buy' => []]);
    foreach ($ids as $sid) if ($sid) { $pdo->prepare("UPDATE shipments SET consolidation_id = :c, master_doc_no = :m, vessel = 'MSC TINA', voyage = '2447W' WHERE id = :s")->execute([':c' => $cid, ':m' => 'MSCUGZ449021', ':s' => $sid]); }
    $cont = $ins('containers', ['container_no' => 'MSCU3350918', 'type_code' => '40HC', 'line_id' => $PART('MSCU'), 'seal_no' => 'ML4410982', 'status' => 'in_transit', 'consolidation_id' => $cid, 'location' => 'At sea', 'loaded_date' => $D(-7)]);
    $pdo->prepare('UPDATE consolidations SET container_id = :k WHERE id = :c')->execute([':k' => $cont, ':c' => $cid]);
    foreach ($ids as $sid) if ($sid) { $s = shipment_get($sid); $pdo->prepare('INSERT IGNORE INTO shipment_containers (shipment_id, container_id, packages, weight_kg, volume_cbm) VALUES (:s,:c,:p,:w,:v)')->execute([':s' => $sid, ':c' => $cont, ':p' => $s['packages'], ':w' => $s['gross_kg'], ':v' => $s['volume_cbm']]); }
    $ins('consol_costs', ['consolidation_id' => $cid, 'charge_code_id' => $CC('FRT-LCL'), 'description' => 'Container freight 40HC (master)', 'partner_id' => $PART('MSCU'), 'currency' => 'USD', 'amount' => 1450]);
    $ins('consol_costs', ['consolidation_id' => $cid, 'charge_code_id' => $CC('THC-O'), 'description' => 'Origin THC & CFS stuffing', 'partner_id' => $PART('GZA'), 'currency' => 'USD', 'amount' => 380]);
    // allocate the first cost (the second stays pending to show the allocation step)
    $c = $pdo->query('SELECT * FROM consolidations WHERE id = ' . $cid)->fetch();
    $ships = $pdo->query("SELECT id, volume_cbm FROM shipments WHERE consolidation_id = $cid")->fetchAll(); $tot = array_sum(array_column($ships, 'volume_cbm')); $k = $pdo->query("SELECT * FROM consol_costs WHERE consolidation_id = $cid ORDER BY id LIMIT 1")->fetch(); $left = (float) $k['amount']; $n = count($ships);
    foreach ($ships as $i => $s) { $share = $i === $n - 1 ? $left : round(1450 * $s['volume_cbm'] / $tot, 2); $left -= $share; charge_save((int) $s['id'], 'buy', ['charge_code_id' => $CC('FRT-LCL'), 'description' => 'Container freight 40HC (' . $c['consol_no'] . ' share ' . number_format($s['volume_cbm'] / $tot * 100, 1) . '%)', 'partner_id' => $PART('MSCU'), 'qty' => 1, 'unit_price' => $share, 'currency' => 'USD', 'source' => 'consolidation', 'consol_cost_id' => $k['id']]); }
    $pdo->prepare('UPDATE consol_costs SET allocated_at = NOW() WHERE id = :i')->execute([':i' => $k['id']]);
    // an air consolidation still open
    $a = $ins('consolidations', ['consol_no' => next_no('consol', 'ACN'), 'mode' => 'air', 'direction' => 'import', 'master_doc_no' => '157-48230917', 'carrier_id' => $PART('UL'), 'flight_no' => 'UL881', 'origin_port_id' => $PORT('HKG'), 'dest_port_id' => $PORT('CMB'), 'etd' => $D(3), 'eta' => $D(4), 'status' => 'open', 'alloc_method' => 'kg', 'capacity_kg' => 1500, 'branch_id' => $BR('KAT'), 'created_by' => 1]);
    $pdo->prepare('UPDATE shipments SET consolidation_id = :c WHERE id = :s')->execute([':c' => $a, ':s' => $S['t1']]);
});

echo "Seeding transport, warehouse, insurance & claims…\n";
$try('transport', function () use ($pdo, $ins, $D, $S, $USR, $PART, $id1) {
    $veh = fn($r) => $id1('SELECT id FROM vehicles WHERE reg_no = :r', [':r' => $r]); $drv = fn($n) => $id1('SELECT id FROM drivers WHERE name = :n', [':n' => $n]);
    $trips = [
        ['mach', 'port_haulage', 'WP LA-4521', 'Sunil Kumara', 'Colombo South Terminal', 'Ratmalana factory — No. 14 Industrial Zone', -1, 'planned', 58000],
        ['elec', 'delivery', 'WP CAB-3321', 'Anura Silva', 'Bandaranaike Airport cargo village', 'Colombo 03 — TechHub warehouse', -48, 'delivered', 22000],
        ['h1', 'delivery', 'WP LB-7788', 'Lalith Perera', 'Colombo port — container yard', 'Moratuwa — Royal Furniture Showroom', -93, 'delivered', 52000],
        ['tea', 'pickup', 'WP LA-4521', 'Sunil Kumara', 'Island Tea factory, Ratmalana', 'Colombo port — export terminal', -86, 'delivered', 36000],
        ['pearl', 'pickup', 'WP LB-7788', 'Mohamed Rizwan', 'Pearl Garments, Biyagama', 'Colombo port — export terminal', -16, 'delivered', 45000],
        ['dem', 'port_haulage', 'WP NB-6671', 'Kamal Dias', 'Colombo International Container Terminal', 'Negombo — Sunrise Foods warehouse', 0, 'in_transit', 41000],
        ['road', 'delivery', 'SP BDF-2210', 'Priyantha Jayawardena', 'Colombo — Orugodawatta', 'Kandy — Peradeniya Road', -3, 'delivered', 145000],
        ['b2', 'pickup', 'WP KC-1120', 'Nuwan Pathirana', 'Lanka Apparel factory, Katunayake', 'Katunayake Air Cargo Shed', 0, 'assigned', 19000],
        ['b1', 'pickup', 'WP LA-4521', 'Sunil Kumara', 'Island Tea factory, Ratmalana', 'Colombo port — export terminal', 5, 'planned', 36000],
        ['h4', 'pickup', 'WP LB-7788', 'Lalith Perera', 'Blue Ocean cold store, Negombo', 'Colombo port — reefer yard', -35, 'delivered', 38000],
    ];
    foreach ($trips as [$job, $type, $reg, $dn, $from, $to, $off, $st, $cost]) {
        $sid = $S[$job] ?? null; if (!$sid) continue; $third = $reg === 'SP BDF-2210'; $sched = $D($off) . ' 08:00:00';
        $tid = $ins('transport_jobs', ['trip_no' => next_no('trip', 'TRP'), 'shipment_id' => $sid, 'trip_type' => $type, 'vehicle_id' => $veh($reg), 'driver_id' => $drv($dn), 'partner_id' => $third ? $PART('LHT') : null, 'pickup_address' => $from, 'delivery_address' => $to, 'scheduled_at' => $sched, 'status' => $st, 'cost_amount' => $cost, 'cost_currency' => 'LKR', 'cost_posted' => $st === 'delivered' ? 1 : 0, 'distance_km' => random_int(12, 125), 'branch_id' => 1, 'created_by' => 1,
            'departed_at' => in_array($st, ['delivered', 'in_transit']) ? $sched : null, 'arrived_at' => $st === 'delivered' ? $D($off) . ' 12:30:00' : null, 'delivered_at' => $st === 'delivered' ? $D($off) . ' 13:00:00' : null, 'pod_received_by' => $st === 'delivered' ? 'Store keeper' : null, 'pod_notes' => $st === 'delivered' ? 'Received in good order' : null]);
        if ($st === 'in_transit') $pdo->prepare("UPDATE vehicles SET status = 'on_trip' WHERE id = :v")->execute([':v' => $veh($reg)]);
        if ($st === 'delivered' && !$third) $ins('vehicle_expenses', ['vehicle_id' => $veh($reg), 'trip_id' => $tid, 'shipment_id' => $sid, 'expense_type' => 'fuel', 'expense_date' => $D($off), 'amount' => random_int(9000, 22000), 'litres' => random_int(40, 95), 'description' => 'Diesel', 'created_by' => 1]);
    }
    foreach ([-60, -45, -30, -15, -5] as $off) $ins('vehicle_expenses', ['vehicle_id' => $veh('WP LA-4521'), 'expense_type' => 'fuel', 'expense_date' => $D($off), 'amount' => random_int(35000, 52000), 'litres' => random_int(150, 220), 'description' => 'Fuel', 'created_by' => 1]);
});
$try('warehouse', function () use ($pdo, $ins, $D, $S, $CUST, $id1, $USR) {
    $wh = fn($c) => $id1('SELECT id FROM warehouses WHERE code = :c', [':c' => $c]); $loc = fn($c) => $id1('SELECT id FROM warehouse_locations WHERE code = :c', [':c' => $c]);
    $rec = [['C0003', 'b2', 'KAT-AIR', 'AIR-1', 'Summer collection apparel cartons', 140, 420, 3.0, 'good', -1, 7, 0.5, 'in_storage'], ['C0005', 'b1', 'CMB-WH1', 'A-01', 'Tea retail packs', 600, 7000, 25, 'good', -2, 7, 0.5, 'partial'],
        ['C0001', 'abc_lcl', 'CMB-CFS', 'CFS-1', 'Furniture (previous LCL — awaiting pickup)', 20, 700, 3.2, 'good', -19, 7, 0.75, 'in_storage'], ['C0010', null, 'CMB-WH1', 'B-01', 'Gift items — customer stock for consolidation', 38, 900, 6.5, 'damaged', -12, 5, 0.6, 'in_storage'],
        ['C0009', 'h3', 'KAT-AIR', 'AIR-2', 'Spices packed for export', 35, 350, 2.6, 'good', -66, 3, 0.5, 'loaded'], ['C0014', 'h4', 'CMB-WH1', 'A-02', 'Frozen tuna cartons', 800, 16000, 40, 'good', -36, 2, 0.8, 'dispatched']];
    foreach ($rec as [$c, $job, $w, $l, $desc, $pk, $kg, $cbm, $cond, $off, $free, $rate, $st]) {
        $on = $st === 'in_storage' ? $pk : ($st === 'partial' ? (int) ($pk * 0.5) : 0); $rid = $ins('cargo_receipts', ['grn_no' => next_no('grn', 'GRN'), 'warehouse_id' => $wh($w), 'location_id' => $loc($l), 'shipment_id' => $job ? ($S[$job] ?? null) : null, 'customer_id' => $CUST($c), 'received_at' => $D($off) . ' 10:20:00', 'received_by' => $USR('ishara'), 'description' => $desc, 'packages' => $pk, 'weight_kg' => $kg, 'volume_cbm' => $cbm, 'condition_status' => $cond, 'condition_notes' => $cond === 'damaged' ? '3 cartons crushed at corner, contents intact' : null, 'packages_on_hand' => $on, 'status' => $st, 'free_days' => $free, 'storage_rate' => $rate, 'storage_billed_until' => date('Y-m-d', strtotime($D($off) . " +$free days"))]);
        $ins('warehouse_movements', ['receipt_id' => $rid, 'move_type' => 'receive', 'packages' => $pk, 'to_location_id' => $loc($l), 'note' => "Received $pk packages", 'user_id' => $USR('ishara'), 'created_at' => $D($off) . ' 10:20:00']);
        if ($st !== 'in_storage') $ins('warehouse_movements', ['receipt_id' => $rid, 'move_type' => $st === 'loaded' ? 'load' : 'dispatch', 'packages' => -($pk - $on), 'note' => $st === 'partial' ? 'First lot dispatched' : 'Loaded', 'user_id' => $USR('ishara'), 'created_at' => $D($off + 3) . ' 14:00:00']);
    }
});
$try('insurance', function () use ($pdo, $ins, $D, $S, $PART) {
    foreach ([['mach', 46200, 'USD'], ['pearl', 104500, 'USD'], ['tea', 70400, 'USD'], ['h4', 79200, 'USD']] as [$j, $v, $c]) if (!empty($S[$j])) { $sh = shipment_get($S[$j]); $ins('cargo_insurance', ['policy_no' => next_no('policy', 'POL'), 'shipment_id' => $S[$j], 'insurer_id' => $PART('CMI'), 'insured_value' => $v, 'currency' => $c, 'premium' => round($v * 0.0035, 2), 'coverage_type' => 'All risks (ICC A)', 'coverage_from' => $sh['etd'], 'coverage_to' => date('Y-m-d', strtotime(($sh['eta'] ?: $sh['etd']) . ' +30 days')), 'status' => $j === 'h4' ? 'claimed' : 'active', 'created_by' => 1]); }
    $h4 = $S['h4'] ?? null; if ($h4) { $sh = shipment_get($h4); $pol = $pdo->query("SELECT id FROM cargo_insurance WHERE shipment_id = $h4")->fetchColumn();
        $c1 = $ins('claims', ['claim_no' => next_no('claim', 'CLM'), 'shipment_id' => $h4, 'customer_id' => $sh['customer_id'], 'claim_type' => 'damage', 'discovered_date' => $D(-21), 'discovered_location' => 'Jebel Ali — consignee cold store', 'description' => 'Reefer unit temperature excursion; 18 cartons of tuna loins rejected on inspection by the consignee.', 'claim_amount' => 6400, 'currency' => 'USD', 'responsible_party' => 'Carrier — reefer plug-in failure', 'insurance_id' => $pol, 'status' => 'submitted', 'created_by' => 1]); }
    $ins('claims', ['claim_no' => next_no('claim', 'CLM'), 'shipment_id' => $S['h1'], 'customer_id' => shipment_get($S['h1'])['customer_id'], 'claim_type' => 'damage', 'discovered_date' => $D(-90), 'discovered_location' => 'Customer showroom, Moratuwa', 'description' => '2 dining table tops scratched during unloading.', 'claim_amount' => 850, 'currency' => 'USD', 'responsible_party' => 'Unloading crew', 'status' => 'settled', 'settled_amount' => 600, 'resolution' => 'Settled at USD 600 after inspection; credit note issued.', 'resolved_at' => $D(-80), 'created_by' => 1]);
});

echo "Seeding expenses, assets & final touches…\n";
$try('expenses', function () use ($pdo, $D) {
    $cats = array_column($pdo->query('SELECT id, name FROM expense_categories')->fetchAll(), 'id', 'name');
    for ($m = 8; $m >= 0; $m--) { $d = $D(-$m * 30 - 3);
        expense_record($cats['Rent'], $d, 285000, 'bank_transfer', 'Colombo Properties', 'RENT-' . $m, 'Head office rent'); expense_record($cats['Salaries & wages'], date('Y-m-d', strtotime("$d +20 days")), random_int(1650000, 1780000), 'bank_transfer', 'Payroll', null, 'Monthly salaries');
        expense_record($cats['Utilities'], $d, random_int(42000, 68000), 'bank_transfer', 'CEB / Water board', null, 'Electricity & water'); expense_record($cats['Office & stationery'], $d, random_int(8000, 24000), 'cash', null, null, 'Stationery & printing');
        if ($m % 2 === 0) expense_record($cats['Marketing'], $d, random_int(30000, 90000), 'bank_transfer', 'Digital agency', null, 'Marketing campaign'); expense_record($cats['Bank charges'], $d, random_int(6000, 14000), 'bank_transfer', 'Commercial Bank', null, 'Bank charges'); }
    asset_register('Prime mover WP LA-4521', 'Vehicles', $D(-420), 14500000, 1500000, 96, 'bank_transfer'); asset_register('Forklift (3-tonne)', 'Equipment', $D(-380), 3200000, 300000, 84, 'bank_transfer'); asset_register('Warehouse racking — Orugodawatta', 'Warehouse racking', $D(-340), 2400000, 0, 120, 'bank_transfer'); asset_register('Office computers & network', 'IT & computers', $D(-200), 1100000, 100000, 48, 'bank_transfer');
    run_depreciation(date('Y-m', strtotime($D(-30))));
});
// audit trail example: a selling-rate change with a reason on an approved charge
$try('audit', function () use ($pdo, $S) {
    if (empty($S['mach'])) return; $c = $pdo->query("SELECT * FROM shipment_charges WHERE shipment_id = {$S['mach']} AND side = 'sell' AND description LIKE 'Delivery%'")->fetch(); if (!$c) return;
    charges_approve((int) $S['mach']); charge_save((int) $S['mach'], 'sell', ['charge_code_id' => $c['charge_code_id'], 'description' => $c['description'], 'qty' => 1, 'unit_price' => 64000, 'currency' => 'LKR'], (int) $c['id'], 'Customer site is 18 km further than quoted — rate revised with customer approval');
    charges_approve((int) $S['mach']);
});
// supplier invoice variance shows in approvals; lead follow-up due today; unread portal notifications exist from milestones
$pdo->prepare("UPDATE tasks SET due_date = :d WHERE entity_type = 'lead' AND status = 'open' AND due_date > :d2 LIMIT 1")->execute([':d' => $today, ':d2' => $today]);
$pdo->exec('UPDATE users SET last_login_at = NOW() WHERE username IN (\'admin\')');
$errs = count($GLOBALS['demo_errors']);
echo "\nDemo data loaded" . ($errs ? " with $errs warning(s)." : '.') . "\n";
echo "Logins: admin / admin123 (owner) · nimal, kasun, dilani, ruwan, sanduni, chamara, nadeesha, pradeep, mahesh, ishara, ayesha / demo123\n";
echo "Customer portal: abcfurniture / demo123 · lankaapparel / demo123\n";
