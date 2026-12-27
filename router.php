<?php
/**
 * Router for PHP built-in development server (`php -S localhost:8000 router.php`)
 */

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
$fullPath = __DIR__ . $uri;

if ($uri !== '/' && is_file($fullPath)) {
    return false; // Serve static files directly
}

if ($uri === '/' || $uri === '') {
    require __DIR__ . '/index.php';
    return true;
}

if (is_file($fullPath . '.php')) {
    require $fullPath . '.php';
    return true;
}

http_response_code(404);
echo '404 Not Found';
