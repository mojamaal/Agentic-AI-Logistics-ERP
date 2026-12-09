<?php
/** Run the background monitors and return the open alerts; dismiss one. */
require __DIR__ . '/_init.php';
if (!can('ai.use')) out(['alerts' => []]);
if (($in['op'] ?? '') === 'dismiss') {
    q_run("UPDATE ai_alerts SET status = 'dismissed' WHERE id = ?", [(int) ($in['id'] ?? 0)]);
    log_activity('ai_alert_dismiss', 'Dismissed AI alert', 'ai_alert', (int) ($in['id'] ?? 0));
    out(['ok' => true]);
}
out(['alerts' => ai_alerts(30)]);
