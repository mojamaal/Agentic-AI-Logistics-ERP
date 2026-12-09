<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('claims.view');
$pdo = db(); $status = input($_GET, 'status'); $q = input($_GET, 'q'); $where = '1=1'; $p = [];
if ($status !== '') { $where .= ' AND c.status = :s'; $p[':s'] = $status; } if ($q !== '') { $where .= ' AND (c.claim_no LIKE :q OR s.job_no LIKE :q2 OR cu.name LIKE :q3)'; $p[':q'] = $p[':q2'] = $p[':q3'] = "%$q%"; }
$st = $pdo->prepare("SELECT c.*, s.job_no, cu.name AS customer FROM claims c JOIN shipments s ON s.id = c.shipment_id JOIN customers cu ON cu.id = c.customer_id WHERE $where ORDER BY c.id DESC LIMIT 150"); $st->execute($p); $rows = $st->fetchAll();
$counts = array_column($pdo->query('SELECT status, COUNT(*) n FROM claims GROUP BY status')->fetchAll(), 'n', 'status');
$open = $pdo->query("SELECT COALESCE(SUM(claim_amount * IF(currency = '" . base_currency() . "', 1, COALESCE((SELECT rate_to_base FROM currencies x WHERE x.code = claims.currency),1))),0) FROM claims WHERE status IN ('open','investigating','submitted')")->fetchColumn();
$pageTitle = 'Claims';
require __DIR__ . '/../includes/header.php';
page_header('Cargo claims', 'Damage, shortage and loss claims — with photos, inspection reports, insurance and settlement, instead of e-mail threads.', can('claims.manage') ? btn_link('/claims/claim_form.php', 'Report a claim', 'plus', 'btn btn-primary') : '');
nav_claims();
?>
<div class="stat-strip"><div><div class="sl">Open claims</div><div class="sv"><?= (int) (($counts['open'] ?? 0) + ($counts['investigating'] ?? 0) + ($counts['submitted'] ?? 0)) ?></div></div><div><div class="sl">Claimed value (open)</div><div class="sv"><?= format_money_short($open) ?></div></div><div><div class="sl">Settled</div><div class="sv text-success"><?= (int) ($counts['settled'] ?? 0) ?></div></div><div><div class="sl">Rejected</div><div class="sv"><?= (int) ($counts['rejected'] ?? 0) ?></div></div></div>
<div class="card flush"><div style="padding:16px 16px 0;"><form method="get" class="filter-bar"><div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Claim, job or customer"></div><?= filter_chips('status', ['' => 'All', 'open' => 'Open', 'investigating' => 'Investigating', 'submitted' => 'Submitted to insurer', 'settled' => 'Settled', 'rejected' => 'Rejected', 'closed' => 'Closed'], $status, $counts) ?></form></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Claim</th><th>Job / customer</th><th>Type</th><th>Discovered</th><th class="num">Claimed</th><th class="num">Settled</th><th>Status</th></tr></thead><tbody><?php foreach ($rows as $c): ?><tr><td><a class="link strong mono" href="<?= e(app_url('/claims/claim_view.php?id=' . $c['id'])) ?>"><?= e($c['claim_no']) ?></a></td><td><?= shipment_link(['id' => $c['shipment_id'], 'job_no' => $c['job_no']]) ?><div class="cell-sub"><?= e($c['customer']) ?></div></td><td><?= e(ucfirst($c['claim_type'])) ?></td><td><?= e(fmt_date($c['discovered_date'])) ?><div class="cell-sub"><?= e($c['discovered_location']) ?></div></td><td class="num"><?= fmt_ccy($c['claim_amount'], $c['currency']) ?></td><td class="num"><?= $c['settled_amount'] !== null ? fmt_ccy($c['settled_amount'], $c['currency']) : '—' ?></td><td><?= status_badge($c['status']) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('siren', 'No claims', 'Report a claim from the shipment when cargo arrives damaged or short.'); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
