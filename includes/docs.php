<?php
/**
 * Documentation engine: shipping documents are generated from the shipment record (nothing is typed twice),
 * edited in controlled fields, versioned, approved, issued and e-mailed. Output is print-ready HTML (Print / Save as PDF).
 */

/** Editable fields per generated document type: key => [label, kind(text|area|lines), hint?] */
function doc_field_defs(string $type): array
{
    $common = [
        'shipper' => ['Shipper', 'area'], 'consignee' => ['Consignee', 'area'], 'notify' => ['Notify party', 'area'],
    ];
    return match ($type) {
        'hbl' => $common + [
            'vessel' => ['Vessel / voyage', 'text'], 'pol' => ['Port of loading', 'text'], 'pod' => ['Port of discharge', 'text'], 'place_receipt' => ['Place of receipt', 'text'], 'place_delivery' => ['Place of delivery', 'text'],
            'container_info' => ['Container / seal no.', 'text'], 'marks' => ['Marks & numbers', 'area'], 'packages' => ['No. of packages', 'text'], 'description' => ['Description of goods', 'area'],
            'gross_weight' => ['Gross weight', 'text'], 'measurement' => ['Measurement', 'text'], 'freight_terms' => ['Freight', 'text'], 'originals' => ['No. of original B/Ls', 'text'], 'issue_place' => ['Place & date of issue', 'text'],
            'mbl_ref' => ['Master B/L ref', 'text'],
        ],
        'hawb' => $common + [
            'airline' => ['Airline', 'text'], 'flight' => ['Flight / date', 'text'], 'airport_dep' => ['Airport of departure', 'text'], 'airport_dest' => ['Airport of destination', 'text'], 'mawb_ref' => ['Master AWB ref', 'text'],
            'packages' => ['No. of pieces', 'text'], 'gross_weight' => ['Gross weight (kg)', 'text'], 'chargeable' => ['Chargeable weight (kg)', 'text'], 'description' => ['Nature & quantity of goods', 'area'], 'dimensions' => ['Dimensions', 'area'],
            'declared_value' => ['Declared value for carriage / customs', 'text'], 'freight_terms' => ['Freight (prepaid / collect)', 'text'], 'handling' => ['Handling information', 'area'], 'issue_place' => ['Place & date of issue', 'text'],
        ],
        'packing_list' => $common + [
            'invoice_ref' => ['Invoice reference', 'text'], 'marks' => ['Marks & numbers', 'area'], 'items' => ['Packing lines  (description | packages | package type | gross kg | CBM)', 'lines'], 'remarks' => ['Remarks', 'area'],
        ],
        'commercial_invoice' => $common + [
            'invoice_no' => ['Invoice no.', 'text'], 'invoice_date' => ['Invoice date', 'text'], 'incoterm' => ['Incoterm', 'text'], 'origin_country' => ['Country of origin', 'text'], 'currency' => ['Currency', 'text'],
            'items' => ['Invoice lines  (description | quantity | unit | unit price)', 'lines'], 'payment_terms' => ['Payment terms', 'text'], 'remarks' => ['Remarks', 'area'],
        ],
        'arrival_notice' => [
            'consignee' => ['Consignee', 'area'], 'notify' => ['Notify party', 'area'], 'vessel' => ['Vessel / flight', 'text'], 'pol' => ['Port of loading', 'text'], 'pod' => ['Port of discharge', 'text'], 'eta' => ['Estimated arrival', 'text'],
            'bl_no' => ['B/L / AWB no.', 'text'], 'container_info' => ['Container(s)', 'text'], 'packages' => ['Packages', 'text'], 'description' => ['Description of goods', 'area'], 'gross_weight' => ['Gross weight', 'text'], 'measurement' => ['Measurement', 'text'],
            'charges_note' => ['Charges payable / notes', 'area'], 'free_time' => ['Free time / storage information', 'text'],
        ],
        'delivery_order' => [
            'consignee' => ['Deliver to (consignee)', 'area'], 'release_to' => ['Release to (haulier / representative)', 'text'], 'vessel' => ['Vessel / flight', 'text'], 'bl_no' => ['B/L / AWB no.', 'text'], 'container_info' => ['Container(s)', 'text'],
            'packages' => ['Packages', 'text'], 'description' => ['Description of goods', 'area'], 'gross_weight' => ['Gross weight', 'text'], 'valid_until' => ['Valid until', 'text'], 'conditions' => ['Conditions', 'area'],
        ],
        'shipping_instruction' => $common + [
            'carrier' => ['Carrier / airline', 'text'], 'booking_ref' => ['Booking reference', 'text'], 'vessel' => ['Vessel / flight', 'text'], 'pol' => ['Port of loading', 'text'], 'pod' => ['Port of discharge', 'text'],
            'marks' => ['Marks & numbers', 'area'], 'packages' => ['Packages', 'text'], 'description' => ['Description of goods', 'area'], 'gross_weight' => ['Gross weight', 'text'], 'measurement' => ['Measurement', 'text'],
            'freight_terms' => ['Freight terms', 'text'], 'instructions' => ['Special instructions', 'area'],
        ],
        'booking_confirmation' => [
            'customer' => ['Customer', 'text'], 'carrier' => ['Carrier / airline', 'text'], 'booking_ref' => ['Booking reference', 'text'], 'vessel' => ['Vessel / flight', 'text'], 'pol' => ['Port of loading', 'text'], 'pod' => ['Port of discharge', 'text'],
            'etd' => ['ETD', 'text'], 'eta' => ['ETA', 'text'], 'cutoff' => ['Cargo cut-off', 'text'], 'equipment' => ['Equipment / cargo', 'text'], 'remarks' => ['Remarks', 'area'],
        ],
        'dg_declaration' => [
            'shipper' => ['Shipper', 'area'], 'consignee' => ['Consignee', 'area'], 'un_no' => ['UN number', 'text'], 'shipping_name' => ['Proper shipping name', 'text'], 'dg_class' => ['Hazard class', 'text'], 'packing_group' => ['Packing group', 'text'],
            'packages' => ['Number & type of packages', 'text'], 'net_quantity' => ['Net quantity', 'text'], 'emergency' => ['Emergency contact', 'text'], 'declaration' => ['Declaration', 'area'],
        ],
        'pod' => [
            'consignee' => ['Consignee', 'area'], 'delivery_address' => ['Delivery address', 'text'], 'packages' => ['Packages delivered', 'text'], 'description' => ['Description of goods', 'area'], 'received_by' => ['Received by', 'text'],
            'received_on' => ['Date / time received', 'text'], 'condition_note' => ['Condition on delivery', 'area'],
        ],
        default => [],
    };
}

