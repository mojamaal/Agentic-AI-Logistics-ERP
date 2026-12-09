<?php
/** Approve, reject or undo an AI action. */
require __DIR__ . '/_init.php';
$id = (int) ($in['id'] ?? 0);
switch ($in['op'] ?? '') {
    case 'approve': $r = ai_execute($id); out(['result' => $r, 'card' => ai_action_card($id)]);
    case 'reject': ai_reject($id); out(['card' => ai_action_card($id)]);
    case 'undo': $m = ai_undo($id); out(['message' => $m, 'card' => ai_action_card($id)]);
}
out(['error' => 'Unknown request.'], 400);
