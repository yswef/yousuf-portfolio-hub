<?php
declare(strict_types=1);
/**
 * Site kit — what a hosted PHP site gets from the Mother Panel (v2.6.0).
 *
 * A PHP site is owner-uploaded and fully trusted: it runs through the router (/s/<slug>/…) with the SAME database,
 * the SAME upload folder and the SAME settings as the panel. Every site owns tables named site_<slug>_<name>,
 * which the panel creates automatically (from SITE_MAP.json, or on demand through site_ensure_table()).
 *
 * The file _kit/site.php inside the site simply requires this file:
 *     require_once __DIR__ . '/_kit/site.php';
 *
 * Account functions (site_member / site_require_member / site_sync_get / site_sync_set) use the unified member
 * login (core/members.php, v2.7.0): one account for the hub and every hosted site.
 * Course functions (courses, lessons, daily attendance, tests with levels) live in core/site_courses.php.
 */

require_once __DIR__ . '/site_courses.php';

function site_kit_boot(array $site): void {
    site_kit_use($site);
    $slug = site_kit_slug();
    if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
        session_name('ysid_site_' . str_replace('-', '_', $slug));
        session_set_cookie_params(['lifetime' => 0, 'path' => url('s/' . $slug) . '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
        @session_start();
    }
    site_kit_install($site);
}
/** Makes $site the current site for every kit helper (the panel calls this too, so no session is started here). */
function site_kit_use(array $site): void {
    $GLOBALS['YD_SITE'] = $site;
    if (!defined('YD_SITE_SLUG')) {                      // legacy constants for site code written against the first kit
        define('YD_SITE_SLUG', (string)$site['slug']); define('YD_SITE_ID', (int)$site['id']);
        define('YD_SITE_DIR', site_dir(YD_SITE_SLUG)); define('YD_SITE_URL', url('s/' . YD_SITE_SLUG . '/'));
    }
}
function site_kit_slug(): string { return (string)($GLOBALS['YD_SITE']['slug'] ?? (defined('YD_SITE_SLUG') ? YD_SITE_SLUG : '')); }
function site_kit_id(): int { return (int)($GLOBALS['YD_SITE']['id'] ?? (defined('YD_SITE_ID') ? YD_SITE_ID : 0)); }
function site_kit_dir(): string { return site_dir(site_kit_slug()); }
function site_kit_base_url(): string { return url('s/' . site_kit_slug() . '/'); }
/** Installs _kit/site.php and everything SITE_MAP.json declares: tables first, then settings (idempotent; safe from the panel). */
function site_kit_install(array $site): void {
    site_kit_use($site);
    site_kit_ensure_file(site_kit_slug());
    site_kit_apply_map(site_kit_slug());
}
/** The kit file inside the site is written by the panel and kept up to date (sites never ship their own). */
function site_kit_ensure_file(string $slug): void {
    static $done = [];
    if (isset($done[$slug])) return;
    $done[$slug] = true;
    $f = site_dir($slug) . '/_kit/site.php';
    $canonical = "<?php\n// _kit/site.php — حقيبة الموقع: provided by the Mother Panel (v2.7.0). Do not edit; the panel keeps it up to date.\nrequire_once dirname(__DIR__, 4) . '/core/site_kit.php';\n";
    if (is_file($f) && (string)file_get_contents($f) === $canonical) return;
    if (!is_dir(dirname($f))) @mkdir(dirname($f), 0755, true);
    @file_put_contents($f, $canonical);
}

/* ------------------------------------------------------------------ database (shared, prepared statements only) */

function site_db(): PDO { return db(); }
/** Prefix of every table owned by a site (MySQL identifiers are limited to 64 characters, so long slugs get a short hash). */
function site_table_prefix(string $slug): string {
    $s = str_replace('-', '_', $slug);
    if (strlen($s) > 28) $s = substr($s, 0, 20) . '_' . substr(sha1($slug), 0, 6);
    return 'site_' . $s . '_';
}
/** Full table name of a site-owned table (validated; never created by this call). */
function site_table(string $name): string {
    if (!preg_match('/^[a-z][a-z0-9_]{0,27}$/', $name)) throw new InvalidArgumentException('Invalid site table name: ' . $name);
    return site_table_prefix(site_kit_slug()) . $name;
}
/** Creates the table when it does not exist. $columns example: "title VARCHAR(190) NOT NULL, body TEXT NULL, sort INT DEFAULT 0". Returns the full table name. */
function site_ensure_table(string $name, string $columns): string {
    $t = site_table($name);
    if (!site_kit_has_table($t)) {
        $T = schema_types();
        db()->exec("CREATE TABLE IF NOT EXISTS $t (id {$T['id']}, $columns){$T['tail']}");
    }
    return $t;
}
function site_kit_has_table(string $t): bool { static $c = []; if (!isset($c[$t])) $c[$t] = table_exists($t); return $c[$t]; }
/** Prepared statement. "{name}" inside the SQL is replaced by the site table site_<slug>_<name>. */
function site_q(string $sql, array $p = []): PDOStatement {
    $sql = (string)preg_replace_callback('/\{([a-z][a-z0-9_]{0,27})\}/', static fn(array $m): string => site_table($m[1]), $sql);
    $s = site_db()->prepare($sql); $s->execute($p); return $s;
}
function site_rows(string $sql, array $p = []): array { return site_q($sql, $p)->fetchAll(); }
function site_row(string $sql, array $p = []): ?array { $r = site_q($sql, $p)->fetch(); return $r ?: null; }
function site_val(string $sql, array $p = []) { $r = site_q($sql, $p)->fetch(PDO::FETCH_NUM); return $r ? $r[0] : null; }
function site_ins(string $table, array $data): int {
    $c = array_keys($data);
    site_q('INSERT INTO {' . $table . '} (' . implode(',', $c) . ') VALUES (' . implode(',', array_fill(0, count($c), '?')) . ')', array_values($data));
    return (int)site_db()->lastInsertId();
}
function site_upd(string $table, array $data, string $where, array $wp = []): void {
    site_q('UPDATE {' . $table . '} SET ' . implode(',', array_map(static fn($c) => "$c=?", array_keys($data))) . " WHERE $where", array_merge(array_values($data), $wp));
}
function site_del(string $table, string $where, array $wp = []): void { site_q('DELETE FROM {' . $table . '} WHERE ' . $where, $wp); }

/* ------------------------------------------------------------------ settings (key/value, created on first use) */

function site_setting(string $k, string $d = ''): string {
    if (!site_kit_has_table(site_table('settings'))) site_ensure_table('settings', 'k VARCHAR(100) NOT NULL UNIQUE, v ' . (db_driver() === 'mysql' ? 'MEDIUMTEXT' : 'TEXT') . ' NULL');
    $v = site_val('SELECT v FROM {settings} WHERE k=?', [$k]);
    return $v === null ? $d : (string)$v;
}
function site_set_setting(string $k, string $v): void {
    site_setting($k);
    if (site_val('SELECT COUNT(*) FROM {settings} WHERE k=?', [$k])) site_upd('settings', ['v' => $v], 'k=?', [$k]);
    else site_ins('settings', ['k' => $k, 'v' => $v]);
}

/* ------------------------------------------------------------------ install map (SITE_MAP.json) */

function site_map(string $slug = ''): array {
    static $m = [];
    $slug = $slug !== '' ? $slug : site_kit_slug();
    if (!isset($m[$slug])) {
        $f = site_dir($slug) . '/SITE_MAP.json';
        $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
        $m[$slug] = is_array($j) ? $j : [];
    }
    return $m[$slug];
}
/** Creates the tables and seeds the settings declared in SITE_MAP.json (idempotent). */
function site_kit_apply_map(string $slug = ''): void {
    static $done = [];
    $slug = $slug !== '' ? $slug : site_kit_slug();
    if (isset($done[$slug])) return;
    $done[$slug] = true;
    $map = site_map($slug);
    foreach ((array)($map['tables'] ?? []) as $tb) {
        $name = (string)($tb['name'] ?? ''); $cols = trim((string)($tb['columns'] ?? ''));
        if ($cols === '' || !preg_match('/^[a-z][a-z0-9_]{0,27}$/', $name)) continue;
        try { site_ensure_table($name, $cols); } catch (Throwable $e) { error_log('[site:' . $slug . '] table ' . $name . ': ' . $e->getMessage()); }
    }
    foreach ((array)($map['settings'] ?? []) as $k => $v) {
        if (!is_string($k) || $k === '') continue;
        try { if (site_setting($k) === '') site_set_setting($k, is_scalar($v) ? (string)$v : (string)json_encode($v, JSON_UNESCAPED_UNICODE)); } catch (Throwable $e) {}
    }
}
/** Install-map verification for the control panel: file hashes, declared tables, declared settings. */
function site_verify_map(string $slug): array {
    $dir = site_dir($slug); $mapFile = $dir . '/SITE_MAP.json';
    $out = ['ok' => true, 'has_map' => is_file($mapFile), 'files' => [], 'tables' => [], 'settings' => [], 'errors' => []];
    if (!$out['has_map']) { $out['ok'] = false; $out['errors'][] = 'SITE_MAP.json غير موجود.'; return $out; }
    $map = json_decode((string)file_get_contents($mapFile), true);
    if (!is_array($map)) { $out['ok'] = false; $out['errors'][] = 'SITE_MAP.json ليس JSON صالحاً.'; return $out; }
    foreach ((array)($map['files'] ?? []) as $f) {
        $rel = (string)($f['path'] ?? ''); $want = strtolower((string)($f['sha256'] ?? ''));
        $clean = $rel !== '' ? site_clean_path($rel) : null;
        $path = $clean !== null ? $dir . '/' . $clean : null;
        $have = $path !== null && is_file($path) ? hash_file('sha256', $path) : '';
        $ok = $have !== '' && ($want === '' || hash_equals($want, $have));
        if (!$ok) $out['ok'] = false;
        $out['files'][] = ['path' => $rel, 'expected' => $want, 'actual' => $have, 'ok' => $ok];
    }
    foreach ((array)($map['tables'] ?? []) as $tb) {
        $name = (string)($tb['name'] ?? '');
        if (!preg_match('/^[a-z][a-z0-9_]{0,27}$/', $name)) { $out['ok'] = false; $out['tables'][] = ['name' => $name, 'ok' => false]; continue; }
        $full = site_table_prefix($slug) . $name;
        $exists = table_exists($full);
        $out['tables'][] = ['name' => $full, 'ok' => $exists];
        if (!$exists) $out['ok'] = false;
    }
    return $out;
}

/* ------------------------------------------------------------------ responses, CSRF, helpers */

function site_e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function site_json(array $data, int $code = 200): never {
    while (ob_get_level() > 0) @ob_end_clean();
    if (!headers_sent()) { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); }
    echo json_encode(['ok' => $code < 400] + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function site_csrf_token(): string { if (empty($_SESSION['yd_csrf'])) $_SESSION['yd_csrf'] = bin2hex(random_bytes(24)); return (string)$_SESSION['yd_csrf']; }
function site_csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . site_e(site_csrf_token()) . '">'; }
function site_csrf_ok(): bool { return !empty($_SESSION['yd_csrf']) && hash_equals((string)$_SESSION['yd_csrf'], (string)($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')); }
function site_url(string $path = ''): string { return site_kit_base_url() . ltrim($path, '/'); }
function site_asset(string $path): string { return site_kit_base_url() . ltrim($path, '/'); }
function site_sitemap_url(): string { return site_kit_base_url() . 'sitemap.html'; }

/* ------------------------------------------------------------------ account + sync (unified login, v2.7.0) */

/** The signed-in member of the unified login: ['id','email','name','status','since'] — or null (visitors, unverified or disabled accounts). */
function site_member(): ?array {
    $m = function_exists('member_current') ? member_current() : null;
    if (!$m || (int)($m['verified'] ?? 0) !== 1 || (string)$m['status'] !== 'active') return null;
    return ['id' => (int)$m['id'], 'email' => (string)$m['email'], 'name' => (string)($m['display_name'] ?? ''), 'status' => (string)$m['status'], 'since' => (int)$m['created']];
}
/** Call at the top of every members-only page: visitors go to the unified login and come back here after signing in. */
function site_require_member(): void {
    if (site_member()) return;
    if (function_exists('member_current') && member_current()) redirect(member_verify_url());      // signed in, but the activation code was never entered
    redirect(member_login_url((string)($_SERVER['REQUEST_URI'] ?? '')));
}
/** Links to the unified account pages (login / register / account) for this site's own navigation. */
function site_member_login_url(): string { return member_login_url(site_kit_base_url()); }
function site_member_register_url(): string { return member_register_url(site_kit_base_url()); }
function site_member_account_url(): string { return member_account_url(); }
/** Account data kept in sync across devices (progress, favourites, settings) for THIS site. null when signed out. */
function site_sync_get(string $key = '') {
    $m = function_exists('member_current') ? member_current() : null;
    if (!$m) return null;
    $all = member_sync_all((int)$m['id']);
    $site = $all['sites'][site_kit_slug()] ?? [];
    if (!is_array($site)) $site = [];
    return $key === '' ? $site : ($site[$key] ?? null);
}
function site_sync_set(string $key, $value): bool {
    $m = function_exists('member_current') ? member_current() : null;
    if (!$m || $key === '') return false;
    $slug = site_kit_slug();
    return member_sync_write((int)$m['id'], static function (array &$all) use ($slug, $key, $value): void {
        if (!isset($all['sites']) || !is_array($all['sites'])) $all['sites'] = [];
        if (!isset($all['sites'][$slug]) || !is_array($all['sites'][$slug])) $all['sites'][$slug] = [];
        $all['sites'][$slug][$key] = $value;
    });
}

/* ------------------------------------------------------------------ uploads */

/** Stores an uploaded file under assets/uploads/sites/<slug>/ (5 MB images, 20 MB files; images are re-encoded). Returns the stored name or null. */
function site_upload(array $file, bool $imageOnly = false): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !isset($file['tmp_name'])) return null;
    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    $img = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
    if ($imageOnly && !$img) return null;
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'zip', 'txt', 'md', 'csv', 'mp4', 'webm', 'mp3', 'docx', 'xlsx', 'pptx'], true)) return null;
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > ($img ? SITE_UPLOAD_MAX_IMAGE : SITE_UPLOAD_MAX_FILE)) return null;
    $dir = site_upload_dir(site_kit_slug());
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return null;
    if ($ext !== 'gif' && function_exists('imagecreatefromjpeg')) {            // re-encode through GD: embedded code is stripped
        $name = bin2hex(random_bytes(16)) . '.jpg';
        if (site_kit_reencode((string)$file['tmp_name'], $dir . '/' . $name, $ext)) return $name;
    }
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    $ok = is_uploaded_file((string)$file['tmp_name']) ? @move_uploaded_file((string)$file['tmp_name'], $dir . '/' . $name) : @copy((string)$file['tmp_name'], $dir . '/' . $name);
    return $ok ? $name : null;
}
function site_kit_reencode(string $src, string $dest, string $ext): bool {
    $img = match ($ext) {
        'jpg', 'jpeg' => @imagecreatefromjpeg($src),
        'png' => @imagecreatefrompng($src),
        'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false,
        default => false,
    };
    if (!$img) return false;
    $w = imagesx($img); $h = imagesy($img); $max = 1600;
    if ($w > $max) {
        $nh = (int)round($h * ($max / $w)); $r = imagecreatetruecolor($max, $nh);
        imagefill($r, 0, 0, (int)imagecolorallocate($r, 255, 255, 255));
        imagecopyresampled($r, $img, 0, 0, 0, 0, $max, $nh, $w, $h); imagedestroy($img); $img = $r;
    }
    $ok = imagejpeg($img, $dest, 82); imagedestroy($img);
    return $ok;
}
function site_upload_url(string $name): string { return site_kit_base_url() . 'uploads/' . rawurlencode(basename($name)); }

