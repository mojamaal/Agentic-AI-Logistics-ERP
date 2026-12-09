<?php
/**
 * Everything the agents can do. Read tools return data; action tools ('write') have a preview and a run,
 * and only run after the user approves (or when the autonomy level allows a low-risk one).
 *
 * Parameter shorthand: 'name' => 'type|description' where type is s (text), n (number), i (integer), b (yes/no);
 * a trailing * marks it required.
 */

function ai_read(string $agent, string|array $perm, string $label, string $desc, array $params, callable $run): array
{
    return ['agent' => $agent, 'perm' => $perm, 'label' => $label, 'desc' => $desc, 'params' => $params, 'run' => $run];
}

function ai_act(string $agent, string|array $perm, string $risk, string $label, string $desc, array $params, callable $preview, callable $run): array
{
    return ['agent' => $agent, 'perm' => $perm, 'risk' => $risk, 'write' => true, 'label' => $label, 'desc' => $desc, 'params' => $params, 'preview' => $preview, 'run' => $run];
}

function ai_tools(): array
{
    static $tools = null;
    return $tools ??= ai_read_tools() + ai_action_tools() + ai_portal_tools();
}

/** Compact shipment row used by many tools. */
function ai_ship_row(array $s): array
{
    return ['job' => $s['job_no'], 'customer' => $s['customer_name'], 'mode' => $s['shipment_type'] . ' ' . $s['direction'], 'route' => ($s['origin_name'] ?? '?') . ' → ' . ($s['dest_name'] ?? '?'),
        'status' => str_replace('_', ' ', $s['status']), 'etd' => $s['atd'] ?: $s['etd'], 'eta' => $s['ata'] ?: $s['eta'], 'link' => ai_job_link((int) $s['id'])];
}

