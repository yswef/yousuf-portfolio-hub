<?php
declare(strict_types=1);
/* Hosted documentation sites: files live in data/sites/<slug>/ (blocked by data/.htaccess) and are served ONLY through /s/<slug>/... */

const SITE_EXT = ['html', 'htm', 'css', 'js', 'mjs', 'json', 'txt', 'md', 'xml', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'ico', 'woff', 'woff2', 'ttf', 'otf', 'map', 'mp4', 'webm', 'mp3', 'pdf'];
const SITE_MIME = ['html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8', 'css' => 'text/css; charset=utf-8', 'js' => 'application/javascript; charset=utf-8', 'mjs' => 'application/javascript; charset=utf-8',
    'json' => 'application/json; charset=utf-8', 'txt' => 'text/plain; charset=utf-8', 'md' => 'text/plain; charset=utf-8', 'xml' => 'application/xml', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif', 'ico' => 'image/x-icon', 'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf',
    'map' => 'application/json', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg', 'pdf' => 'application/pdf'];
const SITE_MAX_FILES = 3000;
const SITE_MAX_BYTES = 150 * 1048576;     // total uncompressed size (zip-bomb guard)

function sites_dir(): string { return ROOT . '/data/sites'; }
function site_dir(string $slug): string { return sites_dir() . '/' . $slug; }
function rm_tree(string $d): void {
    if (!is_dir($d)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($d);
}
function site_clean_path(string $p): ?string {          // normalise an in-site relative path; null = unsafe
    $p = str_replace('\\', '/', $p);
    if ($p === '' || $p[0] === '/' || str_contains($p, "\0") || preg_match('#(^|/)\.\.?(/|$)#', $p)) return null;
    foreach (explode('/', $p) as $seg) if ($seg !== '' && $seg[0] === '.') return null;        // no dotfiles (.htaccess, .git ...)
    return $p;
}
/** Extract a zip into $dest. Returns [files_written, skipped_names[]]. Throws on unsafe/oversized archives. */
function site_extract_zip(string $zipFile, string $dest): array {
    $z = new ZipArchive();
    if ($z->open($zipFile) !== true) throw new RuntimeException('The archive is corrupted or is not a zip file.');
    if ($z->numFiles > SITE_MAX_FILES) throw new RuntimeException('Too many files in the archive (limit ' . SITE_MAX_FILES . ').');
    $names = []; $total = 0;
    for ($i = 0; $i < $z->numFiles; $i++) { $st = $z->statIndex($i); $n = (string)$st['name']; if (str_ends_with($n, '/') || str_starts_with($n, '__MACOSX/')) continue; $names[$i] = $n; $total += (int)$st['size']; }
    if ($total > SITE_MAX_BYTES) throw new RuntimeException('Extracted size exceeds ' . fmt_size(SITE_MAX_BYTES) . '.');
    $prefix = '';                                           // a zip made from a folder has one top folder → strip it
    $tops = array_unique(array_map(fn($n) => explode('/', str_replace('\\', '/', $n))[0], $names));
    if (count($tops) === 1 && count(array_filter($names, fn($n) => str_contains(str_replace('\\', '/', $n), '/'))) === count($names)) $prefix = reset($tops) . '/';
    $ok = 0; $skipped = [];
    foreach ($names as $i => $n) {
        $rel = str_replace('\\', '/', $n); if ($prefix !== '' && str_starts_with($rel, $prefix)) $rel = substr($rel, strlen($prefix));
        $clean = site_clean_path($rel);
        $ext = strtolower(pathinfo((string)$clean, PATHINFO_EXTENSION));
        if ($clean === null || !in_array($ext, SITE_EXT, true)) { $skipped[] = $rel; continue; }       // php/exe/sh/... never stored
        $target = $dest . '/' . $clean; if (!is_dir(dirname($target))) mkdir(dirname($target), 0755, true);
        $in = $z->getStream($n); if (!$in) { $skipped[] = $rel; continue; }
        $out = fopen($target, 'wb'); stream_copy_to_stream($in, $out); fclose($out); fclose($in); $ok++;
    }
    $z->close();
    return [$ok, $skipped];
}
/** Every .html/.htm file of a site → [relative path => title guessed from <title>/<h1>/file name]. */
function site_scan_pages(string $dir): array {
    $out = [];
    if (!is_dir($dir)) return $out;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        if (!$f->isFile() || !preg_match('/\.html?$/i', $f->getFilename())) continue;
        $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($dir))), '/');
        $head = (string)file_get_contents($f->getPathname(), false, null, 0, 20000);
        $t = preg_match('#<title[^>]*>(.*?)</title>#is', $head, $m) ? trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8')) : '';
        $out[$rel] = $t !== '' ? mb_substr($t, 0, 190) : preg_replace('/\.html?$/i', '', $rel);
    }
    ksort($out);
    return $out;
}
/** Entry page of a site: index.html/index.htm first (shallowest wins), otherwise the shallowest html file. '' when the site has no html page. */
function site_detect_entry(string $slug): string {
    $pages = array_keys(site_scan_pages(site_dir($slug)));
    if (!$pages) return '';
    usort($pages, fn($a, $b) => [!preg_match('/^index\.html?$/i', basename($a)), substr_count($a, '/'), $a] <=> [!preg_match('/^index\.html?$/i', basename($b)), substr_count($b, '/'), $b]);
    return $pages[0];
}
/** Adds new pages found on disk, drops rows whose file vanished. Keeps the chosen entry page while it still exists, otherwise detects one. */
function site_sync_pages(int $siteId, string $slug): void {
    $found = site_scan_pages(site_dir($slug)); $have = [];
    foreach (rows('SELECT id, file FROM site_pages WHERE site_id=?', [$siteId]) as $r) { if (isset($found[$r['file']])) $have[$r['file']] = 1; else q('DELETE FROM site_pages WHERE id=?', [$r['id']]); }
    $n = 0;
    foreach ($found as $rel => $title) if (!isset($have[$rel])) ins('site_pages', ['site_id' => $siteId, 'file' => $rel, 'title' => $title, 'locked' => 0, 'sort' => ($rel === 'index.html' ? 0 : 10 + $n++)]);
    $entry = (string)val('SELECT entry FROM sites WHERE id=?', [$siteId]);
    if ($entry === '' || !isset($found[$entry])) upd('sites', ['entry' => site_detect_entry($slug)], 'id=?', [$siteId]);
}
/** True when the visitor holds a valid admin session (reads the admin cookie only; never creates a session for ordinary visitors). */
function is_admin_viewer(): bool {
    if (empty($_COOKIE['ysid_admin'])) return false;
    if (session_status() !== PHP_SESSION_ACTIVE) {
        if (headers_sent()) return false;      // session_name()/session_start() would only raise warnings after output began
        session_name('ysid_admin'); @session_start(['read_and_close' => true, 'cookie_httponly' => true, 'cookie_secure' => is_https(), 'cookie_samesite' => 'Lax']);
    }
    return !empty($_SESSION['admin_id']) && (time() - (int)($_SESSION['last'] ?? 0)) <= 8 * 3600;
}
/**
 * Correct the links of a return button that a hosted page already ships (#yd-home-fab):
 * the home link → this site's root, the control-panel link → this site's real admin path.
 * The page's own markup and styling are kept untouched; only hard-coded/foreign hrefs are fixed.
 */
