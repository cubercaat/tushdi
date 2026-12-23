<?php
require_once __DIR__ . '/boot.php';
$ip = $_SERVER['REMOTE_ADDR'] ?? ''; $ru = ($_GET['lang'] ?? $_COOKIE['tl'] ?? '') === 'ru'; $l = $ru ? 'ru' : 'uz';
if (isset($_GET['lang'])) setcookie('tl', $l, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax', 'secure' => true]);
header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer'); header('X-Content-Type-Options: nosniff');
$T = fn(string $u, string $r) => $ru ? $r : $u;
$i = isset($_GET['p']) ? invByToken((string)$_GET['p']) : null;
$post = $_SERVER['REQUEST_METHOD'] === 'POST'; $a = (string)($_GET['a'] ?? '');

function utr(string $l, string $k, string ...$a): string { return uz(tr($l, $k, ...$a)); }
function claimOf(array $i): ?array { return row('SELECT * FROM claims WHERE invoice_id=? ORDER BY id DESC LIMIT 1', [$i['id']]); }
if ($a !== '') {
    header('Content-Type: application/json; charset=utf-8');
    $j = function (array $d, int $c = 200) { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };
    if (!$i) $j(['error' => utr($l, 'gone')], 404);
    if ($a === 'status') { $c = claimOf($i);
        $msgs = $c ? rows('SELECT id,side,text,file,created FROM chat WHERE claim_id IN (SELECT id FROM claims WHERE invoice_id=?) ORDER BY id LIMIT 200', [$i['id']]) : [];
        $j(['status' => $i['status'] === 'pending' && $i['expires'] + 45 <= now() ? 'expired' : $i['status'], 'left' => max(0, $i['expires'] - now()), 'paid' => som($i['paid_amount']), 'claim' => $c['status'] ?? '', 'found' => (bool)($c['notice_id'] ?? 0), 'online' => (bool)user((int)$i['owner'])['biz_on'],
            'chat' => array_map(fn($m) => ['id' => (int)$m['id'], 's' => $m['side'], 't' => $m['text'], 'f' => $m['file'] !== '', 'h' => date('H:i', (int)$m['created'])], $msgs)]); }
    if (!$post) $j(['error' => 'method'], 405);
    if ($a === 'start') { $t = (string)($_POST['type'] ?? ''); if (!in_array($t, ['humo', 'uzcard'], true)) $j(['error' => '?'], 422);
        if (!allow("st$ip", 12, 600)) $j(['error' => utr($l, 'toomany')], 429);
        $r = startPay((int)$i['id'], $t); is_array($r) ? $j(['ok' => 1]) : $j(['error' => utr($l, in_array($r, ['full', 'gone'], true) ? $r : 'closed')], 409); }
    if ($a === 'retry') { if (!in_array($i['status'], ['expired', 'cancelled'], true)) $j(['error' => utr($l, 'gone')], 409); if (!allow("rt$ip", 8, 600)) $j(['error' => utr($l, 'toomany')], 429); $j(['ok' => 1, 'p' => retryInvoice($i)['token']]); }
    if ($a === 'msg') {
        if (!$i['card_id'] || $i['status'] === 'paid') $j(['error' => utr($l, 'gone')], 409);
        if (!allow("m{$i['id']}", 20, 600) || !allow("mi$ip", 40, 600)) $j(['error' => utr($l, 'toomany')], 429);
        $text = trim((string)($_POST['text'] ?? '')); $file = ''; $up = $_FILES['file'] ?? null;
        if ($up && $up['error'] !== UPLOAD_ERR_NO_FILE) {
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'][$up['error'] === 0 && $up['size'] <= 8 << 20 ? (string)(new finfo(FILEINFO_MIME_TYPE))->file($up['tmp_name']) : ''] ?? null;
            if (!$ext) $j(['error' => $T('Rasm yoki PDF, 8 MB gacha', 'Фото или PDF до 8 МБ')], 422);
            @mkdir(T_DATA . '/files', 0700, true); $file = "chek_{$i['id']}_" . rnd(6) . ".$ext"; if (!move_uploaded_file($up['tmp_name'], T_DATA . '/files/' . $file)) $j(['error' => 'upload'], 500);
        }
        if ($text === '' && $file === '') $j(['error' => $T('Xabar yozing', 'Напишите сообщение')], 422);
        chatAdd(openClaim($i), 'payer', $text, $file); $j(['ok' => 1]);
    }
    $j(['error' => '?'], 404);
}
// Doimiy havola: summa kiritiladi yoki tayyor
$link = null; $err = '';
if (!$i && isset($_GET['l'])) {
    $link = row('SELECT * FROM links WHERE token=? AND active=1', [(string)$_GET['l']]);
    if ($link && $post) {
        $sum = $link['amount'] ?: (int)preg_replace('/\D/', '', (string)($_POST['sum'] ?? ''));
        if ($sum < 1000 || $sum > 50_000_000) $err = $T("Summa 1 000 dan 50 000 000 so‘mgacha", 'Сумма от 1 000 до 50 000 000 сум');
        elseif (closedReason((int)$link['owner'], 'link')) $err = utr($l, 'closed');
        elseif (!allow("ln$ip", 8, 600)) $err = utr($l, 'toomany');
        else { $n = newInvoice((int)$link['owner'], 'link', $sum, ['title' => $link['title'] . (($nt = trim((string)($_POST['note'] ?? ''))) !== '' ? ' · ' . mb_substr($nt, 0, 50) : ''), 'ip' => $ip, 'meta' => ['link' => (int)$link['id']]]); header('Location: ?p=' . $n['token'], true, 303); exit; }
    }
}
$card = $i && $i['card_id'] ? row('SELECT * FROM cards WHERE id=?', [$i['card_id']]) : null;
$types = $i && $i['status'] === 'new' ? cardTypes((int)$i['owner']) : [];
$closed = $i && $i['status'] === 'new' && closedReason((int)$i['owner'], $i['kind']);
$sw = '?' . http_build_query(array_filter(['p' => $_GET['p'] ?? null, 'l' => $_GET['l'] ?? null, 'lang' => $ru ? 'uz' : 'ru'], 'is_string'));
$left = $i ? max(0, $i['expires'] - now()) : 0; $total = $i ? max(1, $i['expires'] - ($i['started'] ?: $i['created'])) : 1;
?><!DOCTYPE html>
<html lang="<?= $l ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title><?= h($i['title'] ?? $link['title'] ?? 'Tushdi') ?: 'Tushdi' ?></title>
<script>if(location.hash.includes('tgWebApp')||(()=>{try{return sessionStorage.tgapp}catch{}})())document.write('<script src="https://telegram.org/js/telegram-web-app.js"><\/script>')</script>
<link rel="stylesheet" href="ui/tokens.css?v=<?= (int)@filemtime(__DIR__ . '/ui/tokens.css') ?>"><meta name="theme-color" content="#050909">
<style>
:root{--card:var(--surf);--g:var(--em);--gd:var(--em);--soft:var(--surf3);--wbg:var(--warn-soft);--r:18px}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:500 16px/1.5 var(--font);min-height:100dvh;display:flex;flex-direction:column;align-items:center;padding:calc(12px + var(--top)) 16px calc(16px + var(--bot))}body::before{content:"";position:fixed;inset:0;z-index:-1;background:radial-gradient(90% 46% at 88% -6%,rgba(0,229,138,.18),transparent 70%),radial-gradient(70% 40% at -12% 70%,rgba(8,122,80,.2),transparent 70%),var(--bg)}html{background:var(--bg)}
header,main,footer{width:100%;max-width:440px}header{display:flex;justify-content:space-between;align-items:center;padding:4px 4px 14px}
.logo{font-weight:800;font-size:19px;letter-spacing:-.02em}.logo{display:flex;align-items:center;gap:8px}.logo img{width:32px;height:32px}
header a{color:var(--mut);text-decoration:none;padding:10px;font-size:14px}main{background:var(--glass);border-radius:var(--r4);padding:22px 20px;border:1px solid var(--line2);box-shadow:var(--lift)}
h1{font-size:16px;font-weight:600;margin:0 0 4px;color:var(--mut);overflow-wrap:anywhere}.sum{font-size:42px;font-weight:800;letter-spacing:-.03em;line-height:1.1;font-variant-numeric:tabular-nums;margin:0}.sum small{font-size:18px;font-weight:600;letter-spacing:0;color:var(--mut)}
button,.btn{font:inherit;font-weight:650;border:0;border-radius:14px;min-height:54px;padding:0 18px;cursor:pointer;width:100%;background:linear-gradient(180deg,var(--neon),var(--em) 55%);color:var(--on-em);transition:transform .14s;display:flex;align-items:center;justify-content:center;gap:8px;text-decoration:none}
button:active{transform:scale(.985)}button:disabled{opacity:.55}
button.alt{background:var(--soft);color:var(--ink)}:focus-visible{outline:3px solid var(--g);outline-offset:2px}
.pick{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px}.pick button{min-height:104px;font-size:21px;font-weight:800;align-items:flex-end;justify-content:flex-start;padding:16px;border-radius:20px;color:var(--ink);border:1px solid var(--line2);background:radial-gradient(100% 130% at 100% 0,rgba(56,245,165,.44),transparent 62%),linear-gradient(135deg,#0b4a35,#07231b 70%)}.pick [data-type=uzcard]{background:radial-gradient(100% 130% at 100% 0,rgba(0,217,255,.4),transparent 62%),linear-gradient(135deg,#0b3c56,#071c26 70%)}.pick button:only-child{grid-column:1/-1}
.box{border:1px solid var(--line);border-radius:var(--r);padding:14px;margin-top:12px}.box span{display:block;color:var(--mut);font-size:14px}.row{display:flex;justify-content:space-between;align-items:center;gap:10px}
.num{font-size:21px;font-weight:700;font-variant-numeric:tabular-nums;white-space:nowrap}.cp{width:auto;min-height:44px;padding:0 14px;font-size:14px;border-radius:12px;background:var(--em-soft);color:var(--em);flex:none}
.note{background:var(--wbg);color:var(--warn);border-radius:14px;padding:12px 14px;margin:14px 0 0;font-size:15px;font-weight:550}
.bar{height:6px;border-radius:6px;background:var(--line);overflow:hidden;margin-top:18px}.bar b{display:block;height:100%;width:100%;background:var(--g);transform-origin:left;transition:transform 1s linear}
.time{display:flex;justify-content:space-between;color:var(--mut);font-size:15px;margin-top:8px}.time strong{color:var(--ink);font-variant-numeric:tabular-nums}
.big{text-align:center;padding:14px 0 6px}.ic{width:76px;height:76px;border-radius:50%;display:grid;place-items:center;margin:0 auto 14px;background:var(--soft);color:var(--g);font-size:38px;font-weight:800}.ic.w{background:var(--wbg);color:var(--warn)}
.big h2{margin:0 0 6px;font-size:23px;letter-spacing:-.02em;text-wrap:balance}.big p{margin:0 0 16px;color:var(--mut)}.stack{display:grid;gap:10px;margin-top:14px}
input[type=text],textarea{font:inherit;width:100%;border:1px solid var(--line);background:var(--bg);color:var(--ink);border-radius:14px;padding:13px 14px}label{display:block;margin-top:14px;font-size:15px;color:var(--mut)}label input{margin-top:6px}
.chat{display:flex;flex-direction:column;gap:8px;max-height:280px;overflow:auto;margin:14px 0 10px}.m{max-width:84%;padding:9px 13px;border-radius:16px;background:var(--bg);align-self:flex-start;overflow-wrap:anywhere;white-space:pre-wrap}.m.payer{align-self:flex-end;background:var(--soft)}.m.system{align-self:center;color:var(--mut);font-size:14px}.m small{color:var(--mut);margin-left:8px;font-size:12px}
.err{color:var(--bad);margin:12px 0 0;font-weight:600}.err:empty{display:none}footer{color:var(--mut);font-size:13px;text-align:center;padding:16px 10px}[hidden]{display:none!important}@media(prefers-reduced-motion:reduce){*{transition:none!important}}
.sum{white-space:nowrap;font-size:clamp(32px,10.5vw,42px)}.row{flex-wrap:wrap}#pay .cp{flex:1 0 110px}</style></head><body>
<header><span class="logo"><img src="ui/img/coin1.webp" alt="" width="200" height="200">Tushdi</span><a href="<?= h($sw) ?>"><?= $ru ? "O‘zbekcha" : 'Русский' ?></a></header>
<main>
<?php if ($link): ?>
<form method="post"><h1><?= h($link['title']) ?></h1><?php if ($link['descr'] !== ''): ?><p style="margin:0 0 10px"><?= h($link['descr']) ?></p><?php endif ?>
<?php if ($link['amount']): ?><p class="sum"><?= som($link['amount']) ?> <small><?= $T("so‘m", 'сум') ?></small></p><?php else: ?><label><?= $T("Summa, so‘m", 'Сумма, сум') ?><input type="text" name="sum" inputmode="numeric" required autofocus></label><?php endif ?>
<label><?= $T('Ismingiz yoki izoh (ixtiyoriy)', 'Имя или комментарий (необязательно)') ?><input type="text" name="note" maxlength="50"></label>
<p class="err"><?= h($err) ?></p><div class="stack"><button><?= $T("To‘lovga o‘tish", 'Перейти к оплате') ?></button></div></form>
<?php elseif (!$i): ?>
<div class="big"><div class="ic w">?</div><h2><?= isset($_GET['p']) || isset($_GET['l']) ? $T("To‘lov topilmadi", 'Платёж не найден') : "Tushdi" ?></h2><p><?= isset($_GET['p']) || isset($_GET['l']) ? $T("Havola eskirgan bo‘lishi mumkin. Sotuvchidan yangisini so‘rang.", 'Возможно, ссылка устарела. Попросите у продавца новую.') : $T('Kartangizga pul tushishi bilan buyurtmani avtomatik tasdiqlaydi.', 'Автоматически подтверждает заказ, как только деньги поступят на карту.') ?></p></div>
<?php if (!isset($_GET['p']) && !isset($_GET['l']) && cfg('bot_username')): ?><a class="btn" href="https://t.me/<?= h(cfg('bot_username')) ?>"><?= $T('Botni ochish', 'Открыть бота') ?></a><?php endif ?>
<?php else: ?>
<section id="pay" <?= in_array($i['status'], ['new', 'pending'], true) ? '' : 'hidden' ?>>
<h1><?= h($i['title'] ?: $T("To‘lov", 'Оплата')) ?></h1>
<?php if ($i['status'] === 'new'): ?>
<p class="sum"><?= som($i['base']) ?> <small><?= $T("so‘m", 'сум') ?></small></p>
<?php if ($closed): ?><p class="note"><?= utr($l, 'closed') ?></p><?php else: ?><p style="margin:20px 0 0;font-weight:650"><?= utr($l, 'choose') ?></p><div class="pick"><?php foreach ($types as $t): ?><button data-type="<?= $t ?>"><?= utr($l, $t) ?></button><?php endforeach ?></div><?php endif ?>
<?php elseif ($card): ?>
<div class="row"><p class="sum"><?= som($i['amount']) ?> <small><?= $T("so‘m", 'сум') ?></small></p><button class="cp" data-copy="<?= (int)$i['amount'] ?>"><?= $T('Nusxalash', 'Копировать') ?></button></div>
<p class="note"><?= utr($l, 'exact') ?></p>
<div class="box"><span><?= utr($l, $i['type']) . ' ' . $T('karta', 'карта') ?></span><div class="row"><span class="num" style="color:inherit;font-size:clamp(16px,5vw,21px)"><?= cardFmt($card['number']) ?></span><button class="cp" data-copy="<?= h($card['number']) ?>"><?= $T('Nusxalash', 'Копировать') ?></button></div><span><?= h($card['holder']) ?></span></div>
<div class="bar"><b id="bar"></b></div><div class="time"><span id="wait"><?= $T("Pul kutilyapti…", 'Ждём поступления…') ?></span><strong id="clock"></strong></div>
<p style="color:var(--mut);font-size:15px;margin:10px 0 0"><?= $T("Bank ilovangizdan o‘tkazing va shu sahifaga qayting.", 'Переведите в приложении банка и вернитесь сюда.') . ' ' . utr($l, 'wait') ?></p>
<?php endif ?></section>
<section id="done" class="big" hidden><div class="ic">✓</div><h2><?= $T("To‘lov qabul qilindi", 'Оплата принята') ?></h2><p><span id="psum"></span> <?= $T("so‘m", 'сум') ?></p><?php if ($i['back']): ?><a class="btn" rel="noreferrer" href="<?= h($i['back']) ?>"><?= $T("Do‘konga qaytish", 'Вернуться в магазин') ?></a><?php endif ?><button id="tgx" class="alt" style="margin-top:10px" hidden></button></section>
<section id="fail" hidden><div class="big"><div class="ic w">!</div><h2 id="fh"></h2><p id="fp"></p></div><button id="retry" class="alt"><?= $T("Pul o‘tkazmaganman, qaytadan to‘lash", 'Я не переводил, оплатить заново') ?></button></section>
<section id="help" hidden><div class="chat" id="chat" aria-live="polite"></div><form id="cf"><textarea name="text" rows="2" maxlength="1500" placeholder="<?= $T("Qancha va soat nechada o‘tkazdingiz?", 'Сколько и во сколько перевели?') ?>"></textarea>
<label><?= $T('Chek: rasm yoki PDF', 'Чек: фото или PDF') ?><input type="file" name="file" accept="image/jpeg,image/png,image/webp,application/pdf" style="display:block;max-width:100%"></label><div class="stack"><button><?= $T('Adminga yuborish', 'Отправить администратору') ?></button></div></form></section>
<p class="err" id="err" role="alert"></p>
<script>
const W=window.Telegram&&Telegram.WebApp;if(W&&W.initData!==undefined){W.ready();W.expand();const n=history.length>1;if(n){W.BackButton.show();W.BackButton.onClick(()=>history.back())}const b=document.querySelector('#tgx');if(b){b.hidden=false;b.textContent=n?<?= json_encode($T('Orqaga', 'Назад')) ?>:<?= json_encode($T('Yopish', 'Закрыть')) ?>;b.onclick=()=>n?history.back():W.close()}}
const P=<?= json_encode($i['token']) ?>,U=location.pathname,ST=<?= json_encode($i['status']) ?>,TOT=<?= $total ?>,$=q=>document.querySelector(q);
const X=<?= json_encode(['ok' => $T('Nusxalandi', 'Скопировано'), 'eh' => $T("To‘lovingiz qabul qilinmadi", 'Оплата не принята'), 'ep' => $T("Vaqt ichida pul topilmadi. O‘tkazgan bo‘lsangiz, chekni adminga yuboring.", 'Деньги за это время не поступили. Если перевели, отправьте чек администратору.'), 'dh' => $T('Tekshiruv kechikmoqda', 'Проверка задерживается'), 'dp' => $T("Pul o‘tkazgan bo‘lsangiz, qayta o‘tkazmang. Chekni yuboring.", 'Если уже перевели, не переводите повторно. Отправьте чек.'), 'ch' => $T('Admin tekshiryapti', 'Администратор проверяет'), 'cp' => $T('Javob shu yerda chiqadi. Sahifani yopmang.', 'Ответ появится здесь. Не закрывайте страницу.'), 'rh' => $T('Murojaat rad etildi', 'Обращение отклонено'), 'file' => $T('Chek yuborildi', 'Чек отправлен'), 'net' => $T("Internet yo‘q, qayta urinyapman…", 'Нет сети, пробую снова…')], JSON_UNESCAPED_UNICODE) ?>;
let end=Date.now()+<?= $left ?>*1e3,last=-1,stop=false;
const call=async(a,b)=>{const r=await fetch(`${U}?p=${P}&a=${a}<?= $ru ? '&lang=ru' : '' ?>`,b?{method:'POST',body:b}:{});const d=await r.json();if(!r.ok)throw Error(d.error||'?');return d};
const fail=e=>$('#err').textContent=e.message;
document.addEventListener('click',async e=>{const c=e.target.closest('[data-copy]'),t=e.target.closest('[data-type]');
 if(c){try{await navigator.clipboard.writeText(c.dataset.copy)}catch{const i=document.createElement('textarea');i.value=c.dataset.copy;document.body.append(i);i.select();document.execCommand('copy');i.remove()}const o=c.dataset.o??=c.textContent;c.textContent=X.ok;setTimeout(()=>c.textContent=o,1500)}
 if(t){document.querySelectorAll('[data-type]').forEach(x=>x.disabled=true);const f=new FormData;f.append('type',t.dataset.type);try{await call('start',f);location.reload()}catch(x){fail(x);document.querySelectorAll('[data-type]').forEach(x=>x.disabled=false)}}});
$('#retry').onclick=async()=>{try{location.replace('?p='+(await call('retry',new FormData)).p)}catch(x){fail(x)}};
$('#cf').onsubmit=async e=>{e.preventDefault();const b=$('#cf button');b.disabled=true;$('#err').textContent='';try{await call('msg',new FormData(e.target));e.target.reset();await poll()}catch(x){fail(x)}b.disabled=false};
function show(d){const s=d.status,bad=s=='expired'||s=='cancelled',open=d.claim=='open';$('#pay').hidden=bad||s=='paid';$('#done').hidden=s!='paid';$('#fail').hidden=!bad;$('#help').hidden=!(bad||open)||s=='paid';$('#psum').textContent=d.paid;
 $('#fh').textContent=open?X.ch:d.claim=='rejected'?X.rh:d.online?X.eh:X.dh;$('#fp').textContent=open?X.cp:d.online?X.ep:X.dp;$('#retry').hidden=open;stop=s=='paid';
 const n=d.chat.length?d.chat.at(-1).id:0;if(n!=last){last=n;$('#chat').replaceChildren(...d.chat.map(m=>{const v=document.createElement('div');v.className='m '+m.s;v.textContent=(m.f?'📎 '+X.file+(m.t?'\n':''):'')+(m.t||(m.f?'':X.rh));const h=document.createElement('small');h.textContent=m.h;v.append(h);return v}));$('#chat').scrollTop=1e6}}
async function poll(){const d=await call('status');end=Date.now()+d.left*1e3;show(d);if($('#wait'))$('#wait').textContent=d.claim=='open'&&d.found?X.ch:<?= json_encode($T('Pul kutilyapti…', 'Ждём поступления…'), JSON_UNESCAPED_UNICODE) ?>}
async function loop(){try{if(!document.hidden)await poll()}catch{if($('#wait'))$('#wait').textContent=X.net}if(!stop)setTimeout(loop,ST=='new'?15000:4000)}
document.addEventListener('visibilitychange',()=>{if(!document.hidden&&!stop)poll().catch(()=>{})});
if($('#clock'))(function t(){const s=Math.max(0,Math.round((end-Date.now())/1e3));$('#clock').textContent=(s/60|0)+':'+String(s%60).padStart(2,'0');$('#bar').style.transform=`scaleX(${Math.min(1,s/TOT)})`;setTimeout(t,1000)})();
loop();
</script>
<?php endif ?></main>
<footer><?= $T("Karta muddati va SMS kod hech qachon so‘ralmaydi.<br>Pul to‘g‘ridan-to‘g‘ri sotuvchining kartasiga tushadi.", 'Мы никогда не спрашиваем срок карты и SMS-код.<br>Деньги поступают напрямую на карту продавца.') ?></footer>
</body></html>
