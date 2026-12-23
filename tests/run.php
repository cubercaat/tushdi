<?php
$d = sys_get_temp_dir() . '/tushdi_t'; exec('rm -rf ' . escapeshellarg($d)); mkdir($d); putenv("TUSHDI_DATA=$d");
file_put_contents("$d/config.php", "<?php return ['bot_token'=>'1:x','admin_id'=>1,'base_url'=>'https://t.uz','hook_secret'=>'s','cron_key'=>'c','bot_username'=>'tb','support'=>'z'];");
require __DIR__ . '/../app/tick.php';
$sent = []; $n = 0; $bad = 0; $total = 0; $mid = 100;
$fake_tg = function ($m, $p) use (&$sent, &$mid) { $sent[] = [$m, $p]; if ($m === 'createChatInviteLink') return ['ok' => true, 'result' => ['invite_link' => 'https://t.me/+abc']]; if ($m === 'getBusinessConnection') return ['ok' => false]; if ($m === 'getChatMember') return ['ok' => true, 'result' => ['status' => 'member']]; return ['ok' => true, 'result' => ['message_id' => ++$mid]]; };
$hooks = []; $fake_hook = function ($k) use (&$hooks) { $hooks[] = $k; return $GLOBALS['hook_code'] ?? 200; };
$fake_now = mktime(12, 0, 0, 12, 23, 2026);
function ok($n, $c) { global $bad, $total; $total++; if (!$c) { $bad++; echo "XATO: $n\n"; } }
function texts($to = null) { return implode("\n", array_map(fn($s) => ($to === null || ($s[1]['chat_id'] ?? 0) == $to) ? ($s[1]['text'] ?? '') . json_encode($s[1]['reply_markup'] ?? '', JSON_UNESCAPED_UNICODE) : '', $GLOBALS['sent'])); }
function clr() { $GLOBALS['sent'] = []; }
$uid = 0; function U($id) { return ['id' => $id, 'first_name' => "U$id", 'language_code' => 'uz']; }
function msg($id, $t, $x = []) { static $k = 0; onUpdate(['message' => $x + ['message_id' => ++$k, 'from' => U($id), 'chat' => ['id' => $id, 'type' => 'private'], 'text' => $t]]); }
function cb($id, $data) { onUpdate(['callback_query' => ['id' => 'q', 'from' => U($id), 'data' => $data, 'message' => ['message_id' => 5, 'text' => 'x', 'chat' => ['id' => $id, 'type' => 'private']]]]); }
function humo($sum, $l4, $head = "🎉 To'ldirish", $sg = '➕', $ts = null) { return "$head\n$sg " . number_format($sum, 2, ',', '.') . " UZS\n📍 CLICK EWALLET HUMO>T\n💳 HUMOCARD *$l4\n🕓 " . date('H:i d.m.Y', $ts ?? now()) . "\n💰 925.300,40 UZS"; }
function bank($conn, $text, $o = []) { static $k = 0; $f = $o['from'] ?? ['id' => 900, 'is_bot' => true, 'username' => 'HUMOcardbot']; onUpdate(['business_message' => ($o['x'] ?? []) + ['business_connection_id' => $conn, 'message_id' => $o['id'] ?? ++$k, 'from' => $f, 'chat' => ['id' => $f['id'], 'type' => 'private'], 'date' => now(), 'text' => $text]]); }
function mk($n, $p = '9860') { $b = $p . str_pad((string)$n, 11, '0', STR_PAD_LEFT); for ($i = 0; $i < 10; $i++) if (luhn($b . $i)) return $b . $i; }
function reg($id, $cards, $ref = 0) { msg($id, '/start' . ($ref ? " r_$ref" : '')); cb($id, 'terms'); onUpdate(['business_connection' => ['id' => "B$id", 'user' => U($id), 'is_enabled' => true]]); foreach ($cards as $c) { cb($id, 'card+'); msg($id, $c); msg($id, 'ALI VALIYEV'); } }

