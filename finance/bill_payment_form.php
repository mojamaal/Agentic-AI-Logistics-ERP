<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('supplier.pay');
$pdo = db(); $pid = input_int($_GET, 'partner_id'); $billF = input_int($_GET, 'bill_id'); $errors = [];
if (is_post()) {
    verify_csrf(); $pid = input_int($_POST, 'partner_id');
    try { $ccy = input($_POST, 'currency', 'USD'); $id = supplier_payment_record($pid, input_date($_POST, 'pay_date', app_today()), input($_POST, 'method', 'bank_transfer'), $ccy, input_float($_POST, 'exchange_rate') ?: fx_rate($ccy), input_float($_POST, 'amount'), array_map('floatval', $_POST['alloc'] ?? []), input($_POST, 'reference') ?: null, input($_POST, 'notes') ?: null);
        flash('success', 'Payment ' . $pdo->query('SELECT pay_no FROM supplier_payments WHERE id = ' . $id)->fetchColumn() . ' recorded.'); redirect('/finance/bill_payments.php?highlight=' . $id); }
    catch (RuntimeException $e) { $errors[] = $e->getMessage(); }
}
$bills = $pid ? $pdo->query("SELECT * FROM supplier_bills WHERE partner_id = $pid AND status IN ('approved','partial') ORDER BY due_date")->fetchAll() : [];
$defCcy = $bills ? $bills[0]['currency'] : ($pid ? $pdo->query("SELECT currency FROM partners WHERE id = $pid")->fetchColumn() : 'USD');
$pageTitle = 'Pay supplier';
require __DIR__ . '/../includes/header.php';
page_header('Pay supplier', 'Choose the supplier, tick the bills being paid. Exchange differences are posted automatically.', btn_link('/finance/bill_payments.php', 'Cancel'), [['Supplier payments', '/finance/bill_payments.php'], ['New', null]]);
nav_finance_ap();
foreach ($errors as $er) echo '<div class="alert alert-error">' . icon('alert-circle', 18) . '<span>' . e($er) . '</span></div>';
?>
<form method="get" class="card mb-4"><div class="form-row"><?= sel('Supplier', 'partner_id', partner_pairs(), $pid, 'Choose a supplier…', 'onchange="this.form.submit()"') ?><div></div></div></form>
<?php if ($pid): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="partner_id" value="<?= $pid ?>"><div class="layout-2-1">
<div class="card flush"><div class="card-head"><h3>Approved bills</h3></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Bill</th><th>Due</th><th class="num">Outstanding</th><th style="width:140px">Pay</th></tr></thead><tbody><?php foreach ($bills as $b): $o = bill_outstanding($b); ?><tr><td><span class="mono strong"><?= e($b['bill_no']) ?></span> <span class="tag"><?= e($b['currency']) ?></span><div class="cell-sub"><?= e($b['supplier_ref']) ?></div></td><td><?= due_badge($b['due_date']) ?></td><td class="num"><?= number_format($o, 2) ?></td><td><input class="form-control num-input alloc" type="number" step="0.01" min="0" max="<?= e((string) $o) ?>" name="alloc[<?= (int) $b['id'] ?>]" value="<?= $billF === (int) $b['id'] ? e((string) $o) : '' ?>"></td></tr><?php endforeach; ?></tbody></table><?php if (!$bills) echo empty_state('check-circle-2', 'No approved bills to pay'); ?></div></div>
<div class="card"><h3 class="mb-3">Payment</h3><div class="form-row"><?= fld('Total paid', 'amount', '', 'number', 'step="0.01" min="0.01" required id="payAmt"', 'Must equal the sum of the amounts ticked.') ?><?= sel('Currency', 'currency', rows_to_pairs(array_map(fn($k) => ['id' => $k, 'name' => $k], array_keys(currency_rates()))), $defCcy, null, 'id="payCcy"') ?></div>
  <div class="form-row"><?= fld('Date', 'pay_date', app_today(), 'date', 'max="' . app_today() . '"') ?><?= sel('Method', 'method', money_methods(), 'bank_transfer', null) ?></div><?= fld('Exchange rate to ' . base_currency(), 'exchange_rate', rtrim(rtrim(number_format(fx_rate($defCcy), 4, '.', ''), '0'), '.'), 'number', 'step="0.0001" id="payRate"') ?><?= fld('Reference', 'reference', '', 'text', 'maxlength="80"', '', true) ?>
  <div class="callout" id="sumMsg">Selected 0.00</div><button class="btn btn-primary btn-block mt-3"><?= icon('banknote', 15) ?> Record payment</button></div></div></form>
<script>(function(){var rates=<?= json_encode(array_map(fn($c) => (float) $c['rate_to_base'], currency_rates())) ?>,a=document.getElementById('payAmt'),c=document.getElementById('payCcy'),r=document.getElementById('payRate');c.addEventListener('change',function(){r.value=rates[c.value]||1;});
function u(){var s=0;document.querySelectorAll('.alloc').forEach(function(i){s+=parseFloat(i.value)||0;});document.getElementById('sumMsg').textContent='Selected '+s.toFixed(2);if(!a.dataset.touched)a.value=s?s.toFixed(2):'';}
a.addEventListener('input',function(){a.dataset.touched=1;});document.querySelectorAll('.alloc').forEach(function(i){i.addEventListener('input',u);});u();})();</script><?php endif; require __DIR__ . '/../includes/footer.php'; ?>
