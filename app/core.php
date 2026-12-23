<?php
declare(strict_types=1);
// Tushdi — yadro: sozlama, baza, Telegram, parser, to'lov mantiqi. Pul hech qachon bizdan o'tmaydi.
date_default_timezone_set('Asia/Tashkent');
mb_internal_encoding('UTF-8');
if (!function_exists('str_contains')) { function str_contains(string $h, string $n): bool { return $n === '' || strpos($h, $n) !== false; } }
if (!function_exists('str_starts_with')) { function str_starts_with(string $h, string $n): bool { return strncmp($h, $n, strlen($n)) === 0; } }

define('T_DATA', getenv('TUSHDI_DATA') ?: dirname(__DIR__) . '/data');
const DAY = 86400;
const HOLD = 3600;          // muddati o'tgan summa shuncha vaqt boshqaga berilmaydi
const GRACE = DAY;          // tarif tugagach imtiyoz
const BANK_BOTS = ['humocardbot' => 'humo', 'cardxabarbot' => 'uzcard'];
const TIERS = [[10_000_000, 39_000], [20_000_000, 50_000], [30_000_000, 100_000], [40_000_000, 150_000], [PHP_INT_MAX, 200_000]];
const DEFAULTS = ['intro_price' => '15000', 'mini_price' => '15000', 'mini_limit' => '3000000', 'trial_days' => '7',
    'ref_full' => '10', 'ref_mini' => '5', 'ref_max' => '50', 'uzcard_auto' => '1'];

function cfg(?string $k = null) {
    static $c = null;
    if ($c === null || $k === null) $c = is_file(T_DATA . '/config.php') ? (array)(include T_DATA . '/config.php') : [];
    return $k === null ? $c : ($c[$k] ?? '');
}
function now(): int { return $GLOBALS['fake_now'] ?? time(); }
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
/** O'zbekcha tutuq belgilari: o' -> o‘, g' -> g‘, ma'no -> ma’no. Faqat ekranga chiqadigan matn uchun. */
function uz(string $s): string { return preg_replace(["/([oOgG])'(?=\\p{L})/u", "/(\\p{L})'(?=\\p{L})/u"], ['$1‘', '$1’'], $s) ?? $s; }
function som($n): string { return number_format((float)$n, 0, '', ' '); }
function rnd(int $bytes = 12): string { return bin2hex(random_bytes($bytes)); }
function cardFmt(string $n): string { return trim(chunk_split($n, 4, ' ')); }
function admin(): int { return (int)cfg('admin_id'); }
function baseUrl(): string { return rtrim((string)cfg('base_url'), '/'); }
function payUrl(array $inv): string { return baseUrl() . '/?p=' . $inv['token']; }
function botLink(string $start): string { return 'https://t.me/' . cfg('bot_username') . '?start=' . $start; }
function logErr(string $m): void { @file_put_contents(T_DATA . '/error.log', date('Y-m-d H:i:s ') . mb_substr($m, 0, 800) . "\n", FILE_APPEND | LOCK_EX); }

