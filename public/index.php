<?php
require_once __DIR__ . '/boot.php';
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$i = isset($_GET['p']) ? invByToken((string)$_GET['p']) : null; $l = payLang($i ? (int)$i['payer'] : 0);
header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer'); header('X-Content-Type-Options: nosniff');
$T = fn(string $u, string $r, string $e) => ['ru' => $r, 'en' => $e][$l] ?? $u;
$post = $_SERVER['REQUEST_METHOD'] === 'POST'; $a = (string)($_GET['a'] ?? '');

if ($i && isset($_GET['file'])) { // sotib olingan fayl: faqat to'langan hisobning maxfiy havolasi orqali
    $g = $i['status'] === 'paid' ? row("SELECT * FROM gives WHERE invoice_id=? AND file<>''", [$i['id']]) : null; $f = $g ? T_DATA . '/goods/' . basename($g['file']) : '';
    if (!$g || !is_file($f) || !allow("gf{$i['id']}", 30, 3600)) { http_response_code(404); echo 'Fayl topilmadi'; exit; }
    header('Content-Type: application/octet-stream'); header('Content-Length: ' . filesize($f)); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($g['name'])); while (ob_get_level()) ob_end_clean(); readfile($f); exit;
}
function utr(string $l, string $k, string ...$a): string { return uz(tr($l, $k, ...$a)); }
function claimOf(array $i): ?array { return row('SELECT * FROM claims WHERE invoice_id=? ORDER BY id DESC LIMIT 1', [$i['id']]); }
if ($a !== '') {
    header('Content-Type: application/json; charset=utf-8');
    $j = function (array $d, int $c = 200) { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };
    if (!$i) $j(['error' => utr($l, 'gone')], 404);
    if ($a === 'status') { $c = claimOf($i);
        $msgs = $c ? rows('SELECT id,side,text,file,created FROM chat WHERE claim_id IN (SELECT id FROM claims WHERE invoice_id=?) ORDER BY id LIMIT 200', [$i['id']]) : [];
        $j(['give' => giveView($i), 'status' => $i['status'] === 'pending' && $i['expires'] + 45 <= now() ? 'expired' : $i['status'], 'left' => max(0, $i['expires'] - now()), 'paid' => som($i['paid_amount']), 'claim' => $c['status'] ?? '', 'found' => (bool)($c['notice_id'] ?? 0), 'online' => (bool)user((int)$i['owner'])['biz_on'],
            'chat' => array_map(fn($m) => ['id' => (int)$m['id'], 's' => $m['side'], 't' => $m['text'], 'f' => $m['file'] !== '', 'h' => date('H:i', (int)$m['created'])], $msgs)]); }
    if (!$post) $j(['error' => 'method'], 405);
    if ($a === 'start') { $t = (string)($_POST['type'] ?? ''); if (!in_array($t, ['humo', 'uzcard'], true)) $j(['error' => '?'], 422);
        if (!allow("st$ip", 12, 600)) $j(['error' => utr($l, 'toomany')], 429);
        $r = startPay((int)$i['id'], $t); is_array($r) ? $j(['ok' => 1]) : $j(['error' => utr($l, in_array($r, ['full', 'gone', 'soldout'], true) ? $r : 'closed')], 409); }
    if ($a === 'retry') { if (!in_array($i['status'], ['expired', 'cancelled'], true)) $j(['error' => utr($l, 'gone')], 409); if (!allow("rt$ip", 8, 600)) $j(['error' => utr($l, 'toomany')], 429); $j(['ok' => 1, 'p' => retryInvoice($i)['token']]); }
    if ($a === 'msg') {
        if (!$i['card_id'] || $i['status'] === 'paid') $j(['error' => utr($l, 'gone')], 409);
        if (!allow("m{$i['id']}", 20, 600) || !allow("mi$ip", 40, 600)) $j(['error' => utr($l, 'toomany')], 429);
        $text = trim((string)($_POST['text'] ?? '')); $file = ''; $up = $_FILES['file'] ?? null;
        if ($up && $up['error'] !== UPLOAD_ERR_NO_FILE) {
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'][$up['error'] === 0 && $up['size'] <= 8 << 20 ? (string)(new finfo(FILEINFO_MIME_TYPE))->file($up['tmp_name']) : ''] ?? null;
            if (!$ext) $j(['error' => $T('Rasm yoki PDF, 8 MB gacha', 'Фото или PDF до 8 МБ', "Photo or PDF up to 8 MB")], 422);
            @mkdir(T_DATA . '/files', 0700, true); $file = "chek_{$i['id']}_" . rnd(6) . ".$ext"; if (!move_uploaded_file($up['tmp_name'], T_DATA . '/files/' . $file)) $j(['error' => 'upload'], 500);
        }
        if ($text === '' && $file === '') $j(['error' => $T('Xabar yozing', 'Напишите сообщение', "Write a message")], 422);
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
        if ($sum < 1000 || $sum > 50_000_000) $err = $T("Summa 1 000 dan 50 000 000 so‘mgacha", 'Сумма от 1 000 до 50 000 000 сум', "The amount must be 1 000 to 50 000 000 UZS");
        elseif (closedReason((int)$link['owner'], 'link')) $err = utr($l, 'closed');
        elseif (giveFree($link) < 1) $err = utr($l, 'soldout');
        elseif (!allow("ln$ip", 8, 600)) $err = utr($l, 'toomany');
        else { $n = newInvoice((int)$link['owner'], 'link', $sum, ['title' => $link['title'] . (($nt = trim((string)($_POST['note'] ?? ''))) !== '' ? ' · ' . mb_substr($nt, 0, 50) : ''), 'ip' => $ip, 'meta' => ['link' => (int)$link['id']]]); header('Location: ?p=' . $n['token'], true, 303); exit; }
    }
}
$card = $i && $i['card_id'] ? row('SELECT * FROM cards WHERE id=?', [$i['card_id']]) : null;
$types = $i && $i['status'] === 'new' ? cardTypes((int)$i['owner']) : [];
$closed = $i && $i['status'] === 'new' && closedReason((int)$i['owner'], $i['kind']);
$left = $i ? max(0, $i['expires'] - now()) : 0; $total = $i ? max(1, $i['expires'] - ($i['started'] ?: $i['created'])) : 1;
?><!DOCTYPE html>
<html lang="<?= $l ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title><?= h($i['title'] ?? $link['title'] ?? 'Tushdi') ?: 'Tushdi' ?></title>
<script>if(location.hash.includes('tgWebApp')||(()=>{try{return sessionStorage.tgapp}catch{}})())document.write('<script src="https://telegram.org/js/telegram-web-app.js"><\/script>')</script>
<link rel="stylesheet" href="ui/tokens.css?v=<?= (int)@filemtime(__DIR__ . '/ui/tokens.css') ?>"><meta name="theme-color" content="#050909">
<link rel="stylesheet" href="ui/pay.css?v=<?= (int)@filemtime(__DIR__ . '/ui/pay.css') ?>"></head><body>
<header><span class="logo"><img src="ui/img/coin1.webp" alt="" width="200" height="200">Tushdi</span><?= langLinks($l) ?></header>
<main>
<?php if ($link): ?>
<form method="post"><h1><?= h($link['title']) ?></h1><?php if ($link['descr'] !== ''): ?><p style="margin:0 0 10px"><?= h($link['descr']) ?></p><?php endif ?>
<?php if ($link['amount']): ?><p class="sum"><?= som($link['amount']) ?> <small><?= $T("so‘m", 'сум', "UZS") ?></small></p><?php else: ?><label><?= $T("Summa, so‘m", 'Сумма, сум', "Amount, UZS") ?><input type="text" name="sum" inputmode="numeric" required autofocus></label><?php endif ?>
<label><?= $T('Ismingiz yoki izoh (ixtiyoriy)', 'Имя или комментарий (необязательно)', "Your name or a note (optional)") ?><input type="text" name="note" maxlength="50"></label>
<p class="err"><?= h($err) ?></p><div class="stack"><button><?= $T("To‘lovga o‘tish", 'Перейти к оплате', "Continue to payment") ?></button></div></form>
<?php elseif (!$i): ?>
<div class="big"><div class="ic w">?</div><h2><?= isset($_GET['p']) || isset($_GET['l']) ? $T("To‘lov topilmadi", 'Платёж не найден', "Payment not found") : "Tushdi" ?></h2><p><?= isset($_GET['p']) || isset($_GET['l']) ? $T("Havola eskirgan bo‘lishi mumkin. Sotuvchidan yangisini so‘rang.", 'Возможно, ссылка устарела. Попросите у продавца новую.', "The link may have expired. Ask the seller for a new one.") : $T('Kartangizga pul tushishi bilan buyurtmani avtomatik tasdiqlaydi.', 'Автоматически подтверждает заказ, как только деньги поступят на карту.', "Confirms the order automatically once the money reaches your card.") ?></p></div>
<?php if (!isset($_GET['p']) && !isset($_GET['l']) && cfg('bot_username')): ?><a class="btn" href="https://t.me/<?= h(cfg('bot_username')) ?>"><?= $T('Botni ochish', 'Открыть бота', "Open the bot") ?></a><?php endif ?>
<?php else: ?>
<section id="pay" <?= in_array($i['status'], ['new', 'pending'], true) ? '' : 'hidden' ?>>
<h1><?= h($i['title'] ?: $T("To‘lov", 'Оплата', "Payment")) ?></h1>
<?php if ($i['status'] === 'new'): ?>
<p class="sum"><?= som($i['base']) ?> <small><?= $T("so‘m", 'сум', "UZS") ?></small></p>
<?php if ($closed): ?><p class="note"><?= utr($l, 'closed') ?></p><?php else: ?><p style="margin:20px 0 0;font-weight:650"><?= utr($l, 'choose') ?></p><div class="pick"><?php foreach ($types as $t): ?><button data-type="<?= $t ?>"><?= utr($l, $t) ?></button><?php endforeach ?></div><?php endif ?>
<?php elseif ($card): ?>
<div class="row"><p class="sum"><?= som($i['amount']) ?> <small><?= $T("so‘m", 'сум', "UZS") ?></small></p><button class="cp" data-copy="<?= (int)$i['amount'] ?>"><?= $T('Nusxalash', 'Копировать', "Copy") ?></button></div>
<p class="note"><?= utr($l, 'exact') ?></p>
<div class="box"><span><?= utr($l, $i['type']) . ' ' . $T('karta', 'карта', "card") ?></span><div class="row"><span class="num" style="color:inherit;font-size:clamp(16px,5vw,21px)"><?= cardFmt($card['number']) ?></span><button class="cp" data-copy="<?= h($card['number']) ?>"><?= $T('Nusxalash', 'Копировать', "Copy") ?></button></div><span><?= h($card['holder']) ?></span></div>
<div class="bar"><b id="bar"></b></div><div class="time"><span id="wait"><?= $T("Pul kutilyapti…", 'Ждём поступления…', "Waiting for the money…") ?></span><strong id="clock"></strong></div>
<p style="color:var(--mut);font-size:15px;margin:10px 0 0"><?= $T("Bank ilovangizdan o‘tkazing va shu sahifaga qayting.", 'Переведите в приложении банка и вернитесь сюда.', "Transfer it in your bank app and come back to this page.") . ' ' . utr($l, 'wait') ?></p>
<?php endif ?></section>
<section id="done" class="big" hidden><div class="ic">✓</div><h2><?= $T("To‘lov qabul qilindi", 'Оплата принята', "Payment accepted") ?></h2><p><span id="psum"></span> <?= $T("so‘m", 'сум', "UZS") ?></p><div class="give" id="give" hidden><b><?= $T('Buyurtmangiz', 'Ваш заказ', 'Your order') ?></b><div class="key" id="gv"></div><button type="button" class="alt" id="gc"><?= $T('Nusxalash', 'Копировать', 'Copy') ?></button><a class="btn" id="gf" href="?p=<?= h($i['token']) ?>&amp;file=1"></a><p id="gn" style="margin:8px 0 0"></p></div><?php if ($i['back']): ?><a class="btn" rel="noreferrer" href="<?= h($i['back']) ?>"><?= $i['kind'] === 'donate' ? $T('Donat sahifasiga qaytish', 'К странице доната', 'Back to the donation page') : $T("Do‘konga qaytish", 'Вернуться в магазин', "Back to the shop") ?></a><?php endif ?><button id="tgx" class="alt" style="margin-top:10px" hidden></button></section>
<section id="fail" hidden><div class="big"><div class="ic w">!</div><h2 id="fh"></h2><p id="fp"></p></div><button id="retry" class="alt"><?= $T("Pul o‘tkazmaganman, qaytadan to‘lash", 'Я не переводил, оплатить заново', "I have not paid, start again") ?></button></section>
<section id="help" hidden><div class="chat" id="chat" aria-live="polite"></div><form id="cf"><textarea name="text" rows="2" maxlength="1500" placeholder="<?= $T("Qancha va soat nechada o‘tkazdingiz?", 'Сколько и во сколько перевели?', "How much did you send and when?") ?>"></textarea>
<label><?= $T('Chek: rasm yoki PDF', 'Чек: фото или PDF', "Receipt: photo or PDF") ?><input type="file" name="file" accept="image/jpeg,image/png,image/webp,application/pdf" style="display:block;max-width:100%"></label><div class="stack"><button><?= $T('Adminga yuborish', 'Отправить администратору', "Send to the seller") ?></button></div></form></section>
<p class="err" id="err" role="alert"></p>
<script>
const W=window.Telegram&&Telegram.WebApp;if(W&&W.initData!==undefined){W.ready();W.expand();const n=history.length>1;if(n){W.BackButton.show();W.BackButton.onClick(()=>history.back())}const b=document.querySelector('#tgx');if(b){b.hidden=false;b.textContent=n?<?= json_encode($T('Orqaga', 'Назад', "Back")) ?>:<?= json_encode($T('Yopish', 'Закрыть', "Close")) ?>;b.onclick=()=>n?history.back():W.close()}}
const P=<?= json_encode($i['token']) ?>,U=location.pathname,ST=<?= json_encode($i['status']) ?>,TOT=<?= $total ?>,$=q=>document.querySelector(q);
const X=<?= json_encode(['ok' => $T('Nusxalandi', 'Скопировано', "Copied"), 'eh' => $T("To‘lovingiz qabul qilinmadi", 'Оплата не принята', "Payment not accepted"), 'ep' => $T("Vaqt ichida pul topilmadi. O‘tkazgan bo‘lsangiz, chekni adminga yuboring.", 'Деньги за это время не поступили. Если перевели, отправьте чек администратору.', "No money arrived in time. If you paid, send the receipt to the seller."), 'dh' => $T('Tekshiruv kechikmoqda', 'Проверка задерживается', "Confirmation is delayed"), 'dp' => $T("Pul o‘tkazgan bo‘lsangiz, qayta o‘tkazmang. Chekni yuboring.", 'Если уже перевели, не переводите повторно. Отправьте чек.', "If you have already paid, do not pay again. Send the receipt."), 'ch' => $T('Admin tekshiryapti', 'Администратор проверяет', "The seller is checking"), 'cp' => $T('Javob shu yerda chiqadi. Sahifani yopmang.', 'Ответ появится здесь. Не закрывайте страницу.', "The reply will appear here. Keep this page open."), 'rh' => $T('Murojaat rad etildi', 'Обращение отклонено', "Request declined"), 'file' => $T('Chek yuborildi', 'Чек отправлен', "Receipt sent"), 'net' => $T("Internet yo‘q, qayta urinyapman…", 'Нет сети, пробую снова…', "No connection, trying again…")], JSON_UNESCAPED_UNICODE) ?>;
let end=Date.now()+<?= $left ?>*1e3,last=-1,stop=false;
const call=async(a,b)=>{const r=await fetch(`${U}?p=${P}&a=${a}&lang=<?= $l ?>`,b?{method:'POST',body:b}:{});const d=await r.json();if(!r.ok)throw Error(d.error||'?');return d};
const fail=e=>$('#err').textContent=e.message;
document.addEventListener('click',async e=>{const c=e.target.closest('[data-copy]'),t=e.target.closest('[data-type]');
 if(c){try{await navigator.clipboard.writeText(c.dataset.copy)}catch{const i=document.createElement('textarea');i.value=c.dataset.copy;document.body.append(i);i.select();document.execCommand('copy');i.remove()}const o=c.dataset.o??=c.textContent;c.textContent=X.ok;setTimeout(()=>c.textContent=o,1500)}
 if(t){document.querySelectorAll('[data-type]').forEach(x=>x.disabled=true);const f=new FormData;f.append('type',t.dataset.type);try{await call('start',f);location.reload()}catch(x){fail(x);document.querySelectorAll('[data-type]').forEach(x=>x.disabled=false)}}});
