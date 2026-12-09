<?php
/**
 * Freight engine: reference lists, chargeable weight, job numbers, rates, quotations,
 * the central shipment record, workflow milestones, cost sheet / profitability,
 * tasks, approvals, notifications and live alerts.
 */

// ---------------------------------------------------------------------
// Reference lists
// ---------------------------------------------------------------------
function modes(): array { return ['sea' => 'Sea freight', 'air' => 'Air freight', 'road' => 'Road / land']; }
function directions(): array { return ['import' => 'Import', 'export' => 'Export']; }
function shipment_types(): array { return ['FCL' => 'FCL – full container', 'LCL' => 'LCL – consolidated', 'AIR' => 'Air cargo', 'ROAD' => 'Road / land']; }
function types_for_mode(string $mode): array
{
    return match ($mode) { 'sea' => ['FCL' => 'FCL – full container', 'LCL' => 'LCL – consolidated'], 'air' => ['AIR' => 'Air cargo'], default => ['ROAD' => 'Road / land'] };
}
function incoterms(): array { return array_combine(['EXW', 'FCA', 'FAS', 'FOB', 'CFR', 'CIF', 'CPT', 'CIP', 'DAP', 'DPU', 'DDP'], ['EXW', 'FCA', 'FAS', 'FOB', 'CFR', 'CIF', 'CPT', 'CIP', 'DAP', 'DPU', 'DDP']); }
function equipment_types(): array
{
    return ['20GP' => "20' General purpose", '40GP' => "40' General purpose", '40HC' => "40' High cube", '20RF' => "20' Reefer", '40RF' => "40' Reefer", '20OT' => "20' Open top",
        'LCL' => 'LCL (per CBM)', 'AIR' => 'Air (per kg)', 'FTL' => 'Full truck load'];
}
function container_types(): array { return ['20GP' => "20' GP", '40GP' => "40' GP", '40HC' => "40' HC", '20RF' => "20' Reefer", '40RF' => "40' Reefer", '20OT' => "20' Open top", '40OT' => "40' Open top"]; }
function charge_categories(): array
{
    return ['freight' => 'Freight', 'origin' => 'Origin charges', 'destination' => 'Destination charges', 'customs' => 'Customs clearance', 'transport' => 'Transportation',
        'warehouse' => 'Warehousing', 'documentation' => 'Documentation', 'insurance' => 'Insurance', 'disbursement' => 'Disbursements (paid on behalf)', 'other' => 'Other'];
}
function charge_bases(): array { return ['shipment' => 'Per shipment', 'kg' => 'Per kg', 'cbm' => 'Per CBM', 'container' => 'Per container', 'package' => 'Per package', 'percent' => 'Percent', 'day' => 'Per day']; }
function customer_types(): array { return ['importer' => 'Importer', 'exporter' => 'Exporter', 'manufacturer' => 'Manufacturer', 'trading_company' => 'Trading company', 'retailer' => 'Retailer', 'other' => 'Other']; }
function partner_types(): array
{
    return ['shipping_line' => 'Shipping line', 'airline' => 'Airline', 'agent' => 'Overseas agent', 'trucking' => 'Trucking / haulier', 'terminal' => 'Port / terminal', 'customs_broker' => 'Customs broker',
        'insurer' => 'Insurer', 'warehouse' => 'Warehouse / CFS', 'other' => 'Other supplier'];
}
function lead_stages(): array { return ['new' => 'New', 'qualified' => 'Qualified', 'quoted' => 'Quoted', 'follow_up' => 'Follow-up', 'won' => 'Won', 'lost' => 'Lost']; }
function package_types(): array { return array_combine(['Cartons', 'Pallets', 'Crates', 'Drums', 'Bags', 'Bundles', 'Rolls', 'Pieces', 'Boxes', 'Cases'], ['Cartons', 'Pallets', 'Crates', 'Drums', 'Bags', 'Bundles', 'Rolls', 'Pieces', 'Boxes', 'Cases']); }
function doc_types(): array
{
    return ['commercial_invoice' => 'Commercial Invoice', 'packing_list' => 'Packing List', 'hbl' => 'House Bill of Lading (HBL)', 'mbl' => 'Master Bill of Lading (MBL)', 'hawb' => 'House Air Waybill (HAWB)',
        'mawb' => 'Master Air Waybill (MAWB)', 'bl_copy' => 'Bill of Lading (carrier copy)', 'certificate_of_origin' => 'Certificate of Origin', 'delivery_order' => 'Delivery Order', 'arrival_notice' => 'Arrival Notice',
        'customs_declaration' => 'Customs Declaration', 'shipping_instruction' => 'Shipping Instruction', 'booking_confirmation' => 'Booking Confirmation', 'import_licence' => 'Import Permit / Licence',
        'dg_declaration' => 'Dangerous Goods Declaration', 'insurance_certificate' => 'Insurance Certificate', 'pod' => 'Proof of Delivery', 'other' => 'Other document'];
}
/** Document types the ERP can generate from the shipment record. */
function generated_doc_types(): array
{
    return ['hbl', 'hawb', 'packing_list', 'commercial_invoice', 'arrival_notice', 'delivery_order', 'shipping_instruction', 'booking_confirmation', 'dg_declaration', 'pod'];
}

// ---------------------------------------------------------------------
// Chargeable weight
// ---------------------------------------------------------------------
function volumetric_divisor(): float { return max(1.0, (float) setting('air_volumetric_divisor', '6000')); }

/** Volumetric kg for pieces of l×w×h cm (IATA: cm³ / 6000). */
function volumetric_from_dims(float $l, float $w, float $h, int $pieces = 1): float
{
    return round($l * $w * $h * max(1, $pieces) / volumetric_divisor(), 2);
}

/** Chargeable weight in kg by mode: air = greater of actual / volumetric; LCL = greater of kg or CBM×1000 (W/M); else gross. */
function chargeable_for(string $mode, string $type, float $kg, float $cbm): float
{
    if ($mode === 'air') return round(max($kg, $cbm * 1000000 / volumetric_divisor()), 2);
    if ($type === 'LCL') return round(max($kg, $cbm * 1000), 2);
    return round($kg, 2);
}
function volumetric_from_cbm(float $cbm): float { return round($cbm * 1000000 / volumetric_divisor(), 2); }

// ---------------------------------------------------------------------
// Numbering
// ---------------------------------------------------------------------
function next_job_no(string $direction): string
{
    $p = $direction === 'export' ? 'EXP' : 'IMP'; $y = date('Y', strtotime(app_today()));
    return next_no("job_{$p}_{$y}", "$p-$y");
}

// ---------------------------------------------------------------------
// Tasks, approvals, notifications
// ---------------------------------------------------------------------
function task_create(string $title, ?string $desc = null, ?string $due = null, ?int $userId = null, ?string $role = null, ?string $entityType = null, ?int $entityId = null, ?string $link = null, string $priority = 'normal', ?string $dedupe = null): ?int
{
    try {
        $st = db()->prepare('INSERT INTO tasks (title, description, due_date, priority, assigned_user_id, assigned_role, entity_type, entity_id, link, dedupe_key, created_by) VALUES (:t,:d,:du,:p,:u,:r,:et,:ei,:l,:dk,:cb)');
        $st->execute([':t' => mb_substr($title, 0, 200), ':d' => $desc ? mb_substr($desc, 0, 500) : null, ':du' => $due, ':p' => $priority, ':u' => $userId, ':r' => $role, ':et' => $entityType, ':ei' => $entityId, ':l' => $link, ':dk' => $dedupe, ':cb' => current_user()['id'] ?? null]);
        return (int) db()->lastInsertId();
    } catch (PDOException $e) { if ($e->getCode() === '23000') return null; throw $e; }
}

function task_done_by_key(string $dedupe): void
{
    db()->prepare("UPDATE tasks SET status = 'done', completed_at = NOW() WHERE dedupe_key = :k AND status = 'open'")->execute([':k' => $dedupe]);
}

function notify(?int $userId, ?string $role, ?int $customerId, string $title, string $body = '', string $link = '', string $severity = 'info', ?string $dedupe = null): void
{
    try {
        db()->prepare('INSERT INTO notifications (user_id, role, customer_id, title, body, link, severity, dedupe_key) VALUES (:u,:r,:c,:t,:b,:l,:s,:d)')
            ->execute([':u' => $userId, ':r' => $role, ':c' => $customerId, ':t' => mb_substr($title, 0, 200), ':b' => mb_substr($body, 0, 500), ':l' => $link ?: null, ':s' => $severity, ':d' => $dedupe]);
    } catch (PDOException $e) { if ($e->getCode() !== '23000') throw $e; }
}

function approval_rule(string $key): ?array
{
    $s = db()->prepare('SELECT * FROM approval_rules WHERE rule_key = :k');
    $s->execute([':k' => $key]);
    return $s->fetch() ?: null;
}

/** Latest approval status for an entity ('pending' | 'approved' | 'rejected' | null). */
function approval_status(string $rule, string $entityType, int $entityId): ?string
{
    $s = db()->prepare('SELECT status FROM approvals WHERE rule_key = :r AND entity_type = :t AND entity_id = :i ORDER BY id DESC LIMIT 1');
    $s->execute([':r' => $rule, ':t' => $entityType, ':i' => $entityId]);
    return $s->fetchColumn() ?: null;
}

function approval_request(string $ruleKey, string $entityType, int $entityId, string $title, string $details, string $link): int
{
    $rule = approval_rule($ruleKey);
    if (!$rule) throw new RuntimeException("Unknown approval rule $ruleKey.");
    if (approval_status($ruleKey, $entityType, $entityId) === 'pending') {
        $s = db()->prepare("SELECT id FROM approvals WHERE rule_key = :r AND entity_type = :t AND entity_id = :i AND status = 'pending' LIMIT 1");
        $s->execute([':r' => $ruleKey, ':t' => $entityType, ':i' => $entityId]);
        return (int) $s->fetchColumn();
    }
    db()->prepare('INSERT INTO approvals (rule_key, entity_type, entity_id, title, details, link, requested_by, approver_role) VALUES (:r,:t,:i,:ti,:d,:l,:u,:ar)')
        ->execute([':r' => $ruleKey, ':t' => $entityType, ':i' => $entityId, ':ti' => $title, ':d' => $details, ':l' => $link, ':u' => current_user()['id'] ?? null, ':ar' => $rule['approver_role']]);
    $id = (int) db()->lastInsertId();
    task_create('Approval needed: ' . $title, $details, app_today(), null, $rule['approver_role'], 'approval', $id, '/approvals.php', 'high', 'appr:' . $id);
    log_activity('approval_requested', $title . ' — ' . $details, $entityType, $entityId);
    return $id;
}