// ---------------------------------------------------------------- baza
function db(): PDO {
    static $p = null;
    if ($p) return $p;
    if (!is_dir(T_DATA)) mkdir(T_DATA, 0700, true);
    $p = new PDO('sqlite:' . T_DATA . '/tushdi.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 10]);
    $p->exec('PRAGMA busy_timeout=10000; PRAGMA journal_mode=WAL; PRAGMA synchronous=NORMAL;');
    $v = (int)$p->query('PRAGMA user_version')->fetchColumn();
    if ($v < 1) schema($p);
    if ($v < 2) { // v2: to'lov havolasi tavsifi
        $p->exec('BEGIN IMMEDIATE');
        if (!in_array('descr', array_column($p->query('PRAGMA table_info(links)')->fetchAll(), 'name'), true)) $p->exec("ALTER TABLE links ADD COLUMN descr TEXT DEFAULT ''");
        $p->exec('PRAGMA user_version=2; COMMIT');
    }
    if ($v < 3) { // v3: avtomatik berish, strim donati, Uzcard avtomatik
        $p->exec('BEGIN IMMEDIATE'); $has = array_column($p->query('PRAGMA table_info(links)')->fetchAll(), 'name');
        foreach (['give', 'give_text', 'give_file', 'give_name'] as $c) if (!in_array($c, $has, true)) $p->exec("ALTER TABLE links ADD COLUMN $c TEXT DEFAULT ''");
        $p->exec("CREATE TABLE IF NOT EXISTS codes(id INTEGER PRIMARY KEY, link_id INTEGER, code TEXT, invoice_id INTEGER DEFAULT 0);
        CREATE INDEX IF NOT EXISTS cd_link ON codes(link_id,invoice_id);
        CREATE TABLE IF NOT EXISTS gives(invoice_id INTEGER PRIMARY KEY, kind TEXT, text TEXT DEFAULT '', file TEXT DEFAULT '', name TEXT DEFAULT '', created INTEGER);
        CREATE TABLE IF NOT EXISTS donates(owner INTEGER PRIMARY KEY, token TEXT UNIQUE, overlay TEXT UNIQUE, title TEXT DEFAULT '', active INTEGER DEFAULT 1, min INTEGER DEFAULT 5000, sound INTEGER DEFAULT 1, words TEXT DEFAULT '', goal_title TEXT DEFAULT '', goal INTEGER DEFAULT 0, goal_from INTEGER DEFAULT 0);
        CREATE TABLE IF NOT EXISTS donations(id INTEGER PRIMARY KEY AUTOINCREMENT, owner INTEGER, invoice_id INTEGER, name TEXT, msg TEXT, sum INTEGER, test INTEGER DEFAULT 0, anon INTEGER DEFAULT 0, created INTEGER);
        CREATE INDEX IF NOT EXISTS dn_own ON donations(owner,id);
        DELETE FROM kv WHERE k='set:uzcard_auto'; PRAGMA user_version=3; COMMIT");
    }
    return $p;
}
function schema(PDO $p): void {
    $p->exec("
    CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY, name TEXT, username TEXT DEFAULT '', lang TEXT DEFAULT 'uz', created INTEGER, terms INTEGER DEFAULT 0,
      ref_by INTEGER DEFAULT 0, blocked INTEGER DEFAULT 0, biz_id TEXT DEFAULT '', biz_on INTEGER DEFAULT 0, last_notice INTEGER DEFAULT 0,
      state TEXT DEFAULT '', sdata TEXT DEFAULT '', plan TEXT DEFAULT '', until INTEGER DEFAULT 0, intro_used INTEGER DEFAULT 0, warned INTEGER DEFAULT 0,
      rot TEXT DEFAULT 'count', rot_n INTEGER DEFAULT 5, wait_min INTEGER DEFAULT 10, report INTEGER DEFAULT 1, reported TEXT DEFAULT '', staff_code TEXT DEFAULT '');
    CREATE INDEX IF NOT EXISTS u_biz ON users(biz_id);
    CREATE TABLE IF NOT EXISTS cards(id INTEGER PRIMARY KEY, owner INTEGER, type TEXT, number TEXT, last4 TEXT, holder TEXT DEFAULT '', day_limit INTEGER DEFAULT 0,
      active INTEGER DEFAULT 1, cur INTEGER DEFAULT 0, run_n INTEGER DEFAULT 0, run_sum INTEGER DEFAULT 0, UNIQUE(owner,type,last4));
    CREATE TABLE IF NOT EXISTS seen_cards(hash TEXT PRIMARY KEY, owner INTEGER);
    CREATE TABLE IF NOT EXISTS shops(id INTEGER PRIMARY KEY, owner INTEGER, title TEXT, site TEXT DEFAULT '', api_hash TEXT UNIQUE, secret TEXT, hook TEXT DEFAULT '', active INTEGER DEFAULT 1);
    CREATE TABLE IF NOT EXISTS links(id INTEGER PRIMARY KEY, owner INTEGER, token TEXT UNIQUE, title TEXT, amount INTEGER, multi INTEGER DEFAULT 1, active INTEGER DEFAULT 1);
    CREATE TABLE IF NOT EXISTS invoices(id INTEGER PRIMARY KEY, token TEXT UNIQUE, owner INTEGER, shop_id INTEGER DEFAULT 0, kind TEXT, ref TEXT DEFAULT '', title TEXT DEFAULT '',
      base INTEGER, amount INTEGER DEFAULT 0, type TEXT DEFAULT '', card_id INTEGER DEFAULT 0, status TEXT DEFAULT 'new', hold INTEGER DEFAULT 0, created INTEGER, started INTEGER DEFAULT 0,
      expires INTEGER, paid_at INTEGER DEFAULT 0, paid_amount INTEGER DEFAULT 0, payer INTEGER DEFAULT 0, msg_id INTEGER DEFAULT 0, back TEXT DEFAULT '', meta TEXT DEFAULT '{}', ip TEXT DEFAULT '');
    CREATE UNIQUE INDEX IF NOT EXISTS i_hold ON invoices(card_id,amount) WHERE hold=1;
    CREATE INDEX IF NOT EXISTS i_own ON invoices(owner,status,paid_at);
    CREATE INDEX IF NOT EXISTS i_exp ON invoices(status,expires);
    CREATE INDEX IF NOT EXISTS i_ref ON invoices(shop_id,ref);
    CREATE TABLE IF NOT EXISTS notices(id INTEGER PRIMARY KEY, owner INTEGER, card_id INTEGER, amount INTEGER, ts INTEGER, k TEXT UNIQUE, invoice_id INTEGER DEFAULT 0);
    CREATE INDEX IF NOT EXISTS n_card ON notices(card_id,ts);
    CREATE TABLE IF NOT EXISTS claims(id INTEGER PRIMARY KEY, invoice_id INTEGER, owner INTEGER, notice_id INTEGER DEFAULT 0, status TEXT DEFAULT 'open', created INTEGER, reminded INTEGER DEFAULT 0, answered INTEGER DEFAULT 0);
    CREATE UNIQUE INDEX IF NOT EXISTS c_open ON claims(invoice_id) WHERE status='open';
    CREATE TABLE IF NOT EXISTS chat(id INTEGER PRIMARY KEY, claim_id INTEGER, side TEXT, text TEXT, file TEXT DEFAULT '', created INTEGER);
    CREATE TABLE IF NOT EXISTS hooks(id INTEGER PRIMARY KEY, invoice_id INTEGER, url TEXT, secret TEXT, body TEXT, tries INTEGER DEFAULT 0, next_at INTEGER, done INTEGER DEFAULT 0);
    CREATE TABLE IF NOT EXISTS staff(owner INTEGER, uid INTEGER, PRIMARY KEY(owner,uid));
    CREATE TABLE IF NOT EXISTS channels(id INTEGER PRIMARY KEY, owner INTEGER, chat_id INTEGER UNIQUE, title TEXT, chat_type TEXT, mode TEXT DEFAULT 'join', plans TEXT DEFAULT '[]', link TEXT DEFAULT '', active INTEGER DEFAULT 0, note_at INTEGER DEFAULT 0);
    CREATE TABLE IF NOT EXISTS members(id INTEGER PRIMARY KEY, channel_id INTEGER, uid INTEGER, until INTEGER DEFAULT 0, posts INTEGER DEFAULT 0, album TEXT DEFAULT '', warned INTEGER DEFAULT 0, UNIQUE(channel_id,uid));
    CREATE TABLE IF NOT EXISTS outbox(id INTEGER PRIMARY KEY, uid INTEGER, text TEXT);
    CREATE TABLE IF NOT EXISTS kv(k TEXT PRIMARY KEY, v TEXT, exp INTEGER DEFAULT 0);
    PRAGMA user_version=1;");
}
function q(string $sql, array $a = []): PDOStatement { $s = db()->prepare($sql);
    foreach (array_values($a) as $i => $v) $s->bindValue($i + 1, $v, is_int($v) || is_bool($v) ? PDO::PARAM_INT : PDO::PARAM_STR); // aks holda SQLite sonni matn deb solishtiradi
    $s->execute(); return $s;
}
function row(string $sql, array $a = []): ?array { $r = q($sql, $a)->fetch(); return $r ?: null; }
function rows(string $sql, array $a = []): array { return q($sql, $a)->fetchAll(); }
function val(string $sql, array $a = []) { return q($sql, $a)->fetchColumn(); }
function lastId(): int { return (int)db()->lastInsertId(); }
function tx(callable $f) {
    static $in = false;
    if ($in) return $f();
    db()->exec('BEGIN IMMEDIATE'); $in = true;
    try { $r = $f(); db()->exec('COMMIT'); return $r; }
    catch (Throwable $e) { db()->exec('ROLLBACK'); throw $e; }
    finally { $in = false; }
}
function kv(string $k, ?string $v = null, int $ttl = 0): ?string {
    if ($v !== null) { q('INSERT INTO kv(k,v,exp) VALUES(?,?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v,exp=excluded.exp', [$k, $v, $ttl ? now() + $ttl : 0]); return $v; }
    $r = row('SELECT v FROM kv WHERE k=? AND (exp=0 OR exp>?)', [$k, now()]);
    return $r['v'] ?? null;
}
function setting(string $k): string { return kv("set:$k") ?? (DEFAULTS[$k] ?? ''); }
/** $n martadan ko'p bo'lsa false. */
function allow(string $k, int $n, int $sec): bool {
    return tx(function () use ($k, $n, $sec) {
        $r = row('SELECT v,exp FROM kv WHERE k=?', ["rl:$k"]);
        if (!$r || $r['exp'] <= now()) { kv("rl:$k", '1', $sec); return true; }
        if ((int)$r['v'] >= $n) return false;
        q('UPDATE kv SET v=v+1 WHERE k=?', ["rl:$k"]); return true;
    });
}

// ---------------------------------------------------------------- Telegram
function tg(string $m, array $p = [], array $files = []): array {
    if (isset($GLOBALS['fake_tg'])) return ($GLOBALS['fake_tg'])($m, $p);
    foreach (['text', 'caption'] as $k) if (isset($p[$k]) && is_string($p[$k])) $p[$k] = uz($p[$k]);
    if (isset($p['reply_markup']['inline_keyboard'])) foreach ($p['reply_markup']['inline_keyboard'] as &$r) foreach ($r as &$x) $x['text'] = uz($x['text']);
    unset($r, $x);
    foreach ($p as $k => $v) if (is_array($v)) $p[$k] = json_encode($v, JSON_UNESCAPED_UNICODE);
    foreach ($files as $k => $path) $p[$k] = new CURLFile($path);
    $c = curl_init('https://api.telegram.org/bot' . cfg('bot_token') . '/' . $m);
    curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $files ? $p : http_build_query($p), CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 20]);
    $r = json_decode((string)curl_exec($c), true);
    if (!is_array($r)) $r = ['ok' => false, 'description' => 'tarmoq: ' . curl_error($c)];
    if (!$r['ok'] && !str_contains($r['description'] ?? '', 'not modified')) logErr("$m: " . ($r['description'] ?? '?'));
    return $r;
}
function kb(array $rows): array { return ['inline_keyboard' => $rows]; }
function appUrl(string $go = ''): string { return baseUrl() . '/app.php' . ($go !== '' ? '?go=' . $go : ''); }
function wa(string $t, string $go = ''): array { return ['text' => $t, 'web_app' => ['url' => appUrl($go)]]; }
function bu(string $t, string $u): array { return ['text' => $t, 'url' => $u]; }
function kbLang(string $l, ?array $kb): ?array { if ($kb) foreach ($kb['inline_keyboard'] as &$r) foreach ($r as &$b) $b['text'] = L($l, $b['text']); return $kb; }
function say(int $to, string $text, ?array $kb = null): int {
    $l = langOf($to); if ($l !== 'uz') { $text = L($l, $text); $kb = kbLang($l, $kb); }
    $p = ['chat_id' => $to, 'text' => $text, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true]];
    if ($kb) $p['reply_markup'] = $kb;
    return (int)(tg('sendMessage', $p)['result']['message_id'] ?? 0);
}

