<?php
// Maxfiy kod va baza veb-papkadan tashqarida: ~/tushdi
$root = getenv('TUSHDI_ROOT') ?: dirname(__DIR__, 3) . '/tushdi';
require_once $root . '/app/tick.php';
ini_set('display_errors', '0');
set_exception_handler(function (Throwable $e) { logErr($e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine()); http_response_code(500); echo 'Xatolik. Birozdan keyin urining.'; });
