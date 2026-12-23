<?php
declare(strict_types=1);
// Tushdi — Telegram bot. Hamma boshqaruv Mini App'da (public/app.php), bot faqat xabar beradi va ilovani ochadi.
require_once __DIR__ . '/core.php';
require_once __DIR__ . '/extra.php';
require_once __DIR__ . '/help.php';
require_once __DIR__ . '/mini.php';

const RULES = ["Faqat o'z nomingizdagi kartalarni ulaysiz.", 'Qimor, firibgarlik, taqiqlangan tovar va xizmatlar uchun ishlatilmaydi.', "Pul to'g'ridan-to'g'ri kartangizga tushadi. Tushdi pulni saqlamaydi, o'tkazmaydi va qaytarib bermaydi.", "Soliq va ro'yxatdan o'tish majburiyatlari sizning zimmangizda.", 'Bot faqat siz ruxsat bergan chatlarni ko\'radi. HUMO va CardXabar xabarlaridan summa, vaqt va kartaning oxirgi 4 raqamini saqlaymiz.', "Tushdi HUMO, Uzcard yoki bank xizmati emas. Bank xabari kechiksa, tasdiq ham kechikadi.", "Firibgarlikni to'xtatish uchun Tushdi egasi hisobingiz, havolalaringiz va to'lovlar ro'yxatini ko'ra oladi. Qoida buzilsa, akkaunt bloklanadi."];

function onUpdate(array $u): void {
    if (isset($u['business_connection'])) bizConnection($u['business_connection']);
    elseif (isset($u['business_message'])) bizMessage($u['business_message']);
    elseif (isset($u['my_chat_member'])) botAdded($u['my_chat_member']);
    elseif (isset($u['chat_join_request'])) joinRequest($u['chat_join_request']);
    elseif (isset($u['callback_query'])) oldButton($u['callback_query']);
    elseif (isset($u['message'])) ($u['message']['chat']['type'] ?? '') === 'private' ? onMessage($u['message']) : groupMessage($u['message']);
}
function touch_user(array $f): array {
    $name = mb_substr(trim(($f['first_name'] ?? '') . ' ' . ($f['last_name'] ?? '')), 0, 80);
    q('INSERT INTO users(id,name,username,lang,created) VALUES(?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET name=excluded.name,username=excluded.username',
        [$f['id'], $name, $f['username'] ?? '', ($f['language_code'] ?? '') === 'ru' ? 'ru' : 'uz', now()]);
    return user((int)$f['id']);
}
/** Menyu tugmasi va buyruqlar: versiya o'zgarganda bir marta o'rnatiladi. */
function setupMenu(): void {
    if (kv('menu') === '2' || !allow('menu', 1, 300)) return;
    $ok = tg('setChatMenuButton', ['menu_button' => ['type' => 'web_app', 'text' => 'Ochish', 'web_app' => ['url' => appUrl()]]])['ok'];
    $ok = tg('setMyCommands', ['commands' => [['command' => 'start', 'description' => 'Ilovani ochish']]])['ok'] && $ok;
    if ($ok) kv('menu', '2');
}

