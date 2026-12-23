<?php
require_once __DIR__ . '/boot.php';
header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer'); header('X-Content-Type-Options: nosniff');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $j = function (array $d, int $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); echo uz((string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); exit; };
    $f = miniAuth((string)($_SERVER['HTTP_X_INIT'] ?? '')); if (!$f) $j(['error' => 'Ilovani yopib, botdan qayta oching', 'auth' => 1], 401);
    if (!empty($_GET['up'])) { if (!allow('app' . (int)$f['id'], 300, 60)) $j(['error' => '429'], 429); $u = touch_user($f); try { $j(miniUpload($u, $_FILES['file'] ?? null)); } catch (MiniErr $e) { $j(['error' => L(langOf((int)$u['id']), $e->getMessage())], 422); } }
    $d = json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true); if (!is_array($d)) $j(['error' => "So'rov xato"], 400);
    if (!allow('app' . (int)$f['id'], 300, 60)) $j(['error' => "Juda tez. Bir necha soniya kuting"], 429);
    $u = touch_user($f); $a = (string)($d['a'] ?? '');
    if ($a === 'file') { $x = miniFile($u, (int)($d['id'] ?? 0)); if (!$x) $j(['error' => 'Fayl topilmadi'], 404); header('Content-Type: ' . $x[0]); echo $x[1]; exit; }
    try { $j(miniApi($u, $a, $d)); } catch (MiniErr $e) { $j(['error' => L(langOf((int)$u['id']), $e->getMessage())], 422); }
}
$ui = fn(string $f): string => "ui/$f?v=" . (@filemtime(__DIR__ . "/ui/$f") ?: 0); // fayl o'zgarsa, brauzer yangisini oladi
?><!DOCTYPE html>
<html lang="uz"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex"><meta name="theme-color" content="#050909"><title>Tushdi</title>
<link rel="icon" href="ui/img/coin1.webp"><link rel="preload" href="ui/font/manrope-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= $ui('tokens.css') ?>"><link rel="stylesheet" href="<?= $ui('app.css') ?>">
<script src="https://telegram.org/js/telegram-web-app.js"></script></head>
<body class="nonav"><main id="app"><div class="sk h"></div><div class="sk"></div><div class="sk"></div></main><nav id="nav" aria-label="Bo‘limlar"></nav><dialog id="dlg" aria-labelledby="dt"></dialog><div id="toast" role="status"></div>
<script>const BOT=<?= json_encode((string)cfg('bot_username')) ?>,LV=<?= json_encode(['ru' => (int)@filemtime(__DIR__ . '/ui/ru.js'), 'en' => (int)@filemtime(__DIR__ . '/ui/en.js')]) ?></script>
<?php foreach (['tg', 'api', 'kit', 'lang', 'router', 'home', 'pays', 'cards', 'sell', 'claims', 'more', 'admin', 'main'] as $f): ?><script src="<?= $ui("$f.js") ?>"></script>
<?php endforeach ?></body></html>
