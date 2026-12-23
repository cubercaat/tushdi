<?php
// Maxfiy kod va baza veb-papkadan tashqarida: ~/tushdi
$root = getenv('TUSHDI_ROOT') ?: dirname(__DIR__, 3) . '/tushdi';
require_once $root . '/app/tick.php';
ini_set('display_errors', '0');
/** To'lov sahifalari tili: tanlangan, saqlangan yoki to'lovchining bot tili. */
function payLang(int $payer = 0): string {
    $ok = ['uz', 'ru', 'en']; $g = (string)($_GET['lang'] ?? ''); $c = (string)($_COOKIE['tl'] ?? '');
    if (in_array($g, $ok, true)) { if (!isset($_GET['a'])) setcookie('tl', $g, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax', 'secure' => true]); return $g; }
    return in_array($c, $ok, true) ? $c : langOf($payer);
}
function langLinks(string $l): string {
    $o = ''; foreach (['uz' => "O‘z", 'ru' => 'Рус', 'en' => 'Eng'] as $k => $t) $o .= '<a href="?' . h(http_build_query(array_filter(['p' => $_GET['p'] ?? null, 'l' => $_GET['l'] ?? null, 'd' => $_GET['d'] ?? null, 'lang' => $k], 'is_string'))) . '" lang="' . $k . '"' . ($k === $l ? ' aria-current="true"' : '') . ">$t</a>"; return '<span class="lang">' . $o . '</span>';
}
set_exception_handler(function (Throwable $e) { logErr($e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine()); http_response_code(500); echo 'Xatolik. Birozdan keyin urining.'; });