// ---------------------------------------------------------------- Telegram Business ulanishi
function bizConnection(array $b): void {
    $uid = (int)$b['user']['id']; touch_user($b['user']);
    $on = !empty($b['is_enabled']);
    q('UPDATE users SET biz_id=?,biz_on=? WHERE id=?', [$b['id'], (int)$on, $uid]);
    if ($on) say($uid, "🔌 <b>Telegram ulandi ✅</b>", kb([[wa('📱 Davom etish')]]));
    else say($uid, "🔴 <b>Telegram ulanishi uzildi.</b>\nYangi to'lov ochilmaydi. Ochiq to'lovlarni bank ilovangizdan tekshiring va qayta ulang.", kb([[wa('🔌 Qayta ulash', 'connect')]]));
}
function sendConn(int $id): void { say($id, "🔌 <b>Telegramni ulash, 2 daqiqa</b>\n\n" . connSteps() . "\n\nUlansa, shu yerga «Telegram ulandi» deb yozaman.", kb([[wa('📱 Ulash sahifasi', 'connect')]])); }
function bizMessage(array $m): void {
    // Faqat bank botining o'zi yozgan, forward qilinmagan xabar
    $f = $m['from'] ?? []; $name = strtolower($f['username'] ?? '');
    if (empty($f['is_bot']) || !isset(BANK_BOTS[$name]) || (int)$f['id'] !== (int)$m['chat']['id'] || isset($m['forward_origin']) || isset($m['forward_date'])) return;
    $cid = (string)$m['business_connection_id'];
    $u = row('SELECT * FROM users WHERE biz_id=? AND biz_on=1', [$cid]);
    if (!$u) {
        $b = tg('getBusinessConnection', ['business_connection_id' => $cid])['result'] ?? null;
        if (!$b || empty($b['is_enabled'])) return;
        touch_user($b['user']); q('UPDATE users SET biz_id=?,biz_on=1 WHERE id=?', [$cid, $b['user']['id']]); $u = user((int)$b['user']['id']);
    }
    $text = (string)($m['text'] ?? $m['caption'] ?? '');
    if ((int)$u['id'] === admin()) { // format namunasi: faqat platforma egasining o'z xabarlari, 3 kun
        $s = json_decode(kv("sample:$name") ?? '[]', true); array_unshift($s, $text); kv("sample:$name", json_encode(array_slice($s, 0, 4), JSON_UNESCAPED_UNICODE), 3 * DAY);
    }
    bankNotice($u, BANK_BOTS[$name], $text, (int)$m['date'], "$cid:{$m['chat']['id']}:{$m['message_id']}");
}

