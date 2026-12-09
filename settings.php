<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_permission('settings.manage');
$pdo = db();

if (is_post()) {
    verify_csrf();
    $section = input($_POST, 'section');
    try {
        if ($section === 'company' || $section === 'defaults') {
            $keys = $section === 'company'
                ? ['company_name', 'company_address', 'company_city', 'company_phone', 'company_email', 'tax_name', 'tax_no', 'bank_details']
                : ['quote_validity_days', 'min_margin_pct', 'air_volumetric_divisor', 'default_terms', 'quote_terms', 'mail_enabled'];
            foreach ($keys as $k) {
                $v = $k === 'mail_enabled' ? (isset($_POST[$k]) ? '1' : '0') : trim((string) ($_POST[$k] ?? ''));
                if ($k === 'air_volumetric_divisor' && (float) $v < 1000) throw new RuntimeException('The air volumetric divisor is normally 6000 (cm³ per kg).');
                $old = setting($k);
                if ($old !== $v) { $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (:k,:v) ON DUPLICATE KEY UPDATE setting_value = :v2')->execute([':k' => $k, ':v' => $v, ':v2' => $v]); log_change('setting_change', $k, mb_substr($old, 0, 80), mb_substr($v, 0, 80), 'setting', null); }
            }
            flash('success', 'Settings saved.');
        } elseif ($section === 'rules') {
            foreach ($pdo->query('SELECT * FROM approval_rules')->fetchAll() as $r) {
                $k = $r['rule_key']; $en = isset($_POST['en_' . $k]) ? 1 : 0; $th = $r['threshold'] === null ? null : (float) ($_POST['th_' . $k] ?? $r['threshold']); $role = input($_POST, 'role_' . $k, $r['approver_role']);
                if (!isset(role_definitions()[$role])) $role = $r['approver_role'];
                if ((int) $r['enabled'] !== $en || (float) $r['threshold'] !== (float) $th || $r['approver_role'] !== $role) {
                    $pdo->prepare('UPDATE approval_rules SET enabled = :e, threshold = :t, approver_role = :r WHERE rule_key = :k')->execute([':e' => $en, ':t' => $th, ':r' => $role, ':k' => $k]);
                    log_activity('approval_rule_change', $r['label'] . ': ' . ($en ? 'on' : 'off') . ($th !== null ? ' · threshold ' . $th : '') . ' · approver ' . role_label($role), 'approval_rule', null);
                }
            }
            flash('success', 'Approval rules saved.');
        }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/settings.php?tab=' . urlencode(input($_GET, 'tab', 'company')));
}
$pageTitle = 'Settings';
require __DIR__ . '/includes/header.php';
page_header('Settings', 'Company details, defaults, approval workflows and notifications.');
$tab = render_tabs(['company' => ['Company', 'building-2'], 'defaults' => ['Defaults & pricing', 'sliders-horizontal'], 'rules' => ['Approval workflows', 'shield-check'], 'more' => ['Workflows & master data', 'workflow']], 'company');
if ($tab === 'company'): ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="section" value="company"><h3 class="mb-4">Company details <span class="text-muted text-sm" style="font-weight:500">(printed on quotations, invoices and shipping documents)</span></h3>
  <div class="form-grid-2"><?= fld('Company name', 'company_name', setting('company_name'), 'text', 'required') ?><?= fld('E-mail', 'company_email', setting('company_email'), 'email') ?>
  <?= fld('Address', 'company_address', setting('company_address')) ?><?= fld('City (for “place of issue”)', 'company_city', setting('company_city')) ?>
  <?= fld('Phone', 'company_phone', setting('company_phone')) ?><div class="form-row"><?= fld('Tax name', 'tax_name', setting('tax_name', 'VAT')) ?><?= fld('Tax registration no.', 'tax_no', setting('tax_no')) ?></div></div>
  <?= txt('Bank details (shown on invoices)', 'bank_details', setting('bank_details'), 4) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('save', 15) ?> Save</button></div></form>
<?php elseif ($tab === 'defaults'): ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="section" value="defaults"><h3 class="mb-4">Defaults</h3>
  <div class="form-grid-2"><?= fld('Quotation validity (days)', 'quote_validity_days', setting('quote_validity_days', '14'), 'number', 'min="1"') ?><?= fld('Minimum target margin (%)', 'min_margin_pct', setting('min_margin_pct', '10'), 'number', 'step="0.1"', 'Used to flag low-margin quotations and jobs.') ?>
  <?= fld('Air volumetric divisor (cm³ per kg)', 'air_volumetric_divisor', setting('air_volumetric_divisor', '6000'), 'number', 'min="1000"', 'IATA standard is 6000 (1 m³ = 166.67 kg).') ?></div>
  <?= txt('Quotation terms & conditions', 'quote_terms', setting('quote_terms'), 3) ?><?= txt('Invoice terms', 'default_terms', setting('default_terms'), 3) ?>
  <label class="check"><input type="checkbox" name="mail_enabled" <?= setting('mail_enabled') === '1' ? 'checked' : '' ?>> Send e-mails through the server’s mail function (otherwise e-mails are recorded in the e-mail log only)</label>
  <p class="text-muted text-sm mt-2">Base currency is <strong><?= e(base_currency()) ?></strong>. Exchange rates and tax codes are maintained under Master Data.</p>
  <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('save', 15) ?> Save</button></div></form>
<?php elseif ($tab === 'rules'): $rules = $pdo->query('SELECT * FROM approval_rules')->fetchAll(); ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="section" value="rules"><h3>Approval workflows</h3><p class="text-muted mb-4">Choose which activities need a manager’s approval and who approves them.</p>
  <?php foreach ($rules as $r): ?>
  <div style="display:grid;grid-template-columns:minmax(220px,2fr) 150px 190px;gap:14px;align-items:center;padding:14px 0;border-bottom:1px solid var(--border)">
    <div><label class="check"><input type="checkbox" name="en_<?= e($r['rule_key']) ?>" <?= $r['enabled'] ? 'checked' : '' ?>> <strong><?= e($r['label']) ?></strong></label><div class="text-muted text-sm" style="margin-left:26px"><?= e($r['description']) ?></div></div>
    <div><?php if ($r['threshold'] !== null): ?><div class="input-group"><input class="form-control num-input" type="number" step="0.1" name="th_<?= e($r['rule_key']) ?>" value="<?= e(rtrim(rtrim($r['threshold'], '0'), '.') ?: '0') ?>"></div><div class="form-hint"><?= e($r['threshold_unit']) ?></div><?php else: ?><span class="text-muted text-sm">No threshold</span><?php endif; ?></div>
    <div><select class="form-control" name="role_<?= e($r['rule_key']) ?>"><?php foreach (['owner', 'sales_manager', 'ops_manager', 'accountant'] as $ro): ?><option value="<?= $ro ?>" <?= $r['approver_role'] === $ro ? 'selected' : '' ?>><?= e(role_label($ro)) ?></option><?php endforeach; ?></select><div class="form-hint">Approver</div></div>
  </div><?php endforeach; ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('save', 15) ?> Save rules</button></div></form>
<?php else: ?>
<div class="grid grid-2"><a class="card" href="<?= e(app_url('/master/workflows.php')) ?>"><div class="icon-tile blue mb-3"><?= icon('workflow', 20) ?></div><h3>Import & export workflows</h3><p class="text-muted">Configure the milestones every import and export job follows — per mode, with owners, expected-date rules and customer visibility.</p></a>
<a class="card" href="<?= e(app_url('/master/index.php')) ?>"><div class="icon-tile purple mb-3"><?= icon('database', 20) ?></div><h3>Master data</h3><p class="text-muted">Ports, charge codes, currencies, tax codes, branches and required documents.</p></a></div>
<?php endif; require __DIR__ . '/includes/footer.php'; ?>
