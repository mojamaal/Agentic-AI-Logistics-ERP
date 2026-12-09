<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('quotes.view');
$pdo = db(); expire_quotes();
$q = input($_GET, 'q'); $status = input($_GET, 'status'); $mode = input($_GET, 'mode'); $owner = input_int($_GET, 'owner'); $page = max(1, input_int($_GET, 'page', 1)); $per = 40;
$where = "q.status <> 'revised'"; $p = [];
if ($q !== '') { $where .= ' AND (q.quote_no LIKE :q OR c.name LIKE :q2 OR q.cargo_desc LIKE :q3)'; $p[':q'] = $p[':q2'] = $p[':q3'] = "%$q%"; }
if ($status !== '') { $where .= ' AND q.status = :s'; $p[':s'] = $status; }
if ($mode) { $where .= ' AND q.mode = :m'; $p[':m'] = $mode; } if ($owner) { $where .= ' AND q.owner_id = :o'; $p[':o'] = $owner; }
$where .= branch_scope('q.branch_id', $p);
$cnt = $pdo->prepare("SELECT COUNT(*) FROM quotations q JOIN customers c ON c.id = q.customer_id WHERE $where"); $cnt->execute($p); $total = (int) $cnt->fetchColumn();
$st = $pdo->prepare("SELECT q.*, c.name AS customer, po.name AS o, pd.name AS d, u.full_name AS owner FROM quotations q JOIN customers c ON c.id = q.customer_id LEFT JOIN ports po ON po.id = q.origin_port_id LEFT JOIN ports pd ON pd.id = q.dest_port_id LEFT JOIN users u ON u.id = q.owner_id WHERE $where ORDER BY q.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($p); $rows = $st->fetchAll();
$counts = array_column($pdo->query("SELECT status, COUNT(*) n FROM quotations WHERE status <> 'revised' GROUP BY status")->fetchAll(), 'n', 'status');
$decided = ($counts['accepted'] ?? 0) + ($counts['converted'] ?? 0) + ($counts['rejected'] ?? 0) + ($counts['expired'] ?? 0); $won = ($counts['accepted'] ?? 0) + ($counts['converted'] ?? 0);
$pageTitle = 'Quotations';
require __DIR__ . '/../includes/header.php';
page_header('Quotations', 'Offers to customers — from draft and approval, through follow-up, to a confirmed booking.', can('quotes.create') ? btn_link('/sales/quote_form.php', 'New quotation', 'plus', 'btn btn-primary') : '');
nav_sales();
?>
<div class="stat-strip"><div><div class="sl">Open</div><div class="sv"><?= (int) (($counts['draft'] ?? 0) + ($counts['sent'] ?? 0) + ($counts['approved'] ?? 0) + ($counts['pending_approval'] ?? 0)) ?></div></div><div><div class="sl">Awaiting approval</div><div class="sv"><?= (int) ($counts['pending_approval'] ?? 0) ?></div></div>
  <div><div class="sl">Sent — awaiting reply</div><div class="sv"><?= (int) ($counts['sent'] ?? 0) ?></div></div><div><div class="sl">Won</div><div class="sv text-success"><?= (int) $won ?></div></div><div><div class="sl">Conversion rate</div><div class="sv"><?= $decided ? number_format($won / $decided * 100, 0) : 0 ?>%</div></div></div>
<div class="card flush"><div style="padding:16px 16px 0;"><form method="get" class="filter-bar">
  <div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Quotation no., customer or cargo"></div>
  <select class="form-control" name="mode" onchange="this.form.submit()"><option value="">All modes</option><?= pair_options(modes(), $mode) ?></select>
  <select class="form-control" name="owner" onchange="this.form.submit()"><option value="">All sales staff</option><?= pair_options(user_pairs(['sales', 'sales_manager']), $owner) ?></select>
  <?= filter_chips('status', ['' => 'All', 'draft' => 'Draft', 'pending_approval' => 'Awaiting approval', 'sent' => 'Sent', 'accepted' => 'Accepted', 'converted' => 'Booked', 'rejected' => 'Rejected', 'expired' => 'Expired'], $status, $counts) ?></form></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Quotation</th><th>Customer</th><th>Route</th><th>Status</th><th class="num">Total</th><?php if (can('profit.view')): ?><th class="num">Margin</th><?php endif; ?><th>Valid until</th><th>Owner</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><a class="strong link mono" href="<?= e(app_url('/sales/quote_view.php?id=' . $r['id'])) ?>"><?= e($r['quote_no']) ?><?= $r['revision'] > 1 ? ' Rev ' . (int) $r['revision'] : '' ?></a><div class="cell-sub"><?= e(fmt_date($r['created_at'])) ?></div></td><td><?= e($r['customer']) ?></td>
  <td><?= icon(mode_icon($r['mode']), 13) ?> <?= route_html($r['o'], $r['d']) ?><div class="cell-sub"><?= e($r['shipment_type']) ?> · <?= e(mb_strimwidth((string) $r['cargo_desc'], 0, 30, '…')) ?></div></td><td><?= status_badge($r['status']) ?></td><td class="num strong"><?= fmt_ccy($r['total_sell'], $r['currency']) ?></td>
  <?php if (can('profit.view')): ?><td class="num"><?= margin_badge((float) $r['margin_pct']) ?></td><?php endif; ?><td><?= $r['status'] === 'sent' ? due_badge($r['validity_date']) : e(fmt_date($r['validity_date'])) ?></td><td class="text-secondary"><?= e($r['owner']) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('file-text', 'No quotations found', 'Create a quotation from a lead, a customer or a rate.'); ?></div>
<?php render_pagination($page, $per, $total); ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
