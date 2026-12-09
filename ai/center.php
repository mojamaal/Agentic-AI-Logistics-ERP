<?php
/** Command Centre: today's briefing, proactive alerts, actions waiting for approval, workflows and the agents. */
require_once __DIR__ . '/../includes/ai/core.php';
require_permission('ai.use');
if (is_post()) {
    verify_csrf();
    if (input($_POST, 'action') === 'autonomy' && can('settings.manage') && in_array(input($_POST, 'max'), ['ask', 'safe', 'trusted'], true)) {
        q_run("INSERT INTO settings (setting_key, setting_value) VALUES ('ai_max_autonomy', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)", [input($_POST, 'max')]);
        log_activity('ai_settings', 'Highest AI autonomy set to ' . input($_POST, 'max'));
        flash('success', 'Saved.');
    } elseif (input($_POST, 'action') === 'scan') { ai_scan(true); flash('success', 'The agents checked everything again.'); }
    redirect('/ai/center.php');
}
$brief = ai_briefing(); $alerts = ai_alerts(80); $wid = input_int($_GET, 'workflow');
$managers = in_array(current_user()['role'], ['owner', 'ops_manager', 'sales_manager'], true);
$pending = q_all("SELECT id FROM ai_actions WHERE status = 'pending' AND (user_id = ?" . ($managers ? ' OR workflow_id IS NOT NULL' : '') . ') ' . ($wid ? 'AND workflow_id = ' . $wid : '') . ' ORDER BY id DESC LIMIT 30', [me_id()]);
$workflows = q_all('SELECT w.*, u.full_name FROM ai_workflows w JOIN users u ON u.id = w.created_by' . ($managers ? '' : ' WHERE w.created_by = ' . me_id()) . ' ORDER BY (w.id = ' . $wid . ') DESC, w.id DESC LIMIT 6');
$pageTitle = 'Command Centre';
require __DIR__ . '/../includes/header.php';
page_header('Command Centre', 'The agents watch the business and prepare the work. You decide.', post_btn('scan', [], 'Check again', 'btn btn-secondary', '', 'refresh-cw') . ' ' . btn_link('/ai/assistant.php', 'Open AI Assistant', 'sparkles', 'btn btn-primary'));
$critical = count(array_filter($alerts, fn($a) => $a['severity'] === 'critical'));
?>
<div class="kpi-grid">
  <?= kpi('Active shipments', (string) ($brief['active_shipments'] ?? 0), 'ship', 'blue', ($brief['arriving_next_2_days'] ?? 0) . ' arriving · ' . ($brief['departing_next_2_days'] ?? 0) . ' departing in 2 days') ?>
  <?= kpi('Critical issues', (string) $critical, 'siren', $critical ? 'red' : 'green', count($alerts) . ' open alerts') ?>
  <?= kpi('Actions to approve', (string) count($pending), 'check-circle-2', 'purple', 'Prepared by the agents') ?>
  <?= kpi('Money at stake', format_money_short(array_sum(array_column($alerts, 'amount'))), 'wallet', 'amber', 'Across open alerts') ?>
