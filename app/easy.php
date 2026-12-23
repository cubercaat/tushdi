<?php
declare(strict_types=1);
// Oson kiritish: har qadamda bitta savol. Hech qanday maxsus belgi yozilmaydi.
function askKb(array $rows = []): array { $rows[] = [b('✖️ Bekor qilish', 'x')]; return kb($rows); }
/** "120 000", "120000 so'm", "120 ming", "1,5 mln" -> 120000. Tushunarsiz: 0 */
function readSum(string $t): int {
    if (!preg_match("/^([\\d\\s.,]+?)\\s*(ming|mln|million|k)?\\s*(so'm|som|sum|uzs)?\\.?$/u", trim(norm($t)), $m)) return 0;
    $k = $m[2] ?? '';
    if ($k !== '') return (int)round((float)str_replace([' ', ','], ['', '.'], $m[1]) * ($k === 'ming' || $k === 'k' ? 1000 : 1000000));
    $d = preg_replace('/\D/', '', $m[1]); return strlen($d) > 9 ? 0 : (int)$d;
}
function sumOk(int $s): bool { return $s >= 1000 && $s <= 50000000; }
const SUM_HELP = "Narxni raqam bilan yozing, masalan <code>120000</code> yoki <code>120 ming</code>.\nEng kami 1 000, eng ko'pi 50 000 000 so'm.";
function askHolder(int $id, string $n, string $type): void {
    $old = row("SELECT holder FROM cards WHERE owner=? AND holder<>'' ORDER BY id DESC", [$id]);
    state($id, 'e_holder', ['n' => $n, 't' => $type, 'h' => $old['holder'] ?? '']);
    say($id, "✅ " . strtoupper($type) . ' •••• ' . substr($n, -4) . "\n\n<b>2/2.</b> Karta egasining ismini yozing. Mijoz pul o'tkazayotganda shuni ko'radi.\nMasalan: <code>ALI VALIYEV</code>", askKb($old ? [[b('👤 ' . $old['holder'], 'e_hold')]] : []));
}
function saveCard(int $id, array $d, string $holder): void {
    $r = addCard($id, (string)$d['n'], (string)$d['t'], mb_strtoupper(mb_substr($holder, 0, 40))); state($id);
    $t = ['trial' => "🎉 <b>Karta qo'shildi!</b>\n🎁 " . setting('trial_days') . " kunlik bepul sinov boshlandi.", 'ok' => "🎉 <b>Karta qo'shildi!</b>", 'dup' => 'Bu karta (yoki oxirgi 4 raqami bir xil karta) allaqachon bor.', 'bad' => "Raqam noto'g'ri."][$r];
    if (!user($id)['biz_on']) say($id, "$t\n\nEndi oxirgi qadam: Telegramni ulang.", kb([[b('🔌 Telegram ulash', 'connect')], [b("➕ Yana karta qo'shish", 'card+')]]));
    else say($id, "$t\n\nEndi sinab ko'ring.", kb([[b("🧪 Sinov to'lovi", 'test')], [b("➕ Yana karta qo'shish", 'card+'), b('💳 Kartalarim', 'cards')]]));
}
function saveLink(int $id, string $title, int $sum): void {
    $tok = rnd(8); q('INSERT INTO links(owner,token,title,amount) VALUES(?,?,?,?)', [$id, $tok, $title, $sum]); $lid = lastId(); state($id); $url = baseUrl() . "/?l=$tok";
    say($id, "🎉 <b>Havola tayyor!</b>\n\n📝 " . h($title) . "\n💰 " . ($sum ? som($sum) . " so'm" : 'mijoz o\'zi yozadi') . "\n\n<code>$url</code>\n\nShuni mijozga yuboring. Pul tushsa, sizga xabar keladi.",
        kb([[['text' => '📋 Nusxalash', 'copy_text' => ['text' => $url]], bu('📤 Yuborish', 'https://t.me/share/url?url=' . rawurlencode($url) . '&text=' . rawurlencode($title))], [bu("👀 Ko'rish", $url), b('🔂 Bir martalik qilish', "e_once:$lid")], [b('➕ Yana havola', 'link+')]]));
}
function saveShop(int $id, string $title, string $site): void {
    $key = 'tsh_' . rnd(20); q('INSERT INTO shops(owner,title,site,api_hash,secret) VALUES(?,?,?,?,?)', [$id, $title, $site, hash('sha256', $key), rnd(24)]); $sid = lastId(); state($id);
    say($id, "🎉 <b>Do'kon ochildi!</b>\n\n🔑 API kalit (faqat bir marta ko'rsatiladi):\n<code>$key</code>\n\nUni dasturchingizga bering. Boshqa hech kimga ko'rsatmang.", kb([[['text' => '📋 Kalitni nusxalash', 'copy_text' => ['text' => $key]]], [b('🔗 Webhook manzili', "shoph:$sid"), bu('📖 Kod namunalari', baseUrl() . '/docs.php')]]));
    if ($id !== admin()) say(admin(), "🏦 Yangi do'kon: " . h($title) . ' ' . h($site) . "\nEgasi: <code>$id</code>");
}
function askPlan(int $id, array $c): void {
    state($id); $n = $c['id']; $k = [[b('7 kun', "e_pl:$n:d7"), b('30 kun', "e_pl:$n:d30")], [b('90 kun', "e_pl:$n:d90"), b('365 kun', "e_pl:$n:d365")]];
    if ($c['mode'] === 'write') $k[] = [b("1 ta e'lon", "e_pl:$n:p1"), b("5 ta e'lon", "e_pl:$n:p5"), b("10 ta e'lon", "e_pl:$n:p10")];
    if ($c['plans'] !== '[]') $k[] = [b('🗑 Hamma narxni o\'chirish', "e_plx:$n")];
    say($id, '💰 <b>' . h($c['title']) . "</b>\n\nQaysi muddatni sotasiz?", askKb($k));
}
/** Tugma. null = bizniki emas; aks holda qalqib chiquvchi matn. */
function easyButton(array $u, array $p, array $cb): ?string {
    $id = (int)$u['id']; $n = (int)($p[1] ?? 0); $d = json_decode($u['sdata'], true) ?: [];
    $chan = fn() => row('SELECT * FROM channels WHERE id=? AND owner=?', [$n, $id]);
    switch ($p[0]) {
        case 'x': state($id); edit($cb, 'Bekor qilindi.'); return '';
        case 'card+': state($id, 'e_card'); say($id, "💳 <b>Karta qo'shish</b>\n\n<b>1/2.</b> 16 xonali karta raqamini yozing.\nMasalan: <code>9860 1234 5678 9012</code>\n\nHumo yoki Uzcard ekanini o'zim aniqlayman. Muddat va SMS kod kerak emas.\nFaqat o'z nomingizdagi karta.", askKb()); return '';
        case 'e_type': if ($u['state'] !== 'e_type' || !in_array($p[1] ?? '', ['humo', 'uzcard'], true)) return 'Qaytadan boshlang'; askHolder($id, (string)$d['n'], $p[1]); return '';
        case 'e_hold': if ($u['state'] !== 'e_holder' || empty($d['h'])) return 'Qaytadan boshlang'; saveCard($id, $d, (string)$d['h']); return '';
        case 'link+': if ($u['plan'] === 'mini' && $id !== admin()) return reason('mini'); state($id, 'e_link'); say($id, "🔗 <b>To'lov havolasi</b>\n\n<b>1/2.</b> Nima sotasiz? Nomini yozing.\nMasalan: <code>Futbolka</code>", askKb()); return '';
        case 'e_free': if ($u['state'] !== 'e_linkp') return 'Qaytadan boshlang'; saveLink($id, (string)$d['t'], 0); return '';
        case 'e_once': return q('UPDATE links SET multi=0 WHERE id=? AND owner=?', [$n, $id])->rowCount() ? "Tayyor: bitta to'lovdan keyin havola o'zi yopiladi." : 'Havola topilmadi';
        case 'shop+': if (val('SELECT COUNT(*) FROM shops WHERE owner=?', [$id]) >= 10) return "10 tadan ko'p do'kon ochib bo'lmaydi."; state($id, 'e_shop'); say($id, "🏦 <b>Yangi do'kon</b>\n\n<b>1/2.</b> Do'kon yoki bot nomini yozing.", askKb()); return '';
        case 'e_nosite': if ($u['state'] !== 'e_site') return 'Qaytadan boshlang'; saveShop($id, (string)$d['t'], ''); return '';
        case 'chp': if (!$c = $chan()) return ''; askPlan($id, $c); return '';
        case 'e_plx': if (!$chan()) return ''; q("UPDATE channels SET plans='[]',active=0 WHERE id=?", [$n]); askPlan($id, $chan()); return "O'chirildi";
        case 'e_pl': $c = $chan(); if (!$c || !preg_match('/^([dp])(\d{1,3})$/', $p[2] ?? '', $m) || ($m[1] === 'p' && $c['mode'] !== 'write')) return ''; state($id, 'e_price', ['c' => $n, 'k' => $m[1] === 'd' ? 'days' : 'posts', 'n' => (int)$m[2]]);
            say($id, '<b>' . $m[2] . ($m[1] === 'd' ? ' kun' : " ta e'lon") . "</b> necha so'm? Narxini yozing.\nMasalan: <code>20000</code>", askKb()); return '';
    }
    return null;
}
/** Matn. true = shu yerda ishlandi. */
function easyState(array $u, array $m, string $text): bool {
    $id = (int)$u['id']; $s = $u['state']; if (strncmp($s, 'e_', 2) !== 0) return false;
    $d = json_decode($u['sdata'], true) ?: [];
    if ($text === '') { say($id, 'Matn qilib yozing.', askKb()); return true; }
    if ($s === 'e_card') {
        $n = preg_replace('/\D/', '', $text); $c = strlen($n);
        if ($c !== 16) { say($id, $c ? "Karta raqami 16 ta bo'ladi, siz <b>$c</b> ta yozdingiz. Qaytadan yozing." : '16 ta raqamni yozing.', askKb()); return true; }
        if (!luhn($n)) { say($id, "Bitta raqamda xato bor shekilli. Kartaga qarab, qaytadan yozing.", askKb()); return true; }
        tg('deleteMessage', ['chat_id' => $id, 'message_id' => $m['message_id']]);
        if ($t = cardType($n)) { askHolder($id, $n, $t); return true; }
        state($id, 'e_type', ['n' => $n]); say($id, '•••• ' . substr($n, -4) . "\nBu qaysi karta?", askKb([[b('Humo', 'e_type:humo'), b('Uzcard', 'e_type:uzcard')]])); return true;
    }
    if ($s === 'e_type') { say($id, 'Yuqoridagi tugmadan tanlang: Humo yoki Uzcard.'); return true; }
    if ($s === 'e_holder') { if (preg_match('/\d{4}/', $text)) say($id, 'Bu yerga ism yoziladi, raqam emas.', askKb()); else saveCard($id, $d, $text); return true; }
    if ($s === 'e_link') { $t = mb_substr($text, 0, 60); state($id, 'e_linkp', ['t' => $t]); say($id, '📝 ' . h($t) . "\n\n<b>2/2.</b> Narxi necha so'm?\nMasalan: <code>120000</code> yoki <code>120 ming</code>", askKb([[b("✍️ Summani mijoz o'zi yozsin", 'e_free')]])); return true; }
    if ($s === 'e_linkp') { $n = readSum($text); if (!sumOk($n)) say($id, SUM_HELP, askKb([[b("✍️ Summani mijoz o'zi yozsin", 'e_free')]])); else saveLink($id, (string)$d['t'], $n); return true; }
    if ($s === 'e_shop') { $t = mb_substr($text, 0, 60); state($id, 'e_site', ['t' => $t]); say($id, '🏦 ' . h($t) . "\n\n<b>2/2.</b> Sayt yoki bot manzilini yozing.\nMasalan: <code>sayt.uz</code> yoki <code>@botim</code>", askKb([[b("⏭ Hozircha yo'q", 'e_nosite')]])); return true; }
    if ($s === 'e_site') { saveShop($id, (string)$d['t'], mb_substr($text, 0, 200)); return true; }
    if ($s === 'e_price') {
        $n = readSum($text); if (!sumOk($n)) { say($id, SUM_HELP, askKb()); return true; }
        $c = row('SELECT * FROM channels WHERE id=? AND owner=?', [$d['c'], $id]); state($id); if (!$c) return true;
        $k = (string)$d['k']; $pl = array_values(array_filter(json_decode($c['plans'], true), fn($x) => ($x[$k] ?? 0) !== $d['n'])); $pl[] = [$k => (int)$d['n'], 'price' => $n];
        usort($pl, fn($a, $b) => $a['price'] <=> $b['price']); q('UPDATE channels SET plans=? WHERE id=?', [json_encode(array_slice($pl, 0, 8)), $c['id']]);
        say($id, "✅ Saqlandi:\n" . implode("\n", array_map(fn($x) => '• ' . planLabel($x), $pl)), kb([[b('➕ Yana narx', "chp:{$c['id']}")], [b($c['active'] ? '📢 Kanal sahifasi' : '▶️ Sotuvni yoqish', ($c['active'] ? 'ch:' : 'cha:') . $c['id'])]])); return true;
    }
    state($id); return true;
}
