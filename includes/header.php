<?php
/**
 * Shared page header. Set $pageTitle (and optionally $bodyClass) before including.
 * Must be included AFTER bootstrap.php and the page's permission guard.
 */
$user = current_user();
$pageTitle = $pageTitle ?? APP_NAME;
$pdo = db();
expire_quotes();

// Live alerts are cached for 60 s per user to keep every page fast.
$__ck = 'alerts_' . ($user['id'] ?? 0);
if (!isset($_SESSION[$__ck]) || (time() - ($_SESSION[$__ck]['t'] ?? 0)) > 60 || isset($_GET['_refresh'])) {
    $_SESSION[$__ck] = ['t' => time(), 'a' => live_alerts()];
}
$notifications = $_SESSION[$__ck]['a'];
$notifCount = array_sum(array_map(fn($n) => $n[5], $notifications));
$navBadges = ['approvals' => 0, 'tasks' => 0];
foreach ($notifications as $__n) {
    if (str_contains($__n[4], '/approvals.php')) $navBadges['approvals'] = $__n[5];
    if (str_contains($__n[2], 'overdue task')) $navBadges['tasks'] = $__n[5];
}
unset($__n);
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script src="<?= e(app_url('/assets/vendor/lucide.min.js')) ?>" defer></script>
<link rel="stylesheet" href="<?= e(app_url('/assets/css/style.css')) ?>?v=7">
<link rel="stylesheet" href="<?= e(app_url('/assets/css/erp.css')) ?>?v=3">
<link rel="stylesheet" href="<?= e(app_url("/assets/css/freight.css")) ?>?v=3">
<link rel="stylesheet" href="<?= e(app_url('/assets/css/theme.css')) ?>?v=1"><link rel="stylesheet" href="<?= e(app_url('/assets/css/copilot.css')) ?>?v=1">
<script>window.APP = { url: <?= json_encode(app_url('')) ?>, csrf: <?= json_encode(csrf_token()) ?>, currency: <?= json_encode(setting('currency_symbol', 'Rs.')) ?> };</script>
</head>
<body class="<?= e($bodyClass ?? '') ?>">
<div class="app-shell">
<?php require __DIR__ . '/sidebar.php'; ?>
<div class="main-col">
<header class="topbar no-print">
  <button class="icon-btn menu-toggle" type="button" data-nav-toggle aria-label="Open menu"><?= icon('menu', 18) ?></button>
  <div class="topbar-search" id="globalSearch">
    <label class="search-box">
      <?= icon('search', 16) ?>
      <input type="search" id="globalSearchInput" placeholder="Search jobs, customers, invoices, B/L or container no…" autocomplete="off" aria-label="Global search">
      <span class="kbd hide-sm">/</span>
    </label>
    <div class="search-results" id="globalSearchResults" hidden></div>
  </div>
  <div class="topbar-actions">
    <?php $__new = array_filter([
        can('shipments.create') ? ['/ops/shipment_form.php', 'New booking / job', 'ship'] : null,
        can('quotes.create') ? ['/sales/quote_form.php', 'New quotation', 'file-text'] : null,
        can('crm.edit') ? ['/crm/lead_form.php', 'New lead / inquiry', 'user-plus'] : null,
        can('warehouse.manage') ? ['/warehouse/receive.php', 'Receive cargo', 'package-plus'] : null,
        can('transport.manage') ? ['/transport/trip_form.php', 'New transport trip', 'truck'] : null,
        can('invoices.create') ? ['/finance/invoice_create.php', 'New invoice', 'receipt'] : null,
        can('bills.manage') ? ['/finance/bill_form.php', 'Record supplier bill', 'file-spreadsheet'] : null,
    ]); if ($__new): ?>
    <div class="dropdown" data-dropdown>
      <button class="btn btn-primary btn-sm" type="button" data-dropdown-toggle><?= icon('plus', 15) ?> <span class="hide-sm">New</span></button>
      <div class="dropdown-panel" hidden>
        <?php foreach ($__new as $__i): ?><a class="dropdown-item" href="<?= e(app_url($__i[0])) ?>"><?= icon($__i[2], 15) ?> <?= e($__i[1]) ?></a><?php endforeach; ?>
      </div>
    </div>
    <?php endif; unset($__new, $__i); ?>
    <div class="dropdown" data-dropdown>
      <button class="icon-btn" type="button" data-dropdown-toggle aria-label="Alerts" title="Alerts">
        <?= icon('bell', 17) ?><?php if ($notifCount): ?><span class="dot-count"><?= $notifCount > 99 ? '99+' : $notifCount ?></span><?php endif; ?>
      </button>
      <div class="dropdown-panel wide" hidden>
        <div class="dropdown-head"><span>Alerts</span><span class="text-muted text-sm"><?= count($notifications) ?> active</span></div>
        <?php if (!$notifications): ?>
          <div class="search-empty"><?= icon('check-circle-2', 20) ?><div class="mt-2">All clear — nothing needs your attention.</div></div>
        <?php endif; ?>
        <?php foreach ($notifications as $__n): ?>
          <a class="notif-item" href="<?= e(app_url($__n[4])) ?>">
            <span class="icon-tile sm <?= e($__n[1]) ?>"><?= icon($__n[0], 15) ?></span>
            <div><div class="nt"><?= e($__n[2]) ?></div><div class="ns"><?= e($__n[3]) ?></div></div>
          </a>
        <?php endforeach; unset($__n); ?>
      </div>
    </div>
    <div class="dropdown" data-dropdown>
      <button class="icon-btn" type="button" data-dropdown-toggle aria-label="Account" style="width:auto;padding:2px 10px 2px 2px;gap:8px;">
        <span class="avatar" style="width:30px;height:30px;font-size:12px;"><?= e(strtoupper(substr($user['full_name'] ?? '?', 0, 1))) ?></span>
        <span class="hide-sm" style="font-size:13px;font-weight:600;color:var(--dark);"><?= e(explode(' ', $user['full_name'] ?? '')[0]) ?></span>
        <?= icon('chevron-down', 14) ?>
      </button>
      <div class="dropdown-panel" hidden>
        <div class="dropdown-head" style="display:block;">
          <div><?= e($user['full_name'] ?? '') ?></div>
          <div class="text-muted text-sm" style="font-weight:500;"><?= e(role_label($user['role'] ?? '')) ?> · @<?= e($user['username'] ?? '') ?></div>
        </div>
        <a class="dropdown-item" href="<?= e(app_url('/tasks.php')) ?>"><?= icon('list-checks', 15) ?> My work</a>
        <?php if (can('settings.manage')): ?><a class="dropdown-item" href="<?= e(app_url('/settings.php')) ?>"><?= icon('settings', 15) ?> Settings</a><?php endif; ?>
        <?php if (can('users.manage')): ?><a class="dropdown-item" href="<?= e(app_url('/users.php')) ?>"><?= icon('users', 15) ?> Staff & roles</a><?php endif; ?>
        <div class="dropdown-sep"></div>
        <a class="dropdown-item" href="<?= e(app_url('/logout.php')) ?>"><?= icon('log-out', 15) ?> Sign out</a>
      </div>
    </div>
  </div>
</header>
<main class="main-content">
<?php $__flashes = get_flashes(); if ($__flashes): ?>
<div class="flash-stack" role="status">
<?php foreach ($__flashes as $__f): ?>
  <div class="alert alert-<?= e($__f['type']) ?>" data-autodismiss><?= icon($__f['type'] === 'success' ? 'check-circle-2' : ($__f['type'] === 'error' ? 'alert-circle' : ($__f['type'] === 'warning' ? 'alert-triangle' : 'info')), 18) ?><span><?= e($__f['message']) ?></span><button class="alert-close" type="button" aria-label="Dismiss">&times;</button></div>
<?php endforeach; unset($__f, $__flashes); ?>
</div>
<?php endif; ?>
<script src="<?= e(app_url('/assets/js/app.js')) ?>?v=6"></script>
<?php foreach ($pageScripts ?? [] as $__src): ?><script src="<?= e($__src) ?>"></script><?php endforeach; ?>