$('#retry').onclick=async()=>{try{location.replace('?p='+(await call('retry',new FormData)).p)}catch(x){fail(x)}};
$('#cf').onsubmit=async e=>{e.preventDefault();const b=$('#cf button');b.disabled=true;$('#err').textContent='';try{await call('msg',new FormData(e.target));e.target.reset();await poll()}catch(x){fail(x)}b.disabled=false};
function show(d){const s=d.status,bad=s=='expired'||s=='cancelled',open=d.claim=='open';$('#pay').hidden=bad||s=='paid';$('#done').hidden=s!='paid';$('#fail').hidden=!bad;$('#help').hidden=!(bad||open)||s=='paid';$('#psum').textContent=d.paid;if(d.give&&s=='paid')give(d.give);
 $('#fh').textContent=open?X.ch:d.claim=='rejected'?X.rh:d.online?X.eh:X.dh;$('#fp').textContent=open?X.cp:d.online?X.ep:X.dp;$('#retry').hidden=open;stop=s=='paid';
 const n=d.chat.length?d.chat.at(-1).id:0;if(n!=last){last=n;$('#chat').replaceChildren(...d.chat.map(m=>{const v=document.createElement('div');v.className='m '+m.s;v.textContent=(m.f?'📎 '+X.file+(m.t?'\n':''):'')+(m.t||(m.f?'':X.rh));const h=document.createElement('small');h.textContent=m.h;v.append(h);return v}));$('#chat').scrollTop=1e6}}
