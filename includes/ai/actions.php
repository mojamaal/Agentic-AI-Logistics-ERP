<?php
/**
 * Action tools. Each has a preview (validates and describes exactly what will happen; changes nothing)
 * and a run (does it, through the same functions the ERP screens use).
 */

function ai_draft(string $kind, array $d): int
{
    return q_insert('message_drafts', $d + ['kind' => $kind, 'created_by' => me_id()]);
}

function ai_draft_preview(string $title, ?string $to, string $subject, string $body, array $args): array
{
    return ['title' => $title, 'rows' => [['To', $to ?: '(no e-mail on file)'], ['Subject', $subject], ['Message', $body]], 'warnings' => [], 'args' => $args];
}

function ai_reminder_text(array $c): array
{
    $inv = q_all("SELECT invoice_no, due_date, currency, total - paid - credited bal FROM invoices WHERE customer_id = ? AND status IN ('issued','partial') AND due_date < ? ORDER BY due_date", [$c['id'], app_today()]);
    need((bool) $inv, $c['name'] . ' has no overdue invoices.');
    $lines = implode("\n", array_map(fn($i) => "  • {$i['invoice_no']} — " . fmt_ccy($i['bal'], $i['currency']) . ', due ' . fmt_date($i['due_date']), $inv));
    return ['subject' => 'Payment reminder — ' . count($inv) . ' overdue invoice(s)', 'body' => "Dear " . ($c['contact_person'] ?: 'Sir / Madam') . ",\n\nOur records show the following invoices are past their due date:\n$lines\n\nPlease arrange payment, or let us know the expected date. If you have already paid, kindly share the reference.\n\nThank you,\n" . current_user()['full_name'] . "\n" . setting('company_name')];
}

/** Rate + cargo → quotation header and lines, ready for quote_save(). */
function ai_quote_from(array $a): array
{
    $c = ai_customer($a['customer']);
    $mode = strtolower($a['mode'] ?? 'sea');
    $cargo = ai_cargo(['mode' => $mode] + $a);
    if (!empty($a['rate_id'])) {
        $rate = q_row('SELECT r.*, p.name partner_name, po.code origin_code, pd.code dest_code FROM rates r JOIN partners p ON p.id = r.partner_id JOIN ports po ON po.id = r.origin_port_id JOIN ports pd ON pd.id = r.dest_port_id WHERE r.id = ?', [(int) $a['rate_id']]);
        need((bool) $rate, 'Rate not found.');
    } else {
        need(!empty($a['origin']) && !empty($a['destination']), 'Give the origin and destination.');
        $r = ai_rate_options($a['origin'], $a['destination'], $mode, $a['equipment'] ?? null, $cargo, (int) $c['id']);
        need((bool) $r['options'], 'No valid rate is on file for this lane.');
        $rate = q_row('SELECT r.*, p.name partner_name, po.code origin_code, pd.code dest_code FROM rates r JOIN partners p ON p.id = r.partner_id JOIN ports po ON po.id = r.origin_port_id JOIN ports pd ON pd.id = r.dest_port_id WHERE r.id = ?', [$r['options'][0]['rate_id']]);
    }
    need($rate['valid_to'] >= app_today() && $rate['is_active'], 'That rate has expired on ' . fmt_date($rate['valid_to']) . '. Choose a current rate.');
    $mode = $rate['mode'];
    $dest = q_row('SELECT country FROM ports WHERE id = ?', [$rate['dest_port_id']]);
    $lines = rate_quote_lines($rate, $cargo, (int) $c['id']);
    $type = $mode === 'air' ? 'AIR' : ($mode === 'road' ? 'ROAD' : ($rate['equipment'] === 'LCL' ? 'LCL' : 'FCL'));
    $head = ['customer_id' => $c['id'], 'direction' => ($dest['country'] ?? '') === 'Sri Lanka' ? 'import' : 'export', 'mode' => $mode, 'shipment_type' => $type, 'incoterm' => $a['incoterm'] ?? null,
        'origin_port_id' => $rate['origin_port_id'], 'dest_port_id' => $rate['dest_port_id'], 'carrier_id' => $rate['partner_id'], 'rate_id' => $rate['id'], 'cargo_desc' => $a['cargo'] ?? null, 'packages' => (int) ($a['packages'] ?? 0),
        'gross_kg' => $cargo['kg'], 'volume_cbm' => $cargo['cbm'], 'equipment_desc' => $type === 'FCL' ? $cargo['containers'] . ' x ' . $rate['equipment'] : $rate['equipment'], 'transit_days' => $rate['transit_days'], 'currency' => $rate['currency'],
        'validity_date' => min($rate['valid_to'], day_add(app_today(), (int) setting('quote_validity_days', '14'))), 'payment_terms' => $c['payment_terms_days'] . ' days'];
    $buy = 0; $sell = 0;
    foreach ($lines as $l) { $buy += $l['qty'] * $l['buy_unit']; $sell += $l['qty'] * $l['sell_unit']; }
    return ['customer' => $c, 'rate' => $rate, 'head' => $head, 'lines' => $lines, 'buy' => $buy, 'sell' => $sell, 'margin' => $sell > 0 ? ($sell - $buy) / $sell * 100 : 0];
}

