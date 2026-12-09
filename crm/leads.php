<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('crm.view');
$pdo = db(); $today = app_today();
$view = input($_GET, 'view', 'board'); $owner = input_int($_GET, 'owner'); $mode = input($_GET, 'mode'); $q = input($_GET, 'q');
$where = '1=1'; $p = [];
if ($owner) { $where .= ' AND l.owner_id = :o'; $p[':o'] = $owner; }
if ($mode) { $where .= ' AND l.mode = :m'; $p[':m'] = $mode; }
if ($q !== '') { $where .= ' AND (l.company_name LIKE :q OR l.lead_no LIKE :q2 OR l.cargo_desc LIKE :q3)'; $p[':q'] = $p[':q2'] = $p[':q3'] = "%$q%"; }
$where .= branch_scope('l.branch_id', $p);
$st = $pdo->prepare("SELECT l.*, u.full_name AS owner_name, po.name AS origin_name, pd.name AS dest_name,
    (SELECT MIN(t.due_date) FROM tasks t WHERE t.entity_type = 'lead' AND t.entity_id = l.id AND t.status = 'open') AS next_followup
    FROM leads l LEFT JOIN users u ON u.id = l.owner_id LEFT JOIN ports po ON po.id = l.origin_port_id LEFT JOIN ports pd ON pd.id = l.dest_port_id
    WHERE $where AND (l.stage NOT IN ('won','lost') OR l.updated_at >= DATE_SUB(NOW(), INTERVAL 45 DAY)) ORDER BY l.updated_at DESC LIMIT 300");
$st->execute($p); $leads = $st->fetchAll();
$by = []; foreach ($leads as $l) $by[$l['stage']][] = $l;
$open = array_filter($leads, fn($l) => !in_array($l['stage'], ['won', 'lost'])); $pipeline = array_sum(array_column($open, 'est_value'));
$won = count($by['won'] ?? []); $lost = count($by['lost'] ?? []); $rate = $won + $lost > 0 ? $won / ($won + $lost) * 100 : 0;
$pageTitle = 'Leads & Pipeline';
require __DIR__ . '/../includes/header.php';
page_header('Leads & pipeline', 'Record every inquiry, quote it, follow it up — and turn the won ones into bookings.', can('crm.edit') ? btn_link('/crm/lead_form.php', 'New lead', 'plus', 'btn btn-primary') : '');
nav_crm();
?>
<div class="stat-strip"><div><div class="sl">Open leads</div><div class="sv"><?= count($open) ?></div></div><div><div class="sl">Pipeline value</div><div class="sv"><?= format_money_short($pipeline) ?></div></div>
  <div><div class="sl">Won (45 days)</div><div class="sv text-success"><?= $won ?></div></div><div><div class="sl">Lost (45 days)</div><div class="sv"><?= $lost ?></div></div><div><div class="sl">Win rate</div><div class="sv"><?= number_format($rate, 0) ?>%</div></div></div>
<form method="get" class="filter-bar">
  <input type="hidden" name="view" value="<?= e($view) ?>">
  <div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Company, lead no. or cargo"></div>
  <select class="form-control" name="owner" onchange="this.form.submit()"><option value="">All owners</option><?= pair_options(user_pairs(['sales', 'sales_manager']), $owner) ?></select>
  <select class="form-control" name="mode" onchange="this.form.submit()"><option value="">All modes</option><?= pair_options(modes(), $mode) ?></select>
  <div class="chip-group"><a class="chip <?= $view === 'board' ? 'active' : '' ?>" href="<?= e(query_with(['view' => 'board'])) ?>"><?= icon('kanban', 13) ?> Board</a><a class="chip <?= $view === 'list' ? 'active' : '' ?>" href="<?= e(query_with(['view' => 'list'])) ?>"><?= icon('list', 13) ?> List</a></div>
</form>
<?php if ($view === 'board'): ?>
<div class="board">
<?php foreach (lead_stages() as $sk => $sl): $items = $by[$sk] ?? []; ?>
  <div class="board-col"><h4><span><?= e($sl) ?></span><span class="badge badge-neutral"><?= count($items) ?></span></h4>
  <?php foreach ($items as $l): $late = $l['next_followup'] && $l['next_followup'] < $today; ?>
    <a class="board-card" href="<?= e(app_url('/crm/lead_view.php?id=' . $l['id'])) ?>">
      <div class="bc-t"><?= e($l['company_name']) ?></div>
      <div class="bc-s"><?= icon(mode_icon($l['mode']), 12) ?> <?= e(($l['origin_name'] ?: '?') . ' → ' . ($l['dest_name'] ?: '?')) ?></div>
      <div class="bc-s"><?= e(mb_strimwidth((string) $l['cargo_desc'], 0, 40, '…')) ?></div>
      <div class="bc-f"><span><?= $l['est_value'] ? format_money_short($l['est_value']) : '—' ?></span><span class="<?= $late ? 'text-error strong' : '' ?>"><?= $l['next_followup'] ? ($late ? 'Follow-up overdue' : 'Follow-up ' . e(fmt_date($l['next_followup']))) : e($l['owner_name'] ?: '') ?></span></div>
    </a>
  <?php endforeach; if (!$items) echo '<div class="text-muted text-sm" style="padding:8px">Nothing here</div>'; ?></div>
<?php endforeach; ?>
</div>
<?php else: ?>
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Lead</th><th>Route / cargo</th><th>Stage</th><th>Owner</th><th class="num">Est. value</th><th>Next follow-up</th></tr></thead><tbody>
<?php foreach ($leads as $l): ?><tr><td><a class="strong link" href="<?= e(app_url('/crm/lead_view.php?id=' . $l['id'])) ?>"><?= e($l['company_name']) ?></a><div class="cell-sub mono"><?= e($l['lead_no']) ?> · <?= e($l['contact_person']) ?></div></td>
  <td><?= icon(mode_icon($l['mode']), 13) ?> <?= route_html($l['origin_name'], $l['dest_name']) ?><div class="cell-sub"><?= e($l['cargo_desc']) ?></div></td><td><?= status_badge($l['stage']) ?></td><td class="text-secondary"><?= e($l['owner_name']) ?></td>
  <td class="num"><?= $l['est_value'] ? format_money($l['est_value']) : '—' ?></td><td><?= due_badge($l['next_followup']) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$leads) echo empty_state('target', 'No leads yet', 'Create a lead when an inquiry comes in.'); ?></div></div>
<?php endif; require __DIR__ . '/../includes/footer.php'; ?>
