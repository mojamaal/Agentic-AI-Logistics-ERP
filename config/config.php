<?php
/**
 * Global application configuration (Caliship AI — agentic freight forwarding ERP).
 * Not web-accessible directly (blocked by .htaccess in this folder).
 *
 * This project uses its OWN database, `caliship-ai`. It never reads or writes the `caliship` database.
 * Secrets (AI keys, memory gateway key) live in the git-ignored .env file in the project root.
 */

/** Read a value from the project's .env file, falling back to the process environment. */
function env_value(string $key, string $default = ''): string
{
    static $vars = null;
    if ($vars === null) {
        $vars = [];
        $file = __DIR__ . '/../.env';
        foreach (is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
            [$k, $v] = explode('=', $line, 2);
            $vars[trim($k)] = trim(trim($v), "\"'");
        }
    }
    if (isset($vars[$key]) && $vars[$key] !== '') return $vars[$key];
    $e = getenv($key);
    return $e !== false && $e !== '' ? $e : $default;
}

// ---- Database ---------------------------------------------------------
define('DB_HOST', env_value('DB_HOST', '127.0.0.1'));
define('DB_NAME', 'caliship-ai');
define('DB_USER', env_value('DB_USER', 'root'));
define('DB_PASS', env_value('DB_PASS', ''));
define('DB_CHARSET', 'utf8mb4');

// ---- App ----------------------------------------------------------------
define('APP_NAME', 'Caliship AI');
define('APP_TAGLINE', 'Agentic Freight ERP');
define('APP_URL', env_value('APP_URL', 'http://localhost/caliship%20-%20ai'));
define('APP_ENV', env_value('APP_ENV', 'development')); // 'development' | 'production'

// ---- Session / security --------------------------------------------------
define('SESSION_NAME', 'caliship_ai_sid');
define('SESSION_LIFETIME', 60 * 60 * 8); // 8 hours
define('LOGIN_MAX_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_MINUTES', 15);

// ---- Uploads --------------------------------------------------------------
define('UPLOAD_DIR', __DIR__ . '/../uploads/');
define('MAX_UPLOAD_BYTES', 8 * 1024 * 1024); // 8MB

// ---- AI copilot (Google Gemini) -------------------------------------------
define('GEMINI_MODEL', env_value('GEMINI_MODEL', 'gemini-3.1-flash-lite'));
define('GEMINI_BASE_URL', rtrim(env_value('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com'), '/'));
define('MEMORY_URL', rtrim(env_value('TDAI_MEMORY_URL', 'http://127.0.0.1:8421'), '/'));

// ---- Error reporting --------------------------------------------------
if (APP_ENV === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
}
ini_set('log_errors', '1');
date_default_timezone_set('Asia/Colombo');
