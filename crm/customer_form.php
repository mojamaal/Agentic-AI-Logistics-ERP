<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('crm.edit');
$pdo = db(); $id = input_int($_GET, 'id'); $c = null; $errors = []; $canCredit = can('customers.credit');
if ($id) { $s = $pdo->prepare('SELECT * FROM customers WHERE id = :i'); $s->execute([':i' => $id]); $c = $s->fetch(); if (!$c) { flash('error', 'Customer not found.'); redirect('/crm/customers.php'); } }

if (is_post()) {
    verify_csrf();
    $name = input($_POST, 'name'); $email = input($_POST, 'email'); $bemail = input($_POST, 'billing_email');
    if ($name === '') $errors[] = 'Enter the customer name.';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid e-mail address.';
    if ($bemail !== '' && !filter_var($bemail, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid billing e-mail address.';
    $limit = $canCredit ? max(0, input_float($_POST, 'credit_limit')) : (float) ($c['credit_limit'] ?? 0);
    $terms = $canCredit ? max(0, input_int($_POST, 'payment_terms_days')) : (int) ($c['payment_terms_days'] ?? 0);
    $d = [':n' => $name, ':t' => input($_POST, 'customer_type', 'importer'), ':cp' => input($_POST, 'contact_person') ?: null, ':e' => $email ?: null, ':p' => input($_POST, 'phone') ?: null, ':a' => input($_POST, 'address') ?: null, ':ci' => input($_POST, 'city') ?: null,
        ':co' => input($_POST, 'country', 'Sri Lanka'), ':rn' => input($_POST, 'reg_no') ?: null, ':tx' => input($_POST, 'tax_no') ?: null, ':ba' => input($_POST, 'billing_address') ?: null, ':be' => $bemail ?: null,
        ':cu' => input($_POST, 'currency', 'USD'), ':o' => input_int($_POST, 'owner_id') ?: null, ':b' => input_int($_POST, 'branch_id') ?: null, ':nt' => input($_POST, 'notes') ?: null];
    if (!$errors) {
        try {
            if ($c) {
                $pdo->prepare('UPDATE customers SET name=:n, customer_type=:t, contact_person=:cp, email=:e, phone=:p, address=:a, city=:ci, country=:co, reg_no=:rn, tax_no=:tx, billing_address=:ba, billing_email=:be, currency=:cu, owner_id=:o, branch_id=:b, notes=:nt, credit_limit=:cl, payment_terms_days=:pt, is_active=:act WHERE id=:id')
                    ->execute($d + [':cl' => $limit, ':pt' => $terms, ':act' => isset($_POST['is_active']) ? 1 : 0, ':id' => $c['id']]);
                $cid = (int) $c['id'];
                if ((float) $c['credit_limit'] !== $limit) log_change('credit_limit_change', 'Credit limit', format_money($c['credit_limit']), format_money($limit), 'customer', $cid, $name);
                if ((int) $c['payment_terms_days'] !== $terms) log_change('payment_terms_change', 'Payment terms', (int) $c['payment_terms_days'] . ' days', $terms . ' days', 'customer', $cid, $name);
                if ((int) $c['owner_id'] !== (int) $d[':o']) log_change('customer_update', 'Account manager', user_name((int) $c['owner_id']), user_name((int) $d[':o']), 'customer', $cid, $name);
                log_activity('customer_update', "Updated customer $name", 'customer', $cid);
            } else {
                $code = 'C' . str_pad((string) ((int) $pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(code, 2) AS UNSIGNED)),0) FROM customers WHERE code REGEXP '^C[0-9]+$'")->fetchColumn() + 1), 4, '0', STR_PAD_LEFT);
                $pdo->prepare('INSERT INTO customers (code, name, customer_type, contact_person, email, phone, address, city, country, reg_no, tax_no, billing_address, billing_email, currency, owner_id, branch_id, notes, credit_limit, payment_terms_days, created_by) VALUES (:code,:n,:t,:cp,:e,:p,:a,:ci,:co,:rn,:tx,:ba,:be,:cu,:o,:b,:nt,:cl,:pt,:u)')
                    ->execute($d + [':code' => $code, ':cl' => $limit, ':pt' => $terms, ':u' => current_user()['id']]);
                $cid = (int) $pdo->lastInsertId();
                log_activity('customer_create', "Created customer $name ($code)", 'customer', $cid);
            }
            flash('success', "$name saved." . (!$canCredit && !$c ? ' Credit limit and payment terms can be set by a Sales Manager or Accounts.' : ''));
            redirect('/crm/customer_view.php?id=' . $cid);
        } catch (PDOException $e) { error_log($e->getMessage()); $errors[] = 'Could not save the customer.'; }
    }
    $c = array_merge($c ?? [], ['name' => $name, 'customer_type' => $d[':t'], 'contact_person' => input($_POST, 'contact_person'), 'email' => $email, 'phone' => input($_POST, 'phone'), 'address' => input($_POST, 'address'), 'city' => input($_POST, 'city'), 'country' => input($_POST, 'country'),
        'reg_no' => input($_POST, 'reg_no'), 'tax_no' => input($_POST, 'tax_no'), 'billing_address' => input($_POST, 'billing_address'), 'billing_email' => $bemail, 'currency' => $d[':cu'], 'owner_id' => $d[':o'], 'branch_id' => $d[':b'], 'notes' => input($_POST, 'notes'), 'credit_limit' => $limit, 'payment_terms_days' => $terms, 'is_active' => isset($_POST['is_active']) ? 1 : 0]);
}
$v = fn($k, $d = '') => $c[$k] ?? $d; $editing = $c && isset($c['id']);
$pageTitle = $editing ? 'Edit ' . $c['name'] : 'New customer';
require __DIR__ . '/../includes/header.php';
page_header($editing ? 'Edit customer' : 'New customer', 'Who they are, who looks after them and how they pay.', btn_link($editing ? '/crm/customer_view.php?id=' . $c['id'] : '/crm/customers.php', 'Cancel'), [['Customers', '/crm/customers.php'], [$editing ? $c['name'] : 'New customer', null]]);
foreach ($errors as $er) echo '<div class="alert alert-error">' . icon('alert-circle', 18) . '<span>' . e($er) . '</span></div>';
?>
<form method="post"><?= csrf_field() ?>
<div class="grid grid-2 mb-4">
  <div class="card"><h3 class="mb-4">Business details</h3>
    <?= fld('Customer / company name', 'name', $v('name'), 'text', 'required maxlength="150" autofocus') ?>
    <div class="form-row"><?= sel('Customer type', 'customer_type', customer_types(), $v('customer_type', 'importer'), null) ?><?= fld('Business registration no.', 'reg_no', $v('reg_no'), 'text', 'maxlength="60"', '', true) ?></div>
    <div class="form-row"><?= fld('Contact person', 'contact_person', $v('contact_person')) ?><?= fld('Telephone', 'phone', $v('phone'), 'tel') ?></div>
    <?= fld('E-mail', 'email', $v('email'), 'email', '', '', true) ?>
    <?= fld('Address', 'address', $v('address'), 'text', 'maxlength="255"') ?>
    <div class="form-row"><?= fld('City', 'city', $v('city')) ?><?= fld('Country', 'country', $v('country', 'Sri Lanka')) ?></div>
    <?= fld('Notes', 'notes', $v('notes'), 'text', 'maxlength="500"', '', true) ?></div>
  <div class="grid-gap">
    <div class="card"><h3 class="mb-4">Billing</h3>
      <div class="form-row"><?= fld('Tax / VAT no.', 'tax_no', $v('tax_no'), 'text', '', '', true) ?><?= sel('Invoice currency', 'currency', rows_to_pairs(array_map(fn($k) => ['id' => $k, 'name' => $k], array_keys(currency_rates()))), $v('currency', 'USD'), null) ?></div>
      <?= fld('Billing address', 'billing_address', $v('billing_address'), 'text', 'maxlength="255"', 'Leave empty to use the address above.', true) ?>
      <?= fld('Billing e-mail', 'billing_email', $v('billing_email'), 'email', '', 'Invoices are sent here.', true) ?></div>
    <div class="card"><h3 class="mb-2">Credit & payment terms</h3>
      <?php if (!$canCredit): ?><div class="callout mb-3">Credit limits and payment terms are set by a Sales Manager or Accounts.</div><?php endif; ?>
      <div class="form-row"><?= fld('Credit limit (' . base_currency() . ')', 'credit_limit', $v('credit_limit', '0'), 'number', 'step="1000" min="0" ' . ($canCredit ? '' : 'readonly'), '0 = no credit (advance payment).') ?><?= fld('Payment terms (days)', 'payment_terms_days', $v('payment_terms_days', '0'), 'number', 'min="0" ' . ($canCredit ? '' : 'readonly'), 'Invoices fall due after this many days.') ?></div></div>
    <div class="card"><h3 class="mb-3">Ownership</h3><div class="form-row"><?= sel('Account manager', 'owner_id', user_pairs(['sales', 'sales_manager']), $v('owner_id', current_user()['id']), '—') ?><?= sel('Home branch', 'branch_id', branch_pairs(), $v('branch_id', current_user()['branch_id'] ?? ''), 'Shared') ?></div>
      <?php if ($editing): ?><label class="check mt-2"><input type="checkbox" name="is_active" <?= !empty($c['is_active']) ? 'checked' : '' ?>> Customer is active</label><?php endif; ?></div>
  </div>
</div>
<div class="action-bar"><span class="text-muted text-sm">Credit limit and terms changes are recorded in the audit log.</span><button class="btn btn-primary btn-lg" type="submit"><?= icon('save', 16) ?> Save customer</button></div>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
