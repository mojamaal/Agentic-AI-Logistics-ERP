<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('payments.receive');
$pdo = db(); $cid = input_int($_GET, 'customer_id'); $invF = input_int($_GET, 'invoice_id'); $errors = [];
if (is_post()) {
    verify_csrf(); $cid = input_int($_POST, 'customer_id');
    try {
        $ccy = input($_POST, 'currency', 'USD'); $rate = input_float($_POST, 'exchange_rate') ?: fx_rate($ccy);
        if (!$cid) throw new RuntimeException('Choose the customer.');
        $alloc = array_map('floatval', $_POST['alloc'] ?? []);
        $pid = payment_record($cid, input_date($_POST, 'pay_date', app_today()), input($_POST, 'method', 'bank_transfer'), $ccy, $rate, input_float($_POST, 'amount'), $alloc, input($_POST, 'reference') ?: null, input($_POST, 'notes') ?: null);
        flash('success', 'Receipt ' . $pdo->query('SELECT receipt_no FROM payments WHERE id = ' . $pid)->fetchColumn() . ' recorded.'); redirect('/finance/payments.php?highlight=' . $pid);
    } catch (RuntimeException $e) { $errors[] = $e->getMessage(); }
}
$invoices = $cid ? $pdo->query("SELECT * FROM invoices WHERE customer_id = $cid AND status IN ('issued','partial') ORDER BY due_date")->fetchAll() : [];
$adv = $cid ? $pdo->query("SELECT * FROM payments WHERE customer_id = $cid AND amount - allocated > 0.004 ORDER BY id")->fetchAll() : [];
$defCcy = $invoices ? $invoices[0]['currency'] : 'USD';
$pageTitle = 'Record receipt';
require __DIR__ . '/../includes/header.php';
page_header('Record receipt', 'Choose the customer, then tick the invoices this payment settles. Foreign-currency receipts post the exchange difference automatically.', btn_link('/finance/payments.php', 'Cancel'), [['Receipts', '/finance/payments.php'], ['New', null]]);
nav_finance_ar();
foreach ($errors as $er) echo '<div class="alert alert-error">' . icon('alert-circle', 18) . '<span>' . e($er) . '</span></div>';
?>
<form method="get" class="card mb-4"><div class="form-row"><?= sel('Customer', 'customer_id', customer_pairs(), $cid, 'Choose a customer…', 'onchange="this.form.submit()"') ?><input type="hidden" name="invoice_id" value="<?= $invF ?: '' ?>"><div></div></div></form>
<?php if ($cid): ?>
<form method="post" id="payForm"><?= csrf_field() ?><input type="hidden" name="customer_id" value="<?= $cid ?>">
<div class="layout-2-1"><div class="card flush"><div class="card-head"><div><h3>Open invoices</h3><div class="sub">Enter how much of the payment goes to each invoice (in the invoice currency).</div></div></div>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Invoice</th><th>Due</th><th class="num">Balance</th><th style="width:140px">Apply</th></tr></thead><tbody><?php foreach ($invoices as $i): $b = invoice_outstanding($i); ?><tr><td><span class="mono strong"><?= e($i['invoice_no']) ?></span> <span class="tag"><?= e($i['currency']) ?></span></td><td><?= due_badge($i['due_date']) ?></td><td class="num"><?= number_format($b, 2) ?></td><td><input class="form-control num-input alloc" type="number" step="0.01" min="0" max="<?= e((string) $b) ?>" name="alloc[<?= (int) $i['id'] ?>]" data-bal="<?= e((string) $b) ?>" data-ccy="<?= e($i['currency']) ?>" value="<?= $invF === (int) $i['id'] ? e((string) $b) : '' ?>"></td></tr><?php endforeach; ?></tbody></table>
  <?php if (!$invoices) echo empty_state('receipt', 'No open invoices', 'Any amount received will be held as a customer advance.'); ?></div>
  <?php if ($adv): ?><div style="padding:12px 18px;border-top:1px solid var(--border)" class="text-sm"><?= icon('info', 13) ?> Customer holds <?= count($adv) ?> unallocated advance(s): <?= e(implode(', ', array_map(fn($a) => $a['receipt_no'] . ' (' . fmt_ccy($a['amount'] - $a['allocated'], $a['currency']) . ')', $adv))) ?>. Apply them from the receipt.</div><?php endif; ?></div>
  <div class="card"><h3 class="mb-3">Payment</h3><div class="form-row"><?= fld('Amount received', 'amount', '', 'number', 'step="0.01" min="0.01" required id="payAmt"') ?><?= sel('Currency', 'currency', rows_to_pairs(array_map(fn($k) => ['id' => $k, 'name' => $k], array_keys(currency_rates()))), $defCcy, null, 'id="payCcy"') ?></div>
    <div class="form-row"><?= fld('Date', 'pay_date', app_today(), 'date', 'max="' . app_today() . '"') ?><?= sel('Method', 'method', money_methods(), 'bank_transfer', null) ?></div>
    <?= fld('Exchange rate to ' . base_currency(), 'exchange_rate', rtrim(rtrim(number_format(fx_rate($defCcy), 4, '.', ''), '0'), '.'), 'number', 'step="0.0001" id="payRate"', 'Rate on the day the money was received — the difference to the invoice rate is posted as exchange gain / loss.') ?>
    <?= fld('Reference', 'reference', '', 'text', 'maxlength="80" placeholder="Bank ref, cheque no."', '', true) ?><?= fld('Notes', 'notes', '', 'text', '', '', true) ?>
    <div class="callout" id="allocMsg">Allocated 0.00 · unallocated 0.00 (held as customer advance).</div><button class="btn btn-primary btn-block mt-3"><?= icon('save', 15) ?> Record receipt</button></div></div></form>
<script>(function(){var rates=<?= json_encode(array_map(fn($c) => (float) $c['rate_to_base'], currency_rates())) ?>,amt=document.getElementById('payAmt'),ccy=document.getElementById('payCcy'),rate=document.getElementById('payRate');
ccy.addEventListener('change',function(){rate.value=rates[ccy.value]||1;});
function upd(){var s=0;document.querySelectorAll('.alloc').forEach(function(i){s+=parseFloat(i.value)||0;});var a=parseFloat(amt.value)||0;var el=document.getElementById('allocMsg');el.className='callout '+(s>a+0.005?'bad':'');el.textContent='Allocated '+s.toFixed(2)+' · '+(s>a+0.005?'MORE than received!':'unallocated '+(a-s).toFixed(2)+' (held as customer advance).');}
document.querySelectorAll('.alloc').forEach(function(i){i.addEventListener('input',upd);});amt.addEventListener('input',upd);
document.querySelectorAll('.alloc').forEach(function(i){if(i.value&&!amt.value){amt.value=i.value;}});upd();})();</script>
<?php endif; require __DIR__ . '/../includes/footer.php'; ?>
