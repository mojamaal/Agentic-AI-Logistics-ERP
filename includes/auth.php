<?php
/**
 * Authentication, role-based authorization (RBAC), brute-force protection
 * and the audit-log writer.
 */
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/../config/db.php';

start_secure_session();

// ---------------------------------------------------------------------
// Roles & permissions
// ---------------------------------------------------------------------

/** Business roles of a freight forwarding company. */
function role_definitions(): array
{
    return [
        'owner'         => ['label' => 'Owner / Director',     'desc' => 'Full access to every module, approvals, staff accounts and settings.'],
        'sales_manager' => ['label' => 'Sales Manager',        'desc' => 'Pipeline, quotations, pricing approvals, customer credit and sales reports.'],
        'sales'         => ['label' => 'Sales Executive',      'desc' => 'Leads, customers, rate lookups, quotations and bookings.'],
        'ops_manager'   => ['label' => 'Operations Manager',   'desc' => 'Runs all shipments: consolidations, containers, approvals, job closure and profitability.'],
        'operations'    => ['label' => 'Operations Executive', 'desc' => 'Sea / air / land job handling, milestones, tracking, carrier and agent coordination.'],
        'documentation' => ['label' => 'Documentation',        'desc' => 'Prepares B/L, AWB, invoices, packing lists and other shipping documents.'],
        'customs'       => ['label' => 'Customs Clearance',    'desc' => 'Import / export clearance records, duties and release tracking.'],
        'transport'     => ['label' => 'Transport Coordinator', 'desc' => 'Trips, vehicles, drivers, fleet maintenance and proof of delivery.'],
        'warehouse'     => ['label' => 'Warehouse / CFS',      'desc' => 'Receives, stores, picks and dispatches customer cargo.'],
        'accountant'    => ['label' => 'Accounts / Finance',   'desc' => 'Invoicing, collections, supplier bills, payments, ledger and financial statements.'],
        'customer'      => ['label' => 'Customer (portal)',    'desc' => 'External customer: sees only their own shipments, documents and invoices.'],
    ];
}

function role_label(?string $role): string
{
    return role_definitions()[$role]['label'] ?? ucwords(str_replace('_', ' ', (string) $role));
}

/** Permission => roles that hold it. The owner implicitly holds every permission. */
function permission_matrix(): array
{
    static $m = null;
    if ($m !== null) return $m;
    $sm = 'sales_manager'; $sa = 'sales'; $om = 'ops_manager'; $op = 'operations'; $dc = 'documentation'; $cu = 'customs';
    $tr = 'transport'; $wh = 'warehouse'; $ac = 'accountant';
    $staff = [$sm, $sa, $om, $op, $dc, $cu, $tr, $wh, $ac];
    return $m = [
        'dashboard.view'      => $staff,
        'tasks.view'          => $staff,
        'branches.all'        => [$sm, $om, $ac],
        // CRM
        'crm.view'            => [$sm, $sa, $om, $op, $ac],
        'crm.edit'            => [$sm, $sa],
        'customers.credit'    => [$sm, $ac],
        // Rates & quotes
        'rates.view'          => [$sm, $sa, $om, $op, $ac],
        'rates.manage'        => [$sm, $om],
        'quotes.view'         => [$sm, $sa, $om, $op, $ac],
        'quotes.create'       => [$sm, $sa],
        'quotes.approve'      => [$sm],
        'quotes.convert'      => [$sm, $sa, $om],
        // Shipments
        'shipments.view'      => $staff,
        'shipments.create'    => [$sm, $sa, $om, $op],
        'shipments.edit'      => [$sm, $om, $op, $sa],
        'shipments.milestones' => [$om, $op, $dc, $cu, $tr, $wh],
        'shipments.close'     => [$om, $ac],
        'shipments.cancel'    => [$om],
        'shipments.dg_approve' => [$om],
        'consol.manage'       => [$om, $op, $wh],
        'containers.manage'   => [$om, $op],
        // Cost sheet & profitability
        'charges.view'        => [$sm, $sa, $om, $op, $ac, $cu, $tr],
        'charges.edit'        => [$sm, $sa, $om, $op, $ac, $cu, $tr],
        'charges.approve'     => [$sm, $om, $ac],
        'profit.view'         => [$sm, $om, $ac],
        // Documents
        'docs.view'           => $staff,
        'docs.manage'         => [$dc, $op, $om, $cu, $sa],
        'docs.approve'        => [$om, $dc],
        // Customs
        'customs.view'        => [$cu, $om, $op, $dc, $ac],
        'customs.manage'      => [$cu, $om],
        // Transport & fleet
        'transport.view'      => [$tr, $om, $op, $wh, $ac],
        'transport.manage'    => [$tr, $om, $op],
        'fleet.manage'        => [$tr, $om],
        // Warehouse
        'warehouse.view'      => [$wh, $om, $op, $tr, $ac],
        'warehouse.manage'    => [$wh, $om],
        // Partners, insurance & claims
        'partners.view'       => [$om, $op, $ac, $sm, $sa, $cu, $tr],
        'partners.manage'     => [$om, $ac],
        'claims.view'         => [$om, $op, $sm, $ac],
        'claims.manage'       => [$om, $op],
        // Finance
        'finance.view'        => [$ac],
        'invoices.view'       => [$ac, $sm, $om, $sa],
        'invoices.create'     => [$ac],
        'payments.receive'    => [$ac],
        'bills.manage'        => [$ac],
        'supplier.pay'        => [$ac],
        'expenses.manage'     => [$ac],
        'reports.view'        => [$sm, $om, $ac],
        'reports.finance'     => [$ac],
        'audit.view'          => [$ac, $om],
        'masterdata.manage'   => [$om, $ac],
        'users.manage'        => [],
        'settings.manage'     => [],
        'ai.use'              => $staff,
        'hr.view'             => [$om, $ac],
        'hr.payroll'          => [$ac],
        'portal.access'       => ['customer'],
    ];
}

