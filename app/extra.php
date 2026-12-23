<?php
declare(strict_types=1);
// To'lovdan keyin avtomatik berish (matn, kod, fayl), strim donati va tarjima qatlami.

// ---------------------------------------------------------------- tarjima
/** Bot va server matnini foydalanuvchi tiliga o'giradi. Kalit: o'zbekcha satr, {} o'rniga istalgan qiymat. Topilmasa o'zicha qoladi. */
function L(string $l, string $s): string {
    if ($l !== 'ru' && $l !== 'en') return $s;
    static $d = null, $tpl = null;
    if ($d === null) { $d = include __DIR__ . '/lang.php'; $tpl = [];
        foreach ($d as $k => $v) if (str_contains((string)$k, '{}')) $tpl['~^' . str_replace('\{\}', '(.+?)', preg_quote((string)$k, '~')) . '$~u'] = $v; }
    $i = $l === 'ru' ? 0 : 1;
    $one = function (string $x) use (&$one, $d, $tpl, $i): string {
        $t = trim($x); if ($t === '') return $x; $n = str_replace(['‘', '’'], "'", $t);
        if (isset($d[$n])) return str_replace($t, $d[$n][$i], $x);
        foreach ($tpl as $re => $v) if (preg_match($re, $n, $m)) { array_shift($m); $r = $v[$i]; foreach ($m as $p) { $q = strpos($r, '{}'); if ($q !== false) $r = substr_replace($r, str_replace('{}', '', $one($p)), $q, 2); } return $r; }
        return $x;
    };
    return implode("\n", array_map($one, explode("\n", $s)));
}
function langOf(int $id): string { $l = $id > 0 ? val('SELECT lang FROM users WHERE id=?', [$id]) : 'uz'; return in_array($l, ['ru', 'en'], true) ? $l : 'uz'; }

// ---------------------------------------------------------------- to'lovdan keyin berish
const GOODS_EXT = ['pdf', 'zip', 'rar', '7z', 'docx', 'xlsx', 'pptx', 'txt', 'csv', 'jpg', 'jpeg', 'png', 'webp', 'mp3', 'mp4', 'epub', 'fb2', 'psd', 'ttf', 'otf'];
const GOODS_QUOTA = 200 << 20;
function iniBytes(string $k): int { $v = trim((string)ini_get($k)); return (int)$v * (['k' => 1 << 10, 'm' => 1 << 20, 'g' => 1 << 30][strtolower(substr($v, -1))] ?? 1); }
function upMax(): int { return min(20 << 20, max(1 << 20, iniBytes('upload_max_filesize')), max(1 << 20, iniBytes('post_max_size') - 65536)); }
function goodsDir(): string { $d = T_DATA . '/goods'; if (!is_dir($d)) @mkdir($d, 0700, true); return $d; }
function linkOf(array $inv): ?array { if ($inv['kind'] !== 'link') return null; $m = json_decode($inv['meta'], true); return empty($m['link']) ? null : row('SELECT * FROM links WHERE id=?', [(int)$m['link']]); }
function linkMeta(int $id): string { return '{"link":' . $id . '}'; }
/** Sotsa bo'ladigan kodlar soni: ochiq to'lovlarga band qilinganlari ayiriladi. Kod emas bo'lsa cheksiz. */
function giveFree(array $l): int {
    if ($l['give'] !== 'codes') return PHP_INT_MAX;
    return (int)val('SELECT COUNT(*) FROM codes WHERE link_id=? AND invoice_id=0', [$l['id']]) - (int)val("SELECT COUNT(*) FROM invoices WHERE owner=? AND kind='link' AND status='pending' AND meta=?", [$l['owner'], linkMeta((int)$l['id'])]);
}
/** To'lov tasdiqlangan zahoti (o'sha tranzaksiyada) mijozga beriladigan narsa yoziladi. */
function giveTake(array $inv): void {
    $l = linkOf($inv); if (!$l || $l['give'] === '') return;
    $text = $l['give_text']; $file = ''; $name = '';
    if ($l['give'] === 'codes') { $c = row('SELECT * FROM codes WHERE link_id=? AND invoice_id=0 ORDER BY id LIMIT 1', [$l['id']]); if ($c) q('UPDATE codes SET invoice_id=? WHERE id=?', [$inv['id'], $c['id']]); $text = $c['code'] ?? ''; }
    if ($l['give'] === 'file') { $text = ''; $file = $l['give_file']; $name = $l['give_name']; }
    q('INSERT OR IGNORE INTO gives(invoice_id,kind,text,file,name,created) VALUES(?,?,?,?,?,?)', [$inv['id'], $l['give'], $text, $file, $name, now()]);
}
function giveView(array $inv): ?array {
    if ($inv['status'] !== 'paid' || !($g = row('SELECT * FROM gives WHERE invoice_id=?', [$inv['id']]))) return null;
    return ['kind' => $g['kind'], 'text' => $g['text'], 'name' => $g['name'], 'none' => $g['text'] === '' && $g['file'] === ''];
}