// ---------------------------------------------------------------- xabarlar
function openApp(int $id, string $text = "Hammasi bitta ilovada 👇", string $go = ''): void { say($id, $text, kb([[wa('📱 Tushdi ilovasini ochish', $go)]])); }
/** Eski pastki tugmalarni ekrandan olib tashlaydi (bir marta). */
function dropKeyboard(int $id): void {
    if (kv("nokb$id") !== null) return;
    $m = (int)(tg('sendMessage', ['chat_id' => $id, 'text' => '…', 'reply_markup' => ['remove_keyboard' => true]])['result']['message_id'] ?? 0);
    if ($m) { tg('deleteMessage', ['chat_id' => $id, 'message_id' => $m]); kv("nokb$id", '1'); }
}
function onMessage(array $m): void {
    $u = touch_user($m['from']); $id = (int)$u['id']; $text = trim((string)($m['text'] ?? ''));
    if ($u['blocked'] && $id !== admin() && !preg_match('~^/start [pc]_~', $text)) { say($id, '⛔ Akkauntingiz bloklangan.'); return; }
    dropKeyboard($id);
    if (preg_match('~^/start(?:\s+(\S+))?$~', $text, $x)) { start($u, $x[1] ?? ''); return; }
    // To'lovchi chekni to'g'ridan-to'g'ri botga tashlasa ham adminga yetadi
    $file = isset($m['photo']) ? 'tg:' . end($m['photo'])['file_id'] . ':photo' : (isset($m['document']) ? 'tg:' . $m['document']['file_id'] . ':document' : '');
    $i = $file !== '' ? row("SELECT * FROM invoices WHERE payer=? AND card_id>0 AND status IN('pending','expired') AND started>? ORDER BY id DESC", [$id, now() - DAY]) : null;
    if ($i) {
        if (!allow("claim$id", 20, 600)) { say($id, tr($u['lang'], 'toomany')); return; }
        chatAdd(openClaim($i), 'payer', (string)($m['caption'] ?? ''), $file); say($id, tr($u['lang'], 'sent'), payKb($i, $u['lang'])); return;
    }
    openApp($id);
}
function start(array $u, string $arg): void {
    $id = (int)$u['id'];
    if (preg_match('/^p_([0-9a-f]{24})$/', $arg, $x)) { ($i = invByToken($x[1])) ? payView($u, $i) : say($id, tr($u['lang'], 'gone')); return; }
    if (preg_match('/^c_(\d+)$/', $arg, $x)) {
        $c = row("SELECT * FROM channels WHERE id=? AND active=1 AND plans<>'[]'", [(int)$x[1]]); if (!$c) { say($id, tr($u['lang'], 'gone')); return; }
        say($id, '📢 <b>' . h($c['title']) . '</b>', kb([[wa(tr($u['lang'], 'pickplan'), 'offer' . $c['id'])]])); return;
    }
    if (preg_match('/^r_(\d+)$/', $arg, $x) && !$u['terms'] && !$u['ref_by'] && (int)$x[1] !== $id && user((int)$x[1])) q('UPDATE users SET ref_by=? WHERE id=?', [$x[1], $id]);
    if (preg_match('/^s_([0-9a-f]{16})$/', $arg, $x)) {
        $o = row("SELECT * FROM users WHERE staff_code=? AND staff_code<>''", [$x[1]]);
        if (!$o || (int)$o['id'] === $id) { say($id, 'Havola eskirgan.'); return; }
        q('INSERT OR IGNORE INTO staff(owner,uid) VALUES(?,?)', [$o['id'], $id]); q("UPDATE users SET staff_code='' WHERE id=?", [$o['id']]);
        openApp($id, "🤝 Siz «" . h($o['name']) . "» uchun yordamchi admin bo'ldingiz. Murojaatlar shu yerga keladi.", 'claims'); say((int)$o['id'], "🤝 " . h($u['name']) . " yordamchi admin bo'ldi."); return;
    }
    openApp($id, $u['terms'] ? "👋 <b>Tushdi</b>\nKartalar, to'lovlar va sozlamalar ilova ichida." : "👋 <b>Tushdi</b> — kartangizga pul tushishi bilan to'lovni o'zi tasdiqlaydi.\n\n✅ Telegram kodi va parol so'ralmaydi\n✅ Pul to'g'ridan-to'g'ri o'z kartangizga\n✅ " . setting('trial_days') . " kun bepul");
}
/** Mini App'dan oldingi xabarlardagi tugmalar: endi ilovaning kerakli joyini ochadi. */
function oldButton(array $cb): void {
    tg('answerCallbackQuery', ['callback_query_id' => $cb['id']]);
    if (($cb['message']['chat']['type'] ?? '') !== 'private') return;
    $u = touch_user($cb['from']); $p = explode(':', (string)($cb['data'] ?? '')); $n = (int)($p[1] ?? 0); dropKeyboard((int)$u['id']);
    if (in_array($p[0], ['pt', 'pr', 'pc', 'pa'], true) && ($i = invoice($n)) && (int)$i['payer'] === (int)$u['id']) { payView($u, $i); return; }
    openApp((int)$u['id'], "Endi hammasi ilova ichida 👇", ['ca' => "claim$n", 'cm' => "claim$n", 'cr' => "claim$n", 'cc' => "claim$n", 'cb' => "offer$n", 'buy' => 'plan', 'connect' => 'connect'][$p[0]] ?? '');
}
/** To'lovchi: bitta xabar, bitta tugma. Karta tanlash, nusxalash, chek va chat sahifada. */
function payKb(array $i, string $l): array { return kb([[['text' => tr($l, in_array($i['status'], ['new', 'pending'], true) ? 'pay' : 'help'), 'web_app' => ['url' => payUrl($i)]]]]); }
function payView(array $u, array $i): void {
    $id = (int)$u['id']; $l = $u['lang'];
    if (!$i['payer'] && in_array($i['status'], ['new', 'pending'], true)) { q('UPDATE invoices SET payer=? WHERE id=? AND payer=0', [$id, $i['id']]); $i = invoice((int)$i['id']); }
    if ((int)$i['payer'] !== $id || ($i['status'] === 'new' && $i['expires'] <= now())) { say($id, tr($l, 'gone')); return; }
    if ($i['status'] === 'paid') { say($id, tr($l, 'paid', som($i['paid_amount']))); return; }
    if ($i['status'] === 'new' && closedReason((int)$i['owner'], $i['kind'])) { say($id, tr($l, 'closed')); return; }
    if (!in_array($i['status'], ['new', 'pending'], true)) { say($id, tr($l, 'expired'), payKb($i, $l)); return; }
    say($id, ($i['title'] !== '' ? '📝 ' . h($i['title']) . "\n" : '') . '💰 <b>' . som($i['amount'] ?: $i['base']) . '</b> ' . (['ru' => 'сум', 'en' => 'UZS'][$l] ?? "so'm"), payKb($i, $l));
}

