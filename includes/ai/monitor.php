<?php
/**
 * Proactive monitoring, the daily briefing and the two multi-agent workflows
 * (new shipment proposal, delay action plan).
 */

/** Detect problems and keep ai_alerts up to date. Alerts that no longer apply are resolved. */
function ai_scan(bool $force = false): void
{
    if (!$force && (int) q_val('SELECT COALESCE(MAX(UNIX_TIMESTAMP(seen_at)),0) FROM ai_alerts') > time() - 300) return;
    $today = app_today(); $found = [];
    $add = function (string $key, string $agent, string $perm, string $sev, string $title, string $detail, string $rec, ?float $amount, string $link, $branch = null) use (&$found) {
        $found[$key] = [$agent, $perm, $branch, $sev, mb_substr($title, 0, 200), mb_substr($detail, 0, 500), mb_substr($rec, 0, 255), $amount, $link];
    };

    $active = "s.status NOT IN ('closed','cancelled','delivered')";
    foreach (q_all("SELECT s.id, s.job_no, s.branch_id, c.name FROM shipments s JOIN customers c ON c.id = s.customer_id WHERE $active AND ((s.atd IS NULL AND s.etd < ?) OR (s.ata IS NULL AND s.eta < ?) OR s.delivery_due < ? OR EXISTS (SELECT 1 FROM shipment_milestones m WHERE m.shipment_id = s.id AND m.status = 'delayed'))", [$today, $today, $today]) as $r) {
        $why = ai_explain_delay(shipment_get((int) $r['id']))['likely_causes'];
        $add("delay:{$r['id']}", 'tracking', 'shipments.view', 'critical', "{$r['job_no']} is running late ({$r['name']})", implode(' ', array_slice($why, 0, 2)), 'Confirm the new schedule and inform the customer.', null, ai_job_link((int) $r['id'], 'milestones'), $r['branch_id']);
    }
    foreach (q_all("SELECT s.id, s.job_no, s.branch_id, MAX(t.event_time) last FROM shipments s LEFT JOIN tracking_events t ON t.shipment_id = s.id WHERE s.status = 'in_transit' GROUP BY s.id HAVING last IS NULL OR last < ?", [day_add($today, -5)]) as $r)
        $add("quiet:{$r['id']}", 'tracking', 'shipments.view', 'warning', "{$r['job_no']}: no tracking update for 5+ days", 'Last update ' . fmt_date($r['last']) . '.', 'Ask the carrier or agent for the current position.', null, ai_job_link((int) $r['id'], 'tracking'), $r['branch_id']);

    foreach (ai_free_time(3) as $f)
        $add("free:{$f['container']}", 'ocean', 'shipments.view', $f['days_left'] <= 0 ? 'critical' : 'warning', "{$f['type']} " . ($f['days_left'] < 0 ? 'charges running' : 'free time ending') . ": {$f['container']}", 'Last free day ' . fmt_date($f['last_free_day']) . " · {$f['per_day']} per day · jobs {$f['jobs']}.", $f['type'] === 'Demurrage' ? 'Clear and collect the container.' : 'Return the empty container.', $f['accrued_base'] ?: null, $f['link'], $f['branch_id']);

    foreach (ai_missing_doc_jobs() as $r)
        $add("docs:{$r['sid']}", 'documentation', 'docs.view', 'warning', "{$r['job']}: documents missing", $r['missing'], 'Request them from the customer or agent.', null, $r['link'], $r['branch_id']);

    foreach (q_all('SELECT e.shipment_id, e.fields, e.doc_type, s.job_no, s.branch_id, s.packages, s.gross_kg FROM ai_doc_extractions e JOIN shipments s ON s.id = e.shipment_id') as $r) {
        $f = json_decode($r['fields'], true) ?: [];
        foreach (['packages' => 'packages', 'gross_kg' => 'kg'] as $k => $u) if (isset($f[$k]) && abs((float) $f[$k] - (float) $r[$k]) >= 1)
            $add("qty:{$r['shipment_id']}:{$r['doc_type']}:$k", 'documentation', 'docs.view', 'warning', "{$r['job_no']}: quantity mismatch", (doc_types()[$r['doc_type']] ?? $r['doc_type']) . " shows {$f[$k]} $u, the job shows " . (float) $r[$k] . " $u.", 'Check the original and correct the job or ask for an amended document.', null, ai_job_link((int) $r['shipment_id'], 'documents'), $r['branch_id']);
    }
    foreach (q_all("SELECT r.id, r.grn_no, r.packages, s.packages sp, s.job_no, s.id sid, s.branch_id FROM cargo_receipts r JOIN shipments s ON s.id = r.shipment_id WHERE r.status IN ('in_storage','partial') AND s.direction = 'export' AND s.packages > 0 AND (SELECT SUM(packages) FROM cargo_receipts x WHERE x.shipment_id = s.id) <> s.packages GROUP BY s.id") as $r)
        $add("grn:{$r['sid']}", 'warehouse', 'warehouse.view', 'warning', "{$r['job_no']}: warehouse count differs from the booking", "Booking says {$r['sp']} packages; receipt {$r['grn_no']} differs.", 'Recount and update the booking before documents are issued.', null, '/warehouse/cargo_view.php?id=' . $r['id'], $r['branch_id']);

    foreach (q_all("SELECT q.id, q.quote_no, q.validity_date, q.total_sell, q.currency, q.branch_id, c.name FROM quotations q JOIN customers c ON c.id = q.customer_id WHERE q.status = 'sent' AND q.validity_date BETWEEN ? AND ?", [$today, day_add($today, 3)]) as $r)
        $add("quote:{$r['id']}", 'sales', 'quotes.view', 'warning', "Quotation {$r['quote_no']} expires " . fmt_date($r['validity_date']), "{$r['name']} has not decided.", 'Follow up today.', $r['total_sell'] * fx_rate($r['currency']), '/sales/quote_view.php?id=' . $r['id'], $r['branch_id']);
    foreach (q_all('SELECT r.id, p.name, po.code o, pd.code d, r.equipment, r.valid_to FROM rates r JOIN partners p ON p.id = r.partner_id JOIN ports po ON po.id = r.origin_port_id JOIN ports pd ON pd.id = r.dest_port_id WHERE r.is_active = 1 AND r.valid_to BETWEEN ? AND ?', [$today, day_add($today, 7)]) as $r)
        $add("rate:{$r['id']}", 'pricing', 'rates.view', 'info', "{$r['name']} rate {$r['o']}→{$r['d']} {$r['equipment']} expires " . fmt_date($r['valid_to']), 'Quotes cannot use it after that date.', 'Request a renewed rate.', null, '/pricing/rates.php');

    foreach (q_all("SELECT b.id, b.bill_no, p.name, b.total, b.currency FROM supplier_bills b JOIN partners p ON p.id = b.partner_id WHERE b.variance_flag = 1 AND b.status IN ('pending_review','disputed')") as $r)
        $add("bill:{$r['id']}", 'finance', 'finance.view', 'warning', "Supplier invoice {$r['bill_no']} is above the agreed cost", "{$r['name']} · " . fmt_ccy($r['total'], $r['currency']), 'Review the variance before paying.', null, '/finance/bill_view.php?id=' . $r['id']);

    foreach (q_all('SELECT id, name, credit_limit FROM customers WHERE is_active = 1 AND credit_limit > 0') as $c) {
        $exp = customer_exposure((int) $c['id']);
        if ($exp > $c['credit_limit']) $add("credit:{$c['id']}", 'finance', 'invoices.view', 'critical', "{$c['name']} is over the credit limit", 'Exposure ' . money($exp) . ' vs limit ' . money($c['credit_limit']) . '.', 'Hold further credit bookings and collect.', $exp - $c['credit_limit'], '/finance/collections.php');
    }
    q_run("UPDATE payment_promises SET status = 'broken' WHERE status = 'open' AND promise_date < ?", [$today]);
    foreach (q_all("SELECT p.id, p.amount, p.promise_date, c.name FROM payment_promises p JOIN customers c ON c.id = p.customer_id WHERE p.status = 'broken' AND p.promise_date >= ?", [day_add($today, -30)]) as $r)
        $add("promise:{$r['id']}", 'finance', 'invoices.view', 'warning', "{$r['name']} missed a payment promise", money($r['amount']) . ' was due ' . fmt_date($r['promise_date']) . '.', 'Call the customer.', (float) $r['amount'], '/finance/collections.php');

    foreach (q_all("SELECT s.id, s.job_no, s.branch_id, c.name, SUM(x.amount_base) amt FROM shipment_charges x JOIN shipments s ON s.id = x.shipment_id JOIN customers c ON c.id = s.customer_id WHERE x.side = 'sell' AND x.status IN ('estimated','approved') AND s.status = 'delivered' GROUP BY s.id") as $r)
        $add("unbilled:{$r['id']}", 'finance', 'charges.view', 'warning', "{$r['job_no']} delivered but not fully invoiced", $r['name'] . ' · ' . money($r['amt']) . ' not yet billed.', 'Approve the charges and invoice.', (float) $r['amt'], ai_job_link((int) $r['id'], 'charges'), $r['branch_id']);
    $min = (float) setting('min_margin_pct', '10');
    foreach (q_all('SELECT s.id, s.job_no, s.branch_id, pf.rev, pf.cost FROM shipments s JOIN ' . job_profit_sub() . " pf ON pf.shipment_id = s.id WHERE s.status NOT IN ('closed','cancelled') AND pf.rev > 0 AND pf.cost > pf.rev") as $r)
        $add("loss:{$r['id']}", 'finance', 'profit.view', 'critical', "{$r['job_no']} is losing money", 'Revenue ' . money($r['rev']) . ', cost ' . money($r['cost']) . '.', 'Find the extra cost and see whether it can be recharged.', $r['cost'] - $r['rev'], ai_job_link((int) $r['id'], 'charges'), $r['branch_id']);

    foreach (q_all("SELECT t.id, t.trip_no, t.scheduled_at, t.branch_id FROM transport_jobs t WHERE t.status IN ('planned','assigned') AND t.scheduled_at < NOW()") as $r)
        $add("trip:{$r['id']}", 'transport', 'transport.view', 'warning', "Missed transport appointment: {$r['trip_no']}", 'Was scheduled ' . fmt_datetime($r['scheduled_at']) . ' and has not started.', 'Reschedule and tell the customer.', null, '/transport/trip_view.php?id=' . $r['id'], $r['branch_id']);
    foreach (q_all("SELECT c.id, c.clr_no, s.job_no, s.ata, s.branch_id FROM customs_clearances c JOIN shipments s ON s.id = c.shipment_id WHERE c.status NOT IN ('released','cargo_released','cancelled') AND s.ata <= ?", [day_add($today, -3)]) as $r)
        $add("clr:{$r['id']}", 'customs', 'customs.view', 'warning', "{$r['clr_no']} still open " . days_between($r['ata'], $today) . ' days after arrival', "Job {$r['job_no']}.", 'Clear the pending query or documents.', null, '/customs/clearance_view.php?id=' . $r['id'], $r['branch_id']);

    $pdo = db(); $own = !$pdo->inTransaction() && $pdo->beginTransaction();
    $st = $pdo->prepare("INSERT INTO ai_alerts (dedupe_key, agent, perm, branch_id, severity, title, detail, recommendation, amount, link, seen_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW())
        ON DUPLICATE KEY UPDATE severity = VALUES(severity), title = VALUES(title), detail = VALUES(detail), recommendation = VALUES(recommendation), amount = VALUES(amount), link = VALUES(link), seen_at = NOW(), status = IF(status = 'resolved', 'open', status)");
    foreach ($found as $key => $row) $st->execute([$key, ...$row]);
    $gone = array_diff(array_column(q_all("SELECT dedupe_key FROM ai_alerts WHERE status <> 'resolved'"), 'dedupe_key'), array_keys($found));
    foreach ($gone as $k) q_run("UPDATE ai_alerts SET status = 'resolved' WHERE dedupe_key = ?", [$k]);
    if ($own) $pdo->commit();
}

/** Open alerts the current user is allowed to see, worst first. */
function ai_alerts(int $limit = 60): array
{
    ai_scan();
    $u = current_user(); $branch = !can('branches.all') && !empty($u['branch_id']) ? (int) $u['branch_id'] : null;
    $rows = q_all("SELECT * FROM ai_alerts WHERE status = 'open'" . ($branch ? " AND (branch_id IS NULL OR branch_id = $branch)" : '') . " ORDER BY FIELD(severity,'critical','warning','info'), amount DESC, id DESC LIMIT 300");
    return array_slice(array_values(array_filter($rows, fn($r) => can($r['perm']))), 0, $limit);
}

function ai_briefing(): array
{
    $today = app_today(); $out = ['date' => fmt_date($today)];
    $count = function (string $where, array $p) { $sc = ai_scope($p); return (int) q_val("SELECT COUNT(*) FROM shipments s WHERE ($where) $sc", $p); };
    if (can('shipments.view')) {
        $out['active_shipments'] = $count("s.status IN ('booked','in_progress','in_transit','arrived')", []);
        $out['arriving_next_2_days'] = $count('s.ata IS NULL AND s.eta BETWEEN ? AND ?', [$today, day_add($today, 2)]);
        $out['departing_next_2_days'] = $count("s.atd IS NULL AND s.status <> 'cancelled' AND s.etd BETWEEN ? AND ?", [$today, day_add($today, 2)]);
    }
    $alerts = ai_alerts(200);
    $by = fn(string $prefix) => count(array_filter($alerts, fn($a) => str_starts_with($a['dedupe_key'], $prefix)));
    $out['summary'] = array_filter(['late_shipments' => $by('delay:'), 'containers_at_free_time_risk' => $by('free:'), 'jobs_missing_documents' => $by('docs:'), 'quotes_expiring' => $by('quote:'), 'delivered_not_invoiced' => $by('unbilled:'), 'customers_over_credit' => $by('credit:'), 'loss_making_jobs' => $by('loss:')]);
    $out['priorities'] = array_map(fn($a) => ['severity' => $a['severity'], 'issue' => $a['title'], 'detail' => $a['detail'], 'action' => $a['recommendation'], 'money_at_stake' => $a['amount'] ? money($a['amount']) : null, 'link' => $a['link']], array_slice($alerts, 0, 8));
    $out['approvals_waiting'] = (int) q_val("SELECT COUNT(*) FROM approvals WHERE status = 'pending' AND (approver_role = ? OR ? = 'owner')", [current_user()['role'], current_user()['role']]);
    return $out;
}

// ---------------------------------------------------------------------
// Multi-agent workflows
// ---------------------------------------------------------------------

/** Create a workflow with its proposed actions. Actions that fail validation are reported, not silently dropped. */
function ai_workflow_create(string $kind, string $title, array $findings, array $actions): array
{
    $wid = q_insert('ai_workflows', ['kind' => $kind, 'title' => mb_substr($title, 0, 200), 'data' => json_encode($findings, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 'created_by' => me_id()]);
    $ids = []; $skipped = [];
    foreach ($actions as [$tool, $args]) {
        $t = ai_tools()[$tool];
        if (!can_any((array) $t['perm'])) { $skipped[] = $t['label'] . ': your role cannot do this.'; continue; }
        try { $r = ai_propose($tool, $args, null, $wid, false); $ids[] = $r['_action']; }
        catch (RuntimeException $e) { $skipped[] = $t['label'] . ': ' . $e->getMessage(); }
    }
    if (!$ids) q_run("UPDATE ai_workflows SET status = 'done' WHERE id = ?", [$wid]);
    return ['id' => $wid, 'title' => $title, 'findings' => $findings, 'action_ids' => $ids, 'not_prepared' => $skipped];
}

function ai_workflow_refresh(int $id): void
{
    if (!q_val("SELECT COUNT(*) FROM ai_actions WHERE workflow_id = ? AND status IN ('pending','running')", [$id])) q_run("UPDATE ai_workflows SET status = 'done' WHERE id = ?", [$id]);
}

function ai_plan_shipment(array $a): array
{
    $c = ai_customer($a['customer']); $mode = strtolower($a['mode'] ?? 'sea');
    $cargo = ai_cargo(['mode' => $mode] + $a);
    $r = ai_rate_options($a['origin'], $a['destination'], $mode, $a['equipment'] ?? null, $cargo, (int) $c['id']);
    $o = $r['origin']; $d = $r['dest']; $direction = $d['country'] === 'Sri Lanka' ? 'import' : 'export';
    $exposure = customer_exposure((int) $c['id']);
    $f = [];
    $f['Customer & sales agent'] = [$c['name'] . ' · ' . q_val('SELECT COUNT(*) FROM shipments WHERE customer_id = ?', [$c['id']]) . ' previous job(s)',
        'Credit: exposure ' . money($exposure) . ' of ' . ($c['credit_limit'] > 0 ? money($c['credit_limit']) : 'no limit set') . ($c['credit_hold'] ? ' — ON CREDIT HOLD' : '')];
    $actions = [];
    $best = $r['options'][0] ?? null;
    if ($best) {
        $lines = [];
        foreach (array_slice($r['options'], 0, 4) as $i => $x) $lines[] = ($i === 0 ? 'Recommended: ' : 'Alternative: ') . "{$x['carrier']} — cost " . fmt_ccy($x['buy'], $x['currency']) . ', sell ' . fmt_ccy($x['sell'], $x['currency']) . ", margin {$x['margin_pct']}%, transit " . ($x['transit_days'] ?? '?') . ' days, on-time ' . ($x['on_time_pct'] === null ? 'not measured' : $x['on_time_pct'] . '%') . ', valid to ' . fmt_date($x['valid_to']) . '.';
        $cheapest = min(array_column($r['options'], 'buy_base'));
        $lines[] = 'Why ' . $best['carrier'] . ': ' . ($best['buy_base'] <= $cheapest ? 'it is the lowest cost' : 'it costs ' . money($best['buy_base'] - $cheapest) . ' more than the cheapest but scores higher on reliability / transit') . ' (score ' . $best['score'] . '/100).';
        $f['Rate intelligence agent'] = $lines;
        $profit = $best['sell_base'] - $best['buy_base'];
        $f['Finance agent'] = ['Estimated revenue ' . money($best['sell_base']) . ', cost ' . money($best['buy_base']) . ', gross profit ' . money($profit) . " ({$best['margin_pct']}%).",
            $best['margin_pct'] < (float) setting('min_margin_pct', '10') ? 'Below the minimum margin — needs manager approval.' : 'Meets the minimum margin.'];
        $etd = max($a['ready_date'] ?? '', day_add(app_today(), 3));
        $f[$mode === 'air' ? 'Air freight agent' : 'Ocean freight agent'] = ['Earliest planned departure about ' . fmt_date($etd) . ($best['transit_days'] ? ', arrival about ' . fmt_date(day_add($etd, $best['transit_days'])) : '') . '. Space must be confirmed with ' . $best['carrier'] . '.'];
        $actions[] = ['create_quotation', ['customer' => $c['name'], 'rate_id' => $best['rate_id'], 'containers' => $cargo['containers'], 'weight_kg' => $cargo['kg'], 'volume_cbm' => $cargo['cbm'], 'cargo' => $a['cargo'] ?? null, 'mode' => $mode]];
    } else {
        $f['Rate intelligence agent'] = ["No valid rate on file for {$o['name']} → {$d['name']}. No price has been estimated."];
    }
    $docs = array_map(fn($x) => doc_types()[$x['doc_type']] ?? $x['doc_type'], q_all("SELECT doc_type FROM document_requirements WHERE is_active = 1 AND direction = ? AND mode IN (?, 'all')", [$direction, $mode]));
    $f['Documentation agent'] = ['Required: ' . (implode(', ', $docs) ?: 'none configured') . '.'];
    $f['Customs agent'] = [ucfirst($direction) . ' clearance is needed. HS classification must be confirmed by your customs team — not decided by AI.'];
    $f['Transport agent'] = [q_val("SELECT COUNT(*) FROM vehicles WHERE status = 'available'") . ' own vehicle(s) currently available' . (!empty($a['delivery_address']) ? " for delivery to {$a['delivery_address']}." : '.')];
    $agent = q_row("SELECT name FROM partners WHERE is_active = 1 AND partner_type = 'agent' AND country = ? LIMIT 1", [$direction === 'import' ? $o['country'] : $d['country']]);
    $f['Overseas partner agent'] = [$agent ? "Network partner: {$agent['name']}." : 'No overseas agent on file in that country.'];
    $actions[] = ['request_agent_rates', ['origin' => $o['name'], 'destination' => $d['name'], 'cargo' => trim(($a['cargo'] ?? 'General cargo') . " · {$cargo['containers']} x " . ($a['equipment'] ?? strtoupper($mode)) . ($cargo['kg'] > 0 ? " · {$cargo['kg']} kg" : '') . ($cargo['cbm'] > 0 ? " · {$cargo['cbm']} CBM" : '') . " · ready " . ($a['ready_date'] ?? 'to be confirmed'))]];
    $actions[] = ['create_task', ['title' => "Confirm space and documents: {$c['name']} {$o['code']}→{$d['code']}", 'due_date' => day_add(app_today(), 1), 'role' => 'operations', 'priority' => 'high']];
    return ai_workflow_create('shipment_plan', "{$c['name']}: {$o['name']} → {$d['name']}", $f, $actions);
}

function ai_delay_plan(array $a): array
{
    $s = ai_find_shipment($a['ref']); $sid = (int) $s['id'];
    $old = $s['eta'] ?: app_today();
    $new = !empty($a['new_eta']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $a['new_eta']) ? $a['new_eta'] : day_add($old, max(1, (int) ($a['delay_days'] ?? 3)));
    $days = days_between($old, $new); $reason = $a['reason'] ?? 'Carrier schedule change';
    $why = ai_explain_delay($s);
    $f = ['Shipment tracking agent' => ["ETA moves from " . fmt_date($old) . ' to ' . fmt_date($new) . ' (' . ($days >= 0 ? '+' : '') . "$days days). $reason."]];
    $docs = array_column(missing_documents($s), 'label');
    $f['Documentation agent'] = [$docs ? 'Still missing: ' . implode(', ', $docs) . '. Use the extra time to collect them.' : 'All required documents are on file.'];
    $trips = q_all("SELECT trip_no, scheduled_at FROM transport_jobs WHERE shipment_id = ? AND status IN ('planned','assigned')", [$sid]);
    $f['Transport agent'] = $trips ? array_map(fn($t) => "{$t['trip_no']} on " . fmt_datetime($t['scheduled_at']) . ($t['scheduled_at'] < "$new 23:59" ? ' falls before the new arrival — reschedule.' : ' is still after arrival.'), $trips) : ['No trip booked yet.'];
    if ($s['mode'] === 'sea') { $free = q_val('SELECT MIN(c.free_days_demurrage) FROM shipment_containers x JOIN containers c ON c.id = x.container_id WHERE x.shipment_id = ?', [$sid]); if ($free !== null) $f['Ocean freight agent'] = ['If discharged on ' . fmt_date($new) . ', demurrage free time would end about ' . fmt_date(day_add($new, (int) $free)) . '.']; }
    $f['Customs agent'] = ['Hold the clearance schedule until the arrival is confirmed.'];
    if ($why['knock_on_effects']) $f['Finance agent'] = $why['knock_on_effects'];

    $actions = [['update_schedule', ['ref' => $s['job_no'], 'eta' => $new, 'reason' => $reason]],
        ['draft_customer_update', ['ref' => $s['job_no'], 'message' => "The expected arrival has changed from " . fmt_date($old) . ' to ' . fmt_date($new) . ". Reason: $reason. We will confirm the delivery plan and keep you informed."]]];
    if ($trips) $actions[] = ['create_task', ['title' => "Reschedule transport for {$s['job_no']} (new ETA " . fmt_date($new) . ')', 'role' => 'transport', 'ref' => $s['job_no'], 'priority' => 'high']];
    if ($docs) $actions[] = ['request_missing_documents', ['ref' => $s['job_no']]];
    $actions[] = ['create_task', ['title' => "Confirm revised schedule with carrier · {$s['job_no']}", 'role' => 'operations', 'ref' => $s['job_no'], 'due_date' => app_today()]];
    return ai_workflow_create('delay_impact', "Delay plan · {$s['job_no']} ({$s['customer_name']})", $f, $actions);
}