function user_can(?array $user, string $permission): bool
{
    if (!$user || empty($user['role'])) { return false; }
    $role = $user['role'] === 'admin' ? 'owner' : $user['role'];
    if ($role === 'customer') { return $permission === 'portal.access'; }
    if ($role === 'owner') { return $permission !== 'portal.access'; }
    return in_array($role, permission_matrix()[$permission] ?? [], true);
}

function can(string $permission): bool
{
    return user_can(current_user(), $permission);
}

function can_any(array $permissions): bool
{
    foreach ($permissions as $p) { if (can($p)) { return true; } }
    return false;
}

function deny_access(): never
{
    http_response_code(403);
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'You do not have permission to do that.']);
        exit;
    }
    require __DIR__ . '/../403.php';
    exit;
}

/** Guard a page/endpoint: user must hold at least one of the permissions. */
function require_permission(string|array $permissions): void
{
    require_login();
    if (!can_any((array) $permissions)) { deny_access(); }
}

/** Where a user lands after login, based on what they can do. */
function home_path_for(?array $user): string
{
    if (user_can($user, 'portal.access')) { return '/portal/index.php'; }
    if (user_can($user, 'dashboard.view')) { return '/index.php'; }
    return '/tasks.php';
}

/** SQL fragment limiting a branch column to the user's branch, unless they may see all branches. */
function branch_scope(string $column, array &$params, string $paramName = ':_bs'): string
{
    $u = current_user();
    if (!$u || can('branches.all') || empty($u['branch_id'])) { return ''; }
    $params[$paramName] = (int) $u['branch_id'];
    return " AND ($column = $paramName OR $column IS NULL)";
}

// ---------------------------------------------------------------------
// Session / login
// ---------------------------------------------------------------------

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return isset($_SESSION['user']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Your session has expired. Please sign in again.']);
            exit;
        }
        header('Location: ' . app_url('/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI'] ?? '')));
        exit;
    }
    // Keep role/active flag fresh so a demoted or disabled user loses access immediately.
    static $refreshed = false;
    if (!$refreshed) {
        $refreshed = true;
        $stmt = db()->prepare('SELECT id, username, full_name, email, role, branch_id, customer_id, is_active FROM users WHERE id = :id');
        $stmt->execute([':id' => $_SESSION['user']['id']]);
        $fresh = $stmt->fetch();
        if (!$fresh || (int) $fresh['is_active'] !== 1) {
            $_SESSION = [];
            header('Location: ' . app_url('/login.php'));
            exit;
        }
        $_SESSION['user'] = array_merge($_SESSION['user'], $fresh);
    }
}

