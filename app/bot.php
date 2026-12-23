<?php
declare(strict_types=1);
// Tushdi — Telegram bot: kabinet, to'lovchi oqimi, murojaatlar, kanal/guruh, admin.
require_once __DIR__ . '/core.php';
require_once __DIR__ . '/help.php';
require_once __DIR__ . '/easy.php';

function onUpdate(array $u): void {
    if (isset($u['business_connection'])) bizConnection($u['business_connection']);
    elseif (isset($u['business_message'])) bizMessage($u['business_message']);
    elseif (isset($u['my_chat_member'])) botAdded($u['my_chat_member']);
    elseif (isset($u['chat_join_request'])) joinRequest($u['chat_join_request']);
    elseif (isset($u['callback_query'])) onButton($u['callback_query']);
    elseif (isset($u['message'])) ($u['message']['chat']['type'] ?? '') === 'private' ? onMessage($u['message']) : groupMessage($u['message']);
}
function touch_user(array $f): array {
    $name = mb_substr(trim(($f['first_name'] ?? '') . ' ' . ($f['last_name'] ?? '')), 0, 80);
    q('INSERT INTO users(id,name,username,lang,created) VALUES(?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET name=excluded.name,username=excluded.username',
        [$f['id'], $name, $f['username'] ?? '', ($f['language_code'] ?? '') === 'ru' ? 'ru' : 'uz', now()]);
    return user((int)$f['id']);
}
function state(int $id, string $s = '', array $d = []): void { q('UPDATE users SET state=?,sdata=? WHERE id=?', [$s, json_encode($d, JSON_UNESCAPED_UNICODE), $id]); }
function edit(array $cb, string $text, ?array $kb = null): void {
    $r = tg('editMessageText', ['chat_id' => $cb['message']['chat']['id'], 'message_id' => $cb['message']['message_id'], 'text' => $text, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true], 'reply_markup' => $kb ?? kb([])]);
    if (!$r['ok'] && !str_contains($r['description'] ?? '', 'not modified')) say((int)$cb['from']['id'], $text, $kb);
}

// ---------------------------------------------------------------- Telegram Business ulanishi
function bizConnection(array $b): void {
    $uid = (int)$b['user']['id']; touch_user($b['user']);
    $on = !empty($b['is_enabled']);
    q('UPDATE users SET biz_id=?,biz_on=? WHERE id=?', [$b['id'], (int)$on, $uid]);
    if ($on) say($uid, "🔌 <b>Ulandi ✅</b>\nEndi kartangizni qo'shing va sinov to'lovini qiling.", kb([[b("💳 Karta qo'shish", 'card+')], [b("🧪 Sinov to'lovi", 'test')]]));
    else say($uid, "🔴 <b>Telegram ulanishi uzildi.</b>\nYangi to'lov ochilmaydi. Ochiq to'lovlarni bank ilovangizdan tekshiring va qayta ulang.", kb([[b('🔌 Qayta ulash', 'connect')]]));
}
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
const MENU = [['🏦 API va saytlar', '💳 Kartalarim'], ["🔗 To'lov havolasi", '📢 Kanal va guruh'], ["🧾 To'lovlar", '🆘 Murojaatlar'], ['📊 Statistika', '⭐ Tarif'], ["👥 Do'st taklif qilish", '⚙️ Sozlamalar'], ['🔌 Telegram ulash', '❓ Yordam']];
function menuKb(int $uid): array {
    $r = array_map(fn($x) => array_map(fn($t) => ['text' => $t], $x), MENU);
    if ($uid === admin()) $r[] = [['text' => '👑 Admin']];
    return ['keyboard' => $r, 'resize_keyboard' => true, 'is_persistent' => true];
}
const TERMS = "<b>Foydalanish shartlari</b>\n\n• Faqat <b>o'z nomingizdagi</b> kartalarni ulaysiz.\n• Qimor, firibgarlik, taqiqlangan tovar va xizmatlar uchun ishlatilmaydi.\n• Pul to'g'ridan-to'g'ri kartangizga tushadi. Tushdi pulni saqlamaydi, o'tkazmaydi va qaytarib bermaydi.\n• Soliq va ro'yxatdan o'tish majburiyatlari sizning zimmangizda.\n• Bot faqat siz ruxsat bergan chatlarni ko'radi. HUMO va CardXabar xabarlaridan summa, vaqt va kartaning oxirgi 4 raqamini saqlaymiz.\n• Tushdi HUMO, Uzcard yoki bank xizmati emas. Bank xabari kechiksa, tasdiq ham kechikadi.\n\nQoida buzilsa, akkaunt bloklanadi.";

