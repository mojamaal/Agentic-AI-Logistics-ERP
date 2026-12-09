<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('bills.manage');
$pdo = db(); $errors = []; $pid = input_int($_GET, 'partner_id'); $sidF = input_int($_GET, 'shipment_id');
if (is_post()) {
    verify_csrf(); $pid = input_int($_POST, 'partner_id');
    try {
        $up = save_upload($_FILES['file'] ?? null, 'bills/' . date('Ym')); if (is_string($up)) throw new RuntimeException($up);
        $lines = []; foreach ($_POST['l_desc'] ?? [] as $i => $d) { $charge = input_int($_POST['l_charge'] ?? [], (string) $i); $amt = (float) ($_POST['l_amount'][$i] ?? 0); if ($amt <= 0) continue; $lines[] = ['shipment_id' => (int) ($_POST['l_ship'][$i] ?? 0) ?: null, 'charge_id' => $charge ?: null, 'charge_code_id' => (int) ($_POST['l_code'][$i] ?? 0) ?: null, 'description' => trim($d) ?: 'Supplier charge', 'amount' => $amt, 'tax_amount' => (float) ($_POST['l_tax'][$i] ?? 0)]; }
        $bid = bill_create($pid, input($_POST, 'supplier_ref') ?: null, input_date($_POST, 'bill_date', app_today()), input_date($_POST, 'due_date'), input($_POST, 'currency', 'USD'), $lines, input($_POST, 'notes') ?: null, $up['path'] ?? null);
        $b = $pdo->query('SELECT * FROM supplier_bills WHERE id = ' . $bid)->fetch();
        flash($b['status'] === 'pending_review' ? 'warning' : 'success', $b['status'] === 'pending_review' ? 'Bill ' . $b['bill_no'] . ' differs from the expected job cost and was held for review.' : 'Bill ' . $b['bill_no'] . ' recorded and posted to payables.'); redirect('/finance/bill_view.php?id=' . $bid);
    } catch (RuntimeException $e) { $errors[] = $e->getMessage(); }
}
// open buy charges that can be matched
$open = $pdo->query("SELECT c.id, c.shipment_id, c.description, c.amount, c.currency, c.partner_id, s.job_no FROM shipment_charges c JOIN shipments s ON s.id = c.shipment_id WHERE c.side = 'buy' AND c.status = 'estimated' AND s.status NOT IN ('cancelled') ORDER BY s.id DESC LIMIT 400")->fetchAll();
$partnerCurr = array_column($pdo->query('SELECT id, currency FROM partners')->fetchAll(), 'currency', 'id');
$shipments = rows_to_pairs($pdo->query("SELECT id, job_no AS name FROM shipments WHERE status <> 'cancelled' ORDER BY id DESC LIMIT 200")->fetchAll());
$pageTitle = 'Record supplier bill';
require __DIR__ . '/../includes/header.php';
page_header('Record supplier bill', 'Match each line to the expected charge on the job — differences from the expected cost are flagged for review.', btn_link('/finance/bills.php', 'Cancel'), [['Supplier bills', '/finance/bills.php'], ['New', null]]);
nav_finance_ap();
foreach ($errors as $er) echo '<div class="alert alert-error">' . icon('alert-circle', 18) . '<span>' . e($er) . '</span></div>';
?>
<form method="post" enctype="multipart/form-data" id="billForm"><?= csrf_field() ?>
<div class="card mb-4"><div class="form-grid-2"><?= sel('Supplier', 'partner_id', partner_pairs(), $pid, 'Choose…', 'required id="bPartner"') ?><?= fld('Supplier invoice no.', 'supplier_ref', input($_POST, 'supplier_ref'), 'text', 'maxlength="60"', 'Duplicates are blocked.', true) ?>
  <div class="form-row"><?= fld('Bill date', 'bill_date', app_today(), 'date', 'required') ?><?= fld('Due date', 'due_date', '', 'date', '', 'Defaults to the supplier’s payment terms.', true) ?></div><div class="form-row"><?= sel('Currency', 'currency', rows_to_pairs(array_map(fn($k) => ['id' => $k, 'name' => $k], array_keys(currency_rates()))), 'USD', null, 'id="bCcy"') ?><div class="form-group"><label>Attach invoice <span class="label-opt">(PDF / image)</span></label><input class="form-control" type="file" name="file"></div></div></div></div>