// ---------------------------------------------------------------- umumiy matnlar
function planName(array $u): string {
    if ((int)$u['id'] === admin()) return 'cheksiz (egasi)';
    $n = ['trial' => 'bepul sinov', 'intro' => 'birinchi oy', 'full' => 'oylik', 'mini' => 'Mini'][$u['plan']] ?? "yo'q";
    return $u['until'] ? "$n, " . date('d.m.Y H:i', (int)$u['until']) . ' gacha' : "$n (karta qo'shsangiz, sinov boshlanadi)";
}
function planLabel(array $p, string $l = 'uz'): string { $w = ['ru' => [' объявл.', ' дней', ' сум'], 'en' => [' posts', ' days', ' UZS']][$l] ?? [" ta e'lon", ' kun', " so'm"]; return (isset($p['posts']) ? $p['posts'] . $w[0] : $p['days'] . $w[1]) . ' — ' . som($p['price']) . $w[2]; }
function statText(int $owner, int $from): string {
    [$n, $s] = array_values(row("SELECT COUNT(*) n, COALESCE(SUM(paid_amount),0) s FROM invoices WHERE owner=? AND status='paid' AND paid_at>=?", [$owner, $from]));
    $p = (int)val('SELECT COUNT(*) FROM claims WHERE owner=? AND created>=?', [$owner, $from]);
    return "<b>$n</b> ta to'lov, <b>" . som($s) . "</b> so'm" . ($p ? ", $p ta muammoli" : '');
}
function reason(string $e): string {
    return ['blocked' => 'Akkaunt bloklangan', 'plan' => "Tarif tugagan. Avval tarifni to'lang", 'mini' => "Mini tarif faqat kanal va guruh uchun. Oylik tarifga o'ting", 'offline' => 'Avval Telegramni ulang', 'nocard' => "Avval karta qo'shing", 'full' => "Kartalar band yoki chegarasi to'lgan"][$e] ?? $e;
}
function planInvoice(array $u, string $want): array {
    $id = (int)$u['id']; if ($id === admin() || !in_array($want, ['full', 'mini'], true)) throw new MiniErr('Sizga tarif kerak emas');
    if ($want === 'mini' && !miniOk($u)) throw new MiniErr("Mini tarif sizga to'g'ri kelmaydi: tushum yoki kanallar soni ko'p");
    if (!val('SELECT COUNT(*) FROM cards WHERE owner=?', [$id])) throw new MiniErr("Avval karta qo'shing, bepul sinov o'zi boshlanadi");
    if (closedReason(admin(), 'sub')) throw new MiniErr("Hozir obuna to'lovi vaqtincha ishlamayapti. Yordamga yozing");
    if (!allow("sub$id", 10, 600)) throw new MiniErr("Birozdan keyin urinib ko'ring");
    [$plan, $price] = quote($u, $want);
    return newInvoice(admin(), 'sub', $price, ['title' => 'Tushdi: ' . ['intro' => 'birinchi oy', 'full' => 'oylik tarif', 'mini' => 'Mini tarif'][$plan], 'payer' => $id, 'meta' => ['uid' => $id, 'plan' => $plan]]);
}
function sendCsv(int $id): void {
    $f = T_DATA . '/files/tolovlar_' . $id . '.csv'; @mkdir(dirname($f), 0700, true); $h = fopen($f, 'w'); fwrite($h, "\xEF\xBB\xBFsep=;\r\n");
    $safe = fn($s) => preg_match('/^[=+\-@\t\r]/', (string)$s) ? "'" . $s : $s;
    fputcsv($h, ['Raqam', 'Vaqt', 'Turi', 'Buyurtma', 'Izoh', 'Karta', "Summa (so'm)"], ';', '"', '');
    foreach (rows("SELECT i.*,c.last4 FROM invoices i LEFT JOIN cards c ON c.id=i.card_id WHERE i.owner=? AND i.status='paid' AND i.paid_at>? ORDER BY i.id", [$id, now() - 30 * DAY]) as $i) fputcsv($h, [$i['id'], date('d.m.Y H:i', (int)$i['paid_at']), $i['kind'], $safe($i['ref']), $safe($i['title']), $i['type'] . ' *' . $i['last4'], $i['paid_amount']], ';', '"', '');
    fclose($h); tg('sendDocument', ['chat_id' => $id, 'caption' => "30 kunlik to'lovlar"], ['document' => $f]); @unlink($f);
}