/** Can the current user decide this approval? (the approver role, or the owner) */
function can_decide_approval(array $a): bool
{
    $u = current_user();
    return $u && ($u['role'] === 'owner' || $u['role'] === $a['approver_role']);
}

function approval_decide(int $id, bool $approve, string $note = ''): void
{
    $pdo = db();
    $s = $pdo->prepare('SELECT * FROM approvals WHERE id = :i'); $s->execute([':i' => $id]); $a = $s->fetch();
    if (!$a || $a['status'] !== 'pending') throw new RuntimeException('This approval has already been decided.');
    if (!can_decide_approval($a)) throw new RuntimeException('You are not an approver for this request.');
    if (!$approve && $note === '') throw new RuntimeException('Please give a short reason for rejecting.');
    $pdo->prepare('UPDATE approvals SET status = :s, decided_by = :u, decided_at = NOW(), decision_note = :n WHERE id = :i')
        ->execute([':s' => $approve ? 'approved' : 'rejected', ':u' => current_user()['id'], ':n' => $note ?: null, ':i' => $id]);
    task_done_by_key('appr:' . $id);
    $et = $a['entity_type']; $eid = (int) $a['entity_id'];
    if ($et === 'quotation') {
        $pdo->prepare('UPDATE quotations SET status = :s WHERE id = :i AND status = \'pending_approval\'')->execute([':s' => $approve ? 'approved' : 'draft', ':i' => $eid]);
    } elseif ($et === 'shipment' && $a['rule_key'] === 'dg_shipment') {
        $pdo->prepare('UPDATE shipments SET dg_status = :s WHERE id = :i')->execute([':s' => $approve ? 'approved' : 'rejected', ':i' => $eid]);
    } elseif ($et === 'supplier_bill') {
        if ($approve) { require_once __DIR__ . '/billing.php'; bill_approve($eid, true); }
        else $pdo->prepare("UPDATE supplier_bills SET status = 'disputed' WHERE id = :i AND status = 'pending_review'")->execute([':i' => $eid]);
    }
    if ($a['requested_by']) notify((int) $a['requested_by'], null, null, ($approve ? 'Approved: ' : 'Rejected: ') . $a['title'], $note, $a['link'] ?? '', $approve ? 'success' : 'danger');
    log_activity($approve ? 'approval_approved' : 'approval_rejected', $a['title'] . ($note ? ' — ' . $note : ''), $et, $eid);
}

// ---------------------------------------------------------------------
// Branch / access scope for shipments
// ---------------------------------------------------------------------
function shipment_scope(array &$params, string $alias = 's'): string
{
    $u = current_user();
    if (!$u || can('branches.all') || empty($u['branch_id'])) return '';
    $n = $alias . '_sb'; $params[':' . $n . '1'] = $params[':' . $n . '2'] = (int) $u['branch_id'];
    return " AND ($alias.branch_id = :{$n}1 OR $alias.dest_branch_id = :{$n}2 OR $alias.branch_id IS NULL)";
}