function ai_ship_list(string $where, array $p, int $limit = 40, string $order = 'COALESCE(s.eta, s.etd, s.created_at)'): array
{
    $sc = ai_scope($p);
    return q_all("SELECT s.*, c.name customer_name, po.name origin_name, pd.name dest_name, ca.name carrier_name FROM shipments s JOIN customers c ON c.id = s.customer_id
        LEFT JOIN ports po ON po.id = s.origin_port_id LEFT JOIN ports pd ON pd.id = s.dest_port_id LEFT JOIN partners ca ON ca.id = s.carrier_id WHERE ($where) $sc ORDER BY $order LIMIT $limit", $p);
}

/** Jobs with required documents that are due but not on file. */
function ai_missing_doc_jobs(): array
{
    $out = [];
    foreach (ai_ship_list("s.status IN ('booked','in_progress','in_transit','arrived')", [], 150) as $s) {
        $due = array_column(array_filter(missing_documents($s), fn($m) => $m['due']), 'label');
        if ($due) $out[] = ['job' => $s['job_no'], 'customer' => $s['customer_name'], 'missing' => implode(', ', $due), 'etd' => $s['etd'], 'eta' => $s['eta'], 'link' => ai_job_link((int) $s['id'], 'documents'), 'sid' => (int) $s['id'], 'branch_id' => $s['branch_id']];
    }
    return $out;
}

function ai_explain_delay(array $s): array
{
    $today = app_today(); $sid = (int) $s['id']; $causes = []; $effects = [];
    foreach (q_all("SELECT title, delay_reason, expected_date FROM shipment_milestones WHERE shipment_id = ? AND status = 'delayed'", [$sid]) as $m)
        $causes[] = "{$m['title']} is delayed" . ($m['delay_reason'] ? ": {$m['delay_reason']}" : '') . ($m['expected_date'] ? ' (now expected ' . fmt_date($m['expected_date']) . ')' : '');
    if (!$s['atd'] && $s['etd'] && $s['etd'] < $today) $causes[] = 'Expected departure ' . fmt_date($s['etd']) . ' has passed and no actual departure is recorded.';
    if (!$s['ata'] && $s['eta'] && $s['eta'] < $today) $causes[] = 'ETA ' . fmt_date($s['eta']) . ' has passed and no arrival is recorded.';
    foreach (q_all("SELECT title, expected_date FROM shipment_milestones WHERE shipment_id = ? AND status IN ('pending','in_progress') AND expected_date < ? ORDER BY seq LIMIT 4", [$sid, $today]) as $m)
        $causes[] = "{$m['title']} was due " . fmt_date($m['expected_date']) . ' and is not done.';
    $missing = array_column(array_filter(missing_documents($s), fn($m) => $m['due']), 'label');
    if ($missing) $causes[] = 'Missing documents: ' . implode(', ', $missing) . '.';
    $clr = q_row("SELECT status, query_notes, clr_no FROM customs_clearances WHERE shipment_id = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 1", [$sid]);
    if ($clr && in_array($clr['status'], ['query', 'examination', 'docs_pending'], true) && $s['ata']) $causes[] = "Customs {$clr['clr_no']}: " . (customs_statuses()[$clr['status']] ?? $clr['status']) . ($clr['query_notes'] ? " — {$clr['query_notes']}" : '') . '.';
    if ($s['is_dg'] && $s['dg_status'] !== 'approved') $causes[] = 'Dangerous goods approval is ' . $s['dg_status'] . ', so the cargo cannot depart.';

    foreach (ai_free_time(30, $sid) as $f) $effects[] = "{$f['type']} on {$f['container']}: last free day " . fmt_date($f['last_free_day']) . ($f['days_left'] < 0 ? ' — already ' . abs($f['days_left']) . ' day(s) over, ' . $f['accrued'] . ' accrued' : " ({$f['days_left']} day(s) left)") . '.';
    foreach (q_all("SELECT trip_no, trip_type, scheduled_at, status FROM transport_jobs WHERE shipment_id = ? AND status IN ('planned','assigned')", [$sid]) as $t) $effects[] = "Transport {$t['trip_no']} (" . str_replace('_', ' ', $t['trip_type']) . ') booked for ' . fmt_datetime($t['scheduled_at']) . ' may need rescheduling.';
    if ($s['delivery_due'] && $s['status'] !== 'delivered') $effects[] = 'Promised delivery ' . fmt_date($s['delivery_due']) . ($s['delivery_due'] < $today ? ' is already missed.' : ' is at risk.');
    if ($causes) $effects[] = 'The customer (' . $s['customer_name'] . ') should be told — I can draft the update.';
    return ['job' => $s['job_no'], 'status' => str_replace('_', ' ', $s['status']), 'likely_causes' => $causes ?: ['No delay is recorded on this job.'], 'knock_on_effects' => $effects, 'link' => ai_job_link($sid, 'milestones')];
}

/** Rates for a lane with landed buy / sell totals for the cargo, best first. */
function ai_rate_options(string $origin, string $dest, string $mode, ?string $equipment, array $cargo, ?int $customerId = null): array
{
    $o = ai_port($origin, $mode); $d = ai_port($dest, $mode);
    $rates = rates_find($mode, (int) $o['id'], (int) $d['id'], $equipment ?: null);
    $out = [];
    foreach ($rates as $r) {
        $buy = 0; $sell = 0;
        foreach (rate_quote_lines($r, $cargo, $customerId) as $l) { $buy += $l['qty'] * $l['buy_unit']; $sell += $l['qty'] * $l['sell_unit']; }
        $fx = fx_rate($r['currency']); $perf = ai_on_time((int) $r['partner_id']);
        $out[] = ['rate_id' => (int) $r['id'], 'carrier' => $r['partner_name'], 'carrier_id' => (int) $r['partner_id'], 'equipment' => $r['equipment'], 'type' => $r['rate_type'] ?? 'contract', 'currency' => $r['currency'],
            'buy' => round($buy, 2), 'sell' => round($sell, 2), 'buy_base' => round($buy * $fx, 2), 'sell_base' => round($sell * $fx, 2), 'margin_pct' => $sell > 0 ? round(($sell - $buy) / $sell * 100, 1) : 0,
            'transit_days' => $r['transit_days'] ? (int) $r['transit_days'] : null, 'valid_to' => $r['valid_to'], 'on_time_pct' => $perf['on_time_pct'], 'jobs_measured' => $perf['jobs']];
    }
    if ($out) {
        $minBuy = max(1, min(array_column($out, 'buy_base'))); $days = array_filter(array_column($out, 'transit_days'));
        $minDays = $days ? min($days) : 1;
        foreach ($out as &$x) $x['score'] = (int) round(55 * $minBuy / max(1, $x['buy_base']) + 20 * $minDays / max(1, $x['transit_days'] ?: $minDays * 1.5) + 25 * ($x['on_time_pct'] ?? 70) / 100);
        unset($x);
        usort($out, fn($a, $b) => $b['score'] <=> $a['score']);
    }
    return ['origin' => $o, 'dest' => $d, 'options' => $out];
}

function ai_cargo(array $a): array
{
    $kg = (float) ($a['weight_kg'] ?? 0); $cbm = (float) ($a['volume_cbm'] ?? 0); $mode = $a['mode'] ?? 'sea';
    return ['containers' => max(1, (int) ($a['containers'] ?? 1)), 'kg' => $kg, 'cbm' => $cbm, 'packages' => max(1, (int) ($a['packages'] ?? 1)),
        'chargeable' => $mode === 'air' ? chargeable_for('air', 'AIR', $kg, $cbm) : max($kg, $cbm * 1000)];
}

// =====================================================================
// Read tools
// =====================================================================
function ai_read_tools(): array
{
    return [
        'daily_briefing' => ai_read('tracking', 'ai.use', 'Preparing the operations briefing', 'Today\'s operations briefing: arrivals, departures, delays, free time, missing documents, quotes to follow up, money at risk. Use for "what needs attention".', [], fn($a) => ai_briefing()),

        'find_shipments' => ai_read('tracking', 'shipments.view', 'Searching shipments', 'List shipments / jobs with filters.', [
            'text' => 's|Job no, customer, vessel, flight, B/L, AWB or container', 'mode' => 's|sea, air or road', 'direction' => 's|import or export', 'status' => 's|booked, in_progress, in_transit, arrived, delivered, closed',
            'origin' => 's|Port or country', 'destination' => 's|Port or country', 'when' => 's|arriving, departing, arrived, delayed, overdue_delivery or active', 'days' => 'i|Window in days for arriving/departing/arrived (default 7)',
        ], function ($a) {
            $w = ["s.status <> 'cancelled'"]; $p = []; $today = app_today(); $days = max(0, (int) ($a['days'] ?? 7));
            if (!empty($a['text'])) { $w[] = '(s.job_no LIKE ? OR c.name LIKE ? OR s.vessel LIKE ? OR s.flight_no LIKE ? OR s.master_doc_no LIKE ? OR s.house_doc_no LIKE ? OR s.booking_ref LIKE ? OR EXISTS (SELECT 1 FROM shipment_containers x JOIN containers k ON k.id = x.container_id WHERE x.shipment_id = s.id AND k.container_no LIKE ?))'; $p = array_merge($p, array_fill(0, 8, '%' . $a['text'] . '%')); }
            foreach (['mode', 'direction', 'status'] as $k) if (!empty($a[$k])) { $w[] = "s.$k = ?"; $p[] = strtolower($a[$k]); }
            if (!empty($a['origin'])) { $w[] = '(po.name LIKE ? OR po.country LIKE ? OR po.code = ?)'; array_push($p, "%{$a['origin']}%", "%{$a['origin']}%", $a['origin']); }
            if (!empty($a['destination'])) { $w[] = '(pd.name LIKE ? OR pd.country LIKE ? OR pd.code = ?)'; array_push($p, "%{$a['destination']}%", "%{$a['destination']}%", $a['destination']); }
            switch ($a['when'] ?? '') {
                case 'arriving': $w[] = "s.ata IS NULL AND s.eta BETWEEN ? AND ?"; array_push($p, $today, day_add($today, $days)); break;
                case 'arrived': $w[] = 's.ata BETWEEN ? AND ?'; array_push($p, day_add($today, -$days), $today); break;
                case 'departing': $w[] = 's.atd IS NULL AND s.etd BETWEEN ? AND ?'; array_push($p, $today, day_add($today, $days)); break;
                case 'delayed': $w[] = "s.status NOT IN ('closed','delivered') AND ((s.atd IS NULL AND s.etd < ?) OR (s.ata IS NULL AND s.eta < ?) OR s.delivery_due < ? OR EXISTS (SELECT 1 FROM shipment_milestones m WHERE m.shipment_id = s.id AND m.status = 'delayed'))"; array_push($p, $today, $today, $today); break;
                case 'overdue_delivery': $w[] = "s.delivery_due < ? AND s.status NOT IN ('delivered','closed')"; $p[] = $today; break;
                case 'active': $w[] = "s.status IN ('booked','in_progress','in_transit','arrived')"; break;
            }
            $rows = ai_ship_list(implode(' AND ', $w), $p);
            return ['count' => count($rows), 'shipments' => array_map('ai_ship_row', $rows)];
        }),

        'shipment_details' => ai_read('tracking', 'shipments.view', 'Opening the job', 'Full detail of one job: parties, cargo, schedule, milestones, containers, documents, customs, transport, money.', ['ref*' => 's|Job number, B/L, AWB, booking or container number'], function ($a) {
            $s = ai_find_shipment($a['ref']); $sid = (int) $s['id'];
            $out = ai_ship_row($s) + ['incoterm' => $s['incoterm'], 'carrier' => $s['carrier_name'], 'agent' => $s['agent_name'], 'vessel_or_flight' => trim(($s['vessel'] ?? '') . ' ' . ($s['voyage'] ?? '') . ' ' . ($s['flight_no'] ?? '')) ?: null,
                'booking_ref' => $s['booking_ref'], 'master_doc' => $s['master_doc_no'], 'house_doc' => $s['house_doc_no'], 'shipper' => $s['shipper_name'], 'consignee' => $s['consignee_name'], 'notify_party' => $s['notify_party'],
                'cargo' => $s['cargo_desc'], 'packages' => $s['packages'], 'gross_kg' => $s['gross_kg'], 'cbm' => $s['volume_cbm'], 'chargeable_kg' => $s['chargeable_kg'], 'customs_status' => $s['customs_status'], 'delivery_due' => $s['delivery_due'], 'owner' => $s['owner_name']];
            $out['milestones'] = q_all('SELECT title, status, expected_date planned_or_estimated, actual_date confirmed, delay_reason FROM shipment_milestones WHERE shipment_id = ? ORDER BY seq', [$sid]);
            $out['containers'] = q_all('SELECT c.container_no, c.type_code, c.status, c.seal_no, x.vgm_kg FROM shipment_containers x JOIN containers c ON c.id = x.container_id WHERE x.shipment_id = ?', [$sid]);
            $out['documents'] = q_all("SELECT doc_type, status, version FROM documents WHERE shipment_id = ? AND status <> 'void'", [$sid]);
            $out['missing_documents'] = array_column(missing_documents($s), 'label');
            $out['recent_tracking'] = q_all('SELECT event_time, location, description FROM tracking_events WHERE shipment_id = ? ORDER BY event_time DESC LIMIT 5', [$sid]);
            if (can('profit.view')) { $c = cost_sheet($sid); $out['money'] = ['revenue' => money($c['est_rev']), 'cost' => money($c['proj_cost']), 'profit' => money($c['proj_profit']), 'margin_pct' => round($c['proj_margin'], 1), 'receivable' => money($c['ar_outstanding']), 'warnings' => array_column($c['flags'], 1)]; }
            return $out;
        }),

        'explain_delay' => ai_read('tracking', 'shipments.view', 'Investigating the delay', 'Why a shipment is delayed and what it affects downstream.', ['ref*' => 's|Job number, B/L, AWB or container'], fn($a) => ai_explain_delay(ai_find_shipment($a['ref']))),

        'ocean_overview' => ai_read('ocean', 'shipments.view', 'Checking sailings and containers', 'Ocean freight: upcoming sailings with cut-offs, missing VGM, transshipments, container free time.', ['days' => 'i|Look-ahead days (default 7)'], function ($a) {
            $today = app_today(); $to = day_add($today, max(1, (int) ($a['days'] ?? 7)));
            $sail = array_map(fn($s) => ['job' => $s['job_no'], 'customer' => $s['customer_name'], 'type' => $s['shipment_type'], 'vessel' => trim($s['vessel'] . ' ' . $s['voyage']), 'cutoff' => $s['cutoff_date'], 'etd' => $s['etd'], 'via' => $s['transship_via'], 'link' => ai_job_link((int) $s['id'])],
                ai_ship_list("s.mode = 'sea' AND s.atd IS NULL AND s.status IN ('booked','in_progress') AND s.etd BETWEEN ? AND ?", [$today, $to]));
            $p = [$today, $to]; $sc = ai_scope($p);
            $vgm = q_all("SELECT s.job_no job, c.container_no, s.cutoff_date, s.etd FROM shipment_containers x JOIN containers c ON c.id = x.container_id JOIN shipments s ON s.id = x.shipment_id WHERE s.direction = 'export' AND s.atd IS NULL AND x.vgm_kg IS NULL AND s.etd BETWEEN ? AND ? $sc", $p);
            return ['sailings' => $sail, 'vgm_missing' => $vgm, 'free_time_risk' => ai_free_time(3)];
        }),

        'air_overview' => ai_read('air', 'shipments.view', 'Checking flights and air cargo', 'Air freight: shipments, flights, chargeable weight, missing AWB numbers.', [], function () {
            return ['air_shipments' => array_map(fn($s) => ['job' => $s['job_no'], 'customer' => $s['customer_name'], 'flight' => $s['flight_no'], 'route' => $s['origin_name'] . ' → ' . $s['dest_name'], 'status' => str_replace('_', ' ', $s['status']), 'etd' => $s['etd'], 'gross_kg' => (float) $s['gross_kg'], 'chargeable_kg' => (float) $s['chargeable_kg'], 'mawb' => $s['master_doc_no'] ?: 'MISSING', 'hawb' => $s['house_doc_no'] ?: 'MISSING', 'link' => ai_job_link((int) $s['id'])],
                ai_ship_list("s.mode = 'air' AND s.status IN ('booked','in_progress','in_transit','arrived')", []))];
        }),

        'chargeable_weight' => ai_read('air', 'ai.use', 'Calculating chargeable weight', 'Chargeable weight for air or LCL cargo.', ['mode*' => 's|air or lcl', 'weight_kg*' => 'n|Gross kg', 'volume_cbm' => 'n|CBM', 'length_cm' => 'n|', 'width_cm' => 'n|', 'height_cm' => 'n|', 'pieces' => 'i|'], function ($a) {
            $kg = (float) $a['weight_kg']; $cbm = (float) ($a['volume_cbm'] ?? 0);
            if (!$cbm && !empty($a['length_cm'])) $cbm = $a['length_cm'] * ($a['width_cm'] ?? 0) * ($a['height_cm'] ?? 0) * max(1, (int) ($a['pieces'] ?? 1)) / 1000000;
            $air = strtolower($a['mode']) === 'air';
            return ['gross_kg' => $kg, 'volume_cbm' => round($cbm, 3), 'volumetric_kg' => $air ? volumetric_from_cbm($cbm) : round($cbm * 1000, 2), 'chargeable_kg' => $air ? chargeable_for('air', 'AIR', $kg, $cbm) : chargeable_for('sea', 'LCL', $kg, $cbm),
                'rule' => $air ? 'Greater of actual weight and volumetric (cm³ / ' . volumetric_divisor() . ')' : 'LCL W/M: greater of tonnes and CBM'];
        }),

        'compare_rates' => ai_read('pricing', 'rates.view', 'Comparing carrier rates', 'Valid carrier / agent rates for a lane with cost, sell price, margin, transit and reliability. Expired rates are never offered.', [
            'origin*' => 's|Port or city', 'destination*' => 's|Port or city', 'mode' => 's|sea (default), air or road', 'equipment' => 's|20GP, 40GP, 40HC, LCL, AIR', 'containers' => 'i|', 'weight_kg' => 'n|', 'volume_cbm' => 'n|', 'customer' => 's|Applies the customer\'s agreed prices',
        ], function ($a) {
            $mode = strtolower($a['mode'] ?? 'sea');
            $cust = !empty($a['customer']) ? (int) ai_customer($a['customer'])['id'] : null;
            $r = ai_rate_options($a['origin'], $a['destination'], $mode, $a['equipment'] ?? null, ai_cargo(['mode' => $mode] + $a), $cust);
            $out = ['lane' => $r['origin']['name'] . ' → ' . $r['dest']['name'], 'options' => array_map(fn($x) => ['rate_id' => $x['rate_id'], 'carrier' => $x['carrier'], 'equipment' => $x['equipment'], 'type' => $x['type'], 'buy' => fmt_ccy($x['buy'], $x['currency']), 'sell' => fmt_ccy($x['sell'], $x['currency']), 'margin_pct' => $x['margin_pct'], 'transit_days' => $x['transit_days'], 'on_time_pct' => $x['on_time_pct'], 'valid_to' => $x['valid_to'], 'score' => $x['score']], $r['options']), 'note' => 'score weighs cost 55, reliability 25, transit 20. Best first.'];
            if (!$r['options']) $out['note'] = 'No valid rate is on file for this lane. Offer to request rates from overseas agents. Do not estimate a price.';
            return $out;
        }),

        'rate_watch' => ai_read('pricing', 'rates.view', 'Checking rate expiry and changes', 'Rates expiring soon, recent rate changes, and open quotations that rely on expired or changed rates.', ['days' => 'i|Expiry window (default 14)'], function ($a) {
            $today = app_today(); $to = day_add($today, max(1, (int) ($a['days'] ?? 14)));
            return [
                'expiring' => q_all('SELECT p.name carrier, po.name origin, pd.name destination, r.equipment, r.valid_to FROM rates r JOIN partners p ON p.id = r.partner_id JOIN ports po ON po.id = r.origin_port_id JOIN ports pd ON pd.id = r.dest_port_id WHERE r.is_active = 1 AND r.valid_to BETWEEN ? AND ? ORDER BY r.valid_to LIMIT 25', [$today, $to]),
                'quotes_on_old_rates' => q_all("SELECT q.quote_no, c.name customer, q.status, r.valid_to rate_valid_to, CONCAT('/sales/quote_view.php?id=', q.id) link FROM quotations q JOIN rates r ON r.id = q.rate_id JOIN customers c ON c.id = q.customer_id WHERE q.status IN ('draft','approved','sent') AND (r.valid_to < ? OR EXISTS (SELECT 1 FROM rate_history h WHERE h.rate_id = r.id AND h.changed_at > q.created_at)) LIMIT 25", [$today]),
                'recent_changes' => q_all('SELECT p.name carrier, h.old_buy, h.new_buy, h.old_sell, h.new_sell, h.changed_at FROM rate_history h JOIN rates r ON r.id = h.rate_id JOIN partners p ON p.id = r.partner_id ORDER BY h.id DESC LIMIT 10'),
            ];
        }),

        'sales_overview' => ai_read('sales', ['crm.view', 'quotes.view'], 'Reviewing the sales pipeline', 'Pipeline, quotations needing follow-up, win rate, and customers whose volume is falling.', [], function () {
            $today = app_today();
            return [
                'pipeline' => q_all("SELECT stage, COUNT(*) leads FROM leads GROUP BY stage"),
                'follow_up_quotes' => q_all("SELECT q.quote_no, c.name customer, q.status, q.validity_date, q.currency, q.total_sell, CONCAT('/sales/quote_view.php?id=', q.id) link FROM quotations q JOIN customers c ON c.id = q.customer_id WHERE q.status IN ('sent','approved') ORDER BY q.validity_date LIMIT 15"),
                'win_rate_90d' => q_row("SELECT SUM(status IN ('accepted','converted')) won, SUM(status = 'rejected') lost, SUM(status = 'expired') expired, COUNT(*) total FROM quotations WHERE created_at >= ?", [day_add($today, -90)]),
                'inactive_or_declining' => q_all("SELECT * FROM (SELECT c.name customer, COALESCE(SUM(s.created_at >= ?),0) jobs_last_60d, COALESCE(SUM(s.created_at < ? AND s.created_at >= ?),0) jobs_previous_60d, MAX(s.created_at) last_job FROM customers c JOIN shipments s ON s.customer_id = c.id WHERE c.is_active = 1 GROUP BY c.id) x WHERE jobs_last_60d < jobs_previous_60d ORDER BY jobs_previous_60d - jobs_last_60d DESC LIMIT 8", [day_add($today, -60), day_add($today, -60), day_add($today, -120)]),
                'targets_this_month' => can('profit.view') ? ai_sales_targets(date('Y-m')) : [],
            ];
        }),

        'customer_profile' => ai_read('sales', 'crm.view', 'Opening the customer', 'Customer 360: contacts, credit, overdue money, recent jobs, quotations and requests.', ['customer*' => 's|Name or code'], function ($a) {
            $c = ai_customer($a['customer']); $id = (int) $c['id'];
            return ['customer' => $c['name'], 'code' => $c['code'], 'contact' => $c['contact_person'], 'email' => $c['email'], 'phone' => $c['phone'], 'terms_days' => $c['payment_terms_days'], 'credit_limit' => money($c['credit_limit']), 'exposure' => money(customer_exposure($id)), 'credit_hold' => (bool) $c['credit_hold'],
                'overdue' => money(q_val("SELECT COALESCE(SUM((total-paid-credited)*exchange_rate),0) FROM invoices WHERE customer_id = ? AND status IN ('issued','partial') AND due_date < ?", [$id, app_today()])),
                'recent_jobs' => array_map('ai_ship_row', ai_ship_list('s.customer_id = ?', [$id], 6, 's.id DESC')),
                'quotations' => q_all("SELECT quote_no, status, currency, total_sell, validity_date, CONCAT('/sales/quote_view.php?id=', id) link FROM quotations WHERE customer_id = ? ORDER BY id DESC LIMIT 6", [$id]),
                'open_requests' => q_all("SELECT req_no, req_type, subject, status FROM portal_requests WHERE customer_id = ? AND status IN ('new','in_progress')", [$id]),
                'link' => '/crm/customer_view.php?id=' . $id];
        }),

        'missing_documents' => ai_read('documentation', 'docs.view', 'Checking document files', 'Jobs with required documents missing, or the checklist of one job.', ['ref' => 's|Job number (optional)'], function ($a) {
            if (!empty($a['ref'])) { $s = ai_find_shipment($a['ref']); return ['job' => $s['job_no'], 'missing' => missing_documents($s), 'on_file' => q_all("SELECT doc_type, status, version FROM documents WHERE shipment_id = ? AND status <> 'void'", [$s['id']]), 'link' => ai_job_link((int) $s['id'], 'documents')]; }
            return ['jobs' => array_map(fn($r) => array_diff_key($r, ['sid' => 1, 'branch_id' => 1]), ai_missing_doc_jobs())];
        }),

        'customs_status' => ai_read('customs', 'customs.view', 'Checking customs clearances', 'Open customs clearances, missing papers and queries.', [], function () {
            $p = []; $sc = ai_scope($p);
            return ['open_clearances' => q_all("SELECT c.clr_no, s.job_no job, cu.name customer, c.status, s.ata arrived, (SELECT GROUP_CONCAT(doc_type SEPARATOR ', ') FROM customs_checklist k WHERE k.clearance_id = c.id AND k.item_status = 'missing') missing, c.query_notes, CONCAT('/customs/clearance_view.php?id=', c.id) link
                    FROM customs_clearances c JOIN shipments s ON s.id = c.shipment_id JOIN customers cu ON cu.id = s.customer_id WHERE c.status NOT IN ('released','cargo_released','cancelled') $sc ORDER BY s.ata IS NULL, s.ata LIMIT 30", $p),
                'rule' => 'Tariff classification, HS codes and declaration submission are decided and filed only by authorised customs staff.'];
        }),

        'transport_status' => ai_read('transport', 'transport.view', 'Checking trips and the fleet', 'Today\'s and upcoming trips, missed appointments, free vehicles and drivers, arrived cargo with no delivery planned.', [], function () {
            $today = app_today();
            return ['trips' => q_all("SELECT t.trip_no, s.job_no job, t.trip_type, t.scheduled_at, t.status, v.reg_no vehicle, d.name driver, p.name outsourced_to, CONCAT('/transport/trip_view.php?id=', t.id) link FROM transport_jobs t LEFT JOIN shipments s ON s.id = t.shipment_id LEFT JOIN vehicles v ON v.id = t.vehicle_id LEFT JOIN drivers d ON d.id = t.driver_id LEFT JOIN partners p ON p.id = t.partner_id WHERE t.status IN ('planned','assigned','in_transit','failed') ORDER BY t.scheduled_at LIMIT 25"),
                'available_vehicles' => q_all("SELECT reg_no, vehicle_type, capacity_kg, capacity_cbm FROM vehicles WHERE status = 'available'"),
                'arrived_without_delivery' => array_map('ai_ship_row', ai_ship_list("s.direction = 'import' AND s.status = 'arrived' AND NOT EXISTS (SELECT 1 FROM transport_jobs t WHERE t.shipment_id = s.id AND t.status <> 'cancelled')", [])),
                'today' => $today];
        }),

        'warehouse_status' => ai_read('warehouse', 'warehouse.view', 'Checking warehouse and consolidations', 'Cargo in storage, space utilisation, damaged cargo, consolidations and their fill.', [], function () {
            return ['warehouses' => q_all("SELECT w.name, w.capacity_cbm, ROUND(COALESCE(SUM(r.volume_cbm * r.packages_on_hand / NULLIF(r.packages,0)),0),1) used_cbm FROM warehouses w LEFT JOIN cargo_receipts r ON r.warehouse_id = w.id AND r.status IN ('in_storage','partial') WHERE w.is_active = 1 GROUP BY w.id"),
                'cargo' => q_all("SELECT r.grn_no, c.name customer, s.job_no job, r.packages_on_hand, r.volume_cbm, DATE(r.received_at) received, r.free_days, r.condition_status, CONCAT('/warehouse/cargo_view.php?id=', r.id) link FROM cargo_receipts r JOIN customers c ON c.id = r.customer_id LEFT JOIN shipments s ON s.id = r.shipment_id WHERE r.status IN ('in_storage','partial') ORDER BY r.received_at LIMIT 25"),
                'consolidations' => q_all("SELECT k.consol_no, k.mode, k.status, k.etd, k.capacity_cbm, k.capacity_kg, COUNT(s.id) shipments, ROUND(COALESCE(SUM(s.volume_cbm),0),1) cbm, ROUND(COALESCE(SUM(s.gross_kg),0)) kg, CONCAT('/ops/consol_view.php?id=', k.id) link FROM consolidations k LEFT JOIN shipments s ON s.consolidation_id = k.id WHERE k.status NOT IN ('deconsolidated','cancelled') GROUP BY k.id")];
        }),

        'partner_performance' => ai_read('agent', 'partners.view', 'Scoring carriers and agents', 'Carrier and overseas-agent performance: jobs, on-time arrival, rating, money owed.', ['type' => 's|agent, shipping_line or airline'], function ($a) {
            $types = !empty($a['type']) ? [$a['type']] : ['agent', 'shipping_line', 'airline'];
            $rows = [];
            foreach (q_all('SELECT id, name, partner_type, country, rating, email FROM partners WHERE is_active = 1 AND partner_type IN (' . implode(',', array_fill(0, count($types), '?')) . ') ORDER BY name', $types) as $x) {
                $perf = ai_on_time((int) $x['id'], $x['partner_type'] === 'agent' ? 'agent_id' : 'carrier_id');
                $rows[] = ['name' => $x['name'], 'type' => str_replace('_', ' ', $x['partner_type']), 'country' => $x['country'], 'rating' => $x['rating'], 'jobs_measured' => $perf['jobs'], 'on_time_pct' => $perf['on_time_pct'],
                    'we_owe' => can('finance.view') ? money(q_val("SELECT COALESCE(SUM((total-paid)*exchange_rate),0) FROM supplier_bills WHERE partner_id = ? AND status IN ('approved','partial')", [$x['id']])) : null, 'link' => '/partners/partner_view.php?id=' . $x['id']];
            }
            return ['partners' => $rows];
        }),

        'receivables' => ai_read('finance', ['invoices.view', 'finance.view'], 'Reviewing receivables', 'Who owes money, what is overdue, credit limits breached, payment promises.', [], function () {
            $today = app_today();
            return ['customers' => q_all("SELECT c.name customer, c.credit_limit, c.credit_hold, COUNT(*) invoices, ROUND(SUM((i.total-i.paid-i.credited)*i.exchange_rate),2) outstanding_lkr, ROUND(SUM(IF(i.due_date < ?, (i.total-i.paid-i.credited)*i.exchange_rate, 0)),2) overdue_lkr, MIN(IF(i.due_date < ?, i.due_date, NULL)) oldest_due, CONCAT('/crm/customer_view.php?id=', c.id) link
                    FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE i.status IN ('issued','partial') GROUP BY c.id ORDER BY overdue_lkr DESC, outstanding_lkr DESC LIMIT 20", [$today, $today]),
                'promises' => q_all("SELECT c.name customer, p.amount, p.promise_date, p.status FROM payment_promises p JOIN customers c ON c.id = p.customer_id WHERE p.status IN ('open','broken') ORDER BY p.promise_date LIMIT 10")];
        }),

        'payables' => ai_read('finance', 'finance.view', 'Reviewing supplier bills', 'Supplier bills due, in review, or above the expected cost.', [], fn() => ['bills' => q_all("SELECT b.bill_no, p.name supplier, b.status, b.due_date, b.currency, b.total - b.paid outstanding, IF(b.variance_flag = 1, 'ABOVE EXPECTED', '') variance, CONCAT('/finance/bill_view.php?id=', b.id) link FROM supplier_bills b JOIN partners p ON p.id = b.partner_id WHERE b.status IN ('pending_review','approved','partial','disputed') ORDER BY b.variance_flag DESC, b.due_date LIMIT 25")]),

        'job_profitability' => ai_read('finance', 'profit.view', 'Calculating job profitability', 'Revenue, cost and gross profit grouped by job, customer, route, carrier, mode or salesperson. Includes loss-making jobs.', [
            'group_by' => 's|job, customer, route, carrier, mode or salesperson (default job)', 'from' => 's|YYYY-MM-DD job created from', 'to' => 's|YYYY-MM-DD', 'destination' => 's|Port or country filter', 'worst_first' => 'b|Sort lowest profit first',
        ], function ($a) {
            $groups = ['job' => 's.job_no', 'customer' => 'c.name', 'route' => "CONCAT(po.name, ' → ', pd.name)", 'carrier' => "COALESCE(ca.name, '—')", 'mode' => 's.shipment_type', 'salesperson' => "COALESCE(u.full_name, '—')"];
            $g = $groups[$a['group_by'] ?? 'job'] ?? 's.job_no';
            $w = ["s.status <> 'cancelled'", 'pf.rev + pf.cost > 0']; $p = [];
            if (!empty($a['from'])) { $w[] = 's.created_at >= ?'; $p[] = $a['from']; }
            if (!empty($a['to'])) { $w[] = 's.created_at < ?'; $p[] = day_add($a['to'], 1); }
            if (!empty($a['destination'])) { $w[] = '(pd.name LIKE ? OR pd.country LIKE ?)'; array_push($p, "%{$a['destination']}%", "%{$a['destination']}%"); }
            $sc = ai_scope($p); $dir = !empty($a['worst_first']) ? 'ASC' : 'DESC';
            $rows = q_all("SELECT $g name, COUNT(*) jobs, ROUND(SUM(pf.rev),2) revenue_lkr, ROUND(SUM(pf.cost),2) cost_lkr, ROUND(SUM(pf.rev - pf.cost),2) profit_lkr, ROUND(SUM(pf.rev - pf.cost) / NULLIF(SUM(pf.rev),0) * 100, 1) margin_pct
                FROM shipments s JOIN " . job_profit_sub() . " pf ON pf.shipment_id = s.id JOIN customers c ON c.id = s.customer_id LEFT JOIN ports po ON po.id = s.origin_port_id LEFT JOIN ports pd ON pd.id = s.dest_port_id LEFT JOIN partners ca ON ca.id = s.carrier_id LEFT JOIN users u ON u.id = s.owner_id
                WHERE " . implode(' AND ', $w) . " $sc GROUP BY $g ORDER BY profit_lkr $dir LIMIT 20", $p);
            return ['rows' => $rows, 'note' => 'Disbursements are excluded. Cost uses supplier bills where received, otherwise the estimate.'];
        }),

        'profit_trend' => ai_read('finance', 'profit.view', 'Comparing profit between months', 'Compare this month with last month by customer to explain why profit rose or fell.', [], function () {
            $m1 = date('Y-m-01', strtotime(app_today())); $m0 = date('Y-m-01', strtotime("$m1 -1 month"));
            $p = [$m1, $m1, $m1, $m1, $m0]; $sc = ai_scope($p);
            $rows = q_all("SELECT c.name customer, ROUND(SUM(IF(s.created_at < ?, pf.rev - pf.cost, 0)),2) last_month, ROUND(SUM(IF(s.created_at >= ?, pf.rev - pf.cost, 0)),2) this_month, SUM(s.created_at < ?) jobs_last, SUM(s.created_at >= ?) jobs_this
                FROM shipments s JOIN " . job_profit_sub() . " pf ON pf.shipment_id = s.id JOIN customers c ON c.id = s.customer_id WHERE s.status <> 'cancelled' AND s.created_at >= ? $sc GROUP BY c.id", $p);
            usort($rows, fn($a, $b) => ($a['this_month'] - $a['last_month']) <=> ($b['this_month'] - $b['last_month']));
            return ['last_month_total' => money(array_sum(array_column($rows, 'last_month'))), 'this_month_total_so_far' => money(array_sum(array_column($rows, 'this_month'))), 'by_customer_biggest_drop_first' => array_slice($rows, 0, 10), 'caution' => 'This month is incomplete (up to ' . fmt_date(app_today()) . ').'];
        }),

        'unbilled_work' => ai_read('finance', 'charges.view', 'Looking for revenue not yet billed', 'Revenue leakage: delivered or arrived jobs with charges not invoiced, costs with no supplier bill, jobs with cost but no selling charge.', [], function () {
            $p = []; $sc = ai_scope($p);
            $ready = q_all("SELECT s.job_no job, c.name customer, s.status, COUNT(*) charges, ROUND(SUM(x.amount_base),2) not_invoiced_lkr, CONCAT('/ops/shipment_view.php?tab=charges&id=', s.id) link FROM shipment_charges x JOIN shipments s ON s.id = x.shipment_id JOIN customers c ON c.id = s.customer_id WHERE x.side = 'sell' AND x.status IN ('estimated','approved') AND s.status IN ('arrived','delivered') $sc GROUP BY s.id ORDER BY not_invoiced_lkr DESC LIMIT 20", $p);
            $p = []; $sc = ai_scope($p);
            $noSell = q_all("SELECT s.job_no job, c.name customer, ROUND(SUM(x.amount_base),2) cost_lkr FROM shipment_charges x JOIN shipments s ON s.id = x.shipment_id JOIN customers c ON c.id = s.customer_id WHERE x.side = 'buy' AND x.status <> 'void' AND s.status <> 'cancelled' AND NOT EXISTS (SELECT 1 FROM shipment_charges y WHERE y.shipment_id = s.id AND y.side = 'sell' AND y.status <> 'void') $sc GROUP BY s.id LIMIT 10", $p);
            return ['ready_to_invoice' => $ready, 'cost_with_no_selling_charge' => $noSell];
        }),

        'business_overview' => ai_read('bi', 'reports.view', 'Building the management view', 'Company dashboard numbers: shipments by mode and status, top customers, best routes, currency exposure, container use, receivables and payables.', [], function () {
            $p = []; $sc = ai_scope($p);
            $sub = job_profit_sub();
            return ['active_shipments' => q_all("SELECT shipment_type, status, COUNT(*) n FROM shipments s WHERE status IN ('booked','in_progress','in_transit','arrived') $sc GROUP BY shipment_type, status", $p),
                'top_customers_90d' => q_all("SELECT c.name customer, ROUND(SUM(pf.rev),2) revenue_lkr, ROUND(SUM(pf.rev-pf.cost),2) profit_lkr FROM shipments s JOIN $sub pf ON pf.shipment_id = s.id JOIN customers c ON c.id = s.customer_id WHERE s.created_at >= ? AND s.status <> 'cancelled' GROUP BY c.id ORDER BY revenue_lkr DESC LIMIT 6", [day_add(app_today(), -90)]),
                'containers' => q_all('SELECT status, COUNT(*) n FROM containers GROUP BY status'),
                'receivable_exposure_by_currency' => q_all("SELECT currency, ROUND(SUM(total-paid-credited),2) amount FROM invoices WHERE status IN ('issued','partial') GROUP BY currency"),
                'payable_exposure_by_currency' => q_all("SELECT currency, ROUND(SUM(total-paid),2) amount FROM supplier_bills WHERE status IN ('approved','partial','pending_review') GROUP BY currency")];
        }),

        'hr_overview' => ai_read('bi', 'hr.view', 'Checking staff and leave', 'Employees by department, who is on leave, pending leave, commission earned this month.', [], fn() => [
            'departments' => q_all("SELECT department, COUNT(*) people FROM employees WHERE status = 'active' GROUP BY department"),
            'on_leave_today' => q_all("SELECT e.full_name, l.leave_type, l.date_to FROM leave_requests l JOIN employees e ON e.id = l.employee_id WHERE l.status = 'approved' AND ? BETWEEN l.date_from AND l.date_to", [app_today()]),
            'pending_leave' => q_all("SELECT e.full_name, l.leave_type, l.date_from, l.date_to, l.days FROM leave_requests l JOIN employees e ON e.id = l.employee_id WHERE l.status = 'pending'"),
            'sales_targets' => ai_sales_targets(date('Y-m'))]),

        'plan_shipment' => ai_read('pricing', 'quotes.create', 'Coordinating the agents on a shipment plan', 'MULTI-AGENT PROPOSAL for a new enquiry (customer wants to ship X from A to B): pricing, carrier choice, documents, transport, credit and finance, plus actions waiting for approval. Use this for new shipment requests.', [
            'customer*' => 's|Customer name', 'origin*' => 's|', 'destination*' => 's|', 'mode' => 's|sea, air or road', 'equipment' => 's|20GP, 40HC, LCL, AIR', 'containers' => 'i|', 'weight_kg' => 'n|', 'volume_cbm' => 'n|', 'cargo' => 's|Cargo description', 'ready_date' => 's|YYYY-MM-DD', 'delivery_address' => 's|',
        ], fn($a) => ['_workflow' => ai_plan_shipment($a)]),

        'delay_impact_plan' => ai_read('tracking', 'shipments.edit', 'Building a delay action plan', 'When a vessel or flight is delayed: all affected steps and one consolidated action plan for approval.', ['ref*' => 's|Job number', 'new_eta' => 's|New ETA YYYY-MM-DD', 'delay_days' => 'i|Or the number of days late', 'reason' => 's|'], fn($a) => ['_workflow' => ai_delay_plan($a)]),
    ];
}

function ai_sales_targets(string $period): array
{
    $from = "$period-01"; $to = date('Y-m-d', strtotime("$from +1 month"));
    $rows = q_all("SELECT e.id, e.full_name, e.monthly_target, e.commission_pct, COALESCE(SUM(pf.rev - pf.cost),0) gp, COUNT(pf.shipment_id) jobs FROM employees e
        LEFT JOIN shipments s ON s.owner_id = e.user_id AND s.created_at >= ? AND s.created_at < ? AND s.status <> 'cancelled' LEFT JOIN " . job_profit_sub() . " pf ON pf.shipment_id = s.id
        WHERE e.status = 'active' AND (e.commission_pct > 0 OR e.monthly_target > 0) GROUP BY e.id ORDER BY gp DESC", [$from, $to]);
    return array_map(fn($r) => ['employee' => $r['full_name'], 'jobs' => (int) $r['jobs'], 'gross_profit' => round((float) $r['gp'], 2), 'target' => (float) $r['monthly_target'], 'achieved_pct' => $r['monthly_target'] > 0 ? round($r['gp'] / $r['monthly_target'] * 100) : null, 'commission' => round(max(0, (float) $r['gp']) * $r['commission_pct'] / 100, 2)], $rows);
}

require_once __DIR__ . '/actions.php';
