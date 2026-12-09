<?php
/** Chat with the copilot. Streams server-sent events: conv, step, text, action, done, error. */
require __DIR__ . '/_init.php';
set_time_limit(180);

$message = trim((string) ($in['message'] ?? ''));
need($message !== '' && mb_strlen($message) <= 4000, 'Type a message (up to 4,000 characters).');
$convId = (int) ($in['conversation_id'] ?? 0);
$conv = $convId ? ai_conversation($convId) : null;

// Optional attachment: a spreadsheet becomes text, a PDF or image goes to Gemini as it is.
$extra = []; $fileName = null;
if (!empty($_FILES['file']['name'])) {
    $f = $_FILES['file'];
    need($f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name']) && $f['size'] <= 8 * 1024 * 1024, 'The file must be smaller than 8 MB.');
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)); $fileName = mb_substr(basename($f['name']), 0, 120);
    $mime = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'];
    if (in_array($ext, ['csv', 'xlsx'], true)) {
        $rows = array_slice(read_sheet($f['tmp_name'], $ext), 0, 300);
        $extra[] = ['text' => "Attached spreadsheet \"$fileName\" (data only, one row per line):\n" . mb_strcut(implode("\n", array_map(fn($r) => implode(' | ', $r), $rows)), 0, 60000)];
    } elseif (isset($mime[$ext])) {
        need((new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) === $mime[$ext], 'That file is not a valid ' . strtoupper($ext) . '.');
        $extra[] = ['inlineData' => ['mimeType' => $mime[$ext], 'data' => base64_encode((string) file_get_contents($f['tmp_name']))]];
    } else need(false, 'Attach a CSV, Excel, PDF or image file.');
}

if (!$conv) { $convId = q_insert('ai_conversations', ['user_id' => me_id(), 'title' => mb_substr(preg_replace('/\s+/', ' ', $message), 0, 80)]); $conv = ai_conversation($convId); }
$history = ai_history($convId);
q_insert('ai_messages', ['conversation_id' => $convId, 'role' => 'user', 'content' => $message . ($fileName ? "\n\n📎 $fileName" : '')]);

header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-transform');
header('X-Accel-Buffering: no');
@ini_set('zlib.output_compression', '0');
while (ob_get_level()) ob_end_flush();
$emit = function (string $type, mixed $data) { echo "event: $type\ndata: " . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n\n"; flush(); };
$emit('conv', ['id' => $convId, 'title' => $conv['title']]);

try {
    if (ai_ready()) {
        $sys = ai_system_prompt(ai_page_context((string) ($in['page'] ?? '')), memory_recall($message));
        $history[] = ['role' => 'user', 'parts' => [['text' => $message], ...$extra]];
        $r = ai_run($history, $sys, ai_allowed_tools(), $emit, $convId);
    } else $r = ai_basic($message, $emit, $convId);
    $id = q_insert('ai_messages', ['conversation_id' => $convId, 'role' => 'assistant', 'content' => $r['text'], 'meta' => json_encode(['actions' => $r['actions'], 'steps' => $r['steps']])]);
    q_run('UPDATE ai_conversations SET updated_at = NOW() WHERE id = ?', [$convId]);
    $emit('done', ['message_id' => $id]);
    if (ai_ready()) memory_capture($message, $r['text']);
} catch (Throwable $e) {
    if (!$e instanceof RuntimeException || $e instanceof PDOException) error_log('AI chat: ' . $e->getMessage());
    $msg = $e instanceof RuntimeException && !$e instanceof PDOException ? $e->getMessage() : 'Something went wrong. Please try again.';
    q_insert('ai_messages', ['conversation_id' => $convId, 'role' => 'assistant', 'content' => '⚠️ ' . $msg]);
    $emit('error', ['message' => $msg]);
}
