<?php
/**
 * PHP built-in server router (php -S). Production uses Apache/Nginx deny rules instead.
 */
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$file = __DIR__ . $uri;

$denied = [
    '/.env',
    '/database.db',
    '/上传日志.txt',
    '/composer.json',
    '/composer.lock',
    '/router-dev.php',
    '/start-dev.bat',
];

foreach ($denied as $path) {
    if (strcasecmp($uri, $path) === 0 || str_starts_with(strtolower($uri), strtolower($path) . '-')) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo '403 Forbidden';
        return true;
    }
}

if (preg_match('#^/\.git(/|$)#i', $uri) || preg_match('#^/vendor(/|$)#i', $uri)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo '403 Forbidden';
    return true;
}

// Block PHP execution under /i/
if (preg_match('#^/i/.*\.(php|phtml|phar)$#i', $uri)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo '403 Forbidden';
    return true;
}

if ($uri !== '/' && is_file($file)) {
    return false; // serve static file
}

if ($uri !== '/' && is_dir($file) && is_file($file . '/index.php')) {
    require $file . '/index.php';
    return true;
}

// Front controller style: existing PHP scripts
if (preg_match('#\.php$#i', $uri) && is_file($file)) {
    require $file;
    return true;
}

return false;
