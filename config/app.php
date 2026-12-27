<?php
/**
 * RePlate Application Configuration & Bootstrap
 */

if (!defined('REPLATE_ROOT')) {
    define('REPLATE_ROOT', dirname(__DIR__));
}

// Load optional .env file if present (for local or cloud environment overrides)
$envFile = REPLATE_ROOT . DIRECTORY_SEPARATOR . '.env';
if (is_file($envFile)) {
    $lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines !== false) {
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $parts = explode('=', $trimmed, 2);
            if (count($parts) === 2) {
                $key = trim($parts[0]);
                $val = trim($parts[1], " \t\n\r\0\x0B\"'");
                if (getenv($key) === false) {
                    putenv("$key=$val");
                    $_ENV[$key] = $val;
                }
            }
        }
    }
}

$timezone = getenv('APP_TIMEZONE') ?: 'Asia/Kolkata';
date_default_timezone_set($timezone);

define('APP_NAME', 'RePlate');
define('APP_TAGLINE', 'Food Waste & Surplus Redistribution Network');
define('APP_VERSION', '1.0.0');

// Upload constraints
define('MAX_FOOD_IMAGE_BYTES', 3 * 1024 * 1024); // 3 MB
define('MAX_DOC_FILE_BYTES', 5 * 1024 * 1024);   // 5 MB
define('UPLOAD_FOOD_DIR', REPLATE_ROOT . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'food');
define('UPLOAD_DOCS_DIR', REPLATE_ROOT . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'docs');

// Start session safely for web requests
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Compute base URL path reliably whether hosted at root or subdirectory.
 */
function app_base_url(): string
{
    $configured = getenv('APP_BASE_URL');
    if ($configured !== false && $configured !== '') {
        return rtrim($configured, '/');
    }

    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    $appRoot = realpath(REPLATE_ROOT);

    if ($docRoot && $appRoot) {
        $docRootNorm = str_replace('\\', '/', $docRoot);
        $appRootNorm = str_replace('\\', '/', $appRoot);
        $matches = PHP_OS_FAMILY === 'Windows'
            ? (stripos($appRootNorm, $docRootNorm) === 0)
            : str_starts_with($appRootNorm, $docRootNorm);
        if ($matches) {
            $rel = substr($appRootNorm, strlen($docRootNorm));
            $rel = '/' . ltrim($rel, '/');
            return $rel === '/' ? '' : rtrim($rel, '/');
        }
    }

    return '';
}

function url(string $path = ''): string
{
    $base = app_base_url();
    if ($path === '' || $path === '/') {
        return $base === '' ? '/' : $base . '/';
    }
    return $base . '/' . ltrim($path, '/');
}