function onMessage(array $m): void {
    $u = touch_user($m['from']); $id = (int)$u['id']; $text = trim((string)($m['text'] ?? '')); $l = $u['lang'];
    if ($u['blocked'] && $id !== admin() && !preg_match('~^/start p_~', $text)) { say($id, '⛔ Akkauntingiz bloklangan.'); return; }
    if (preg_match('~^/start(?:\s+(\S+))?$~', $text, $x)) { state($id); start($u, $x[1] ?? ''); return; }
    if ($text === '/stop' || $text === '/bekor') { state($id); say($id, 'OK'); return; }
    if ($text === '/til') { q('UPDATE users SET lang=? WHERE id=?', [$l === 'ru' ? 'uz' : 'ru', $id]); say($id, $l === 'ru' ? "To'lov matnlari: o'zbekcha" : 'Тексты оплаты: русский'); return; }
    $flat = array_merge(...MENU); $flat[] = '👑 Admin';
    if (in_array($text, $flat, true)) { state($id); if (!$u['terms']) { start($u, ''); return; } menu($u, $text); return; }
    if ($id === admin() && $text === '/namuna') { samples(); return; }
    if ($u['state'] !== '') { onState($u, $m, $text); return; }
    say($id, 'Menyudan tanlang 👇', menuKb($id));
}
function start(array $u, string $arg): void {
    $id = (int)$u['id'];
    if (preg_match('/^p_([0-9a-f]{24})$/', $arg, $x)) { ($i = invByToken($x[1])) ? payView($u, $i) : say($id, tr($u['lang'], 'gone')); return; }
    if (preg_match('/^c_(\d+)$/', $arg, $x)) { channelOffer($u, (int)$x[1]); return; }
    if (preg_match('/^r_(\d+)$/', $arg, $x) && !$u['terms'] && !$u['ref_by'] && (int)$x[1] !== $id && user((int)$x[1])) q('UPDATE users SET ref_by=? WHERE id=?', [$x[1], $id]);
    if (preg_match('/^s_([0-9a-f]{16})$/', $arg, $x)) {
        $o = row("SELECT * FROM users WHERE staff_code=? AND staff_code<>''", [$x[1]]);
        if (!$o || (int)$o['id'] === $id) { say($id, 'Havola eskirgan.'); return; }
        q('INSERT OR IGNORE INTO staff(owner,uid) VALUES(?,?)', [$o['id'], $id]); q("UPDATE users SET staff_code='' WHERE id=?", [$o['id']]);
        say($id, "🤝 Siz «" . h($o['name']) . "» uchun yordamchi admin bo'ldingiz. Murojaatlar shu yerga keladi."); say((int)$o['id'], "🤝 " . h($u['name']) . " yordamchi admin bo'ldi."); return;
    }
    if (!$u['terms']) { say($id, "👋 <b>Tushdi</b> — kartangizga pul tushishi bilan buyurtmani avtomatik tasdiqlaydi.\n\n✅ Telegram kodi va parol so'ralmaydi\n✅ Pul to'g'ridan-to'g'ri o'z kartangizga\n✅ " . setting('trial_days') . " kun bepul\n\n" . TERMS, kb([[b("✅ Roziman, boshlaymiz", 'terms')], [b("💡 Avval ko'rib chiqaman", 'h:')]])); return; }
    say($id, home($u), menuKb($id));
}
function home(array $u): string {
    $id = (int)$u['id']; $c = (int)val('SELECT COUNT(*) FROM cards WHERE owner=? AND active=1', [$id]);
    $t = "🏠 <b>Tushdi</b>\n\n" . ($u['biz_on'] ? '🟢' : '🔴') . ' Telegram ulanishi: ' . ($u['biz_on'] ? 'ishlayapti' : "yo'q") . "\n" . ($c ? '🟢' : '🔴') . " Kartalar: $c ta\n" . (planOk($u) ? '🟢' : '🔴') . ' Tarif: ' . planName($u);
    if (!$u['biz_on']) $t .= "\n\n1-qadam: «🔌 Telegram ulash»"; elseif (!$c) $t .= "\n\n2-qadam: «💳 Kartalarim»";
    return $t;
}
function planName(array $u): string {
    if ((int)$u['id'] === admin()) return 'cheksiz (egasi)';
    $n = ['trial' => 'bepul sinov', 'intro' => 'birinchi oy', 'full' => 'oylik', 'mini' => 'Mini'][$u['plan']] ?? "yo'q";
    return $u['until'] ? "$n, " . date('d.m.Y H:i', (int)$u['until']) . ' gacha' : "$n (karta qo'shsangiz, sinov boshlanadi)";
}
function menu(array $u, string $t): void {
    $id = (int)$u['id'];
    switch (true) {
        case str_contains($t, 'API'): shops($u); break;
        case str_contains($t, 'Kartalarim'): cards($u); break;
        case str_contains($t, 'havolasi'): links($u); break;
        case str_contains($t, 'Kanal'): channels($u); break;
        case str_contains($t, "To'lovlar"): payments($u); break;
        case str_contains($t, 'Murojaatlar'): claims($u); break;
        case str_contains($t, 'Statistika'): stats($u); break;
        case str_contains($t, 'Tarif'): plans($u); break;
        case str_contains($t, "Do'st"): referral($u); break;
        case str_contains($t, 'Sozlamalar'): settings($u); break;
        case str_contains($t, 'ulash'): connect($id); break;
        case str_contains($t, 'Yordam'): helpHome($id); break;
        case str_contains($t, 'Admin') && $id === admin(): adminHome($id); break;
    }
}
function connect(int $id): void {
    say($id, "🔌 <b>Telegram ulash</b>\n\n1. @HUMOcardbot (Humo) va @CardXabarBot (Uzcard) sizda ishlab turgan bo'lsin.\n2. Telegram → <b>Sozlamalar → Chat avtomatlashtirish</b> (Chat Automation; ayrim telefonlarda Telegram Business → Chatbots).\n3. Bot nomi: <code>@" . cfg('bot_username') . "</code>\n4. <b>Faqat tanlangan chatlar</b>ni belgilab, faqat HUMO Card va CardXabar'ni qo'shing.\n5. Javob yozish huquqi kerak emas, o'chirib qo'ying.\n\nUlangach bot shu yerga xabar beradi. Kod yoki parol <b>hech qachon</b> so'ralmaydi.");
}