// ---------------------------------------------------------------- foydalanuvchi, tarif, referal
function user(int $id): ?array { return row('SELECT * FROM users WHERE id=?', [$id]); }
function team(int $owner): array { return array_merge([$owner], array_map('intval', array_column(rows('SELECT uid FROM staff WHERE owner=?', [$owner]), 'uid'))); }
function inTeam(int $uid, int $owner): bool { return in_array($uid, team($owner), true); }
function planOk(array $u): bool { return (int)$u['id'] === admin() || (!$u['blocked'] && $u['until'] + ($u['plan'] === 'trial' ? 0 : GRACE) > now()); }
function turnover(int $owner): int { return (int)val("SELECT COALESCE(SUM(paid_amount),0) FROM invoices WHERE owner=? AND status='paid' AND paid_at>?", [$owner, now() - 30 * DAY]); }
function tierPrice(int $sum): int { foreach (tiers() as [$max, $price]) if ($sum <= $max) return $price; return 0; }
function tiers(): array {
    $p = array_map('intval', array_filter(explode(',', setting('tiers')))); $t = TIERS;
    if (count($p) === count($t)) foreach ($p as $i => $x) $t[$i][1] = $x;
    return $t;
}
/** Faol referal: 2-oydan boshlab to'liq to'lagan do'kon (sinov va birinchi arzon oy hisoblanmaydi). */
function refInfo(int $uid): array {
    $f = (int)val("SELECT COUNT(*) FROM users WHERE ref_by=? AND plan='full' AND until>? AND blocked=0", [$uid, now()]);
    $m = (int)val("SELECT COUNT(*) FROM users WHERE ref_by=? AND plan='mini' AND until>? AND blocked=0", [$uid, now()]);
    $all = (int)val('SELECT COUNT(*) FROM users WHERE ref_by=?', [$uid]);
    return ['all' => $all, 'full' => $f, 'mini' => $m, 'pct' => min((int)setting('ref_max'), $f * (int)setting('ref_full') + $m * (int)setting('ref_mini'))];
}
/** Keyingi oy narxi. $want: full|mini. Qaytaradi: [plan, narx, chegirma%] */
function quote(array $u, string $want): array {
    if ($want === 'mini') return ['mini', (int)setting('mini_price'), 0];
    if (!$u['intro_used']) return ['intro', (int)setting('intro_price'), 0];
    $p = tierPrice(turnover((int)$u['id'])); $d = refInfo((int)$u['id'])['pct'];
    return ['full', intdiv($p * (100 - $d), 100), $d];
}
function miniOk(array $u): bool { return turnover((int)$u['id']) <= (int)setting('mini_limit') && (int)val('SELECT COUNT(*) FROM channels WHERE owner=? AND active=1', [$u['id']]) <= 1; }
function extendPlan(int $uid, string $plan, int $days): void {
    $u = user($uid); if (!$u) return;
    q("UPDATE users SET plan=?, until=?, warned=0, intro_used=CASE WHEN ? IN ('intro','full') THEN 1 ELSE intro_used END WHERE id=?", [$plan, max(now(), (int)$u['until']) + $days * DAY, $plan, $uid]);
}

