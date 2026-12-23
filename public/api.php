<?php
require_once __DIR__ . '/boot.php';
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
function out(int $c, array $d) { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
$key = preg_match('/^Bearer\s+(\S+)$/i', $auth, $m) ? $m[1] : (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$s = $key !== '' ? row('SELECT * FROM shops WHERE api_hash=? AND active=1', [hash('sha256', $key)]) : null;
if (!$s) { if (!allow("bad$ip", 30, 600)) out(429, ['error' => 'too_many_requests']); out(401, ['error' => 'bad_api_key']); }
if (!allow("api{$s['id']}", 120, 60)) out(429, ['error' => 'too_many_requests']);
$in = json_decode((string)file_get_contents('php://input'), true) ?: $_POST;
$get = fn(string $k) => is_scalar($in[$k] ?? $_GET[$k] ?? null) ? trim((string)($in[$k] ?? $_GET[$k])) : '';
$act = (string)($_GET['a'] ?? '');
$find = function () use ($s, $get) {
    if ($get('invoice_id') !== '') return row('SELECT * FROM invoices WHERE id=? AND shop_id=?', [(int)$get('invoice_id'), $s['id']]);
    return row("SELECT * FROM invoices WHERE shop_id=? AND ref=? AND ref<>'' ORDER BY (status='paid') DESC,id DESC LIMIT 1", [$s['id'], $get('order_id')]);
};
if ($act === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $get('amount'); $ref = $get('order_id');
    if (!ctype_digit($a) || (int)$a < 1000 || (int)$a > 50_000_000) out(422, ['error' => 'bad_amount', 'message' => "amount: 1000 - 50000000, butun so'm"]);
    if ($ref === '' || mb_strlen($ref) > 100) out(422, ['error' => 'bad_order_id']);
    $back = $get('return_url'); if ($back !== '' && !preg_match('~^https://[^\s"\'<>]+$~', $back)) out(422, ['error' => 'bad_return_url']);
    if ($e = closedReason((int)$s['owner'])) out(503, ['error' => $e, 'message' => reason($e)]);
    $i = tx(function () use ($s, $a, $ref, $back, $get) { // bir xil buyurtma uchun ikkita hisob ochilmaydi
        $o = row("SELECT * FROM invoices WHERE shop_id=? AND ref=? AND (status='paid' OR (status IN('new','pending') AND expires>?)) ORDER BY (status='paid') DESC,id DESC LIMIT 1", [$s['id'], $ref, now()]);
        return $o ?: newInvoice((int)$s['owner'], 'order', (int)$a, ['shop_id' => $s['id'], 'ref' => $ref, 'title' => $get('title'), 'back' => $back]);
    });
    if ((int)$i['base'] !== (int)$a) out(409, ['error' => 'order_exists_with_other_amount'] + apiView($i));
    out(200, apiView($i) + ['telegram_url' => botLink('p_' . $i['token'])]);
}
if ($act === 'paid') out(200, ['items' => array_map('apiView', rows("SELECT * FROM invoices WHERE shop_id=? AND status='paid' AND paid_at>? ORDER BY paid_at DESC LIMIT 100", [$s['id'], now() - 2 * DAY]))]);
if ($act === 'status') { $i = $find(); $i ? out(200, apiView($i)) : out(404, ['error' => 'not_found']); }
if ($act === 'cancel' && $_SERVER['REQUEST_METHOD'] === 'POST') { $i = $find(); if (!$i) out(404, ['error' => 'not_found']);
    q("UPDATE invoices SET status='cancelled',expires=MIN(expires,?) WHERE id=? AND status IN('new','pending')", [now(), $i['id']]); out(200, apiView(invoice((int)$i['id']))); }
out(404, ['error' => 'unknown_action']);