// ---------------------------------------------------------------- kabinet bo'limlari
function cards(array $u, ?array $cb = null): void {
    $id = (int)$u['id']; $k = []; $t = "💳 <b>Kartalarim</b>\n";
    foreach (rows('SELECT * FROM cards WHERE owner=? ORDER BY type,id', [$id]) as $c) {
        $t .= "\n" . ($c['active'] ? ($c['cur'] ? '▶️' : '🟢') : '⏸') . ' ' . strtoupper($c['type']) . " *{$c['last4']} — bugun " . som(cardLoad((int)$c['id'])) . ($c['day_limit'] ? ' / ' . som($c['day_limit']) : '') . " so'm";
        $k[] = [b(strtoupper($c['type']) . " *{$c['last4']}", "card:{$c['id']}")];
    }
    $r = ['count' => "har {$u['rot_n']} ta to'lovdan keyin", 'sum' => 'har ' . som($u['rot_n']) . " so'mdan keyin", 'manual' => "qo'lda"][$u['rot']];
    $t .= "\n\n🔁 Almashtirish: <b>$r</b>\nHumo va Uzcard alohida navbatda. ▶️ — hozirgi karta.";
    $k[] = [b("➕ Karta qo'shish", 'card+'), b('🔁 Almashtirish', 'rot')];
    $cb ? edit($cb, $t, kb($k)) : say($id, $t, kb($k));
}
function shops(array $u): void {
    $k = []; $t = "🏦 <b>API va saytlar</b>\nSayt yoki bot uchun API kalit oling, yoki kodsiz «🔗 To'lov havolasi»ni ishlating.\n";
    foreach (rows('SELECT * FROM shops WHERE owner=?', [$u['id']]) as $s) { $t .= "\n• " . h($s['title']) . ($s['hook'] ? ' · webhook ✅' : ' · webhook yo\'q'); $k[] = [b($s['title'], "shop:{$s['id']}")]; }
    $k[] = [b("➕ Yangi do'kon", 'shop+')]; $k[] = [bu("📖 Qo'llanma va kod namunalari", baseUrl() . '/docs.php')];
    say((int)$u['id'], $t, kb($k));
}
function links(array $u): void {
    $k = []; $t = "🔗 <b>To'lov havolalari</b>\nHavolani mijozga yuboring yoki saytga tugma qilib qo'ying.\n";
    foreach (rows('SELECT * FROM links WHERE owner=? AND active=1 ORDER BY id DESC LIMIT 15', [$u['id']]) as $x) { $t .= "\n• " . h($x['title']) . ' — ' . ($x['amount'] ? som($x['amount']) . " so'm" : 'mijoz yozadi') . "\n<code>" . baseUrl() . "/?l={$x['token']}</code>"; $k[] = [b('🗑 ' . $x['title'], "link-:{$x['id']}")]; }
    $k[] = [b('➕ Yangi havola', 'link+')]; say((int)$u['id'], $t, kb($k));
}
function payments(array $u): void {
    $t = "🧾 <b>Oxirgi to'lovlar</b>\n"; $e = ['paid' => '✅', 'pending' => '⏳', 'expired' => '⌛', 'new' => '🆕', 'cancelled' => '✖️'];
    foreach (rows("SELECT * FROM invoices WHERE owner=? AND status<>'new' ORDER BY id DESC LIMIT 15", [$u['id']]) as $i) $t .= "\n{$e[$i['status']]} #{$i['id']} " . som($i['paid_amount'] ?: $i['amount']) . " so'm · " . date('d.m H:i', (int)$i['started']) . ' ' . h(mb_substr($i['title'] ?: $i['ref'], 0, 25));
    say((int)$u['id'], $t, kb([[b('📥 Excel (CSV), 30 kun', 'csv')]]));
}
function claims(array $u): void {
    $r = rows("SELECT c.id FROM claims c WHERE c.status='open' AND (c.owner=? OR c.owner IN (SELECT owner FROM staff WHERE uid=?)) ORDER BY c.id LIMIT 10", [$u['id'], $u['id']]);
    if (!$r) say((int)$u['id'], "🆘 Ochiq murojaat yo'q ✅");
    foreach ($r as $c) sendClaim((int)$c['id'], 'user', (int)$u['id']);
}
function statText(int $owner, int $from): string {
    [$n, $s] = array_values(row("SELECT COUNT(*) n, COALESCE(SUM(paid_amount),0) s FROM invoices WHERE owner=? AND status='paid' AND paid_at>=?", [$owner, $from]));
    $p = (int)val('SELECT COUNT(*) FROM claims WHERE owner=? AND created>=?', [$owner, $from]);
    return "<b>$n</b> ta to'lov, <b>" . som($s) . "</b> so'm" . ($p ? ", $p ta muammoli" : '');
}
function stats(array $u): void {
    $id = (int)$u['id'];
    say($id, "📊 <b>Statistika</b>\n\nBugun: " . statText($id, dayStart()) . "\n7 kun: " . statText($id, now() - 7 * DAY) . "\n30 kun: " . statText($id, now() - 30 * DAY) . "\n\nOxirgi bank xabari: " . ($u['last_notice'] ? date('d.m H:i', (int)$u['last_notice']) : 'hali kelmagan'));
}
function plans(array $u): void {
    $id = (int)$u['id']; $t = "⭐ <b>Tarif</b>: " . planName($u) . "\n30 kunlik tushum: " . som(turnover($id)) . " so'm\n\nBirinchi oy: <b>" . som(setting('intro_price')) . "</b> so'm\nIkkinchi oydan, oylik tushumga qarab:";
    $prev = 0; foreach (tiers() as [$max, $p]) { $t .= "\n• " . ($max === PHP_INT_MAX ? som($prev / 1e6) . ' mln dan yuqori' : ($prev ? som($prev / 1e6) . '–' : '') . som($max / 1e6) . ' mln' . ($prev ? '' : 'gacha')) . ' — ' . som($p) . " so'm"; $prev = $max; }
    $t .= "\n\n📢 Mini (faqat 1 ta kanal yoki guruh, oyiga " . som(setting('mini_limit')) . " so'mgacha): " . som(setting('mini_price')) . " so'm";
    [$plan, $price, $d] = quote($u, 'full'); $k = [];
    if ($id !== admin()) { $k[] = [b(($plan === 'intro' ? 'Birinchi oy' : 'Oylik') . ' — ' . som($price) . " so'm" . ($d ? " (−$d%)" : ''), 'buy:full')]; if (miniOk($u)) $k[] = [b('Mini — ' . som(setting('mini_price')) . " so'm", 'buy:mini')]; }
    say($id, $t, $k ? kb($k) : null);
}
function referral(array $u): void {
    $r = refInfo((int)$u['id']);
    say((int)$u['id'], "👥 <b>Do'st taklif qilish</b>\n\nHar bir faol do'kon uchun oylik to'lovingiz <b>" . setting('ref_full') . "%</b> arzonlashadi, eng ko'pi <b>" . setting('ref_max') . "%</b>.\nFaol — ikkinchi oydan to'liq tarif to'lagan do'kon. Mini uchun " . setting('ref_mini') . "%.\n\nTaklif qilingan: {$r['all']}\nFaol: " . ($r['full'] + $r['mini']) . "\nHozirgi chegirma: <b>{$r['pct']}%</b>\n\nHavolangiz:\n<code>" . botLink('r_' . $u['id']) . '</code>');
}
function settings(array $u): void {
    $s = rows('SELECT u.id,u.name FROM staff s JOIN users u ON u.id=s.uid WHERE s.owner=?', [$u['id']]);
    $k = [[b("⏱ To'lov vaqti: {$u['wait_min']} daqiqa", 'wait')], [b('🌙 Kunlik hisobot: ' . ($u['report'] ? 'yoqilgan' : "o'chiq"), 'report')], [b("🤝 Yordamchi admin qo'shish", 'staff+')]];
    foreach ($s as $x) $k[] = [b('🗑 Yordamchi: ' . $x['name'], "staff-:{$x['id']}")];
    say((int)$u['id'], '⚙️ <b>Sozlamalar</b>', kb($k));
}
function channels(array $u): void {
    $k = []; $t = "📢 <b>Pullik kanal va guruh</b>\n\nBotni kanal yoki guruhga <b>admin</b> qiling, u shu yerda paydo bo'ladi.\nHuquqlar: odam qo'shish, a'zolarni cheklash, guruhda xabarlarni o'chirish.\n";
    foreach (rows('SELECT * FROM channels WHERE owner=?', [$u['id']]) as $c) { $t .= "\n• " . ($c['active'] ? '🟢 ' : '⏸ ') . h($c['title']); $k[] = [b($c['title'], "ch:{$c['id']}")]; }
    say((int)$u['id'], $t, $k ? kb($k) : null);
}
function planLabel(array $p, string $l = 'uz'): string { return (isset($p['posts']) ? $p['posts'] . ($l === 'ru' ? ' объявл.' : " ta e'lon") : $p['days'] . ($l === 'ru' ? ' дней' : ' kun')) . ' — ' . som($p['price']) . ($l === 'ru' ? ' сум' : " so'm"); }
function channelView(array $cb, array $c): void {
    $t = '📢 <b>' . h($c['title']) . "</b>\nHolat: " . ($c['active'] ? '🟢 sotuvda' : '⏸ to\'xtatilgan') . "\nTuri: " . ($c['mode'] === 'write' ? "o'qish bepul, <b>yozish pullik</b>" : '<b>kirish pullik</b>') . "\nFaol a'zolar: " . val('SELECT COUNT(*) FROM members WHERE channel_id=? AND (until>? OR posts>0)', [$c['id'], now()]) . "\n\nNarxlar:";
    foreach (json_decode($c['plans'], true) as $p) $t .= "\n• " . planLabel($p);
    $t .= "\n\nSotuv havolasi:\n<code>" . botLink('c_' . $c['id']) . '</code>';
    $k = [[b('💰 Narxlarni yozish', "chp:{$c['id']}"), b($c['active'] ? "⏸ To'xtatish" : '▶️ Yoqish', "cha:{$c['id']}")]];
    if ($c['chat_type'] !== 'channel') $k[] = [b('🔀 Kirish / yozish pullik', "chm:{$c['id']}")];
    edit($cb, $t, kb($k));
}

