<?php
/** Rate library lookups for the quotation form and calculator. ?action=search|lines|weight */
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('rates.view');
header('Content-Type: application/json');
$action = input($_GET, 'action', 'search');
$cust = input_int($_GET, 'customer_id') ?: null;

if ($action === 'weight') {
    $kg = input_float($_GET, 'kg'); $cbm = input_float($_GET, 'cbm'); $mode = input($_GET, 'mode', 'air'); $type = input($_GET, 'type', 'AIR');
    echo json_encode(['volumetric' => volumetric_from_cbm($cbm), 'chargeable' => chargeable_for($mode, $type, $kg, $cbm)]); exit;
}
if ($action === 'search') {
    $rates = rates_find(input($_GET, 'mode', 'sea'), input_int($_GET, 'origin') ?: null, input_int($_GET, 'dest') ?: null, input($_GET, 'equipment') ?: null, input_date($_GET, 'date'));
    $cargo = ['containers' => max(1, input_int($_GET, 'containers', 1)), 'kg' => input_float($_GET, 'kg'), 'cbm' => input_float($_GET, 'cbm'), 'chargeable' => input_float($_GET, 'chargeable'), 'packages' => input_int($_GET, 'packages', 1)];
    $out = [];
    foreach ($rates as $r) {
        $lines = rate_quote_lines($r, $cargo, $cust); $buy = 0; $sell = 0;
        foreach ($lines as $l) { $buy += $l['qty'] * $l['buy_unit']; $sell += $l['qty'] * $l['sell_unit']; }
        $out[] = ['id' => (int) $r['id'], 'carrier' => $r['partner_name'], 'carrier_id' => (int) $r['partner_id'], 'equipment' => $r['equipment'], 'currency' => $r['currency'], 'buy' => round($buy, 2), 'sell' => round($sell, 2),
            'margin_pct' => $sell > 0 ? round(($sell - $buy) / $sell * 100, 1) : 0, 'transit' => $r['transit_days'], 'valid_to' => $r['valid_to'], 'agreement' => !empty($lines[0]['agreement']), 'service' => $r['service']];
    }
    echo json_encode(['rates' => $out]); exit;
}
if ($action === 'lines') {
    $s = db()->prepare('SELECT r.*, po.code AS origin_code, pd.code AS dest_code, p.name AS partner_name FROM rates r JOIN ports po ON po.id = r.origin_port_id JOIN ports pd ON pd.id = r.dest_port_id JOIN partners p ON p.id = r.partner_id WHERE r.id = :i');
    $s->execute([':i' => input_int($_GET, 'rate_id')]); $r = $s->fetch();
    if (!$r) { http_response_code(404); echo json_encode(['error' => 'Rate not found']); exit; }
    $cargo = ['containers' => max(1, input_int($_GET, 'containers', 1)), 'kg' => input_float($_GET, 'kg'), 'cbm' => input_float($_GET, 'cbm'), 'chargeable' => input_float($_GET, 'chargeable'), 'packages' => input_int($_GET, 'packages', 1)];
    echo json_encode(['rate' => ['id' => (int) $r['id'], 'carrier_id' => (int) $r['partner_id'], 'carrier' => $r['partner_name'], 'currency' => $r['currency'], 'transit' => $r['transit_days'], 'valid_to' => $r['valid_to'], 'equipment' => $r['equipment'], 'mode' => $r['mode']], 'lines' => rate_quote_lines($r, $cargo, $cust)]); exit;
}
http_response_code(400); echo json_encode(['error' => 'Unknown action']);
