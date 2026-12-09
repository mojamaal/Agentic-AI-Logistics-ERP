<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_permission('users.manage');
$pdo = db(); $me = current_user(); $errors = [];
$editId = input_int($_GET, 'edit'); $showNew = isset($_GET['new']);

if (is_post()) {
    verify_csrf();
    $action = input($_POST, 'action');
    try {
        if ($action === 'save') {
            $id = input_int($_POST, 'id');
            $username = strtolower(input($_POST, 'username')); $name = input($_POST, 'full_name'); $role = input($_POST, 'role');
            $email = input($_POST, 'email'); $pw = (string) ($_POST['password'] ?? '');
            $branch = input_int($_POST, 'branch_id') ?: null; $cust = input_int($_POST, 'customer_id') ?: null;
            if (!preg_match('/^[a-z0-9._-]{3,30}$/', $username)) $errors[] = 'Username must be 3–30 letters, numbers, dots or dashes.';
            if ($name === '') $errors[] = 'Enter the full name.';
            if (!isset(role_definitions()[$role])) $errors[] = 'Choose a role.';
            if ($role === 'customer' && !$cust) $errors[] = 'A customer-portal user must be linked to a customer.';
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid e-mail address.';
            if (!$id && strlen($pw) < 6) $errors[] = 'Set a password of at least 6 characters.';
            if ($id && $id === (int) $me['id'] && $role !== $me['role']) $errors[] = 'You cannot change your own role.';
            if (!$errors) {
                if ($id) {
                    $old = $pdo->query('SELECT * FROM users WHERE id = ' . $id)->fetch();
                    $pdo->prepare('UPDATE users SET username=:u, full_name=:n, email=:e, phone=:p, role=:r, branch_id=:b, customer_id=:c, is_active=:a WHERE id=:i')
                        ->execute([':u' => $username, ':n' => $name, ':e' => $email ?: null, ':p' => input($_POST, 'phone') ?: null, ':r' => $role, ':b' => $branch, ':c' => $role === 'customer' ? $cust : null, ':a' => isset($_POST['is_active']) || $id === (int) $me['id'] ? 1 : 0, ':i' => $id]);
                    if ($pw !== '') { if (strlen($pw) < 6) throw new RuntimeException('Password must be at least 6 characters.'); $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :i')->execute([':h' => password_hash($pw, PASSWORD_DEFAULT), ':i' => $id]); log_activity('user_password_reset', "Password reset for $username", 'user', $id); }
                    if ($old['role'] !== $role) log_change('user_role_change', 'Role', role_label($old['role']), role_label($role), 'user', $id, $username);
                    log_activity('user_update', "Updated user $username", 'user', $id);
                } else {
                    $pdo->prepare('INSERT INTO users (username, password_hash, full_name, email, phone, role, branch_id, customer_id) VALUES (:u,:h,:n,:e,:p,:r,:b,:c)')
                        ->execute([':u' => $username, ':h' => password_hash($pw, PASSWORD_DEFAULT), ':n' => $name, ':e' => $email ?: null, ':p' => input($_POST, 'phone') ?: null, ':r' => $role, ':b' => $branch, ':c' => $role === 'customer' ? $cust : null]);
                    log_activity('user_create', "Created user $username (" . role_label($role) . ')', 'user', (int) $pdo->lastInsertId());
                }
                flash('success', 'User saved.'); redirect('/users.php');
            }
            $editId = $id; $showNew = !$id;
        }
    } catch (PDOException $e) { $errors[] = $e->getCode() === '23000' ? 'That username is already taken.' : 'Could not save the user.'; $editId = input_int($_POST, 'id'); $showNew = !$editId; }
    catch (RuntimeException $e) { $errors[] = $e->getMessage(); }
}
$users = $pdo->query('SELECT u.*, b.name AS branch_name, c.name AS customer_name FROM users u LEFT JOIN branches b ON b.id = u.branch_id LEFT JOIN customers c ON c.id = u.customer_id ORDER BY u.role = \'customer\', u.is_active DESC, u.full_name')->fetchAll();
$edit = $editId ? $pdo->query('SELECT * FROM users WHERE id = ' . $editId)->fetch() : null;
if (!empty($_POST['action']) && $errors) $edit = array_merge($edit ?: [], $_POST);
$pageTitle = 'Staff & Roles';
require __DIR__ . '/includes/header.php';
page_header('Staff & roles', 'Who can sign in, which branch they belong to and what they are allowed to do.', '<a class="btn btn-primary" href="?new=1">' . icon('user-plus', 16) . ' Add user</a>');
foreach ($errors as $er) echo '<div class="alert alert-error">' . icon('alert-circle', 18) . '<span>' . e($er) . '</span></div>';
?>
<div class="layout-2-1">
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>User</th><th>Role</th><th>Branch / customer</th><th>Last sign-in</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($users as $u): ?>
  <tr class="<?= $u['is_active'] ? '' : 'row-muted' ?>"><td class="strong"><?= e($u['full_name']) ?><div class="cell-sub">@<?= e($u['username']) ?> · <?= e($u['email'] ?: '—') ?></div></td>
  <td><?= e(role_label($u['role'])) ?></td><td class="text-secondary"><?= e($u['role'] === 'customer' ? $u['customer_name'] : ($u['branch_name'] ?: 'All branches')) ?></td>
  <td class="text-secondary nowrap"><?= e(fmt_datetime($u['last_login_at'])) ?></td><td><?= status_badge($u['is_active'] ? 'active' : 'inactive') ?></td>
  <td class="actions"><a class="btn btn-secondary btn-sm" href="?edit=<?= (int) $u['id'] ?>"><?= icon('pencil', 13) ?> Edit</a></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<div class="card"><h3 class="mb-3">Roles</h3>
<?php foreach (role_definitions() as $k => $r): ?><div style="padding:8px 0;border-bottom:1px solid var(--border)"><div class="strong"><?= e($r['label']) ?></div><div class="text-muted text-sm"><?= e($r['desc']) ?></div></div><?php endforeach; ?></div>
</div>
<?php if ($edit || $showNew): $v = fn($k, $d = '') => (string) ($edit[$k] ?? $d); ?>
<div class="modal-overlay" data-static><div class="modal lg"><div class="modal-header"><h3><?= $edit && !empty($edit['id']) ? 'Edit user' : 'Add user' ?></h3><a class="modal-close" href="<?= e(app_url('/users.php')) ?>">&times;</a></div>
<form method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
<div class="form-grid-2">
  <?= fld('Full name', 'full_name', $v('full_name'), 'text', 'required maxlength="120"') ?><?= fld('Username', 'username', $v('username'), 'text', 'required maxlength="30" autocomplete="off"') ?>
  <?= fld('E-mail', 'email', $v('email'), 'email', '', '', true) ?><?= fld('Phone', 'phone', $v('phone'), 'tel', '', '', true) ?>
  <?= sel('Role', 'role', rows_to_pairs(array_map(fn($k, $r) => ['id' => $k, 'name' => $r['label']], array_keys(role_definitions()), role_definitions())), $v('role', 'operations'), null, 'required' . (!empty($edit['id']) && (int) $edit['id'] === (int) $me['id'] ? ' disabled' : '')) ?>
  <?= sel('Branch', 'branch_id', branch_pairs(), $v('branch_id'), 'All branches', '', 'Branch staff only see their own branch’s jobs.', true) ?>
  <?= sel('Customer (portal users only)', 'customer_id', customer_pairs(), $v('customer_id'), '— not a portal user —', '', '', true) ?>
  <?= fld(!empty($edit['id']) ? 'New password' : 'Password', 'password', '', 'password', 'autocomplete="new-password"', !empty($edit['id']) ? 'Leave empty to keep the current password.' : '', !empty($edit['id'])) ?>
</div>
<?php if (!empty($edit['id'])): ?><label class="check"><input type="checkbox" name="is_active" <?= !empty($edit['is_active']) ? 'checked' : '' ?>> Active (can sign in)</label><?php endif; ?>
<div class="modal-footer"><a class="btn btn-secondary" href="<?= e(app_url('/users.php')) ?>">Cancel</a><button class="btn btn-primary" type="submit"><?= icon('save', 15) ?> Save user</button></div></form></div></div>
<?php endif; require __DIR__ . '/includes/footer.php'; ?>
