<?php
/** Customer-portal shell. Requires a logged-in portal user ($pu = current user, $cust = their customer row). */
$pu = current_user();
$cust = db()->prepare('SELECT * FROM customers WHERE id = :i'); $cust->execute([':i' => $pu['customer_id']]); $cust = $cust->fetch();
if (!$cust) { logout(); redirect('/login.php'); }
$unread = (int) db()->query('SELECT COUNT(*) FROM notifications WHERE customer_id = ' . (int) $cust['id'] . ' AND is_read = 0')->fetchColumn();
$script = $_SERVER['SCRIPT_NAME'] ?? '';
$nav = [['/portal/index.php', 'Home', 'layout-grid'], ['/portal/shipments.php', 'My shipments', 'ship'], ['/portal/request.php', 'Quotes & bookings', 'file-plus'], ['/portal/invoices.php', 'Invoices', 'receipt']];
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title><?= e($pageTitle ?? 'Portal') ?> · <?= e(setting('company_name', APP_NAME)) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet"><script src="<?= e(app_url('/assets/vendor/lucide.min.js')) ?>" defer></script>
<link rel="stylesheet" href="<?= e(app_url('/assets/css/style.css')) ?>?v=7"><link rel="stylesheet" href="<?= e(app_url('/assets/css/erp.css')) ?>?v=3"><link rel="stylesheet" href="<?= e(app_url('/assets/css/freight.css')) ?>?v=3"><link rel="stylesheet" href="<?= e(app_url('/assets/css/theme.css')) ?>?v=1"><link rel="stylesheet" href="<?= e(app_url('/assets/css/copilot.css')) ?>?v=1">
<script>window.APP = { url: <?= json_encode(app_url('')) ?>, csrf: <?= json_encode(csrf_token()) ?>, currency: 'Rs.' };</script></head>
<body class="portal-body"><header class="portal-top"><div class="inner">
  <div class="brutal-logo"><span class="mark">CS</span><span class="word"><?= e(APP_NAME) ?></span></div>
  <nav class="portal-nav"><?php foreach ($nav as [$h, $l, $i]): ?><a class="<?= str_ends_with($script, $h) || ($h === '/portal/shipments.php' && str_ends_with($script, '/portal/shipment.php')) ? 'active' : '' ?>" href="<?= e(app_url($h)) ?>"><?= icon($i, 15) ?> <?= e($l) ?></a><?php endforeach; ?></nav>
  <div class="flex items-center gap-3"><a class="icon-btn" href="<?= e(app_url('/portal/index.php#notes')) ?>" title="Notifications" style="position:relative"><?= icon('bell', 17) ?><?php if ($unread): ?><span class="dot-count"><?= $unread ?></span><?php endif; ?></a>
    <div class="text-sm" style="text-align:right"><div class="strong"><?= e($pu['full_name']) ?></div><div class="text-muted"><?= e($cust['name']) ?></div></div><a class="btn btn-secondary btn-sm" href="<?= e(app_url('/logout.php')) ?>">Sign out</a></div></div></header>
<main class="portal-main">
<?php foreach (get_flashes() as $__f): ?><div class="alert alert-<?= e($__f['type']) ?>"><span><?= e($__f['message']) ?></span></div><?php endforeach; ?>
<script src="<?= e(app_url('/assets/js/app.js')) ?>?v=6"></script>
<?php require __DIR__ . '/copilot_ui.php'; ?>
<style>.portal-body { --sidebar-w: 0px; } .portal-main { padding-bottom: 120px; }</style>