// ---------------------------------------------------------------- kartalar
function luhn(string $n): bool {
    $s = 0; foreach (array_reverse(str_split($n)) as $i => $d) { $d = (int)$d; if ($i % 2) { $d *= 2; if ($d > 9) $d -= 9; } $s += $d; }
    return $s % 10 === 0;
}
function cardType(string $n): ?string {
    if (preg_match('/^9860\d{12}$/', $n)) return 'humo';
    if (preg_match('/^(8600|5614|5440)\d{12}$/', $n)) return 'uzcard';
    return null;
}
/** Qaytaradi: ok|trial|dup|bad */
function addCard(int $owner, string $n, string $type, string $holder): string {
    if (!preg_match('/^\d{16}$/', $n) || !luhn($n)) return 'bad';
    return tx(function () use ($owner, $n, $type, $holder) {
        if (row('SELECT 1 FROM cards WHERE owner=? AND type=? AND last4=?', [$owner, $type, substr($n, -4)])) return 'dup';
        q('INSERT INTO cards(owner,type,number,last4,holder) VALUES(?,?,?,?,?)', [$owner, $type, $n, substr($n, -4), $holder]);
        $hash = hash_hmac('sha256', $n, (string)cfg('hook_secret'));
        $seen = row('SELECT owner FROM seen_cards WHERE hash=?', [$hash]);
        if ($seen && (int)$seen['owner'] !== $owner) { q('UPDATE users SET intro_used=1 WHERE id=?', [$owner]); return 'ok'; } // sinov va arzon oy bitta kartaga bir marta
        if (!$seen) q('INSERT INTO seen_cards(hash,owner) VALUES(?,?)', [$hash, $owner]);
        $u = user($owner);
        if ($u['plan'] === '') { extendPlan($owner, 'trial', (int)setting('trial_days')); return 'trial'; }
        return 'ok';
    });
}
function dayStart(): int { return strtotime('today', now()); }
/** Bugun kartaga tushgan + ochiq hisoblar (so'm). */
function cardLoad(int $card): int {
    return intdiv((int)val('SELECT COALESCE(SUM(amount),0) FROM notices WHERE card_id=? AND ts>=?', [$card, dayStart()]), 100)
        + (int)val("SELECT COALESCE(SUM(amount),0) FROM invoices WHERE card_id=? AND status='pending'", [$card]);
}
/** Navbat bo'yicha kartalar: birinchisi — hozirgi. */
function cardQueue(array $u, string $type): array {
    $c = rows('SELECT * FROM cards WHERE owner=? AND type=? AND active=1 ORDER BY id', [$u['id'], $type]);
    if (!$c) return [];
    $i = 0; foreach ($c as $k => $x) if ($x['cur']) $i = $k;
    $n = max(1, (int)$u['rot_n']);
    if (count($c) > 1 && (($u['rot'] === 'count' && $c[$i]['run_n'] >= $n) || ($u['rot'] === 'sum' && $c[$i]['run_sum'] >= $n))) $i = ($i + 1) % count($c);
    return array_merge(array_slice($c, $i), array_slice($c, 0, $i));
}
function makeCur(array $card): void {
    if ($card['cur']) return;
    q('UPDATE cards SET cur=0,run_n=0,run_sum=0 WHERE owner=? AND type=?', [$card['owner'], $card['type']]);
    q('UPDATE cards SET cur=1 WHERE id=?', [$card['id']]);
}
function cardTypes(int $owner): array { return array_column(rows('SELECT DISTINCT type FROM cards WHERE owner=? AND active=1 ORDER BY type', [$owner]), 'type'); }

// ---------------------------------------------------------------- hisoblar
/** Hisob ochish mumkin emasligining sababi yoki null. */
function closedReason(int $owner, string $kind = 'order'): ?string {
    $u = user($owner);
    if (!$u || $u['blocked']) return 'blocked';
    if (!planOk($u)) return 'plan';
    if ($u['plan'] === 'mini' && !in_array($kind, ['chan', 'test'], true) && $owner !== admin()) return 'mini';
    if (!$u['biz_on']) return 'offline';
    if (!cardTypes($owner)) return 'nocard';
    return null;
}
function newInvoice(int $owner, string $kind, int $base, array $x = []): array {
    q('INSERT INTO invoices(token,owner,shop_id,kind,ref,title,base,created,expires,payer,back,meta,ip) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [rnd(), $owner, $x['shop_id'] ?? 0, $kind, mb_substr($x['ref'] ?? '', 0, 100), mb_substr($x['title'] ?? '', 0, 120), $base, now(), now() + DAY,
         $x['payer'] ?? 0, $x['back'] ?? '', json_encode($x['meta'] ?? new stdClass, JSON_UNESCAPED_UNICODE), $x['ip'] ?? '']);
    return invoice(lastId());
}
function invoice(int $id): ?array { return row('SELECT * FROM invoices WHERE id=?', [$id]); }
function invByToken(string $t): ?array { return preg_match('/^[0-9a-f]{24}$/', $t) ? row('SELECT * FROM invoices WHERE token=?', [$t]) : null; }
/** To'lovchi karta turini tanladi: karta va noyob summa beriladi. Qaytaradi: yangilangan hisob yoki xato kodi. */
function startPay(int $id, string $type) {
    return tx(function () use ($id, $type) {
        $inv = invoice($id);
        if (!$inv || $inv['status'] !== 'new') return $inv ?: 'gone';
        if ($inv['expires'] <= now()) return 'gone';
        if ($e = closedReason((int)$inv['owner'], $inv['kind'])) return $e;
        if (($lk = linkOf($inv)) && giveFree($lk) < 1) return 'soldout';
        $u = user((int)$inv['owner']); $queue = cardQueue($u, $type);
        if (!$queue) return 'nocard';
        foreach ($queue as $card) {
            if ($card['day_limit'] > 0 && cardLoad((int)$card['id']) + $inv['base'] > $card['day_limit']) continue;
            $busy = array_flip(array_map('intval', array_column(rows('SELECT amount FROM invoices WHERE card_id=? AND hold=1 AND amount BETWEEN ? AND ?', [$card['id'], $inv['base'] + 1, $inv['base'] + 99]), 'amount')));
            $free = array_values(array_filter(range($inv['base'] + 1, $inv['base'] + 99), fn($a) => !isset($busy[$a])));
            if (!$free) continue;
            makeCur($card);
            q("UPDATE invoices SET type=?,card_id=?,amount=?,status='pending',hold=1,started=?,expires=? WHERE id=?",
                [$type, $card['id'], $free[random_int(0, count($free) - 1)], now(), now() + $u['wait_min'] * 60, $id]);
            return invoice($id);
        }
        return 'full';
    });
}
/** Vaqti tugagan hisobni qaytadan ochish. */
function retryInvoice(array $inv): array {
    $open = row("SELECT * FROM invoices WHERE owner=? AND kind=? AND ref=? AND ref<>'' AND status IN('new','pending') AND id>? ORDER BY id DESC", [$inv['owner'], $inv['kind'], $inv['ref'], $inv['id']]);
    return $open ?: newInvoice((int)$inv['owner'], $inv['kind'], (int)$inv['base'], ['shop_id' => $inv['shop_id'], 'ref' => $inv['ref'], 'title' => $inv['title'], 'payer' => (int)$inv['payer'], 'back' => $inv['back'], 'meta' => json_decode($inv['meta'], true) ?: new stdClass, 'ip' => $inv['ip']]);
}