/** Document fields compared with the job record: [field, on document, on job, matches]. */
function ai_compare_document(array $s, array $a): array
{
    $map = ['packages' => 'Packages', 'gross_kg' => 'Gross weight (kg)', 'volume_cbm' => 'Volume (CBM)', 'shipper_name' => 'Shipper', 'consignee_name' => 'Consignee', 'notify_party' => 'Notify party', 'master_doc_no' => 'Master B/L / AWB', 'house_doc_no' => 'House B/L / AWB', 'vessel' => 'Vessel', 'voyage' => 'Voyage', 'flight_no' => 'Flight', 'hs_code' => 'HS code (as written)'];
    $out = [];
    foreach ($map as $k => $label) {
        if (!isset($a[$k]) || $a[$k] === '') continue;
        $job = (string) ($s[$k] ?? '');
        $same = is_numeric($a[$k]) && is_numeric($job) ? abs((float) $a[$k] - (float) $job) < 0.01 : mb_strtolower(trim((string) $a[$k])) === mb_strtolower(trim($job));
        $out[] = [$k, $label, (string) $a[$k], $job === '' ? '—' : $job, $same];
    }
    return $out;
}

function ai_action_tools(): array
{
    $dated = fn(?string $d, string $default) => $d && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : $default;

    return [
        'create_task' => ai_act('tracking', 'tasks.view', 'safe', 'Preparing a task', 'Create a follow-up or investigation task.', ['title*' => 's|', 'description' => 's|', 'due_date' => 's|YYYY-MM-DD', 'role' => 's|sales, operations, documentation, customs, transport, warehouse, accountant, ops_manager', 'ref' => 's|Job number', 'priority' => 's|low, normal, high'],
            function ($a) use ($dated) {
                $s = !empty($a['ref']) ? ai_find_shipment($a['ref']) : null;
                return ['title' => 'Task: ' . $a['title'], 'rows' => array_values(array_filter([['Due', fmt_date($dated($a['due_date'] ?? null, app_today()))], ['Assigned to', !empty($a['role']) ? role_label($a['role']) : current_user()['full_name']], $s ? ['Job', $s['job_no']] : null, !empty($a['description']) ? ['Details', $a['description']] : null])), 'args' => $a];
            },
            function ($a) use ($dated) {
                $s = !empty($a['ref']) ? ai_find_shipment($a['ref']) : null;
                $role = !empty($a['role']) && in_array($a['role'], ['sales', 'sales_manager', 'operations', 'ops_manager', 'documentation', 'customs', 'transport', 'warehouse', 'accountant'], true) ? $a['role'] : null;
                $id = task_create($a['title'], $a['description'] ?? null, $dated($a['due_date'] ?? null, app_today()), $role ? null : me_id(), $role, $s ? 'shipment' : null, $s ? (int) $s['id'] : null, $s ? ai_job_link((int) $s['id']) : '/tasks.php', in_array($a['priority'] ?? '', ['low', 'high'], true) ? $a['priority'] : 'normal');
                return ['message' => 'Task created.', 'link' => '/tasks.php', 'undo' => ['type' => 'task', 'ids' => [$id]]];
            }),

        'remember' => ai_act('bi', 'ai.use', 'safe', 'Saving that to memory', 'Remember a lasting preference or fact the user asks you to keep.', ['fact*' => 's|One short sentence'],
            fn($a) => ['title' => 'Remember this', 'rows' => [['Note', $a['fact']]], 'args' => $a],
            function ($a) { $id = q_insert('ai_memory', ['user_id' => me_id(), 'kind' => 'fact', 'content' => mb_substr($a['fact'], 0, 690)]); return ['message' => 'I will remember that.', 'undo' => ['type' => 'fact', 'ids' => [$id]]]; }),

        'draft_customer_update' => ai_act('tracking', 'shipments.view', 'safe', 'Drafting a customer update', 'Draft (not send) a shipment update to the customer. State only verified facts.', ['ref*' => 's|Job number', 'message*' => 's|The update in plain words, without greeting or sign-off'],
            function ($a) {
                $s = ai_find_shipment($a['ref']);
                $body = "Dear Sir / Madam,\n\nUpdate on your shipment {$s['job_no']} ({$s['origin_name']} → {$s['dest_name']}):\n\n{$a['message']}\n\nKind regards,\n" . current_user()['full_name'] . "\n" . setting('company_name');
                return ai_draft_preview('Draft update to ' . $s['customer_name'], $s['customer_email'], "Shipment update · {$s['job_no']}", $body, $a + ['_body' => $body]);
            },
            function ($a) {
                $s = ai_find_shipment($a['ref']);
                $id = ai_draft('customer_update', ['customer_id' => $s['customer_id'], 'shipment_id' => $s['id'], 'to_email' => $s['customer_email'], 'subject' => "Shipment update · {$s['job_no']}", 'body' => $a['_body']]);
                return ['message' => 'Draft saved. Review and send it from Outbox.', 'link' => '/ai/outbox.php', 'undo' => ['type' => 'draft', 'ids' => [$id]]];
            }),

        'draft_payment_reminder' => ai_act('finance', ['invoices.view', 'finance.view'], 'safe', 'Drafting a payment reminder', 'Draft (not send) a collection reminder listing the customer\'s overdue invoices.', ['customer*' => 's|'],
            function ($a) { $c = ai_customer($a['customer']); $t = ai_reminder_text($c); return ai_draft_preview('Payment reminder to ' . $c['name'], $c['billing_email'] ?: $c['email'], $t['subject'], $t['body'], $a); },
            function ($a) {
                $c = ai_customer($a['customer']); $t = ai_reminder_text($c);
                $id = ai_draft('payment_reminder', ['customer_id' => $c['id'], 'to_email' => $c['billing_email'] ?: $c['email'], 'subject' => $t['subject'], 'body' => $t['body']]);
                return ['message' => 'Reminder drafted. Review and send it from Outbox.', 'link' => '/ai/outbox.php', 'undo' => ['type' => 'draft', 'ids' => [$id]]];
            }),

        'request_agent_rates' => ai_act('agent', ['rates.view', 'partners.view'], 'safe', 'Preparing rate requests', 'Draft rate requests to overseas agents / carriers for a lane.', ['origin*' => 's|', 'destination*' => 's|', 'cargo*' => 's|Cargo, equipment, weight, volume, ready date', 'agent' => 's|One agent or carrier name; otherwise agents in the origin country'],
            function ($a) {
                $to = !empty($a['agent']) ? [ai_find('partners', $a['agent'])] : null;
                if (!$to) {
                    $country = q_val('SELECT country FROM ports WHERE name LIKE ? OR code = ? LIMIT 1', ['%' . $a['origin'] . '%', $a['origin']]);
                    $to = q_all("SELECT * FROM partners WHERE is_active = 1 AND partner_type = 'agent' AND country = ?", [$country]) ?: q_all("SELECT * FROM partners WHERE is_active = 1 AND partner_type = 'agent' LIMIT 3");
                }
                need((bool) $to, 'No overseas agent is on file.');
                $body = "Hello,\n\nPlease quote your best rate with transit time, free days, local charges and validity for:\n\nLane: {$a['origin']} → {$a['destination']}\nCargo: {$a['cargo']}\n\nThank you,\n" . current_user()['full_name'] . "\n" . setting('company_name');
                return ['title' => 'Rate request to ' . count($to) . ' partner(s)', 'rows' => [['To', implode(', ', array_column($to, 'name'))], ['Message', $body]], 'args' => $a + ['_ids' => array_column($to, 'id'), '_body' => $body]];
            },
            function ($a) {
                $ids = [];
                foreach ($a['_ids'] as $pid) { $p = q_row('SELECT email FROM partners WHERE id = ?', [$pid]); $ids[] = ai_draft('rate_request', ['partner_id' => $pid, 'to_email' => $p['email'] ?? null, 'subject' => "Rate request: {$a['origin']} → {$a['destination']}", 'body' => $a['_body']]); }
                return ['message' => count($ids) . ' rate request(s) drafted in Outbox.', 'link' => '/ai/outbox.php', 'undo' => ['type' => 'draft', 'ids' => $ids]];
            }),

        'draft_pre_alert' => ai_act('agent', ['shipments.view', 'docs.manage'], 'safe', 'Preparing a pre-alert', 'Draft a pre-alert to the overseas agent of a job.', ['ref*' => 's|Job number'],
            function ($a) {
                $s = ai_find_shipment($a['ref']); need((bool) $s['agent_id'], 'No overseas agent is set on this job.');
                $agent = q_row('SELECT * FROM partners WHERE id = ?', [$s['agent_id']]);
                $docs = q_all("SELECT title FROM documents WHERE shipment_id = ? AND status IN ('approved','issued','received')", [$s['id']]);
                $body = "Pre-alert · {$s['job_no']}\n\nShipper: {$s['shipper_name']}\nConsignee: {$s['consignee_name']}\nRoute: {$s['origin_name']} → {$s['dest_name']}\nVessel / flight: " . trim("{$s['vessel']} {$s['voyage']} {$s['flight_no']}") . "\nETD: " . fmt_date($s['etd']) . "   ETA: " . fmt_date($s['eta']) . "\nMaster: {$s['master_doc_no']}   House: {$s['house_doc_no']}\nCargo: {$s['cargo_desc']} — {$s['packages']} pkgs, {$s['gross_kg']} kg, {$s['volume_cbm']} CBM\nDocuments on file: " . (implode(', ', array_column($docs, 'title')) ?: 'none yet') . "\n\nPlease confirm receipt and your handling plan.\n\n" . current_user()['full_name'] . "\n" . setting('company_name');
                $p = ai_draft_preview('Pre-alert to ' . $agent['name'], $agent['email'], "Pre-alert {$s['job_no']} — {$s['origin_name']} → {$s['dest_name']}", $body, $a + ['_body' => $body]);
                if (!$docs) $p['warnings'] = ['No approved documents are on file yet.'];
                return $p;
            },
            function ($a) {
                $s = ai_find_shipment($a['ref']);
                $id = ai_draft('pre_alert', ['partner_id' => $s['agent_id'], 'shipment_id' => $s['id'], 'to_email' => q_val('SELECT email FROM partners WHERE id = ?', [$s['agent_id']]), 'subject' => "Pre-alert {$s['job_no']} — {$s['origin_name']} → {$s['dest_name']}", 'body' => $a['_body']]);
                return ['message' => 'Pre-alert drafted in Outbox.', 'link' => '/ai/outbox.php', 'undo' => ['type' => 'draft', 'ids' => [$id]]];
            }),

        'request_missing_documents' => ai_act('documentation', 'docs.view', 'safe', 'Preparing a document request', 'Draft a request to the customer for the missing documents of a job and add a follow-up task.', ['ref*' => 's|Job number'],
            function ($a) {
                $s = ai_find_shipment($a['ref']); $m = array_column(missing_documents($s), 'label'); need((bool) $m, 'No required documents are missing on this job.');
                $body = "Dear Sir / Madam,\n\nTo avoid delays on shipment {$s['job_no']} please send us:\n  • " . implode("\n  • ", $m) . "\n\nYou can upload them in the customer portal.\n\nThank you,\n" . current_user()['full_name'] . "\n" . setting('company_name');
                return ai_draft_preview('Ask ' . $s['customer_name'] . ' for ' . count($m) . ' document(s)', $s['customer_email'], "Documents needed · {$s['job_no']}", $body, $a + ['_body' => $body]);
            },
            function ($a) {
                $s = ai_find_shipment($a['ref']);
                $id = ai_draft('document_request', ['customer_id' => $s['customer_id'], 'shipment_id' => $s['id'], 'to_email' => $s['customer_email'], 'subject' => "Documents needed · {$s['job_no']}", 'body' => $a['_body']]);
                task_create('Collect missing documents · ' . $s['job_no'], null, day_add(app_today(), 1), null, 'documentation', 'shipment', (int) $s['id'], ai_job_link((int) $s['id'], 'documents'), 'high', 'aidoc:' . $s['id']);
                return ['message' => 'Request drafted and a follow-up task added.', 'link' => '/ai/outbox.php', 'undo' => ['type' => 'draft', 'ids' => [$id]]];
            }),

        'create_lead' => ai_act('sales', 'crm.edit', 'routine', 'Preparing a new enquiry', 'Record a new enquiry / lead from details the user gave or pasted (e-mail, message).', ['company*' => 's|', 'contact' => 's|', 'email' => 's|', 'phone' => 's|', 'mode' => 's|sea, air, road', 'direction' => 's|import or export', 'origin' => 's|', 'destination' => 's|', 'cargo' => 's|', 'weight_kg' => 'n|', 'volume_cbm' => 'n|'],
            function ($a) {
                $rows = []; foreach (['company' => 'Company', 'contact' => 'Contact', 'email' => 'E-mail', 'phone' => 'Phone', 'mode' => 'Mode', 'direction' => 'Direction', 'origin' => 'Origin', 'destination' => 'Destination', 'cargo' => 'Cargo', 'weight_kg' => 'Weight kg', 'volume_cbm' => 'CBM'] as $k => $l) if (!empty($a[$k])) $rows[] = [$l, (string) $a[$k]];
                $dup = q_val("SELECT lead_no FROM leads WHERE company_name = ? AND stage NOT IN ('won','lost') LIMIT 1", [$a['company']]);
                return ['title' => 'New enquiry: ' . $a['company'], 'rows' => $rows, 'warnings' => $dup ? ["There is already an open lead ($dup) for this company."] : [], 'args' => $a];
            },
            function ($a) {
                $port = function (?string $t, string $m) { if (!$t) return null; try { return (int) ai_port($t, $m)['id']; } catch (RuntimeException) { return null; } };
                $mode = in_array($a['mode'] ?? '', ['sea', 'air', 'road'], true) ? $a['mode'] : 'sea';
                $no = next_no('lead', 'LD');
                $id = q_insert('leads', ['lead_no' => $no, 'customer_id' => q_val('SELECT id FROM customers WHERE name = ?', [$a['company']]), 'company_name' => $a['company'], 'contact_person' => $a['contact'] ?? null, 'email' => $a['email'] ?? null, 'phone' => $a['phone'] ?? null, 'source' => 'AI copilot',
                    'direction' => ($a['direction'] ?? '') === 'export' ? 'export' : 'import', 'mode' => $mode, 'origin_port_id' => $port($a['origin'] ?? null, $mode), 'dest_port_id' => $port($a['destination'] ?? null, $mode), 'cargo_desc' => $a['cargo'] ?? null,
                    'est_weight_kg' => $a['weight_kg'] ?? null, 'est_cbm' => $a['volume_cbm'] ?? null, 'stage' => 'new', 'owner_id' => me_id(), 'branch_id' => current_user()['branch_id'] ?? null]);
                task_create('Follow up with ' . $a['company'], "Enquiry $no", day_add(app_today(), 2), me_id(), null, 'lead', $id, '/crm/lead_view.php?id=' . $id, 'normal', 'lead:' . $id . ':first');
                log_activity('lead_create', "Lead $no created by AI copilot", 'lead', $id);
                return ['message' => "Enquiry $no recorded.", 'link' => '/crm/lead_view.php?id=' . $id, 'undo' => ['type' => 'lead', 'ids' => [$id]]];
            }),

        'create_quotation' => ai_act('pricing', 'quotes.create', 'routine', 'Pricing a draft quotation', 'Create a DRAFT quotation from a current rate. Never sends it.', ['customer*' => 's|', 'rate_id' => 'i|From compare_rates', 'origin' => 's|', 'destination' => 's|', 'mode' => 's|', 'equipment' => 's|', 'containers' => 'i|', 'weight_kg' => 'n|', 'volume_cbm' => 'n|', 'packages' => 'i|', 'cargo' => 's|', 'incoterm' => 's|'],
            function ($a) {
                $q = ai_quote_from($a); $min = (float) setting('min_margin_pct', '10'); $c = $q['customer'];
                $warn = [];
                if ($q['margin'] < $min) $warn[] = 'Margin ' . number_format($q['margin'], 1) . "% is below the $min% minimum — manager approval will be needed before sending.";
                if ($c['credit_hold']) $warn[] = 'This customer is on credit hold: ' . $c['hold_reason'];
                return ['title' => 'Draft quotation for ' . $c['name'], 'rows' => [['Carrier', $q['rate']['partner_name']], ['Lane', $q['rate']['origin_code'] . ' → ' . $q['rate']['dest_code']], ['Selling', fmt_ccy($q['sell'], $q['head']['currency'])], ['Cost', fmt_ccy($q['buy'], $q['head']['currency'])], ['Margin', number_format($q['margin'], 1) . '%'], ['Valid until', fmt_date($q['head']['validity_date'])]],
                    'table' => ['head' => ['Charge', 'Qty', 'Sell'], 'rows' => array_map(fn($l) => [$l['description'], (string) $l['qty'], number_format($l['qty'] * $l['sell_unit'], 2)], $q['lines'])], 'warnings' => $warn, 'args' => $a + ['_rate' => (int) $q['rate']['id']]];
            },
            function ($a) {
                $q = ai_quote_from(['rate_id' => $a['_rate']] + $a);
                $id = quote_save($q['head'], $q['lines']);
                return ['message' => 'Draft quotation ' . q_val('SELECT quote_no FROM quotations WHERE id = ?', [$id]) . ' created.', 'link' => '/sales/quote_view.php?id=' . $id, 'undo' => ['type' => 'quotation', 'ids' => [$id]]];
            }),

        'revise_quotation' => ai_act('pricing', 'quotes.create', 'sensitive', 'Preparing a quotation revision', 'Create a new revision of a quotation (never edits the price the customer already has).', ['quote_no*' => 's|'],
            function ($a) { $q = q_row('SELECT * FROM quotations WHERE quote_no = ? ORDER BY revision DESC LIMIT 1', [$a['quote_no']]); need((bool) $q, 'Quotation not found.'); return ['title' => "Revise {$q['quote_no']}", 'rows' => [['Current revision', (string) $q['revision']], ['Status', $q['status']], ['Total', fmt_ccy($q['total_sell'], $q['currency'])]], 'warnings' => $q['status'] === 'accepted' ? ['The customer has accepted this price. The revision must be agreed with them.'] : [], 'args' => ['quote_no' => $q['quote_no'], '_id' => (int) $q['id']]]; },
            function ($a) { $id = quote_revise((int) $a['_id']); return ['message' => 'Revision created as a draft.', 'link' => '/sales/quote_view.php?id=' . $id]; }),

        'create_booking_from_quote' => ai_act('ocean', 'quotes.convert', 'sensitive', 'Preparing the booking', 'Convert a sent / accepted quotation into a job (booking). Credit limits are enforced.', ['quote_no*' => 's|'],
            function ($a) {
                $q = q_row('SELECT q.*, c.name cname, c.credit_limit, c.credit_hold FROM quotations q JOIN customers c ON c.id = q.customer_id WHERE q.quote_no = ? ORDER BY q.revision DESC LIMIT 1', [$a['quote_no']]); need((bool) $q, 'Quotation not found.');
                need(in_array($q['status'], ['sent', 'accepted', 'approved'], true), "Quotation {$q['quote_no']} is {$q['status']}; only a sent or accepted one can be booked.");
                $warn = [];
                $exp = customer_exposure((int) $q['customer_id']) + $q['total_sell'] * fx_rate($q['currency']);
                if ($q['credit_limit'] > 0 && $exp > $q['credit_limit']) $warn[] = 'This would exceed the credit limit (' . money($exp) . ' vs ' . money($q['credit_limit']) . '). A manager approval will be requested.';
                if ($q['credit_hold']) $warn[] = 'The customer is on credit hold.';
                return ['title' => "Book {$q['quote_no']} for {$q['cname']}", 'rows' => [['Type', $q['shipment_type'] . ' ' . $q['direction']], ['Value', fmt_ccy($q['total_sell'], $q['currency'])]], 'warnings' => $warn, 'args' => ['quote_no' => $q['quote_no'], '_id' => (int) $q['id']]];
            },
            function ($a) { $sid = quote_convert((int) $a['_id']); return ['message' => 'Job ' . shipment_get($sid)['job_no'] . ' created with its workflow, milestones and charges.', 'link' => ai_job_link($sid)]; }),

        'update_schedule' => ai_act('tracking', 'shipments.edit', 'sensitive', 'Preparing a schedule change', 'Change ETD / ETA / vessel / flight of a job after a confirmed carrier update.', ['ref*' => 's|', 'etd' => 's|YYYY-MM-DD', 'eta' => 's|YYYY-MM-DD', 'vessel' => 's|', 'voyage' => 's|', 'flight_no' => 's|', 'reason*' => 's|Source of the change'],
            function ($a) {
                $s = ai_find_shipment($a['ref']); $rows = [];
                foreach (['etd' => 'ETD', 'eta' => 'ETA', 'vessel' => 'Vessel', 'voyage' => 'Voyage', 'flight_no' => 'Flight'] as $k => $l) if (!empty($a[$k])) $rows[] = [$l, ($s[$k] ?: '—') . ' → ' . $a[$k]];
                need((bool) $rows, 'Give the new date, vessel or flight.');
                return ['title' => "Change schedule of {$s['job_no']}", 'rows' => [...$rows, ['Reason', $a['reason']]], 'args' => $a];
            },
            function ($a) {
                $s = ai_find_shipment($a['ref']); $sid = (int) $s['id']; need(!in_array($s['status'], ['closed', 'cancelled'], true), 'This job is ' . $s['status'] . '.');
                $set = []; $p = []; $old = [];
                foreach (['etd', 'eta', 'vessel', 'voyage', 'flight_no'] as $k) if (!empty($a[$k])) { if ($k[0] === 'e') need((bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $a[$k]), 'Dates must be YYYY-MM-DD.'); $set[] = "$k = ?"; $p[] = $a[$k]; $old[$k] = $s[$k]; }
                q_run('UPDATE shipments SET ' . implode(', ', $set) . ' WHERE id = ?', [...$p, $sid]);
                reschedule_milestones($sid);
                tracking_add($sid, date('Y-m-d H:i:s'), null, 'Schedule updated: ' . $a['reason'], 'manual', false);
                foreach ($old as $k => $v) log_change('schedule_change', strtoupper($k), $v, $a[$k], 'shipment', $sid, $s['job_no'], $a['reason']);
                return ['message' => 'Schedule updated and milestones re-dated.', 'link' => ai_job_link($sid, 'milestones')];
            }),

        'add_tracking_update' => ai_act('tracking', 'shipments.milestones', 'routine', 'Preparing a tracking entry', 'Add a tracking event to a job.', ['ref*' => 's|', 'description*' => 's|', 'location' => 's|', 'visible_to_customer' => 'b|'],
            function ($a) { $s = ai_find_shipment($a['ref']); return ['title' => "Tracking update on {$s['job_no']}", 'rows' => [['Event', $a['description']], ['Location', $a['location'] ?? '—'], ['Customer sees it', !empty($a['visible_to_customer']) ? 'Yes' : 'No']], 'args' => $a]; },
            function ($a) { $s = ai_find_shipment($a['ref']); tracking_add((int) $s['id'], date('Y-m-d H:i:s'), $a['location'] ?? null, $a['description'], 'manual', !empty($a['visible_to_customer'])); return ['message' => 'Tracking updated.', 'link' => ai_job_link((int) $s['id'], 'tracking'), 'undo' => ['type' => 'tracking', 'ids' => [(int) db()->lastInsertId()]]]; }),

        'generate_document' => ai_act('documentation', 'docs.manage', 'routine', 'Preparing a document', 'Generate a DRAFT document from the job: hbl, hawb, packing_list, commercial_invoice, arrival_notice, delivery_order, shipping_instruction, booking_confirmation, dg_declaration, pod.', ['ref*' => 's|', 'doc_type*' => 's|'],
            function ($a) { $s = ai_find_shipment($a['ref']); need(in_array($a['doc_type'], generated_doc_types(), true), 'That document type cannot be generated.'); $dup = q_val("SELECT COUNT(*) FROM documents WHERE shipment_id = ? AND doc_type = ? AND status <> 'void'", [$s['id'], $a['doc_type']]);
                return ['title' => doc_types()[$a['doc_type']] . ' for ' . $s['job_no'], 'rows' => [['Status', 'Draft — to be checked and approved']], 'warnings' => $dup ? ['A ' . doc_types()[$a['doc_type']] . ' already exists on this job.'] : [], 'args' => $a]; },
            function ($a) { $s = ai_find_shipment($a['ref']); $id = doc_generate((int) $s['id'], $a['doc_type']); return ['message' => 'Draft document created.', 'link' => '/docs/doc_view.php?id=' . $id, 'undo' => ['type' => 'document', 'ids' => [$id]]]; }),

        'record_document_data' => ai_act('documentation', 'docs.manage', 'sensitive', 'Comparing the document with the job', 'After reading an attached B/L, AWB, invoice or packing list: compare the extracted values with the job so the user can verify them. Pass only values actually written on the document.', [
            'ref*' => 's|Job number', 'doc_type*' => 's|bl_copy, mbl, hbl, mawb, hawb, commercial_invoice, packing_list, certificate_of_origin, other', 'packages' => 'i|', 'gross_kg' => 'n|', 'volume_cbm' => 'n|', 'shipper_name' => 's|', 'consignee_name' => 's|', 'notify_party' => 's|', 'master_doc_no' => 's|', 'house_doc_no' => 's|', 'vessel' => 's|', 'voyage' => 's|', 'flight_no' => 's|', 'hs_code' => 's|Only if printed on the document', 'update_job' => 'b|Also copy the differing values to the job'],
            function ($a) {
                $s = ai_find_shipment($a['ref']); $cmp = ai_compare_document($s, $a); need((bool) $cmp, 'No values were extracted.');
                $diff = array_filter($cmp, fn($r) => !$r[4]);
                return ['title' => 'Verify ' . (doc_types()[$a['doc_type']] ?? $a['doc_type']) . ' against ' . $s['job_no'], 'rows' => [['On approval', !empty($a['update_job']) ? 'Save the verified values and update the job (HS code is never changed automatically)' : 'Save the verified values only']],
                    'table' => ['head' => ['Field', 'Document', 'Job', ''], 'rows' => array_map(fn($r) => [$r[1], $r[2], $r[3], $r[4] ? '✓' : '≠'], $cmp)], 'warnings' => $diff ? [count($diff) . ' value(s) differ — check the original document.'] : [], 'args' => $a];
            },
            function ($a) {
                $s = ai_find_shipment($a['ref']); $sid = (int) $s['id']; $cmp = ai_compare_document($s, $a);
                q_run('INSERT INTO ai_doc_extractions (shipment_id, doc_type, fields, verified, created_by) VALUES (?,?,?,1,?) ON DUPLICATE KEY UPDATE fields = VALUES(fields), verified = 1, created_by = VALUES(created_by)', [$sid, mb_substr($a['doc_type'], 0, 30), json_encode(array_column($cmp, 2, 0), JSON_UNESCAPED_UNICODE), me_id()]);
                $n = 0;
                if (!empty($a['update_job'])) {
                    need(can('shipments.edit'), 'Your role cannot change the job. Ask operations to update it.');
                    foreach ($cmp as [$k, $label, $new, $old, $same]) if (!$same && $k !== 'hs_code') { q_run("UPDATE shipments SET `$k` = ? WHERE id = ?", [$new, $sid]); log_change('doc_verified_update', $label, $old, $new, 'shipment', $sid, $s['job_no'], 'Verified from document'); $n++; }
                    if ($n) shipment_recalc_cargo($sid, false);
                }
                return ['message' => 'Document data saved' . ($n ? " and $n job field(s) updated" : '') . '.', 'link' => ai_job_link($sid, 'documents')];
            }),

        'create_customs_job' => ai_act('customs', 'customs.manage', 'routine', 'Preparing a customs clearance', 'Open the customs clearance record and checklist for a job. Does not classify goods or file anything.', ['ref*' => 's|'],
            function ($a) { $s = ai_find_shipment($a['ref']); need(!q_val("SELECT 1 FROM customs_clearances WHERE shipment_id = ? AND status <> 'cancelled'", [$s['id']]), 'This job already has a clearance record.'); return ['title' => "Open customs clearance for {$s['job_no']}", 'rows' => [['Type', $s['direction']], ['Customer', $s['customer_name']]], 'args' => $a]; },
            function ($a) { $s = ai_find_shipment($a['ref']); $id = customs_create((int) $s['id']); return ['message' => 'Clearance record opened with its document checklist.', 'link' => '/customs/clearance_view.php?id=' . $id]; }),

        'create_transport_order' => ai_act('transport', 'transport.manage', 'routine', 'Preparing a transport order', 'Schedule a pickup, delivery, transfer or port haulage trip.', ['ref*' => 's|Job number', 'trip_type*' => 's|pickup, delivery, transfer or port_haulage', 'pickup_address*' => 's|', 'delivery_address*' => 's|', 'scheduled_at*' => 's|YYYY-MM-DD HH:MM', 'vehicle' => 's|Registration number'],
            function ($a) {
                $s = ai_find_shipment($a['ref']); need(in_array($a['trip_type'], ['pickup', 'delivery', 'transfer', 'port_haulage'], true), 'Unknown trip type.'); need((bool) strtotime($a['scheduled_at']), 'Give the date and time.');
                $warn = [];
                if (!empty($a['vehicle'])) { $v = q_row('SELECT * FROM vehicles WHERE reg_no = ?', [$a['vehicle']]); need((bool) $v, 'Vehicle not found.');
                    if (q_val("SELECT COUNT(*) FROM transport_jobs WHERE vehicle_id = ? AND status IN ('assigned','in_transit','planned') AND DATE(scheduled_at) = DATE(?)", [$v['id'], $a['scheduled_at']])) $warn[] = 'That vehicle already has a trip on this day.';
                    if ($v['capacity_kg'] && $s['gross_kg'] > $v['capacity_kg']) $warn[] = 'Cargo weight exceeds the vehicle capacity.'; }
                return ['title' => ucfirst(str_replace('_', ' ', $a['trip_type'])) . ' for ' . $s['job_no'], 'rows' => [['When', fmt_datetime(date('Y-m-d H:i', strtotime($a['scheduled_at'])))], ['From', $a['pickup_address']], ['To', $a['delivery_address']], ['Vehicle', $a['vehicle'] ?? 'To be assigned']], 'warnings' => $warn, 'args' => $a];
            },
            function ($a) {
                $s = ai_find_shipment($a['ref']); $vid = !empty($a['vehicle']) ? q_val('SELECT id FROM vehicles WHERE reg_no = ?', [$a['vehicle']]) : null;
                $no = next_no('trip', 'TRP');
                $id = q_insert('transport_jobs', ['trip_no' => $no, 'shipment_id' => $s['id'], 'trip_type' => $a['trip_type'], 'vehicle_id' => $vid, 'pickup_address' => $a['pickup_address'], 'delivery_address' => $a['delivery_address'], 'scheduled_at' => date('Y-m-d H:i:s', strtotime($a['scheduled_at'])), 'status' => $vid ? 'assigned' : 'planned', 'cargo_desc' => $s['cargo_desc'], 'packages' => $s['packages'], 'branch_id' => $s['branch_id'], 'created_by' => me_id()]);
                log_activity('trip_create', "Trip $no scheduled by AI copilot", 'trip', $id);
                return ['message' => "Trip $no scheduled.", 'link' => '/transport/trip_view.php?id=' . $id, 'undo' => ['type' => 'trip', 'ids' => [$id]]];
            }),

        'create_invoice' => ai_act('finance', 'invoices.create', 'sensitive', 'Preparing a customer invoice', 'Issue an invoice for the approved, uninvoiced selling charges of a job.', ['ref*' => 's|'],
            function ($a) {
                $s = ai_find_shipment($a['ref']); $ch = billable_charges((int) $s['id']); need((bool) $ch, 'There are no approved charges waiting to be invoiced on this job.');
                $ccy = $ch[0]['currency']; $same = array_filter($ch, fn($c) => $c['currency'] === $ccy);
                return ['title' => "Invoice {$s['customer_name']} for {$s['job_no']}", 'rows' => [['Total before tax', fmt_ccy(array_sum(array_column($same, 'amount')), $ccy)], ['Due', $s['payment_terms_days'] . ' days']], 'table' => ['head' => ['Charge', 'Amount'], 'rows' => array_map(fn($c) => [$c['description'], fmt_ccy($c['amount'], $c['currency'])], $same)],
                    'warnings' => count($same) < count($ch) ? ['Charges in other currencies need a separate invoice.'] : [], 'args' => $a + ['_ids' => array_column($same, 'id')]];
            },
            function ($a) { $s = ai_find_shipment($a['ref']); $id = invoice_create_from_charges((int) $s['id'], $a['_ids']); return ['message' => 'Invoice issued.', 'link' => '/finance/invoice_view.php?id=' . $id]; }),

        'set_credit_hold' => ai_act('finance', 'customers.credit', 'sensitive', 'Preparing a credit hold change', 'Put a customer on credit hold (blocks new bookings) or release it.', ['customer*' => 's|', 'hold*' => 'b|true to hold, false to release', 'reason' => 's|'],
            function ($a) { $c = ai_customer($a['customer']); return ['title' => (!empty($a['hold']) ? 'Put on credit hold: ' : 'Release credit hold: ') . $c['name'], 'rows' => [['Exposure', money(customer_exposure((int) $c['id']))], ['Limit', money($c['credit_limit'])], ['Reason', $a['reason'] ?? '—']], 'args' => $a]; },
            function ($a) { $c = ai_customer($a['customer']); $h = !empty($a['hold']) ? 1 : 0; q_run('UPDATE customers SET credit_hold = ?, hold_reason = ? WHERE id = ?', [$h, $h ? mb_substr($a['reason'] ?? 'Overdue balance', 0, 250) : null, $c['id']]); log_activity($h ? 'credit_hold' : 'credit_release', $c['name'], 'customer', (int) $c['id']); return ['message' => $h ? 'Customer is on credit hold.' : 'Credit hold released.', 'link' => '/finance/collections.php']; }),

        'record_payment_promise' => ai_act('finance', ['invoices.view', 'finance.view'], 'routine', 'Recording a payment promise', 'Record that a customer promised to pay an amount by a date.', ['customer*' => 's|', 'amount*' => 'n|LKR', 'date*' => 's|YYYY-MM-DD', 'note' => 's|'],
            function ($a) use ($dated) { $c = ai_customer($a['customer']); need((bool) $dated($a['date'], ''), 'Date must be YYYY-MM-DD.'); need($a['amount'] > 0, 'Amount must be positive.'); return ['title' => 'Payment promise from ' . $c['name'], 'rows' => [['Amount', money($a['amount'])], ['By', fmt_date($a['date'])]], 'args' => $a]; },
            function ($a) { $c = ai_customer($a['customer']); $id = q_insert('payment_promises', ['customer_id' => $c['id'], 'amount' => $a['amount'], 'promise_date' => $a['date'], 'note' => $a['note'] ?? null, 'created_by' => me_id()]); return ['message' => 'Promise recorded.', 'link' => '/finance/collections.php', 'undo' => ['type' => 'promise', 'ids' => [$id]]]; }),
    ];
}