function doc_prefill(array $s, string $type): array
{
    $pdo = db();
    $co = setting('company_name', APP_NAME) . "\n" . setting('company_address');
    $addr = fn($n, $a) => trim(($n ?? '') . "\n" . ($a ?? ''));
    $vessel = $s['mode'] === 'air' ? trim(($s['flight_no'] ?? '') . ($s['etd'] ? ' / ' . fmt_date($s['etd']) : '')) : trim(($s['vessel'] ?? '') . ($s['voyage'] ? ' / ' . $s['voyage'] : ''));
    $cont = $pdo->prepare('SELECT c.container_no, c.type_code, c.seal_no FROM shipment_containers sc JOIN containers c ON c.id = sc.container_id WHERE sc.shipment_id = :s'); $cont->execute([':s' => $s['id']]);
    $containerInfo = implode('; ', array_map(fn($c) => $c['container_no'] . ' / ' . $c['type_code'] . ($c['seal_no'] ? ' / Seal ' . $c['seal_no'] : ''), $cont->fetchAll())) ?: ($s['shipment_type'] === 'LCL' ? 'LCL — consolidated cargo' : '');
    $consignee = $addr($s['consignee_name'], $s['consignee_address']); $shipper = $addr($s['shipper_name'], $s['shipper_address']);
    $weight = number_format((float) $s['gross_kg'], 2) . ' KGS'; $meas = number_format((float) $s['volume_cbm'], 3) . ' CBM';
    $pol = trim(($s['origin_name'] ?? '') . ', ' . ($s['origin_country'] ?? ''), ', '); $pod = trim(($s['dest_name'] ?? '') . ', ' . ($s['dest_country'] ?? ''), ', ');
    $base = ['shipper' => $shipper, 'consignee' => $consignee, 'notify' => $s['notify_party'] ?: $consignee, 'vessel' => $vessel, 'pol' => $pol, 'pod' => $pod, 'place_receipt' => $s['place_of_receipt'] ?: $pol, 'place_delivery' => $s['place_of_delivery'] ?: $pod,
        'container_info' => $containerInfo, 'marks' => $s['marks'] ?: 'AS ADDRESSED', 'packages' => $s['packages'] . ' ' . strtoupper((string) $s['package_type']), 'description' => $s['cargo_desc'] . ($s['hs_code'] ? "\nHS code: " . $s['hs_code'] : ''),
        'gross_weight' => $weight, 'measurement' => $meas, 'freight_terms' => 'FREIGHT PREPAID', 'originals' => '3 (THREE)', 'issue_place' => setting('company_city', 'Colombo') . ', ' . fmt_date(app_today()), 'mbl_ref' => $s['master_doc_no'] ?? '',
        'bl_no' => $s['house_doc_no'] ?: ($s['master_doc_no'] ?? ''), 'eta' => $s['eta'] ? fmt_date($s['eta']) : '', 'etd' => $s['etd'] ? fmt_date($s['etd']) : ''];
    switch ($type) {
        case 'hawb':
            $dims = $pdo->prepare('SELECT * FROM shipment_packages WHERE shipment_id = :s'); $dims->execute([':s' => $s['id']]);
            return $base + ['airline' => $s['carrier_name'] ?? '', 'flight' => $vessel, 'airport_dep' => $pol, 'airport_dest' => $pod, 'mawb_ref' => $s['master_doc_no'] ?? '', 'chargeable' => number_format((float) $s['chargeable_kg'], 2),
                'dimensions' => implode("\n", array_map(fn($d) => $d['pieces'] . ' x ' . (float) $d['length_cm'] . 'x' . (float) $d['width_cm'] . 'x' . (float) $d['height_cm'] . ' cm', $dims->fetchAll())),
                'declared_value' => $s['declared_value'] ? $s['declared_currency'] . ' ' . number_format((float) $s['declared_value'], 2) : 'NVD', 'handling' => $s['is_dg'] ? 'DANGEROUS GOODS — UN' . $s['dg_un_no'] . ' Class ' . $s['dg_class'] : ''];
        case 'packing_list':
            $pk = $pdo->prepare('SELECT * FROM shipment_packages WHERE shipment_id = :s ORDER BY id'); $pk->execute([':s' => $s['id']]);
            $lines = array_map(fn($p) => ($p['description'] ?: $s['cargo_desc']) . ' | ' . $p['pieces'] . ' | ' . ($p['package_type'] ?: $s['package_type']) . ' | ' . (float) $p['weight_kg'] . ' | ' . (float) $p['volume_cbm'], $pk->fetchAll());
            if (!$lines) $lines = [$s['cargo_desc'] . ' | ' . $s['packages'] . ' | ' . $s['package_type'] . ' | ' . (float) $s['gross_kg'] . ' | ' . (float) $s['volume_cbm']];
            return $base + ['invoice_ref' => '', 'items' => implode("\n", $lines), 'remarks' => ''];
        case 'commercial_invoice':
            return $base + ['invoice_no' => '', 'invoice_date' => fmt_date(app_today()), 'incoterm' => $s['incoterm'] ?? '', 'origin_country' => $s['origin_country'] ?? '', 'currency' => $s['declared_currency'] ?? 'USD',
                'items' => ($s['cargo_desc'] ?: 'Goods as per contract') . ' | ' . max(1, (int) $s['packages']) . ' | ' . ($s['package_type'] ?: 'pcs') . ' | ' . ($s['declared_value'] ? round((float) $s['declared_value'] / max(1, (int) $s['packages']), 2) : 0), 'payment_terms' => '', 'remarks' => ''];
        case 'arrival_notice':
            return $base + ['charges_note' => 'Please contact our office with the original Bill of Lading / authorised letter to obtain the Delivery Order. Destination charges are payable before release.', 'free_time' => 'Subject to carrier free time — please clear promptly to avoid demurrage / storage.'];
        case 'delivery_order':
            return $base + ['release_to' => '', 'valid_until' => $s['eta'] ? fmt_date(date('Y-m-d', strtotime($s['eta'] . ' +14 days'))) : '', 'conditions' => 'Release subject to payment of all charges and customs clearance.'];
        case 'shipping_instruction':
            return $base + ['carrier' => $s['carrier_name'] ?? '', 'booking_ref' => $s['booking_ref'] ?? '', 'instructions' => ''];
        case 'booking_confirmation':
            return $base + ['customer' => $s['customer_name'], 'carrier' => $s['carrier_name'] ?? '', 'booking_ref' => $s['booking_ref'] ?? '', 'cutoff' => $s['cutoff_date'] ? fmt_date($s['cutoff_date']) : '',
                'equipment' => ($s['shipment_type'] === 'FCL' ? ($containerInfo ?: 'Container as booked') : $s['packages'] . ' pkgs · ' . $weight . ' · ' . $meas), 'remarks' => ''];
        case 'dg_declaration':
            return $base + ['un_no' => 'UN' . ($s['dg_un_no'] ?? ''), 'shipping_name' => $s['dg_shipping_name'] ?? '', 'dg_class' => $s['dg_class'] ?? '', 'packing_group' => $s['dg_packing_group'] ?? '', 'net_quantity' => $weight, 'emergency' => setting('company_phone'),
                'declaration' => 'I hereby declare that the contents of this consignment are fully and accurately described above by the proper shipping name, and are classified, packaged, marked and labelled and in all respects in proper condition for transport according to applicable regulations.'];
        case 'pod':
            return $base + ['delivery_address' => $s['place_of_delivery'] ?? '', 'received_by' => '', 'received_on' => '', 'condition_note' => 'Received in good order and condition unless noted.'];
        default:
            return $base;
    }
}

