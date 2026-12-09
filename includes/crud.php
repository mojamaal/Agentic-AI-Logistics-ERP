<?php
/**
 * Generic master-data page: list + search + create/edit modal + activate/deactivate (+ optional delete).
 * Used by ports, partners, charge codes, currencies, tax codes, branches, warehouses, vehicles, drivers, etc.
 *
 * cfg keys:
 *  table, entity (audit entity type), title, subtitle, singular, perm (manage), view_perm, nav (callable)
 *  columns:  [ [key, label, 'type'? => text|badge|money|date|bool|mono|num|html, 'fmt'? => callable($row)] ]
 *  fields:   [ [name, label, 'type'=>text|number|date|select|textarea|checkbox|email|tel, 'options'=>[v=>l]|callable, 'required'=>bool, 'hint'=>, 'default'=>, 'step'=>, 'col'=>1|2, 'readonly_edit'=>bool] ]
 *  search:   [columns]    filters: [ [param, label, column, options] ]
 *  select:   custom SELECT list/joins (default "t.*"), from: FROM clause with alias t, order, where
 *  active_flag: column name for soft-disable (default is_active, null for none)    can_delete: bool
 *  before_save(array &$vals, ?array $old): ?string error     after_save(int $id, array $vals, ?array $old)
 */
function crud_page(array $cfg): void
{
    $pdo = db();
    $table = $cfg['table']; $perm = $cfg['perm']; $flag = array_key_exists('active_flag', $cfg) ? $cfg['active_flag'] : 'is_active';
    require_permission($cfg['view_perm'] ?? $perm);
    $canManage = can($perm);
    $pk = $cfg['pk'] ?? 'id';
    $errors = [];
    $fields = $cfg['fields'];
    $editId = input($_GET, 'edit');
    $showNew = isset($_GET['new']);

    $load = function ($id) use ($pdo, $table, $pk) { $s = $pdo->prepare("SELECT * FROM `$table` WHERE `$pk` = :i"); $s->execute([':i' => $id]); return $s->fetch() ?: null; };

    if (is_post() && $canManage) {
        verify_csrf();
        $action = input($_POST, 'action', 'save');
        $id = input($_POST, 'id');
        try {
            if ($action === 'toggle' && $flag) {
                $old = $load($id);
                if ($old) { $pdo->prepare("UPDATE `$table` SET `$flag` = 1 - `$flag` WHERE `$pk` = :i")->execute([':i' => $id]); log_activity(($cfg['entity'] ?? $table) . '_toggle', $cfg['singular'] . ' ' . ($old['name'] ?? $old['code'] ?? $id) . ($old[$flag] ? ' deactivated' : ' activated'), $cfg['entity'] ?? $table, is_numeric($id) ? (int) $id : null); flash('success', 'Updated.'); }
                redirect(self_path());
            } elseif ($action === 'delete' && !empty($cfg['can_delete'])) {
                $old = $load($id);
                try { $pdo->prepare("DELETE FROM `$table` WHERE `$pk` = :i")->execute([':i' => $id]); log_activity(($cfg['entity'] ?? $table) . '_delete', 'Deleted ' . $cfg['singular'] . ' ' . ($old['name'] ?? $old['code'] ?? $id), $cfg['entity'] ?? $table, is_numeric($id) ? (int) $id : null); flash('success', 'Deleted.'); }
                catch (PDOException $e) { flash('error', 'This record is in use and cannot be deleted. Deactivate it instead.'); }
                redirect(self_path());
            } else {
                $old = $id !== '' ? $load($id) : null;
                $vals = [];
                foreach ($fields as $f) {
                    $n = $f['name']; $t = $f['type'] ?? 'text';
                    if ($t === 'checkbox') { $vals[$n] = isset($_POST[$n]) ? 1 : 0; continue; }
                    $v = input($_POST, $n);
                    if (!empty($f['required']) && $v === '') { $errors[] = $f['label'] . ' is required.'; }
                    if ($t === 'number') $v = $v === '' ? (array_key_exists('null', $f) ? null : 0) : (float) $v;
                    elseif ($t === 'date') $v = input_date($_POST, $n);
                    elseif ($v === '' && !($f['keep_empty'] ?? false)) $v = null;
                    $vals[$n] = $v;
                }
                if (isset($cfg['before_save'])) { $err = $cfg['before_save']($vals, $old); if ($err) $errors[] = $err; }
                if (!$errors) {
                    if ($old) {
                        $set = implode(', ', array_map(fn($k) => "`$k` = :$k", array_keys($vals)));
                        $pdo->prepare("UPDATE `$table` SET $set WHERE `$pk` = :__id")->execute($vals + ['__id' => $id]);
                        foreach ($vals as $k => $v) if ((string) ($old[$k] ?? '') !== (string) ($v ?? '') && !in_array($k, $cfg['no_audit'] ?? [], true)) log_change(($cfg['entity'] ?? $table) . '_update', $k, $old[$k] ?? null, $v, $cfg['entity'] ?? $table, is_numeric($id) ? (int) $id : null, $cfg['singular'] . ' ' . ($vals['name'] ?? $vals['code'] ?? $id));
                        $nid = $id;
                    } else {
                        $names = array_keys($vals);
                        $pdo->prepare("INSERT INTO `$table` (`" . implode('`,`', $names) . '`) VALUES (' . implode(',', array_map(fn($n) => ':' . $n, $names)) . ')')->execute($vals);
                        $nid = $pk === 'id' ? (int) $pdo->lastInsertId() : ($vals[$pk] ?? '');
                        log_activity(($cfg['entity'] ?? $table) . '_create', 'Added ' . $cfg['singular'] . ' ' . ($vals['name'] ?? $vals['code'] ?? $nid), $cfg['entity'] ?? $table, is_numeric($nid) ? (int) $nid : null);
                    }
                    if (isset($cfg['after_save'])) $cfg['after_save']($nid, $vals, $old);
                    flash('success', $cfg['singular'] . ' saved.');
                    redirect(self_path());
                }
                $editId = $id; $showNew = $id === '';
                $postedRow = $vals;
            }
        } catch (PDOException $e) {
            $errors[] = $e->getCode() === '23000' ? 'That code / name already exists.' : 'Could not save the record.';
            if ($e->getCode() !== '23000') error_log($e->getMessage());
            $editId = input($_POST, 'id'); $showNew = $editId === ''; $postedRow = $_POST;
        } catch (RuntimeException $e) { $errors[] = $e->getMessage(); }
    }

    // --------- list ---------
    $q = input($_GET, 'q'); $show = input($_GET, 'show');
    $where = $cfg['where'] ?? '1=1'; $params = [];
    if ($q !== '' && !empty($cfg['search'])) { $parts = []; foreach ($cfg['search'] as $i => $c) { $parts[] = "$c LIKE :q$i"; $params[":q$i"] = "%$q%"; } $where .= ' AND (' . implode(' OR ', $parts) . ')'; }
    foreach ($cfg['filters'] ?? [] as [$param, $label, $col, $opts]) { $v = input($_GET, $param); if ($v !== '') { $where .= " AND $col = :f_$param"; $params[":f_$param"] = $v; } }
    if ($flag && $show !== 'all') $where .= $show === 'inactive' ? " AND t.`$flag` = 0" : " AND t.`$flag` = 1";
    $sel = $cfg['select'] ?? 't.*'; $from = $cfg['from'] ?? "`$table` t";
    $st = $pdo->prepare("SELECT $sel FROM $from WHERE $where ORDER BY " . ($cfg['order'] ?? 't.`' . $pk . '`') . ' LIMIT 500');
    $st->execute($params);
    $rows = $st->fetchAll();

    $pageTitle = $cfg['title'];
    require __DIR__ . '/header.php';
    page_header($cfg['title'], $cfg['subtitle'] ?? '', $canManage ? modal_btn('crudModal', 'Add ' . strtolower($cfg['singular']), 'plus', 'btn btn-primary') : '');
    if (isset($cfg['nav'])) ($cfg['nav'])();
    foreach ($errors as $err) echo '<div class="alert alert-error">' . icon('alert-circle', 18) . '<span>' . e($err) . '</span></div>';
    ?>
<div class="card flush">
  <div style="padding:16px 16px 0;">
    <form method="get" class="filter-bar">
      <?php if (!empty($cfg['search'])): ?><div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Search…"></div><?php endif; ?>
      <?php foreach ($cfg['filters'] ?? [] as [$param, $label, $col, $opts]): $cur = input($_GET, $param); ?>
        <select class="form-control" name="<?= e($param) ?>" onchange="this.form.submit()"><option value=""><?= e($label) ?></option><?= pair_options(is_callable($opts) ? $opts() : $opts, $cur) ?></select>
      <?php endforeach; ?>
      <?php if ($flag): ?><div class="chip-group"><?= filter_chips('show', ['' => 'Active', 'inactive' => 'Inactive', 'all' => 'All'], $show) ?></div><?php endif; ?>
      <button class="btn btn-secondary btn-sm" type="submit">Search</button>
    </form>
  </div>
  <div class="table-wrap"><table class="data-table">
    <thead><tr><?php foreach ($cfg['columns'] as $c): ?><th class="<?= in_array($c[2] ?? '', ['money', 'num'], true) ? 'num' : '' ?>"><?= e($c[1]) ?></th><?php endforeach; ?><?php if ($canManage): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr class="<?= $flag && !$r[$flag] ? 'row-muted' : '' ?>">
        <?php foreach ($cfg['columns'] as $c): $type = $c[2] ?? 'text'; $v = $r[$c[0]] ?? null; ?>
          <td class="<?= in_array($type, ['money', 'num'], true) ? 'num' : '' ?> <?= $type === 'mono' ? 'mono' : '' ?>"><?php
            if (isset($c['fmt'])) echo $c['fmt']($r);
            else echo match ($type) { 'badge' => status_badge($v), 'money' => $v === null ? '—' : number_format((float) $v, 2), 'num' => $v === null ? '—' : number_format((float) $v), 'date' => e(fmt_date($v)), 'bool' => $v ? icon('check', 15) : '<span class="text-muted">—</span>', 'html' => $v, default => e((string) ($v ?? '—')) };
          ?></td>
        <?php endforeach; ?>
        <?php if ($canManage): ?><td class="actions">
          <a class="btn btn-secondary btn-sm" href="<?= e(query_with(['edit' => $r[$pk]])) ?>"><?= icon('pencil', 13) ?> Edit</a>
          <?php if ($flag): ?><?= post_btn('toggle', ['id' => $r[$pk]], $r[$flag] ? 'Deactivate' : 'Activate', 'btn btn-ghost btn-sm') ?><?php endif; ?>
          <?php if (!empty($cfg['can_delete'])): ?><?= post_btn('delete', ['id' => $r[$pk]], 'Delete', 'btn btn-danger-outline btn-sm', 'Delete this record?') ?><?php endif; ?>
        </td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php if (!$rows) echo empty_state($cfg['icon'] ?? 'inbox', 'Nothing here yet', 'Use “Add ' . strtolower($cfg['singular']) . '” to create the first record.'); ?></div>
</div>
<?php
    if ($canManage) {
        $editRow = $editId !== '' ? ($load($editId) ?: null) : null;
        if (isset($postedRow)) $editRow = array_merge($editRow ?? [], $postedRow);
        $open = ($editId !== '' && $editRow) || $showNew;
        echo '<div class="modal-overlay" id="crudModal"' . ($open ? '' : ' hidden') . ' data-static><div class="modal lg"><div class="modal-header"><h3>' . ($editId !== '' && $editRow ? 'Edit ' : 'Add ') . e(strtolower($cfg['singular'])) . '</h3><a class="modal-close" href="' . e(strtok($_SERVER['REQUEST_URI'], '?')) . '" aria-label="Close">&times;</a></div>';
        echo '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="save"><input type="hidden" name="id" value="' . e((string) ($editId !== '' && $editRow ? $editId : '')) . '"><div class="form-grid-2">';
        foreach ($fields as $f) {
            $n = $f['name']; $t = $f['type'] ?? 'text'; $val = $editRow[$n] ?? ($f['default'] ?? '');
            $span = ($t === 'textarea' || ($f['col'] ?? 1) === 2) ? ' class="span-2"' : '';
            echo '<div' . $span . '>';
            $ro = !empty($f['readonly_edit']) && $editRow && isset($editRow[$pk]) ? 'readonly' : '';
            if ($t === 'checkbox') echo '<label class="check mt-2"><input type="checkbox" name="' . e($n) . '" ' . ($editRow ? ($val ? 'checked' : '') : (($f['default'] ?? 1) ? 'checked' : '')) . '> ' . e($f['label']) . '</label>';
            elseif ($t === 'select') { $opts = is_callable($f['options']) ? $f['options']() : $f['options']; $blank = array_key_exists('blank', $f) ? $f['blank'] : (empty($f['required']) ? '— none —' : null); echo sel($f['label'], $n, $opts, $val, $blank, ($ro ? 'disabled' : '') . (!empty($f['required']) ? ' required' : ''), $f['hint'] ?? '', empty($f['required'])); }
            elseif ($t === 'textarea') echo txt($f['label'], $n, $val, 3, '', empty($f['required']));
            else echo fld($f['label'], $n, $val, $t === 'number' ? 'number' : $t, ($t === 'number' ? 'step="' . ($f['step'] ?? '0.01') . '" ' : '') . (!empty($f['required']) ? 'required ' : '') . $ro, $f['hint'] ?? '', empty($f['required']));
            echo '</div>';
        }
        echo '</div><div class="modal-footer"><a class="btn btn-secondary" href="' . e(strtok($_SERVER['REQUEST_URI'], '?')) . '">Cancel</a><button class="btn btn-primary" type="submit">' . icon('save', 15) . ' Save</button></div></form></div></div>';
    }
    require __DIR__ . '/footer.php';
}
