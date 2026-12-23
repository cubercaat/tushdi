<?php
declare(strict_types=1);
// Har daqiqada: muddati tugaganlar, webhook qayta urinish, eslatmalar, obunalar, hisobot, zaxira.
require_once __DIR__ . '/bot.php';

function tick(): void {
    $step = function (string $n, callable $f) { try { $f(); } catch (Throwable $e) { logErr("tick/$n: " . $e->getMessage() . ' @' . $e->getLine()); } };
    $step('menu', fn() => setupMenu());
    $step('expire', function () {
        foreach (rows("SELECT * FROM invoices WHERE status='pending' AND expires+45<=? LIMIT 200", [now()]) as $i) { // 45 s: bank xabari yo'lda bo'lishi mumkin
            if (!q("UPDATE invoices SET status='expired' WHERE id=? AND status='pending'", [$i['id']])->rowCount() || !$i['payer']) continue;
            $l = user((int)$i['payer'])['lang'] ?? 'uz'; $o = user((int)$i['owner']);
            if (row("SELECT 1 FROM claims WHERE invoice_id=? AND status='open'", [$i['id']])) { say((int)$i['payer'], tr($l, 'checking')); continue; }
            say((int)$i['payer'], tr($l, $o['biz_on'] ? 'expired' : 'delayed'), payKb(invoice((int)$i['id']), $l));
        }
        q("UPDATE invoices SET status='expired' WHERE status='new' AND expires<=?", [now()]);
        q("UPDATE invoices SET hold=0 WHERE hold=1 AND status<>'pending' AND expires+?<=?", [HOLD, now()]);
    });
    $step('hooks', fn() => sendHooks());
    $step('claims', function () {
        foreach (rows("SELECT * FROM claims WHERE status='open' AND answered=0 AND reminded<2 AND created+CASE reminded WHEN 0 THEN 900 ELSE 3600 END<=? LIMIT 30", [now()]) as $c)
            if (q('UPDATE claims SET reminded=reminded+1 WHERE id=? AND reminded=?', [$c['id'], $c['reminded']])->rowCount()) sendClaim((int)$c['id'], 'remind');
    });
    $step('outbox', function () { foreach (rows('SELECT * FROM outbox ORDER BY id LIMIT 200') as $o) { q('DELETE FROM outbox WHERE id=?', [$o['id']]); say((int)$o['uid'], $o['text']); if (!isset($GLOBALS['fake_tg'])) usleep(60000); } });
    $step('groups', function () { foreach (rows("SELECT * FROM kv WHERE k LIKE 'gdel:%' AND CAST(v AS INTEGER)<?", [now() - 60]) as $x) { [, $c, $m] = explode(':', $x['k']); q('DELETE FROM kv WHERE k=?', [$x['k']]); tg('deleteMessage', ['chat_id' => $c, 'message_id' => $m]); } });
    $step('members', function () {
        foreach (rows('SELECT m.*,c.title,c.mode,c.chat_id FROM members m JOIN channels c ON c.id=m.channel_id WHERE m.until>0 AND m.warned<3 AND m.until<? LIMIT 100', [now() + 3 * DAY]) as $m) {
            $left = $m['until'] - now(); $w = $left <= 0 ? 3 : ($left < DAY ? 2 : 1); if ($w <= $m['warned']) continue;
            if (!q('UPDATE members SET warned=? WHERE id=? AND warned=? AND until=?', [$w, $m['id'], $m['warned'], $m['until']])->rowCount()) continue;
            $l = user((int)$m['uid'])['lang'] ?? 'uz'; $k = kb([[bu(tr($l, 'renew'), botLink('c_' . $m['channel_id']))]]);
            if ($w < 3) { say((int)$m['uid'], tr($l, 'subend', h($m['title']), date('d.m', (int)$m['until'])), $k); continue; }
            if ($m['mode'] === 'join') { tg('banChatMember', ['chat_id' => $m['chat_id'], 'user_id' => $m['uid']]); tg('unbanChatMember', ['chat_id' => $m['chat_id'], 'user_id' => $m['uid'], 'only_if_banned' => true]); }
            say((int)$m['uid'], tr($l, 'subover', h($m['title'])), $k);
        }
    });
    $step('plans', function () {
        foreach (rows("SELECT * FROM users WHERE plan<>'' AND warned<4 AND blocked=0 AND id<>? AND until<? LIMIT 100", [admin(), now() + 3 * DAY]) as $u) {
            $left = $u['until'] - now(); $g = $u['plan'] === 'trial' ? 0 : GRACE;
            $w = $left + $g <= 0 ? 4 : ($left <= 0 ? 3 : ($left < DAY ? 2 : 1)); if ($w <= $u['warned']) continue;
            if (!q('UPDATE users SET warned=? WHERE id=? AND warned=?', [$w, $u['id'], $u['warned']])->rowCount()) continue;
            [$pl, $pr, $d] = quote($u, $u['plan'] === 'mini' && miniOk($u) ? 'mini' : 'full'); $k = kb([[wa("⭐ To'lash — " . som($pr) . " so'm" . ($d ? " (−$d%)" : ''), 'plan')]]);
            say((int)$u['id'], [1 => "⏳ Tarifingiz " . date('d.m H:i', (int)$u['until']) . " da tugaydi.", 2 => "⏳ Tarifingiz tugashiga 1 kundan kam qoldi.", 3 => "⚠️ Tarif tugadi. Yana 1 kun imtiyozli ishlaydi.", 4 => "⛔ Tarif tugadi, yangi to'lovlar ochilmaydi."][$w], $k);
        }
    });
    $step('report', function () {
        if ((int)date('G', now()) < 22) return; $d = date('Y-m-d', now());
        foreach (rows('SELECT * FROM users WHERE report=1 AND reported<>? AND id IN (SELECT owner FROM cards) LIMIT 100', [$d]) as $u) {
            q('UPDATE users SET reported=? WHERE id=?', [$d, $u['id']]);
            if (val("SELECT 1 FROM invoices WHERE owner=? AND started>=?", [$u['id'], dayStart()])) say((int)$u['id'], "🌙 <b>Bugungi hisobot</b>\n" . statText((int)$u['id'], dayStart()) . (($o = (int)val("SELECT COUNT(*) FROM claims WHERE owner=? AND status='open'", [$u['id']])) ? "\n🆘 Javob kutayotgan murojaat: $o" : ''));
        }
    });
    if (allow('health', 1, 600)) $step('health', function () {
        foreach (rows("SELECT * FROM users WHERE biz_on=1 AND biz_id<>'' ORDER BY RANDOM() LIMIT 25") as $u) {
            $r = tg('getBusinessConnection', ['business_connection_id' => $u['biz_id']]);
            if (($r['ok'] ?? false) && empty($r['result']['is_enabled'])) bizConnection($r['result']);
        }
    });
    if (allow('risk', 1, 600)) $step('risk', fn() => riskAlert());
    if (allow('daily', 1, DAY)) $step('daily', function () {
        $dir = T_DATA . '/backups'; @mkdir($dir, 0700, true); $f = "$dir/" . date('Ymd') . '.sqlite'; if (!is_file($f)) db()->exec('VACUUM INTO ' . db()->quote($f));
        foreach (array_slice(array_reverse(glob("$dir/*.sqlite")), 7) as $x) unlink($x);
        foreach (glob(T_DATA . '/files/*') ?: [] as $x) if (filemtime($x) < now() - 30 * DAY) unlink($x);
        // Hech bir havola yoki berilgan buyurtmada yo'q mahsulot fayllari
        $used = array_flip(array_merge(array_column(rows("SELECT give_file f FROM links WHERE give_file<>'' AND active=1"), 'f'), array_column(rows("SELECT file f FROM gives WHERE file<>'' AND created>?", [now() - 90 * DAY]), 'f')));
        foreach (glob(T_DATA . '/goods/*') ?: [] as $x) if (!isset($used[basename($x)]) && filemtime($x) < now() - 2 * DAY) unlink($x);
        q('DELETE FROM kv WHERE exp>0 AND exp<?', [now()]); q('DELETE FROM hooks WHERE done>0 AND next_at<?', [now() - 30 * DAY]);
        q("DELETE FROM invoices WHERE status='expired' AND card_id=0 AND created<?", [now() - 7 * DAY]);
    });
    kv('tick', (string)now());
}
