<?php
/** Chat history, preferences and memory. */
require __DIR__ . '/_init.php';
$id = (int) ($in['id'] ?? 0);
switch ($in['op'] ?? '') {
    case 'list':
        $q = trim((string) ($in['q'] ?? '')); $p = [me_id()]; $w = '';
        if ($q !== '') { $w = ' AND (c.title LIKE ? OR EXISTS (SELECT 1 FROM ai_messages m WHERE m.conversation_id = c.id AND m.content LIKE ?))'; array_push($p, "%$q%", "%$q%"); }
        out(['conversations' => array_map(fn($c) => ['id' => (int) $c['id'], 'title' => $c['title'], 'pinned' => (bool) $c['pinned'], 'updated_at' => $c['updated_at']], q_all("SELECT c.* FROM ai_conversations c WHERE c.user_id = ? $w ORDER BY c.pinned DESC, c.updated_at DESC LIMIT 150", $p))]);
    case 'get':
        $c = ai_conversation($id);
        out(['id' => $id, 'title' => $c['title'], 'pinned' => (bool) $c['pinned'], 'messages' => array_map(function ($m) {
            $meta = json_decode((string) $m['meta'], true) ?: [];
            return ['role' => $m['role'], 'content' => $m['content'], 'at' => $m['created_at'], 'steps' => $meta['steps'] ?? [], 'actions' => array_map(fn($a) => ai_action_card((int) $a), $meta['actions'] ?? [])];
        }, q_all('SELECT * FROM ai_messages WHERE conversation_id = ? ORDER BY id', [$id]))]);
    case 'rename':
        ai_conversation($id); $t = trim((string) ($in['title'] ?? '')); need($t !== '', 'Enter a name.');
        q_run('UPDATE ai_conversations SET title = ? WHERE id = ?', [mb_substr($t, 0, 160), $id]); out(['ok' => true]);
    case 'pin': ai_conversation($id); q_run('UPDATE ai_conversations SET pinned = ? WHERE id = ?', [empty($in['pinned']) ? 0 : 1, $id]); out(['ok' => true]);
    case 'delete': ai_conversation($id); q_run('DELETE FROM ai_conversations WHERE id = ?', [$id]); out(['ok' => true]);
    case 'forget': $ok = memory_forget(); out(['ok' => true, 'message' => $ok ? 'Memory cleared.' : 'Local memory cleared. The memory gateway is off. Start it and try again to clear that too.']);
    case 'pref': ai_set_pref((string) ($in['key'] ?? ''), (string) ($in['value'] ?? '')); out(['ok' => true] + ai_prefs());
}
out(['error' => 'Unknown request.'], 400);