function doc_default_no(array $s, string $type): string
{
    return match ($type) {
        'hbl' => $s['house_doc_no'] ?: 'HBL-' . $s['job_no'], 'hawb' => $s['house_doc_no'] ?: 'HAWB-' . $s['job_no'],
        'packing_list' => 'PL-' . $s['job_no'], 'commercial_invoice' => 'CI-' . $s['job_no'], 'arrival_notice' => 'AN-' . $s['job_no'], 'delivery_order' => 'DO-' . $s['job_no'],
        'shipping_instruction' => 'SI-' . $s['job_no'], 'booking_confirmation' => 'BC-' . $s['job_no'], 'dg_declaration' => 'DGD-' . $s['job_no'], 'pod' => 'POD-' . $s['job_no'], default => strtoupper($type) . '-' . $s['job_no'],
    };
}

function doc_get(int $id): ?array
{
    $s = db()->prepare('SELECT d.*, u.full_name AS created_name, a.full_name AS approver_name FROM documents d LEFT JOIN users u ON u.id = d.created_by LEFT JOIN users a ON a.id = d.approved_by WHERE d.id = :i'); $s->execute([':i' => $id]);
    return $s->fetch() ?: null;
}

function doc_version_add(int $docId, int $version, ?string $dataJson, ?string $path, ?string $name, ?string $note): void
{
    db()->prepare('INSERT INTO document_versions (document_id, version, data_json, file_path, file_name, note, created_by) VALUES (:d,:v,:j,:p,:n,:nt,:u)')
        ->execute([':d' => $docId, ':v' => $version, ':j' => $dataJson, ':p' => $path, ':n' => $name, ':nt' => $note, ':u' => current_user()['id'] ?? null]);
}

