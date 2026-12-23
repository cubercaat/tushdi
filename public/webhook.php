<?php
require_once __DIR__ . '/boot.php';
if (!cfg('hook_secret') || !hash_equals((string)cfg('hook_secret'), (string)($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ''))) { http_response_code(403); exit; }
$u = json_decode((string)file_get_contents('php://input'), true);
if (is_array($u) && isset($u['update_id'])) {
    // Bir xil yangilanish ikki marta ishlanmasin; xato bo'lsa Telegram qayta yuborsin
    if (kv('upd:' . $u['update_id']) === null) {
        try { onUpdate($u); kv('upd:' . $u['update_id'], '1', 86400); }
        catch (Throwable $e) {
            logErr('update: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
            if (!allow('retry:' . $u['update_id'], 3, 3600)) { echo 'ok'; exit; }
            http_response_code(500); exit;
        }
    }
}
echo 'ok';