// ---------------------------------------------------------------- kanal va guruh hodisalari
function botAdded(array $x): void {
    $c = $x['chat']; $s = $x['new_chat_member']['status'] ?? ''; $uid = (int)$x['from']['id'];
    if ($c['type'] === 'private') return;
    if ($s !== 'administrator') { if ($r = row('SELECT * FROM channels WHERE chat_id=?', [$c['id']])) { q('UPDATE channels SET active=0 WHERE id=?', [$r['id']]); say((int)$r['owner'], "⚠️ Bot «" . h($r['title']) . "» da endi admin emas. Sotuv to'xtatildi."); } return; }
    touch_user($x['from']); $old = row('SELECT * FROM channels WHERE chat_id=?', [$c['id']]);
    if ($old && (int)$old['owner'] !== $uid) return; // egasini boshqa admin o'zgartira olmaydi
    q('INSERT INTO channels(owner,chat_id,title,chat_type) VALUES(?,?,?,?) ON CONFLICT(chat_id) DO UPDATE SET title=excluded.title', [$uid, $c['id'], mb_substr($c['title'] ?? '?', 0, 80), $c['type']]);
    $r = row('SELECT * FROM channels WHERE chat_id=?', [$c['id']]);
    if (!$old) say($uid, "📢 «" . h($r['title']) . "» qo'shildi. Endi narxini qo'ying.", kb([[wa("💰 Narx qo'yish", "chan{$r['id']}")]]));
}
function joinRequest(array $r): void {
    $c = row("SELECT * FROM channels WHERE chat_id=? AND mode='join'", [$r['chat']['id']]); if (!$c) return;
    // faqat bizning havola orqali kelganlarga aralashamiz
    if (($r['invite_link']['invite_link'] ?? '') !== $c['link'] && empty($r['invite_link']['creator']['is_bot'])) return;
    $ok = memberOk(row('SELECT * FROM members WHERE channel_id=? AND uid=?', [$c['id'], $r['from']['id']]));
    tg($ok ? 'approveChatJoinRequest' : 'declineChatJoinRequest', ['chat_id' => $c['chat_id'], 'user_id' => $r['from']['id']]);
}
function groupMessage(array $m): void {
    $c = row("SELECT * FROM channels WHERE chat_id=? AND mode='write' AND active=1", [$m['chat']['id']]); if (!$c || empty($m['from'])) return;
    $uid = (int)$m['from']['id'];
    if (!empty($m['is_automatic_forward']) || (isset($m['sender_chat']) && $m['sender_chat']['id'] === $m['chat']['id']) || !empty($m['from']['is_bot']) || isset($m['new_chat_members']) || isset($m['left_chat_member']) || $uid === (int)$c['owner']) return;
    $mem = row('SELECT * FROM members WHERE channel_id=? AND uid=?', [$c['id'], $uid]);
    if ($mem && $mem['until'] > now()) return;
    $album = (string)($m['media_group_id'] ?? '');
    if ($mem && $album !== '' && $mem['album'] === $album) return;
    if ($mem && q('UPDATE members SET posts=posts-1,album=? WHERE id=? AND posts>0', [$album, $mem['id']])->rowCount()) return;
    $st = kv("gadm:{$c['id']}:$uid") ?? kv("gadm:{$c['id']}:$uid", tg('getChatMember', ['chat_id' => $c['chat_id'], 'user_id' => $uid])['result']['status'] ?? 'member', 600);
    if (in_array($st, ['administrator', 'creator'], true)) return;
    tg('deleteMessage', ['chat_id' => $c['chat_id'], 'message_id' => $m['message_id']]);
    tg('restrictChatMember', ['chat_id' => $c['chat_id'], 'user_id' => $uid, 'permissions' => ['can_send_messages' => false], 'until_date' => now() + DAY]);
    if (allow("gnote{$c['id']}", 1, 60)) {
        $n = say((int)$c['chat_id'], "✍️ Bu guruhda yozish pullik. O'qish bepul.", kb([[bu('Yozish huquqini olish', botLink('c_' . $c['id']))]]));
        if ($n) kv("gdel:{$c['chat_id']}:$n", (string)now(), 900);
    }
}