/** Generate a document of $type from the shipment. */
function doc_generate(int $sid, string $type): int
{
    if (!in_array($type, generated_doc_types(), true)) throw new RuntimeException('That document type cannot be generated — upload it instead.');
    $s = shipment_get($sid); if (!$s) throw new RuntimeException('Shipment not found.');
    $data = doc_prefill($s, $type); $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    $no = doc_default_no($s, $type);
    db()->prepare("INSERT INTO documents (shipment_id, doc_type, doc_no, title, status, version, source, data_json, created_by) VALUES (:s,:t,:n,:ti,'draft',1,'generated',:j,:u)")
        ->execute([':s' => $sid, ':t' => $type, ':n' => $no, ':ti' => doc_types()[$type], ':j' => $json, ':u' => current_user()['id'] ?? null]);
    $id = (int) db()->lastInsertId();
    doc_version_add($id, 1, $json, null, null, 'Generated from the shipment record');
    log_activity('doc_generate', $s['job_no'] . ' · ' . doc_types()[$type] . ' generated', 'shipment', $sid);
    return $id;
}

/** Save edited field values as a new version. */
function doc_update(int $id, array $values, ?string $docNo, ?string $note): void
{
    $d = doc_get($id); if (!$d) throw new RuntimeException('Document not found.');
    if ($d['source'] !== 'generated') throw new RuntimeException('Uploaded documents cannot be edited — upload a new version.');
    if ($d['status'] === 'void') throw new RuntimeException('This document is void.');
    $defs = doc_field_defs($d['doc_type']); $data = json_decode((string) $d['data_json'], true) ?: [];
    foreach ($defs as $k => $_) if (array_key_exists($k, $values)) $data[$k] = trim((string) $values[$k]);
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    if ($json === $d['data_json'] && ($docNo === null || $docNo === $d['doc_no'])) { return; }
    $v = (int) $d['version'] + 1;
    $newStatus = in_array($d['status'], ['approved', 'issued', 'pending_approval'], true) ? 'draft' : $d['status'];
    db()->prepare('UPDATE documents SET data_json = :j, version = :v, doc_no = COALESCE(:n, doc_no), status = :s, approved_by = IF(:s2 = \'draft\', NULL, approved_by), approved_at = IF(:s3 = \'draft\', NULL, approved_at) WHERE id = :i')
        ->execute([':j' => $json, ':v' => $v, ':n' => $docNo ?: null, ':s' => $newStatus, ':s2' => $newStatus, ':s3' => $newStatus, ':i' => $id]);
    doc_version_add($id, $v, $json, null, null, $note ?: 'Edited');
    $s = shipment_get((int) $d['shipment_id']);
    log_activity('doc_update', $s['job_no'] . ' · ' . $d['title'] . ' updated to v' . $v . ($newStatus !== $d['status'] ? ' (re-approval needed)' : ''), 'shipment', (int) $d['shipment_id']);
}