function give(g){const v=$('#gv'),f=$('#gf');$('#give').hidden=false;v.hidden=$('#gc').hidden=!g.text;f.hidden=!g.name;f.textContent='↓ '+g.name;$('#gn').textContent=g.none?<?= json_encode($T("Sotuvchi buyurtmangizni o‘zi yuboradi.", 'Продавец отправит заказ сам.', 'The seller will send your order.'), JSON_UNESCAPED_UNICODE) ?>:<?= json_encode($T('Bu sahifa havolasini saqlab qo‘ying.', 'Сохраните ссылку на эту страницу.', 'Save the link to this page.'), JSON_UNESCAPED_UNICODE) ?>;$('#gc').dataset.copy=g.text;
 if(v.dataset.t!==g.text){v.dataset.t=g.text;v.replaceChildren(...g.text.split(/(https?:\/\/[^\s<>"']+)/).map((x,i)=>{if(i%2){const a=document.createElement('a');a.href=x;a.rel='noopener noreferrer';a.target='_blank';a.textContent=x;return a}return x}))}}
async function poll(){const d=await call('status');end=Date.now()+d.left*1e3;show(d);if($('#wait'))$('#wait').textContent=d.claim=='open'&&d.found?X.ch:<?= json_encode($T('Pul kutilyapti…', 'Ждём поступления…', "Waiting for the money…"), JSON_UNESCAPED_UNICODE) ?>}
async function loop(){try{if(!document.hidden)await poll()}catch{if($('#wait'))$('#wait').textContent=X.net}if(!stop)setTimeout(loop,ST=='new'?15000:4000)}
document.addEventListener('visibilitychange',()=>{if(!document.hidden&&!stop)poll().catch(()=>{})});
if($('#clock'))(function t(){const s=Math.max(0,Math.round((end-Date.now())/1e3));$('#clock').textContent=(s/60|0)+':'+String(s%60).padStart(2,'0');$('#bar').style.transform=`scaleX(${Math.min(1,s/TOT)})`;setTimeout(t,1000)})();
loop();
</script>
<?php endif ?></main>
<footer><?= $T("Karta muddati va SMS kod hech qachon so‘ralmaydi.<br>Pul to‘g‘ridan-to‘g‘ri sotuvchining kartasiga tushadi.", 'Мы никогда не спрашиваем срок карты и SMS-код.<br>Деньги поступают напрямую на карту продавца.', "We never ask for the card expiry date or SMS code.<br>The money goes straight to the seller's card.") ?></footer>
</body></html>
