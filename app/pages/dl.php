<?php
/* /dl/{file_id}: log the click (and sync linked Board download counter), then 302 to the file. */
$id = (int)($segs[1] ?? 0);
$f = $id ? row('SELECT f.id, f.app_id, f.url, a.name AS app_name FROM app_files f JOIN apps a ON a.id=f.app_id WHERE f.id=? AND f.hidden=0 AND a.hidden=0 AND a.ignored=0', [$id]) : null;
if (!$f || !preg_match('#^https://#i', (string)$f['url'])) { http_response_code(404); echo 'Not found'; exit; }
try {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    if (!is_bot_ua($ua) && rate_hit('dl:' . hmac(client_ip()), 60, 3600)) {
        $ref = parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_HOST) ?: '';
        ins('downloads', ['file_id' => $f['id'], 'app_id' => $f['app_id'], 'ts' => time(), 'country' => $_SERVER['HTTP_CF_IPCOUNTRY'] ?? '', 'device' => device_of($ua), 'referrer' => mb_substr((string)$ref, 0, 190)]);
        if (table_exists('boards')) {
            // Linked board first (public_app_id = apps.id); boards never linked yet still match by app name.
            try {
                q('UPDATE boards SET downloads_count = downloads_count + 1 WHERE public_app_id = ?', [(int)$f['app_id']]);
                if (!empty($f['app_name'])) q('UPDATE boards SET downloads_count = downloads_count + 1 WHERE public_app_id IS NULL AND LOWER(name) = LOWER(?)', [(string)$f['app_name']]);
            } catch (Throwable $e) {
                if (!empty($f['app_name'])) q('UPDATE boards SET downloads_count = downloads_count + 1 WHERE LOWER(name) = LOWER(?)', [(string)$f['app_name']]);
            }
        }
    }
} catch (Throwable $e) {}
header('Cache-Control: no-store'); header('Location: ' . $f['url'], true, 302); exit;
