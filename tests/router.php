<?php
// Dev/CI server router: behaves like the live .htaccess (clean URLs run the .php file; /f/<name> is the Fellowship link).
$root = dirname(__DIR__);
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH); $qs = $_SERVER['QUERY_STRING'] ?? '';
$f = $root . $p;
if (preg_match('#^/(lib|inc|data|tests|\.git|\.github)(/|$)#', $p)) { http_response_code(403); exit; }
if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true) && preg_match('#^(.*)\.php$#', $p, $m) && is_file($f)) {
    $to = preg_match('#/index$#', $m[1]) ? preg_replace('#index$#', '', $m[1]) : $m[1];
    header('Location: ' . ($to === '' ? '/' : $to) . ($qs !== '' ? '?' . $qs : ''), true, 301); exit;
}
if (preg_match('#^/(?:f|fellowship)/([A-Za-z0-9-]+)/?$#', $p, $fm)) { $_GET['p'] = $fm[1]; $f = $root . '/fellowship.php'; $p = '/fellowship.php'; }
if (preg_match('#^/training/apply-scholarship/?$#', $p)) { $f = $root . '/scholarship-apply.php'; $p = '/scholarship-apply.php'; }
if ($p !== '/' && is_file($f) && !preg_match('/\.php$/', $p)) return false;
if (!is_file($f) && !is_dir($f) && is_file($f . '.php')) $f .= '.php';
if (is_dir($f)) $f = rtrim($f, '/') . '/index.php';
if (is_file($f)) { $_SERVER['SCRIPT_NAME'] = substr($f, strlen($root)); chdir(dirname($f)); require $f; return true; }
http_response_code(404); require $root . '/404.php';