<div class="card mb-4"><div class="card-head"><div><h3>Lines</h3><div class="sub">Pick the expected charge to match, or enter an unplanned cost against a job.</div></div><button type="button" class="btn btn-secondary btn-sm" id="addBL"><?= icon('plus', 14) ?> Add line</button></div>
  <div class="table-wrap"><table class="data-table line-editor"><thead><tr><th style="min-width:260px">Match to expected charge</th><th>Job</th><th>Description</th><th class="num">Amount billed</th><th class="num">Expected</th><th class="num">Tax</th><th></th></tr></thead><tbody id="blBody"></tbody></table></div></div>
<template id="blTpl"><tr><td><select class="form-control mch" name="l_charge[]"><option value="">— not matched / unplanned —</option></select></td><td><select class="form-control" name="l_ship[]" style="width:130px"><option value="">—</option><?php foreach ($shipments as $k => $v) echo '<option value="' . (int) $k . '">' . e($v) . '</option>'; ?></select></td><td><input class="form-control" name="l_desc[]" maxlength="200"></td><td><input class="form-control num-input" style="width:104px" type="number" step="0.01" min="0" name="l_amount[]"></td><td class="num exp text-muted">—</td><td><input class="form-control num-input" style="width:80px" type="number" step="0.01" min="0" name="l_tax[]" value="0"></td><td><button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('tr').remove()">&times;</button></td></tr></template>
<div class="card mb-4"><?= txt('Notes', 'notes', '', 2) ?></div>
<div class="action-bar"><span class="text-muted text-sm" id="blTotal">Total 0.00</span><button class="btn btn-primary btn-lg" type="submit"><?= icon('save', 16) ?> Record bill</button></div></form>
<script>
(function(){
  var open=<?= json_encode($open) ?>, partnerCcy=<?= json_encode($partnerCurr) ?>, body=document.getElementById('blBody'), tpl=document.getElementById('blTpl'), P=document.getElementById('bPartner'), C=document.getElementById('bCcy'), prefShip=<?= $sidF ?>;
  function options(sel){ var pid=P.value, h='<option value="">— not matched / unplanned —</option>'; open.forEach(function(o){ if(pid && o.partner_id && String(o.partner_id)!==pid) return; h+='<option value="'+o.id+'" data-ship="'+o.shipment_id+'" data-amt="'+o.amount+'" data-ccy="'+o.currency+'" data-desc="'+o.description.replace(/"/g,'&quot;')+'">'+o.job_no+' · '+o.description+' ('+o.currency+' '+Number(o.amount).toFixed(2)+')</option>'; }); sel.innerHTML=h; }
  function add(){ var tr=tpl.content.firstElementChild.cloneNode(true); body.appendChild(tr); options(tr.querySelector('.mch')); return tr; }
  body.addEventListener('change',function(e){ if(!e.target.classList.contains('mch')) return; var o=e.target.selectedOptions[0], tr=e.target.closest('tr'); if(o&&o.value){ tr.querySelector('[name="l_ship[]"]').value=o.dataset.ship; tr.querySelector('[name="l_desc[]"]').value=o.dataset.desc; tr.querySelector('[name="l_amount[]"]').value=o.dataset.amt; tr.querySelector('.exp').textContent=Number(o.dataset.amt).toFixed(2)+' '+o.dataset.ccy; if(o.dataset.ccy) C.value=o.dataset.ccy; } else tr.querySelector('.exp').textContent='—'; tot(); });
  function tot(){ var s=0; body.querySelectorAll('[name="l_amount[]"]').forEach(function(i){s+=parseFloat(i.value)||0;}); body.querySelectorAll('[name="l_tax[]"]').forEach(function(i){s+=parseFloat(i.value)||0;}); document.getElementById('blTotal').textContent='Total '+C.value+' '+s.toFixed(2); }
  body.addEventListener('input',tot); C.addEventListener('change',tot);
  P.addEventListener('change',function(){ if(partnerCcy[P.value]) C.value=partnerCcy[P.value]; body.querySelectorAll('.mch').forEach(options); });
  document.getElementById('addBL').onclick=add; var first=add(); if(P.value&&partnerCcy[P.value]) C.value=partnerCcy[P.value];
  if(prefShip){ first.querySelector('[name="l_ship[]"]').value=prefShip; }
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