// ---------------------------------------------------------------- bank xabari
function norm(string $s): string { return mb_strtolower(str_replace(['‘', '’', 'ʻ', 'ʼ', '`', '´'], "'", $s)); }
/** "17.000,00" / "1'020.61" / "58,200.00" / "250 000" -> tiyin */
function tiyin(string $s): ?int {
    $s = preg_replace("/[\\s\x{00a0}\x{202f}']/u", '', $s);
    if (!preg_match('/^\d[\d.,]*$/', $s)) return null;
    $frac = '00';
    if (preg_match('/^(.*)[.,](\d{1,2})$/', $s, $m)) { $s = $m[1]; $frac = str_pad($m[2], 2, '0'); }
    $s = str_replace(['.', ','], '', $s);
    return $s === '' || strlen($s) > 12 ? null : (int)$s * 100 + (int)$frac;
}
/** Faqat haqiqiy kirim: ['amount'=>tiyin,'last4'=>..,'ts'=>..]. Chiqim, bekor qilish va tushunarsiz xabar: null. */
function parseBank(string $text, int $msgTs): ?array {
    $n = norm($text);
    foreach (['❌', '➖', '💸', '🔴', 'bekor qil'] as $bad) if (str_contains($n, $bad)) return null;
    $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $n))));
    if (!$lines) return null;
    foreach (['отмен', 'возврат', 'cancel', 'reversal', 'refund', "to'lov", 'списание', 'spisanie', 'оплата', 'oplata', 'покупка', 'pokupka', 'снятие', 'cashback', 'keshbek', 'кэшбэк', 'кешбэк'] as $bad) if (str_contains($lines[0], $bad)) return null;
    $credit = false;
    foreach (["to'ldirish", 'пополнение', 'popolnenie', 'зачисление', 'zachislenie', 'поступление', 'kirim', 'top-up', 'top up', 'перевод на карту', 'perevod na kartu'] as $w)
        if (str_contains($lines[0], $w)) $credit = true;
    if (!$credit) return null;
    $amount = null; $last4 = null; $ts = $msgTs;
    foreach ($lines as $l) {
        if ($amount === null && !preg_match('/💰|💵|balans|баланс|остаток|ostatok|qoldiq|доступно/u', $l)
            && preg_match("/(?:➕|\\+)\\s*([\\d][\\d.,'\\s\x{00a0}\x{202f}]*)\\s*(?:uzs|so'm|сум|sum)/u", $l, $m)) $amount = tiyin($m[1]);
        if ($last4 === null && preg_match('/[*•]+\s?(\d{4})(?!\d)/u', $l, $m)) $last4 = $m[1];
        if (preg_match('/(\d{1,2}):(\d{2})(?::\d{2})?\s+(\d{2})\.(\d{2})\.(\d{4}|\d{2})(?!\d)/', $l, $m)) $ts = mktime((int)$m[1], (int)$m[2], 0, (int)$m[4], (int)$m[3], (int)$m[5] % 100 + 2000);
        elseif (preg_match('/(\d{2})\.(\d{2})\.(\d{4}|\d{2})\s+(\d{1,2}):(\d{2})/', $l, $m)) $ts = mktime((int)$m[4], (int)$m[5], 0, (int)$m[2], (int)$m[1], (int)$m[3] % 100 + 2000);
    }
    if (!$amount || !$last4) return null;
    if (abs($ts - $msgTs) > DAY) $ts = $msgTs;
    return ['amount' => $amount, 'last4' => $last4, 'ts' => $ts];
}
/** Bank botidan kelgan kirim. Qaytaradi: paid|check|late|unmatched|dup|nocard|ignored */
function bankNotice(array $u, string $type, string $text, int $msgTs, string $key): string {
    q('UPDATE users SET last_notice=? WHERE id=?', [now(), $u['id']]);
    if (!$n = parseBank($text, $msgTs)) return 'ignored';
    $card = row('SELECT * FROM cards WHERE owner=? AND type=? AND last4=?', [$u['id'], $type, $n['last4']]);
    if (!$card) return 'nocard';
    [$res, $inv, $nid] = tx(function () use ($u, $type, $n, $card, $key) {
        $s = q('INSERT OR IGNORE INTO notices(owner,card_id,amount,ts,k) VALUES(?,?,?,?,?)', [$u['id'], $card['id'], $n['amount'], $n['ts'], $key]);
        if (!$s->rowCount()) return ['dup', null, 0];
        $nid = lastId();
        if ($n['amount'] % 100) return ['unmatched', null, $nid];
        $inv = row("SELECT * FROM invoices WHERE card_id=? AND amount=? AND hold=1", [$card['id'], intdiv($n['amount'], 100)]);
        if (!$inv || $n['ts'] < $inv['started'] - 120) return ['unmatched', null, $nid];
        if ($n['ts'] > $inv['expires'] + 60 || $inv['status'] === 'cancelled') return ['late', $inv, $nid];
        if ($type === 'uzcard' && setting('uzcard_auto') !== '1') return ['check', $inv, $nid];
        return [markPaid((int)$inv['id'], $nid, intdiv($n['amount'], 100)) ? 'paid' : 'unmatched', $inv, $nid];
    });
    if ($res === 'paid') afterPaid((int)$inv['id']);
    if ($res === 'late' || $res === 'check') openClaim($inv, $nid, $res);
    return $res;
}
/** Atomar tasdiq: bitta kirim faqat bitta hisobni yopadi. */
function markPaid(int $id, int $notice, int $sum): bool {
    return tx(function () use ($id, $notice, $sum) {
        if ($notice && !q('UPDATE notices SET invoice_id=? WHERE id=? AND invoice_id=0', [$id, $notice])->rowCount()) return false;
        $ok = q("UPDATE invoices SET status='paid',hold=0,paid_at=?,paid_amount=? WHERE id=? AND status IN('pending','expired','cancelled')", [now(), $sum, $id])->rowCount();
        if (!$ok) { if ($notice) q('UPDATE notices SET invoice_id=0 WHERE id=?', [$notice]); return false; }
        $inv = invoice($id);
        q('UPDATE cards SET run_n=run_n+1,run_sum=run_sum+? WHERE id=?', [$sum, $inv['card_id']]);
        q("UPDATE claims SET status='accepted' WHERE invoice_id=? AND status='open'", [$id]);
        giveTake($inv);
        if ($inv['kind'] === 'donate') { $dm = json_decode($inv['meta'], true) ?: []; donAdd((int)$inv['owner'], $id, (string)($dm['name'] ?? ''), (string)($dm['msg'] ?? ''), $sum > $inv['base'] && $sum < $inv['base'] + 100 ? (int)$inv['base'] : $sum); }
        if ($inv['shop_id'] && ($s = row('SELECT * FROM shops WHERE id=?', [$inv['shop_id']])) && $s['hook'] !== '')
            q('INSERT INTO hooks(invoice_id,url,secret,body,next_at) VALUES(?,?,?,?,?)', [$id, $s['hook'], $s['secret'], json_encode(apiView($inv) + ['event' => 'paid'], JSON_UNESCAPED_UNICODE), now()]);
        return true;
    });
}
function apiView(array $i): array {
    return ['invoice_id' => (int)$i['id'], 'order_id' => $i['ref'], 'status' => $i['status'], 'amount' => (int)$i['base'], 'pay_amount' => (int)$i['amount'],
        'paid_amount' => (int)$i['paid_amount'], 'exact' => $i['status'] === 'paid' && $i['paid_amount'] == $i['amount'], 'paid_at' => $i['paid_at'] ? date('c', (int)$i['paid_at']) : null, 'pay_url' => payUrl($i)];
}
function afterPaid(int $id): void {
    $inv = invoice($id); $meta = json_decode($inv['meta'], true) ?: [];
    $what = $inv['title'] !== '' ? "\n📝 " . h($inv['title']) : '';
    $give = giveView($inv); $gx = '';
    if ($give) { $gx = $give['none'] ? "\n⚠️ Kod qolmagan, mijozga o'zingiz yuboring" : "\n📦 Mijozga avtomatik berildi"; if ($give['kind'] === 'codes' && ($lk = linkOf($inv)) && ($lf = max(0, giveFree($lk))) <= 3) $gx .= "\n🔑 Qolgan kodlar: $lf"; }
    if ($inv['kind'] === 'donate' && !empty($meta['msg'])) $gx .= "\n💬 " . h($meta['msg']);
    say((int)$inv['owner'], "✅ <b>+" . som($inv['paid_amount']) . " so'm</b> tasdiqlandi\n🧾 #{$inv['id']}" . ($inv['ref'] !== '' && $inv['kind'] === 'order' ? ' · ' . h($inv['ref']) : '') . $what . $gx);
    if ($inv['payer']) {
        $l = user((int)$inv['payer'])['lang'] ?? 'uz';
        say((int)$inv['payer'], tr($l, 'paid', som($inv['paid_amount'])) . $what . ($give && !$give['none'] && $give['text'] !== '' ? "\n\n📦 " . h($give['text']) : ''), $give && !$give['none'] && $give['kind'] === 'file' ? kb([[['text' => tr($l, 'getfile'), 'web_app' => ['url' => payUrl($inv)]]]]) : ($inv['back'] ? kb([[bu(tr($l, 'back'), $inv['back'])]]) : null));
    }
    if ($inv['kind'] === 'sub') {
        extendPlan((int)$meta['uid'], (string)$meta['plan'], 30);
        $u = user((int)$meta['uid']);
        say((int)$meta['uid'], "⭐ Tarif yoqildi. Amal qiladi: <b>" . date('d.m.Y', (int)$u['until']) . "</b> gacha.");
    }
    if ($inv['kind'] === 'link' && !empty($meta['link'])) q('UPDATE links SET active=0 WHERE id=? AND multi=0', [$meta['link']]);
    if ($inv['kind'] === 'chan') grantMember((int)$meta['channel'], (int)$inv['payer'], (int)($meta['days'] ?? 0), (int)($meta['posts'] ?? 0));
    sendHooks($id);
}

