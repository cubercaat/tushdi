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
function mini($id, $a, $d = []) { try { return miniApi(touch_user(U($id)), $a, $d); } catch (MiniErr $e) { return ['error' => $e->getMessage()]; } }
function bad($r, $w = '') { return isset($r['error']) && ($w === '' || str_contains($r['error'], $w)); }
function reg($id, $cards, $ref = 0) { msg($id, '/start' . ($ref ? " r_$ref" : '')); mini($id, 'terms'); onUpdate(['business_connection' => ['id' => "B$id", 'user' => U($id), 'is_enabled' => true]]); foreach ($cards as $c) mini($id, 'card_add', ['number' => $c, 'holder' => 'ali v']); }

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
ok('ism katta harf', val('SELECT holder FROM cards WHERE owner=10') === 'ALI V');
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
$c = row("SELECT * FROM claims WHERE invoice_id=? AND status='open'", [$z['id']]); ok('uzcard adminga', $c && str_contains(texts(10), "app.php?go=claim{$c['id']}") && !str_contains(texts(10), 'callback_data')); ok('begona rad', bad(mini(99, 'claim_ok', ['id' => $c['id'], 'nid' => $c['notice_id']])) && bad(mini(99, 'claim', ['id' => $c['id']])) && bad(mini(99, 'claim_manual', ['id' => $c['id'], 'sum' => 5]))); ok('begona qabul qila olmaydi', invoice($z['id'])['status'] === 'pending');
$v = mini(10, 'claim', ['id' => $c['id']]); ok('tushum korinadi', $v['money'][0]['sum'] == $z['amount']); mini(10, 'claim_ok', ['id' => $c['id'], 'nid' => $c['notice_id']]); ok('admin qabul', invoice($z['id'])['status'] === 'paid');
// kunlik chegara
q('UPDATE cards SET day_limit=1 WHERE owner=10 AND type=?', ['humo']); ok('chegara', $pay() === 'full'); q('UPDATE cards SET day_limit=0');
// 99 ta band
$s = []; q("UPDATE users SET rot='manual' WHERE id=10"); for ($k = 0; $k < 297; $k++) { $i = $pay(30000); $s[$i['card_id'] . ':' . $i['amount']] = 1; } ok('297 noyob', count($s) === 297); ok('298-band', $pay(30000) === 'full'); q("UPDATE invoices SET status='expired',hold=0 WHERE base=30000");
// --- vaqt tugashi, chek, chat
clr(); $i = $pay(10000); $fake_now += 11 * 60; tick(); ok('tugadi', invoice($i['id'])['status'] === 'expired' && str_contains(texts(50), 'qabul qilinmadi') && str_contains(texts(50), 'Chek yuborish') && str_contains(texts(50), '?p=' . $i['token'])); ok('summa hali band', invoice($i['id'])['hold'] == 1);
$short = 10000; bank('B10', humo($short, $l4($i), "🎉 To'ldirish", '➕', now() - 300)); clr(); msg(50, '', ['photo' => [['file_id' => 'F1']]]);
$c = row("SELECT * FROM claims WHERE invoice_id=? AND status='open'", [$i['id']]); ok('chek adminga, tushum topildi', $c && in_array('sendPhoto', array_column($sent, 0)) && str_contains(texts(10), "10 000 so'm"));
clr(); mini(10, 'claim_msg', ['id' => $c['id'], 'text' => 'Salom']); ok('chat adminâmijoz', str_contains(texts(50), 'Salom')); chatAdd($c, 'payer', 'Rahmat'); ok('chat mijozâadmin', str_contains(texts(10), 'Rahmat')); ok('chat ilovada', count(mini(10, 'claim', ['id' => $c['id']])['chat']) === 3); ok('bosh chat xabari', bad(mini(10, 'claim_msg', ['id' => $c['id'], 'text' => ' '])));
$nid = val('SELECT id FROM notices WHERE amount=? AND invoice_id=0 ORDER BY id DESC', [$short * 100]); mini(10, 'claim_ok', ['id' => $c['id'], 'nid' => $nid]); ok('haqiqiy summa', invoice($i['id'])['status'] === 'paid' && invoice($i['id'])['paid_amount'] == 10000);
// bitta tushum ikki marta ishlamaydi
$i = $pay(10000); $fake_now += 660; tick(); openClaim($i); $c = row("SELECT * FROM claims WHERE invoice_id=?", [$i['id']]); ok('ishlatilgan xato', bad(mini(10, 'claim_ok', ['id' => $c['id'], 'nid' => $nid]), 'ishlatilgan') && bad(mini(10, 'claim_ok', ['id' => $c['id'], 'nid' => 0]))); ok('ishlatilgan tushum', invoice($i['id'])['status'] === 'expired'); clr(); mini(10, 'claim_no', ['id' => $c['id'], 'why' => 'soxta']); ok('rad', val('SELECT status FROM claims WHERE id=?', [$c['id']]) === 'rejected' && str_contains(texts(50), 'rad etildi'));
// kech tushgan / vaqtida tushib kech kelgan xabar
$i = $pay(12000); $t = now() + 300; $fake_now += 700; tick(); bank('B10', humo($i['amount'], $l4($i), "🎉 To'ldirish", '➕', $t)); ok('vaqtida tushgan, xabar kechikkan', invoice($i['id'])['status'] === 'paid');
$i = $pay(12000); $fake_now += 900; tick(); clr(); bank('B10', humo($i['amount'], $l4($i))); ok('kech tushgan adminga', invoice($i['id'])['status'] === 'expired' && str_contains(texts(10), 'kech tushdi'));
$fake_now += 960; clr(); tick(); ok('eslatma', str_contains(texts(10), 'javob kutyapti')); $fake_now += 3700; tick(); ok('summa bo\'shadi', invoice($i['id'])['hold'] == 0);
// uzilish
clr(); $i = $pay(); onUpdate(['business_connection' => ['id' => 'B10', 'user' => U(10), 'is_enabled' => false]]); ok('uzildi', str_contains(texts(10), 'uzildi') && $pay() === 'offline'); $fake_now += 660; tick(); ok('kechikmoqda xabari', str_contains(texts(50), 'kechikmoqda')); onUpdate(['business_connection' => ['id' => 'B10', 'user' => U(10), 'is_enabled' => true]]);
// --- do'kon va webhook
$sk = mini(10, 'shop_add', ['title' => "Do'kon", 'site' => 'a.uz']); ok('kalit', val('SELECT api_hash FROM shops WHERE owner=10') === hash('sha256', $sk['key'])); ok('begona dokon', bad(mini(11, 'shop_key', ['id' => 1])) || !user(11)['terms']); ok('ichki manzil', bad(mini(10, 'shop_hook', ['id' => val('SELECT id FROM shops WHERE owner=10'), 'url' => 'https://127.0.0.1/x']))); $sh = row('SELECT * FROM shops WHERE owner=10'); q("UPDATE shops SET hook='https://a.uz/h' WHERE id=?", [$sh['id']]);
$hook_code = 500; $i = $pay(15000, 'humo', 0, ['shop_id' => $sh['id']]); bank('B10', humo($i['amount'], $l4($i))); ok('webhook 1', count($hooks) === 1 && json_decode($hooks[0]['body'], true)['exact'] === true); $hook_code = 200; $fake_now += 61; tick(); ok('webhook qayta', count($hooks) === 2); $fake_now += 600; tick(); ok('webhook tamom', count($hooks) === 2);
ok('ichki manzil rad', !publicHost('https://127.0.0.1/x') && !publicHost('https://10.0.0.5/') && !publicHost('http://8.8.8.8/') && !publicHost('https://169.254.169.254/') && (bool)publicHost('https://8.8.8.8/'));
// --- tarif
$fake_now += 8 * DAY; ok('sinov tugadi', closedReason(10) === 'plan'); clr(); tick(); ok('tarif xabari', str_contains(texts(10), "15 000 so'm"));
$buy = function ($id, $w = 'full') { mini($id, 'buy', ['want' => $w]); $i = row("SELECT * FROM invoices WHERE kind='sub' AND payer=? ORDER BY id DESC", [$id]); $i = startPay((int)$i['id'], 'humo'); bank('B1', humo($i['amount'], $GLOBALS['l4']($i))); return $i; };
$i = $buy(10); ok('birinchi oy 15000', $i['base'] == 15000 && user(10)['plan'] === 'intro' && (int)user(10)['until'] === now() + 30 * DAY);
$fake_now += 25 * DAY; $i = $buy(10); ok('2-oy 39000', $i['base'] == 39000 && user(10)['plan'] === 'full');
foreach ([10e6 => 39000, 10e6 + 1 => 50000, 20e6 + 1 => 100000, 30e6 + 1 => 150000, 40e6 + 1 => 200000] as $s => $p) ok("tarif $s", tierPrice((int)$s) === $p);
// referal
reg(20, [mk(200)]); foreach ([21, 22, 23, 24, 25, 26] as $r) { reg($r, [mk($r * 10)], 20); extendPlan($r, 'intro', 30); } ok('intro hisoblanmaydi', refInfo(20)['pct'] === 0 && refInfo(20)['all'] === 6); extendPlan(21, 'full', 30); extendPlan(22, 'mini', 30); ok('10+5', refInfo(20)['pct'] === 15); foreach ([22, 23, 24, 25, 26] as $r) extendPlan($r, 'full', 30); ok('chegara 50', refInfo(20)['pct'] === 50); q('UPDATE users SET intro_used=1 WHERE id=20'); ok('50% narx', quote(user(20), 'full')[1] === 19500);
// mini
reg(30, [mk(300)]); $buy(30, 'mini'); ok('mini', user(30)['plan'] === 'mini' && closedReason(30, 'order') === 'mini' && closedReason(30, 'chan') === null);
// --- kanal
onUpdate(['my_chat_member' => ['chat' => ['id' => -100, 'type' => 'channel', 'title' => 'Kurs'], 'from' => U(30), 'new_chat_member' => ['status' => 'administrator']]]); $ch = row('SELECT * FROM channels WHERE chat_id=-100'); ok('narxsiz yoqilmaydi', bad(mini(30, 'chan_on', ['id' => $ch['id']]))); mini(30, 'chan_plan', ['id' => $ch['id'], 'n' => 30, 'sum' => 20000]); mini(30, 'chan_plan', ['id' => $ch['id'], 'n' => 90, 'sum' => 50000]); ok('elon kanalda emas', bad(mini(30, 'chan_plan', ['id' => $ch['id'], 'unit' => 'posts', 'n' => 1, 'sum' => 5000]))); mini(30, 'chan_on', ['id' => $ch['id']]); ok('begona kanal', bad(mini(10, 'chan_on', ['id' => $ch['id']]))); $ch = row('SELECT * FROM channels WHERE chat_id=-100'); ok('kanal yoqildi', $ch['active'] == 1 && count(json_decode($ch['plans'], true)) === 2);
msg(60, "/start c_{$ch['id']}"); ok('taklif', str_contains(texts(60), "go=offer{$ch['id']}") && count(mini(60, 'offer', ['id' => $ch['id']])['plans']) === 2); $r = mini(60, 'offer_buy', ['id' => $ch['id'], 'i' => 0]); ok('xarid url', str_contains($r['url'], '?p=')); ok('xaridor kabinetsiz', bad(mini(60, 'cards'))); $i = row("SELECT * FROM invoices WHERE kind='chan' AND payer=60"); startPay((int)$i['id'], 'humo'); $i = invoice($i['id']); clr(); bank('B30', humo($i['amount'], $l4($i))); ok('obuna', memberOk(row('SELECT * FROM members WHERE uid=60')) && str_contains(texts(60), '+abc'));
$jr = fn($id) => onUpdate(['chat_join_request' => ['chat' => ['id' => -100], 'from' => U($id), 'invite_link' => ['invite_link' => 'https://t.me/+abc']]]); clr(); $jr(60); $jr(61); ok('faqat to\'lagan kiradi', array_column($sent, 0) === ['approveChatJoinRequest', 'declineChatJoinRequest']);
$fake_now += 28 * DAY; clr(); tick(); ok('3 kun oldin', str_contains(texts(60), 'tugaydi')); $fake_now += 3 * DAY; clr(); tick(); ok('chiqarildi', in_array('banChatMember', array_column($sent, 0)) && in_array('unbanChatMember', array_column($sent, 0)));
// --- guruh: yozish pullik
extendPlan(10, 'full', 90); onUpdate(['my_chat_member' => ['chat' => ['id' => -200, 'type' => 'supergroup', 'title' => 'Elon'], 'from' => U(10), 'new_chat_member' => ['status' => 'administrator']]]); $g = row('SELECT * FROM channels WHERE chat_id=-200'); mini(10, 'chan_mode', ['id' => $g['id']]); mini(10, 'chan_plan', ['id' => $g['id'], 'unit' => 'posts', 'n' => 1, 'sum' => 10000]); mini(10, 'chan_plan', ['id' => $g['id'], 'n' => 30, 'sum' => 30000]); mini(10, 'chan_on', ['id' => $g['id']]);
$gm = function ($id) { static $k = 0; onUpdate(['message' => ['message_id' => ++$k, 'from' => U($id), 'chat' => ['id' => -200, 'type' => 'supergroup'], 'text' => 'e']]); }; clr(); $gm(70); ok('to\'lamagan o\'chadi', in_array('deleteMessage', array_column($sent, 0))); grantMember((int)$g['id'], 70, 0, 2); clr(); $gm(70); $gm(70); ok('2 e\'lon', !in_array('deleteMessage', array_column($sent, 0))); $gm(70); ok('3-si o\'chadi', in_array('deleteMessage', array_column($sent, 0)));
// yordamchi, hisobot, zaxira, CSV, admin
mini(10, 'staff_add'); msg(12, '/start s_' . user(10)['staff_code']); ok('yordamchi', inTeam(12, 10)); $i = $pay(); $fake_now += 660; tick(); clr(); sendClaim((int)openClaim($i)['id']); ok('yordamchiga boradi', texts(12) !== ''); ok('yordamchi royxati', count(mini(12, 'claims')['list']) >= 1); ok('yordamchi kartani kormaydi', bad(mini(12, 'cards')));
$fake_now = mktime(22, 5, 0, (int)date('n', $fake_now), (int)date('j', $fake_now), (int)date('Y', $fake_now)); $i = $pay(); bank('B10', humo($i['amount'], $l4($i))); clr(); tick(); tick(); ok('hisobot 1 marta', substr_count(texts(10), 'Bugungi hisobot') === 1); ok('zaxira', count(glob("$d/backups/*.sqlite")) >= 1 && count(glob("$d/backups/*.sqlite")) <= 7);
foreach (['boot', 'home', 'pays', 'cards', 'links', 'shops', 'chans', 'claims', 'plan', 'ref', 'set', 'help'] as $x) ok("ekran $x", !bad(mini(10, $x)) && json_encode(mini(10, $x)) !== false);
foreach (['adm', 'adm_uz', 'adm_cast', 'adm_gift', 'adm_block', 'adm_price', 'adm_find', 'adm_samples', 'adm_user'] as $x) ok("oddiy odam $x", bad(mini(10, $x, ['id' => 10, 'text' => 'x', 'q' => 'U']), "Ruxsat"));
$z0 = setting('uzcard_auto'); mini(1, 'adm_uz'); ok('uz almashdi', setting('uzcard_auto') !== $z0); ok('adm', mini(1, 'adm')['users'] > 5 && count(mini(1, 'adm')['prices']) === 7); ok('qidiruv', mini(1, 'adm_find', ['q' => '10'])['list'][0]['id'] == 10 || count(mini(1, 'adm_find', ['q' => '10'])['list']) > 1);
mini(1, 'adm_cast', ['text' => 'Yangilik <b>']); ok('ikki marta emas', bad(mini(1, 'adm_cast', ['text' => 'y']))); clr(); tick(); ok('hammaga', str_contains(texts(20), 'Yangilik &lt;b&gt;'));
ok('oz blok', bad(mini(1, 'adm_block', ['id' => 1]))); mini(1, 'adm_block', ['id' => 26]); ok('bloklangan', bad(mini(26, 'home'), 'bloklangan')); mini(1, 'adm_price', ['p' => [15000, 15000, 39000, 50000, 100000, 150000, 200000]]); ok('narx xato', bad(mini(1, 'adm_price', ['p' => [1, 2]])));
// mini app: qiymat tekshiruvlari
$r = mini(10, 'link_add', ['title' => 'Futbolka', 'sum' => 120000, 'once' => 1]); ok('havola', $r['link']['sum'] === 120000 && $r['link']['multi'] === 0); ok('arzon', bad(mini(10, 'link_add', ['title' => 'a', 'sum' => 5]))); ok('nomsiz', bad(mini(10, 'link_add', ['sum' => 5000]))); ok('erkin', mini(10, 'link_add', ['title' => 'Xayriya', 'free' => 1])['link']['sum'] === 0); mini(20, 'link_del', ['id' => $r['link']['id']]); ok('begona havola ochmaydi', val('SELECT active FROM links WHERE id=?', [$r['link']['id']]) == 1);
mini(90, 'terms'); ok('8 ta raqam', bad(mini(90, 'card_add', ['number' => '9860 1234', 'holder' => 'A']), '8 ta')); ok('luhn', bad(mini(90, 'card_add', ['number' => '9860123456789012', 'holder' => 'A']), 'xato')); ok('tur soraladi', bad(mini(90, 'card_add', ['number' => mk(5, '6262'), 'holder' => 'A']), 'Humo yoki')); ok('sinov', mini(90, 'card_add', ['number' => mk(5, '6262'), 'type' => 'uzcard', 'holder' => 'Ali V'])['trial'] === true); ok('dup', bad(mini(90, 'card_add', ['number' => mk(5, '6262'), 'type' => 'uzcard', 'holder' => 'Ali V']), 'allaqachon')); ok('raqam ism', bad(mini(90, 'card_add', ['number' => mk(6), 'holder' => '9860 1234'])));
$cd = val('SELECT id FROM cards WHERE owner=90'); foreach (['card_cur', 'card_on', 'card_limit', 'card_del'] as $x) ok("begona $x", bad(mini(20, $x, ['id' => $cd]))); mini(90, 'card_limit', ['id' => $cd, 'sum' => 700]); ok('limit', val('SELECT day_limit FROM cards WHERE id=?', [$cd]) == 700); ok('rot', bad(mini(90, 'rot', ['m' => 'count', 'n' => 0])) && !bad(mini(90, 'rot', ['m' => 'sum', 'n' => 500000]))); ok('kutish', bad(mini(90, 'set_wait', ['n' => 99]))); ok('nomalum', bad(mini(90, 'zzz')));
$n0 = val('SELECT COUNT(*) FROM invoices'); $r = mini(10, 'test'); ok('sinov tolovi', !bad($r) && val('SELECT COUNT(*) FROM invoices') == $n0 + 1); ok('ulanmagan', bad(mini(90, 'test'), 'ulang')); $h = mini(10, 'home'); ok('bugun', count($h['bars']) === 7 && $h['bars'][6]['s'] === $h['today']['s']);
// imzo
$sign = function ($u, $t = null, $tok = '1:x') { $p = ['auth_date' => (string)($t ?? now()), 'query_id' => 'AA+b', 'signature' => 'zz', 'user' => json_encode($u, JSON_UNESCAPED_UNICODE)]; ksort($p); $s = implode("\n", array_map(fn($k, $v) => "$k=$v", array_keys($p), $p)); return http_build_query($p + ['hash' => hash_hmac('sha256', $s, hash_hmac('sha256', $tok, 'WebAppData', true))]); };
$g = $sign(['id' => 10, 'first_name' => "O'g & <b>"]); ok('imzo', miniAuth($g)['id'] === 10); ok('eski', miniAuth($sign(['id' => 10], now() - 90000)) === null); ok('begona token', miniAuth($sign(['id' => 1], null, '2:y')) === null); ok('almashtirilgan id', miniAuth(str_replace('%22id%22%3A10', '%22id%22%3A1', $g)) === null); foreach (['', 'hash=1', 'user=1&auth_date=1&hash[]=1', 'user[]=1&auth_date=9&hash=a'] as $x) ok("buzuq $x", miniAuth($x) === null);
// bot: faqat bitta ilova tugmasi, eski tugmalar ham ilovaga olib boradi
foreach (['Menyu', '💳 Kartalarim', '/start'] as $x) { clr(); msg(10, $x); ok("bot $x", str_contains(texts(10), 'web_app') && !str_contains(texts(10), 'callback_data')); } clr(); cb(10, 'buy:full'); ok('eski tugma', str_contains(texts(10), 'go=plan')); clr(); msg(95, 'x'); ok('eski menyu olinadi', str_contains(json_encode($sent), 'remove_keyboard')); clr(); msg(95, 'y'); ok('bir marta', !str_contains(json_encode($sent), 'remove_keyboard'));
foreach (helpTopics() as $k => $t) { ok("yordam $k", mb_strlen(strip_tags($t[1])) < 620); foreach ($t[2] as $x) ok("yordam tugma $x[1]", in_array($x[1], ['connect', 'cards', 'links', 'shops', 'chans', 'claims', 'set', 'plan', 'ref'], true)); }
ok('menyu tugmasi', kv('menu') === '2');
// v2 kabinet: qidiruv, niqoblangan karta, havola holati, admin jadvallari, tutuq belgisi
$cs = json_encode(mini(10, 'cards')); ok('toliq raqam ketmaydi', !str_contains($cs, $c1) && !preg_match('/\d{8,}/', $cs) && str_contains(mini(10, 'cards')['list'][0]['number'], substr($c1, -4)));
q('UPDATE users SET biz_on=1,plan=\'full\',until=? WHERE id=10', [now() + 9 * DAY]); $lk = mini(10, 'link_add', ['title' => 'Soat 100%', 'sum' => 90000, 'descr' => 'Qora rang'])['link']; ok('tavsif', $lk['descr'] === 'Qora rang');
$i = startPay((int)newInvoice(10, 'link', 90000, ['title' => 'Soat 100%', 'meta' => ['link' => $lk['id']]])['id'], 'humo'); ok('ochildi', is_array($i)); markPaid((int)$i['id'], 0, (int)$i['amount']); $f = array_values(array_filter(mini(10, 'links')['list'], fn($x) => $x['id'] === $lk['id']))[0]; ok('havola holati', $f['n'] === 1 && $f['got'] == $i['amount']);
$z = fn($q, $f = '') => array_column(mini(10, 'pays', ['q' => $q, 'f' => $f])['list'], 'id'); ok('nom qidiruv', in_array((int)$i['id'], $z('soat 100%'), true)); ok('foiz belgisi', $z('%%%') === [] && $z('_') === []); ok('raqam qidiruv', $z('#' . $i['id']) === [(int)$i['id']] || in_array((int)$i['id'], $z('#' . $i['id']), true)); ok('summa qidiruv', in_array((int)$i['id'], $z(som($i['amount'])), true)); ok('inyeksiya', $z("' OR 1=1 --") === []); ok('begona korinmaydi', !in_array((int)$i['id'], array_column(mini(20, 'pays', ['q' => 'soat'])['list'], 'id'), true));
foreach (['adm_bars', 'adm_users', 'adm_pays'] as $x) { ok("ruxsat $x", bad(mini(10, $x), 'Ruxsat')); ok("admin $x", !bad(mini(1, $x))); } $b = mini(1, 'adm_bars'); ok('14 kun', count($b['bars']) === 14 && $b['paid'] > 0); ok('jadval', count(mini(1, 'adm_users', ['q' => 'U10'])['list']) === 1 && !bad(mini(1, 'adm_users', ['f' => 'paid']))); ok('admin qidiruv', mini(1, 'adm_pays', ['q' => (string)$i['id']])['list'][0]['owner'] === 10); ok('karta admin', !preg_match('/\d{16}/', json_encode(mini(1, 'adm_pays'))));
$sid = (int)val('SELECT id FROM shops WHERE owner=10'); ok('sir royxatda yoq', !str_contains(json_encode(mini(10, 'shops')), (string)val('SELECT secret FROM shops WHERE id=?', [$sid]))); ok('sir egasiga', strlen(mini(10, 'shop_secret', ['id' => $sid])['secret']) === 48 && bad(mini(20, 'shop_secret', ['id' => $sid]))); ok('azolar', count(mini(30, 'chan_members', ['id' => (int)$ch['id']])['list']) >= 1 && bad(mini(10, 'chan_members', ['id' => (int)$ch['id']])));
ok('uz', uz("to'lov, G'ani, ma'no, 'x' va so'm") === "to‘lov, G‘ani, ma’no, 'x' va so‘m");
ok('xato jurnali bo\'sh', !is_file("$d/error.log") || !trim(file_get_contents("$d/error.log"))); if (is_file("$d/error.log")) echo file_get_contents("$d/error.log");
echo ($total - $bad) . "/$total\n"; exit($bad ? 1 : 0);
