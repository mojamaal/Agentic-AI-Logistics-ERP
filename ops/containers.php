<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('shipments.view');
$pdo = db(); $canManage = can('containers.manage'); $today = app_today(); $errors = [];
if (is_post() && $canManage) {
    verify_csrf();
    try {
        $id = input_int($_POST, 'id');
        $v = [':st' => input($_POST, 'status', 'booked'), ':loc' => input($_POST, 'location') ?: null, ':cond' => input($_POST, 'condition_status', 'good'), ':seal' => input($_POST, 'seal_no') ?: null, ':gi' => input_date($_POST, 'gate_in_date'), ':ld' => input_date($_POST, 'loaded_date'), ':dis' => input_date($_POST, 'discharge_date'),
            ':go' => input_date($_POST, 'gate_out_date'), ':er' => input_date($_POST, 'empty_return_date'), ':fd' => input_int($_POST, 'free_days_demurrage'), ':ft' => input_int($_POST, 'free_days_detention'), ':dr' => input_float($_POST, 'demurrage_rate'), ':tr' => input_float($_POST, 'detention_rate'), ':n' => input($_POST, 'notes') ?: null];
        if ($id) { $old = $pdo->query('SELECT * FROM containers WHERE id = ' . $id)->fetch(); $pdo->prepare('UPDATE containers SET status=:st, location=:loc, condition_status=:cond, seal_no=:seal, gate_in_date=:gi, loaded_date=:ld, discharge_date=:dis, gate_out_date=:go, empty_return_date=:er, free_days_demurrage=:fd, free_days_detention=:ft, demurrage_rate=:dr, detention_rate=:tr, notes=:n WHERE id=:id')->execute($v + [':id' => $id]);
            if ($old['status'] !== $v[':st']) log_change('container_status', 'Container status', $old['status'], $v[':st'], 'container', $id, $old['container_no']); flash('success', 'Container updated.'); }
        else {
            $no = strtoupper(preg_replace('/\s+/', '', input($_POST, 'container_no'))); if (!preg_match('/^[A-Z]{4}\d{6,7}$/', $no)) throw new RuntimeException('Container numbers look like MSKU1234567.');
            $pdo->prepare('INSERT INTO containers (container_no, type_code, line_id, status, location, condition_status, seal_no, gate_in_date, loaded_date, discharge_date, gate_out_date, empty_return_date, free_days_demurrage, free_days_detention, demurrage_rate, detention_rate, notes) VALUES (:no,:t,:l,:st,:loc,:cond,:seal,:gi,:ld,:dis,:go,:er,:fd,:ft,:dr,:tr,:n)')->execute([':no' => $no, ':t' => input($_POST, 'type_code', '40HC'), ':l' => input_int($_POST, 'line_id') ?: null] + $v);
            log_activity('container_create', "Container $no registered", 'container', (int) $pdo->lastInsertId()); flash('success', "Container $no registered.");
        }
    } catch (PDOException $e) { flash('error', $e->getCode() === '23000' ? 'That container number already exists.' : 'Could not save.'); } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/ops/containers.php');
}
$q = input($_GET, 'q'); $status = input($_GET, 'status'); $where = '1=1'; $p = [];
if ($q !== '') { $where .= ' AND (c.container_no LIKE :q OR EXISTS (SELECT 1 FROM shipment_containers sc JOIN shipments s ON s.id = sc.shipment_id WHERE sc.container_id = c.id AND s.job_no LIKE :q2))'; $p[':q'] = $p[':q2'] = "%$q%"; }
if ($status !== '') { $where .= ' AND c.status = :s'; $p[':s'] = $status; }
$st = $pdo->prepare("SELECT c.*, pa.name AS line, cs.consol_no, (SELECT GROUP_CONCAT(CONCAT(s.id, ':', s.job_no) SEPARATOR ',') FROM shipment_containers sc JOIN shipments s ON s.id = sc.shipment_id WHERE sc.container_id = c.id) AS jobs FROM containers c LEFT JOIN partners pa ON pa.id = c.line_id LEFT JOIN consolidations cs ON cs.id = c.consolidation_id WHERE $where ORDER BY c.id DESC LIMIT 200");
$st->execute($p); $rows = $st->fetchAll();
$counts = array_column($pdo->query('SELECT status, COUNT(*) n FROM containers GROUP BY status')->fetchAll(), 'n', 'status');
$edit = input_int($_GET, 'edit') ? $pdo->query('SELECT * FROM containers WHERE id = ' . input_int($_GET, 'edit'))->fetch() : null;
$pageTitle = 'Containers';
require __DIR__ . '/../includes/header.php';
page_header('Containers', 'Every physical container — its status, location, free time and the shipment(s) it carries.', $canManage ? modal_btn('conModal', 'Register container', 'plus', 'btn btn-primary') : '');
nav_ops();
$stOpts = ['empty' => 'Empty', 'booked' => 'Booked', 'loaded' => 'Loaded', 'in_transit' => 'In transit', 'at_port' => 'At port', 'delivered' => 'Delivered', 'empty_returned' => 'Empty returned'];
?>
<div class="card flush"><div style="padding:16px 16px 0;"><form method="get" class="filter-bar"><div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Container number or job"></div><?= filter_chips('status', ['' => 'All'] + $stOpts, $status, $counts) ?></form></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Container</th><th>Type / line</th><th>Carries</th><th>Status</th><th>Location</th><th>Key dates</th><th>Free time</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $c): $dem = $c['discharge_date'] ? date('Y-m-d', strtotime($c['discharge_date'] . ' +' . (int) $c['free_days_demurrage'] . ' days')) : null; $open = $dem && !$c['gate_out_date'] && $c['status'] !== 'empty_returned'; ?>
  <tr><td class="mono strong"><?= e($c['container_no']) ?><div class="cell-sub">Seal <?= e($c['seal_no'] ?: '—') ?><?= $c['condition_status'] !== 'good' ? ' · ' . status_badge($c['condition_status']) : '' ?></div></td><td><?= e($c['type_code']) ?><div class="cell-sub"><?= e($c['line']) ?></div></td>
  <td><?php foreach (array_filter(explode(',', (string) $c['jobs'])) as $j) { [$jid, $jn] = explode(':', $j); echo '<a class="link mono" href="' . e(app_url('/ops/shipment_view.php?id=' . $jid)) . '">' . e($jn) . '</a><br>'; } if ($c['consol_no']) echo '<span class="tag">' . e($c['consol_no']) . '</span>'; ?></td><td><?= status_badge($c['status']) ?></td><td class="text-secondary"><?= e($c['location']) ?></td>
  <td class="text-sm text-secondary">Gate-in <?= e(fmt_date($c['gate_in_date'])) ?><br>Discharged <?= e(fmt_date($c['discharge_date'])) ?><br>Gate-out <?= e(fmt_date($c['gate_out_date'])) ?></td><td><?= $open ? 'Demurrage free until ' . due_badge($dem) : ($c['empty_return_date'] ? 'Returned ' . e(fmt_date($c['empty_return_date'])) : '—') ?></td>
  <td class="actions"><?php if ($canManage): ?><a class="btn btn-secondary btn-sm" href="?edit=<?= (int) $c['id'] ?>">Update</a><?php endif; ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('container', 'No containers found'); ?></div></div>
