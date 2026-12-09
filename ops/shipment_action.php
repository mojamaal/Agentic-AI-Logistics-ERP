<?php
/** POST handler for every action on a shipment job file. Redirects back to the relevant tab. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('shipments.view');
require_post(); verify_csrf();
$pdo = db(); $sid = input_int($_POST, 'sid'); $s = shipment_require($sid); $a = input($_POST, 'action'); $tab = input($_POST, 'tab', 'overview'); $me = current_user();
$need = function (string $perm) { if (!can($perm)) deny_access(); };
try {
    switch ($a) {
        case 'ms_complete': $need('shipments.milestones'); milestone_complete(input_int($_POST, 'mid'), input_date($_POST, 'date', app_today()), input($_POST, 'note') ?: null); flash('success', 'Milestone completed.'); break;
        case 'ms_delay': $need('shipments.milestones'); milestone_delay(input_int($_POST, 'mid'), input($_POST, 'reason'), input_date($_POST, 'new_date')); flash('warning', 'Delay recorded; the customer was notified.'); break;
        case 'ms_assign': $need('shipments.milestones'); $pdo->prepare('UPDATE shipment_milestones SET responsible_user_id = :u WHERE id = :m AND shipment_id = :s')->execute([':u' => input_int($_POST, 'user_id') ?: null, ':m' => input_int($_POST, 'mid'), ':s' => $sid]); flash('success', 'Responsible employee updated.'); break;
        case 'tracking_add':
            $need('shipments.milestones'); $d = input($_POST, 'desc'); if ($d === '') throw new RuntimeException('Describe the tracking event.');
            tracking_add($sid, (input_date($_POST, 'date', app_today())) . ' ' . (input($_POST, 'time') ?: date('H:i')) . ':00', input($_POST, 'location') ?: null, $d, 'manual', isset($_POST['visible']));
            flash('success', 'Tracking event added.'); break;
        case 'schedule':
            $need('shipments.edit');
            $f = ['etd' => input_date($_POST, 'etd'), 'eta' => input_date($_POST, 'eta'), 'vessel' => input($_POST, 'vessel') ?: null, 'voyage' => input($_POST, 'voyage') ?: null, 'flight_no' => input($_POST, 'flight_no') ?: null, 'booking_ref' => input($_POST, 'booking_ref') ?: null,
                'master_doc_no' => input($_POST, 'master_doc_no') ?: null, 'house_doc_no' => input($_POST, 'house_doc_no') ?: null, 'carrier_id' => input_int($_POST, 'carrier_id') ?: null, 'cutoff_date' => input_date($_POST, 'cutoff_date'), 'delivery_due' => input_date($_POST, 'delivery_due'), 'agent_id' => input_int($_POST, 'agent_id') ?: null];
            if ($f['etd'] && $f['eta'] && $f['eta'] < $f['etd']) throw new RuntimeException('The ETA cannot be before the ETD.');
            foreach (['etd', 'eta', 'carrier_id', 'booking_ref', 'master_doc_no', 'house_doc_no'] as $k) if ((string) $s[$k] !== (string) ($f[$k] ?? '')) log_change('shipment_update', $k, $s[$k], $f[$k], 'shipment', $sid, $s['job_no']);
            $pdo->prepare('UPDATE shipments SET ' . implode(', ', array_map(fn($k) => "$k = :$k", array_keys($f))) . ' WHERE id = :id')->execute($f + ['id' => $sid]);
            if ((string) $s['etd'] !== (string) $f['etd'] || (string) $s['eta'] !== (string) $f['eta']) { reschedule_milestones($sid); if ($f['etd'] && $s['etd'] && $f['etd'] > $s['etd']) notify(null, null, (int) $s['customer_id'], $s['job_no'] . ' · schedule updated', 'New ETD ' . fmt_date($f['etd']) . ($f['eta'] ? ', ETA ' . fmt_date($f['eta']) : ''), '/portal/shipment.php?id=' . $sid, 'warning'); }
            flash('success', 'Schedule & carrier details updated.'); break;
        case 'air_status':
            $need('shipments.milestones');
            $pdo->prepare('UPDATE shipments SET cargo_accepted = :a, security_status = :s WHERE id = :i')->execute([':a' => input($_POST, 'cargo_accepted', 'pending'), ':s' => input($_POST, 'security_status', 'pending'), ':i' => $sid]);
            log_activity('air_status', $s['job_no'] . ' · cargo acceptance ' . input($_POST, 'cargo_accepted') . ', security ' . input($_POST, 'security_status'), 'shipment', $sid); flash('success', 'Air cargo status updated.'); break;
        case 'charge_save':
            $need('charges.edit'); $side = input($_POST, 'side') === 'buy' ? 'buy' : 'sell';
            if ($side === 'sell' && !can('charges.edit')) deny_access();
            charge_save($sid, $side, ['charge_code_id' => input_int($_POST, 'charge_code_id') ?: null, 'description' => input($_POST, 'description'), 'partner_id' => input_int($_POST, 'partner_id') ?: null, 'qty' => input_float($_POST, 'qty', 1), 'unit_price' => input_float($_POST, 'unit_price'),
                'currency' => input($_POST, 'currency', 'USD'), 'is_disbursement' => isset($_POST['is_disbursement'])], input_int($_POST, 'cid') ?: null, input($_POST, 'reason') ?: null);
            flash('success', 'Charge saved.'); break;
        case 'charge_delete': $need('charges.edit'); charge_delete($sid, input_int($_POST, 'cid')); flash('success', 'Charge removed.'); break;
        case 'charges_approve': $need('charges.approve'); $n = charges_approve($sid, input_int($_POST, 'cid') ?: null); flash($n ? 'success' : 'info', $n ? "$n selling charge(s) approved — ready to invoice." : 'Nothing to approve.'); break;
        case 'pkg_add':
            $need('shipments.edit'); $pcs = max(1, input_int($_POST, 'pieces', 1)); $l = input_float($_POST, 'length'); $w = input_float($_POST, 'width'); $h = input_float($_POST, 'height'); $kg = input_float($_POST, 'weight');
            if ($kg <= 0) throw new RuntimeException('Enter the weight of the package line.');
            $cbm = input_float($_POST, 'cbm') ?: round($l * $w * $h * $pcs / 1000000, 3);
            $pdo->prepare('INSERT INTO shipment_packages (shipment_id, pieces, package_type, length_cm, width_cm, height_cm, weight_kg, volume_cbm, description) VALUES (:s,:p,:t,:l,:w,:h,:k,:c,:d)')->execute([':s' => $sid, ':p' => $pcs, ':t' => input($_POST, 'ptype') ?: null, ':l' => $l ?: null, ':w' => $w ?: null, ':h' => $h ?: null, ':k' => $kg, ':c' => $cbm, ':d' => input($_POST, 'pdesc') ?: null]);
            shipment_recalc_cargo($sid); log_activity('cargo_update', $s['job_no'] . ' · package line added (' . $pcs . ' pcs, ' . $kg . ' kg)', 'shipment', $sid); flash('success', 'Package line added — totals and chargeable weight recalculated.'); break;
        case 'pkg_del': $need('shipments.edit'); $pdo->prepare('DELETE FROM shipment_packages WHERE id = :i AND shipment_id = :s')->execute([':i' => input_int($_POST, 'pid'), ':s' => $sid]); shipment_recalc_cargo($sid); flash('success', 'Package line removed.'); break;
        case 'container_add':
            $need('containers.manage'); $no = strtoupper(preg_replace('/\s+/', '', input($_POST, 'container_no'))); if ($no === '') throw new RuntimeException('Enter the container number.');
            if (!preg_match('/^[A-Z]{4}\d{6,7}$/', $no)) throw new RuntimeException('Container numbers look like MSKU1234567 (4 letters + 6–7 digits).');
            $c = $pdo->prepare('SELECT * FROM containers WHERE container_no = :n'); $c->execute([':n' => $no]); $c = $c->fetch();
            if (!$c) { $pdo->prepare('INSERT INTO containers (container_no, type_code, line_id, seal_no, status, location) VALUES (:n,:t,:l,:s,\'booked\',:loc)')->execute([':n' => $no, ':t' => input($_POST, 'type_code', '40HC'), ':l' => $s['carrier_id'], ':s' => input($_POST, 'seal_no') ?: null, ':loc' => $s['origin_name']]); $cid = (int) $pdo->lastInsertId(); }
            else { $cid = (int) $c['id']; if (input($_POST, 'seal_no')) $pdo->prepare('UPDATE containers SET seal_no = :s WHERE id = :i')->execute([':s' => input($_POST, 'seal_no'), ':i' => $cid]); }
            $pdo->prepare('INSERT INTO shipment_containers (shipment_id, container_id, packages, weight_kg, volume_cbm) VALUES (:s,:c,:p,:w,:v) ON DUPLICATE KEY UPDATE packages = VALUES(packages), weight_kg = VALUES(weight_kg), volume_cbm = VALUES(volume_cbm)')
                ->execute([':s' => $sid, ':c' => $cid, ':p' => input_int($_POST, 'packages') ?: $s['packages'], ':w' => input_float($_POST, 'weight_kg') ?: $s['gross_kg'], ':v' => input_float($_POST, 'volume_cbm') ?: $s['volume_cbm']]);
            log_activity('container_assign', $s['job_no'] . ' · container ' . $no . ' allocated', 'shipment', $sid); flash('success', "Container $no allocated to this job."); break;
        case 'container_remove': $need('containers.manage'); $pdo->prepare('DELETE FROM shipment_containers WHERE shipment_id = :s AND container_id = :c')->execute([':s' => $sid, ':c' => input_int($_POST, 'container_id')]); flash('success', 'Container removed from the job.'); break;
        case 'doc_generate': $need('docs.manage'); $did = doc_generate($sid, input($_POST, 'doc_type')); flash('success', 'Document generated from the shipment — review and adjust the fields.'); redirect('/docs/doc_view.php?id=' . $did);
        case 'doc_upload':
            $need('docs.manage'); $up = save_upload($_FILES['file'] ?? null, 'docs/' . $sid); if ($up === null) throw new RuntimeException('Choose a file to upload.'); if (is_string($up)) throw new RuntimeException($up);
            doc_upload($sid, input($_POST, 'doc_type', 'other'), $up, input($_POST, 'title'), input($_POST, 'doc_no') ?: null, input_date($_POST, 'expiry'), isset($_POST['visible']), 'staff', input_int($_POST, 'replace') ?: null); flash('success', 'Document uploaded.'); break;
        case 'dg_decide':
            $need('shipments.dg_approve'); $ap = $pdo->prepare("SELECT id FROM approvals WHERE rule_key = 'dg_shipment' AND entity_id = :i AND status = 'pending' ORDER BY id DESC LIMIT 1"); $ap->execute([':i' => $sid]); $apId = (int) $ap->fetchColumn();
            if ($apId) approval_decide($apId, input($_POST, 'decision') === 'approve', input($_POST, 'note')); else { $pdo->prepare('UPDATE shipments SET dg_status = :d WHERE id = :i')->execute([':d' => input($_POST, 'decision') === 'approve' ? 'approved' : 'rejected', ':i' => $sid]); }
            flash('success', 'Dangerous goods decision recorded.'); break;
        case 'customs_create': $need('customs.manage'); $cid = customs_create($sid, input_int($_POST, 'broker_id') ?: null); redirect('/customs/clearance_view.php?id=' . $cid);
        case 'insurance_add':
            $need('claims.manage'); $val = input_float($_POST, 'insured_value'); if ($val <= 0) throw new RuntimeException('Enter the insured value.');
            $prem = input_float($_POST, 'premium') ?: round($val * input_float($_POST, 'rate_pct', 0.35) / 100, 2);
            $pdo->prepare('INSERT INTO cargo_insurance (policy_no, shipment_id, insurer_id, insured_value, currency, premium, coverage_type, coverage_from, coverage_to, status, created_by) VALUES (:p,:s,:i,:v,:c,:pr,:t,:f,:to,\'active\',:u)')
                ->execute([':p' => input($_POST, 'policy_no') ?: next_no('policy', 'POL'), ':s' => $sid, ':i' => input_int($_POST, 'insurer_id') ?: null, ':v' => $val, ':c' => input($_POST, 'currency', 'USD'), ':pr' => $prem, ':t' => input($_POST, 'coverage_type') ?: 'All risks (ICC A)', ':f' => input_date($_POST, 'from', app_today()), ':to' => input_date($_POST, 'to', $s['eta'] ? date('Y-m-d', strtotime($s['eta'] . ' +60 days')) : null), ':u' => $me['id']]);
            log_activity('insurance_add', $s['job_no'] . ' · cargo insurance ' . fmt_ccy($val, input($_POST, 'currency', 'USD')), 'shipment', $sid); flash('success', 'Insurance policy recorded.'); break;
        case 'handover':
            $need('shipments.edit'); $b = input_int($_POST, 'branch_id'); if (!$b) throw new RuntimeException('Choose the branch.');
            $pdo->prepare('UPDATE shipments SET dest_branch_id = :b WHERE id = :i')->execute([':b' => $b, ':i' => $sid]); $bn = $pdo->query('SELECT name FROM branches WHERE id = ' . $b)->fetchColumn();
            notify(null, 'operations', null, 'Job ' . $s['job_no'] . ' handed over to ' . $bn, 'Inter-branch coordination: ' . ($s['origin_name'] ?? '') . ' → ' . ($s['dest_name'] ?? ''), '/ops/shipment_view.php?id=' . $sid);
            log_activity('branch_handover', $s['job_no'] . ' handed over to branch ' . $bn, 'shipment', $sid); flash('success', 'Job shared with ' . $bn . ' for inter-branch coordination.'); break;
        case 'owner': $need('shipments.edit'); $o = input_int($_POST, 'owner_id'); log_change('shipment_owner', 'Job owner', user_name((int) $s['owner_id']), user_name($o), 'shipment', $sid, $s['job_no']); $pdo->prepare('UPDATE shipments SET owner_id = :o WHERE id = :i')->execute([':o' => $o, ':i' => $sid]); flash('success', 'Job owner changed.'); break;
        case 'close': $need('shipments.close'); shipment_close($sid, isset($_POST['accept_unbilled'])); flash('success', 'Job closed.'); break;
        case 'cancel': $need('shipments.cancel'); shipment_cancel($sid, input($_POST, 'reason')); flash('info', 'Job cancelled.'); break;
        default: throw new RuntimeException('Unknown action.');
    }
} catch (RuntimeException $e) { flash('error', $e->getMessage()); }
redirect('/ops/shipment_view.php?id=' . $sid . '&tab=' . urlencode($tab));