// --- parser: skrinshotdagi haqiqiy format
$p = parseBank("🎉 To'ldirish\n➕ 25.000,00 UZS\n📍 CLICK EWALLET HUMO>T\n💳 HUMOCARD *1111\n🕓 16:37 10.12.2026\n💰 25.300,40 UZS", mktime(16, 37, 5, 12, 10, 2026));
ok('kirim', $p && $p['amount'] === 2500000 && $p['last4'] === '1111' && date('H:i', $p['ts']) === '16:37');
ok('chiqim', !parseBank("💸 To'lov\n➖ 12.500,00 UZS\n📍 CLICK UZCARD P2P>Tos\n💳 HUMOCARD *1111\n🕓 16:38 10.12.2026\n💰 800,40 UZS", now()));
ok('bekor', !parseBank(humo(41250, '1111', '❌ Karta amaliyotlarini bekor qilish'), now()));
ok('valyuta', !parseBank("🎉 To'ldirish\n➕ 100,00 USD\n💳 VISA *1111", now()));
ok('ru', parseBank(humo(5000, '1111', '🎉 Пополнение'), now())['amount'] === 500000);
ok('balans xabari', !parseBank("🔷 HUMOCARD BANK *1111\n💵 2'500.75 UZS", now()));
foreach (['17.000,00' => 1700000, "1'020.61" => 102061, '58,200.00' => 5820000, '250 000' => 25000000, '1.250.000,50' => 125000050, '10037' => 1003700] as $s => $v) ok("tiyin $s", tiyin((string)$s) === $v);
// --- ro'yxat, sinov
$c1 = mk(1); $c2 = mk(2); $c3 = mk(3); $uz1 = mk(9, '8600');
msg(1, '/start'); reg(1, [mk(77)]); reg(10, [$c1, $c2, $c3, $uz1]);
$u = user(10); ok('sinov 7 kun', $u['plan'] === 'trial' && (int)$u['until'] === now() + 7 * DAY && $u['biz_on'] == 1); ok('4 karta', val('SELECT COUNT(*) FROM cards WHERE owner=10') == 4);
ok('karta xabari o\'chirildi', in_array('deleteMessage', array_column($sent, 0)));
reg(11, [$c1]); ok('bitta karta ikki marta sinov olmaydi', user(11)['plan'] === '' && user(11)['intro_used'] == 1);
// --- to'lov
$pay = function ($base = 10000, $type = 'humo', $payer = 50, $x = []) { return startPay((int)newInvoice(10, 'order', $base, $x + ['payer' => $payer, 'ref' => 'O' . rnd(3)])['id'], $type); };
touch_user(U(50)); clr(); $i = $pay(); ok('noyob summa', is_array($i) && $i['amount'] > 10000 && $i['amount'] < 10100);
$l4 = fn($i) => val('SELECT last4 FROM cards WHERE id=?', [$i['card_id']]);
bank('B10', humo($i['amount'], $l4($i)), ['from' => ['id' => 900, 'is_bot' => false, 'username' => 'HUMOcardbot']]); ok('odam yozgan soxta', invoice($i['id'])['status'] === 'pending');
bank('B10', humo($i['amount'], $l4($i)), ['from' => ['id' => 901, 'is_bot' => true, 'username' => 'HUMOcard_bot']]); ok('soxta bot', invoice($i['id'])['status'] === 'pending');
bank('B10', humo($i['amount'], $l4($i)), ['x' => ['forward_origin' => []]]); ok('forward', invoice($i['id'])['status'] === 'pending');
bank('B10', humo($i['amount'], $l4($i), "💸 To'lov", '➖')); ok('chiqim to\'lov emas', invoice($i['id'])['status'] === 'pending');
bank('B11', humo($i['amount'], $l4($i))); ok('boshqa egasi', invoice($i['id'])['status'] === 'pending');
bank('B10', humo($i['amount'] - 5, $l4($i))); ok('kam summa', invoice($i['id'])['status'] === 'pending');
bank('B10', humo($i['amount'], $l4($i)), ['id' => 7000]); $r = invoice($i['id']); ok('tasdiq', $r['status'] === 'paid' && $r['paid_amount'] == $i['amount']);
$cnt = val('SELECT COUNT(*) FROM notices'); bank('B10', humo($i['amount'], $l4($i)), ['id' => 7000]); ok('takror xabar', $cnt == val('SELECT COUNT(*) FROM notices'));
ok("to'lovchiga xabar", str_contains(texts(50), "To'lov qabul qilindi"));
// --- navbat: har 5 tadan keyin
q("UPDATE users SET rot_n=5 WHERE id=10"); q('UPDATE cards SET cur=0,run_n=0'); $seq = [];
for ($k = 0; $k < 16; $k++) { $i = $pay(20000); $seq[] = $l4($i); bank('B10', humo($i['amount'], $l4($i))); ok("navbat $k", invoice($i['id'])['status'] === 'paid'); }
$A = substr($c1, -4); $B = substr($c2, -4); $C = substr($c3, -4); ok('5-5-5-1', $seq === array_merge(array_fill(0, 5, $A), array_fill(0, 5, $B), array_fill(0, 5, $C), [$A]));
$z = $pay(5000, 'uzcard'); ok('uzcard alohida', $l4($z) === substr($uz1, -4));
// uzcard: avtomatik o'chiq -> admin
clr(); bank('B10', "🟢 Popolnenie\n➕ {$z['amount']},00 UZS\n💳 UZCARD ***" . $l4($z), ['from' => ['id' => 800, 'is_bot' => true, 'username' => 'CardXabarBot']]);
$c = row("SELECT * FROM claims WHERE invoice_id=? AND status='open'", [$z['id']]); ok('uzcard adminga', $c && str_contains(texts(10), 'ni qabul qilish')); cb(99, "ca:{$c['id']}:{$c['notice_id']}"); ok('begona qabul qila olmaydi', invoice($z['id'])['status'] === 'pending');
cb(10, "ca:{$c['id']}:{$c['notice_id']}"); ok('admin qabul', invoice($z['id'])['status'] === 'paid');
// kunlik chegara
q('UPDATE cards SET day_limit=1 WHERE owner=10 AND type=?', ['humo']); ok('chegara', $pay() === 'full'); q('UPDATE cards SET day_limit=0');
// 99 ta band
$s = []; q("UPDATE users SET rot='manual' WHERE id=10"); for ($k = 0; $k < 297; $k++) { $i = $pay(30000); $s[$i['card_id'] . ':' . $i['amount']] = 1; } ok('297 noyob', count($s) === 297); ok('298-band', $pay(30000) === 'full'); q("UPDATE invoices SET status='expired',hold=0 WHERE base=30000");
// --- vaqt tugashi, chek, chat
clr(); $i = $pay(10000); $fake_now += 11 * 60; tick(); ok('tugadi', invoice($i['id'])['status'] === 'expired' && str_contains(texts(50), 'qabul qilinmadi') && str_contains(texts(50), 'Chekni yuborish')); ok('summa hali band', invoice($i['id'])['hold'] == 1);
$short = 10000; bank('B10', humo($short, $l4($i), "🎉 To'ldirish", '➕', now() - 300)); cb(50, "pr:{$i['id']}"); clr(); msg(50, '', ['photo' => [['file_id' => 'F1']]]);
$c = row("SELECT * FROM claims WHERE invoice_id=? AND status='open'", [$i['id']]); ok('chek adminga, tushum topildi', $c && in_array('sendPhoto', array_column($sent, 0)) && str_contains(texts(10), "10 000 so'm"));
clr(); cb(10, "cc:{$c['id']}"); msg(10, 'Salom'); ok('chat adminâmijoz', str_contains(texts(50), 'Salom')); msg(50, 'Rahmat'); ok('chat mijozâadmin', str_contains(texts(10), 'Rahmat')); msg(10, '/stop');
$nid = val('SELECT id FROM notices WHERE amount=? AND invoice_id=0 ORDER BY id DESC', [$short * 100]); cb(10, "ca:{$c['id']}:$nid"); ok('haqiqiy summa', invoice($i['id'])['status'] === 'paid' && invoice($i['id'])['paid_amount'] == 10000);
// bitta tushum ikki marta ishlamaydi
$i = $pay(10000); $fake_now += 660; tick(); openClaim($i); $c = row("SELECT * FROM claims WHERE invoice_id=?", [$i['id']]); cb(10, "ca:{$c['id']}:$nid"); ok('ishlatilgan tushum', invoice($i['id'])['status'] === 'expired'); cb(10, "cr:{$c['id']}"); clr(); msg(10, 'soxta'); ok('rad', val('SELECT status FROM claims WHERE id=?', [$c['id']]) === 'rejected' && str_contains(texts(50), 'rad etildi'));
// kech tushgan / vaqtida tushib kech kelgan xabar
$i = $pay(12000); $t = now() + 300; $fake_now += 700; tick(); bank('B10', humo($i['amount'], $l4($i), "🎉 To'ldirish", '➕', $t)); ok('vaqtida tushgan, xabar kechikkan', invoice($i['id'])['status'] === 'paid');
$i = $pay(12000); $fake_now += 900; tick(); clr(); bank('B10', humo($i['amount'], $l4($i))); ok('kech tushgan adminga', invoice($i['id'])['status'] === 'expired' && str_contains(texts(10), 'kech tushdi'));
$fake_now += 960; clr(); tick(); ok('eslatma', str_contains(texts(10), 'javob kutyapti')); $fake_now += 3700; tick(); ok('summa bo\'shadi', invoice($i['id'])['hold'] == 0);
// uzilish
clr(); $i = $pay(); onUpdate(['business_connection' => ['id' => 'B10', 'user' => U(10), 'is_enabled' => false]]); ok('uzildi', str_contains(texts(10), 'uzildi') && $pay() === 'offline'); $fake_now += 660; tick(); ok('kechikmoqda xabari', str_contains(texts(50), 'kechikmoqda')); onUpdate(['business_connection' => ['id' => 'B10', 'user' => U(10), 'is_enabled' => true]]);
// --- do'kon va webhook
cb(10, 'shop+'); msg(10, "Do'kon"); msg(10, 'a.uz'); $sh = row('SELECT * FROM shops WHERE owner=10'); q("UPDATE shops SET hook='https://a.uz/h' WHERE id=?", [$sh['id']]);
$hook_code = 500; $i = $pay(15000, 'humo', 0, ['shop_id' => $sh['id']]); bank('B10', humo($i['amount'], $l4($i))); ok('webhook 1', count($hooks) === 1 && json_decode($hooks[0]['body'], true)['exact'] === true); $hook_code = 200; $fake_now += 61; tick(); ok('webhook qayta', count($hooks) === 2); $fake_now += 600; tick(); ok('webhook tamom', count($hooks) === 2);
ok('ichki manzil rad', !publicHost('https://127.0.0.1/x') && !publicHost('https://10.0.0.5/') && !publicHost('http://8.8.8.8/') && !publicHost('https://169.254.169.254/') && (bool)publicHost('https://8.8.8.8/'));
// --- tarif
$fake_now += 8 * DAY; ok('sinov tugadi', closedReason(10) === 'plan'); clr(); tick(); ok('tarif xabari', str_contains(texts(10), "15 000 so'm"));
$buy = function ($id, $w = 'full') { cb($id, "buy:$w"); $i = row("SELECT * FROM invoices WHERE kind='sub' AND payer=? ORDER BY id DESC", [$id]); $i = startPay((int)$i['id'], 'humo'); bank('B1', humo($i['amount'], $GLOBALS['l4']($i))); return $i; };
$i = $buy(10); ok('birinchi oy 15000', $i['base'] == 15000 && user(10)['plan'] === 'intro' && (int)user(10)['until'] === now() + 30 * DAY);
$fake_now += 25 * DAY; $i = $buy(10); ok('2-oy 39000', $i['base'] == 39000 && user(10)['plan'] === 'full');
foreach ([10e6 => 39000, 10e6 + 1 => 50000, 20e6 + 1 => 100000, 30e6 + 1 => 150000, 40e6 + 1 => 200000] as $s => $p) ok("tarif $s", tierPrice((int)$s) === $p);
// referal
reg(20, [mk(200)]); foreach ([21, 22, 23, 24, 25, 26] as $r) { reg($r, [mk($r * 10)], 20); extendPlan($r, 'intro', 30); } ok('intro hisoblanmaydi', refInfo(20)['pct'] === 0 && refInfo(20)['all'] === 6); extendPlan(21, 'full', 30); extendPlan(22, 'mini', 30); ok('10+5', refInfo(20)['pct'] === 15); foreach ([22, 23, 24, 25, 26] as $r) extendPlan($r, 'full', 30); ok('chegara 50', refInfo(20)['pct'] === 50); q('UPDATE users SET intro_used=1 WHERE id=20'); ok('50% narx', quote(user(20), 'full')[1] === 19500);
// mini
reg(30, [mk(300)]); $buy(30, 'mini'); ok('mini', user(30)['plan'] === 'mini' && closedReason(30, 'order') === 'mini' && closedReason(30, 'chan') === null);
// --- kanal
onUpdate(['my_chat_member' => ['chat' => ['id' => -100, 'type' => 'channel', 'title' => 'Kurs'], 'from' => U(30), 'new_chat_member' => ['status' => 'administrator']]]); $ch = row('SELECT * FROM channels WHERE chat_id=-100'); cb(30, "chp:{$ch['id']}"); cb(30, "e_pl:{$ch['id']}:d30"); msg(30, '20 ming'); cb(30, "e_pl:{$ch['id']}:d90"); msg(30, '50 000'); cb(30, "cha:{$ch['id']}"); $ch = row('SELECT * FROM channels WHERE chat_id=-100'); ok('kanal yoqildi', $ch['active'] == 1 && count(json_decode($ch['plans'], true)) === 2);
msg(60, "/start c_{$ch['id']}"); cb(60, "cb:{$ch['id']}:0"); $i = row("SELECT * FROM invoices WHERE kind='chan' AND payer=60"); cb(60, "pt:{$i['id']}:humo"); $i = invoice($i['id']); clr(); bank('B30', humo($i['amount'], $l4($i))); ok('obuna', memberOk(row('SELECT * FROM members WHERE uid=60')) && str_contains(texts(60), '+abc'));
$jr = fn($id) => onUpdate(['chat_join_request' => ['chat' => ['id' => -100], 'from' => U($id), 'invite_link' => ['invite_link' => 'https://t.me/+abc']]]); clr(); $jr(60); $jr(61); ok('faqat to\'lagan kiradi', array_column($sent, 0) === ['approveChatJoinRequest', 'declineChatJoinRequest']);
$fake_now += 28 * DAY; clr(); tick(); ok('3 kun oldin', str_contains(texts(60), 'tugaydi')); $fake_now += 3 * DAY; clr(); tick(); ok('chiqarildi', in_array('banChatMember', array_column($sent, 0)) && in_array('unbanChatMember', array_column($sent, 0)));
// --- guruh: yozish pullik
extendPlan(10, 'full', 90); onUpdate(['my_chat_member' => ['chat' => ['id' => -200, 'type' => 'supergroup', 'title' => 'Elon'], 'from' => U(10), 'new_chat_member' => ['status' => 'administrator']]]); $g = row('SELECT * FROM channels WHERE chat_id=-200'); cb(10, "chm:{$g['id']}"); cb(10, "chp:{$g['id']}"); cb(10, "e_pl:{$g['id']}:p1"); msg(10, '10000'); cb(10, "e_pl:{$g['id']}:d30"); msg(10, "30000 so'm"); cb(10, "cha:{$g['id']}");
$gm = function ($id) { static $k = 0; onUpdate(['message' => ['message_id' => ++$k, 'from' => U($id), 'chat' => ['id' => -200, 'type' => 'supergroup'], 'text' => 'e']]); }; clr(); $gm(70); ok('to\'lamagan o\'chadi', in_array('deleteMessage', array_column($sent, 0))); grantMember((int)$g['id'], 70, 0, 2); clr(); $gm(70); $gm(70); ok('2 e\'lon', !in_array('deleteMessage', array_column($sent, 0))); $gm(70); ok('3-si o\'chadi', in_array('deleteMessage', array_column($sent, 0)));
// yordamchi, hisobot, zaxira, CSV, admin
cb(10, 'staff+'); msg(12, '/start s_' . user(10)['staff_code']); ok('yordamchi', inTeam(12, 10)); $i = $pay(); $fake_now += 660; tick(); clr(); sendClaim((int)openClaim($i)['id']); ok('yordamchiga boradi', texts(12) !== '');
$fake_now = mktime(22, 5, 0, (int)date('n', $fake_now), (int)date('j', $fake_now), (int)date('Y', $fake_now)); $i = $pay(); bank('B10', humo($i['amount'], $l4($i))); clr(); tick(); tick(); ok('hisobot 1 marta', substr_count(texts(10), 'Bugungi hisobot') === 1); ok('zaxira', count(glob("$d/backups/*.sqlite")) >= 1 && count(glob("$d/backups/*.sqlite")) <= 7);
foreach ([10, 1] as $x) foreach (array_merge(...MENU) as $m) msg($x, $m); msg(1, '👑 Admin'); foreach (['price', 'off', 'sample', 'uz', 'find', 'cast'] as $a) cb(1, "adm:$a"); msg(1, 'Yangilik <b>'); cb(1, 'adm:castgo'); clr(); tick(); ok('hammaga', str_contains(texts(20), 'Yangilik &lt;b&gt;')); cb(10, 'adm:uz'); ok('oddiy odam admin emas', setting('uzcard_auto') === '1'); foreach (['cards', 'rot', 'test', 'csv', 'card:2', 'report', 'link+'] as $x) cb(10, $x); cb(10, 'link+'); msg(10, 'Futbolka'); msg(10, 'qimmat'); msg(10, '120 ming'); ok('havola', (bool)row('SELECT 1 FROM links WHERE owner=10 AND amount=120000'));
msg(88, '/start'); foreach (array_merge([''], array_keys(helpTopics())) as $x) { clr(); cb(88, "h:$x"); ok("yordam88 $x", in_array('editMessageText', array_column($sent, 0))); ok('shart kerak', $x === '' || str_contains(texts(88), 'Roziman')); clr(); cb(10, "h:$x"); ok("yordam $x", in_array('editMessageText', array_column($sent, 0)) && mb_strlen(strip_tags($sent[0][1]['text'])) < 620);
    foreach ($sent[0][1]['reply_markup']['inline_keyboard'] as $r) foreach ($r as $y) if (isset($y['callback_data'])) { ok('64 bayt', strlen($y['callback_data']) <= 64); if ($y['callback_data'] !== 'h:') { clr(); cb(10, $y['callback_data']); ok("tugma {$y['callback_data']}", count($sent) >= 2 || !empty($sent[0][1]['text'])); } } }