// ---------------------------------------------------------------- to'lovchi
function payView(array $u, array $i, ?array $cb = null): void {
    $id = (int)$u['id']; $l = $u['lang'];
    if (!$i['payer'] && in_array($i['status'], ['new', 'pending'], true)) { q('UPDATE invoices SET payer=? WHERE id=? AND payer=0', [$id, $i['id']]); $i = invoice((int)$i['id']); }
    if ((int)$i['payer'] !== $id) { say($id, tr($l, 'gone')); return; }
    $send = fn($t, $k = null) => $cb ? edit($cb, $t, $k) : say($id, $t, $k);
    $head = $i['title'] !== '' ? '📝 ' . h($i['title']) . "\n" : '';
    if ($i['status'] === 'new') {
        if ($i['expires'] <= now()) { $send(tr($l, 'gone')); return; }
        if (closedReason((int)$i['owner'], $i['kind'])) { $send(tr($l, 'closed')); return; }
        $send($head . '💰 <b>' . som($i['base']) . "</b> so'm\n\n" . tr($l, 'choose'), kb([array_map(fn($t) => b('💳 ' . tr($l, $t), "pt:{$i['id']}:$t"), cardTypes((int)$i['owner']))])); return;
    }
    if ($i['status'] === 'pending') {
        $c = row('SELECT * FROM cards WHERE id=?', [$i['card_id']]);
        $t = $head . '💳 ' . tr($l, $i['type']) . ":\n<code>" . cardFmt($c['number']) . '</code>' . ($c['holder'] ? "\n" . h($c['holder']) : '') . "\n\n💰 <b><code>{$i['amount']}</code> so'm</b>\n⚠️ " . tr($l, 'exact') . "\n\n⏱ " . tr($l, 'till', date('H:i', (int)$i['expires'])) . "\n" . tr($l, 'wait');
        $k = kb([[['text' => tr($l, 'copyc'), 'copy_text' => ['text' => $c['number']]], ['text' => tr($l, 'copya'), 'copy_text' => ['text' => (string)$i['amount']]]], [['text' => tr($l, 'open'), 'web_app' => ['url' => payUrl($i)]]]]);
        $send($t, $k); return;
    }
    if ($i['status'] === 'paid') { $send(tr($l, 'paid', som($i['paid_amount']))); return; }
    $send(tr($l, 'expired'), problemKb($i, $l));
}
function problemKb(array $i, string $l): array { return kb([[b(tr($l, 'receipt'), "pr:{$i['id']}")], [b(tr($l, 'chat'), "pc:{$i['id']}")], [b(tr($l, 'again'), "pa:{$i['id']}")]]); }
function channelOffer(array $u, int $cid): void {
    $c = row('SELECT * FROM channels WHERE id=? AND active=1', [$cid]); $l = $u['lang']; $plans = $c ? json_decode($c['plans'], true) : [];
    if (!$plans) { say((int)$u['id'], tr($l, 'gone')); return; }
    $k = []; foreach ($plans as $n => $p) $k[] = [b(planLabel($p, $l), "cb:$cid:$n")];
    say((int)$u['id'], '📢 <b>' . h($c['title']) . '</b>', kb($k));
}

