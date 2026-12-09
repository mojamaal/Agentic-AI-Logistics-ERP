<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_permission('audit.view');
$pdo = db();
$q = input($_GET, 'q'); $uid = input_int($_GET, 'user'); $et = input($_GET, 'entity'); $changes = input($_GET, 'changes');
$period = resolve_report_period('last_30');
$where = 'a.created_at >= :f AND a.created_at < :t'; $p = period_bounds($period['from'], $period['to']);
if ($q !== '') { $where .= ' AND (a.details LIKE :q OR a.action LIKE :q2 OR a.field_name LIKE :q3)'; $p[':q'] = $p[':q2'] = $p[':q3'] = "%$q%"; }
if ($uid) { $where .= ' AND a.user_id = :u'; $p[':u'] = $uid; }
if ($et !== '') { $where .= ' AND a.entity_type = :et'; $p[':et'] = $et; }
if ($changes === '1') $where .= ' AND a.field_name IS NOT NULL';
$page = max(1, input_int($_GET, 'page', 1)); $per = 60;
$c = $pdo->prepare("SELECT COUNT(*) FROM activity_log a WHERE $where"); $c->execute($p); $total = (int) $c->fetchColumn();
$st = $pdo->prepare("SELECT a.*, u.full_name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE $where ORDER BY a.id DESC LIMIT $per OFFSET " . (($page - 1) * $per)); $st->execute($p); $rows = $st->fetchAll();
$ents = $pdo->query('SELECT DISTINCT entity_type FROM activity_log WHERE entity_type IS NOT NULL ORDER BY 1')->fetchAll(PDO::FETCH_COLUMN);
$links = ['shipment' => '/ops/shipment_view.php?id=', 'quotation' => '/sales/quote_view.php?id=', 'invoice' => '/finance/invoice_view.php?id=', 'customer' => '/crm/customer_view.php?id=', 'supplier_bill' => '/finance/bill_view.php?id=', 'partner' => '/partners/partner_view.php?id=', 'lead' => '/crm/lead_view.php?id='];
$pageTitle = 'Audit Log';
require __DIR__ . '/includes/header.php';
page_header('Audit log', 'Who did what, and when — including previous and new values for every financial change.');
render_period_filter($period, ['q' => $q, 'user' => $uid ?: '', 'entity' => $et, 'changes' => $changes]);
?>
<div class="card flush">
  <div style="padding:16px 16px 0;"><form method="get" class="filter-bar"><input type="hidden" name="from" value="<?= e($period['from']) ?>"><input type="hidden" name="to" value="<?= e($period['to']) ?>">
    <div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Search details, action or field"></div>
    <select class="form-control" name="user" onchange="this.form.submit()"><option value="">All users</option><?= pair_options(user_pairs(), $uid) ?></select>
    <select class="form-control" name="entity" onchange="this.form.submit()"><option value="">All records</option><?php foreach ($ents as $x): ?><option <?= $et === $x ? 'selected' : '' ?>><?= e($x) ?></option><?php endforeach; ?></select>
    <label class="check"><input type="checkbox" name="changes" value="1" <?= $changes === '1' ? 'checked' : '' ?> onchange="this.form.submit()"> Value changes only</label></form></div>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>When</th><th>User</th><th>Action</th><th>Details</th><th>Previous → new</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td class="nowrap text-secondary"><?= e(fmt_datetime($r['created_at'])) ?></td><td><?= e($r['full_name'] ?: 'System') ?></td><td><span class="tag"><?= e(str_replace('_', ' ', $r['action'])) ?></span></td>
    <td><?php if ($r['entity_type'] && $r['entity_id'] && isset($links[$r['entity_type']])): ?><a class="link" href="<?= e(app_url($links[$r['entity_type']] . $r['entity_id'])) ?>"><?= e($r['details']) ?></a><?php else: echo e($r['details']); endif; ?></td>
    <td><?php if ($r['field_name']): ?><div class="text-sm"><strong><?= e($r['field_name']) ?></strong></div><div class="text-sm"><span class="text-error"><?= e($r['old_value'] ?? '—') ?></span> → <span class="text-success"><?= e($r['new_value'] ?? '—') ?></span></div><?php if ($r['reason']): ?><div class="cell-sub">Reason: <?= e($r['reason']) ?></div><?php endif; endif; ?></td></tr><?php endforeach; ?></tbody></table>
  <?php if (!$rows) echo empty_state('history', 'No activity found', 'Try a wider date range.'); ?></div>
  <?php render_pagination($page, $per, $total); ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
