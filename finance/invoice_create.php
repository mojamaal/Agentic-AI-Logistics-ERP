<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('invoices.create');
$pdo = db(); $sid = input_int($_GET, 'shipment_id'); $errors = [];
if (is_post()) {
    verify_csrf();
    try { $iid = invoice_create_from_charges(input_int($_POST, 'shipment_id'), array_map('intval', $_POST['charge'] ?? []), input_date($_POST, 'invoice_date', app_today()), input($_POST, 'mode') === 'issue', input($_POST, 'notes') ?: null);
        flash('success', 'Invoice ' . $pdo->query('SELECT invoice_no FROM invoices WHERE id = ' . $iid)->fetchColumn() . (input($_POST, 'mode') === 'issue' ? ' issued.' : ' saved as draft.')); redirect('/finance/invoice_view.php?id=' . $iid); }
    catch (RuntimeException $e) { $errors[] = $e->getMessage(); $sid = input_int($_POST, 'shipment_id'); }
}
$sh = $sid ? shipment_get($sid) : null;
$candidates = rows_to_pairs($pdo->query("SELECT s.id, CONCAT(s.job_no, ' · ', c.name, ' (', SUM(ch.status = 'approved'), ' ready)') AS name FROM shipments s JOIN customers c ON c.id = s.customer_id JOIN shipment_charges ch ON ch.shipment_id = s.id AND ch.side = 'sell' AND ch.status IN ('approved') GROUP BY s.id ORDER BY s.id DESC LIMIT 100")->fetchAll());
$ready = $sh ? billable_charges($sid) : []; $pending = $sh ? $pdo->query("SELECT * FROM shipment_charges WHERE shipment_id = $sid AND side = 'sell' AND status = 'estimated'")->fetchAll() : [];
$cust = $sh ? $pdo->query('SELECT * FROM customers WHERE id = ' . (int) $sh['customer_id'])->fetch() : null;
$pageTitle = 'New invoice';
require __DIR__ . '/../includes/header.php';
page_header('New invoice', 'Invoices are built from a job’s approved selling charges — nothing is typed again.', btn_link('/finance/invoices.php', 'Cancel'), [['Invoices', '/finance/invoices.php'], ['New', null]]);
nav_finance_ar();
foreach ($errors as $er) echo '<div class="alert alert-error">' . icon('alert-circle', 18) . '<span>' . e($er) . '</span></div>';
?>
<form method="get" class="card mb-4"><div class="form-row"><?= sel('Shipment / job', 'shipment_id', $candidates + ($sh && !isset($candidates[$sid]) ? [$sid => $sh['job_no'] . ' · ' . $sh['customer_name']] : []), $sid, 'Choose a job with approved charges…', 'onchange="this.form.submit()"', 'Only jobs that have approved, uninvoiced selling charges are listed.') ?><div style="align-self:end;margin-bottom:16px"><button class="btn btn-secondary">Load charges</button></div></div></form>
<?php if ($sh): ?>
<?php if ($pending): ?><div class="callout warn mb-3"><?= count($pending) ?> selling charge(s) are not approved yet and cannot be invoiced. <?= can('charges.approve') ? 'Approve them on the <a class="link" href="' . e(app_url('/ops/shipment_view.php?id=' . $sid . '&tab=charges')) . '">cost sheet</a>.' : 'Ask a manager to approve them on the cost sheet.' ?></div><?php endif; ?>
<?php if (!$ready): echo empty_state('receipt', 'Nothing to invoice', 'This job has no approved, uninvoiced selling charges.'); else: ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="shipment_id" value="<?= $sid ?>">
<div class="layout-2-1"><div class="card flush"><div class="card-head"><div><h3><?= e($sh['job_no']) ?> · <?= e($sh['customer_name']) ?></h3><div class="sub">Tick the charges to include. One invoice can only hold one currency.</div></div></div>
  <div class="table-wrap"><table class="data-table"><thead><tr><th style="width:36px"></th><th>Charge</th><th class="num">Qty × rate</th><th class="num">Amount</th><th class="num">Tax</th></tr></thead><tbody><?php foreach ($ready as $c): ?><tr><td><input type="checkbox" name="charge[]" value="<?= (int) $c['id'] ?>" checked></td><td><?= e($c['description']) ?><?= $c['is_disbursement'] ? ' <span class="tag">Disbursement</span>' : '' ?></td><td class="num text-secondary"><?= rtrim(rtrim(number_format($c['qty'], 3), '0'), '.') ?> × <?= number_format($c['unit_price'], 2) ?></td><td class="num strong"><?= fmt_ccy($c['amount'], $c['currency']) ?></td><td class="num"><?= $c['tax_rate'] > 0 ? number_format($c['amount'] * $c['tax_rate'] / 100, 2) . ' (' . (float) $c['tax_rate'] . '%)' : '—' ?></td></tr><?php endforeach; ?></tbody></table></div></div>
  <div class="card"><h3 class="mb-3">Invoice details</h3><?= fld('Invoice date', 'invoice_date', app_today(), 'date', 'required max="' . app_today() . '"') ?><dl class="kv mb-3"><dt>Payment terms</dt><dd><?= (int) $cust['payment_terms_days'] ? 'Net ' . (int) $cust['payment_terms_days'] . ' days' : 'Due on receipt' ?></dd><dt>Bill to</dt><dd><?= e($cust['name']) ?></dd></dl><?= txt('Notes on the invoice', 'notes', '', 2) ?>
    <div class="grid-gap" style="gap:8px"><button class="btn btn-primary btn-block" name="mode" value="issue" data-no-busy><?= icon('send', 15) ?> Create & issue</button><button class="btn btn-secondary btn-block" name="mode" value="draft" data-no-busy>Save as draft</button></div></div></div></form>
<?php endif; endif; require __DIR__ . '/../includes/footer.php'; ?>