function app_url(string $path = ''): string
{
    return rtrim(APP_URL, '/') . '/' . ltrim($path, '/');
}

function login_attempts_recent(string $username, string $ip): int
{
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE (username = :u OR ip_address = :ip) AND success = 0
           AND attempted_at > (NOW() - INTERVAL :mins MINUTE)'
    );
    $stmt->bindValue(':u', $username);
    $stmt->bindValue(':ip', $ip);
    $stmt->bindValue(':mins', LOGIN_LOCKOUT_MINUTES, PDO::PARAM_INT);
    $stmt->execute();
    return (int) $stmt->fetchColumn();
}

function record_login_attempt(string $username, string $ip, bool $success): void
{
    db()->prepare('INSERT INTO login_attempts (username, ip_address, success) VALUES (:u, :ip, :s)')
        ->execute([':u' => $username, ':ip' => $ip, ':s' => $success ? 1 : 0]);
}

function attempt_login(string $username, string $password): array|string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    if (login_attempts_recent($username, $ip) >= LOGIN_MAX_ATTEMPTS) {
        return 'Too many failed attempts. Please try again in ' . LOGIN_LOCKOUT_MINUTES . ' minutes.';
    }
    $stmt = db()->prepare('SELECT * FROM users WHERE username = :u LIMIT 1');
    $stmt->execute([':u' => $username]);
    $user = $stmt->fetch();
    if (!$user || !password_verify($password, $user['password_hash'])) {
        record_login_attempt($username, $ip, false);
        return 'Invalid username or password.';
    }
    if ((int) $user['is_active'] !== 1) {
        record_login_attempt($username, $ip, false);
        return 'This account has been deactivated. Contact the business owner.';
    }
    record_login_attempt($username, $ip, true);
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = :h WHERE id = :id')
            ->execute([':h' => password_hash($password, PASSWORD_DEFAULT), ':id' => $user['id']]);
    }
    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id')->execute([':id' => $user['id']]);
    session_regenerate_id(true);
    unset($user['password_hash']);
    $_SESSION['user'] = $user;
    log_activity('login', 'Signed in', 'user', (int) $user['id']);
    return $user;
}

function logout(): void
{
    log_activity('logout', 'Signed out');
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

/**
 * Audit trail writer. Every important business action calls this with a
 * human-readable description and (ideally) the entity it touched, so the
 * audit log can answer "who changed what, and when". Field-level changes
 * also store the field name, previous value, new value and (optional) reason.
 */
function log_activity(string $action, string $details = '', ?string $entityType = null, ?int $entityId = null, ?string $field = null, $old = null, $new = null, ?string $reason = null): void
{
    try {
        db()->prepare(
            'INSERT INTO activity_log (user_id, action, entity_type, entity_id, details, field_name, old_value, new_value, reason, ip_address) VALUES (:u, :a, :et, :eid, :d, :f, :o, :n, :r, :ip)'
        )->execute([
            ':u' => current_user()['id'] ?? null, ':a' => $action, ':et' => $entityType, ':eid' => $entityId,
            ':d' => mb_substr($details, 0, 60000), ':f' => $field, ':o' => $old === null ? null : mb_substr((string) $old, 0, 250), ':n' => $new === null ? null : mb_substr((string) $new, 0, 250),
            ':r' => $reason ? mb_substr($reason, 0, 250) : null, ':ip' => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {
        error_log('Audit log write failed: ' . $e->getMessage());
    }
}

/** Audit a field change: "Selling rate changed from X to Y" with who/when (row) and optional reason. */
function log_change(string $action, string $label, string|float|int|null $old, string|float|int|null $new, ?string $entityType, ?int $entityId, string $subject = '', ?string $reason = null): void
{
    log_activity($action, ($subject !== '' ? $subject . ' · ' : '') . $label . ' changed from ' . ($old === null || $old === '' ? '—' : $old) . ' to ' . ($new === null || $new === '' ? '—' : $new) . ($reason ? ' (reason: ' . $reason . ')' : ''), $entityType, $entityId, $label, $old, $new, $reason);
}
