<?php
// Minimal .env loader (no dependencies)
function loadEnv(string $path): void {
    static $loaded = false;
    if ($loaded) return;
    $loaded = true;

    if (!is_readable($path)) {
        error_log('.env file not found or not readable: ' . $path);
        return;
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        // strip surrounding quotes
        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && substr($value, -1) === $value[0]) {
            $value = substr($value, 1, -1);
        }
        $_ENV[$key] = $value;
        putenv("$key=$value");
    }
}

if (!function_exists('env')) {
    function env(string $key, $default = null) {
        $v = $_ENV[$key] ?? getenv($key);
        return ($v === false || $v === null) ? $default : $v;
    }
}

loadEnv(__DIR__ . '/.env');