/** What a portal customer may ask the copilot. Everything is limited to their own account. */
function ai_portal_tools(): array
{
    $cid = fn() => (int) (current_user()['customer_id'] ?? 0);
    return [
        'my_shipments' => ai_read('tracking', 'portal.access', 'Checking your shipments', 'The signed-in customer\'s shipments with status and schedule.', ['ref' => 's|Job number for detail'], function ($a) use ($cid) {
            if (!empty($a['ref'])) {
                $s = q_row('SELECT s.id, s.job_no, s.status, s.etd, s.eta, s.ata, s.cargo_desc FROM shipments s WHERE s.customer_id = ? AND (s.job_no = ? OR s.house_doc_no = ?)', [$cid(), $a['ref'], $a['ref']]);
                need((bool) $s, 'No shipment with that number on your account.');
                return $s + ['milestones' => q_all('SELECT title, status, expected_date, actual_date FROM shipment_milestones WHERE shipment_id = ? AND customer_visible = 1 ORDER BY seq', [$s['id']]), 'updates' => q_all('SELECT event_time, location, description FROM tracking_events WHERE shipment_id = ? AND customer_visible = 1 ORDER BY event_time DESC LIMIT 5', [$s['id']]), 'link' => '/portal/shipment.php?id=' . $s['id']];
            }
            return ['shipments' => q_all("SELECT job_no job, status, etd, eta, cargo_desc cargo, CONCAT('/portal/shipment.php?id=', id) link FROM shipments WHERE customer_id = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 15", [$cid()])];
        }),
        'my_invoices' => ai_read('finance', 'portal.access', 'Checking your invoices', 'The customer\'s open and recent invoices and quotations.', [], fn() => [
            'invoices' => q_all("SELECT invoice_no, invoice_date, due_date, currency, total, total - paid - credited balance, status FROM invoices WHERE customer_id = ? AND status <> 'draft' ORDER BY (status IN ('issued','partial')) DESC, id DESC LIMIT 12", [$cid()]),
            'quotations' => q_all("SELECT quote_no, status, currency, total_sell, validity_date FROM quotations WHERE customer_id = ? AND status IN ('sent','accepted','converted') ORDER BY id DESC LIMIT 8", [$cid()])]),
        'raise_request' => ai_act('sales', 'portal.access', 'routine', 'Preparing your request', 'Send a quote request, booking request or support question to the team.', ['type*' => 's|quote, booking or inquiry', 'subject*' => 's|', 'details' => 's|', 'origin' => 's|', 'destination' => 's|', 'cargo' => 's|'],
            fn($a) => ['title' => 'Send ' . $a['type'] . ' request', 'rows' => array_values(array_filter([['Subject', $a['subject']], !empty($a['details']) ? ['Details', $a['details']] : null, !empty($a['origin']) ? ['Route', $a['origin'] . ' → ' . ($a['destination'] ?? '?')] : null])), 'args' => $a],
            function ($a) use ($cid) {
                $no = next_no('portal_req', 'REQ'); $type = in_array($a['type'], ['quote', 'booking', 'inquiry'], true) ? $a['type'] : 'inquiry';
                $id = q_insert('portal_requests', ['req_no' => $no, 'customer_id' => $cid(), 'user_id' => me_id(), 'req_type' => $type, 'subject' => mb_substr($a['subject'], 0, 200), 'details' => $a['details'] ?? null, 'origin' => $a['origin'] ?? null, 'destination' => $a['destination'] ?? null, 'cargo_desc' => $a['cargo'] ?? null]);
                task_create("Portal request $no", $a['subject'], app_today(), null, $type === 'inquiry' ? 'operations' : 'sales', 'portal_request', $id, '/tasks.php', 'high', 'portal:' . $id);
                return ['message' => "Request $no received. Our team will reply shortly.", 'link' => '/portal/request.php'];
            }),
    ];
}
