<?php
/**
 * Long-term memory through TencentDB Agent Memory (https://github.com/TencentCloud/TencentDB-Agent-Memory).
 * Uses the gateway's v2 REST API with one session per user. The older /recall endpoint is NOT used:
 * it ignores the session key, so one user could see another user's memories.
 * When the gateway is off, a small built-in memory (ai_memory table) takes over.
 */

function memory_session(): string
{
    // Tied to the account itself, so rebuilding the database never gives one person another person's memories.
    $u = q_row('SELECT id, username, created_at FROM users WHERE id = ?', [me_id()]);
    return 'caliship-ai-user-' . $u['id'] . '-' . substr(md5($u['username'] . $u['created_at']), 0, 10);
}

function memory_down_flag(): string { return sys_get_temp_dir() . '/caliship_ai_memory_down'; }

function memory_call(string $path, array $body, int $timeout = 4): ?array
{
    $flag = memory_down_flag();
    if (is_file($flag) && time() - filemtime($flag) < 45) return null;   // do not slow every chat while the gateway is off
    $ch = curl_init(MEMORY_URL . $path);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT_MS => 700, CURLOPT_NOPROXY => '*',
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-tdai-service-id: caliship-ai', 'Authorization: Bearer ' . env_value('TDAI_GATEWAY_API_KEY', 'caliship-local')]]);
    $raw = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($raw === false || $code >= 400) { @touch($flag); return null; }
    @unlink($flag);
    $d = json_decode((string) $raw, true);
    return is_array($d) && ($d['code'] ?? 1) === 0 ? ($d['data'] ?? []) : null;
}

/** 'ok' when the gateway answers, otherwise 'off'. */
function memory_status(): string
{
    $ch = curl_init(MEMORY_URL . '/health');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 2, CURLOPT_CONNECTTIMEOUT_MS => 600, CURLOPT_NOPROXY => '*']);
    $d = json_decode((string) curl_exec($ch), true);
    if (($d['status'] ?? '') !== 'ok') return 'off';
    @unlink(memory_down_flag());
    return 'ok';
}

/** What to remember for this question: the gateway's matches plus facts the user asked us to keep. */
function memory_recall(string $query): string
{
    $out = [];
    $facts = array_column(q_all("SELECT content FROM ai_memory WHERE user_id = ? AND kind = 'fact' ORDER BY id DESC LIMIT 15", [me_id()]), 'content');
    foreach (array_reverse($facts) as $f) $out[] = "- (asked to remember) $f";
    $hits = memory_call('/v2/conversation/search', ['query' => mb_substr($query, 0, 600), 'session_id' => memory_session(), 'limit' => 5]);
    if ($hits !== null) {
        foreach ($hits['messages'] ?? [] as $m) $out[] = '- (' . (($m['role'] ?? '') === 'user' ? 'user said' : 'you said') . ', ' . substr((string) ($m['timestamp'] ?? ''), 0, 10) . ') ' . mb_substr((string) ($m['content'] ?? ''), 0, 300);
    } else {
        $words = array_slice(array_values(array_filter(array_unique(preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($query)) ?: []), fn($w) => mb_strlen($w) >= 4)), 0, 6);
        if ($words) foreach (q_all("SELECT content FROM ai_memory WHERE user_id = ? AND kind = 'turn' AND (" . implode(' OR ', array_fill(0, count($words), 'content LIKE ?')) . ') ORDER BY id DESC LIMIT 4', [me_id(), ...array_map(fn($w) => "%$w%", $words)]) as $r) $out[] = '- ' . $r['content'];
    }
    return implode("\n", $out);
}

/** Store a finished turn in the gateway, and a short copy locally as a fallback. */
function memory_capture(string $user, string $assistant): void
{
    if (trim($user) === '' || trim($assistant) === '') return;
    q_insert('ai_memory', ['user_id' => me_id(), 'kind' => 'turn', 'content' => mb_substr(date('j M Y') . ' asked: ' . mb_substr(preg_replace('/\s+/', ' ', $user), 0, 250) . ' | answered: ' . preg_replace('/\s+/', ' ', $assistant), 0, 690)]);
    q_run("DELETE FROM ai_memory WHERE user_id = ? AND kind = 'turn' AND id < (SELECT id FROM (SELECT id FROM ai_memory WHERE user_id = ? AND kind = 'turn' ORDER BY id DESC LIMIT 1 OFFSET 300) x)", [me_id(), me_id()]);
    memory_call('/v2/conversation/add', ['session_id' => memory_session(), 'messages' => [['role' => 'user', 'content' => mb_strcut($user, 0, 6000)], ['role' => 'assistant', 'content' => mb_strcut($assistant, 0, 6000)]]], 5);
}

/** Forget everything about the current user, in both stores. False when the gateway could not be reached. */
function memory_forget(): bool
{
    q_run('DELETE FROM ai_memory WHERE user_id = ?', [me_id()]);
    @unlink(memory_down_flag());
    $ok = memory_call('/v2/conversation/delete', ['session_id' => memory_session()]) !== null;
    log_activity('ai_forget', 'Cleared AI memory' . ($ok ? '' : ' (gateway offline: built-in memory only)'));
    return $ok;
}
