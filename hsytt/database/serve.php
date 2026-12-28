<?php
// PHP本地开发服务器路由：只开放酒店入口与酒店静态资源。
// php -S 127.0.0.1:8080 -t hsytt hsytt/database/serve.php
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($path === '/' || $path === '/hotel.php') {
    require dirname(__DIR__) . '/hotel.php';
    return true;
}
if (preg_match('#^/static/hotel/[a-zA-Z0-9_/.-]+\.(css|js|png|jpg|jpeg|webp|gif|svg|woff2?)$#', $path)
    && strpos($path, '..') === false) {
    return false;
}
if (preg_match('#^/uploads/[a-zA-Z0-9_.-]+\.(png|jpg|jpeg|webp)$#', $path)
    && strpos($path, '..') === false) {
    return false;
}
http_response_code(404);
echo 'Not found';