<?php if ($canManage):
  $form = function (?array $c) use ($stOpts) { $v = fn($k, $d = '') => $c[$k] ?? $d; ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) ($c['id'] ?? 0) ?>"><div class="form-grid-2">
    <?php if (!$c): ?><?= fld('Container no.', 'container_no', '', 'text', 'required maxlength="11" placeholder="MSKU1234567"') ?><?= sel('Type', 'type_code', container_types(), '40HC', null) ?><?= sel('Shipping line', 'line_id', partner_pairs('shipping_line'), '', '—', '', '', true) ?><?php else: ?><div class="span-2"><strong class="mono"><?= e($c['container_no']) ?></strong> · <?= e($c['type_code']) ?></div><?php endif; ?>
    <?= sel('Status', 'status', $stOpts, $v('status', 'booked'), null) ?><?= sel('Condition', 'condition_status', ['good' => 'Good', 'damaged' => 'Damaged', 'under_repair' => 'Under repair'], $v('condition_status', 'good'), null) ?><?= fld('Location', 'location', $v('location'), 'text', '', '', true) ?><?= fld('Seal no.', 'seal_no', $v('seal_no'), 'text', '', '', true) ?>
    <?= fld('Gate-in date', 'gate_in_date', $v('gate_in_date'), 'date', '', '', true) ?><?= fld('Loaded date', 'loaded_date', $v('loaded_date'), 'date', '', '', true) ?><?= fld('Discharged at port (demurrage starts)', 'discharge_date', $v('discharge_date'), 'date', '', '', true) ?><?= fld('Gate-out date (detention starts)', 'gate_out_date', $v('gate_out_date'), 'date', '', '', true) ?>
    <?= fld('Empty return date', 'empty_return_date', $v('empty_return_date'), 'date', '', '', true) ?><?= fld('Demurrage free days', 'free_days_demurrage', $v('free_days_demurrage', 7), 'number', 'min="0"') ?><?= fld('Detention free days', 'free_days_detention', $v('free_days_detention', 5), 'number', 'min="0"') ?><?= fld('Demurrage rate / day (USD)', 'demurrage_rate', $v('demurrage_rate', 0), 'number', 'step="0.01"') ?><?= fld('Detention rate / day (USD)', 'detention_rate', $v('detention_rate', 0), 'number', 'step="0.01"') ?><?= fld('Notes', 'notes', $v('notes'), 'text', '', '', true) ?></div>
    <div class="modal-footer"><a class="btn btn-secondary" href="<?= e(app_url('/ops/containers.php')) ?>">Cancel</a><button class="btn btn-primary">Save</button></div></form><?php };
  modal_start('conModal', 'Register container', 'lg'); $form(null); modal_end();
  if ($edit) { echo '<div class="modal-overlay" data-static><div class="modal lg"><div class="modal-header"><h3>Update container</h3><a class="modal-close" href="' . e(app_url('/ops/containers.php')) . '">&times;</a></div>'; $form($edit); echo '</div></div>'; }
endif; require __DIR__ . '/../includes/footer.php'; ?>
