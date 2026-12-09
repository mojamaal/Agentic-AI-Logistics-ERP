<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('finance.view');
$pdo = db(); $id = input_int($_GET, 'id'); $today = app_today();
$load = function () use ($pdo, $id) { $s = $pdo->prepare('SELECT b.*, pa.name AS partner, pa.bank_details, u.full_name AS creator FROM supplier_bills b JOIN partners pa ON pa.id = b.partner_id LEFT JOIN users u ON u.id = b.created_by WHERE b.id = :i'); $s->execute([':i' => $id]); return $s->fetch(); };
$b = $load(); if (!$b) { flash('error', 'Bill not found.'); redirect('/finance/bills.php'); }
if (is_post()) {
    verify_csrf(); $a = input($_POST, 'action');
    try {
        if (!can('bills.manage')) deny_access();
        if ($a === 'approve') {
            $ap = $pdo->prepare("SELECT id FROM approvals WHERE entity_type = 'supplier_bill' AND entity_id = :i AND status = 'pending' LIMIT 1"); $ap->execute([':i' => $id]); $aid = (int) $ap->fetchColumn();
            if ($aid) approval_decide($aid, true, input($_POST, 'note')); else bill_approve($id);
            flash('success', 'Bill approved and posted.');
        } elseif ($a === 'dispute') { $r = input($_POST, 'reason'); if ($r === '') throw new RuntimeException('Record why the bill is disputed.'); $pdo->prepare("UPDATE supplier_bills SET status = 'disputed', notes = CONCAT(COALESCE(notes,''), :n) WHERE id = :i AND status = 'pending_review'")->execute([':n' => ' [Disputed: ' . $r . ']', ':i' => $id]); log_activity('bill_dispute', $b['bill_no'] . ' disputed — ' . $r, 'supplier_bill', $id); flash('info', 'Bill marked as disputed.'); }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/finance/bill_view.php?id=' . $id);
}
$b = $load(); $lines = $pdo->prepare('SELECT l.*, s.job_no, c.code FROM supplier_bill_lines l LEFT JOIN shipments s ON s.id = l.shipment_id LEFT JOIN charge_codes c ON c.id = l.charge_code_id WHERE l.bill_id = :i ORDER BY l.id'); $lines->execute([':i' => $id]); $lines = $lines->fetchAll();
$pays = $pdo->prepare('SELECT a.amount, p.pay_no, p.pay_date, p.method, p.reference FROM supplier_payment_allocations a JOIN supplier_payments p ON p.id = a.payment_id WHERE a.bill_id = :i ORDER BY p.pay_date'); $pays->execute([':i' => $id]); $pays = $pays->fetchAll();
$pageTitle = $b['bill_no'];
require __DIR__ . '/../includes/header.php';
page_header($b['bill_no'], e($b['partner']) . ' · ' . status_badge($b['status']) . ($b['supplier_ref'] ? ' · ref ' . e($b['supplier_ref']) : ''), $b['file_path'] ? '<a class="btn btn-secondary" href="' . e(file_url('bill', $id)) . '">' . icon('paperclip', 15) . ' Supplier invoice</a>' : '', [['Supplier bills', '/finance/bills.php'], [$b['bill_no'], null]]);
nav_finance_ap();
if (in_array($b['status'], ['pending_review', 'disputed']) && can('bills.manage')) echo next_step('scale', 'Held for review — differs from the expected cost', 'Compare the billed amounts with the job estimates below. Approve it if the cost is valid, or dispute it with the supplier.', '<form method="post" class="flex gap-2">' . csrf_field() . '<input class="form-control sm" name="note" placeholder="Note / dispute reason"><button class="btn btn-danger-outline btn-sm" name="action" value="dispute" data-no-busy>Dispute</button><button class="btn btn-success btn-sm" name="action" value="approve" data-no-busy>Approve & post</button></form>', 'warn');
elseif (in_array($b['status'], ['approved', 'partial']) && can('supplier.pay')) echo next_step('banknote', fmt_ccy(bill_outstanding($b), $b['currency']) . ' to pay', 'Due ' . e(fmt_date($b['due_date'])) . '.', btn_link('/finance/bill_payment_form.php?partner_id=' . $b['partner_id'] . '&bill_id=' . $id, 'Pay supplier', 'banknote', 'btn btn-primary btn-sm'), $b['due_date'] < $today ? 'bad' : 'info');
?>
<div class="layout-2-1"><div class="grid-gap">
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Line</th><th>Job</th><th class="num">Expected</th><th class="num">Billed</th><th class="num">Difference</th></tr></thead><tbody><?php foreach ($lines as $l): $diff = $l['expected_amount'] !== null ? (float) $l['amount'] - (float) $l['expected_amount'] : null; ?><tr><td><?= e($l['description']) ?><div class="cell-sub mono"><?= e($l['code']) ?> · a/c <?= e($l['account_code']) ?></div></td><td><?= $l['shipment_id'] ? shipment_link(['id' => $l['shipment_id'], 'job_no' => $l['job_no']]) : '—' ?></td><td class="num"><?= $l['expected_amount'] !== null ? number_format($l['expected_amount'], 2) : '<span class="text-muted">unplanned</span>' ?></td><td class="num strong"><?= number_format($l['amount'], 2) ?></td><td class="num <?= $diff > 0.5 ? 'text-error strong' : ($diff < -0.5 ? 'text-success' : '') ?>"><?= $diff === null ? '—' : ($diff > 0 ? '+' : '') . number_format($diff, 2) ?></td></tr><?php endforeach; ?></tbody>
  <tfoot><tr><td colspan="3" class="text-right">Subtotal / tax</td><td class="num"><?= number_format($b['subtotal'], 2) ?> / <?= number_format($b['tax'], 2) ?></td><td></td></tr><tr><td colspan="3" class="text-right strong">Total <?= e($b['currency']) ?></td><td class="num strong"><?= number_format($b['total'], 2) ?></td><td></td></tr></tfoot></table></div></div>
<div class="card flush"><div class="card-head"><h3>Payments</h3></div><div class="table-wrap"><table class="data-table"><tbody><?php foreach ($pays as $p): ?><tr><td class="mono"><?= e($p['pay_no']) ?></td><td><?= e(fmt_date($p['pay_date'])) ?></td><td><?= e(method_label($p['method'])) ?></td><td class="num"><?= fmt_ccy($p['amount'], $b['currency']) ?></td></tr><?php endforeach; ?></tbody></table><?php if (!$pays) echo '<div class="empty-state"><div class="hint">Not paid yet.</div></div>'; ?></div></div></div>
<div class="card"><h3 class="mb-3">Summary</h3><dl class="desc-list"><dt>Bill date</dt><dd><?= e(fmt_date($b['bill_date'])) ?></dd><dt>Due</dt><dd><?= e(fmt_date($b['due_date'])) ?></dd><dt>Currency</dt><dd><?= e($b['currency']) ?> @ <?= rtrim(rtrim(number_format($b['exchange_rate'], 4), '0'), '.') ?></dd><dt>Paid</dt><dd><?= fmt_ccy($b['paid'], $b['currency']) ?></dd><dt class="strong">Outstanding</dt><dd class="strong"><?= fmt_ccy(bill_outstanding($b), $b['currency']) ?></dd><dt>Recorded by</dt><dd><?= e($b['creator']) ?></dd></dl><?php if ($b['notes']): ?><div class="callout mt-3"><?= e($b['notes']) ?></div><?php endif; ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