// ---------------------------------------------------------------- muammoli to'lov
/** Shu hisobga mos kelishi mumkin bo'lgan, hech kimga yozilmagan kirimlar. */
function candidates(array $inv): array {
    if (!$inv['card_id']) return [];
    return rows('SELECT * FROM notices WHERE card_id=? AND invoice_id=0 AND ts BETWEEN ? AND ? ORDER BY ABS(amount-?) LIMIT 4', [$inv['card_id'], $inv['started'] - 120, $inv['expires'] + 6 * 3600, $inv['amount'] * 100]);
}
function openClaim(array $inv, int $notice = 0, string $why = 'user'): array {
    [$c, $new] = tx(function () use ($inv, $notice) {
        $c = row("SELECT * FROM claims WHERE invoice_id=? AND status='open'", [$inv['id']]);
        if ($c) { if ($notice) q('UPDATE claims SET notice_id=? WHERE id=?', [$notice, $c['id']]); return [$c, false]; }
        q('INSERT INTO claims(invoice_id,owner,notice_id,created) VALUES(?,?,?,?)', [$inv['id'], $inv['owner'], $notice, now()]);
        return [row('SELECT * FROM claims WHERE id=?', [lastId()]), true];
    });
    if ($new && $why !== 'user') sendClaim((int)$c['id'], $why);
    return $c;
}
function sendClaim(int $id, string $why = 'user'): void {
    $c = row('SELECT * FROM claims WHERE id=?', [$id]); $inv = invoice((int)$c['invoice_id']);
    $card = row('SELECT * FROM cards WHERE id=?', [$inv['card_id']]);
    $t = ['late' => '⏰ <b>Pul kech tushdi</b>', 'check' => '🔎 <b>Uzcard to\'lovini tekshiring</b>', 'remind' => '⏳ <b>Murojaat javob kutyapti</b>'][$why] ?? '🆘 <b>To\'lovchi murojaat qildi</b>';
    $t .= "\n\n🧾 #{$inv['id']}" . ($inv['ref'] !== '' && $inv['kind'] === 'order' ? ' · ' . h($inv['ref']) : '') . ($inv['title'] !== '' ? "\n📝 " . h($inv['title']) : '')
        . "\nKutilgan: <b>" . som($inv['amount']) . " so'm</b>" . ($card ? "\nKarta: " . strtoupper($card['type']) . " *{$card['last4']}" : '') . "\nBoshlangan: " . date('H:i d.m', (int)$inv['started']);
    $found = candidates($inv);
    if ($found) { $t .= "\n\n<b>Kartaga tushgan, hali hech kimga yozilmagan pullar:</b>"; foreach ($found as $n) $t .= "\n• " . som(intdiv((int)$n['amount'], 100)) . " so'm — " . date('H:i', (int)$n['ts']); }
    else $t .= "\n\n⚠️ <b>Mos tushum topilmadi.</b> Chek soxta bo'lishi mumkin: avval bank ilovangizni tekshiring.";
    foreach (team((int)$c['owner']) as $to) say($to, $t, kb([[wa("🔎 Ko'rish va hal qilish", "claim$id")]]));
}
/** Chat xabari. $side: payer|admin. $file: tg:FILE_ID:photo|document yoki lokal fayl nomi. */
function chatAdd(array $claim, string $side, string $text, string $file = ''): void {
    $text = mb_substr(trim($text), 0, 1500);
    q('INSERT INTO chat(claim_id,side,text,file,created) VALUES(?,?,?,?,?)', [$claim['id'], $side, $text, $file, now()]);
    if ($side === 'admin') q('UPDATE claims SET answered=1 WHERE id=?', [$claim['id']]);
    $inv = invoice((int)$claim['invoice_id']);
    if ($side === 'payer') {
        $first = (int)val('SELECT COUNT(*) FROM chat WHERE claim_id=?', [$claim['id']]) === 1;
        foreach (team((int)$claim['owner']) as $to) relay($to, "👤 <b>To'lovchi</b> (#{$inv['id']}): " . h($text), $file, kb([[wa('💬 Javob yozish', "claim{$claim['id']}")]]));
        if ($first) sendClaim((int)$claim['id']);
    } elseif ($inv['payer']) relay((int)$inv['payer'], '👨‍💼 <b>Admin</b>: ' . h($text), $file, payKb($inv, user((int)$inv['payer'])['lang'] ?? 'uz'));
}
function relay(int $to, string $cap, string $file, array $kb): void {
    if ($file === '') { say($to, $cap, $kb); return; }
    $l = langOf($to); if ($l !== 'uz') { $cap = L($l, $cap); $kb = kbLang($l, $kb); }
    $p = ['chat_id' => $to, 'caption' => mb_substr($cap, 0, 1000), 'parse_mode' => 'HTML', 'reply_markup' => $kb];
    if (str_starts_with($file, 'tg:')) { [, $id, $kind] = explode(':', $file); tg($kind === 'photo' ? 'sendPhoto' : 'sendDocument', $p + [$kind => $id]); return; }
    tg('sendDocument', $p, ['document' => T_DATA . '/files/' . basename($file)]);
}
function closeClaim(int $id, bool $ok, int $notice, int $sum, string $why = ''): bool {
    $c = row("SELECT * FROM claims WHERE id=? AND status='open'", [$id]); if (!$c) return false;
    $inv = invoice((int)$c['invoice_id']);
    if ($ok) {
        if ($notice) { $n = row('SELECT * FROM notices WHERE id=? AND card_id=? AND invoice_id=0', [$notice, $inv['card_id']]); if (!$n) return false; $sum = intdiv((int)$n['amount'], 100); }
        if (!markPaid((int)$inv['id'], $notice, $sum)) return false;
        afterPaid((int)$inv['id']); return true;
    }
    if (!q("UPDATE claims SET status='rejected' WHERE id=? AND status='open'", [$id])->rowCount()) return false;
    q('INSERT INTO chat(claim_id,side,text,created) VALUES(?,?,?,?)', [$id, 'system', $why, now()]);
    if ($inv['payer']) say((int)$inv['payer'], tr(user((int)$inv['payer'])['lang'] ?? 'uz', 'rejected', (string)$inv['id']) . ($why !== '' ? "\n📝 " . h($why) : ''));
    return true;
}