function shipment_get(int $id): ?array
{
    $s = db()->prepare("SELECT s.*, c.name AS customer_name, c.code AS customer_code, c.email AS customer_email, c.payment_terms_days, c.currency AS customer_currency,
        po.name AS origin_name, po.code AS origin_code, po.country AS origin_country, pd.name AS dest_name, pd.code AS dest_code, pd.country AS dest_country,
        ca.name AS carrier_name, ag.name AS agent_name, u.full_name AS owner_name, b.name AS branch_name
        FROM shipments s JOIN customers c ON c.id = s.customer_id
        LEFT JOIN ports po ON po.id = s.origin_port_id LEFT JOIN ports pd ON pd.id = s.dest_port_id
        LEFT JOIN partners ca ON ca.id = s.carrier_id LEFT JOIN partners ag ON ag.id = s.agent_id
        LEFT JOIN users u ON u.id = s.owner_id LEFT JOIN branches b ON b.id = s.branch_id WHERE s.id = :id");
    $s->execute([':id' => $id]);
    return $s->fetch() ?: null;
}

/** Load a shipment for the current user or stop with a friendly redirect. */
function shipment_require(int $id): array
{
    $s = $id ? shipment_get($id) : null;
    if (!$s) { flash('error', 'Shipment not found.'); redirect('/ops/shipments.php'); }
    $p = []; $scope = shipment_scope($p, 'x');
    if ($scope) {
        $c = db()->prepare("SELECT COUNT(*) FROM shipments x WHERE x.id = :id $scope"); $c->execute([':id' => $id] + $p);
        if (!$c->fetchColumn()) deny_access();
    }
    return $s;
}

// ---------------------------------------------------------------------
// Workflow milestones
// ---------------------------------------------------------------------
function dept_role(string $dept): string
{
    return ['sales' => 'sales', 'operations' => 'operations', 'documentation' => 'documentation', 'customs' => 'customs', 'transport' => 'transport', 'warehouse' => 'warehouse', 'accounts' => 'accountant'][$dept] ?? 'operations';
}

function generate_milestones(int $sid): void
{
    $pdo = db();
    $s = shipment_get($sid);
    $st = $pdo->prepare("SELECT * FROM workflow_steps WHERE direction = :d AND mode = :m AND is_active = 1 ORDER BY seq");
    $st->execute([':d' => $s['direction'], ':m' => $s['mode']]);
    $steps = $st->fetchAll();
    if (!$steps) { $st->execute([':d' => $s['direction'], ':m' => 'all']); $steps = $st->fetchAll(); }
    $created = substr($s['created_at'], 0, 10);
    $ins = $pdo->prepare('INSERT INTO shipment_milestones (shipment_id, seq, code, title, dept, status, expected_date, responsible_user_id, customer_visible) VALUES (:s,:q,:c,:t,:d,:st,:e,:u,:v)');
    $n = 0;
    foreach ($steps as $step) {
        $anchor = match ($step['anchor']) { 'etd' => $s['etd'], 'eta' => $s['eta'], default => $created };
        $exp = $anchor ? date('Y-m-d', strtotime($anchor . ' ' . ($step['offset_days'] >= 0 ? '+' : '') . $step['offset_days'] . ' days')) : null;
        $ins->execute([':s' => $sid, ':q' => $step['seq'], ':c' => $step['code'], ':t' => $step['title'], ':d' => $step['dept'], ':st' => $n === 0 ? 'in_progress' : 'pending', ':e' => $exp,
            ':u' => $step['dept'] === 'operations' ? $s['owner_id'] : null, ':v' => $step['customer_visible']]);
        if ($n === 0) task_create($step['title'] . ' · ' . $s['job_no'], null, $exp, $step['dept'] === 'operations' ? $s['owner_id'] : null, dept_role($step['dept']), 'shipment', $sid, '/ops/shipment_view.php?id=' . $sid . '&tab=milestones', 'normal', 'ms:' . $pdo->lastInsertId());
        $n++;
    }
}

/** Recompute expected dates of unfinished milestones after the ETD/ETA changed. */
function reschedule_milestones(int $sid): void
{
    $pdo = db(); $s = shipment_get($sid);
    $st = $pdo->prepare('SELECT m.id, ws.anchor, ws.offset_days FROM shipment_milestones m
        LEFT JOIN workflow_steps ws ON ws.direction = :d AND (ws.mode = :m OR ws.mode = \'all\') AND ws.code = m.code AND ws.is_active = 1
        WHERE m.shipment_id = :s AND m.status IN (\'pending\',\'in_progress\',\'delayed\') GROUP BY m.id');
    $st->execute([':d' => $s['direction'], ':m' => $s['mode'], ':s' => $sid]);
    foreach ($st->fetchAll() as $r) {
        if (!$r['anchor']) continue;
        $anchor = match ($r['anchor']) { 'etd' => $s['etd'], 'eta' => $s['eta'], default => substr($s['created_at'], 0, 10) };
        if (!$anchor) continue;
        $pdo->prepare('UPDATE shipment_milestones SET expected_date = :e WHERE id = :i')->execute([':e' => date('Y-m-d', strtotime($anchor . ' ' . ($r['offset_days'] >= 0 ? '+' : '') . $r['offset_days'] . ' days')), ':i' => $r['id']]);
    }
}

function milestone_complete(int $mid, string $date, ?string $note = null): void
{
    $pdo = db();
    $m = $pdo->prepare('SELECT * FROM shipment_milestones WHERE id = :i'); $m->execute([':i' => $mid]); $m = $m->fetch();
    if (!$m) throw new RuntimeException('Milestone not found.');
    if ($m['status'] === 'completed') throw new RuntimeException('This milestone is already completed.');
    $s = shipment_get((int) $m['shipment_id']);
    if (in_array($s['status'], ['closed', 'cancelled'], true)) throw new RuntimeException('This job is ' . $s['status'] . '.');
    if ($date > app_today()) throw new RuntimeException('The actual date cannot be in the future.');
    // Dangerous goods cannot be handed to the carrier / depart without approval
    if (in_array($m['code'], ['CARRIER_HANDOVER', 'DEPARTED', 'LOADED'], true) && $s['is_dg'] && $s['dg_status'] !== 'approved') {
        throw new RuntimeException('This is a dangerous-goods shipment. The DG declaration must be approved before the cargo can be handed over or depart.');
    }
    $own = $pdo->inTransaction() ? false : $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE shipment_milestones SET status = 'completed', actual_date = :d, notes = COALESCE(:n, notes), completed_by = :u, delay_reason = NULL WHERE id = :i")
            ->execute([':d' => $date, ':n' => $note ?: null, ':u' => current_user()['id'] ?? null, ':i' => $mid]);
        task_done_by_key('ms:' . $mid);
        $sid = (int) $s['id'];
        $upd = [];
        switch ($m['code']) {
            case 'DEPARTED': $upd = ['atd' => $date, 'status' => 'in_transit']; break;
            case 'ARRIVED': $upd = ['ata' => $date, 'status' => 'arrived']; break;
            case 'DELIVERED': $upd = ['delivered_at' => $date, 'status' => 'delivered']; break;
            case 'CUSTOMS_CLEARED': case 'EXPORT_CUSTOMS': $upd = ['customs_status' => 'cleared']; break;
            default: if ($s['status'] === 'booked') $upd = ['status' => 'in_progress'];
        }
        if ($upd) {
            if (isset($upd['status']) && in_array($s['status'], ['delivered', 'in_transit', 'arrived'], true) && $upd['status'] === 'in_progress') unset($upd['status']);
            $set = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($upd)));
            if ($set) $pdo->prepare("UPDATE shipments SET $set WHERE id = :id")->execute($upd + ['id' => $sid]);
        }
        // Next pending milestone becomes the active one and gets a task
        $nx = $pdo->prepare("SELECT * FROM shipment_milestones WHERE shipment_id = :s AND status = 'pending' ORDER BY seq LIMIT 1"); $nx->execute([':s' => $sid]); $nx = $nx->fetch();
        if ($nx && !$pdo->query("SELECT COUNT(*) FROM shipment_milestones WHERE shipment_id = $sid AND status = 'in_progress'")->fetchColumn()) {
            $pdo->prepare("UPDATE shipment_milestones SET status = 'in_progress' WHERE id = :i")->execute([':i' => $nx['id']]);
            task_create($nx['title'] . ' · ' . $s['job_no'], null, $nx['expected_date'], $nx['responsible_user_id'] ?: null, dept_role((string) $nx['dept']), 'shipment', $sid, '/ops/shipment_view.php?id=' . $sid . '&tab=milestones', 'normal', 'ms:' . $nx['id']);
        }
        if ($m['customer_visible']) {
            notify(null, null, (int) $s['customer_id'], $s['job_no'] . ' · ' . $m['title'], 'Completed ' . fmt_date($date) . ($note ? ' — ' . $note : ''), '/portal/shipment.php?id=' . $sid, in_array($m['code'], ['DEPARTED', 'ARRIVED', 'DELIVERED'], true) ? 'success' : 'info');
        }
        if ($m['code'] === 'ARRIVED') {
            notify(null, 'customs', null, $s['job_no'] . ' has arrived', 'Start / continue the customs clearance.', '/ops/shipment_view.php?id=' . $sid . '&tab=customs', 'info', 'arr:' . $sid);
        }
        tracking_add($sid, $date . ' ' . date('H:i:s'), null, $m['title'] . ($note ? ' — ' . $note : ''), 'manual', (bool) $m['customer_visible']);
        log_activity('milestone_complete', $s['job_no'] . ' · ' . $m['title'] . ' completed ' . fmt_date($date), 'shipment', $sid);
        if ($own) $pdo->commit();
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function milestone_delay(int $mid, string $reason, ?string $newDate): void
{
    $pdo = db();
    if (trim($reason) === '') throw new RuntimeException('Give the reason for the delay.');
    $m = $pdo->prepare('SELECT m.*, s.job_no, s.customer_id FROM shipment_milestones m JOIN shipments s ON s.id = m.shipment_id WHERE m.id = :i'); $m->execute([':i' => $mid]); $m = $m->fetch();
    if (!$m || $m['status'] === 'completed') throw new RuntimeException('Milestone not found or already completed.');
    $pdo->prepare("UPDATE shipment_milestones SET status = 'delayed', delay_reason = :r, expected_date = COALESCE(:d, expected_date) WHERE id = :i")->execute([':r' => $reason, ':d' => $newDate ?: null, ':i' => $mid]);
    if ($m['customer_visible']) notify(null, null, (int) $m['customer_id'], $m['job_no'] . ' · delay: ' . $m['title'], $reason, '/portal/shipment.php?id=' . $m['shipment_id'], 'warning');
    log_activity('milestone_delay', $m['job_no'] . ' · ' . $m['title'] . ' delayed — ' . $reason, 'shipment', (int) $m['shipment_id']);
}

function tracking_add(int $sid, string $when, ?string $location, string $desc, string $source = 'manual', bool $visible = true): void
{
    db()->prepare('INSERT INTO tracking_events (shipment_id, event_time, location, description, source, customer_visible, created_by) VALUES (:s,:t,:l,:d,:src,:v,:u)')
        ->execute([':s' => $sid, ':t' => $when, ':l' => $location, ':d' => mb_substr($desc, 0, 250), ':src' => $source, ':v' => $visible ? 1 : 0, ':u' => current_user()['id'] ?? null]);
}

// ---------------------------------------------------------------------
// Shipment create / update
// ---------------------------------------------------------------------
/** Recalculate totals (pieces, weight, volume, volumetric & chargeable) on the shipment, from its package lines when present. */
function shipment_recalc_cargo(int $sid, bool $fromLines = true): void
{
    $pdo = db(); $s = shipment_get($sid);
    $pk = (int) $s['packages']; $kg = (float) $s['gross_kg']; $cbm = (float) $s['volume_cbm']; $vol = 0.0;
    if ($fromLines) {
        $r = $pdo->prepare('SELECT COUNT(*) n, COALESCE(SUM(pieces),0) p, COALESCE(SUM(weight_kg),0) w, COALESCE(SUM(volume_cbm),0) v, COALESCE(SUM(length_cm*width_cm*height_cm*pieces),0) vd FROM shipment_packages WHERE shipment_id = :s');
        $r->execute([':s' => $sid]); $r = $r->fetch();
        if ((int) $r['n'] > 0) { $pk = (int) $r['p']; $kg = (float) $r['w']; $cbm = (float) $r['v']; $vol = round((float) $r['vd'] / volumetric_divisor(), 2); }
    }
    if ($vol <= 0) $vol = volumetric_from_cbm($cbm);
    $ch = $s['mode'] === 'air' ? round(max($kg, $vol), 2) : chargeable_for($s['mode'], $s['shipment_type'], $kg, $cbm);
    $pdo->prepare('UPDATE shipments SET packages = :p, gross_kg = :k, volume_cbm = :c, volumetric_kg = :v, chargeable_kg = :ch WHERE id = :i')->execute([':p' => $pk, ':k' => $kg, ':c' => $cbm, ':v' => $vol, ':ch' => $ch, ':i' => $sid]);
}

/** Create a shipment (booking) with its workflow milestones. $d keys mirror the shipments columns. */
function shipment_create(array $d): int
{
    $pdo = db();
    foreach (['customer_id', 'direction', 'mode'] as $k) if (empty($d[$k])) throw new RuntimeException('Missing booking detail: ' . $k);
    $type = $d['shipment_type'] ?? ($d['mode'] === 'air' ? 'AIR' : ($d['mode'] === 'road' ? 'ROAD' : 'FCL'));
    $kg = (float) ($d['gross_kg'] ?? 0); $cbm = (float) ($d['volume_cbm'] ?? 0);
    $vol = volumetric_from_cbm($cbm);
    $ch = chargeable_for($d['mode'], $type, $kg, $cbm);
    $cust = $pdo->prepare('SELECT * FROM customers WHERE id = :i'); $cust->execute([':i' => $d['customer_id']]); $cust = $cust->fetch();
    if (!$cust) throw new RuntimeException('Customer not found.');
    if (!empty($cust['credit_hold'])) throw new RuntimeException($cust['name'] . ' is on credit hold (' . ($cust['hold_reason'] ?: 'no reason given') . '). An authorised person must release it under Credit & Collections before booking.');
    $u = current_user();
    $own = !$pdo->inTransaction() ? $pdo->beginTransaction() : false;
    try {
        $job = next_job_no($d['direction']);
        $isDg = !empty($d['is_dg']) ? 1 : 0;
        $cols = ['job_no' => $job, 'customer_id' => $d['customer_id'], 'quotation_id' => $d['quotation_id'] ?? null, 'direction' => $d['direction'], 'mode' => $d['mode'], 'shipment_type' => $type,
            'incoterm' => $d['incoterm'] ?? null, 'status' => 'booked',
            'shipper_name' => $d['shipper_name'] ?? ($d['direction'] === 'export' ? $cust['name'] : null), 'shipper_address' => $d['shipper_address'] ?? ($d['direction'] === 'export' ? $cust['address'] : null),
            'consignee_name' => $d['consignee_name'] ?? ($d['direction'] === 'import' ? $cust['name'] : null), 'consignee_address' => $d['consignee_address'] ?? ($d['direction'] === 'import' ? $cust['address'] : null),
            'notify_party' => $d['notify_party'] ?? null, 'origin_port_id' => $d['origin_port_id'] ?? null, 'dest_port_id' => $d['dest_port_id'] ?? null,
            'place_of_receipt' => $d['place_of_receipt'] ?? null, 'place_of_delivery' => $d['place_of_delivery'] ?? null, 'carrier_id' => $d['carrier_id'] ?? null, 'agent_id' => $d['agent_id'] ?? null,
            'vessel' => $d['vessel'] ?? null, 'voyage' => $d['voyage'] ?? null, 'flight_no' => $d['flight_no'] ?? null, 'booking_ref' => $d['booking_ref'] ?? null,
            'cargo_desc' => $d['cargo_desc'] ?? null, 'hs_code' => $d['hs_code'] ?? null, 'marks' => $d['marks'] ?? null, 'packages' => (int) ($d['packages'] ?? 0), 'package_type' => $d['package_type'] ?? 'Cartons',
            'gross_kg' => $kg, 'volume_cbm' => $cbm, 'volumetric_kg' => $vol, 'chargeable_kg' => $ch, 'declared_value' => $d['declared_value'] ?? null, 'declared_currency' => $d['declared_currency'] ?? 'USD',
            'is_dg' => $isDg, 'dg_class' => $d['dg_class'] ?? null, 'dg_un_no' => $d['dg_un_no'] ?? null, 'dg_packing_group' => $d['dg_packing_group'] ?? null, 'dg_shipping_name' => $d['dg_shipping_name'] ?? null,
            'dg_status' => $isDg ? 'pending' : 'n/a', 'cutoff_date' => $d['cutoff_date'] ?? null, 'etd' => $d['etd'] ?? null, 'eta' => $d['eta'] ?? null, 'delivery_due' => $d['delivery_due'] ?? null,
            'owner_id' => $d['owner_id'] ?? ($u['id'] ?? null), 'branch_id' => $d['branch_id'] ?? ($u['branch_id'] ?? $cust['branch_id']), 'notes' => $d['notes'] ?? null, 'created_by' => $u['id'] ?? null];
        if (!empty($d['created_at'])) $cols['created_at'] = $d['created_at'];
        $names = array_keys($cols);
        $pdo->prepare('INSERT INTO shipments (' . implode(',', $names) . ') VALUES (' . implode(',', array_map(fn($n) => ':' . $n, $names)) . ')')->execute($cols);
        $sid = (int) $pdo->lastInsertId();
        generate_milestones($sid);
        if ($isDg) approval_request('dg_shipment', 'shipment', $sid, 'Dangerous goods: ' . $job, trim(($d['dg_shipping_name'] ?? '') . ' · UN' . ($d['dg_un_no'] ?? '?') . ' · class ' . ($d['dg_class'] ?? '?')), '/ops/shipment_view.php?id=' . $sid);
        log_activity('shipment_create', "Created job $job for {$cust['name']} (" . strtoupper($d['direction']) . ' · ' . $type . ')', 'shipment', $sid);
        if ($own) $pdo->commit();
        return $sid;
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

// ---------------------------------------------------------------------
// Charges (the shipment cost sheet)
// ---------------------------------------------------------------------
function charge_tax_rate(?int $taxCodeId): float
{
    if (!$taxCodeId) return 0.0;
    $s = db()->prepare('SELECT rate FROM tax_codes WHERE id = :i'); $s->execute([':i' => $taxCodeId]);
    return (float) ($s->fetchColumn() ?: 0);
}

/**
 * Add or update a charge on a job. $d: charge_code_id, description, partner_id, qty, unit_price, currency, tax_code_id, is_disbursement, source.
 * Changing the selling amount of an approved charge requires $reason and is audited (who / when / old / new / why).
 */
function charge_save(int $sid, string $side, array $d, ?int $id = null, ?string $reason = null): int
{
    $pdo = db();
    $s = shipment_get($sid);
    if (!$s || in_array($s['status'], ['closed', 'cancelled'], true)) throw new RuntimeException('This job is ' . ($s['status'] ?? 'missing') . ' — charges can no longer be changed.');
    $code = null;
    if (!empty($d['charge_code_id'])) { $c = $pdo->prepare('SELECT * FROM charge_codes WHERE id = :i'); $c->execute([':i' => $d['charge_code_id']]); $code = $c->fetch() ?: null; }
    $desc = trim((string) ($d['description'] ?? '')) ?: ($code['name'] ?? '');
    if ($desc === '') throw new RuntimeException('Choose a charge or enter a description.');
    $qty = (float) ($d['qty'] ?? 1); $unit = (float) ($d['unit_price'] ?? 0);
    if ($qty <= 0) throw new RuntimeException('Quantity must be greater than zero.');
    if ($unit < 0) throw new RuntimeException('The rate cannot be negative.');
    $ccy = $d['currency'] ?? 'USD'; $rate = fx_rate($ccy);
    $amount = round2($qty * $unit); $base = round2($amount * $rate);
    $taxId = array_key_exists('tax_code_id', $d) ? ($d['tax_code_id'] ?: null) : ($code['tax_code_id'] ?? null);
    $taxRate = charge_tax_rate($taxId ? (int) $taxId : null);
    $disb = !empty($d['is_disbursement']) || ($code && $code['category'] === 'disbursement') ? 1 : 0;
    if ($disb) { $taxId = null; $taxRate = 0; }
    $partner = $side === 'buy' ? ($d['partner_id'] ?: null) : null;
    if ($id) {
        $old = $pdo->prepare('SELECT * FROM shipment_charges WHERE id = :i AND shipment_id = :s'); $old->execute([':i' => $id, ':s' => $sid]); $old = $old->fetch();
        if (!$old) throw new RuntimeException('Charge not found.');
        if (in_array($old['status'], ['invoiced', 'billed'], true)) throw new RuntimeException('This charge is already ' . $old['status'] . ' and can no longer be edited. Raise a credit note or adjust the supplier bill instead.');
        $changedAmount = abs((float) $old['amount'] - $amount) > 0.004 || $old['currency'] !== $ccy;
        if ($old['status'] === 'approved' && $changedAmount && trim((string) $reason) === '') throw new RuntimeException('This charge is already approved. Give a reason for changing it — the change is recorded in the audit log.');
        $pdo->prepare('UPDATE shipment_charges SET charge_code_id=:cc, description=:d, partner_id=:p, qty=:q, unit_price=:u, currency=:cu, exchange_rate=:r, amount=:a, amount_base=:ab, tax_code_id=:t, tax_rate=:tr, is_disbursement=:di, status=:st, approved_by=:ap, approved_at=:aa WHERE id=:i')
            ->execute([':cc' => $d['charge_code_id'] ?: null, ':d' => $desc, ':p' => $partner, ':q' => $qty, ':u' => $unit, ':cu' => $ccy, ':r' => $rate, ':a' => $amount, ':ab' => $base, ':t' => $taxId, ':tr' => $taxRate, ':di' => $disb,
                ':st' => $old['status'] === 'approved' && $changedAmount ? 'estimated' : $old['status'], ':ap' => $old['status'] === 'approved' && $changedAmount ? null : $old['approved_by'], ':aa' => $old['status'] === 'approved' && $changedAmount ? null : $old['approved_at'], ':i' => $id]);
        if ($changedAmount) {
            log_change($side === 'sell' ? 'sell_rate_change' : 'cost_change', ($side === 'sell' ? 'Selling charge' : 'Buying charge') . ' "' . $desc . '"', fmt_ccy($old['amount'], $old['currency']), fmt_ccy($amount, $ccy), 'shipment', $sid, $s['job_no'], $reason);
            if ($old['status'] === 'approved') flash('warning', 'The charge was changed and needs to be approved again before it can be invoiced.');
        }
        return $id;
    }
    $pdo->prepare('INSERT INTO shipment_charges (shipment_id, side, charge_code_id, description, partner_id, qty, unit_price, currency, exchange_rate, amount, amount_base, tax_code_id, tax_rate, is_disbursement, source, consol_cost_id, status, created_by)
        VALUES (:s,:sd,:cc,:d,:p,:q,:u,:cu,:r,:a,:ab,:t,:tr,:di,:src,:cci,\'estimated\',:cb)')
        ->execute([':s' => $sid, ':sd' => $side, ':cc' => $d['charge_code_id'] ?: null, ':d' => $desc, ':p' => $partner, ':q' => $qty, ':u' => $unit, ':cu' => $ccy, ':r' => $rate, ':a' => $amount, ':ab' => $base, ':t' => $taxId, ':tr' => $taxRate, ':di' => $disb,
            ':src' => $d['source'] ?? 'manual', ':cci' => $d['consol_cost_id'] ?? null, ':cb' => current_user()['id'] ?? null]);
    $nid = (int) $pdo->lastInsertId();
    log_activity('charge_add', $s['job_no'] . ' · ' . ($side === 'sell' ? 'Selling' : 'Buying') . ' charge ' . $desc . ' ' . fmt_ccy($amount, $ccy), 'shipment', $sid);
    return $nid;
}

function charge_delete(int $sid, int $id): void
{
    $pdo = db();
    $c = $pdo->prepare('SELECT * FROM shipment_charges WHERE id = :i AND shipment_id = :s'); $c->execute([':i' => $id, ':s' => $sid]); $c = $c->fetch();
    if (!$c) throw new RuntimeException('Charge not found.');
    if (in_array($c['status'], ['invoiced', 'billed'], true)) throw new RuntimeException('This charge is already ' . $c['status'] . ' and cannot be deleted.');
    $pdo->prepare('DELETE FROM shipment_charges WHERE id = :i')->execute([':i' => $id]);
    $s = shipment_get($sid);
    log_activity('charge_delete', $s['job_no'] . ' · removed ' . $c['side'] . ' charge ' . $c['description'] . ' ' . fmt_ccy($c['amount'], $c['currency']), 'shipment', $sid, 'Charge removed', fmt_ccy($c['amount'], $c['currency']), null);
}

function charges_approve(int $sid, ?int $id = null): int
{
    $st = db()->prepare("UPDATE shipment_charges SET status = 'approved', approved_by = :u, approved_at = NOW() WHERE shipment_id = :s AND side = 'sell' AND status = 'estimated'" . ($id ? ' AND id = :i' : ''));
    $p = [':u' => current_user()['id'], ':s' => $sid]; if ($id) $p[':i'] = $id;
    $st->execute($p);
    $n = $st->rowCount();
    if ($n) { $s = shipment_get($sid); log_activity('charges_approved', $s['job_no'] . ' · ' . $n . ' selling charge(s) approved for invoicing', 'shipment', $sid); }
    return $n;
}

/**
 * Job profitability. Disbursements (duty etc. paid on behalf of the customer) are shown separately and excluded from margin.
 * est_*: planned (quotation / expected); actual_cost: confirmed by supplier invoices; projected: best estimate today.
 */
function cost_sheet(int $sid): array
{
    $pdo = db();
    $r = $pdo->prepare("SELECT
        COALESCE(SUM(CASE WHEN side='sell' AND is_disbursement=0 AND status<>'void' THEN amount_base END),0) est_rev,
        COALESCE(SUM(CASE WHEN side='sell' AND is_disbursement=0 AND status='invoiced' THEN amount_base END),0) inv_rev,
        COALESCE(SUM(CASE WHEN side='sell' AND is_disbursement=0 AND status IN ('approved','invoiced') THEN amount_base END),0) appr_rev,
        COALESCE(SUM(CASE WHEN side='buy' AND is_disbursement=0 AND status<>'void' THEN amount_base END),0) est_cost,
        COALESCE(SUM(CASE WHEN side='buy' AND is_disbursement=0 AND status<>'void' THEN COALESCE(actual_base, amount_base) END),0) proj_cost,
        COALESCE(SUM(CASE WHEN side='buy' AND is_disbursement=0 AND status='billed' THEN actual_base END),0) actual_cost,
        COALESCE(SUM(CASE WHEN side='sell' AND is_disbursement=1 AND status<>'void' THEN amount_base END),0) disb_rev,
        COALESCE(SUM(CASE WHEN side='buy' AND is_disbursement=1 AND status<>'void' THEN COALESCE(actual_base, amount_base) END),0) disb_cost,
        SUM(side='buy' AND status='estimated' AND is_disbursement=0) unbilled_cost, SUM(side='sell' AND status='estimated') unapproved_rev, SUM(side='sell' AND status='approved') uninvoiced_rev
        FROM shipment_charges WHERE shipment_id = :s");
    $r->execute([':s' => $sid]); $r = array_map(fn($v) => (float) $v, $r->fetch());
    $ar = $pdo->prepare("SELECT COALESCE(SUM((total - paid - credited) * exchange_rate),0) FROM invoices WHERE shipment_id = :s AND status IN ('issued','partial')"); $ar->execute([':s' => $sid]);
    $ap = $pdo->prepare("SELECT COALESCE(SUM(l.amount * b.exchange_rate * (1 - b.paid / NULLIF(b.total,0))),0) FROM supplier_bill_lines l JOIN supplier_bills b ON b.id = l.bill_id WHERE l.shipment_id = :s AND b.status IN ('approved','partial','pending_review','disputed')"); $ap->execute([':s' => $sid]);
    $est_profit = $r['est_rev'] - $r['est_cost'];
    $proj_profit = $r['est_rev'] - $r['proj_cost'];
    $actual_profit = $r['inv_rev'] - $r['actual_cost'];
    $min = (float) setting('min_margin_pct', '10');
    $out = $r + ['est_profit' => $est_profit, 'est_margin' => $r['est_rev'] > 0 ? $est_profit / $r['est_rev'] * 100 : 0, 'proj_profit' => $proj_profit, 'proj_margin' => $r['est_rev'] > 0 ? $proj_profit / $r['est_rev'] * 100 : 0,
        'actual_profit' => $actual_profit, 'ar_outstanding' => round2((float) $ar->fetchColumn()), 'ap_outstanding' => round2((float) $ap->fetchColumn()), 'flags' => []];
    if ($r['est_rev'] > 0 && $out['proj_margin'] < 0) $out['flags'][] = ['bad', 'This job is projected to lose ' . format_money(abs($proj_profit)) . '.'];
    elseif ($r['est_rev'] > 0 && $out['proj_margin'] < $min) $out['flags'][] = ['warn', 'Projected margin ' . number_format($out['proj_margin'], 1) . '% is below the ' . $min . '% target.'];
    if ($r['proj_cost'] - $r['est_cost'] > 0.5 && $r['est_cost'] > 0) $out['flags'][] = ['warn', 'Actual / confirmed costs are ' . format_money($r['proj_cost'] - $r['est_cost']) . ' above the estimate.'];
    if ($r['est_rev'] <= 0) $out['flags'][] = ['info', 'No selling charges yet — add the charges to bill the customer.'];
    return $out;
}

// ---------------------------------------------------------------------
// Rates
// ---------------------------------------------------------------------
/** Customer-specific selling agreement for a lane, or null. */
function customer_agreement(?int $customerId, string $mode, ?int $origin, ?int $dest, ?string $equipment, ?int $chargeCodeId = null, ?string $date = null): ?array
{
    if (!$customerId) return null;
    $date = $date ?: app_today();
    $s = db()->prepare("SELECT * FROM customer_agreements WHERE customer_id = :c AND mode = :m AND (origin_port_id IS NULL OR origin_port_id = :o) AND (dest_port_id IS NULL OR dest_port_id = :d)
        AND (equipment IS NULL OR equipment = :e) AND " . ($chargeCodeId ? 'charge_code_id = :cc' : 'charge_code_id IS NULL') . " AND :dt BETWEEN valid_from AND valid_to
        ORDER BY (origin_port_id IS NOT NULL) + (dest_port_id IS NOT NULL) + (equipment IS NOT NULL) DESC, id DESC LIMIT 1");
    $p = [':c' => $customerId, ':m' => $mode, ':o' => $origin, ':d' => $dest, ':e' => $equipment, ':dt' => $date];
    if ($chargeCodeId) $p[':cc'] = $chargeCodeId;
    $s->execute($p);
    return $s->fetch() ?: null;
}

/** Buy / sell unit price of a rate for a quantity (applies weight breaks and customer agreement). */
function rate_effective(array $rate, float $qty, ?int $customerId = null, ?string $date = null): array
{
    $buy = (float) $rate['buy_rate']; $sell = (float) $rate['sell_rate']; $src = 'standard';
    $b = db()->prepare('SELECT * FROM rate_breaks WHERE rate_id = :r AND min_qty <= :q ORDER BY min_qty DESC LIMIT 1'); $b->execute([':r' => $rate['id'], ':q' => $qty]);
    if ($br = $b->fetch()) { $buy = (float) $br['buy_rate']; $sell = (float) $br['sell_rate']; $src = 'weight break ≥ ' . rtrim(rtrim($br['min_qty'], '0'), '.') . ' kg'; }
    $ag = customer_agreement($customerId, $rate['mode'], (int) $rate['origin_port_id'], (int) $rate['dest_port_id'], $rate['equipment'], null, $date);
    $agreed = false;
    if ($ag && $ag['currency'] === $rate['currency']) { $sell = (float) $ag['sell_rate']; $src = 'customer agreement'; $agreed = true; }
    return ['buy' => $buy, 'sell' => $sell, 'source' => $src, 'agreement' => $agreed, 'min_charge' => (float) $rate['min_charge']];
}

function rates_find(string $mode, ?int $origin, ?int $dest, ?string $equipment = null, ?string $date = null, bool $validOnly = true): array
{
    $date = $date ?: app_today();
    $sql = "SELECT r.*, p.name AS partner_name, po.name AS origin_name, po.code AS origin_code, pd.name AS dest_name, pd.code AS dest_code
        FROM rates r JOIN partners p ON p.id = r.partner_id JOIN ports po ON po.id = r.origin_port_id JOIN ports pd ON pd.id = r.dest_port_id
        WHERE r.is_active = 1 AND r.mode = :m" . ($origin ? ' AND r.origin_port_id = :o' : '') . ($dest ? ' AND r.dest_port_id = :d' : '') . ($equipment ? ' AND r.equipment = :e' : '')
        . ($validOnly ? ' AND :dt BETWEEN r.valid_from AND r.valid_to' : '') . ' ORDER BY r.buy_rate';
    $p = [':m' => $mode]; if ($origin) $p[':o'] = $origin; if ($dest) $p[':d'] = $dest; if ($equipment) $p[':e'] = $equipment; if ($validOnly) $p[':dt'] = $date;
    $s = db()->prepare($sql); $s->execute($p);
    return $s->fetchAll();
}

// ---------------------------------------------------------------------
// Quotations
// ---------------------------------------------------------------------
function quote_sections(): array { return ['freight' => 'Freight', 'origin' => 'Origin charges', 'destination' => 'Destination charges', 'customs' => 'Customs clearance', 'transport' => 'Transportation', 'other' => 'Other charges']; }

function quote_recalc(int $qid): void
{
    $pdo = db();
    $pdo->prepare('UPDATE quotation_lines SET buy_total = ROUND(qty * buy_unit, 2), sell_total = ROUND(qty * sell_unit, 2) WHERE quotation_id = :q')->execute([':q' => $qid]);
    $t = $pdo->prepare('SELECT COALESCE(SUM(buy_total),0) b, COALESCE(SUM(sell_total),0) s FROM quotation_lines WHERE quotation_id = :q'); $t->execute([':q' => $qid]); $t = $t->fetch();
    $m = (float) $t['s'] - (float) $t['b'];
    $pdo->prepare('UPDATE quotations SET total_buy = :b, total_sell = :s, margin = :m, margin_pct = :p WHERE id = :q')->execute([':b' => $t['b'], ':s' => $t['s'], ':m' => $m, ':p' => $t['s'] > 0 ? round($m / $t['s'] * 100, 2) : 0, ':q' => $qid]);
}

/** Save a quotation header + lines. $lines: [section, charge_code_id, description, basis, qty, buy_unit, sell_unit]. */
function quote_save(array $h, array $lines, ?int $id = null): int
{
    $pdo = db();
    if (empty($h['customer_id'])) throw new RuntimeException('Choose the customer.');
    $lines = array_values(array_filter($lines, fn($l) => trim((string) ($l['description'] ?? '')) !== '' && (float) ($l['qty'] ?? 0) > 0));
    if (!$lines) throw new RuntimeException('Add at least one charge line to the quotation.');
    $kg = (float) ($h['gross_kg'] ?? 0); $cbm = (float) ($h['volume_cbm'] ?? 0);
    $h['chargeable_kg'] = chargeable_for($h['mode'], $h['shipment_type'], $kg, $cbm);
    if (!$id && empty($h['parent_id']) && empty($h['created_at']) && !empty($h['rate_id'])) {
        $r = $pdo->prepare('SELECT valid_to FROM rates WHERE id = :i'); $r->execute([':i' => $h['rate_id']]); $validTo = $r->fetchColumn();
        if ($validTo && $validTo < app_today()) throw new RuntimeException('The selected rate expired on ' . fmt_date($validTo) . '. Choose a current rate.');
    }
    $own = !$pdo->inTransaction() ? $pdo->beginTransaction() : false;
    try {
        $cols = ['customer_id', 'lead_id', 'direction', 'mode', 'shipment_type', 'incoterm', 'origin_port_id', 'dest_port_id', 'carrier_id', 'rate_id', 'cargo_desc', 'packages', 'gross_kg', 'volume_cbm', 'chargeable_kg',
            'equipment_desc', 'is_dg', 'transit_days', 'currency', 'validity_date', 'payment_terms', 'notes'];
        $vals = []; foreach ($cols as $c) $vals[$c] = ($h[$c] ?? null) === '' ? null : ($h[$c] ?? null);
        $vals['is_dg'] = !empty($h['is_dg']) ? 1 : 0;
        if ($id) {
            $q = $pdo->prepare('SELECT status, quote_no FROM quotations WHERE id = :i'); $q->execute([':i' => $id]); $q = $q->fetch();
            if (!$q) throw new RuntimeException('Quotation not found.');
            if (!in_array($q['status'], ['draft', 'approved'], true)) throw new RuntimeException('Only draft quotations can be edited. Create a revision instead.');
            $pdo->prepare('UPDATE quotations SET ' . implode(', ', array_map(fn($c) => "$c = :$c", $cols)) . ', status = \'draft\' WHERE id = :id')->execute($vals + ['id' => $id]);
            $pdo->prepare('DELETE FROM quotation_lines WHERE quotation_id = :q')->execute([':q' => $id]);
            $no = $q['quote_no'];
        } else {
            $no = $h['quote_no'] ?? next_no('quote', 'QT');
            $vals += ['quote_no' => $no, 'revision' => $h['revision'] ?? 1, 'parent_id' => $h['parent_id'] ?? null, 'owner_id' => $h['owner_id'] ?? current_user()['id'] ?? null, 'branch_id' => $h['branch_id'] ?? current_user()['branch_id'] ?? null, 'created_by' => current_user()['id'] ?? null];
            if (!empty($h['created_at'])) $vals['created_at'] = $h['created_at'];
            $n = array_keys($vals);
            $pdo->prepare('INSERT INTO quotations (' . implode(',', $n) . ') VALUES (' . implode(',', array_map(fn($x) => ':' . $x, $n)) . ')')->execute($vals);
            $id = (int) $pdo->lastInsertId();
        }
        $ins = $pdo->prepare('INSERT INTO quotation_lines (quotation_id, section, charge_code_id, description, basis, qty, buy_unit, sell_unit, sort) VALUES (:q,:s,:c,:d,:b,:qt,:bu,:su,:o)');
        foreach ($lines as $i => $l) $ins->execute([':q' => $id, ':s' => $l['section'] ?? 'freight', ':c' => ($l['charge_code_id'] ?? '') ?: null, ':d' => mb_substr(trim($l['description']), 0, 200), ':b' => $l['basis'] ?? null, ':qt' => (float) $l['qty'], ':bu' => (float) ($l['buy_unit'] ?? 0), ':su' => (float) ($l['sell_unit'] ?? 0), ':o' => $i]);
        quote_recalc($id);
        if (!empty($h['lead_id'])) $pdo->prepare("UPDATE leads SET stage = 'quoted' WHERE id = :l AND stage IN ('new','qualified')")->execute([':l' => $h['lead_id']]);
        log_activity('quote_save', "Saved quotation $no", 'quotation', $id);
        if ($own) $pdo->commit();
        return $id;
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Does the quotation need manager approval before it can be sent (margin below target)? */
function quote_needs_approval(array $q): bool
{
    $rule = approval_rule('quote_margin');
    if (!$rule || !$rule['enabled']) return false;
    if (approval_status('quote_margin', 'quotation', (int) $q['id']) === 'approved') return false;
    return (float) $q['margin_pct'] < (float) $rule['threshold'];
}

function quote_revise(int $id): int
{
    $pdo = db();
    $q = $pdo->prepare('SELECT * FROM quotations WHERE id = :i'); $q->execute([':i' => $id]); $q = $q->fetch();
    if (!$q) throw new RuntimeException('Quotation not found.');
    if (in_array($q['status'], ['converted', 'revised', 'draft'], true)) throw new RuntimeException('This quotation cannot be revised in its current state.');
    $lines = $pdo->prepare('SELECT * FROM quotation_lines WHERE quotation_id = :i ORDER BY sort'); $lines->execute([':i' => $id]);
    $own = !$pdo->inTransaction() ? $pdo->beginTransaction() : false;
    try {
        $new = quote_save($q + ['quote_no' => $q['quote_no'], 'revision' => (int) $q['revision'] + 1, 'parent_id' => $q['id'], 'validity_date' => date('Y-m-d', strtotime(app_today() . ' +' . (int) setting('quote_validity_days', '14') . ' days'))], $lines->fetchAll());
        $pdo->prepare("UPDATE quotations SET status = 'revised' WHERE id = :i")->execute([':i' => $id]);
        log_activity('quote_revise', "Revised {$q['quote_no']} (Rev {$q['revision']} → " . ($q['revision'] + 1) . ')', 'quotation', $new);
        if ($own) $pdo->commit();
        return $new;
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function expire_quotes(): void
{
    static $done = false; if ($done) return; $done = true;
    db()->exec("UPDATE quotations SET status = 'expired' WHERE status IN ('sent','approved','draft') AND validity_date IS NOT NULL AND validity_date < '" . app_today() . "'");
}

/** Customer's receivable exposure in base currency. */
function customer_exposure(int $customerId): float
{
    $s = db()->prepare("SELECT COALESCE(SUM((total - paid - credited) * exchange_rate),0) FROM invoices WHERE customer_id = :c AND status IN ('issued','partial')"); $s->execute([':c' => $customerId]);
    $adv = db()->prepare('SELECT COALESCE(SUM((amount - allocated) * exchange_rate),0) FROM payments WHERE customer_id = :c'); $adv->execute([':c' => $customerId]);
    return round2((float) $s->fetchColumn() - (float) $adv->fetchColumn());
}

/** Convert an accepted quotation into a booking (shipment) — nothing is typed twice. */
function quote_convert(int $qid): int
{
    $pdo = db();
    $q = $pdo->prepare('SELECT * FROM quotations WHERE id = :i'); $q->execute([':i' => $qid]); $q = $q->fetch();
    if (!$q) throw new RuntimeException('Quotation not found.');
    if ($q['status'] === 'converted' && $q['shipment_id']) return (int) $q['shipment_id'];
    if (!in_array($q['status'], ['sent', 'accepted', 'approved'], true)) throw new RuntimeException('Only a sent or accepted quotation can be converted to a booking.');
    if (quote_needs_approval($q)) throw new RuntimeException('This quotation is below the minimum margin and has not been approved.');
    $cust = $pdo->prepare('SELECT * FROM customers WHERE id = :i'); $cust->execute([':i' => $q['customer_id']]); $cust = $cust->fetch();
    // credit control
    $rule = approval_rule('booking_credit');
    $limit = (float) $cust['credit_limit'];
    if ($rule && $rule['enabled'] && $limit > 0) {
        $newExposure = customer_exposure((int) $cust['id']) + (float) $q['total_sell'] * fx_rate($q['currency']);
        if ($newExposure > $limit && approval_status('booking_credit', 'quotation', $qid) !== 'approved') {
            approval_request('booking_credit', 'quotation', $qid, 'Credit limit exceeded: ' . $cust['name'], 'Exposure ' . format_money($newExposure) . ' vs limit ' . format_money($limit) . ' (booking from ' . $q['quote_no'] . ')', '/sales/quote_view.php?id=' . $qid);
            throw new RuntimeException('This booking would exceed ' . $cust['name'] . "'s credit limit. A manager approval was requested — convert the quotation again once it is approved.");
        }
    }
    $own = !$pdo->inTransaction() ? $pdo->beginTransaction() : false;
    try {
        $sid = shipment_create(['customer_id' => $q['customer_id'], 'quotation_id' => $qid, 'direction' => $q['direction'], 'mode' => $q['mode'], 'shipment_type' => $q['shipment_type'], 'incoterm' => $q['incoterm'],
            'origin_port_id' => $q['origin_port_id'], 'dest_port_id' => $q['dest_port_id'], 'carrier_id' => $q['carrier_id'], 'cargo_desc' => $q['cargo_desc'], 'packages' => $q['packages'] ?? 0,
            'gross_kg' => $q['gross_kg'], 'volume_cbm' => $q['volume_cbm'], 'is_dg' => $q['is_dg'], 'owner_id' => $q['owner_id'], 'branch_id' => $q['branch_id'] ?: ($cust['branch_id']),
            'etd' => null, 'eta' => null, 'notes' => 'Booked from quotation ' . $q['quote_no'] . ($q['revision'] > 1 ? ' Rev ' . $q['revision'] : '')]);
        $lines = $pdo->prepare('SELECT ql.*, cc.category FROM quotation_lines ql LEFT JOIN charge_codes cc ON cc.id = ql.charge_code_id WHERE ql.quotation_id = :q ORDER BY ql.sort'); $lines->execute([':q' => $qid]);
        foreach ($lines->fetchAll() as $l) {
            $base = ['charge_code_id' => $l['charge_code_id'], 'description' => $l['description'], 'qty' => $l['qty'], 'currency' => $q['currency'], 'source' => 'quotation'];
            if ((float) $l['sell_unit'] > 0) { $cid = charge_save($sid, 'sell', $base + ['unit_price' => $l['sell_unit']]); $pdo->prepare("UPDATE shipment_charges SET status = 'approved', approved_by = :u, approved_at = NOW() WHERE id = :i")->execute([':u' => current_user()['id'] ?? null, ':i' => $cid]); }
            if ((float) $l['buy_unit'] > 0) charge_save($sid, 'buy', $base + ['unit_price' => $l['buy_unit'], 'partner_id' => $l['section'] === 'freight' ? $q['carrier_id'] : null]);
        }
        $pdo->prepare("UPDATE quotations SET status = 'converted', shipment_id = :s, decided_at = COALESCE(decided_at, NOW()) WHERE id = :q")->execute([':s' => $sid, ':q' => $qid]);
        if ($q['lead_id']) $pdo->prepare("UPDATE leads SET stage = 'won' WHERE id = :l")->execute([':l' => $q['lead_id']]);
        $sh = shipment_get($sid);
        log_activity('quote_convert', "Quotation {$q['quote_no']} converted to booking {$sh['job_no']}", 'quotation', $qid);
        if ($own) $pdo->commit();
        return $sid;
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

// ---------------------------------------------------------------------
// Documents: requirements & missing-document alerts
// ---------------------------------------------------------------------
/** Required documents for the shipment that are not yet on file. Each: [doc_type, label, needed_by, due(bool)]. */
function missing_documents(array $s): array
{
    $pdo = db();
    $rq = $pdo->prepare("SELECT doc_type, needed_by FROM document_requirements WHERE is_active = 1 AND direction = :d AND mode IN (:m, 'all')"); $rq->execute([':d' => $s['direction'], ':m' => $s['mode']]);
    $have = $pdo->prepare("SELECT DISTINCT doc_type FROM documents WHERE shipment_id = :s AND status NOT IN ('void','draft')"); $have->execute([':s' => $s['id']]);
    $have = $have->fetchAll(PDO::FETCH_COLUMN);
    if ($s['is_dg']) { $rq2 = [['doc_type' => 'dg_declaration', 'needed_by' => 'booking']]; } else { $rq2 = []; }
    $out = []; $today = app_today(); $soon = date('Y-m-d', strtotime($today . ' +3 days'));
    foreach (array_merge($rq->fetchAll(), $rq2) as $r) {
        if (in_array($r['doc_type'], $have, true)) continue;
        $due = match ($r['needed_by']) {
            'booking' => true,
            'departure' => $s['etd'] && $s['etd'] <= $soon,
            'arrival' => $s['eta'] && $s['eta'] <= $soon,
            'clearance' => in_array($s['status'], ['arrived', 'delivered'], true) || ($s['eta'] && $s['eta'] <= $today),
            default => false,
        };
        $out[$r['doc_type']] = ['doc_type' => $r['doc_type'], 'label' => doc_types()[$r['doc_type']] ?? $r['doc_type'], 'needed_by' => $r['needed_by'], 'due' => (bool) $due];
    }
    return array_values($out);
}

// ---------------------------------------------------------------------
// Alerts shown in the bell menu (computed live; role-aware)
// ---------------------------------------------------------------------
function live_alerts(): array
{
    $pdo = db(); $out = []; $today = app_today();
    $cnt = fn(string $sql, array $p = []) => (function () use ($pdo, $sql, $p) { $s = $pdo->prepare($sql); $s->execute($p); return (int) $s->fetchColumn(); })();
    $add = function (string $ico, string $tone, int $n, string $title, string $sub, string $link) use (&$out) { if ($n > 0) $out[] = [$ico, $tone, str_replace('{n}', (string) $n, $title), $sub, $link, $n]; };
    $u = current_user(); $role = $u['role'] ?? '';
    $sp = []; $sc = shipment_scope($sp, 's');

    if (can('shipments.view')) {
        $add('alarm-clock', 'red', $cnt("SELECT COUNT(*) FROM shipments s WHERE s.status IN ('booked','in_progress') AND s.etd < :t AND s.atd IS NULL $sc", [':t' => $today] + $sp), '{n} shipment(s) missed expected departure', 'Update the ETD or record the departure', '/ops/shipments.php?filter=missed_etd');
        $add('alarm-clock', 'amber', $cnt("SELECT COUNT(DISTINCT s.id) FROM shipment_milestones m JOIN shipments s ON s.id = m.shipment_id WHERE m.status = 'delayed' AND s.status NOT IN ('closed','cancelled') $sc", $sp), '{n} shipment(s) have delayed milestones', 'Review delay reasons and inform customers', '/ops/tracking.php?filter=delayed');
        $add('package-check', 'blue', $cnt("SELECT COUNT(*) FROM shipments s WHERE s.ata = :t $sc", [':t' => $today] + $sp), '{n} shipment(s) arrived today', 'Start clearance and delivery planning', '/ops/shipments.php?filter=arrived');
        $add('truck', 'red', $cnt("SELECT COUNT(*) FROM shipments s WHERE s.delivery_due < :t AND s.status IN ('arrived','in_transit','in_progress') $sc", [':t' => $today] + $sp), '{n} delivery(ies) overdue', 'Deliveries past their due date', '/ops/shipments.php?filter=overdue_delivery');
    }
    if (can('customs.view')) {
        $add('shield-alert', 'amber', $cnt("SELECT COUNT(*) FROM customs_clearances c JOIN shipments s ON s.id = c.shipment_id WHERE c.status NOT IN ('released','cargo_released','cancelled') AND s.ata IS NOT NULL AND s.ata <= :d $sc", [':d' => date('Y-m-d', strtotime($today . ' -3 days'))] + $sp), '{n} clearance(s) pending 3+ days after arrival', 'Chase customs / missing documents', '/customs/clearances.php?filter=pending');
    }
    if (can('shipments.view')) {
        $n = 0; $st = $pdo->prepare("SELECT s.* FROM shipments s WHERE s.status IN ('booked','in_progress','in_transit','arrived') $sc ORDER BY s.id DESC LIMIT 150"); $st->execute($sp);
        foreach ($st->fetchAll() as $s) { foreach (missing_documents($s) as $m) { if ($m['due']) { $n++; break; } } }
        $add('file-warning', 'amber', $n, '{n} shipment(s) with missing documents', 'Required documents not yet on file', '/docs/documents.php?filter=missing');
    }
    if (can('containers.manage') || can('shipments.view')) {
        $add('timer', 'red', $cnt("SELECT COUNT(*) FROM containers WHERE status NOT IN ('empty_returned') AND discharge_date IS NOT NULL AND gate_out_date IS NULL AND DATEDIFF(DATE_ADD(discharge_date, INTERVAL free_days_demurrage DAY), :t) <= 2", [':t' => $today]), '{n} container(s) near demurrage', 'Free time expiring — collect the container', '/ops/demurrage.php');
    }
    if (can('quotes.view')) {
        $add('file-clock', 'amber', $cnt("SELECT COUNT(*) FROM quotations WHERE status = 'sent' AND validity_date BETWEEN :t AND DATE_ADD(:t2, INTERVAL 3 DAY)", [':t' => $today, ':t2' => $today]), '{n} quotation(s) expire within 3 days', 'Follow up with the customer', '/sales/quotations.php?status=sent');
    }
    if (can('crm.view')) {
        $add('phone-call', 'blue', $cnt("SELECT COUNT(*) FROM tasks WHERE status = 'open' AND entity_type = 'lead' AND due_date <= :t AND (assigned_user_id = :u OR assigned_user_id IS NULL)", [':t' => $today, ':u' => (int) $u['id']]), '{n} lead follow-up(s) due', 'Call or email the prospect', '/tasks.php');
    }
    if (can('invoices.view')) {
        $add('hand-coins', 'red', $cnt("SELECT COUNT(*) FROM invoices WHERE status IN ('issued','partial') AND due_date < :t", [':t' => $today]), '{n} overdue customer invoice(s)', 'Follow up on collections', '/finance/invoices.php?filter=overdue');
    }
    if (can('bills.manage')) {
        $add('file-clock', 'amber', $cnt("SELECT COUNT(*) FROM supplier_bills WHERE status IN ('approved','partial') AND due_date <= DATE_ADD(:t, INTERVAL 3 DAY)", [':t' => $today]), '{n} supplier bill(s) due within 3 days', 'Schedule payment', '/finance/bills.php?filter=due');
        $add('scale', 'amber', $cnt("SELECT COUNT(*) FROM supplier_bills WHERE status IN ('pending_review','disputed') AND variance_flag = 1"), '{n} supplier bill(s) differ from expected cost', 'Review the variance', '/finance/bills.php?status=pending_review');
    }
    if (can('fleet.manage')) {
        $n = $cnt("SELECT COUNT(*) FROM vehicles WHERE status <> 'inactive' AND (insurance_expiry <= DATE_ADD(:t, INTERVAL 30 DAY) OR licence_expiry <= DATE_ADD(:t2, INTERVAL 30 DAY))", [':t' => $today, ':t2' => $today])
            + $cnt("SELECT COUNT(*) FROM drivers WHERE status <> 'inactive' AND licence_expiry <= DATE_ADD(:t, INTERVAL 30 DAY)", [':t' => $today]);
        $add('car', 'amber', $n, '{n} vehicle / driver document(s) expiring', 'Insurance, revenue licence or driving licence', '/transport/vehicles.php?filter=expiring');
    }
    // approvals for my role
    $ap = $cnt("SELECT COUNT(*) FROM approvals WHERE status = 'pending' AND (approver_role = :r OR :r2 = 'owner')", [':r' => $role, ':r2' => $role]);
    $add('shield-check', 'purple', $ap, '{n} approval(s) waiting for you', 'Quotations, DG shipments, supplier variances and more', '/approvals.php');
    $tk = $cnt("SELECT COUNT(*) FROM tasks WHERE status = 'open' AND due_date < :t AND (assigned_user_id = :u OR (assigned_user_id IS NULL AND assigned_role = :r))", [':t' => $today, ':u' => (int) $u['id'], ':r' => $role]);
    $add('list-checks', 'red', $tk, '{n} overdue task(s)', 'Tasks past their due date', '/tasks.php?filter=overdue');
    return $out;
}

/** Shipments an executive should look at today (used by dashboards). */
function delayed_shipments(int $limit = 8): array
{
    $p = []; $sc = shipment_scope($p, 's');
    $st = db()->prepare("SELECT s.*, c.name AS customer_name, po.name AS origin_name, pd.name AS dest_name FROM shipments s JOIN customers c ON c.id = s.customer_id LEFT JOIN ports po ON po.id = s.origin_port_id LEFT JOIN ports pd ON pd.id = s.dest_port_id
        WHERE s.status NOT IN ('closed','cancelled','delivered') AND (
            (s.status IN ('booked','in_progress') AND s.etd < :t AND s.atd IS NULL) OR (s.status = 'in_transit' AND s.eta < :t2) OR (s.delivery_due < :t3)
            OR EXISTS (SELECT 1 FROM shipment_milestones m WHERE m.shipment_id = s.id AND m.status = 'delayed')) $sc ORDER BY COALESCE(s.eta, s.etd) LIMIT $limit");
    $st->execute([':t' => app_today(), ':t2' => app_today(), ':t3' => app_today()] + $p);
    return $st->fetchAll();
}

/** Sub-select with revenue / cost per shipment in base currency (disbursements excluded). Join: LEFT JOIN {sub} pf ON pf.shipment_id = s.id */
function job_profit_sub(): string
{
    return "(SELECT c.shipment_id, SUM(CASE WHEN c.side='sell' AND c.is_disbursement=0 AND c.status<>'void' THEN c.amount_base ELSE 0 END) AS rev,
        SUM(CASE WHEN c.side='buy' AND c.is_disbursement=0 AND c.status<>'void' THEN COALESCE(c.actual_base, c.amount_base) ELSE 0 END) AS cost,
        SUM(CASE WHEN c.side='buy' AND c.is_disbursement=0 AND c.status='billed' THEN 1 ELSE 0 END) AS billed_n,
        SUM(CASE WHEN c.side='sell' AND c.status IN ('estimated','approved') THEN 1 ELSE 0 END) AS uninvoiced_n
        FROM shipment_charges c GROUP BY c.shipment_id)";
}

/** Date filter helper for shipments created within a period (uses created_at). */
function created_between(array $period, array &$params, string $col = 's.created_at'): string
{
    $params[':_f'] = $period['from'] . ' 00:00:00'; $params[':_t'] = date('Y-m-d', strtotime($period['to'] . ' +1 day')) . ' 00:00:00';
    return " AND $col >= :_f AND $col < :_t";
}

/** Quantity a rate is priced on, from the cargo summary. */
function rate_quantity(string $basis, array $cargo): float
{
    return match ($basis) {
        'container' => max(1, (float) ($cargo['containers'] ?? 1)),
        'cbm' => max(0.01, max((float) ($cargo['cbm'] ?? 0), (float) ($cargo['kg'] ?? 0) / 1000)),
        'kg' => max(1, (float) ($cargo['chargeable'] ?? $cargo['kg'] ?? 0)),
        'package' => max(1, (float) ($cargo['packages'] ?? 1)),
        default => 1.0,
    };
}

/**
 * Turn a rate (plus its surcharges) into quotation lines for the given cargo.
 * Each line: section, charge_code_id, description, basis, qty, buy_unit, sell_unit, currency. Minimum charges are honoured.
 * The sell price honours weight breaks and the customer's pricing agreement.
 */
function rate_quote_lines(array $rate, array $cargo, ?int $customerId = null): array
{
    $pdo = db();
    $qty = rate_quantity($rate['basis'], $cargo);
    $eff = rate_effective($rate, $qty, $customerId);
    $code = ['sea' => ((($rate['equipment'] ?? '') === 'LCL') ? 'FRT-LCL' : 'FRT-OCN'), 'air' => 'FRT-AIR', 'road' => 'FRT-ROAD'][$rate['mode']] ?? 'FRT-OCN';
    $cid = $pdo->prepare('SELECT id, name FROM charge_codes WHERE code = :c'); $cid->execute([':c' => $code]); $cc = $cid->fetch();
    $lines = [];
    $buy = $eff['buy']; $sell = $eff['sell'];
    if ($eff['min_charge'] > 0 && $qty * $sell < $eff['min_charge']) { $sell = $eff['min_charge'] / max($qty, 0.0001); }
    if ($eff['min_charge'] > 0 && $qty * $buy < $eff['min_charge'] * 0.85) { $buy = ($eff['min_charge'] * 0.85) / max($qty, 0.0001); }
    $lines[] = ['section' => 'freight', 'charge_code_id' => $cc['id'] ?? null, 'description' => ($cc['name'] ?? 'Freight') . ' — ' . ($rate['origin_code'] ?? '') . ' → ' . ($rate['dest_code'] ?? '') . ($rate['equipment'] ? ' (' . $rate['equipment'] . ')' : ''),
        'basis' => $rate['basis'], 'qty' => round($qty, 3), 'buy_unit' => round($buy, 4), 'sell_unit' => round($sell, 4), 'agreement' => $eff['agreement']];
    $sc = $pdo->prepare('SELECT s.*, c.name AS cname, c.category FROM rate_surcharges s JOIN charge_codes c ON c.id = s.charge_code_id WHERE s.rate_id = :r ORDER BY s.id'); $sc->execute([':r' => $rate['id']]);
    foreach ($sc->fetchAll() as $s) {
        $q = $s['basis'] === 'percent' ? 1.0 : rate_quantity($s['basis'], $cargo);
        $bu = (float) $s['buy_amount']; $su = (float) $s['sell_amount'];
        if ($s['basis'] === 'percent') { $bu = round($buy * $qty * $bu / 100, 2); $su = round($sell * $qty * $su / 100, 2); }
        $lines[] = ['section' => $s['side'], 'charge_code_id' => $s['charge_code_id'], 'description' => $s['cname'], 'basis' => $s['basis'] === 'percent' ? 'shipment' : $s['basis'], 'qty' => round($q, 3), 'buy_unit' => $bu, 'sell_unit' => $su, 'agreement' => false];
    }
    return $lines;
}

/** Closure checklist for a job: [ok(bool), items[ [ok, text] ]]. */
function close_checklist(int $sid): array
{
    $pdo = db(); $s = shipment_get($sid); $items = [];
    $items[] = [in_array($s['status'], ['delivered', 'closed']), 'Cargo delivered to the consignee'];
    $un = (int) $pdo->query("SELECT COUNT(*) FROM shipment_charges WHERE shipment_id = $sid AND side = 'sell' AND status IN ('estimated','approved')")->fetchColumn();
    $items[] = [$un === 0, $un === 0 ? 'All selling charges are invoiced' : "$un selling charge(s) not invoiced yet"];
    $ub = (int) $pdo->query("SELECT COUNT(*) FROM shipment_charges WHERE shipment_id = $sid AND side = 'buy' AND status = 'estimated'")->fetchColumn();
    $items[] = [$ub === 0, $ub === 0 ? 'All buying charges are matched to supplier bills' : "$ub buying charge(s) still waiting for a supplier bill"];
    $open = (int) $pdo->query("SELECT COUNT(*) FROM supplier_bills b WHERE b.status IN ('pending_review','disputed') AND EXISTS (SELECT 1 FROM supplier_bill_lines l WHERE l.bill_id = b.id AND l.shipment_id = $sid)")->fetchColumn();
    $items[] = [$open === 0, $open === 0 ? 'No supplier bills in review' : "$open supplier bill(s) still in review"];
    $ar = (int) $pdo->query("SELECT COUNT(*) FROM invoices WHERE shipment_id = $sid AND status = 'draft'")->fetchColumn();
    $items[] = [$ar === 0, $ar === 0 ? 'No draft invoices' : "$ar draft invoice(s) to issue"];
    $md = count(array_filter(missing_documents($s), fn($m) => true));
    $items[] = [$md === 0, $md === 0 ? 'All required documents are on file' : "$md required document(s) missing"];
    $hard = $items[0][0] && $items[1][0] && $items[3][0] && $items[4][0];
    return ['hard_ok' => $hard, 'items' => $items, 'unbilled_costs' => $ub];
}

function shipment_close(int $sid, bool $acceptUnbilled = false): void
{
    $pdo = db(); $s = shipment_get($sid);
    if (!$s || in_array($s['status'], ['closed', 'cancelled'])) throw new RuntimeException('This job is already ' . ($s['status'] ?? 'missing') . '.');
    $c = close_checklist($sid);
    if (!$c['hard_ok']) throw new RuntimeException('The job cannot be closed yet: ' . implode('; ', array_map(fn($i) => $i[1], array_filter($c['items'], fn($i) => !$i[0] && !str_contains($i[1], 'documents') && !str_contains($i[1], 'waiting')))) . '.');
    if ($c['unbilled_costs'] > 0 && !$acceptUnbilled) throw new RuntimeException('Some buying charges have no supplier bill yet. Tick “close anyway” to accept the estimates as final.');
    $cs = cost_sheet($sid);
    $rule = approval_rule('job_close_loss');
    if ($rule && $rule['enabled'] && $cs['est_rev'] > 0 && $cs['proj_margin'] < (float) $rule['threshold'] && approval_status('job_close_loss', 'shipment', $sid) !== 'approved') {
        approval_request('job_close_loss', 'shipment', $sid, 'Close loss-making job ' . $s['job_no'], 'Projected margin ' . number_format($cs['proj_margin'], 1) . '% (' . format_money($cs['proj_profit']) . ')', '/ops/shipment_view.php?id=' . $sid . '&tab=charges');
        throw new RuntimeException('This job has a negative margin. A manager approval was requested — close it once approved.');
    }
    $pdo->prepare("UPDATE shipments SET status = 'closed', closed_at = NOW() WHERE id = :i")->execute([':i' => $sid]);
    $pdo->prepare("UPDATE shipment_milestones SET status = 'completed', actual_date = COALESCE(actual_date, :d), completed_by = :u WHERE shipment_id = :s AND code IN ('INVOICED','JOB_CLOSED') AND status <> 'completed'")->execute([':d' => app_today(), ':u' => current_user()['id'] ?? null, ':s' => $sid]);
    $pdo->prepare("UPDATE tasks SET status = 'done', completed_at = NOW() WHERE entity_type = 'shipment' AND entity_id = :i AND status = 'open'")->execute([':i' => $sid]);
    log_activity('shipment_close', $s['job_no'] . ' closed · profit ' . format_money($cs['proj_profit']) . ' (' . number_format($cs['proj_margin'], 1) . '%)', 'shipment', $sid);
}

function shipment_cancel(int $sid, string $reason): void
{
    $pdo = db(); $s = shipment_get($sid);
    if (!$s || in_array($s['status'], ['closed', 'cancelled', 'delivered'])) throw new RuntimeException('This job cannot be cancelled.');
    if (trim($reason) === '') throw new RuntimeException('Give the reason for cancelling.');
    if ((int) $pdo->query("SELECT COUNT(*) FROM shipment_charges WHERE shipment_id = $sid AND status IN ('invoiced','billed')")->fetchColumn()) throw new RuntimeException('Invoiced or billed charges exist — credit the invoices / reverse the bills before cancelling.');
    $pdo->prepare("UPDATE shipments SET status = 'cancelled', notes = CONCAT(COALESCE(notes,''), :n) WHERE id = :i")->execute([':n' => ' [Cancelled: ' . $reason . ']', ':i' => $sid]);
    $pdo->prepare("UPDATE shipment_charges SET status = 'void' WHERE shipment_id = :i")->execute([':i' => $sid]);
    $pdo->prepare("UPDATE tasks SET status = 'cancelled' WHERE entity_type = 'shipment' AND entity_id = :i AND status = 'open'")->execute([':i' => $sid]);
    log_change('shipment_cancel', 'Job status', $s['status'], 'cancelled', 'shipment', $sid, $s['job_no'], $reason);
}

function customs_statuses(): array
{
    return ['docs_pending' => 'Documents pending', 'docs_checked' => 'Documents checked', 'declaration_prepared' => 'Declaration prepared', 'submitted' => 'Submitted to Customs', 'query' => 'Customs query', 'examination' => 'Examination',
        'duty_assessed' => 'Duty & tax assessed', 'released' => 'Customs released', 'cargo_released' => 'Cargo released from terminal', 'cancelled' => 'Cancelled'];
}

/** Create the clearance record for a job, with a document checklist pre-filled from what is already on file. */
function customs_create(int $sid, ?int $brokerId = null): int
{
    $pdo = db(); $s = shipment_get($sid);
    if (!$s) throw new RuntimeException('Shipment not found.');
    $ex = $pdo->prepare("SELECT id FROM customs_clearances WHERE shipment_id = :s AND status <> 'cancelled' LIMIT 1"); $ex->execute([':s' => $sid]);
    if ($id = $ex->fetchColumn()) return (int) $id;
    $no = next_no('clearance', 'CLR');
    $pdo->prepare('INSERT INTO customs_clearances (clr_no, shipment_id, clr_type, broker_id, hs_code, customs_value, value_currency, assigned_to, created_by) VALUES (:n,:s,:t,:b,:h,:v,:c,:a,:u)')
        ->execute([':n' => $no, ':s' => $sid, ':t' => $s['direction'], ':b' => $brokerId, ':h' => $s['hs_code'], ':v' => $s['declared_value'], ':c' => $s['declared_currency'] ?: 'USD', ':a' => null, ':u' => current_user()['id'] ?? null]);
    $id = (int) $pdo->lastInsertId();
    $docs = $s['direction'] === 'import'
        ? ['commercial_invoice', 'packing_list', $s['mode'] === 'air' ? 'hawb' : 'bl_copy', 'certificate_of_origin', 'import_licence', 'delivery_order']
        : ['commercial_invoice', 'packing_list', 'shipping_instruction', 'certificate_of_origin'];
    $have = $pdo->prepare("SELECT DISTINCT doc_type FROM documents WHERE shipment_id = :s AND status NOT IN ('void','draft')"); $have->execute([':s' => $sid]); $have = $have->fetchAll(PDO::FETCH_COLUMN);
    foreach ($docs as $d) $pdo->prepare('INSERT INTO customs_checklist (clearance_id, doc_type, item_status) VALUES (:c,:d,:s)')->execute([':c' => $id, ':d' => $d, ':s' => in_array($d, $have) ? 'received' : (in_array($d, ['certificate_of_origin', 'import_licence']) ? 'not_required' : 'missing')]);
    $pdo->prepare('INSERT INTO customs_log (clearance_id, status, note, user_id) VALUES (:c, \'docs_pending\', \'Clearance record created\', :u)')->execute([':c' => $id, ':u' => current_user()['id'] ?? null]);
    $pdo->prepare("UPDATE shipments SET customs_status = 'in_progress' WHERE id = :i AND customs_status = 'not_started'")->execute([':i' => $sid]);
    task_create('Customs clearance ' . $no . ' · ' . $s['job_no'], 'Collect and check documents, prepare the declaration.', $s['eta'] ?: null, null, 'customs', 'customs', $id, '/customs/clearance_view.php?id=' . $id, 'normal', 'clr:' . $id);
    log_activity('customs_create', "Clearance $no opened for {$s['job_no']}", 'shipment', $sid);
    return $id;
}
