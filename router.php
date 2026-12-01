<?php
/*
 * Only for local testing with:  php -S localhost:8000 router.php
 * It gives the same clean addresses (/buy, /shop) that .htaccess gives on Apache.
 * Live servers (XAMPP, a PHP host) do not use this file.
 */
$path = trim((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');

if ($path === '') {
    require __DIR__ . '/index.php';
    return true;
}
if (preg_match('/^[A-Za-z0-9_-]+$/', $path) && is_file(__DIR__ . '/' . $path . '.php')) {
    require __DIR__ . '/' . $path . '.php';
    return true;
}
return false; // let PHP serve other files (CSS, JS, images, admin/) as they are
