<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('finance.view');
$pdo = db(); $today = app_today(); $q = input($_GET, 'q'); $status = input($_GET, 'status'); $filter = input($_GET, 'filter'); $partner = input_int($_GET, 'partner'); $page = max(1, input_int($_GET, 'page', 1)); $per = 40;
$where = '1=1'; $p = [];
if ($q !== '') { $where .= ' AND (b.bill_no LIKE :q OR b.supplier_ref LIKE :q2 OR pa.name LIKE :q3)'; $p[':q'] = $p[':q2'] = $p[':q3'] = "%$q%"; }
if ($status !== '') { $where .= ' AND b.status = :s'; $p[':s'] = $status; } if ($partner) { $where .= ' AND b.partner_id = :pa'; $p[':pa'] = $partner; }
if ($filter === 'due') { $where .= " AND b.status IN ('approved','partial') AND b.due_date <= :d"; $p[':d'] = date('Y-m-d', strtotime($today . ' +3 days')); }
$cnt = $pdo->prepare("SELECT COUNT(*) FROM supplier_bills b JOIN partners pa ON pa.id = b.partner_id WHERE $where"); $cnt->execute($p); $total = (int) $cnt->fetchColumn();
$st = $pdo->prepare("SELECT b.*, pa.name AS partner, (SELECT GROUP_CONCAT(DISTINCT s.job_no SEPARATOR ', ') FROM supplier_bill_lines l JOIN shipments s ON s.id = l.shipment_id WHERE l.bill_id = b.id) AS jobs FROM supplier_bills b JOIN partners pa ON pa.id = b.partner_id WHERE $where ORDER BY b.id DESC LIMIT $per OFFSET " . (($page - 1) * $per)); $st->execute($p); $rows = $st->fetchAll();
$counts = array_column($pdo->query('SELECT status, COUNT(*) n FROM supplier_bills GROUP BY status')->fetchAll(), 'n', 'status');
$k = $pdo->query("SELECT COALESCE(SUM(CASE WHEN status IN ('approved','partial') THEN (total-paid)*exchange_rate END),0) out_, COALESCE(SUM(CASE WHEN status IN ('approved','partial') AND due_date < CURDATE() THEN (total-paid)*exchange_rate END),0) ovd FROM supplier_bills")->fetch();
$pageTitle = 'Supplier Bills';
require __DIR__ . '/../includes/header.php';
page_header('Supplier bills', 'Carrier, agent, port and trucking invoices — recorded against jobs and checked against expected costs.', can('bills.manage') ? btn_link('/finance/bill_form.php', 'Record bill', 'plus', 'btn btn-primary') : '');
nav_finance_ap();
?>
<div class="stat-strip"><div><div class="sl">Payable</div><div class="sv"><?= format_money_short($k['out_']) ?></div></div><div><div class="sl">Overdue</div><div class="sv <?= $k['ovd'] > 0 ? 'text-error' : '' ?>"><?= format_money_short($k['ovd']) ?></div></div><div><div class="sl">In review / disputed</div><div class="sv <?= ($counts['pending_review'] ?? 0) ? 'text-warning' : '' ?>"><?= (int) (($counts['pending_review'] ?? 0) + ($counts['disputed'] ?? 0)) ?></div></div></div>
<div class="card flush"><div style="padding:16px 16px 0;"><form method="get" class="filter-bar"><div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Bill, supplier ref or supplier"></div>
  <select class="form-control" name="partner" onchange="this.form.submit()"><option value="">All suppliers</option><?= pair_options(partner_pairs(), $partner) ?></select><?= filter_chips('status', ['' => 'All', 'pending_review' => 'In review', 'approved' => 'Approved', 'partial' => 'Part paid', 'paid' => 'Paid', 'disputed' => 'Disputed'], $status, $counts) ?></form></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Bill</th><th>Supplier</th><th>Jobs</th><th>Date</th><th>Due</th><th>Status</th><th class="num">Total</th><th class="num">Outstanding</th></tr></thead><tbody>
<?php foreach ($rows as $b): ?><tr><td><a class="link strong mono" href="<?= e(app_url('/finance/bill_view.php?id=' . $b['id'])) ?>"><?= e($b['bill_no']) ?></a><div class="cell-sub"><?= e($b['supplier_ref']) ?></div></td><td><?= e($b['partner']) ?></td><td class="text-secondary text-sm"><?= e($b['jobs']) ?></td><td><?= e(fmt_date($b['bill_date'])) ?></td><td><?= in_array($b['status'], ['approved', 'partial']) ? due_badge($b['due_date']) : e(fmt_date($b['due_date'])) ?></td><td><?= status_badge($b['status']) ?><?= $b['variance_flag'] ? ' <span class="badge badge-warning" title="Differs from expected cost">variance</span>' : '' ?></td><td class="num"><?= fmt_ccy($b['total'], $b['currency']) ?></td><td class="num strong"><?= in_array($b['status'], ['approved', 'partial']) ? fmt_ccy(bill_outstanding($b), $b['currency']) : '—' ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('file-spreadsheet', 'No supplier bills'); ?></div><?php render_pagination($page, $per, $total); ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