</div>
<div class="layout-2-1">
  <div class="grid-gap">
    <?php if ($wid === 0): ?>
    <div class="card flush"><div class="card-head"><h3>What needs attention</h3></div>
      <?php foreach (array_slice($alerts, 0, 40) as $a): $ag = ai_agents()[$a['agent']] ?? ['Copilot', 'sparkles']; ?>
        <div class="alert-row" data-alert="<?= (int) $a['id'] ?>"><span class="icon-tile sm <?= $a['severity'] === 'critical' ? 'red' : ($a['severity'] === 'warning' ? 'amber' : 'blue') ?>"><?= icon($ag[1], 15) ?></span>
          <div class="x"><div class="t"><?= e($a['title']) ?></div><div class="d"><?= e($a['detail']) ?></div><div class="m"><?= e($ag[0]) ?> · <?= e($a['recommendation']) ?><?= $a['amount'] ? ' · <b>' . e(format_money($a['amount'])) . '</b>' : '' ?></div></div>
          <div class="go"><a class="btn btn-secondary btn-sm" href="<?= e(app_url($a['link'])) ?>">Open</a><button class="btn btn-ghost btn-sm" type="button" data-copilot-ask="<?= e('Help me with this: ' . $a['title'] . '. ' . $a['detail']) ?>"><?= icon('sparkles', 14) ?> Ask AI</button><button class="btn btn-ghost btn-sm" type="button" data-dismiss title="Dismiss">&times;</button></div></div>
      <?php endforeach; if (!$alerts) echo empty_state('check-circle-2', 'All clear', 'The agents found nothing that needs you.'); ?>
    </div>
    <?php endif; ?>
    <?php foreach ($workflows as $w): $findings = json_decode($w['data'], true) ?: []; ?>
      <div class="card"><div class="card-head"><div><h3><?= e($w['title']) ?></h3><div class="sub"><?= $w['kind'] === 'shipment_plan' ? 'Shipment proposal' : 'Delay action plan' ?> · <?= e($w['full_name']) ?> · <?= e(fmt_datetime($w['created_at'])) ?></div></div><?= status_badge($w['status'] === 'done' ? 'done' : 'pending') ?></div>
        <?php foreach ($findings as $name => $lines): $icon = 'sparkles'; foreach (ai_agents() as $x) if ($x[0] === $name) $icon = $x[1]; ?>
          <div class="wf-step"><span class="cp-orb"><?= icon($icon, 17) ?></span><div class="b"><div class="t"><?= e($name) ?></div><?php foreach ((array) $lines as $l): ?><div class="f"><?= e($l) ?></div><?php endforeach; ?></div></div>
        <?php endforeach; ?></div>
    <?php endforeach; ?>
  </div>
  <div class="grid-gap">
    <div class="card"><div class="card-head"><h3>Waiting for your approval</h3></div><div id="pendingCards"></div><?php if (!$pending) echo '<p class="text-muted">Nothing is waiting.</p>'; ?></div>
    <div class="card"><div class="card-head"><h3>Plan with the agents</h3></div>
      <button class="btn btn-secondary btn-block" type="button" data-copilot-ask="What needs attention today?">Daily operations briefing</button>
      <button class="btn btn-secondary btn-block mt-2" type="button" data-copilot-ask="ABC Furniture wants to import one 40HC of furniture from Shanghai to Colombo. Prepare a shipment proposal.">New shipment proposal (example)</button>
      <button class="btn btn-secondary btn-block mt-2" type="button" data-copilot-ask="Which shipments are delayed? Build an action plan for the most urgent one.">Delay action plan</button></div>
    <div class="card"><div class="card-head"><h3>Specialist agents</h3></div>
      <?php foreach (ai_agents() as $a): ?><div class="alert-row" style="padding:10px 0"><span class="cp-orb" style="width:30px;height:30px"><?= icon($a[1], 15) ?></span><div class="x"><div class="t" style="font-size:13px"><?= e($a[0]) ?></div><div class="m"><?= e($a[2]) ?></div></div></div><?php endforeach; ?></div>
    <?php if (can('settings.manage')): ?><form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="autonomy"><div class="card-head"><h3>AI guardrail</h3></div><?= sel('Highest autonomy any user may choose', 'max', ['ask' => 'Always ask before acting', 'safe' => 'Allow safe tasks automatically', 'trusted' => 'Allow routine tasks automatically'], setting('ai_max_autonomy', 'trusted')) ?><button class="btn btn-primary btn-sm">Save</button></form><?php endif; ?>
  </div>
</div>
<script>
  window.addEventListener('load', () => {
    const A = window.CalishipAI; if (!A) return;
    const cards = <?= json_encode(array_map(fn($r) => ai_action_card((int) $r['id']), $pending), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
    document.getElementById('pendingCards').innerHTML = cards.map(A.card).join(''); A.icons();
    document.querySelectorAll('[data-dismiss]').forEach((b) => b.addEventListener('click', async () => { const row = b.closest('[data-alert]'); const r = await A.api('alerts.php', { op: 'dismiss', id: +row.dataset.alert }); if (r.ok) row.remove(); }));
  });
</script>
<?php require __DIR__ . '/../includes/footer.php';
