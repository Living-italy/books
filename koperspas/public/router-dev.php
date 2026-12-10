<?php
// Alleen voor lokaal testen met: php -S 127.0.0.1:8080 -t public public/router-dev.php
// Niet nodig op de server (daar doet .htaccess dit).
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$bestand = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (is_file($bestand) && !str_ends_with($bestand, '.php')) { return false; }
require __DIR__ . '/index.php';
