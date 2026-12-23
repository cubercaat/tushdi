<?php
declare(strict_types=1);
// Mini App amallari. Kim ekanini faqat Telegram imzolagan initData aytadi, so'rovdagi ID'ga ishonilmaydi.
class MiniErr extends RuntimeException {}

/** initData imzosini tekshiradi. Qaytaradi: Telegram foydalanuvchisi yoki null. */
function miniAuth(string $init): ?array {
    if ($init === '' || strlen($init) > 8192) return null;
    parse_str($init, $p); $hash = $p['hash'] ?? ''; unset($p['hash']);
    if (!is_string($hash) || !isset($p['user'], $p['auth_date'])) return null;
    ksort($p); $s = [];
    foreach ($p as $k => $v) { if (!is_string($v)) return null; $s[] = "$k=$v"; }
    if (!hash_equals(hash_hmac('sha256', implode("\n", $s), hash_hmac('sha256', (string)cfg('bot_token'), 'WebAppData', true)), $hash)) return null;
    if ((int)$p['auth_date'] < now() - DAY || (int)$p['auth_date'] > now() + 300) return null;
    $u = json_decode($p['user'], true);
    return is_array($u) && !empty($u['id']) ? $u : null;
}
function sumOk(int $s): bool { return $s >= 1000 && $s <= 50000000; }
function needSum(int $s): int { if (!sumOk($s)) throw new MiniErr("Summa 1 000 dan 50 000 000 so'mgacha bo'ladi"); return $s; }
function needText($v, int $max, string $err): string { $v = mb_substr(trim((string)$v), 0, $max); if ($v === '') throw new MiniErr($err); return $v; }
function mine(string $table, int $id, int $owner): array { // $table faqat koddan keladi
    $r = row("SELECT * FROM $table WHERE id=? AND owner=?", [$id, $owner]); if (!$r) throw new MiniErr('Topilmadi, sahifani yangilang'); return $r;
}
/** Karta raqami ilovaga to'liq yuborilmaydi: faqat boshi va oxirgi 4 raqam. */
function cardMask(string $n): string { return substr($n, 0, 4) . ' •••• •••• ' . substr($n, -4); }
/** Qidiruv sharti: raqam bo'lsa to'lov raqami yoki summa, aks holda nom va buyurtma. */
function paySearch(string $q, array &$arg): string {
    $q = trim(mb_substr($q, 0, 60)); if ($q === '') return '';
    $n = preg_replace('/[\s#]/u', '', $q); if (ctype_digit($n) && strlen($n) < 13) { array_push($arg, (int)$n, (int)$n, (int)$n, (int)$n); return ' AND (i.id=? OR i.amount=? OR i.base=? OR i.paid_amount=?)'; }
    $l = '%' . addcslashes($q, '%_\\') . '%'; array_push($arg, $l, $l); return " AND (i.title LIKE ? ESCAPE '\\' OR i.ref LIKE ? ESCAPE '\\')";
}
/** Shubha belgilari: [mijoz ID => sabablar]. Bu hukm emas, "ko'rib chiqing" degan ishora. */
const RISKWORDS = '~\b(stavka|stafka|kazino|casino|казино|ставк\w*|1x\s?bet|mostbet|melbet|linebet|aviator|slot|zakladka|закладк\w*|наркот\w*|narkotik|обнал\w*|obnal|пробив|probiv|vzlom|взлом|piramida|пирамид\w*|yutuq|sovrin|выигры\w*|ikki barobar|kafolatli daromad|гарант\w* доход)\b~iu';
function risks(): array {
    $o = []; $m = now() - 30 * DAY; $add = function ($id, string $t) use (&$o) { if ((int)$id !== admin()) $o[(int)$id][] = $t; };
    foreach (rows('SELECT a.owner,b.owner other,u.blocked FROM cards a JOIN cards b ON b.number=a.number AND b.owner<>a.owner JOIN users u ON u.id=b.owner GROUP BY a.owner,b.owner') as $r) $add($r['owner'], ($r['blocked'] ? 'Kartasi bloklangan hisobda ham bor: ' : 'Shu karta boshqa hisobda ham bor: ') . $r['other']);
    foreach (rows("SELECT owner,COUNT(*) n FROM claims WHERE status='rejected' AND created>? GROUP BY owner HAVING n>=3", [$m]) as $r) $add($r['owner'], "Rad etilgan murojaatlari ko'p: {$r['n']} ta");
    foreach (rows("SELECT owner,COUNT(*) n FROM claims WHERE status='open' AND answered=0 AND created<? GROUP BY owner HAVING n>=2", [now() - DAY]) as $r) $add($r['owner'], "Mijozlariga 1 kundan beri javob bermayapti: {$r['n']} ta");
    foreach (rows("SELECT u.id,SUM(i.paid_amount) s FROM users u JOIN invoices i ON i.owner=u.id AND i.status='paid' WHERE u.created>? GROUP BY u.id HAVING s>=5000000", [now() - 7 * DAY]) as $r) $add($r['id'], 'Yangi hisob, tushumi katta: ' . som((int)$r['s']) . " so'm");
    $seen = []; foreach (rows("SELECT owner,title||' '||descr t FROM links UNION ALL SELECT owner,title||' '||goal_title FROM donates UNION ALL SELECT owner,title FROM channels UNION ALL SELECT owner,title||' '||site FROM shops UNION ALL SELECT id,name FROM users WHERE terms=1") as $r)
        if (preg_match(RISKWORDS, (string)$r['t'], $x) && !isset($seen[$k = $r['owner'] . mb_strtolower($x[0])])) { $seen[$k] = 1; $add($r['owner'], "Shubhali so'z: «{$x[0]}»"); }
    return $o;
}
/** Adminga har bir yangi belgi haqida bir marta xabar. */
function riskAlert(): void {
    foreach (risks() as $id => $why) {
        $u = user($id); if (!$u || $u['blocked']) continue; $new = array_filter($why, fn($t) => kv($k = "risk:$id:" . md5(preg_replace('/: [\d ]+.*$/u', '', $t))) === null && kv($k, '1') !== null);
        if ($new) say(admin(), "🔎 <b>Tekshirib ko'ring</b>\n" . h($u['name']) . ($u['username'] ? ' @' . h($u['username']) : '') . "\n\n• " . implode("\n• ", array_map('h', $new)), kb([[wa("Mijozni ko'rish", "auser$id")]]));
    }
}
function admUser(int $n): array {
    $u = user($n); $m = now() - 30 * DAY; $c = fn($s, $x = []) => (int)val($s, array_merge([$n], $x)); $a = row("SELECT COUNT(*) n,COALESCE(SUM(paid_amount),0) s FROM invoices WHERE owner=? AND status='paid'", [$n]); $ref = $u['ref_by'] ? user((int)$u['ref_by']) : null;
    return ['id' => $n, 'name' => $u['name'], 'username' => (string)$u['username'], 'plan' => planName($u), 'biz' => (int)$u['biz_on'], 'blocked' => (int)$u['blocked'], 'me' => $n === admin(), 'turn' => turnover($n), 'risk' => risks()[$n] ?? [],
        'since' => date('d.m.Y', (int)$u['created']), 'bank' => $u['last_notice'] ? date('d.m.Y H:i', (int)$u['last_notice']) : '', 'ref' => $ref ? $ref['name'] : '', 'refs' => $c('SELECT COUNT(*) FROM users WHERE ref_by=?'), 'spent' => (int)val("SELECT COALESCE(SUM(paid_amount),0) FROM invoices WHERE kind='sub' AND payer=? AND status='paid'", [$n]),
        'all' => ['n' => (int)$a['n'], 's' => (int)$a['s']], 'bad' => $c("SELECT COUNT(*) FROM invoices WHERE owner=? AND status='expired' AND card_id>0 AND started>?", [$m]), 'claims' => ['all' => $c('SELECT COUNT(*) FROM claims WHERE owner=?'), 'open' => $c("SELECT COUNT(*) FROM claims WHERE owner=? AND status='open'"), 'no' => $c("SELECT COUNT(*) FROM claims WHERE owner=? AND status='rejected'")],
        'cards' => array_map(fn($x) => ['t' => ucfirst($x['type']), 'n' => cardMask($x['number']), 'h' => $x['holder'], 'on' => (int)$x['active']], rows('SELECT * FROM cards WHERE owner=? ORDER BY id LIMIT 30', [$n])),
        'links' => array_map(fn($x) => ['t' => $x['title'], 'd' => $x['descr'], 's' => (int)$x['amount'], 'on' => (int)$x['active']], rows('SELECT * FROM links WHERE owner=? ORDER BY id DESC LIMIT 30', [$n])),
        'chans' => array_map(fn($x) => ['t' => $x['title'], 'on' => (int)$x['active'], 'm' => (int)val('SELECT COUNT(*) FROM members WHERE channel_id=? AND (until>? OR posts>0)', [$x['id'], now()])], rows('SELECT * FROM channels WHERE owner=? LIMIT 30', [$n])),
        'shops' => array_map(fn($x) => ['t' => $x['title'], 's' => $x['site']], rows('SELECT title,site FROM shops WHERE owner=? LIMIT 30', [$n])),
        'pays' => array_map(fn($i) => ['url' => ''] + payRow($i), rows(PAYSQL . " AND i.status<>'new' ORDER BY i.id DESC LIMIT 15", [$n]))];
}
const PAYFILTER = ['paid' => " AND i.status='paid'", 'pending' => " AND i.status='pending'", 'bad' => " AND i.status IN('expired','cancelled') AND i.card_id>0"];
function claimScope(int $uid): string { return "(c.owner=$uid OR c.owner IN (SELECT owner FROM staff WHERE uid=$uid))"; }
function payRow(array $i): array {
    return ['id' => (int)$i['id'], 'st' => $i['status'], 'sum' => (int)($i['paid_amount'] ?: $i['amount'] ?: $i['base']), 'at' => date('d.m H:i', (int)($i['paid_at'] ?: $i['started'] ?: $i['created'])),
        'title' => $i['title'] !== '' ? $i['title'] : ($i['kind'] === 'order' ? (string)$i['ref'] : ''), 'ref' => $i['kind'] === 'order' ? (string)$i['ref'] : '', 'made' => date('d.m.Y H:i', (int)($i['started'] ?: $i['created'])), 'done' => $i['paid_at'] ? date('d.m.Y H:i', (int)$i['paid_at']) : '', 'want' => (int)($i['amount'] ?: $i['base']), 'card' => $i['type'] ? ucfirst($i['type']) . ' *' . ($i['last4'] ?? '') : '', 'url' => payUrl($i)];
}
const PAYSQL = 'SELECT i.*,c.last4 FROM invoices i LEFT JOIN cards c ON c.id=i.card_id WHERE i.owner=?';
function statRow(int $o, int $from): array { $r = row("SELECT COUNT(*) n, COALESCE(SUM(paid_amount),0) s FROM invoices WHERE owner=? AND status='paid' AND paid_at>=?", [$o, $from]); return ['n' => (int)$r['n'], 's' => (int)$r['s']]; }
function linkView(array $x): array { return ['id' => (int)$x['id'], 'title' => $x['title'], 'sum' => (int)$x['amount'], 'multi' => (int)$x['multi'], 'give' => $x['give'], 'left' => $x['give'] === 'codes' ? max(0, giveFree($x)) : 0, 'file' => $x['give_name'], 'text' => $x['give'] === 'text' ? $x['give_text'] : '', 'descr' => $x['descr'], 'n' => (int)($x['n'] ?? 0), 'got' => (int)($x['got'] ?? 0), 'url' => baseUrl() . '/?l=' . $x['token']]; }
function chanView(array $c): array {
    $pl = json_decode($c['plans'], true) ?: [];
    return ['id' => (int)$c['id'], 'title' => $c['title'], 'on' => (int)$c['active'], 'mode' => $c['mode'], 'group' => $c['chat_type'] !== 'channel', 'url' => botLink('c_' . $c['id']),
        'members' => (int)val('SELECT COUNT(*) FROM members WHERE channel_id=? AND (until>? OR posts>0)', [$c['id'], now()]), 'plans' => array_map(fn($p) => ['t' => isset($p['posts']) ? $p['posts'] . " ta e'lon" : $p['days'] . ' kun', 'p' => (int)$p['price']], $pl)];
}
function claimView(array $c, bool $full = false): array {
    $i = invoice((int)$c['invoice_id']); $card = $i['card_id'] ? row('SELECT * FROM cards WHERE id=?', [$i['card_id']]) : null;
    $r = ['id' => (int)$c['id'], 'st' => $c['status'], 'inv' => (int)$i['id'], 'sum' => (int)$i['amount'], 'title' => $i['title'] !== '' ? $i['title'] : ($i['kind'] === 'order' ? $i['ref'] : ''), 'at' => date('d.m H:i', (int)$c['created']), 'found' => (int)$c['notice_id'] > 0, 'answered' => (int)$c['answered']];
    if (!$full) return $r;
    $r += ['card' => $card ? ucfirst($card['type']) . ' *' . $card['last4'] : '', 'start' => date('d.m H:i', (int)$i['started']), 'paid' => (int)$i['paid_amount']];
    $r['money'] = array_map(fn($n) => ['id' => (int)$n['id'], 'sum' => intdiv((int)$n['amount'], 100), 'at' => date('H:i', (int)$n['ts'])], $c['status'] === 'open' ? candidates($i) : []);
    $r['chat'] = array_map(fn($m) => ['id' => (int)$m['id'], 's' => $m['side'], 't' => $m['text'], 'f' => $m['file'] !== '', 'h' => date('H:i', (int)$m['created'])], rows('SELECT * FROM chat WHERE claim_id=? ORDER BY id LIMIT 300', [$c['id']]));
    return $r;
}
/** Chatdagi chek fayli: [mime, baytlar]. Faqat shu murojaatga huquqi bor odamga. */
function miniFile(array $u, int $msg): ?array {
    $m = row('SELECT h.file,c.owner FROM chat h JOIN claims c ON c.id=h.claim_id WHERE h.id=?', [$msg]);
    if (!$m || $m['file'] === '' || !inTeam((int)$u['id'], (int)$m['owner'])) return null;
    if (str_starts_with($m['file'], 'tg:')) {
        $f = tg('getFile', ['file_id' => explode(':', $m['file'])[1]])['result'] ?? null; if (!$f || empty($f['file_path']) || ($f['file_size'] ?? 0) > 8 << 20) return null;
        $c = curl_init('https://api.telegram.org/file/bot' . cfg('bot_token') . '/' . $f['file_path']); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_FAILONERROR => true]); $b = curl_exec($c);
    } else $b = @file_get_contents(T_DATA . '/files/' . basename($m['file']));
    if (!is_string($b) || $b === '') return null;
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->buffer($b);
    return in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true) ? [$mime, $b] : null;
}
function bootView(array $u): array {
    $id = (int)$u['id']; $wait = (int)val('SELECT COUNT(*) FROM claims c WHERE c.status=? AND ' . claimScope($id), ['open']);
    $lost = !$u['biz_on'] && $u['biz_id'] !== '';
    return ['lang' => langOf($id), 'upmax' => upMax(), 'name' => $u['name'], 'username' => (string)$u['username'], 'bizLost' => $lost, 'bank' => $u['last_notice'] ? date('d.m H:i', (int)$u['last_notice']) : '', 'plan_id' => $id === admin() ? 'owner' : (planOk($u) ? $u['plan'] : ''), 'admin' => $id === admin(), 'terms' => (int)$u['terms'], 'staff' => (bool)row('SELECT 1 FROM staff WHERE uid=?', [$id]), 'biz' => (int)$u['biz_on'], 'cards' => (int)val('SELECT COUNT(*) FROM cards WHERE owner=? AND active=1', [$id]),
        'plan' => planName($u), 'planOk' => planOk($u), 'hasPlan' => $u['plan'] !== '' || $id === admin(), 'claims' => $wait, 'bot' => (string)cfg('bot_username'), 'support' => cfg('support') ?: 'zafarx', 'trial' => (int)setting('trial_days'), 'docs' => baseUrl() . '/docs.php'];
}