// ---------------------------------------------------------------- webhook (do'kon saytiga)
function publicHost(string $url): ?array {
    $p = parse_url($url);
    if (($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['user']) || (isset($p['port']) && $p['port'] !== 443)) return null;
    $ip = filter_var($p['host'], FILTER_VALIDATE_IP) ? $p['host'] : gethostbyname($p['host']);
    return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ? [$p['host'], $ip] : null;
}
function sendHooks(int $inv = 0): void {
    foreach (rows('SELECT * FROM hooks WHERE done=0 AND next_at<=?' . ($inv ? ' AND invoice_id=' . $inv : '') . ' LIMIT 20', [now()]) as $k) {
        // band qilib olamiz: cron va webhook bir vaqtda ikki marta yubormasin
        if (!q('UPDATE hooks SET next_at=?,tries=tries+1 WHERE id=? AND next_at=?', [now() + min(3600, 60 * 2 ** $k['tries']), $k['id'], $k['next_at']])->rowCount()) continue;
        $code = 0;
        if (isset($GLOBALS['fake_hook'])) $code = ($GLOBALS['fake_hook'])($k);
        elseif ($hst = publicHost($k['url'])) {
            $ts = (string)now(); $c = curl_init($k['url']);
            curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $k['body'], CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_RESOLVE => ["{$hst[0]}:443:{$hst[1]}"], CURLOPT_HTTPHEADER => ['Content-Type: application/json', "X-Tushdi-Time: $ts", 'X-Tushdi-Sign: ' . hash_hmac('sha256', "$ts.{$k['body']}", $k['secret'])]]);
            curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        }
        if ($code >= 200 && $code < 300) q('UPDATE hooks SET done=1 WHERE id=?', [$k['id']]);
        elseif ($k['tries'] >= 11) { q('UPDATE hooks SET done=2 WHERE id=?', [$k['id']]); $o = invoice((int)$k['invoice_id']); say((int)$o['owner'], "⚠️ #{$o['id']} to'lovi haqida saytingizga xabar yetib bormadi (javob: $code). Webhook manzilini tekshiring."); }
    }
}

// ---------------------------------------------------------------- pullik kanal va guruh
function grantMember(int $chan, int $uid, int $days, int $posts): void {
    $c = row('SELECT * FROM channels WHERE id=?', [$chan]); if (!$c || !$uid) return;
    q('INSERT OR IGNORE INTO members(channel_id,uid) VALUES(?,?)', [$chan, $uid]);
    $m = row('SELECT * FROM members WHERE channel_id=? AND uid=?', [$chan, $uid]);
    q('UPDATE members SET until=?,posts=posts+?,warned=0 WHERE id=?', [$days ? max(now(), (int)$m['until']) + $days * DAY : $m['until'], $posts, $m['id']]);
    $m = row('SELECT * FROM members WHERE id=?', [$m['id']]); $l = user($uid)['lang'] ?? 'uz';
    $till = $m['until'] > now() ? "\n📅 " . date('d.m.Y', (int)$m['until']) : '';
    if ($c['mode'] === 'write') {
        tg('restrictChatMember', ['chat_id' => $c['chat_id'], 'user_id' => $uid, 'permissions' => array_fill_keys(['can_send_messages', 'can_send_photos', 'can_send_videos', 'can_send_documents', 'can_send_audios', 'can_send_voice_notes', 'can_send_video_notes', 'can_send_other_messages', 'can_send_polls', 'can_add_web_page_previews', 'can_invite_users'], true)]);
        say($uid, tr($l, 'canwrite', h($c['title'])) . $till . ($m['posts'] ? "\n✍️ {$m['posts']}" : '')); return;
    }
    if (!$c['link']) { $c['link'] = tg('createChatInviteLink', ['chat_id' => $c['chat_id'], 'name' => 'Tushdi', 'creates_join_request' => true])['result']['invite_link'] ?? ''; q('UPDATE channels SET link=? WHERE id=?', [$c['link'], $chan]); }
    if (!$c['link']) say((int)$c['owner'], "⚠️ «" . h($c['title']) . "»: taklif havolasi ochilmadi. Botga «Odam qo'shish» huquqini bering. To'lovchi: <code>$uid</code>");
    say($uid, tr($l, 'canjoin', h($c['title'])) . $till, $c['link'] ? kb([[bu(tr($l, 'join'), $c['link'])]]) : null);
}
function memberOk(?array $m): bool { return $m && ($m['until'] > now() || $m['posts'] > 0); }

