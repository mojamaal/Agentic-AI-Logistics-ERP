<?php
/** Shared start for every AI endpoint: login, permission, CSRF, JSON errors. */
require_once __DIR__ . '/../../includes/ai/core.php';
require_permission(['ai.use', 'portal.access']);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit; }
$in = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') ? (json_decode((string) file_get_contents('php://input'), true) ?: []) : $_POST;
verify_csrf_value($_SERVER['HTTP_X_CSRF'] ?? ($in['csrf'] ?? ''));
session_write_close();   // long AI calls must not block the user's other pages
ini_set('display_errors', '0');

function out(array $d, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
set_exception_handler(function (Throwable $e) {
    if ($e instanceof RuntimeException && !$e instanceof PDOException) out(['error' => $e->getMessage()], 400);
    error_log('AI api: ' . $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine());
    out(['error' => 'Something went wrong. Please try again.'], 500);
});