function doc_set_status(int $id, string $status): void
{
    $d = doc_get($id); if (!$d) throw new RuntimeException('Document not found.');
    $s = shipment_get((int) $d['shipment_id']);
    $needsApproval = in_array($d['doc_type'], ['hbl', 'hawb', 'commercial_invoice', 'delivery_order', 'dg_declaration'], true) && $d['source'] === 'generated';
    switch ($status) {
        case 'pending_approval':
            if (!in_array($d['status'], ['draft'], true)) throw new RuntimeException('Only drafts can be submitted for approval.');
            break;
        case 'approved':
            if (!can('docs.approve')) throw new RuntimeException('You do not have permission to approve documents.');
            if ($d['status'] !== 'pending_approval' && $d['status'] !== 'draft') throw new RuntimeException('This document is not awaiting approval.');
            break;
        case 'issued':
            if ($needsApproval && $d['status'] !== 'approved') throw new RuntimeException('This document must be approved before it can be issued.');
            if (!in_array($d['status'], ['approved', 'draft', 'received'], true)) throw new RuntimeException('This document cannot be issued from its current status.');
            break;
        case 'void': break;
        case 'received': break;
        default: throw new RuntimeException('Unknown status.');
    }
    db()->prepare('UPDATE documents SET status = :s, approved_by = IF(:s2 = \'approved\', :u, approved_by), approved_at = IF(:s3 = \'approved\', NOW(), approved_at), issued_at = IF(:s4 = \'issued\', NOW(), issued_at) WHERE id = :i')
        ->execute([':s' => $status, ':s2' => $status, ':u' => current_user()['id'], ':s3' => $status, ':s4' => $status, ':i' => $id]);
    if ($status === 'issued' && in_array($d['doc_type'], ['hbl', 'hawb']) && $d['doc_no']) db()->prepare('UPDATE shipments SET house_doc_no = :n WHERE id = :i')->execute([':n' => $d['doc_no'], ':i' => $d['shipment_id']]);
    if ($status === 'pending_approval') { notify(null, 'ops_manager', null, 'Document awaiting approval · ' . $s['job_no'], $d['title'], '/ops/shipment_view.php?id=' . $s['id'] . '&tab=documents'); task_create('Approve ' . $d['title'] . ' · ' . $s['job_no'], null, app_today(), null, 'documentation', 'document', $id, '/docs/doc_view.php?id=' . $id, 'normal', 'doc:' . $id); }
    if (in_array($status, ['approved', 'void'], true)) task_done_by_key('doc:' . $id);
    log_activity('doc_' . $status, $s['job_no'] . ' · ' . $d['title'] . ' ' . str_replace('_', ' ', $status), 'shipment', (int) $d['shipment_id']);
}

