<?php
require_once __DIR__ . '/boot.php';
header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer');
$key = is_file(dirname(T_DATA) . '/setup.key') ? trim((string)file_get_contents(dirname(T_DATA) . '/setup.key')) : '';
$ok = $key !== '' && hash_equals($key, (string)($_REQUEST['key'] ?? ''));
if (!$ok) { http_response_code(403); exit("O'rnatish kaliti noto'g'ri yoki o'rnatish tugagan."); }
$chk = ['PHP 7.4+' => PHP_VERSION_ID >= 70400, 'SQLite 3.24+' => extension_loaded('pdo_sqlite') && version_compare((string)(new PDO('sqlite::memory:'))->query('SELECT sqlite_version()')->fetchColumn(), '3.24', '>='), 'cURL' => extension_loaded('curl'), 'mbstring' => extension_loaded('mbstring'), 'fileinfo' => extension_loaded('fileinfo')];
@mkdir(T_DATA, 0700, true); $chk['Papkaga yozish'] = is_writable(T_DATA);
$err = ''; $done = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !in_array(false, $chk, true)) {
    $tok = trim((string)($_POST['token'] ?? '')); $adm = trim((string)($_POST['admin'] ?? ''));
    if (!preg_match('/^\d{6,}:[\w-]{30,}$/', $tok)) $err = "Token ko'rinishi noto'g'ri.";
    elseif (!ctype_digit($adm)) $err = 'Telegram ID faqat raqam.';
    else {
        $base = 'https://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
        $old = cfg();
        $c = ['bot_token' => $tok, 'admin_id' => (int)$adm, 'base_url' => $base, 'hook_secret' => $old['hook_secret'] ?? rnd(24), 'cron_key' => $old['cron_key'] ?? rnd(16), 'support' => ltrim(trim((string)($_POST['support'] ?? 'zafarx')), '@'), 'bot_username' => ''];
        $save = function (array $c) { file_put_contents(T_DATA . '/config.php', "<?php\nreturn " . var_export($c, true) . ";\n", LOCK_EX); @chmod(T_DATA . '/config.php', 0600); if (function_exists('opcache_invalidate')) @opcache_invalidate(T_DATA . '/config.php', true); cfg(null); };
        $save($c); $me = tg('getMe');
        if (!$me['ok']) { $err = 'Telegram tokenni qabul qilmadi: ' . ($me['description'] ?? ''); @unlink(T_DATA . '/config.php'); }
        else {
            $c['bot_username'] = $me['result']['username']; $save($c); db();
            $h = tg('setWebhook', ['url' => "$base/webhook.php", 'secret_token' => $c['hook_secret'], 'max_connections' => 10, 'drop_pending_updates' => 'true',
                'allowed_updates' => ['message', 'callback_query', 'business_connection', 'business_message', 'my_chat_member', 'chat_join_request']]);
            tg('setMyCommands', ['commands' => [['command' => 'start', 'description' => 'Bosh menyu'], ['command' => 'til', 'description' => "Til / Язык"], ['command' => 'stop', 'description' => 'Chatni tugatish']]]);
            tg('setMyDescription', ['description' => "Kartangizga pul tushishi bilan buyurtma avtomatik tasdiqlanadi.\n\n✅ 7 kun bepul\n✅ Telegram kodi va parol so'ralmaydi\n✅ Pul to'g'ridan-to'g'ri o'z kartangizga"]);
            if (!$h['ok']) $err = 'Webhook: ' . ($h['description'] ?? '');
            else { $done = $c + ['biz' => !empty($me['result']['can_connect_to_business'])]; @unlink(dirname(T_DATA) . '/setup.key'); }
        }
    }
}
?><!DOCTYPE html><html lang="uz"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Tushdi: o'rnatish</title>
<style>body{font:16px/1.6 system-ui,sans-serif;max-width:560px;margin:30px auto;padding:0 18px;color:#16241c;background:#eef2ee}input{font:inherit;width:100%;padding:12px;border:1px solid #b9c8be;border-radius:10px;box-sizing:border-box}label{display:block;margin:14px 0}button{font:inherit;font-weight:700;padding:13px 22px;border:0;border-radius:10px;background:#0b7a4b;color:#fff}code{background:#fff;padding:3px 6px;overflow-wrap:anywhere;display:inline-block}.e{color:#b3261e;font-weight:600}</style>
<h1>Tushdi: o'rnatish</h1>
<?php if ($done): ?><p>✅ <b>@<?= h($done['bot_username']) ?></b> ishga tushdi.</p>
<?php if (!$done['biz']): ?><p class="e">⚠️ Business Mode yoqilmagan. @BotFather → /mybots → bot → Bot Settings → Business Mode → yoqing. Busiz HUMO xabarlari kelmaydi.</p><?php endif ?>
<p>Cron (har daqiqada):</p><p><code id="cron"><?= h($done['base_url'] . '/cron.php?key=' . $done['cron_key']) ?></code></p><p><a href="https://t.me/<?= h($done['bot_username']) ?>">Botni ochish</a></p>
<?php else: ?><ul><?php foreach ($chk as $n => $v): ?><li><?= $v ? '✅' : '❌' ?> <?= h($n) ?></li><?php endforeach ?></ul><p class="e"><?= h($err) ?></p>
<form method="post" autocomplete="off"><input type="hidden" name="key" value="<?= h($key) ?>"><label>Bot tokeni (@BotFather)<input type="password" name="token" required autocomplete="off"></label><label>Sizning Telegram ID<input name="admin" inputmode="numeric" required value="<?= h($_POST['admin'] ?? '') ?>"></label><label>Yordam uchun username<input name="support" value="<?= h($_POST['support'] ?? 'zafarx') ?>"></label><button>Ishga tushirish</button></form><?php endif ?></html>