// ---------------------------------------------------------------- strim donati
const DON_MIN = 1000;
function donRow(int $owner): array {
    $d = row('SELECT * FROM donates WHERE owner=?', [$owner]);
    if (!$d) { q('INSERT OR IGNORE INTO donates(owner,token,overlay,title,goal_from) VALUES(?,?,?,?,?)', [$owner, rnd(6), rnd(12), mb_substr((string)(user($owner)['name'] ?? ''), 0, 60), now()]); $d = row('SELECT * FROM donates WHERE owner=?', [$owner]); }
    return $d;
}
function donGoal(array $d): array { return ['title' => $d['goal_title'], 'max' => (int)$d['goal'], 'sum' => (int)val('SELECT COALESCE(SUM(sum),0) FROM donations WHERE owner=? AND test=0 AND created>?', [$d['owner'], $d['goal_from']])]; }
function donTop(int $owner): array { return array_map(fn($r) => ['name' => $r['name'], 'sum' => (int)$r['s']], rows("SELECT name,SUM(sum) s FROM donations WHERE owner=? AND test=0 AND anon=0 AND created>? GROUP BY name ORDER BY s DESC,MIN(id) LIMIT 5", [$owner, now() - 30 * DAY])); }
function donAdd(int $owner, int $inv, string $name, string $msg, int $sum, bool $test = false): void {
    $d = donRow($owner); $anon = trim($name) === '';
    q('INSERT INTO donations(owner,invoice_id,name,msg,sum,test,anon,created) VALUES(?,?,?,?,?,?,?,?)', [$owner, $inv, $anon ? 'Anonim' : clean($name, $d['words']), clean($msg, $d['words']), $sum, (int)$test, (int)$anon, now()]);
}
/** So'kinishlar: so'z boshidan tekshiriladi, «хлеба», «страхуем» kabi oddiy so'zlarga tegmaydi. */
const SWEAR = '~^(?:(?:на|по|о|а|не|ни|до|за)?ху(?:й|е|ё|я|и|ю)|(?:на|по|рас|вы|за|до|от|об|с|при)?пи[зс]д|бля(?:$|т|д)|(?:за|на|по|вы|у|до|об|о|съ|отъ|подъ|разъ|про|пере|дол[бп]о)?[её]б(?:а|у|л|н|и|ё|о|ы|е)|сук(?:а|и|у|ин|ой)$|суч(?:к|ар)|пид[оа]?р|муд(?:ак|ил|ень)|г[ао]нд[оа]н|залуп|шлюх|далб|долб[ао]?[её]б|жалаб|қўтоқ|кутак|котак|сикаман|сикай|сиким|онангни|фохиша|харомхўр'
    . '|(?:na|po|o|ne|ni)?(?:x|h)u(?:y|i|ye|yo|ya|yla|ylo)(?:$|[a-z])|(?:na|po|ras|vi|vy|za|do|ot)?pi[zs]d|bl(?:ya|a)(?:$|t|d)|(?:za|na|po|vi|vy|u|do|ob)?y?eb(?:a[lnt]|uch|lan|ut)|suk(?:a|i|u)$|su[c4]h?k[ai]$|pid[oa]?r|muda[kq]|g[ao]nd[oa]n|zalup|shlyux|d[oa]lb[ao]?y?[oae]b|d[oa]lban$'
    . "|jalab|jalap|(?:qo'?|ko'?)to[qk]|sikaman|sikay|sikim|sikdi|sikib|skaman|ski[sy]h|onangni|onayni|onesini|fohisha|harom[iy]|haromxo'?r|am[ci]?ini\$"
    . '|f+u+c+k|motherf|sh[i1]t(?:$|s$|t?y)|bitch|cunt$|n[i1]gg|fagg|a[s$]{2}hole|whore|puss(?:y|ies)$|dick(?:$|head)|slut)~u';
function isSwear(string $w, array $extra = []): bool {
    $w = str_replace(['ʻ', 'ʼ', '‘', '’', '`'], "'", mb_strtolower($w)); $p = preg_replace("/[^\\p{L}\\p{N}'\$@]/u", '', $w) ?? '';
    foreach (array_unique([$p, strtr($p, ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '@' => 'a', '$' => 's', '6' => 'б'])]) as $x) {
        $y = preg_replace('/(\p{L})\1{2,}/u', '$1', $x) ?? $x;
        foreach (array_unique([$x, $y, preg_replace('/(\p{L})\1+/u', '$1', $x) ?? $x]) as $z) { if (preg_match(SWEAR, $z)) return true; foreach ($extra as $e) if ($e !== '' && mb_strpos($z, $e) === 0) return true; }
    }
    return false;
}
/** Strimga chiqadigan matn: so'kinish yulduzcha, havolalar yashirin, boshqaruv belgilari yo'q. */
function clean(string $s, string $words = ''): string {
    $s = trim(preg_replace('/[\p{C}\s]+/u', ' ', $s) ?? ''); $extra = array_filter(array_map(fn($w) => str_replace(['‘', '’'], "'", mb_strtolower(trim($w))), explode(',', $words)));
    $s = preg_replace('~(?:https?://|www\.|t\.me/)\S+|\b[\w-]+\.(?:com|uz|ru|net|org|me|io|bet|xyz|info|site|top)\b\S*~iu', '***', $s) ?? $s;
    // «с у к а», «s.u.k.a» kabi ajratib yozilgan so'zlar
    $s = preg_replace_callback("/(?<![\\p{L}\\p{N}])(?:\\p{L}[\\s.,\\-_*]+){2,}\\p{L}(?![\\p{L}\\p{N}])/u", fn($m) => isSwear(preg_replace('/[^\p{L}]/u', '', $m[0]), $extra) ? '***' : $m[0], $s) ?? $s;
    return implode(' ', array_map(fn($w) => $w !== '' && (isSwear($w, $extra) || array_filter(preg_split('/[-.,_\/]+/u', $w), fn($x) => $x !== '' && isSwear($x, $extra))) ? '***' : $w, explode(' ', $s)));
}
