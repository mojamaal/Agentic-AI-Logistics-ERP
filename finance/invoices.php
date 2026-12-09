<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('invoices.view');
$pdo = db(); $today = app_today(); $q = input($_GET, 'q'); $filter = input($_GET, 'filter'); $cust = input_int($_GET, 'customer'); $status = input($_GET, 'status'); $page = max(1, input_int($_GET, 'page', 1)); $per = 40;
$period = resolve_report_period('this_year'); $where = '1=1'; $p = [];
if ($filter !== 'overdue' && !isset($_GET['q']) && $status === '') { /* default: period */ }
$where .= ' AND i.invoice_date BETWEEN :f AND :t'; $p[':f'] = $period['from']; $p[':t'] = $period['to'];
if ($q !== '') { $where .= ' AND (i.invoice_no LIKE :q OR c.name LIKE :q2 OR s.job_no LIKE :q3)'; $p[':q'] = $p[':q2'] = $p[':q3'] = "%$q%"; }
if ($cust) { $where .= ' AND i.customer_id = :c'; $p[':c'] = $cust; } if ($status !== '') { $where .= ' AND i.status = :s'; $p[':s'] = $status; }
if ($filter === 'overdue') { $where = "i.status IN ('issued','partial') AND i.due_date < :tt"; $p = [':tt' => $today]; if ($q !== '') { $where .= ' AND (i.invoice_no LIKE :q OR c.name LIKE :q2)'; $p[':q'] = $p[':q2'] = "%$q%"; } }
$cnt = $pdo->prepare("SELECT COUNT(*) FROM invoices i JOIN customers c ON c.id = i.customer_id LEFT JOIN shipments s ON s.id = i.shipment_id WHERE $where"); $cnt->execute($p); $total = (int) $cnt->fetchColumn();
$st = $pdo->prepare("SELECT i.*, c.name AS customer, s.job_no FROM invoices i JOIN customers c ON c.id = i.customer_id LEFT JOIN shipments s ON s.id = i.shipment_id WHERE $where ORDER BY i.invoice_date DESC, i.id DESC LIMIT $per OFFSET " . (($page - 1) * $per)); $st->execute($p); $rows = $st->fetchAll();
$k = $pdo->query("SELECT COALESCE(SUM(CASE WHEN status IN ('issued','partial') THEN (total-paid-credited)*exchange_rate END),0) out_, COALESCE(SUM(CASE WHEN status IN ('issued','partial') AND due_date < CURDATE() THEN (total-paid-credited)*exchange_rate END),0) ovd, SUM(status = 'draft') drafts FROM invoices")->fetch();
$pageTitle = 'Customer Invoices';
require __DIR__ . '/../includes/header.php';
page_header('Customer invoices', 'Raised from each job’s approved selling charges — with payments, credit notes and ageing.', can('invoices.create') ? btn_link('/finance/invoice_create.php', 'New invoice', 'plus', 'btn btn-primary') : '');
nav_finance_ar();
?>
<div class="stat-strip"><div><div class="sl">Outstanding</div><div class="sv"><?= format_money_short($k['out_']) ?></div></div><div><div class="sl">Overdue</div><div class="sv <?= $k['ovd'] > 0 ? 'text-error' : '' ?>"><?= format_money_short($k['ovd']) ?></div></div><div><div class="sl">Draft invoices</div><div class="sv"><?= (int) $k['drafts'] ?></div></div><div><div class="sl">In this list</div><div class="sv"><?= number_format($total) ?></div></div></div>
<?php if ($filter !== 'overdue') render_period_filter($period, ['q' => $q, 'status' => $status, 'customer' => $cust ?: '']); ?>
<div class="card flush"><div style="padding:16px 16px 0;"><form method="get" class="filter-bar"><input type="hidden" name="from" value="<?= e($period['from']) ?>"><input type="hidden" name="to" value="<?= e($period['to']) ?>"><div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Invoice, customer or job"></div>
  <select class="form-control" name="customer" onchange="this.form.submit()"><option value="">All customers</option><?= pair_options(customer_pairs(), $cust) ?></select>
  <?= filter_chips('filter', ['' => 'All', 'overdue' => 'Overdue'], $filter) ?><?= filter_chips('status', ['' => 'Any status', 'draft' => 'Draft', 'issued' => 'Issued', 'partial' => 'Part paid', 'paid' => 'Paid', 'void' => 'Void'], $status) ?></form></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Invoice</th><th>Customer / job</th><th>Date</th><th>Due</th><th>Status</th><th class="num">Total</th><th class="num">Balance</th></tr></thead><tbody>
<?php foreach ($rows as $i): ?><tr><td><a class="strong link mono" href="<?= e(app_url('/finance/invoice_view.php?id=' . $i['id'])) ?>"><?= e($i['invoice_no']) ?></a></td><td><?= e($i['customer']) ?><div class="cell-sub"><?= e($i['job_no']) ?></div></td><td><?= e(fmt_date($i['invoice_date'])) ?></td><td><?= in_array($i['status'], ['issued', 'partial']) ? due_badge($i['due_date']) : e(fmt_date($i['due_date'])) ?></td><td><?= invoice_status_badge($i) ?></td><td class="num"><?= fmt_ccy($i['total'], $i['currency']) ?></td><td class="num strong"><?= in_array($i['status'], ['issued', 'partial']) ? fmt_ccy(invoice_outstanding($i), $i['currency']) : '—' ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('receipt', 'No invoices found'); ?></div><?php render_pagination($page, $per, $total); ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