// ---------------------------------------------------------------- to'lovchi matnlari (uz/ru/en)
function tr(string $l, string $k, string ...$a): string {
    static $t = [
        'choose' => ["Qaysi kartaga o'tkazasiz?", 'На какую карту переведёте?', "Which card will you pay to?"],
        'humo' => ['Humo', 'Humo', "Humo"], 'uzcard' => ['Uzcard', 'Uzcard', "Uzcard"],
        'exact' => ["Aynan shu summani o'tkazing. Boshqa summa avtomatik qabul qilinmaydi.", 'Переведите ровно эту сумму. Другая сумма не зачислится автоматически.', "Transfer exactly this amount. Any other amount will not be accepted automatically."],
        'wait' => ["Pul tushishi bilan o'zi tasdiqlanadi.", 'Подтвердится само, как только деньги поступят.', "It is confirmed as soon as the money arrives."],
        'till' => ['Vaqt: %s gacha', 'Время: до %s', "Time: until %s"],
        'paid' => ["✅ <b>To'lov qabul qilindi</b>: %s so'm", '✅ <b>Оплата принята</b>: %s сум', "✅ <b>Payment accepted</b>: %s UZS"],
        'expired' => ["⏰ <b>To'lovingiz qabul qilinmadi</b>\nVaqt ichida pul tushgani topilmadi. Agar pul o'tkazgan bo'lsangiz, chekni adminga yuboring.", '⏰ <b>Оплата не принята</b>
За отведённое время деньги не поступили. Если вы перевели деньги, отправьте чек администратору.', "⏰ <b>Payment not accepted</b>\nNo money arrived in time. If you did transfer it, send the receipt to the seller."],
        'delayed' => ["⏳ <b>Tekshiruv kechikmoqda</b>\nPul o'tkazgan bo'lsangiz, xavotir olmang va qayta o'tkazmang. Chekni yuboring, admin tekshiradi.", '⏳ <b>Проверка задерживается</b>
Если вы уже перевели деньги, не переводите повторно. Отправьте чек, администратор проверит.', "⏳ <b>Confirmation is delayed</b>\nIf you have already paid, do not pay again. Send the receipt and the seller will check it."],
        'sent' => ['✅ Adminga yuborildi. Javobini shu yerda olasiz.', '✅ Отправлено администратору. Ответ придёт сюда.', "✅ Sent to the seller. The reply will come here."],
        'rejected' => ["❌ Murojaatingiz rad etildi (#%s).", '❌ Обращение отклонено (#%s).', "❌ Your request was declined (#%s)."],
        'toomany' => ["Juda ko'p urinish. Birozdan keyin qayta urining.", 'Слишком много попыток. Попробуйте позже.', "Too many attempts. Please try again later."],
        'closed' => ["Hozir to'lov qabul qilinmayapti. Sotuvchiga murojaat qiling. Pul o'tkazmang.", 'Сейчас оплата не принимается. Обратитесь к продавцу. Не переводите деньги.', "Payments are not accepted right now. Contact the seller. Do not transfer money."],
        'full' => ["Bu turdagi kartalar hozir band yoki chegarasi to'lgan. Boshqa turini tanlang yoki birozdan keyin urining.", 'Карты этого типа заняты или достигли лимита. Выберите другой тип или попробуйте позже.', "Cards of this type are busy or have reached their limit. Choose the other type or try later."],
        'gone' => ["Bu to'lov topilmadi yoki eskirgan.", 'Платёж не найден или устарел.', "This payment was not found or has expired."],
        'back' => ["↩️ Do'konga qaytish", '↩️ Вернуться в магазин', "↩️ Back to the shop"],
        'canwrite' => ["✍️ «%s» guruhida yozishingiz mumkin.", '✍️ Теперь вы можете писать в группе «%s».', "✍️ You can now write in the group «%s»."],
        'canjoin' => ["🎉 «%s» uchun obunangiz faol. Tugmani bosib qo'shilish so'rovini yuboring, bot o'zi qabul qiladi.", '🎉 Подписка на «%s» активна. Нажмите кнопку и отправьте заявку, бот примет её сам.', "🎉 Your subscription to «%s» is active. Tap the button and send a join request, the bot will accept it."],
        'join' => ["➡️ Qo'shilish", '➡️ Вступить', "➡️ Join"],
        'subend' => ["⏳ «%s» obunangiz %s kuni tugaydi.", '⏳ Подписка на «%s» закончится %s.', "⏳ Your subscription to «%s» ends on %s."], 'subover' => ["⌛ «%s» obunangiz tugadi.", '⌛ Подписка на «%s» закончилась.', "⌛ Your subscription to «%s» has ended."],
        'renew' => ['🔄 Uzaytirish', '🔄 Продлить', "🔄 Renew"],
        'pickplan' => ['Muddatni tanlang', 'Выберите срок', "Choose a period"], 'pay' => ["💳 To'lash", '💳 Оплатить', "💳 Pay"], 'help' => ["🧾 Chek yuborish yoki qayta to'lash", '🧾 Отправить чек или оплатить снова', "🧾 Send a receipt or pay again"],
        'soldout' => ['Hozircha tugagan. Sotuvchi tez orada to\'ldiradi.', 'Пока закончилось. Продавец скоро пополнит.', 'Sold out for now. The seller will restock soon.'], 'getfile' => ['📦 Faylni olish', '📦 Получить файл', '📦 Get the file'],
        'checking' => ["🔎 Pul topildi, admin tekshiryapti", '🔎 Деньги найдены, администратор проверяет', "🔎 The money was found, the seller is checking"],
    ];
    $s = $t[$k][['uz' => 0, 'ru' => 1, 'en' => 2][$l] ?? 0] ?? $k;
    return $a ? vsprintf($s, $a) : $s;
}