/** Upload a document file (staff or portal). Creates a new version when the same type already exists and $replaceId is given. */
function doc_upload(int $sid, string $type, array $up, string $title, ?string $docNo, ?string $expiry, bool $customerVisible, string $via = 'staff', ?int $replaceId = null): int
{
    $s = shipment_get($sid); if (!$s) throw new RuntimeException('Shipment not found.');
    $pdo = db();
    if ($replaceId) {
        $d = doc_get($replaceId); if (!$d || (int) $d['shipment_id'] !== $sid) throw new RuntimeException('Document not found.');
        $v = (int) $d['version'] + 1;
        $pdo->prepare("UPDATE documents SET file_path = :p, file_name = :n, version = :v, status = IF(status = 'void','received',status), expiry_date = COALESCE(:e, expiry_date) WHERE id = :i")->execute([':p' => $up['path'], ':n' => $up['name'], ':v' => $v, ':e' => $expiry ?: null, ':i' => $replaceId]);
        doc_version_add($replaceId, $v, null, $up['path'], $up['name'], 'New file uploaded');
        log_activity('doc_upload', $s['job_no'] . ' · ' . $d['title'] . ' new version v' . $v . ' uploaded', 'shipment', $sid);
        return $replaceId;
    }
    $pdo->prepare("INSERT INTO documents (shipment_id, doc_type, doc_no, title, status, version, source, file_path, file_name, expiry_date, customer_visible, uploaded_via, created_by) VALUES (:s,:t,:n,:ti,'received',1,'uploaded',:p,:fn,:e,:cv,:via,:u)")
        ->execute([':s' => $sid, ':t' => $type, ':n' => $docNo ?: null, ':ti' => $title ?: (doc_types()[$type] ?? 'Document'), ':p' => $up['path'], ':fn' => $up['name'], ':e' => $expiry ?: null, ':cv' => $customerVisible ? 1 : 0, ':via' => $via, ':u' => current_user()['id'] ?? null]);
    $id = (int) $pdo->lastInsertId();
    doc_version_add($id, 1, null, $up['path'], $up['name'], 'Uploaded' . ($via === 'portal' ? ' by customer' : ''));
    log_activity('doc_upload', $s['job_no'] . ' · ' . (doc_types()[$type] ?? $type) . ' uploaded' . ($via === 'portal' ? ' via customer portal' : ''), 'shipment', $sid);
    return $id;
}

