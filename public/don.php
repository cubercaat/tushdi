<?php
require_once __DIR__ . '/boot.php';
// Strim donati: ?d=... tomoshabin sahifasi, ?o=... strim dasturi (OBS) oynasi
header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer'); header('X-Content-Type-Options: nosniff');
$ip = $_SERVER['REMOTE_ADDR'] ?? ''; $js = fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
if (isset($_GET['o'])) {
    $d = preg_match('/^[0-9a-f]{24}$/', (string)$_GET['o']) ? row('SELECT * FROM donates WHERE overlay=?', [(string)$_GET['o']]) : null;
    if (!$d) { http_response_code(404); echo 'Havola eskirgan'; exit; }
    $o = (int)$d['owner'];
    if (($_GET['a'] ?? '') === 'feed') {
        header('Content-Type: application/json; charset=utf-8'); $last = (int)val('SELECT COALESCE(MAX(id),0) FROM donations WHERE owner=?', [$o]); $after = (int)($_GET['after'] ?? -1);
        $new = $after < 0 ? [] : rows('SELECT id,name,msg,sum FROM donations WHERE owner=? AND id>? AND created>? ORDER BY id LIMIT 20', [$o, $after, now() - 600]);
        echo json_encode(['last' => $new ? (int)end($new)['id'] : $last, 'sound' => (int)$d['sound'], 'items' => array_map(fn($r) => ['name' => $r['name'], 'msg' => $r['msg'], 'sum' => (int)$r['sum']], $new), 'goal' => donGoal($d), 'top' => donTop($o)], JSON_UNESCAPED_UNICODE); exit;
    }
    $v = in_array($_GET['v'] ?? '', ['goal', 'top'], true) ? $_GET['v'] : 'alert'; $l = langOf($o); $w = ['uz' => ["{} so‘m", 'Top donatchilar', 'Ovozni yoqish uchun bosing'], 'ru' => ['{} сум', 'Топ донатеров', 'Нажмите, чтобы включить звук'], 'en' => ['{} UZS', 'Top donors', 'Click to turn on the sound']][$l];
?><!DOCTYPE html><html lang="<?= $l ?>"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>Tushdi donat</title><link rel="stylesheet" href="ui/tokens.css?v=<?= (int)@filemtime(__DIR__ . '/ui/tokens.css') ?>"><style>
html,body{background:transparent!important;margin:0;overflow:hidden}body{font:700 26px/1.3 var(--font);color:#fff;padding:24px;box-sizing:border-box}*{box-sizing:border-box}
.card{background:linear-gradient(150deg,rgba(20,53,43,.96),rgba(7,18,15,.96));border:2px solid rgba(56,245,165,.45);border-radius:32px;box-shadow:0 24px 60px rgba(0,0,0,.5)}
#al{max-width:760px;margin:0 auto;padding:26px 34px 30px;text-align:center;opacity:0;transform:translateY(40px) scale(.94);transition:opacity .4s,transform .5s cubic-bezier(.2,1.3,.4,1)}#al.on{opacity:1;transform:none}#al img{width:150px;height:auto;margin:-6px auto 0;display:block;filter:drop-shadow(0 18px 24px rgba(0,0,0,.6))}#al.on img{animation:b 1.1s cubic-bezier(.3,1.5,.5,1)}@keyframes b{from{transform:translateY(-160px) rotate(-200deg)}}
#nm{font-size:34px;font-weight:800;overflow-wrap:anywhere}#sm{font-size:56px;font-weight:800;line-height:1.1;color:#38F5A5;letter-spacing:-.03em}#mg{font-size:28px;font-weight:600;margin-top:12px;overflow-wrap:anywhere}#mg:empty{display:none}
.w{max-width:640px;padding:22px 28px}.t{display:flex;justify-content:space-between;gap:20px;text-shadow:0 2px 8px #000}.t span:last-child{white-space:nowrap;color:#b9f7dc}.g{height:26px;border-radius:26px;background:rgba(0,0,0,.55);margin-top:14px;overflow:hidden}.g b{display:block;height:100%;width:0;border-radius:26px;background:linear-gradient(90deg,#087A50,#00E58A,#38F5A5);transition:width 1.2s ease}
ol{list-style:none;margin:10px 0 0;padding:0}li{display:flex;gap:16px;padding:7px 0}li i{font-style:normal;color:#38F5A5;width:28px}li b{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}li span{color:#b9f7dc;white-space:nowrap}#s{position:fixed;left:24px;bottom:24px;font:700 18px var(--font);padding:14px 20px;border:0;border-radius:16px;background:#00E58A;color:#03150D;cursor:pointer}[hidden]{display:none!important}
</style></head><body>
<?php if ($v === 'alert'): ?><div id="al" class="card" role="status"><img src="ui/img/coin1.webp" alt="" width="200" height="200"><div id="nm"></div><div id="sm"></div><div id="mg"></div></div><button id="s" hidden><?= $w[2] ?></button>
<?php elseif ($v === 'goal'): ?><div id="go" class="card w" hidden><div class="t"><span id="gt"></span><span id="gs"></span></div><div class="g"><b id="gb"></b></div></div>
<?php else: ?><div id="to" class="card w" hidden><div><?= $w[1] ?></div><ol id="tl"></ol></div><?php endif ?>
<script>
const V=<?= $js($v) ?>,F=<?= $js('?o=' . $d['overlay'] . '&a=feed&after=') ?>,M=<?= $js($w[0]) ?>,$=q=>document.querySelector(q),som=n=>String(n).replace(/\B(?=(\d{3})+$)/g,'\u00a0'),S=n=>M.replace('{}',som(n));
let last=-1,Q=[],busy=false,snd=1,AC;const ac=()=>AC??=new (window.AudioContext||webkitAudioContext)();
// Ovoz fayl emas, shu yerda hosil qilinadi: tushayotgan tanga jarangi
function chime(){if(!snd)return;const c=ac(),t=c.currentTime+.05;[[988,0],[1319,.09],[1976,.2],[2637,.32]].forEach(([f,d],i)=>{const o=c.createOscillator(),g=c.createGain();o.type=i<2?'triangle':'sine';o.frequency.value=f;g.gain.setValueAtTime(0,t+d);g.gain.linearRampToValueAtTime(.32,t+d+.01);g.gain.exponentialRampToValueAtTime(.001,t+d+.9);o.connect(g).connect(c.destination);o.start(t+d);o.stop(t+d+1)})}
function next(){if(busy||!Q.length)return;busy=true;const x=Q.shift();$('#nm').textContent=x.name;$('#sm').textContent=S(x.sum);$('#mg').textContent=x.msg;const a=$('#al');a.classList.add('on');try{chime()}catch{}setTimeout(()=>{a.classList.remove('on');setTimeout(()=>{busy=false;next()},700)},7000+Math.min(5000,x.msg.length*40))}
function draw(d){snd=d.sound;if(V==='alert'){Q.push(...d.items);next()}
 if(V==='goal'){$('#go').hidden=!d.goal.max;if(d.goal.max){$('#gt').textContent=d.goal.title;$('#gs').textContent=som(d.goal.sum)+' / '+S(d.goal.max);$('#gb').style.width=Math.min(100,d.goal.sum/d.goal.max*100)+'%'}}
 if(V==='top'){$('#to').hidden=!d.top.length;$('#tl').replaceChildren(...d.top.map((x,i)=>{const l=document.createElement('li');[['i',i+1],['b',x.name],['span',S(x.sum)]].forEach(([t,v])=>{const e=document.createElement(t);e.textContent=v;l.append(e)});return l}))}}
(async function loop(){try{const r=await fetch(F+last);if(r.ok){const d=await r.json();draw(d);last=d.last}}catch{}setTimeout(loop,V==='alert'?3000:8000)})();
if(V==='alert'&&!window.obsstudio){const b=$('#s');try{b.hidden=ac().state==='running'}catch{}b.onclick=()=>{ac().resume();b.hidden=true;chime()}}
</script></body></html><?php exit; }

$l = payLang(); $T = fn(string $u, string $r, string $e) => ['ru' => $r, 'en' => $e][$l] ?? $u;
$d = preg_match('/^[0-9a-f]{12}$/', (string)($_GET['d'] ?? '')) ? row('SELECT * FROM donates WHERE token=? AND active=1', [(string)$_GET['d']]) : null; $err = ''; $sum = ''; $nm = ''; $ms = '';
$shut = $d && closedReason((int)$d['owner'], 'donate');
if ($d && !$shut && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $s = (int)substr(preg_replace('/\D/', '', (string)($_POST['sum'] ?? '')), 0, 10); $sum = $s ? som($s) : ''; $nm = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 30); $ms = mb_substr(trim((string)($_POST['msg'] ?? '')), 0, 200);
    if ($s < $d['min'] || $s > 50_000_000) $err = $T('Eng kami ' . som($d['min']) . ' so‘m', 'Минимум ' . som($d['min']) . ' сум', 'The minimum is ' . som($d['min']) . ' UZS');
    elseif (!allow("dn$ip", 8, 600)) $err = uz(tr($l, 'toomany'));
    else { $n = newInvoice((int)$d['owner'], 'donate', $s, ['title' => 'Donat' . ($nm !== '' ? ': ' . $nm : ''), 'ip' => $ip, 'back' => baseUrl() . '/don.php?d=' . $d['token'], 'meta' => ['name' => $nm, 'msg' => $ms]]); header('Location: ./?p=' . $n['token'] . '&lang=' . $l, true, 303); exit; }
}
if (!$d) http_response_code(404); $g = $d ? donGoal($d) : null; $top = $d ? donTop((int)$d['owner']) : []; $cur = $T('so‘m', 'сум', 'UZS');
?><!DOCTYPE html>
<html lang="<?= $l ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title><?= h($d['title'] ?? 'Tushdi') ?></title>
<link rel="stylesheet" href="ui/tokens.css?v=<?= (int)@filemtime(__DIR__ . '/ui/tokens.css') ?>"><link rel="stylesheet" href="ui/pay.css?v=<?= (int)@filemtime(__DIR__ . '/ui/pay.css') ?>"><meta name="theme-color" content="#050909"></head><body>
<header><span class="logo"><img src="ui/img/coin1.webp" alt="" width="200" height="200">Tushdi</span><?= langLinks($l) ?></header>
<?php if (!$d): ?><main><div class="big"><div class="ic w">?</div><h2><?= $T('Sahifa topilmadi', 'Страница не найдена', 'Page not found') ?></h2><p><?= $T('Strimerdan yangi havolani so‘rang.', 'Попросите у стримера новую ссылку.', 'Ask the streamer for a new link.') ?></p></div></main>
<?php else: ?><main><h1><?= $T('Strimerni qo‘llab-quvvatlang', 'Поддержите стримера', 'Support the streamer') ?></h1><p class="sum" style="white-space:normal;font-size:clamp(26px,8vw,34px);overflow-wrap:anywhere"><?= h($d['title']) ?></p>
<?php if ($g['max']): ?><div class="goal"><div class="t"><span><?= h($g['title']) ?></span><span><?= som($g['sum']) ?> / <?= som($g['max']) ?></span></div><div class="g"><b style="width:<?= min(100, round($g['sum'] / $g['max'] * 100, 1)) ?>%"></b></div></div><?php endif ?>
<?php if ($shut): ?><p class="note"><?= $T('Hozir donat qabul qilinmayapti. Pul o‘tkazmang.', 'Сейчас донаты не принимаются. Не переводите деньги.', 'Donations are closed right now. Do not transfer money.') ?></p><?php else: ?>
<form method="post"><label><?= $T('Summa, so‘m', 'Сумма, сум', 'Amount, UZS') ?><input type="text" id="sum" name="sum" inputmode="numeric" autocomplete="off" required value="<?= h($sum) ?>" placeholder="<?= som(max(10000, $d['min'])) ?>"></label>
<div class="chips"><?php $m = max(5000, (int)$d['min']); foreach ([1, 2, 4, 10] as $k): ?><button type="button" data-s="<?= $m * $k ?>"><?= som($m * $k) ?></button><?php endforeach ?></div>
<label><?= $T('Ismingiz', 'Ваше имя', 'Your name') ?><input type="text" name="name" maxlength="30" autocomplete="nickname" value="<?= h($nm) ?>" placeholder="<?= $T('Bo‘sh qolsa, Anonim', 'Пусто = Аноним', 'Leave empty to stay anonymous') ?>"></label>
<label><?= $T('Strimga chiqadigan xabar', 'Сообщение на стрим', 'Message shown on stream') ?><textarea name="msg" maxlength="200" rows="2"><?= h($ms) ?></textarea></label>
<p class="err" role="alert"><?= h($err) ?></p><div class="stack"><button><?= $T('Donat qilish', 'Отправить донат', 'Donate') ?></button></div></form><?php endif ?></main>
<?php if ($top): ?><main><h2 class="s"><?= $T('Top donatchilar, 30 kun', 'Топ донатеров, 30 дней', 'Top donors, 30 days') ?></h2><ol class="top"><?php foreach ($top as $k => $t): ?><li><i><?= $k + 1 ?></i><b><?= h($t['name']) ?></b><span><?= som($t['sum']) ?> <?= $cur ?></span></li><?php endforeach ?></ol></main><?php endif ?>
<script>const s=document.querySelector('#sum');if(s){const f=n=>n?String(n).replace(/\B(?=(\d{3})+$)/g,' '):'',c=document.querySelectorAll('[data-s]'),p=()=>c.forEach(b=>b.classList.toggle('on',b.dataset.s===s.value.replace(/\D/g,'')));s.oninput=()=>{s.value=f(+s.value.replace(/\D/g,'').slice(0,8));p()};c.forEach(b=>b.onclick=()=>{s.value=f(b.dataset.s);p()})}</script>
<?php endif ?><footer><?= $T('Karta muddati va SMS kod hech qachon so‘ralmaydi.<br>Pul to‘g‘ridan-to‘g‘ri strimer kartasiga tushadi.', 'Мы никогда не спрашиваем срок карты и SMS-код.<br>Деньги поступают напрямую на карту стримера.', "We never ask for the card expiry date or SMS code.<br>The money goes straight to the streamer's card.") ?></footer></body></html>