/** Mahsulot fayli: veb-papkadan tashqariga saqlanadi. Qaytaradi: vaqtinchalik kalit. */
function miniUpload(array $u, ?array $f): array {
    $id = (int)$u['id']; if (!$u['terms'] || ($u['blocked'] && $id !== admin())) throw new MiniErr("Ruxsat yo'q");
    if (!$f || !in_array($f['error'], [0], true)) throw new MiniErr('Fayl juda katta yoki yuklanmadi. Kattaroq fayl uchun havolasini matn qilib bering');
    if (!allow("up$id", 20, 3600)) throw new MiniErr("Birozdan keyin urinib ko'ring"); if ($f['size'] < 1 || $f['size'] > upMax()) throw new MiniErr('Fayl juda katta yoki yuklanmadi. Kattaroq fayl uchun havolasini matn qilib bering');
    $name = trim(preg_replace('~[\\p{C}/\\\\:*?"<>|]+~u', ' ', (string)$f['name']) ?? ''); $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, GOODS_EXT, true)) throw new MiniErr('Bu turdagi fayl mumkin emas. ZIP, PDF, rasm, audio yoki video yuklang');
    $used = 0; foreach (glob(goodsDir() . "/{$id}_*") ?: [] as $x) $used += filesize($x); if ($used + $f['size'] > GOODS_QUOTA) throw new MiniErr("Fayllar uchun joy tugadi (200 MB). Eski havolalarni o'chiring");
    $key = rnd(8); $file = "{$id}_$key"; if (!(isset($GLOBALS['fake_tg']) ? copy($f['tmp_name'], goodsDir() . "/$file") : move_uploaded_file($f['tmp_name'], goodsDir() . "/$file"))) throw new MiniErr('Saqlanmadi, qayta urining');
    if (mb_strlen($name) > 80) $name = mb_substr($name, 0, 70) . ".$ext"; kv("up:$id:$key", json_encode([$file, $name], JSON_UNESCAPED_UNICODE), DAY); return ['key' => $key, 'name' => $name];
}