function doc_email(int $id, string $to, ?string $message): string
{
    $d = doc_get($id); if (!$d) throw new RuntimeException('Document not found.');
    $s = shipment_get((int) $d['shipment_id']);
    if (in_array($d['status'], ['void'], true)) throw new RuntimeException('A void document cannot be sent.');
    $link = app_url('/docs/doc_print.php?id=' . $id);
    $body = "Dear Sir / Madam,\n\nPlease find the {$d['title']} ({$d['doc_no']}, v{$d['version']}) for shipment {$s['job_no']}" . ($s['booking_ref'] ? " (booking {$s['booking_ref']})" : '') . ".\n" . ($message ? "\n$message\n" : '') . "\nView / print: $link\n\nBest regards,\n" . (current_user()['full_name'] ?? '') . "\n" . setting('company_name', APP_NAME);
    $st = send_logged_mail($to, $d['title'] . ' · ' . $s['job_no'], $body, 'document', $id);
    db()->prepare('UPDATE documents SET emailed_at = NOW() WHERE id = :i')->execute([':i' => $id]);
    log_activity('doc_email', $s['job_no'] . ' · ' . $d['title'] . ' e-mailed to ' . $to . " ($st)", 'shipment', (int) $d['shipment_id']);
    return $st;
}

// ---------------------------------------------------------------------
// Rendering (print-ready)
// ---------------------------------------------------------------------
function doc_lines(string $text): array
{
    $o = [];
    foreach (preg_split('/\R/', trim($text)) as $ln) { if (trim($ln) === '') continue; $o[] = array_map('trim', explode('|', $ln)); }
    return $o;
}

function doc_box(string $label, string $value, string $class = ''): string
{
    return '<div class="box ' . $class . '"><h4>' . e($label) . '</h4><div>' . nl2br(e($value)) . '</div></div>';
}

