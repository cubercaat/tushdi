<?php
require_once __DIR__ . '/boot.php';
// Kalitsiz: ish takrorlansa ham zararsiz, lekin 30 soniyada bir martadan ko'p ishlamaydi
if (!cfg('bot_token') || now() - (int)kv('tick') < 30) exit('ok');
@set_time_limit(55);
$l = fopen(T_DATA . '/cron.lock', 'c'); if (!flock($l, LOCK_EX | LOCK_NB)) exit('band');
tick(); echo 'ok';