/* ------------------------------------------------------------------ pages, profile, SEO, chrome */

/** Pages of this site the current visitor may open: [['file'=>..,'title'=>..,'url'=>..,'access'=>..], ...] — new pages appear automatically. */
function site_pages(): array {
    $site = $GLOBALS['YD_SITE'] ?? []; $admin = is_admin_viewer(); $out = [];
    if (!$site) return $out;
    foreach (site_visible_pages($site, $admin) as $p) $out[] = ['file' => (string)$p['file'], 'title' => (string)$p['title'], 'url' => site_page_url($site, (string)$p['file']), 'access' => site_access($site, $p)];
    return $out;
}
/** The owner's public profile (used for SEO, JSON-LD and the footer). */
function site_profile(): array {
    $av = setting('avatar');
    return [
        'name'   => setting_l('name') ?: 'Yousef Alhmzy',
        'title'  => setting_l('title'),
        'tagline' => setting_l('tagline'),
        'url'    => site_origin(),
        'image'  => $av ? upload_url($av) : url('assets/img/Yusef.jpg'),
        'github' => gh_user() !== '' ? 'https://github.com/' . gh_user() : '',
    ];
}
/** Ready <head> block: title, description, canonical, Open Graph, sitemap link and JSON-LD (Person + WebSite) tuned to the owner's profile. */
function site_seo(array $m = []): string {
    $p = site_profile(); $site = $GLOBALS['YD_SITE'] ?? [];
    $siteTitle = (string)($site['title'] ?? site_kit_slug());
    $title = trim((string)($m['title'] ?? '')) !== '' ? (string)$m['title'] . ' — ' . $siteTitle . ' — ' . $p['name'] : $siteTitle . ' — ' . $p['name'];
    $desc = mb_substr(trim(strip_tags((string)($m['description'] ?? $site['description'] ?? $p['tagline']))), 0, 200);
    $url = site_page_url($site ?: ['slug' => site_kit_slug()], (string)($m['path'] ?? ''));
    $img = !empty($m['image']) ? (string)$m['image'] : $p['image'];
    $ld = ['@context' => 'https://schema.org', '@graph' => [
        ['@type' => 'Person', '@id' => $p['url'] . '/#person', 'name' => $p['name'], 'url' => $p['url'], 'jobTitle' => $p['title'], 'image' => $p['image'], 'sameAs' => array_values(array_filter([$p['github']]))],
        ['@type' => 'WebSite', '@id' => site_kit_base_url() . '#website', 'name' => $siteTitle, 'url' => site_kit_base_url(), 'description' => $desc, 'inLanguage' => ['ar', 'en'], 'author' => ['@id' => $p['url'] . '/#person']],
    ]];
    return '<title>' . site_e($title) . '</title>' . "\n"
         . '<meta name="description" content="' . site_e($desc) . '">' . "\n"
         . '<meta name="author" content="' . site_e($p['name']) . '">' . "\n"
         . '<link rel="canonical" href="' . site_e($url) . '">' . "\n"
         . '<link rel="sitemap" type="application/xml" title="Sitemap" href="' . site_e(site_kit_base_url() . 'sitemap.xml') . '">' . "\n"
         . '<meta property="og:title" content="' . site_e($title) . '"><meta property="og:description" content="' . site_e($desc) . '"><meta property="og:type" content="website">'
         . '<meta property="og:url" content="' . site_e($url) . '"><meta property="og:image" content="' . site_e($img) . '">' . "\n"
         . '<meta name="twitter:card" content="summary">' . "\n"
         . '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>' . "\n";
}
/** Unified footer (owner's name, rights and links). The panel also injects it into every page. */
function site_footer(): string { return site_footer_html($GLOBALS['YD_SITE'] ?? []); }
/** Logo link: always returns to this site's own home page. */
function site_logo(string $label = '', string $img = ''): string {
    return '<a class="yd-logo" data-yd-logo href="' . site_e(site_kit_base_url()) . '">' . ($img !== '' ? '<img src="' . site_e($img) . '" alt="" width="32" height="32">' : '') . '<span>' . site_e($label !== '' ? $label : (string)($GLOBALS['YD_SITE']['title'] ?? YD_SITE_SLUG)) . '</span></a>';
}
/** Floating "back to control panel" button — only for visitors signed in to the control panel (the panel injects it automatically). */
function site_fab(): string { return is_admin_viewer() && function_exists('render_floating_return_btn') ? render_floating_return_btn(true) : ''; }