// ---------------------------------------------------------------- tugmalar
function onButton(array $cb): void {
    $u = touch_user($cb['from']); $id = (int)$u['id']; $l = $u['lang'];
    $p = explode(':', (string)($cb['data'] ?? '')); $n = (int)($p[1] ?? 0); $toast = '';
    if (empty($cb['message']['chat']) || ($cb['message']['chat']['type'] ?? '') !== 'private') { tg('answerCallbackQuery', ['callback_query_id' => $cb['id']]); return; }
    $payer = in_array($p[0], ['pt', 'pr', 'pc', 'pa', 'cb'], true);
    if (!$payer && ($u['blocked'] || (!$u['terms'] && $p[0] !== 'terms' && $p[0] !== 'h' && !in_array($p[0], ['ca', 'cm', 'cmy', 'cr', 'cc'], true)))) { tg('answerCallbackQuery', ['callback_query_id' => $cb['id']]); return; }
    if (($e = easyButton($u, $p, $cb)) !== null) { tg('answerCallbackQuery', ['callback_query_id' => $cb['id']] + ($e !== '' ? ['text' => $e, 'show_alert' => mb_strlen($e) > 40] : [])); return; }
    switch ($p[0]) {
        case 'terms': q('UPDATE users SET terms=1 WHERE id=?', [$id]); edit($cb, 'Shartlar qabul qilindi ✅'); say($id, "Xush kelibsiz!\n\n" . home(user($id)), menuKb($id)); helpHome($id); break;
        case 'connect': connect($id); break;
        case 'h': helpShow($id, $p[1] ?? '', $cb); break;
        case 'go': menu($u, $p[1] ?? ''); break;
        // --- to'lovchi
        case 'pt': if (($i = invoice($n)) && (int)$i['payer'] === $id && in_array($p[2] ?? '', ['humo', 'uzcard'], true)) {
                $r = startPay($n, $p[2]);
                if (is_array($r)) { q('UPDATE invoices SET msg_id=? WHERE id=?', [$cb['message']['message_id'], $n]); payView($u, $r, $cb); } else $toast = tr($l, in_array($r, ['full', 'gone'], true) ? $r : 'closed');
            } break;
        case 'pr': case 'pc': if (($i = invoice($n)) && (int)$i['payer'] === $id && $i['card_id'] && $i['status'] !== 'paid') { state($id, $p[0] === 'pr' ? 'receipt' : 'pchat', ['i' => $n]); say($id, tr($l, $p[0] === 'pr' ? 'askreceipt' : 'askchat')); } else $toast = tr($l, 'gone'); break;
        case 'pa': if (($i = invoice($n)) && (int)$i['payer'] === $id && in_array($i['status'], ['expired', 'cancelled'], true)) payView($u, retryInvoice($i)); break;
        case 'cb': $c = row('SELECT * FROM channels WHERE id=? AND active=1', [$n]); $pl = $c ? (json_decode($c['plans'], true)[(int)($p[2] ?? -1)] ?? null) : null;
            if (!$pl) { $toast = tr($l, 'gone'); break; }
            if (!allow("buy$id", 10, 600)) { $toast = tr($l, 'toomany'); break; }
            payView($u, newInvoice((int)$c['owner'], 'chan', (int)$pl['price'], ['title' => $c['title'] . ': ' . explode(' — ', planLabel($pl))[0], 'payer' => $id, 'meta' => ['channel' => $n] + $pl])); break;
        // --- murojaatlar
        case 'ca': case 'cm': case 'cmy': case 'cr': case 'cc':
            $c = row('SELECT * FROM claims WHERE id=?', [$n]); if (!$c || !inTeam($id, (int)$c['owner'])) break;
            if ($c['status'] !== 'open' && $p[0] !== 'cc') { $toast = 'Bu murojaat yopilgan'; edit($cb, h($cb['message']['text'] ?? '') . "\n\n" . ($c['status'] === 'accepted' ? '✅ Qabul qilingan' : '❌ Rad etilgan')); break; }
            if ($p[0] === 'ca') { $ok = closeClaim($n, true, (int)$p[2], 0); $toast = $ok ? 'Qabul qilindi ✅' : 'Bu tushum allaqachon ishlatilgan'; if ($ok) edit($cb, h($cb['message']['text'] ?? '') . "\n\n✅ Qabul qildi: " . h($u['name'])); }
            if ($p[0] === 'cm') { state($id, 'manual', ['c' => $n]); say($id, "✋ <b>Qo'lda qabul</b>\nAvval bank ilovangizda pul tushganini ko'ring. Keyin <b>haqiqatda tushgan</b> summani yozing (so'm). Bekor qilish: /bekor"); }
            if ($p[0] === 'cr') { state($id, 'reject', ['c' => $n]); say($id, "Rad etish sababini yozing (mijozga boradi). Sababsiz: <code>-</code>"); }
            if ($p[0] === 'cc') { state($id, 'achat', ['c' => $n]); say($id, "💬 Mijozga xabar yozing. Tugatish: /stop"); } break;
        // --- kartalar
        case 'card+': state($id, 'card'); say($id, "16 xonali karta raqamini yuboring.\nFaqat <b>o'z nomingizdagi</b> Humo yoki Uzcard. Muddat va SMS kod kerak emas."); break;
        case 'card': if ($c = row('SELECT * FROM cards WHERE id=? AND owner=?', [$n, $id])) edit($cb, '💳 <b>' . strtoupper($c['type']) . '</b> <code>' . cardFmt($c['number']) . "</code>\n" . h($c['holder']) . "\nKunlik chegara: " . ($c['day_limit'] ? som($c['day_limit']) . " so'm" : "yo'q"),
                kb([[b('▶️ Hozir shunga', "cardc:$n"), b($c['active'] ? "⏸ To'xtatish" : '🟢 Yoqish', "carda:$n")], [b('📏 Kunlik chegara', "cardl:$n"), b("🗑 O'chirish", "cardd:$n")], [b('⬅️ Orqaga', 'cards')]])); break;
        case 'cards': cards($u, $cb); break;
        case 'cardc': if ($c = row('SELECT * FROM cards WHERE id=? AND owner=? AND active=1', [$n, $id])) { makeCur($c); $toast = 'Tanlandi'; cards(user($id), $cb); } break;
        case 'carda': q('UPDATE cards SET active=1-active,cur=0 WHERE id=? AND owner=?', [$n, $id]); cards($u, $cb); break;
        case 'cardl': if (row('SELECT 1 FROM cards WHERE id=? AND owner=?', [$n, $id])) { state($id, 'climit', ['c' => $n]); say($id, "Kunlik chegarani so'mda yozing (0 — chegarasiz)."); } break;
        case 'cardd': if (val('SELECT COUNT(*) FROM invoices WHERE card_id=? AND owner=? AND hold=1', [$n, $id])) $toast = "Bu kartada ochiq to'lov bor. Avval to'xtating, 1 soatdan keyin o'chiring."; else { q('DELETE FROM cards WHERE id=? AND owner=?', [$n, $id]); cards($u, $cb); } break;
        case 'rot': say($id, "🔁 Kartalarni qanday almashtiramiz?\nBir tur ichida (Humo alohida, Uzcard alohida).", kb([[b("Har 5 ta to'lov", 'rots:count:5'), b("Har 10 ta to'lov", 'rots:count:10')], [b("Boshqa son", 'rotx:count'), b("Summa bo'yicha", 'rotx:sum')], [b("Qo'lda", 'rots:manual:1')]])); break;
        case 'rots': if (in_array($p[1], ['count', 'manual'], true)) { q('UPDATE users SET rot=?,rot_n=? WHERE id=?', [$p[1], max(1, (int)$p[2]), $id]); cards(user($id), $cb); } break;
        case 'rotx': if (in_array($p[1], ['count', 'sum'], true)) { state($id, 'rot', ['m' => $p[1]]); say($id, $p[1] === 'sum' ? "Necha so'mdan keyin almashsin?" : "Nechta to'lovdan keyin almashsin?"); } break;
        case 'test': if ($e = closedReason($id, 'test')) { $toast = reason($e); break; }
            payView($u, newInvoice($id, 'test', 1000, ['title' => "Sinov to'lovi", 'payer' => $id])); say($id, "🧪 Shu summani boshqa kartadan yoki Click/Payme'dan o'tkazing. Pul o'zingizda qoladi."); break;
        // --- do'kon / API
        case 'shop+': state($id, 'shop'); say($id, "Do'kon nomi va sayt manzilini yozing:\n<code>Mening do'konim | https://sayt.uz</code>"); break;
        case 'shop': if ($s = row('SELECT * FROM shops WHERE id=? AND owner=?', [$n, $id])) say($id, '🏦 <b>' . h($s['title']) . "</b>\n" . h($s['site']) . "\nWebhook: " . ($s['hook'] ? '<code>' . h($s['hook']) . '</code>' : "yo'q") . "\nImzo siri: <tg-spoiler>" . h($s['secret']) . '</tg-spoiler>', kb([[b('🔗 Webhook manzili', "shoph:$n"), b('🔑 Yangi API kalit', "shopk:$n")], [b("🗑 O'chirish", "shopd:$n")]])); break;
        case 'shoph': if (row('SELECT 1 FROM shops WHERE id=? AND owner=?', [$n, $id])) { state($id, 'hook', ['s' => $n]); say($id, 'Webhook manzilini yuboring (https://...).'); } break;
        case 'shopk': if (row('SELECT 1 FROM shops WHERE id=? AND owner=?', [$n, $id])) { $key = 'tsh_' . rnd(20); q('UPDATE shops SET api_hash=? WHERE id=?', [hash('sha256', $key), $n]); say($id, "🔑 Yangi kalit (faqat bir marta ko'rsatiladi, eskisi ishlamaydi):\n<code>$key</code>"); } break;
        case 'shopd': q('DELETE FROM shops WHERE id=? AND owner=?', [$n, $id]); edit($cb, "O'chirildi."); break;
        case 'link+': if (user($id)['plan'] === 'mini') { $toast = reason('mini'); break; } state($id, 'link'); say($id, "Nomi va summani yozing:\n<code>Futbolka | 120000</code>\n\nSummani mijoz yozsin desangiz: <code>Xayriya | 0</code>\nBir martalik: <code>Buyurtma 15 | 50000 | 1</code>"); break;
        case 'link-': q('UPDATE links SET active=0 WHERE id=? AND owner=?', [$n, $id]); $toast = "O'chirildi"; break;
        case 'csv': sendCsv($id); break;
        // --- tarif, sozlama
        case 'buy': buyPlan($u, $p[1] ?? ''); break;
        case 'wait': state($id, 'wait'); say($id, "To'lov uchun necha daqiqa? (5–60)"); break;
        case 'report': q('UPDATE users SET report=1-report WHERE id=?', [$id]); settings(user($id)); break;
        case 'staff+': $c = rnd(8); q('UPDATE users SET staff_code=? WHERE id=?', [$c, $id]); say($id, "Shu havolani yordamchingizga yuboring (bir martalik):\n<code>" . botLink("s_$c") . "</code>\n\nU faqat murojaatlarni ko'radi va hal qiladi. Karta va sozlamalarga kira olmaydi."); break;
        case 'staff-': q('DELETE FROM staff WHERE owner=? AND uid=?', [$id, $n]); $toast = "O'chirildi"; break;
        // --- kanal
        case 'ch': case 'cha': case 'chm': case 'chp': $c = row('SELECT * FROM channels WHERE id=? AND owner=?', [$n, $id]); if (!$c) break;
            if ($p[0] === 'chp') { state($id, 'chplans', ['c' => $n]); say($id, "Har qatorda bitta narx yozing:\n<code>30 kun 20000\n90 kun 50000</code>" . ($c['mode'] === 'write' ? "\n<code>5 elon 10000</code>" : '')); break; }
            if ($p[0] === 'cha') {
                if (!$c['active'] && $c['plans'] === '[]') { $toast = 'Avval narx yozing'; break; }
                if (!$c['active'] && $u['plan'] === 'mini' && val('SELECT COUNT(*) FROM channels WHERE owner=? AND active=1', [$id])) { $toast = "Mini tarifda 1 ta kanal yoki guruh"; break; }
                q('UPDATE channels SET active=1-active WHERE id=?', [$n]);
            }
            if ($p[0] === 'chm') { if (val('SELECT COUNT(*) FROM members WHERE channel_id=? AND (until>? OR posts>0)', [$n, now()])) { $toast = "Faol a'zolar bor, turini o'zgartirib bo'lmaydi"; break; } q("UPDATE channels SET mode=CASE mode WHEN 'join' THEN 'write' ELSE 'join' END,plans='[]',active=0 WHERE id=? AND chat_type<>'channel'", [$n]); }
            channelView($cb, row('SELECT * FROM channels WHERE id=?', [$n])); break;
        case 'adm': if ($id === admin()) $toast = adminButton($id, $p, $cb); break;
    }
    tg('answerCallbackQuery', ['callback_query_id' => $cb['id']] + ($toast !== '' ? ['text' => mb_substr($toast, 0, 190), 'show_alert' => mb_strlen($toast) > 40] : []));
}
function reason(string $e): string {
    return ['blocked' => 'Akkaunt bloklangan', 'plan' => "Tarif tugagan. «⭐ Tarif» bo'limidan to'lang.", 'mini' => "Mini tarif faqat kanal/guruh uchun. Oylik tarifga o'ting.", 'offline' => 'Avval «🔌 Telegram ulash»ni bajaring', 'nocard' => "Avval karta qo'shing", 'full' => "Kartalar band yoki chegarasi to'lgan"][$e] ?? $e;
}
function buyPlan(array $u, string $want): void {
    $id = (int)$u['id']; if ($id === admin() || !in_array($want, ['full', 'mini'], true)) return;
    if ($want === 'mini' && !miniOk($u)) { say($id, reason('mini')); return; }
    if (!val('SELECT COUNT(*) FROM cards WHERE owner=?', [$id])) { say($id, "Avval karta qo'shing: " . setting('trial_days') . " kunlik bepul sinov o'zi boshlanadi."); return; }
    if (closedReason(admin(), 'sub')) { say($id, "Hozir obuna to'lovi vaqtincha ishlamayapti. Qo'llab-quvvatlashga yozing."); return; }
    [$plan, $price] = quote($u, $want);
    payView($u, newInvoice(admin(), 'sub', $price, ['title' => 'Tushdi: ' . ['intro' => 'birinchi oy', 'full' => 'oylik tarif', 'mini' => 'Mini tarif'][$plan], 'payer' => $id, 'meta' => ['uid' => $id, 'plan' => $plan]]));
}
function sendCsv(int $id): void {
    $f = T_DATA . '/files/tolovlar_' . $id . '.csv'; @mkdir(dirname($f), 0700, true); $h = fopen($f, 'w'); fwrite($h, "\xEF\xBB\xBFsep=;\r\n");
    $safe = fn($s) => preg_match('/^[=+\-@\t\r]/', (string)$s) ? "'" . $s : $s;
    fputcsv($h, ['Raqam', 'Vaqt', 'Turi', 'Buyurtma', 'Izoh', 'Karta', "Summa (so'm)"], ';', '"', '');
    foreach (rows("SELECT i.*,c.last4 FROM invoices i LEFT JOIN cards c ON c.id=i.card_id WHERE i.owner=? AND i.status='paid' AND i.paid_at>? ORDER BY i.id", [$id, now() - 30 * DAY]) as $i) fputcsv($h, [$i['id'], date('d.m.Y H:i', (int)$i['paid_at']), $i['kind'], $safe($i['ref']), $safe($i['title']), $i['type'] . ' *' . $i['last4'], $i['paid_amount']], ';', '"', '');
    fclose($h); tg('sendDocument', ['chat_id' => $id, 'caption' => "30 kunlik to'lovlar"], ['document' => $f]); @unlink($f);
}