function site_fix_fab_links(string $html): string {
    return (string)preg_replace_callback(
        '/(<div\b[^>]*\bid=["\']yd-home-fab["\'][^>]*>)(.*?)(<\/div>)/is',
        static function (array $m): string {
            $inner = (string)preg_replace_callback('/\bhref=(["\'])(.*?)\1/i', static function (array $h): string {
                $u = trim(html_entity_decode($h[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $p = parse_url($u);
                if ($p === false) return $h[0];
                $path = rtrim((string)($p['path'] ?? ''), '/');
                if ($path === '/panel' || $path === '/admin') return 'href=' . $h[1] . e(url('admin/')) . $h[1];
                if ($path === '') return 'href=' . $h[1] . e(url('')) . $h[1];
                return $h[0];
            }, $m[2]);
            return $m[1] . $inner . $m[3];
        },
        $html
    );
}
/**
 * Inject the Mother Panel floating return button into hosted-site HTML (locked/private → Admin ONLY).
 * Every hosted page gets the button by default; a page opts out with <meta name="yd-fab" content="off">.
 */
function site_inject_fab(string $html, bool $lockedOrAdminOnly): string {
    // إخفاء الزر اختياري فقط: <meta name="yd-fab" content="off"> — وما عداه يُحقن الزر تلقائياً.
    if (preg_match('/<meta\s[^>]*name=["\']yd-fab["\'][^>]*content=["\']off["\']/i', $html)) return $html;
    if (!function_exists('render_floating_return_btn')) return $html;
    // الصفحة التي تحمل زرها الخاص (#yd-home-fab) تحتفظ بشكلها؛ نصحّح روابطها فقط لتعمل على هذا الموقع.
    if (preg_match('/\bid=["\']yd-home-fab["\']/i', $html)) return site_fix_fab_links($html);
    $btn = render_floating_return_btn($lockedOrAdminOnly);
    if (preg_match('/<\/body\s*>/i', $html)) {
        return (string)preg_replace('/<\/body\s*>/i', $btn . '</body>', $html, 1);
    }
    return $html . $btn;
}
function site_lock_page(string $slug, string $path): never {
    http_response_code(403); header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
    $next = rawurlencode(url('s/' . $slug . '/' . $path));
    $fab = function_exists('render_floating_return_btn') ? render_floating_return_btn(true) : '';
    echo '<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>🔒</title>'
       . '<body style="font-family:system-ui,Tahoma,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;background:#050b14;color:#e8f1f9;text-align:center"><div><div style="font-size:64px">🔒</div>'
       . '<h2>هذه الصفحة خاصة</h2><p style="color:#8fa9c3">تظهر للمدير فقط بعد تسجيل الدخول.</p>'
       . '<a href="' . e(url('admin/') . '?next=' . $next) . '" style="display:inline-block;margin-top:8px;padding:10px 26px;border-radius:12px;background:#2dd4bf;color:#04121a;font-weight:700;text-decoration:none">تسجيل الدخول</a></div>' . $fab . '</body></html>';
    exit;
}
/** Serves /s/<slug>/<path>. Private site, or a locked page → admin session required. */
function site_serve(string $slug, string $path): never {
    $site = preg_match('/^[a-z0-9][a-z0-9-]{0,79}$/', $slug) ? row('SELECT * FROM sites WHERE slug=?', [$slug]) : null;
    $path = trim($path, '/');
    $page = null;
    if ($site) {
        if ($path === '') $path = ($site['entry'] ?? '') !== '' ? (string)$site['entry'] : (site_detect_entry($slug) ?: 'index.html');
        elseif (is_dir(site_dir($slug) . '/' . $path)) $path .= '/index.html';
        $page = row('SELECT * FROM site_pages WHERE site_id=? AND file=?', [$site['id'], $path]);
    }
    $clean = $site ? site_clean_path($path) : null;
    $ext = strtolower(pathinfo((string)$clean, PATHINFO_EXTENSION));
    $real = $clean !== null ? realpath(site_dir($slug) . '/' . $clean) : false;
    $base = realpath(site_dir($slug));
    if (!$real || !$base || !str_starts_with($real, $base . DIRECTORY_SEPARATOR) || !is_file($real) || !isset(SITE_MIME[$ext])) { http_response_code(404); echo 'Not found'; exit; }
    $admin = is_admin_viewer();
    $private = !(int)$site['is_public'] || ($page && (int)$page['locked']);
    if ($private && !$admin) { if ($page || in_array($ext, ['html', 'htm'], true)) site_lock_page($slug, $path); http_response_code(404); echo 'Not found'; exit; }
    header('Content-Type: ' . SITE_MIME[$ext]); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: no-referrer');
    header($private ? 'Cache-Control: private, no-store' : 'Cache-Control: public, max-age=300');
    if ($private) header('X-Robots-Tag: noindex');
    if ((int)$site['is_public'] && in_array($ext, ['html', 'htm', 'svg'], true) && cfg('sites_sandbox', true)) header('Content-Security-Policy: sandbox allow-scripts allow-forms allow-popups allow-downloads allow-top-navigation-by-user-activation');   // public sites run in an opaque origin → can never touch the admin session (private sites need the cookie for their assets, so no sandbox there); top-navigation-by-user-activation lets the floating return button navigate out on click
    if (in_array($ext, ['html', 'htm'], true)) {
        $html = (string)file_get_contents($real);
        $html = site_inject_fab($html, $private);
        header('Content-Length: ' . strlen($html));
        echo $html; exit;
    }
    header('Content-Length: ' . filesize($real));
    readfile($real); exit;
}