foreach (['120000' => 120000, '120 000' => 120000, "120.000 so'm" => 120000, '120 ming' => 120000, '1,5 mln' => 1500000, '15k' => 15000, 'abc' => 0, '12 dona' => 0, '-5' => 0] as $x => $y) ok("summa $x", readSum((string)$x) === $y);
cb(10, 'link+'); msg(10, 'Xayriya'); clr(); cb(10, 'e_free'); ok('erkin summa', (bool)row("SELECT 1 FROM links WHERE title='Xayriya' AND amount=0")); cb(10, 'e_once:' . lastId());
msg(90, '/start'); cb(90, 'terms'); cb(90, 'card+'); clr(); msg(90, '9860 1234'); ok('8 ta raqam', str_contains(texts(90), '<b>8</b>')); clr(); msg(90, '9860123456789012'); ok('luhn', str_contains(texts(90), 'xato')); msg(90, chunk_split(mk(5, '6262'), 4, ' ')); ok('tur soraladi', user(90)['state'] === 'e_type'); cb(90, 'e_type:uzcard'); clr(); msg(90, 'Ali V'); ok('karta 6262', val('SELECT type FROM cards WHERE owner=90') === 'uzcard' && val('SELECT holder FROM cards WHERE owner=90') === 'ALI V' && str_contains(texts(90), 'bepul sinov')); cb(90, 'card+'); msg(90, mk(901)); cb(90, 'e_hold'); ok('ism eslab qolindi', val('SELECT COUNT(*) FROM cards WHERE owner=90') == 2); cb(90, 'card+'); cb(90, 'x'); ok('bekor', user(90)['state'] === '');
ok('xato jurnali bo\'sh', !is_file("$d/error.log") || !trim(file_get_contents("$d/error.log"))); if (is_file("$d/error.log")) echo file_get_contents("$d/error.log");
echo ($total - $bad) . "/$total\n"; exit($bad ? 1 : 0);