// ---------------------------------------------------------------- matnli javoblar
function onState(array $u, array $m, string $text): void {
    if (easyState($u, $m, $text)) return;
    $id = (int)$u['id']; $l = $u['lang']; $d = json_decode($u['sdata'], true) ?: []; $num = (int)preg_replace('/\D/', '', $text);
    $file = isset($m['photo']) ? 'tg:' . end($m['photo'])['file_id'] . ':photo' : (isset($m['document']) ? 'tg:' . $m['document']['file_id'] . ':document' : '');
    switch ($u['state']) {
        case 'receipt': case 'pchat':
            $i = invoice((int)$d['i']); if (!$i || (int)$i['payer'] !== $id || $i['status'] === 'paid') { state($id); say($id, tr($l, 'gone')); return; }
            if ($u['state'] === 'receipt' && !$file) { say($id, tr($l, 'askreceipt')); return; }
            if (!allow("claim$id", 20, 600)) { say($id, tr($l, 'toomany')); return; }
            chatAdd(openClaim($i), 'payer', (string)($m['caption'] ?? $text), $file); say($id, tr($l, 'sent')); if ($u['state'] === 'receipt') state($id, 'pchat', ['i' => $i['id']]); return;
        case 'achat': $c = row('SELECT * FROM claims WHERE id=?', [$d['c']]); if ($c && inTeam($id, (int)$c['owner'])) { chatAdd($c, 'admin', (string)($m['caption'] ?? $text), $file); say($id, '✅ Yuborildi'); } return;
        case 'reject': case 'manual': $c = row('SELECT * FROM claims WHERE id=?', [$d['c']]); if (!$c || !inTeam($id, (int)$c['owner'])) { state($id); return; }
            if ($u['state'] === 'reject') $ok = closeClaim((int)$c['id'], false, 0, 0, $text === '-' ? '' : mb_substr($text, 0, 300));
            else { if ($num < 1 || $num > 100_000_000) { say($id, "Summani raqam bilan yozing."); return; } $ok = closeClaim((int)$c['id'], true, 0, $num); }
            state($id); say($id, $ok ? '✅ Bajarildi' : 'Murojaat allaqachon yopilgan'); return;
        case 'card': $n = preg_replace('/\D/', '', $text); if (strlen($n) !== 16 || !luhn($n)) { say($id, "Raqam noto'g'ri. 16 xonani tekshirib qayta yuboring."); return; }
            $type = cardType($n); tg('deleteMessage', ['chat_id' => $id, 'message_id' => $m['message_id']]);
            if (!$type) { say($id, "Bu Humo (9860) yoki Uzcard (8600, 5614) raqamiga o'xshamaydi."); return; }
            state($id, 'holder', ['n' => $n, 't' => $type]); say($id, strtoupper($type) . " *" . substr($n, -4) . " ✅\nKarta egasining ism-familiyasini yozing (mijozga ko'rinadi):"); return;
        case 'holder': $r = addCard($id, (string)$d['n'], (string)$d['t'], mb_substr($text, 0, 60)); state($id);
            say($id, ['trial' => "✅ Karta qo'shildi. 🎁 " . setting('trial_days') . " kunlik bepul sinov boshlandi!", 'ok' => "✅ Karta qo'shildi.", 'dup' => "Oxirgi 4 raqami bir xil karta allaqachon bor.", 'bad' => "Raqam noto'g'ri."][$r], kb([[b("🧪 Sinov to'lovi", 'test'), b('💳 Kartalarim', 'cards')]])); return;
        case 'climit': q('UPDATE cards SET day_limit=? WHERE id=? AND owner=?', [min($num, 1_000_000_000), $d['c'], $id]); break;
        case 'rot': if ($num < 1) { say($id, 'Raqam yozing.'); return; } q('UPDATE users SET rot=?,rot_n=? WHERE id=?', [$d['m'], min($num, 1_000_000_000), $id]); break;
        case 'wait': if ($num < 5 || $num > 60) { say($id, '5 dan 60 gacha yozing.'); return; } q('UPDATE users SET wait_min=? WHERE id=?', [$num, $id]); break;
        case 'shop': [$t, $site] = array_map('trim', explode('|', $text, 2)) + [1 => '']; if ($t === '') return;
            if (val('SELECT COUNT(*) FROM shops WHERE owner=?', [$id]) >= 10) { say($id, "10 tadan ko'p do'kon ochib bo'lmaydi."); return; }
            $key = 'tsh_' . rnd(20); q('INSERT INTO shops(owner,title,site,api_hash,secret) VALUES(?,?,?,?,?)', [$id, mb_substr($t, 0, 60), mb_substr($site, 0, 200), hash('sha256', $key), rnd(24)]); state($id);
            say($id, "✅ Do'kon ochildi.\n\n🔑 API kalit (faqat bir marta ko'rsatiladi):\n<code>$key</code>\n\nUni faqat serverda saqlang, sahifa kodiga yozmang.", kb([[b('🔗 Webhook manzili', 'shoph:' . val('SELECT MAX(id) FROM shops WHERE owner=?', [$id]))], [bu("📖 Qo'llanma", baseUrl() . '/docs.php')]])); say(admin(), "🏦 Yangi do'kon: " . h($t) . ' ' . h($site) . "\nEgasi: <code>$id</code> " . h($u['name'])); return;
        case 'hook': if (!publicHost($text)) { say($id, "Manzil https:// bilan boshlanishi va internetda ochiq bo'lishi kerak."); return; } q('UPDATE shops SET hook=? WHERE id=? AND owner=?', [$text, $d['s'], $id]); break;
        case 'link': $x = array_map('trim', explode('|', $text)); $a = (int)preg_replace('/\D/', '', $x[1] ?? '');
            if (count($x) < 2 || $x[0] === '' || ($a && ($a < 1000 || $a > 50_000_000))) { say($id, "Namuna: <code>Futbolka | 120000</code> (1 000 – 50 000 000)"); return; }
            $tok = rnd(8); q('INSERT INTO links(owner,token,title,amount,multi) VALUES(?,?,?,?,?)', [$id, $tok, mb_substr($x[0], 0, 60), $a, ($x[2] ?? '') === '1' ? 0 : 1]); state($id);
            say($id, "✅ Havola tayyor:\n<code>" . baseUrl() . "/?l=$tok</code>\n\nSaytga tugma:\n<code>" . h('<a href="' . baseUrl() . "/?l=$tok\">To'lash</a>") . '</code>'); return;
        case 'chplans': $c = row('SELECT * FROM channels WHERE id=? AND owner=?', [$d['c'], $id]); $out = [];
            foreach (preg_split('/\R/', norm($text)) as $ln) {
                if (!preg_match("/^(\\d+)\\s*(kun|elon|e'lon)\\s*[-—:]?\\s*([\\d ]+)$/u", trim($ln), $x)) continue; $pr = (int)str_replace(' ', '', $x[3]);
                if ($pr < 1000 || $pr > 50_000_000 || (int)$x[1] < 1 || (int)$x[1] > 1000) continue;
                if ($x[2] === 'kun') $out[] = ['days' => (int)$x[1], 'price' => $pr]; elseif ($c && $c['mode'] === 'write') $out[] = ['posts' => (int)$x[1], 'price' => $pr];
            }
            if (!$c || !$out) { say($id, "Tushunmadim. Namuna: <code>30 kun 20000</code>"); return; }
            q('UPDATE channels SET plans=? WHERE id=?', [json_encode(array_slice($out, 0, 8)), $c['id']]); state($id); say($id, '✅ Narxlar saqlandi. Endi sotuvni yoqing.', kb([[b($c['title'], "ch:{$c['id']}")]])); return;
        case 'adm': adminText($id, $d, $text); return;
        default: state($id); return;
    }
    state($id); say($id, '✅ Saqlandi');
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
    if (!$old) say($uid, "📢 «" . h($r['title']) . "» qo'shildi. Endi narxlarni yozing.", kb([[b('⚙️ Sozlash', "ch:{$r['id']}")]]));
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

// ---------------------------------------------------------------- platforma egasi
function adminHome(int $id): void {
    $a = fn($s, $x = []) => (int)val($s, $x);
    say($id, "👑 <b>Admin</b>\n\nFoydalanuvchilar: " . $a('SELECT COUNT(*) FROM users WHERE terms=1') . "\nUlangan: " . $a('SELECT COUNT(*) FROM users WHERE biz_on=1') . " · uzilgan (kartasi bor): " . $a('SELECT COUNT(*) FROM users WHERE biz_on=0 AND id IN (SELECT owner FROM cards)')
        . "\nSinovda: " . $a("SELECT COUNT(*) FROM users WHERE plan='trial' AND until>?", [now()]) . ' · pullik: ' . $a("SELECT COUNT(*) FROM users WHERE plan IN('intro','full','mini') AND until>?", [now()])
        . "\nObuna daromadi, 30 kun: <b>" . som($a("SELECT COALESCE(SUM(paid_amount),0) FROM invoices WHERE kind='sub' AND status='paid' AND paid_at>?", [now() - 30 * DAY])) . "</b> so'm\nTizimdan o'tgan tasdiqlar, 30 kun: " . som($a("SELECT COALESCE(SUM(paid_amount),0) FROM invoices WHERE status='paid' AND paid_at>?", [now() - 30 * DAY])) . " so'm\n\nUzcard avtomatik: " . (setting('uzcard_auto') === '1' ? '🟢' : "🔴 (admin tasdig'i bilan)"),
        kb([[b('🔎 Mijoz topish', 'adm:find'), b('💲 Narxlar', 'adm:price')], [b('📢 Hammaga xabar', 'adm:cast'), b('🔴 Uzilganlar', 'adm:off')], [b('Uzcard avtomatik: ' . (setting('uzcard_auto') === '1' ? "o'chirish" : 'yoqish'), 'adm:uz')], [b('📄 Xabar namunalari', 'adm:sample')]]));
}
function samples(): void {
    foreach (array_keys(BANK_BOTS) as $n) { $s = json_decode(kv("sample:$n") ?? '[]', true); say(admin(), "📄 <b>$n</b>" . ($s ? '' : ": hali xabar yo'q"));
        foreach ($s as $x) { $p = parseBank($x, now()); say(admin(), '<pre>' . h($x) . '</pre>' . ($p ? "✅ kirim: " . som(intdiv($p['amount'], 100)) . " so'm, *{$p['last4']}, " . date('H:i d.m', $p['ts']) : '➖ kirim emas deb o\'qildi')); } }
}
function adminUser(int $id, int $uid): void {
    $u = user($uid); if (!$u) { say($id, 'Topilmadi'); return; }
    say($id, '👤 <b>' . h($u['name']) . '</b> ' . ($u['username'] ? '@' . h($u['username']) : '') . "\n<code>$uid</code>\nTarif: " . planName($u) . "\nUlanish: " . ($u['biz_on'] ? '🟢' : '🔴') . "\n30 kun: " . som(turnover($uid)) . " so'm\nDo'konlar: " . h(implode(', ', array_column(rows("SELECT title||' '||site t FROM shops WHERE owner=?", [$uid]), 't')) ?: '—'),
        kb([[b($u['blocked'] ? '🟢 Blokdan chiqarish' : '⛔ Bloklash', "adm:blk:$uid"), b('🎁 30 kun berish', "adm:gift:$uid")]]));
}
function adminButton(int $id, array $p, array $cb): string {
    switch ($p[1]) {
        case 'find': state($id, 'adm', ['a' => 'find']); say($id, 'ID yoki @username yuboring.'); break;
        case 'price': state($id, 'adm', ['a' => 'price']); say($id, "7 ta raqam yozing: birinchi oy, Mini, keyin 5 ta tarif.\nHozir:\n<code>" . setting('intro_price') . ' ' . setting('mini_price') . ' ' . implode(' ', array_column(tiers(), 1)) . '</code>'); break;
        case 'cast': state($id, 'adm', ['a' => 'cast']); say($id, "Hammaga boradigan matnni yozing. Yuborishdan oldin tasdiqlaysiz."); break;
        case 'castgo': $t = kv('cast') ?? ''; if ($t === '') return 'Matn topilmadi'; q('DELETE FROM kv WHERE k=?', ['cast']); q('INSERT INTO outbox(uid,text) SELECT id,? FROM users WHERE terms=1 AND blocked=0', [$t]); edit($cb, '✅ Navbatga qo\'yildi.'); break;
        case 'off': $r = rows('SELECT id,name,username FROM users WHERE biz_on=0 AND id IN (SELECT owner FROM cards) LIMIT 40'); say($id, "🔴 Uzilganlar:\n" . (implode("\n", array_map(fn($x) => "• <code>{$x['id']}</code> " . h($x['name']) . ($x['username'] ? ' @' . h($x['username']) : ''), $r)) ?: "yo'q")); break;
        case 'uz': kv('set:uzcard_auto', setting('uzcard_auto') === '1' ? '0' : '1'); adminHome($id); break;
        case 'sample': samples(); break;
        case 'blk': if ((int)$p[2] !== admin()) q('UPDATE users SET blocked=1-blocked WHERE id=?', [$p[2]]); adminUser($id, (int)$p[2]); break;
        case 'gift': extendPlan((int)$p[2], 'full', 30); say((int)$p[2], '🎁 Sizga 30 kunlik tarif berildi.'); adminUser($id, (int)$p[2]); break;
    }
    return '';
}
function adminText(int $id, array $d, string $text): void {
    if ($d['a'] === 'find') { state($id); $r = ctype_digit($text) ? (int)$text : (int)val('SELECT id FROM users WHERE lower(username)=?', [strtolower(ltrim($text, '@'))]); adminUser($id, $r); }
    if ($d['a'] === 'price') { $n = array_map('intval', preg_split('/\s+/', $text)); if (count($n) !== 7 || min($n) < 1000) { say($id, '7 ta raqam kerak, har biri kamida 1000.'); return; } state($id); kv('set:intro_price', (string)$n[0]); kv('set:mini_price', (string)$n[1]); kv('set:tiers', implode(',', array_slice($n, 2))); say($id, '✅ Narxlar yangilandi.'); }
    if ($d['a'] === 'cast') { state($id); kv('cast', h($text), 3600); say($id, "Shunday boradi:\n\n" . h($text), kb([[b('📤 ' . val('SELECT COUNT(*) FROM users WHERE terms=1 AND blocked=0') . ' kishiga yuborish', 'adm:castgo')]])); }
}
