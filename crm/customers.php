<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('crm.view');
$pdo = db(); $q = input($_GET, 'q'); $type = input($_GET, 'type'); $filter = input($_GET, 'filter'); $owner = input_int($_GET, 'owner');
$page = max(1, input_int($_GET, 'page', 1)); $per = 40;
$where = '1=1'; $p = [];
if ($q !== '') { $where .= ' AND (c.name LIKE :q1 OR c.code LIKE :q2 OR c.contact_person LIKE :q3 OR c.phone LIKE :q4 OR c.email LIKE :q5)'; $p += [':q1' => "%$q%", ':q2' => "%$q%", ':q3' => "%$q%", ':q4' => "%$q%", ':q5' => "%$q%"]; }
if ($type) { $where .= ' AND c.customer_type = :t'; $p[':t'] = $type; }
if ($owner) { $where .= ' AND c.owner_id = :o'; $p[':o'] = $owner; }
$where .= $filter === 'inactive' ? ' AND c.is_active = 0' : ' AND c.is_active = 1';
$out = "COALESCE((SELECT SUM((i.total - i.paid - i.credited) * i.exchange_rate) FROM invoices i WHERE i.customer_id = c.id AND i.status IN ('issued','partial')),0)";
$ovd = "COALESCE((SELECT SUM((i.total - i.paid - i.credited) * i.exchange_rate) FROM invoices i WHERE i.customer_id = c.id AND i.status IN ('issued','partial') AND i.due_date < CURDATE()),0)";
$having = $filter === 'overdue' ? 'HAVING overdue > 0.005' : ($filter === 'over_limit' ? 'HAVING c.credit_limit > 0 AND outstanding > c.credit_limit' : '');
$st = $pdo->prepare("SELECT c.*, u.full_name AS owner_name, ($out) AS outstanding, ($ovd) AS overdue, (SELECT COUNT(*) FROM shipments s WHERE s.customer_id = c.id AND s.status <> 'cancelled') AS jobs,
    (SELECT MAX(s.created_at) FROM shipments s WHERE s.customer_id = c.id) AS last_job FROM customers c LEFT JOIN users u ON u.id = c.owner_id WHERE $where $having ORDER BY c.name");
$st->execute($p); $all = $st->fetchAll(); $total = count($all); $rows = array_slice($all, ($page - 1) * $per, $per);
$pageTitle = 'Customers';
require __DIR__ . '/../includes/header.php';
page_header('Customers', 'Importers, exporters and traders — with credit terms, agreed rates and their full shipment history.', can('crm.edit') ? btn_link('/crm/customer_form.php', 'New customer', 'plus', 'btn btn-primary') : '');
nav_crm();
?>
<div class="card flush">
  <div style="padding:16px 16px 0;"><form method="get" class="filter-bar">
    <div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Name, code, contact, phone or e-mail"></div>
    <select class="form-control" name="type" onchange="this.form.submit()"><option value="">All types</option><?= pair_options(customer_types(), $type) ?></select>
    <select class="form-control" name="owner" onchange="this.form.submit()"><option value="">All account managers</option><?= pair_options(user_pairs(['sales', 'sales_manager']), $owner) ?></select>
    <?= filter_chips('filter', ['' => 'Active', 'overdue' => 'Overdue', 'over_limit' => 'Over credit limit', 'inactive' => 'Inactive'], $filter) ?></form></div>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Customer</th><th>Type</th><th>Account manager</th><th>Terms</th><th style="width:170px">Credit used</th><th class="num">Outstanding</th><th class="num">Jobs</th><th>Last job</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $c): $lim = (float) $c['credit_limit']; $pct = $lim > 0 ? min(100, max(0, $c['outstanding']) / $lim * 100) : 0; $over = $lim > 0 && $c['outstanding'] > $lim; ?>
    <tr class="<?= $c['is_active'] ? '' : 'row-muted' ?>"><td><a class="strong link" href="<?= e(app_url('/crm/customer_view.php?id=' . $c['id'])) ?>"><?= e($c['name']) ?></a><div class="cell-sub"><span class="mono"><?= e($c['code']) ?></span> · <?= e($c['contact_person']) ?> <?= e($c['phone']) ?></div></td>
      <td class="text-secondary"><?= e(customer_types()[$c['customer_type']]) ?></td><td class="text-secondary"><?= e($c['owner_name'] ?: '—') ?></td><td class="text-secondary nowrap"><?= (int) $c['payment_terms_days'] ? (int) $c['payment_terms_days'] . ' days' : 'Advance' ?></td>
      <td><?php if ($lim > 0): ?><div class="text-sm"><?= format_money_short(max(0, $c['outstanding'])) ?> of <?= format_money_short($lim) ?></div><div class="meter mt-1 <?= $over ? 'bad' : ($pct > 80 ? 'warn' : '') ?>"><span style="width:<?= round($pct) ?>%"></span></div><?php else: ?><span class="text-muted text-sm">No credit</span><?php endif; ?></td>
      <td class="num strong"><?= $c['outstanding'] > 0.005 ? format_money($c['outstanding']) : '<span class="text-muted">—</span>' ?><?= $c['overdue'] > 0.005 ? '<div class="text-error text-sm">' . format_money_short($c['overdue']) . ' overdue</div>' : '' ?></td>
      <td class="num"><?= (int) $c['jobs'] ?></td><td class="text-secondary nowrap"><?= e(fmt_date($c['last_job'])) ?></td>
      <td class="actions"><?php if (can('quotes.create') && $c['is_active']): ?><a class="btn btn-secondary btn-sm" href="<?= e(app_url('/sales/quote_form.php?customer_id=' . $c['id'])) ?>">Quote</a><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php if (!$rows) echo empty_state('contact', 'No customers found', 'Register a customer to start quoting and booking.'); ?></div>
  <?php render_pagination($page, $per, $total); ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
