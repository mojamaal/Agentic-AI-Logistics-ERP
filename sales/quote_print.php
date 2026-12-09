<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('quotes.view');
require_once __DIR__ . '/../includes/print.php';
$pdo = db(); $id = input_int($_GET, 'id');
$s = $pdo->prepare('SELECT q.*, c.name AS customer_name, c.address AS customer_address, c.contact_person, po.name AS origin_name, pd.name AS dest_name, pa.name AS carrier_name, u.full_name AS owner_name, u.phone AS owner_phone FROM quotations q JOIN customers c ON c.id = q.customer_id LEFT JOIN ports po ON po.id = q.origin_port_id LEFT JOIN ports pd ON pd.id = q.dest_port_id LEFT JOIN partners pa ON pa.id = q.carrier_id LEFT JOIN users u ON u.id = q.owner_id WHERE q.id = :i');
$s->execute([':i' => $id]); $q = $s->fetch(); if (!$q) { http_response_code(404); exit('Quotation not found.'); }
$ls = $pdo->prepare('SELECT * FROM quotation_lines WHERE quotation_id = :i AND sell_total > 0 ORDER BY sort'); $ls->execute([':i' => $id]); $by = []; foreach ($ls->fetchAll() as $l) $by[$l['section']][] = $l;
doc_start('Quotation', $q['quote_no'], 'Quotation', ['Date' => fmt_date($q['created_at']), 'Revision' => (string) $q['revision'], 'Valid until' => fmt_date($q['validity_date'])], '/sales/quote_view.php?id=' . $id);
if (in_array($q['status'], ['draft', 'pending_approval'])) echo '<div class="doc-watermark">DRAFT</div>';
if (in_array($q['status'], ['rejected', 'expired'])) echo '<div class="doc-watermark">' . strtoupper($q['status']) . '</div>';
?>
<div class="doc-meta"><div class="box"><h4>Prepared for</h4><strong><?= e($q['customer_name']) ?></strong><br><?= e($q['customer_address']) ?><br>Attn: <?= e($q['contact_person']) ?></div>
  <div class="box"><h4>Shipment</h4><strong><?= e(($q['origin_name'] ?? '—') . ' → ' . ($q['dest_name'] ?? '—')) ?></strong><br><?= e(mode_label($q['mode'])) ?> · <?= e($q['shipment_type']) ?><?= $q['incoterm'] ? ' · ' . e($q['incoterm']) : '' ?><br><?= $q['transit_days'] ? 'Transit time: approx. ' . (int) $q['transit_days'] . ' days' : '' ?></div></div>
<div class="doc-meta"><div class="box"><h4>Cargo</h4><?= e($q['cargo_desc']) ?><br><?= $q['packages'] ? (int) $q['packages'] . ' packages · ' : '' ?><?= e(fmt_kg($q['gross_kg'])) ?> · <?= e(fmt_cbm($q['volume_cbm'])) ?><?= $q['equipment_desc'] ? '<br>Equipment: ' . e($q['equipment_desc']) : '' ?></div>
  <div class="box"><h4>Service</h4><?= $q['carrier_name'] ? 'Carrier / airline: ' . e($q['carrier_name']) . '<br>' : '' ?>Chargeable weight: <?= e(fmt_kg($q['chargeable_kg'])) ?><br>Payment terms: <?= e($q['payment_terms'] ?: 'As agreed') ?></div></div>
<table class="doc-table"><thead><tr><th>Description</th><th class="r">Qty</th><th class="r">Rate (<?= e($q['currency']) ?>)</th><th class="r">Amount (<?= e($q['currency']) ?>)</th></tr></thead><tbody>
<?php foreach (quote_sections() as $sk => $sl): if (empty($by[$sk])) continue; ?><tr><td colspan="4" style="background:#F3F4F7;font-weight:700;font-size:11px;text-transform:uppercase;letter-spacing:.05em"><?= e($sl) ?></td></tr>
  <?php foreach ($by[$sk] as $l): ?><tr><td><?= e($l['description']) ?></td><td class="r"><?= rtrim(rtrim(number_format($l['qty'], 3), '0'), '.') ?></td><td class="r"><?= number_format($l['sell_unit'], 2) ?></td><td class="r"><?= number_format($l['sell_total'], 2) ?></td></tr><?php endforeach; endforeach; ?></tbody></table>
<div class="doc-totals"><div class="grand"><span>Total (<?= e($q['currency']) ?>)</span><span><?= number_format($q['total_sell'], 2) ?></span></div></div>
<?php if ($q['notes']): ?><div class="doc-meta mt-3" style="grid-template-columns:1fr"><div class="box"><h4>Notes</h4><?= nl2br(e($q['notes'])) ?></div></div><?php endif; ?>
<p style="font-size:11.5px;color:#5B6472;margin-top:16px"><?= nl2br(e(setting('quote_terms'))) ?></p>
<div class="doc-sign"><div>Prepared by <?= e($q['owner_name']) ?><?= $q['owner_phone'] ? ' · ' . e($q['owner_phone']) : '' ?></div><div>Authorised signature</div><div>Customer acceptance (signature &amp; date)</div></div>
<?php doc_end('Thank you for the opportunity to quote. We look forward to handling your cargo.'); ?>