/** Render the body of a generated document (after doc_start()). */
function doc_render_body(array $doc, array $s): void
{
    $data = json_decode((string) $doc['data_json'], true) ?: [];
    $defs = doc_field_defs($doc['doc_type']);
    $g = fn($k) => (string) ($data[$k] ?? '');
    if ($doc['status'] === 'draft' || $doc['status'] === 'pending_approval') echo '<div class="doc-watermark">DRAFT</div>';
    if ($doc['status'] === 'void') echo '<div class="doc-watermark">VOID</div>';
    $type = $doc['doc_type'];
    // parties first
    $partyKeys = array_values(array_filter(['shipper', 'consignee', 'notify', 'customer'], fn($k) => isset($defs[$k])));
    if ($partyKeys) { echo '<div class="doc-meta">'; foreach ($partyKeys as $k) echo doc_box($defs[$k][0], $g($k)); echo '</div>'; }
    if (in_array($type, ['packing_list', 'commercial_invoice'])) {
        $isInv = $type === 'commercial_invoice';
        echo '<div class="doc-meta">';
        foreach (array_diff_key($defs, array_flip(array_merge($partyKeys, ['items', 'remarks', 'marks']))) as $k => $d) echo doc_box($d[0], $g($k));
        echo '</div>';
        if ($g('marks') !== '') echo '<div class="doc-meta">' . doc_box('Marks & numbers', $g('marks')) . '</div>';
        echo '<table class="doc-table"><thead><tr><th>#</th><th>Description</th>' . ($isInv ? '<th class="r">Qty</th><th>Unit</th><th class="r">Unit price</th><th class="r">Amount</th>' : '<th class="r">Packages</th><th>Type</th><th class="r">Gross kg</th><th class="r">CBM</th>') . '</tr></thead><tbody>';
        $tot = [0, 0, 0]; $i = 0;
        foreach (doc_lines($g('items')) as $l) {
            $i++;
            if ($isInv) { $q = (float) ($l[1] ?? 0); $p = (float) ($l[3] ?? 0); $amt = $q * $p; $tot[0] += $amt; echo '<tr><td>' . $i . '</td><td>' . e($l[0] ?? '') . '</td><td class="r">' . e(number_format($q, 2)) . '</td><td>' . e($l[2] ?? '') . '</td><td class="r">' . number_format($p, 2) . '</td><td class="r">' . number_format($amt, 2) . '</td></tr>'; }
            else { $tot[0] += (float) ($l[1] ?? 0); $tot[1] += (float) ($l[3] ?? 0); $tot[2] += (float) ($l[4] ?? 0); echo '<tr><td>' . $i . '</td><td>' . e($l[0] ?? '') . '</td><td class="r">' . e($l[1] ?? '') . '</td><td>' . e($l[2] ?? '') . '</td><td class="r">' . e($l[3] ?? '') . '</td><td class="r">' . e($l[4] ?? '') . '</td></tr>'; }
        }
        echo '</tbody></table>';
        if ($isInv) echo '<div class="doc-totals"><div class="grand"><span>Total ' . e($g('currency')) . '</span><span>' . number_format($tot[0], 2) . '</span></div></div>';
        else echo '<div class="doc-totals"><div><span>Total packages</span><span>' . number_format($tot[0]) . '</span></div><div><span>Total gross weight</span><span>' . number_format($tot[1], 2) . ' kg</span></div><div class="grand"><span>Total volume</span><span>' . number_format($tot[2], 3) . ' CBM</span></div></div>';
        if ($g('remarks') !== '') echo '<div class="doc-meta mt-3">' . doc_box('Remarks', $g('remarks')) . '</div>';
        return;
    }
    $skip = array_flip(array_merge($partyKeys, ['description', 'marks', 'packages', 'gross_weight', 'measurement', 'chargeable', 'dimensions', 'declaration', 'conditions', 'instructions', 'remarks', 'handling', 'charges_note', 'condition_note']));
    echo '<div class="doc-meta">';
    foreach ($defs as $k => $d) { if (isset($skip[$k]) || $g($k) === '') continue; echo doc_box($d[0], $g($k)); }
    echo '</div>';
    if (isset($defs['description'])) {
        echo '<table class="doc-table"><thead><tr><th style="width:22%">Marks &amp; numbers</th><th class="r" style="width:12%">Packages</th><th>Description of goods</th><th class="r" style="width:14%">Gross weight</th>' . (isset($defs['measurement']) ? '<th class="r" style="width:14%">Measurement</th>' : '') . '</tr></thead><tbody><tr>'
            . '<td>' . nl2br(e($g('marks'))) . '</td><td class="r">' . e($g('packages')) . '</td><td>' . nl2br(e($g('description'))) . ($g('dimensions') !== '' ? '<div class="doc-serials">' . nl2br(e($g('dimensions'))) . '</div>' : '') . '</td><td class="r">' . e($g('gross_weight')) . ($g('chargeable') !== '' ? '<div class="text-muted">Chargeable: ' . e($g('chargeable')) . '</div>' : '') . '</td>'
            . (isset($defs['measurement']) ? '<td class="r">' . e($g('measurement')) . '</td>' : '') . '</tr></tbody></table>';
    }
    foreach (['handling' => 'Handling information', 'instructions' => 'Special instructions', 'charges_note' => 'Charges / notes', 'conditions' => 'Conditions', 'condition_note' => 'Condition on delivery', 'declaration' => 'Declaration', 'remarks' => 'Remarks'] as $k => $lbl)
        if (isset($defs[$k]) && $g($k) !== '') echo '<div class="doc-meta" style="grid-template-columns:1fr">' . doc_box($lbl, $g($k)) . '</div>';
    if (in_array($type, ['hbl', 'hawb'])) echo '<p class="text-sm text-muted" style="margin-top:6px">Received by the carrier the goods as specified above in apparent good order and condition unless otherwise stated, to be transported to such place as agreed, authorised or permitted herein and subject to the terms and conditions on the reverse of this document.</p>';
    echo '<div class="doc-sign"><div>Prepared by</div><div>Authorised signature &amp; stamp' . ($doc['approver_name'] ? ' — ' . e($doc['approver_name']) : '') . '</div><div>Received by</div></div>';
}