/** Bitta amal. Xato bo'lsa MiniErr. */
function miniApi(array $u, string $a, array $d): array {
    $id = (int)$u['id']; $n = (int)($d['id'] ?? 0);
    if ($u['blocked'] && $id !== admin() && !in_array($a, ['offer', 'offer_buy'], true)) throw new MiniErr('Akkauntingiz bloklangan');
    // Shartlarsiz: faqat xaridor, yordamchi admin va yordam bo'limi
    if (!$u['terms'] && !in_array($a, ['boot', 'terms', 'help', 'set_lang', 'offer', 'offer_buy', 'claims', 'claim', 'claim_ok', 'claim_manual', 'claim_no', 'claim_msg'], true)) throw new MiniErr('Avval shartlarni qabul qiling');
    if (strncmp($a, 'adm', 3) === 0) { if ($id !== admin()) throw new MiniErr("Ruxsat yo'q"); return miniAdmin($a, $d, $n); }
    if (strncmp($a, 'claim', 5) === 0) return miniClaims($u, $a, $d, $n);
    switch ($a) {
        case 'boot': return bootView($u) + ['rules' => array_map(fn($r) => L(langOf($id), $r), RULES)];
        case 'terms': if (!$u['terms'] && !$u['biz_on']) sendConn($id); q('UPDATE users SET terms=1 WHERE id=?', [$id]); return bootView(user($id));
        case 'conn_send': if (!allow("conn$id", 3, 600)) throw new MiniErr('Yuborilgan, chatni oching'); sendConn($id); return [];
        case 'help': return ['list' => array_map(fn($k, $t) => ['k' => $k, 't' => L(langOf($id), $t[0]), 'h' => L(langOf($id), $t[1]), 'b' => array_map(fn($b) => [L(langOf($id), $b[0]), $b[1]], $t[2])], array_keys(helpTopics()), helpTopics())];
        case 'home':
            $day = []; foreach (rows("SELECT date(paid_at,'unixepoch','+5 hours') d,SUM(paid_amount) s FROM invoices WHERE owner=? AND status='paid' AND paid_at>=? GROUP BY 1", [$id, dayStart() - 6 * DAY]) as $r) $day[$r['d']] = (int)$r['s'];
            $bars = []; $wd = ['Ya', 'Du', 'Se', 'Ch', 'Pa', 'Ju', 'Sh']; for ($i = 6; $i >= 0; $i--) { $t = dayStart() - $i * DAY; $bars[] = ['d' => $wd[(int)date('w', $t)], 's' => $day[date('Y-m-d', $t)] ?? 0]; }
            return ['me' => bootView($u), 'today' => statRow($id, dayStart()), 'week' => statRow($id, now() - 7 * DAY), 'month' => statRow($id, now() - 30 * DAY), 'bars' => $bars, 'last' => array_map('payRow', rows(PAYSQL . " AND i.status<>'new' ORDER BY i.id DESC LIMIT 5", [$id])), 'bank' => $u['last_notice'] ? date('d.m H:i', (int)$u['last_notice']) : ''];
        case 'pays':
            $f = PAYFILTER[$d['f'] ?? ''] ?? " AND i.status<>'new'"; $arg = [$id]; $f .= paySearch((string)($d['q'] ?? ''), $arg); $arg[] = (int)($d['before'] ?? 0) ?: PHP_INT_MAX;
            $r = rows(PAYSQL . "$f AND i.id<? ORDER BY i.id DESC LIMIT 31", $arg);
            return ['list' => array_map('payRow', array_slice($r, 0, 30)), 'more' => count($r) > 30];
        case 'csv': if (!allow("csv$id", 5, 600)) throw new MiniErr("Birozdan keyin urinib ko'ring"); sendCsv($id); return [];
        case 'test': if ($e = closedReason($id, 'test')) throw new MiniErr(reason($e)); if (!allow("test$id", 10, 600)) throw new MiniErr("Birozdan keyin urinib ko'ring");
            return ['url' => payUrl(newInvoice($id, 'test', 1000, ['title' => "Sinov to'lovi", 'payer' => $id]))];
        // --- kartalar
        case 'cards': return ['rot' => $u['rot'], 'rot_n' => (int)$u['rot_n'], 'list' => array_map(fn($c) => ['id' => (int)$c['id'], 'type' => $c['type'], 'number' => cardMask($c['number']), 'holder' => $c['holder'], 'on' => (int)$c['active'], 'cur' => (int)$c['cur'], 'limit' => (int)$c['day_limit'], 'today' => cardLoad((int)$c['id'])], rows('SELECT * FROM cards WHERE owner=? ORDER BY type,id', [$id]))];
        case 'card_add':
            $num = preg_replace('/\D/', '', (string)($d['number'] ?? '')); $type = cardType($num) ?? (string)($d['type'] ?? '');
            if (strlen($num) !== 16) throw new MiniErr("Karta raqami 16 ta bo'ladi, siz " . strlen($num) . ' ta yozdingiz');
            if (!luhn($num)) throw new MiniErr("Bitta raqamda xato bor shekilli. Kartaga qarab tekshiring");
            if (!in_array($type, ['humo', 'uzcard'], true)) throw new MiniErr('Bu Humo yoki Uzcard ekanini tanlang');
            $h = needText($d['holder'] ?? '', 40, 'Karta egasining ismini yozing'); if (preg_match('/\d{4}/', $h)) throw new MiniErr('Ism joyiga raqam yozilgan');
            $r = addCard($id, $num, $type, mb_strtoupper($h)); if ($r === 'dup') throw new MiniErr('Bu karta (yoki oxirgi 4 raqami bir xil karta) allaqachon bor');
            return ['trial' => $r === 'trial'];
        case 'card_cur': $c = mine('cards', $n, $id); if (!$c['active']) throw new MiniErr('Avval kartani yoqing'); makeCur($c); return [];
        case 'card_on': mine('cards', $n, $id); q('UPDATE cards SET active=1-active,cur=0 WHERE id=?', [$n]); return [];
        case 'card_limit': mine('cards', $n, $id); q('UPDATE cards SET day_limit=? WHERE id=?', [max(0, min((int)($d['sum'] ?? 0), 1000000000)), $n]); return [];
        case 'card_del': mine('cards', $n, $id); if (val('SELECT COUNT(*) FROM invoices WHERE card_id=? AND hold=1', [$n])) throw new MiniErr("Bu kartada ochiq to'lov bor. To'xtating, 1 soatdan keyin o'chiring"); q('DELETE FROM cards WHERE id=?', [$n]); return [];
        case 'rot': $m = (string)($d['m'] ?? ''); $k = (int)($d['n'] ?? 0); if (!in_array($m, ['count', 'sum', 'manual'], true)) throw new MiniErr('Usulni tanlang');
            if ($m !== 'manual' && $k < 1) throw new MiniErr($m === 'sum' ? "Necha so'mdan keyin almashishini yozing" : "Nechta to'lovdan keyin almashishini yozing"); q('UPDATE users SET rot=?,rot_n=? WHERE id=?', [$m, max(1, min($k, 1000000000)), $id]); return [];
        // --- to'lov havolasi
        case 'links': return ['list' => array_map('linkView', rows("SELECT l.*,(SELECT COUNT(*) FROM invoices i WHERE i.owner=l.owner AND i.kind='link' AND i.status='paid' AND i.meta='{\"link\":'||l.id||'}') n,(SELECT COALESCE(SUM(paid_amount),0) FROM invoices i WHERE i.owner=l.owner AND i.kind='link' AND i.status='paid' AND i.meta='{\"link\":'||l.id||'}') got FROM links l WHERE l.owner=? AND l.active=1 ORDER BY l.id DESC LIMIT 100", [$id]))];
        case 'link_add': if ($u['plan'] === 'mini' && $id !== admin()) throw new MiniErr(reason('mini')); $t = needText($d['title'] ?? '', 60, 'Nima sotasiz? Nomini yozing');
            $s = empty($d['free']) ? needSum((int)($d['sum'] ?? 0)) : 0; q('INSERT INTO links(owner,token,title,amount,multi,descr) VALUES(?,?,?,?,?,?)', [$id, rnd(8), $t, $s, empty($d['once']) ? 1 : 0, mb_substr(trim((string)($d['descr'] ?? '')), 0, 200)]); return ['link' => linkView(mine('links', lastId(), $id))];
        case 'link_give': $lk = mine('links', $n, $id); $k = (string)($d['kind'] ?? '');
            if ($k === '') q("UPDATE links SET give='' WHERE id=?", [$n]);
            elseif ($k === 'text') q("UPDATE links SET give='text',give_text=? WHERE id=?", [needText($d['text'] ?? '', 2000, 'Mijozga beriladigan matn yoki havolani yozing'), $n]);
            elseif ($k === 'codes') { $new = array_values(array_unique(array_filter(array_map(fn($x) => mb_substr(trim($x), 0, 300), explode("\n", (string)($d['codes'] ?? ''))), 'strlen')));
                $old = (int)val('SELECT COUNT(*) FROM codes WHERE link_id=? AND invoice_id=0', [$n]); if (!$new && !$old) throw new MiniErr('Kodlarni yozing, har qatorda bittadan'); if (count($new) + $old > 2000) throw new MiniErr("Bitta havolada 2 000 tadan ko'p kod bo'lmaydi");
                tx(function () use ($n, $new) { foreach ($new as $c) if (!row('SELECT 1 FROM codes WHERE link_id=? AND code=?', [$n, $c])) q('INSERT INTO codes(link_id,code) VALUES(?,?)', [$n, $c]); q("UPDATE links SET give='codes' WHERE id=?", [$n]); }); }
            elseif ($k === 'file') { if (!empty($d['file'])) { $f = json_decode(kv("up:$id:" . $d['file']) ?? '', true); if (!$f) throw new MiniErr('Faylni qaytadan yuklang'); q('UPDATE links SET give_file=?,give_name=? WHERE id=?', [$f[0], $f[1], $n]); } elseif ($lk['give_file'] === '') throw new MiniErr('Fayl tanlang'); q("UPDATE links SET give='file' WHERE id=?", [$n]); }
            else throw new MiniErr("Noma'lum amal");
            return ['link' => linkView(mine('links', $n, $id))];
        case 'codes_clear': mine('links', $n, $id); q('DELETE FROM codes WHERE link_id=? AND invoice_id=0', [$n]); return [];
        // --- strim donati
        case 'don': $x = donRow($id); return ['on' => (int)$x['active'], 'title' => $x['title'], 'min' => (int)$x['min'], 'sound' => (int)$x['sound'], 'words' => $x['words'], 'goal' => donGoal($x), 'top' => donTop($id), 'url' => baseUrl() . '/don.php?d=' . $x['token'], 'over' => baseUrl() . '/don.php?o=' . $x['overlay'], 'closed' => ($e = closedReason($id, 'donate')) ? reason($e) : '',
            'all' => ['n' => (int)val('SELECT COUNT(*) FROM donations WHERE owner=? AND test=0', [$id]), 's' => (int)val('SELECT COALESCE(SUM(sum),0) FROM donations WHERE owner=? AND test=0', [$id])],
            'list' => array_map(fn($r) => ['name' => $r['name'], 'msg' => $r['msg'], 'sum' => (int)$r['sum'], 'at' => date('d.m H:i', (int)$r['created'])], rows('SELECT * FROM donations WHERE owner=? AND test=0 ORDER BY id DESC LIMIT 20', [$id]))];
        case 'don_on': donRow($id); q('UPDATE donates SET active=1-active WHERE owner=?', [$id]); return [];
        case 'don_sound': donRow($id); q('UPDATE donates SET sound=1-sound WHERE owner=?', [$id]); return [];
        case 'don_set': donRow($id); $m = (int)($d['min'] ?? 0); if ($m < DON_MIN || $m > 1000000) throw new MiniErr("Eng kam donat 1 000 dan 1 000 000 so'mgacha bo'ladi");
            q('UPDATE donates SET title=?,min=?,words=? WHERE owner=?', [needText($d['title'] ?? '', 60, 'Sahifa nomini yozing'), $m, mb_substr(trim((string)($d['words'] ?? '')), 0, 500), $id]); return [];
        case 'don_goal': $x = donRow($id); $s = (int)($d['sum'] ?? 0); if ($s === 0) { q("UPDATE donates SET goal=0,goal_title='' WHERE owner=?", [$id]); return []; }
            if ($s < 10000 || $s > 1000000000) throw new MiniErr("Maqsad 10 000 dan 1 000 000 000 so'mgacha bo'ladi"); $t = needText($d['title'] ?? '', 60, 'Nimaga yig\'yapsiz? Yozing');
            q('UPDATE donates SET goal=?,goal_title=?,goal_from=CASE WHEN ? THEN ? ELSE goal_from END WHERE owner=?', [$s, $t, empty($d['zero']) && (int)$x['goal'] > 0 ? 0 : 1, now(), $id]); return [];
        case 'don_test': if (!allow("dt$id", 10, 300)) throw new MiniErr("Birozdan keyin urinib ko'ring"); donAdd($id, 0, 'Tushdi', "Sinov xabari. Zo'r strim!", 50000, true); return [];
        case 'don_key': donRow($id); q('UPDATE donates SET overlay=? WHERE owner=?', [rnd(12), $id]); return [];
        case 'link_del': mine('links', $n, $id); q('UPDATE links SET active=0 WHERE id=?', [$n]); return [];
        // --- API
        case 'shops': return ['list' => array_map(fn($s) => ['id' => (int)$s['id'], 'title' => $s['title'], 'site' => $s['site'], 'hook' => $s['hook']], rows('SELECT * FROM shops WHERE owner=?', [$id]))];
        case 'shop_add': if (val('SELECT COUNT(*) FROM shops WHERE owner=?', [$id]) >= 10) throw new MiniErr("10 tadan ko'p ochib bo'lmaydi");
            $t = needText($d['title'] ?? '', 60, 'Bot yoki sayt nomini yozing'); $site = mb_substr(trim((string)($d['site'] ?? '')), 0, 200); $key = 'tsh_' . rnd(20);
            q('INSERT INTO shops(owner,title,site,api_hash,secret) VALUES(?,?,?,?,?)', [$id, $t, $site, hash('sha256', $key), rnd(24)]);
            if ($id !== admin()) say(admin(), "🏦 Yangi ulanish: " . h($t) . ' ' . h($site) . "\nEgasi: <code>$id</code> " . h($u['name'])); return ['key' => $key];
        case 'shop_secret': return ['secret' => mine('shops', $n, $id)['secret']];
        case 'shop_key': mine('shops', $n, $id); $key = 'tsh_' . rnd(20); q('UPDATE shops SET api_hash=? WHERE id=?', [hash('sha256', $key), $n]); return ['key' => $key];
        case 'shop_hook': mine('shops', $n, $id); $url = mb_substr(trim((string)($d['url'] ?? '')), 0, 500); if ($url !== '' && strpos($url, '://') === false) $url = "https://$url";
            if ($url !== '' && !publicHost($url)) throw new MiniErr("Manzil https:// bilan boshlanishi va internetda ochiq bo'lishi kerak"); q('UPDATE shops SET hook=? WHERE id=?', [$url, $n]); return [];
        case 'shop_del': mine('shops', $n, $id); q('DELETE FROM shops WHERE id=?', [$n]); return [];
        // --- kanal va guruh
        case 'chans': return ['list' => array_map('chanView', rows('SELECT * FROM channels WHERE owner=? ORDER BY id', [$id]))];
        case 'chan_on': $c = mine('channels', $n, $id);
            if (!$c['active'] && $c['plans'] === '[]') throw new MiniErr("Avval narx qo'shing");
            if (!$c['active'] && $u['plan'] === 'mini' && val('SELECT COUNT(*) FROM channels WHERE owner=? AND active=1', [$id])) throw new MiniErr('Mini tarifda 1 ta kanal yoki guruh');
            q('UPDATE channels SET active=1-active WHERE id=?', [$n]); return [];
        case 'chan_members': mine('channels', $n, $id); return ['list' => array_map(fn($m) => ['name' => $m['name'] !== null && $m['name'] !== '' ? $m['name'] : (string)$m['uid'], 'until' => $m['until'] ? date('d.m.Y', (int)$m['until']) : '', 'posts' => (int)$m['posts'], 'on' => memberOk($m)], rows('SELECT m.*,u.name FROM members m LEFT JOIN users u ON u.id=m.uid WHERE m.channel_id=? ORDER BY m.until DESC,m.posts DESC LIMIT 200', [$n]))];
        case 'chan_mode': $c = mine('channels', $n, $id); if ($c['chat_type'] === 'channel') throw new MiniErr('Kanalda faqat kirish pullik');
            if (val('SELECT COUNT(*) FROM members WHERE channel_id=? AND (until>? OR posts>0)', [$n, now()])) throw new MiniErr("Faol a'zolar bor, turini o'zgartirib bo'lmaydi");
            q("UPDATE channels SET mode=CASE mode WHEN 'join' THEN 'write' ELSE 'join' END,plans='[]',active=0 WHERE id=?", [$n]); return [];
        case 'chan_plan': $c = mine('channels', $n, $id); $k = ($d['unit'] ?? '') === 'posts' ? 'posts' : 'days'; $q = (int)($d['n'] ?? 0); $s = needSum((int)($d['sum'] ?? 0));
            if ($q < 1 || $q > 1000) throw new MiniErr("Soni 1 dan 1000 gacha bo'ladi"); if ($k === 'posts' && $c['mode'] !== 'write') throw new MiniErr("E'lon soni faqat yozish pullik guruhda");
            $pl = array_values(array_filter(json_decode($c['plans'], true), fn($x) => ($x[$k] ?? 0) !== $q)); $pl[] = [$k => $q, 'price' => $s]; if (count($pl) > 8) throw new MiniErr("8 tadan ko'p narx qo'yib bo'lmaydi");
            usort($pl, fn($x, $y) => $x['price'] <=> $y['price']); q('UPDATE channels SET plans=? WHERE id=?', [json_encode($pl), $n]); return [];
        case 'chan_plan_del': $c = mine('channels', $n, $id); $pl = json_decode($c['plans'], true); unset($pl[(int)($d['i'] ?? -1)]); $pl = array_values($pl);
            q('UPDATE channels SET plans=?,active=CASE WHEN ? THEN active ELSE 0 END WHERE id=?', [json_encode($pl), count($pl) ? 1 : 0, $n]); return [];
        case 'offer': case 'offer_buy': $c = row('SELECT * FROM channels WHERE id=? AND active=1', [$n]); $l = $u['lang']; $pl = $c ? (json_decode($c['plans'], true) ?: []) : []; if (!$pl) throw new MiniErr(tr($l, 'gone'));
            if ($a === 'offer') return ['title' => $c['title'], 'write' => $c['mode'] === 'write', 'plans' => array_map(fn($p) => planLabel($p, $l), $pl), 'head' => tr($l, 'pickplan')];
            $p = $pl[(int)($d['i'] ?? -1)] ?? null; if (!$p) throw new MiniErr(tr($l, 'gone')); if (closedReason((int)$c['owner'], 'chan')) throw new MiniErr(tr($l, 'closed')); if (!allow("buy$id", 10, 600)) throw new MiniErr(tr($l, 'toomany'));
            return ['url' => payUrl(newInvoice((int)$c['owner'], 'chan', (int)$p['price'], ['title' => $c['title'] . ': ' . explode(' — ', planLabel($p))[0], 'payer' => $id, 'meta' => ['channel' => $n] + $p]))];
        // --- tarif, do'st, sozlama
        case 'plan': [$pl, $pr, $ds] = quote($u, 'full'); $t = []; $prev = 0;
            foreach (tiers() as [$max, $p]) { $t[] = ['t' => $max === PHP_INT_MAX ? som($prev / 1e6) . " mln so'mdan ko'p" : ($prev ? som($prev / 1e6) . '–' . som($max / 1e6) . " mln so'm" : som($max / 1e6) . " mln so'mgacha"), 'p' => $p]; $prev = $max; }
            return ['name' => planName($u), 'ok' => planOk($u), 'until' => (int)$u['until'] ? date('d.m.Y', (int)$u['until']) : '', 'turn' => turnover($id), 'free' => $id === admin(), 'next' => $pl, 'price' => $pr, 'off' => $ds, 'tiers' => $t, 'intro' => (int)setting('intro_price'), 'mini' => (int)setting('mini_price'), 'miniMax' => (int)setting('mini_limit'), 'miniOk' => miniOk($u)];
        case 'buy': return ['url' => payUrl(planInvoice($u, (string)($d['want'] ?? '')))];
        case 'ref': $r = refInfo($id); return ['all' => $r['all'], 'live' => $r['full'] + $r['mini'], 'pct' => $r['pct'], 'full' => (int)setting('ref_full'), 'mini' => (int)setting('ref_mini'), 'max' => (int)setting('ref_max'), 'url' => botLink("r_$id")];
        case 'set': return ['wait' => (int)$u['wait_min'], 'report' => (int)$u['report'], 'lang' => $u['lang'], 'staff' => array_map(fn($s) => ['id' => (int)$s['id'], 'name' => $s['name']], rows('SELECT u.id,u.name FROM staff s JOIN users u ON u.id=s.uid WHERE s.owner=?', [$id]))];
        case 'set_wait': $m = (int)($d['n'] ?? 0); if ($m < 5 || $m > 60) throw new MiniErr('5 dan 60 daqiqagacha'); q('UPDATE users SET wait_min=? WHERE id=?', [$m, $id]); return [];
        case 'set_report': q('UPDATE users SET report=1-report WHERE id=?', [$id]); return [];
        case 'set_lang': $v = (string)($d['l'] ?? ''); if (!in_array($v, ['uz', 'ru', 'en'], true)) throw new MiniErr("Noma'lum amal"); q('UPDATE users SET lang=? WHERE id=?', [$v, $id]); return [];
        case 'staff_add': $c = rnd(8); q('UPDATE users SET staff_code=? WHERE id=?', [$c, $id]); return ['url' => botLink("s_$c")];
        case 'staff_del': q('DELETE FROM staff WHERE owner=? AND uid=?', [$id, $n]); return [];
    }
    throw new MiniErr("Noma'lum amal");
}
function miniClaims(array $u, string $a, array $d, int $n): array {
    $id = (int)$u['id'];
    if ($a === 'claims') { $w = ($d['f'] ?? '') === 'done' ? "c.status<>'open'" : "c.status='open'"; return ['list' => array_map(fn($c) => claimView($c), rows("SELECT c.* FROM claims c WHERE $w AND " . claimScope($id) . ' ORDER BY c.id DESC LIMIT 50'))]; }
    $c = row('SELECT * FROM claims WHERE id=?', [$n]); if (!$c || !inTeam($id, (int)$c['owner'])) throw new MiniErr('Murojaat topilmadi');
    if ($a === 'claim') return claimView($c, true);
    if ($a === 'claim_msg') { if (!allow("cm$id", 40, 600)) throw new MiniErr("Birozdan keyin urinib ko'ring"); chatAdd($c, 'admin', needText($d['text'] ?? '', 1500, 'Xabar yozing')); return []; }
    if ($c['status'] !== 'open') throw new MiniErr('Bu murojaat allaqachon yopilgan');
    if ($a === 'claim_ok') { $k = (int)($d['nid'] ?? 0); if ($k < 1 || !closeClaim($n, true, $k, 0)) throw new MiniErr('Bu tushum allaqachon ishlatilgan'); return []; }
    if ($a === 'claim_manual') { $s = (int)($d['sum'] ?? 0); if ($s < 1 || $s > 100000000) throw new MiniErr('Haqiqatda tushgan summani yozing'); if (!closeClaim($n, true, 0, $s)) throw new MiniErr('Bu murojaat allaqachon yopilgan'); return []; }
    if ($a === 'claim_no') { if (!closeClaim($n, false, 0, 0, mb_substr(trim((string)($d['why'] ?? '')), 0, 300))) throw new MiniErr('Bu murojaat allaqachon yopilgan'); return []; }
    throw new MiniErr("Noma'lum amal");
}
function miniAdmin(string $a, array $d, int $n): array {
    $c = fn($s, $x = []) => (int)val($s, $x);
    switch ($a) {
        case 'adm': return ['risk' => count(array_filter(array_keys(risks()), fn($x) => !(user($x)['blocked'] ?? 1))), 'today' => $c('SELECT COUNT(*) FROM users WHERE terms=1 AND created>=?', [dayStart()]), 'act' => $c("SELECT COUNT(DISTINCT owner) FROM invoices WHERE status='paid' AND kind<>'sub' AND paid_at>?", [now() - 7 * DAY]), 'users' => $c('SELECT COUNT(*) FROM users WHERE terms=1'), 'on' => $c('SELECT COUNT(*) FROM users WHERE biz_on=1'), 'trial' => $c("SELECT COUNT(*) FROM users WHERE plan='trial' AND until>?", [now()]), 'paid' => $c("SELECT COUNT(*) FROM users WHERE plan IN('intro','full','mini') AND until>?", [now()]),
            'income' => $c("SELECT COALESCE(SUM(paid_amount),0) FROM invoices WHERE kind='sub' AND status='paid' AND paid_at>?", [now() - 30 * DAY]), 'income_all' => $c("SELECT COALESCE(SUM(paid_amount),0) FROM invoices WHERE kind='sub' AND status='paid'"),
            // hamma mijozlarning savdosi: obuna va sinov to'lovlari kirmaydi
            'flow' => $c("SELECT COALESCE(SUM(paid_amount),0) FROM invoices WHERE status='paid' AND kind NOT IN('sub','test') AND paid_at>?", [now() - 30 * DAY]), 'flow_all' => $c("SELECT COALESCE(SUM(paid_amount),0) FROM invoices WHERE status='paid' AND kind NOT IN('sub','test')"), 'uz' => setting('uzcard_auto') === '1',
            'prices' => array_merge([(int)setting('intro_price'), (int)setting('mini_price')], array_map('intval', array_column(tiers(), 1))), 'offline' => rows('SELECT id,name,username FROM users WHERE biz_on=0 AND id IN (SELECT owner FROM cards) LIMIT 40'), 'all' => $c('SELECT COUNT(*) FROM users WHERE terms=1 AND blocked=0')];
        case 'adm_bars': $o = []; foreach (rows("SELECT date(paid_at,'unixepoch','+5 hours') d,COUNT(*) n,SUM(CASE WHEN kind IN('sub','test') THEN 0 ELSE paid_amount END) s,SUM(CASE WHEN kind='sub' THEN paid_amount ELSE 0 END) i FROM invoices WHERE status='paid' AND paid_at>=? GROUP BY 1", [dayStart() - 13 * DAY]) as $r) $o[$r['d']] = $r;
            $b = []; for ($i = 13; $i >= 0; $i--) { $t = dayStart() - $i * DAY; $r = $o[date('Y-m-d', $t)] ?? null; $b[] = ['d' => date('d.m', $t), 'n' => (int)($r['n'] ?? 0), 's' => (int)($r['s'] ?? 0), 'i' => (int)($r['i'] ?? 0)]; }
            return ['bars' => $b, 'paid' => $c("SELECT COUNT(*) FROM invoices WHERE status='paid' AND paid_at>?", [now() - 30 * DAY]), 'bad' => $c("SELECT COUNT(*) FROM invoices WHERE status='expired' AND card_id>0 AND started>?", [now() - 30 * DAY]), 'claims' => $c("SELECT COUNT(*) FROM claims WHERE status='open'")];
        case 'adm_users': $rk = risks(); $w = ['risk' => ' AND blocked=0 AND id IN (' . (implode(',', array_keys($rk)) ?: '0') . ')', 'block' => ' AND blocked=1', 'paid' => " AND plan IN('intro','full','mini') AND until>" . now(), 'trial' => " AND plan='trial' AND until>" . now(), 'off' => ' AND biz_on=0 AND id IN (SELECT owner FROM cards)'][$d['f'] ?? ''] ?? ''; $arg = [];
            $s = trim(mb_substr((string)($d['q'] ?? ''), 0, 60)); if ($s !== '') { $l = '%' . addcslashes(ltrim($s, '@'), '%_\\') . '%'; $w .= " AND (id=? OR username LIKE ? ESCAPE '\\' OR name LIKE ? ESCAPE '\\')"; $arg = [(int)$s, $l, $l]; }
            $p = max(0, min(1000, (int)($d['page'] ?? 0))); $arg[] = $p * 30; $r = rows("SELECT * FROM users WHERE terms=1$w ORDER BY created DESC,id DESC LIMIT 31 OFFSET ?", $arg);
            return ['more' => count($r) > 30, 'list' => array_map(fn($u) => ['id' => (int)$u['id'], 'name' => $u['name'], 'username' => (string)$u['username'], 'plan' => planName($u), 'biz' => (int)$u['biz_on'], 'blocked' => (int)$u['blocked'], 'since' => date('d.m.Y', (int)$u['created']), 'risk' => count($rk[(int)$u['id']] ?? []), 'turn' => turnover((int)$u['id'])], array_slice($r, 0, 30))];
        case 'adm_pays': $arg = []; $f = (PAYFILTER[$d['f'] ?? ''] ?? " AND i.status<>'new'"); $f .= paySearch((string)($d['q'] ?? ''), $arg); $arg[] = (int)($d['before'] ?? 0) ?: PHP_INT_MAX;
            $r = rows("SELECT i.*,c.last4,u.name oname,u.username ouser FROM invoices i LEFT JOIN cards c ON c.id=i.card_id LEFT JOIN users u ON u.id=i.owner WHERE 1$f AND i.id<? ORDER BY i.id DESC LIMIT 31", $arg);
            return ['more' => count($r) > 30, 'list' => array_map(fn($i) => ['owner' => (int)$i['owner'], 'oname' => (string)$i['oname'], 'kind' => $i['kind'], 'url' => ''] + payRow($i), array_slice($r, 0, 30))];
        case 'adm_find': $t = trim((string)($d['q'] ?? '')); if ($t === '') throw new MiniErr('ID yoki @username yozing'); $like = '%' . str_replace(['%', '_'], '', ltrim($t, '@')) . '%';
            return ['list' => rows('SELECT id,name,username FROM users WHERE id=? OR username LIKE ? OR name LIKE ? ORDER BY id DESC LIMIT 20', [(int)$t, $like, $like])];
        case 'adm_user': case 'adm_block': case 'adm_gift': $u = user($n); if (!$u) throw new MiniErr('Topilmadi');
            if ($a === 'adm_block') { if ($n === admin()) throw new MiniErr("O'zingizni bloklab bo'lmaydi"); q('UPDATE users SET blocked=1-blocked WHERE id=?', [$n]); }
            if ($a === 'adm_gift') { extendPlan($n, 'full', 30); say($n, '🎁 Sizga 30 kunlik tarif berildi.'); }
            return admUser($n);
        case 'adm_uz': kv('set:uzcard_auto', setting('uzcard_auto') === '1' ? '0' : '1'); return [];
        case 'adm_price': $p = array_map('intval', (array)($d['p'] ?? [])); if (count($p) !== 7 || min($p) < 1000) throw new MiniErr("Har bir narx kamida 1 000 so'm"); $p = array_values($p); kv('set:intro_price', (string)$p[0]); kv('set:mini_price', (string)$p[1]); kv('set:tiers', implode(',', array_slice($p, 2))); return [];
        case 'adm_cast': $t = needText($d['text'] ?? '', 3500, 'Matn yozing'); if (!allow('cast', 1, 60)) throw new MiniErr("Hozirgina yuborildi, 1 daqiqa kuting"); return ['n' => q('INSERT INTO outbox(uid,text) SELECT id,? FROM users WHERE terms=1 AND blocked=0', [h($t)])->rowCount()];
        case 'adm_samples': $o = []; foreach (array_keys(BANK_BOTS) as $b) foreach (json_decode(kv("sample:$b") ?? '[]', true) as $x) { $p = parseBank($x, now()); $o[] = ['bot' => $b, 't' => $x, 'r' => $p ? 'Kirim: ' . som(intdiv($p['amount'], 100)) . " so'm, *{$p['last4']}" : 'Kirim emas']; } return ['list' => $o];
    }
    throw new MiniErr("Noma'lum amal");
}
