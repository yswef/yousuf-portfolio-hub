<?php
declare(strict_types=1);
/*
 * Hosted sites (المواقع المنشورة): files live in data/sites/<slug>/ (blocked by data/.htaccess) and are served ONLY through /s/<slug>/...
 *
 * v2.6.0 — "رفع المواقع والصفحات والتوثيقات":
 * - site types (site_categories): who may see the site, whether an account is needed, whether PHP is accepted;
 * - per-page access level: public / members / admin (members are enforced as admin-only until the unified login of v2.7.0);
 * - PHP sites (owner only, full trust) run through the router with the shared database via core/site_kit.php;
 * - unified footer + logo link + floating "back to control panel" button (control-panel sessions only);
 * - generated sitemap (sitemap.html / sitemap.xml), unified 404, long-lived cache for assets, previous version kept with restore.
 *
 * v2.7.0 — "دخول الأعضاء الموحّد": pages marked «للمسجّلين» are now enforced with the unified member login
 * (core/members.php). Signed-out visitors are sent to the login page and return to the page afterwards;
 * admins keep full access.
 */

const SITE_EXT = ['html', 'htm', 'css', 'js', 'mjs', 'json', 'txt', 'md', 'xml', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'ico', 'woff', 'woff2', 'ttf', 'otf', 'map', 'mp4', 'webm', 'mp3', 'pdf'];
const SITE_EXT_PHP = [...SITE_EXT, 'php'];          // PHP is accepted only for the owner account (full trust, no sandbox)
const SITE_MIME = ['html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8', 'css' => 'text/css; charset=utf-8', 'js' => 'application/javascript; charset=utf-8', 'mjs' => 'application/javascript; charset=utf-8',
    'json' => 'application/json; charset=utf-8', 'txt' => 'text/plain; charset=utf-8', 'md' => 'text/plain; charset=utf-8', 'xml' => 'application/xml', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif', 'ico' => 'image/x-icon', 'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf',
    'map' => 'application/json', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg', 'pdf' => 'application/pdf',
    'php' => 'text/html; charset=utf-8', 'csv' => 'text/csv; charset=utf-8', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'zip' => 'application/zip'];
const SITE_MAX_FILES = 3000;
const SITE_MAX_BYTES = 150 * 1048576;     // total uncompressed size (zip-bomb guard)
const SITE_KEEP_VERSIONS = 3;             // previous versions kept per site (restore from the control panel)
const SITE_UPLOAD_MAX_IMAGE = 5 * 1048576;
const SITE_UPLOAD_MAX_FILE = 20 * 1048576;

function sites_dir(): string { return ROOT . '/data/sites'; }
function site_dir(string $slug): string { return sites_dir() . '/' . $slug; }
function site_upload_dir(string $slug): string { return ROOT . '/assets/uploads/sites/' . $slug; }
function rm_tree(string $d): void {
    if (!is_dir($d)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($d);
}

/* ------------------------------------------------------------------ site types (categories) */

/** The 14 accepted types. audience: public | members | admin · login: no | optional | required · tab: main | more */
function site_categories_defaults(): array {
    return [
        ['slug' => 'app-plan', 'title_ar' => 'خطط تطبيقات', 'title_en' => 'App plans', 'icon' => '🗺', 'audience' => 'admin', 'login' => 'no', 'php' => 1, 'tab' => 'main',
            'note' => 'لا تظهر للمستخدمين العاديين إطلاقاً', 'prompt_extra' => 'موقع خطة تطبيق: وثيقة خطة تطوير شاملة (الفكرة، المميزات، الشاشات، الجداول، الـ API، خارطة الطريق، المخاطر) — للمالك فقط.'],
        ['slug' => 'educational', 'title_ar' => 'دروس تعليمية', 'title_en' => 'Lessons', 'icon' => '🎓', 'audience' => 'public', 'login' => 'required', 'php' => 1, 'tab' => 'main',
            'note' => 'مجانية ومدفوعة · مزامنة مع تطبيق الجوال', 'prompt_extra' => 'موقع دروس تعليمية: الصفحة الرئيسية عامة، والدروس والتسجيل في الكورس للمسجّلين. الكورسات مجانية ومدفوعة، وتُزامن مع تطبيق الجوال.'],
        ['slug' => 'docs', 'title_ar' => 'توثيق', 'title_en' => 'Documentation', 'icon' => '📘', 'audience' => 'public', 'login' => 'optional', 'php' => 1, 'tab' => 'main',
            'note' => 'صفحات متعددة + بحث + فهرس جانبي', 'prompt_extra' => 'موقع توثيق: صفحات متعددة، بحث فوري، فهرس جانبي، وكل صفحة تشرح موضوعاً واحداً.'],
        ['slug' => 'landing', 'title_ar' => 'صفحة منفردة / هبوط', 'title_en' => 'Landing page', 'icon' => '🎯', 'audience' => 'public', 'login' => 'optional', 'php' => 1, 'tab' => 'main',
            'note' => 'صفحة واحدة أو صفحتان', 'prompt_extra' => 'صفحة منفردة / هبوط: صفحة واحدة أو صفحتان (رئيسية + شكر أو تواصل).'],
        ['slug' => 'web-tools', 'title_ar' => 'أدوات ويب', 'title_en' => 'Web tools', 'icon' => '🧰', 'audience' => 'members', 'login' => 'required', 'php' => 1, 'tab' => 'main',
            'note' => 'أدوات تفاعلية', 'prompt_extra' => 'أدوات ويب تفاعلية تعمل في المتصفح (حاسبات، محوّلات، مولّدات) مع حفظ إعدادات المستخدم في حسابه.'],
        ['slug' => 'app-downloads', 'title_ar' => 'تنزيل التطبيقات', 'title_en' => 'App downloads', 'icon' => '⬇', 'audience' => 'members', 'login' => 'required', 'php' => 1, 'tab' => 'main',
            'note' => 'روابط وإصدارات', 'prompt_extra' => 'صفحة تنزيل تطبيقات: بطاقات التطبيقات وإصداراتها وروابطها وملاحظات التثبيت.'],
        ['slug' => 'prompt-builder', 'title_ar' => 'منشئ البرومتات', 'title_en' => 'Prompt builder', 'icon' => '✨', 'audience' => 'members', 'login' => 'required', 'php' => 1, 'tab' => 'main',
            'note' => 'قيد التخطيط', 'prompt_extra' => 'منشئ برومتات: واجهة لبناء برومت منظّم خطوة بخطوة.'],
        ['slug' => 'portfolio', 'title_ar' => 'معرض أعمال', 'title_en' => 'Portfolio', 'icon' => '🖼', 'audience' => 'public', 'login' => 'optional', 'php' => 1, 'tab' => 'more',
            'note' => 'صور / فيديو', 'prompt_extra' => 'معرض أعمال: شبكة صور أو فيديو مع صفحة تفاصيل لكل عمل.'],
        ['slug' => 'blog', 'title_ar' => 'مدونة / مقالات', 'title_en' => 'Blog', 'icon' => '📝', 'audience' => 'public', 'login' => 'optional', 'php' => 1, 'tab' => 'more',
            'note' => 'قائمة مقالات', 'prompt_extra' => 'مدونة / مقالات: قائمة مقالات مع صفحات قراءة ووسوم.'],
        ['slug' => 'forms', 'title_ar' => 'نماذج واستبيانات', 'title_en' => 'Forms & surveys', 'icon' => '📋', 'audience' => 'public', 'login' => 'optional', 'php' => 1, 'tab' => 'more',
            'note' => 'البيانات في القاعدة الموحّدة', 'prompt_extra' => 'نماذج واستبيانات: نماذج تُحفظ بياناتها في القاعدة الموحّدة.'],
        ['slug' => 'faq', 'title_ar' => 'أسئلة شائعة / مساعدة', 'title_en' => 'FAQ / help', 'icon' => '❓', 'audience' => 'public', 'login' => 'no', 'php' => 0, 'tab' => 'more',
            'note' => 'صفحات ثابتة', 'prompt_extra' => 'أسئلة شائعة / مساعدة: صفحات ثابتة (HTML/CSS/JS فقط، بلا PHP).'],
        ['slug' => 'legal', 'title_ar' => 'صفحات قانونية', 'title_en' => 'Legal pages', 'icon' => '⚖', 'audience' => 'public', 'login' => 'no', 'php' => 0, 'tab' => 'more',
            'note' => 'خصوصية / شروط', 'prompt_extra' => 'صفحات قانونية: خصوصية / شروط — صفحات ثابتة (HTML/CSS/JS فقط، بلا PHP).'],
        ['slug' => 'status', 'title_ar' => 'حالة / سجل تغييرات', 'title_en' => 'Status / changelog', 'icon' => '📈', 'audience' => 'public', 'login' => 'no', 'php' => 0, 'tab' => 'more',
            'note' => '—', 'prompt_extra' => 'حالة / سجل تغييرات: صفحات ثابتة (HTML/CSS/JS فقط، بلا PHP).'],
        ['slug' => 'team-tools', 'title_ar' => 'أدوات داخلية للفريق', 'title_en' => 'Team tools', 'icon' => '🛠', 'audience' => 'admin', 'login' => 'no', 'php' => 1, 'tab' => 'more',
            'note' => '—', 'prompt_extra' => 'أدوات داخلية للفريق — للمالك فقط.'],
    ];
}
/** Single source of truth for the three site tables (used by the module migration and by the public router). */
function sites_schema(array $T): array {
    return [
        "CREATE TABLE IF NOT EXISTS sites (id {$T['id']}, slug VARCHAR(80) UNIQUE, title VARCHAR(190), is_public INT DEFAULT 0, colors TEXT NULL, created INT, description TEXT NULL, kind VARCHAR(10) DEFAULT 'site', entry VARCHAR(255) NULL, sort INT DEFAULT 0, category VARCHAR(40) DEFAULT 'other', php INT DEFAULT 0, version INT DEFAULT 1, updated INT)" . $T['tail'],
        "ALTER TABLE sites ADD COLUMN description TEXT NULL",
        "ALTER TABLE sites ADD COLUMN kind VARCHAR(10) DEFAULT 'site'",
        "ALTER TABLE sites ADD COLUMN entry VARCHAR(255) NULL",
        "ALTER TABLE sites ADD COLUMN sort INT DEFAULT 0",
        "ALTER TABLE sites ADD COLUMN category VARCHAR(40) DEFAULT 'other'",
        "ALTER TABLE sites ADD COLUMN php INT DEFAULT 0",
        "ALTER TABLE sites ADD COLUMN version INT DEFAULT 1",
        "ALTER TABLE sites ADD COLUMN updated INT",
        "CREATE TABLE IF NOT EXISTS site_pages (id {$T['id']}, site_id INT, file VARCHAR(255), title VARCHAR(190), locked INT DEFAULT 0, sort INT DEFAULT 0, access VARCHAR(10) DEFAULT 'public')" . $T['tail'],
        "ALTER TABLE site_pages ADD COLUMN access VARCHAR(10) DEFAULT 'public'",
        "CREATE INDEX idx_sp_site ON site_pages (site_id)",
        "CREATE TABLE IF NOT EXISTS site_categories (id {$T['id']}, slug VARCHAR(40) UNIQUE, title_ar VARCHAR(120), title_en VARCHAR(120) NULL, icon VARCHAR(20) NULL, audience VARCHAR(10) DEFAULT 'public', login VARCHAR(10) DEFAULT 'no', php INT DEFAULT 0, tab VARCHAR(10) DEFAULT 'more', note VARCHAR(255) NULL, prompt_extra TEXT NULL, is_system INT DEFAULT 0, sort INT DEFAULT 0, created INT)" . $T['tail'],
    ];
}
function sites_seed_categories(): void {
    $i = 10;
    foreach (site_categories_defaults() as $c) {
        if (!row('SELECT id FROM site_categories WHERE slug=?', [$c['slug']])) ins('site_categories', $c + ['is_system' => 1, 'sort' => $i, 'created' => time()]);
        $i += 10;
    }
}
/** Idempotent: creates the site tables/columns and seeds the types when they are missing (public requests must never fail on a missing table). */
function sites_ensure_schema(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (table_exists('site_categories') && (int)val('SELECT COUNT(*) FROM site_categories') > 0) return;
        foreach (sites_schema(schema_types()) as $sql) {
            try { db()->exec($sql); }
            catch (Throwable $e) { if (!preg_match('/already exists|duplicate/i', $e->getMessage())) error_log('[sites] schema: ' . $e->getMessage()); }
        }
        sites_seed_categories();
    } catch (Throwable $e) { error_log('[sites] ensure schema: ' . $e->getMessage()); }
}
/** slug => category row (cached per request). */
function site_categories(bool $reload = false): array {
    static $c = null;
    if ($c === null || $reload) {
        $c = [];
        try { foreach (rows('SELECT * FROM site_categories ORDER BY sort, id') as $r) $c[(string)$r['slug']] = $r; } catch (Throwable $e) {}
    }
    return $c;
}
function site_category(string $slug): ?array { return site_categories()[$slug] ?? null; }
function site_category_label(?array $c): string { return $c ? trim((string)($c['icon'] ?? '') . ' ' . (string)$c['title_ar']) : '—'; }
function site_audience_label(string $a): string { return ['public' => 'عام للجميع', 'members' => 'للمسجّلين', 'admin' => 'للأدمن فقط'][$a] ?? $a; }

/* ------------------------------------------------------------------ files */

function site_clean_path(string $p): ?string {          // normalise an in-site relative path; null = unsafe
    $p = str_replace('\\', '/', $p);
    if ($p === '' || $p[0] === '/' || str_contains($p, "\0") || preg_match('#(^|/)\.\.?(/|$)#', $p)) return null;
    foreach (explode('/', $p) as $seg) if ($seg !== '' && $seg[0] === '.') return null;        // no dotfiles (.htaccess, .git ...)
    return $p;
}
/** Extract a zip into $dest. Returns [files_written, skipped_names[]]. Throws on unsafe/oversized archives. $allowPhp is owner-only. */
function site_extract_zip(string $zipFile, string $dest, bool $allowPhp = false): array {
    $z = new ZipArchive();
    if ($z->open($zipFile) !== true) throw new RuntimeException('The archive is corrupted or is not a zip file.');
    if ($z->numFiles > SITE_MAX_FILES) throw new RuntimeException('Too many files in the archive (limit ' . SITE_MAX_FILES . ').');
    $names = []; $total = 0;
    for ($i = 0; $i < $z->numFiles; $i++) { $st = $z->statIndex($i); $n = (string)$st['name']; if (str_ends_with($n, '/') || str_starts_with($n, '__MACOSX/')) continue; $names[$i] = $n; $total += (int)$st['size']; }
    if ($total > SITE_MAX_BYTES) throw new RuntimeException('Extracted size exceeds ' . fmt_size(SITE_MAX_BYTES) . '.');
    $prefix = '';                                           // a zip made from a folder has one top folder → strip it
    $tops = array_unique(array_map(fn($n) => explode('/', str_replace('\\', '/', $n))[0], $names));
    if (count($tops) === 1 && count(array_filter($names, fn($n) => str_contains(str_replace('\\', '/', $n), '/'))) === count($names)) $prefix = reset($tops) . '/';
    $allowed = $allowPhp ? SITE_EXT_PHP : SITE_EXT;
    $ok = 0; $skipped = [];
    foreach ($names as $i => $n) {
        $rel = str_replace('\\', '/', $n); if ($prefix !== '' && str_starts_with($rel, $prefix)) $rel = substr($rel, strlen($prefix));
        $clean = site_clean_path($rel);
        $ext = strtolower(pathinfo((string)$clean, PATHINFO_EXTENSION));
        if ($clean === null || !in_array($ext, $allowed, true)) { $skipped[] = $rel; continue; }       // exe/sh/... never stored; php only for the owner
        $target = $dest . '/' . $clean; if (!is_dir(dirname($target))) mkdir(dirname($target), 0755, true);
        $in = $z->getStream($n); if (!$in) { $skipped[] = $rel; continue; }
        $out = fopen($target, 'wb'); stream_copy_to_stream($in, $out); fclose($out); fclose($in); $ok++;
    }
    $z->close();
    return [$ok, $skipped];
}
/** Every page file of a site (.html/.htm, plus .php when the site runs PHP) → [relative path => title guessed from <title>/<h1>/file name]. */
function site_scan_pages(string $dir, bool $withPhp = false): array {
    $out = [];
    if (!is_dir($dir)) return $out;
    $re = $withPhp ? '/\.(html?|php)$/i' : '/\.html?$/i';
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        if (!$f->isFile() || !preg_match($re, $f->getFilename())) continue;
        $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($dir))), '/');
        if (preg_match('#(^|/)_#', $rel)) continue;                     // _kit/, _partials/… are includes, never pages
        $head = (string)file_get_contents($f->getPathname(), false, null, 0, 20000);
        $t = preg_match('#<title[^>]*>(.*?)</title>#is', $head, $m) ? trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8')) : '';
        $out[$rel] = $t !== '' ? mb_substr($t, 0, 190) : preg_replace('/\.(html?|php)$/i', '', $rel);
    }
    ksort($out);
    return $out;
}
/** Entry page of a site: index.html/index.htm/index.php first (shallowest wins), otherwise the shallowest page file. '' when the site has no page. */
function site_detect_entry(string $slug, bool $withPhp = false): string {
    $pages = array_keys(site_scan_pages(site_dir($slug), $withPhp));
    if (!$pages) return '';
    usort($pages, fn($a, $b) => [!preg_match('/^index\.(html?|php)$/i', basename($a)), substr_count($a, '/'), $a] <=> [!preg_match('/^index\.(html?|php)$/i', basename($b)), substr_count($b, '/'), $b]);
    return $pages[0];
}
/** Adds new pages found on disk, drops rows whose file vanished. Keeps the chosen entry page while it still exists, otherwise detects one. */
function site_sync_pages(int $siteId, string $slug): void {
    $withPhp = (int)val('SELECT php FROM sites WHERE id=?', [$siteId]) === 1;
    $found = site_scan_pages(site_dir($slug), $withPhp); $have = [];
    foreach (rows('SELECT id, file FROM site_pages WHERE site_id=?', [$siteId]) as $r) { if (isset($found[$r['file']])) $have[$r['file']] = 1; else q('DELETE FROM site_pages WHERE id=?', [$r['id']]); }
    $n = 0;
    foreach ($found as $rel => $title) if (!isset($have[$rel])) ins('site_pages', ['site_id' => $siteId, 'file' => $rel, 'title' => $title, 'locked' => 0, 'access' => 'public', 'sort' => (preg_match('#^index\.(html?|php)$#i', $rel) ? 0 : 10 + $n++)]);
    $entry = (string)val('SELECT entry FROM sites WHERE id=?', [$siteId]);
    if ($entry === '' || !isset($found[$entry])) upd('sites', ['entry' => site_detect_entry($slug, $withPhp)], 'id=?', [$siteId]);
}

/* ------------------------------------------------------------------ previous versions */

function site_versions_root(): string { return sites_dir() . '/.versions'; }
function site_count_files(string $dir): int {
    $n = 0;
    if (is_dir($dir)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) if ($f->isFile()) $n++;
    return $n;
}
function site_dir_size(string $dir): int {
    $b = 0;
    if (is_dir($dir)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) if ($f->isFile()) $b += (int)$f->getSize();
    return $b;
}
/** Previous versions of a site, newest first: [['ts'=>int,'dir'=>string,'files'=>int,'bytes'=>int], ...] */
function site_versions(string $slug): array {
    $d = site_versions_root() . '/' . $slug; $out = [];
    if (!is_dir($d)) return $out;
    foreach (scandir($d) ?: [] as $n) {
        if (!preg_match('/^\d{10}$/', $n) || !is_dir($d . '/' . $n)) continue;
        $out[] = ['ts' => (int)$n, 'dir' => $d . '/' . $n, 'files' => site_count_files($d . '/' . $n), 'bytes' => site_dir_size($d . '/' . $n)];
    }
    usort($out, fn($a, $b) => $b['ts'] <=> $a['ts']);
    return $out;
}
function site_prune_versions(string $slug): void { foreach (array_slice(site_versions($slug), SITE_KEEP_VERSIONS) as $old) rm_tree($old['dir']); }
/** Moves the current files of a site into its version history. Returns the version timestamp, or null when there is nothing to keep. */
function site_archive_version(string $slug): ?int {
    $dir = site_dir($slug);
    if (!is_dir($dir)) return null;
    $ts = time(); $dest = site_versions_root() . '/' . $slug . '/' . $ts;
    while (file_exists($dest)) { $ts++; $dest = site_versions_root() . '/' . $slug . '/' . $ts; }       // two uploads in the same second
    if (!is_dir(dirname($dest)) && !@mkdir(dirname($dest), 0755, true)) return null;
    if (!@rename($dir, $dest)) return null;
    site_prune_versions($slug);
    return $ts;
}
/** Puts a previous version back (the current files are archived first, so nothing is ever lost). */
function site_restore_version(string $slug, int $ts): bool {
    $src = site_versions_root() . '/' . $slug . '/' . $ts;
    if (!preg_match('/^\d{10}$/', (string)$ts) || !is_dir($src)) return false;
    site_archive_version($slug);
    if (!@rename($src, site_dir($slug))) return false;
    site_prune_versions($slug);
    return true;
}

/* ------------------------------------------------------------------ uploads (shared by the sites panel and the boards module) */

function sites_ascii_slug(string $t): string {
    $s = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($t)), '-');
    return $s !== '' ? substr($s, 0, 60) : 'site-' . bin2hex(random_bytes(3));
}
function sites_files(?array $f): array {
    if (!$f || !isset($f['name'])) return [];
    if (!is_array($f['name'])) return [$f];
    $out = [];
    foreach ($f['name'] as $i => $n) $out[] = ['name' => $n, 'tmp_name' => $f['tmp_name'][$i], 'size' => $f['size'][$i], 'error' => $f['error'][$i]];
    return array_values(array_filter($out, fn($x) => (int)$x['error'] !== UPLOAD_ERR_NO_FILE));
}
function sites_title_from_name(string $name): string {
    $t = trim((string)preg_replace('/[\s_-]+/u', ' ', pathinfo($name, PATHINFO_FILENAME)));
    return mb_substr($t !== '' ? $t : 'site', 0, 190);
}
/** site.json written by the model: title, category, description, icon, colors, languages, pages. */
function sites_read_profile(string $dir): array {
    $f = $dir . '/site.json';
    $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    if (!is_array($j)) $j = [];                                   // always the full shape, so callers never guess keys
    $pages = [];
    foreach ((array)($j['pages'] ?? []) as $p) {
        if (is_string($p)) $pages[] = ['file' => $p, 'title' => ''];
        elseif (is_array($p) && isset($p['file'])) $pages[] = ['file' => (string)$p['file'], 'title' => (string)($p['title'] ?? '')];
    }
    return [
        'title' => mb_substr(trim((string)($j['title'] ?? '')), 0, 190),
        'category' => (string)($j['category'] ?? ''),
        'description' => mb_substr(trim((string)($j['description'] ?? '')), 0, 1000),
        'icon' => (string)($j['icon'] ?? ''),
        'colors' => isset($j['colors']) ? mb_substr(is_scalar($j['colors']) ? (string)$j['colors'] : (string)json_encode($j['colors'], JSON_UNESCAPED_UNICODE), 0, 4000) : '',
        'languages' => implode(',', array_map('strval', (array)($j['languages'] ?? []))),
        'pages' => $pages,
    ];
}
/** Applies the page titles/order declared in site.json (after the pages were synced from disk). */
function sites_apply_profile_pages(int $siteId, array $profile): void {
    $i = 0;
    foreach ($profile['pages'] ?? [] as $p) {
        $file = trim((string)$p['file']); if ($file === '') continue;
        $d = ['sort' => 10 + $i++]; if (trim((string)$p['title']) !== '') $d['title'] = mb_substr(trim((string)$p['title']), 0, 190);
        upd('site_pages', $d, 'site_id=? AND file=?', [$siteId, $file]);
    }
}
/**
 * Extracts a zip (or stores a single html/php page) into a staging folder, then swaps it in, so a failed upload never
 * wipes an existing site. The previous version is kept (restore from the edit page).
 * Returns [kind, files_written, skipped[], profile[]].
 */
function sites_store_upload(array $f, string $slug, bool $allowPhp = false): array {
    $ext = strtolower(pathinfo((string)($f['name'] ?? ''), PATHINFO_EXTENSION));
    $allowed = $allowPhp ? ['zip', 'html', 'htm', 'php'] : ['zip', 'html', 'htm'];
    if (!in_array($ext, $allowed, true)) throw new RuntimeException($allowPhp ? 'Unsupported file type (zip, html, htm or php only).' : 'Unsupported file type (zip, html or htm only).');
    $dir = site_dir($slug); $tmp = $dir . '.new';
    rm_tree($tmp); mkdir($tmp, 0755, true);
    try {
        $skipped = [];
        if ($ext === 'zip') [$n, $skipped] = site_extract_zip($f['tmp_name'], $tmp, $allowPhp);
        else {
            if ($f['size'] > 20 * 1048576) throw new RuntimeException('File is too large (limit 20MB), upload it as zip.');
            if (!move_uploaded_file($f['tmp_name'], $tmp . '/index.' . $ext)) throw new RuntimeException('Could not store the uploaded file.');
            $n = 1;
        }
        if (!site_scan_pages($tmp, $allowPhp)) throw new RuntimeException('No pages found in the upload (html, htm' . ($allowPhp ? ' or php' : '') . ').');
        $profile = sites_read_profile($tmp);
    } catch (Throwable $e) { rm_tree($tmp); throw $e; }
    if (is_dir($dir)) site_archive_version($slug);                    // keep the previous version (nothing is ever lost)
    if (!rename($tmp, $dir)) { rm_tree($tmp); throw new RuntimeException('Could not publish the files.'); }
    return [$ext === 'zip' ? 'site' : 'page', $n, $skipped, $profile];
}

/* ------------------------------------------------------------------ access */

/** True when the visitor holds a valid admin session (reads the admin cookie only; never creates a session for ordinary visitors). */
function is_admin_viewer(): bool {
    if (empty($_COOKIE['ysid_admin'])) return false;
    if (session_status() !== PHP_SESSION_ACTIVE) {
        if (headers_sent()) return false;      // session_name()/session_start() would only raise warnings after output began
        session_name('ysid_admin'); @session_start(['read_and_close' => true, 'cookie_httponly' => true, 'cookie_secure' => is_https(), 'cookie_samesite' => 'Lax']);
    }
    return !empty($_SESSION['admin_id']) && (time() - (int)($_SESSION['last'] ?? 0)) <= 8 * 3600;
}
/** Effective access level of a page (or of the site itself when $page is null): public | members | admin. */
function site_access(array $site, ?array $page): string {
    $cat = site_category((string)($site['category'] ?? ''));
    if ($cat && (string)$cat['audience'] === 'admin') return 'admin';                 // app-plan / team tools are NEVER visible to regular users
    if (!(int)($site['is_public'] ?? 0)) return 'admin';
    if ($page) {
        $a = (string)($page['access'] ?? '');
        if (in_array($a, ['public', 'members', 'admin'], true)) return $a;
        if ((int)($page['locked'] ?? 0)) return 'admin';
    }
    return $cat && in_array((string)$cat['audience'], ['public', 'members'], true) ? (string)$cat['audience'] : 'public';
}
/** May the current visitor open this level? public → everyone · members → signed-in members (v2.7.0) and admins · admin → admins only. */
function site_can_view(string $access, bool $admin, ?bool $member = null): bool {
    if ($access === 'public' || $admin) return true;
    if ($access !== 'members') return false;
    return $member ?? (function_exists('member_signed_in') && member_signed_in());
}
/** True when a signed-out visitor may not open the site itself (members-only or admin-only). */
function site_hidden_for_visitors(array $site): bool { return site_access($site, null) !== 'public'; }

/* ------------------------------------------------------------------ unified footer / logo / floating button */

/** The unified footer (owner's wording + link to the main site + link to the site's own sitemap). */
function site_footer_html(array $site = []): string {
    $name = setting_l('name') ?: 'Yousef Alhmzy';
    $rights = function_exists('t') ? t('rights') : 'جميع الحقوق محفوظة';
    $links = '<a href="' . e(url('')) . '" style="color:inherit;text-decoration:underline;text-underline-offset:3px">الموقع الأساسي</a>';
    if ($site) $links .= ' · <a href="' . e(url('s/' . $site['slug'] . '/sitemap.html')) . '" style="color:inherit;text-decoration:underline;text-underline-offset:3px">خريطة الموقع</a>';
    return '<div class="yd-footer-inner" style="margin-top:28px;padding:16px;text-align:center;font:600 13px/1.9 system-ui,\'Segoe UI\',Tahoma,sans-serif;color:#94a3b8;border-top:1px solid rgba(148,163,184,.28)">'
         . '© ' . gmdate('Y') . ' ' . e($name) . ' · ' . e($rights) . ' · ' . $links . '</div>';
}
/**
 * Correct the links of a return button that a hosted page already ships (#yd-home-fab):
 * the home link → this site's root, the control-panel link → this site's real admin path.
 * The page's own markup and styling are kept untouched; only hard-coded/foreign hrefs are fixed.
 */
function site_fix_fab_links(string $html, array $site = []): string {
    $home = $site ? url('s/' . $site['slug'] . '/') : url('');
    return (string)preg_replace_callback(
        '/(<div\b[^>]*\bid=["\']yd-home-fab["\'][^>]*>)(.*?)(<\/div>)/is',
        static function (array $m) use ($home): string {
            $inner = (string)preg_replace_callback('/\bhref=(["\'])(.*?)\1/i', static function (array $h) use ($home): string {
                $u = trim(html_entity_decode($h[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $p = parse_url($u);
                if ($p === false) return $h[0];
                $path = rtrim((string)($p['path'] ?? ''), '/');
                if (preg_match('#/(panel|admin)$#', $path)) return 'href=' . $h[1] . e(url('admin/')) . $h[1];
                if ($path === '') return 'href=' . $h[1] . e($home) . $h[1];
                return $h[0];
            }, $m[2]);
            return $m[1] . $inner . $m[3];
        },
        $html
    );
}
/** Removes a return button the page ships itself (visitors who are not signed in to the control panel must never see it). */
function site_strip_fab(string $html): string {
    return (string)preg_replace('/<div\b[^>]*\bid=["\']yd-home-fab["\'][^>]*>.*?<\/div>/is', '', $html);
}
/**
 * The floating "back to control panel" button is injected ONLY for visitors signed in to the control panel ($show = true).
 * A page opts out with <meta name="yd-fab" content="off">; a page that ships its own button keeps its styling (links are fixed).
 */
function site_inject_fab(string $html, bool $lockedOrAdminOnly, bool $show = true, array $site = []): string {
    // إخفاء الزر اختياري فقط: <meta name="yd-fab" content="off"> — وما عداه يُحقن الزر تلقائياً للمسجّل في لوحة التحكم.
    if (preg_match('/<meta\s[^>]*name=["\']yd-fab["\'][^>]*content=["\']off["\']/i', $html)) return $html;
    if (!$show) return site_strip_fab($html);
    if (!function_exists('render_floating_return_btn')) return $html;
    // الصفحة التي تحمل زرها الخاص (#yd-home-fab) تحتفظ بشكلها؛ نصحّح روابطها فقط لتعمل على هذا الموقع.
    if (preg_match('/\bid=["\']yd-home-fab["\']/i', $html)) return site_fix_fab_links($html, $site);
    $btn = render_floating_return_btn(true);
    if (preg_match('/<\/body\s*>/i', $html)) {
        return (string)preg_replace('/<\/body\s*>/i', $btn . '</body>', $html, 1);
    }
    return $html . $btn;
}
/** The site logo always returns to the site's own home page. */
function site_fix_logo_links(string $html, array $site): string {
    $root = e(url('s/' . $site['slug'] . '/'));
    return (string)preg_replace_callback('/<a\b[^>]*\bdata-yd-logo\b[^>]*>/i', static function (array $m) use ($root): string {
        return preg_match('/\bhref=(["\']).*?\1/i', $m[0]) ? (string)preg_replace('/\bhref=(["\']).*?\1/i', 'href="' . $root . '"', $m[0], 1) : $m[0];
    }, $html);
}
/** Replaces a marked footer (<footer data-yd-footer>) with the unified one; pages without any footer get it appended. */
function site_inject_footer(string $html, array $site): string {
    if (preg_match('/<footer\b[^>]*\bdata-yd-footer\b[^>]*>.*?<\/footer>/is', $html)) {
        $inner = site_footer_html($site);
        return (string)preg_replace_callback('/(<footer\b[^>]*\bdata-yd-footer\b[^>]*>).*?(<\/footer>)/is', static fn(array $m): string => $m[1] . $inner . $m[2], $html, 1);
    }
    if (preg_match('/<footer\b/i', $html)) return $html;                    // the site ships its own footer: left untouched
    $footer = '<footer class="yd-footer" data-yd-footer>' . site_footer_html($site) . '</footer>';
    if (preg_match('/<\/body\s*>/i', $html)) return (string)preg_replace('/<\/body\s*>/i', $footer . '</body>', $html, 1);
    return $html . $footer;
}
/** Footer + logo + floating button, applied to every HTML page served for a hosted site. */
function site_inject_chrome(string $html, array $site, bool $admin): string {
    if (!preg_match('/<meta\s[^>]*name=["\']yd-chrome["\'][^>]*content=["\']off["\']/i', $html)) {
        $html = site_fix_logo_links($html, $site);
        $html = site_inject_footer($html, $site);
    }
    return site_inject_fab($html, true, $admin, $site);
}

/* ------------------------------------------------------------------ branded pages */

function site_page_shell(string $title, string $body, int $code): never {
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
    echo '<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title) . '</title>'
       . '<body style="font-family:system-ui,Tahoma,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;background:#050b14;color:#e8f1f9;text-align:center;padding:20px"><div style="max-width:520px">'
       . $body . '</div>' . site_footer_html() . '</body></html>';
    exit;
}
function site_not_found(?array $site): never {
    $body = '<div style="font-size:56px">🧭</div><h2>الصفحة غير موجودة</h2><p style="color:#8fa9c3;line-height:1.9">الرابط الذي طلبته غير متاح في هذا الموقع.</p>'
          . '<a href="' . e($site ? url('s/' . $site['slug'] . '/') : url('')) . '" style="display:inline-block;margin-top:8px;padding:10px 26px;border-radius:12px;background:#2dd4bf;color:#04121a;font-weight:700;text-decoration:none">'
          . ($site ? 'رئيسية الموقع' : 'الموقع الأساسي') . '</a>';
    site_page_shell('404', $body, 404);
}
function site_error_page(array $site, bool $admin): never {
    $body = '<div style="font-size:56px">🛠</div><h2>خطأ مؤقت في هذا الموقع</h2><p style="color:#8fa9c3;line-height:1.9">تم تسجيل الخطأ وسيُعالج. بقية الموقع يعمل.</p>';
    if ($admin && cfg('debug')) $body .= '<pre dir="ltr" style="white-space:pre-wrap;text-align:start;background:#0b1622;border:1px solid #1e3346;border-radius:12px;padding:12px;font-size:.78rem">' . e((string)($GLOBALS['YD_SITE_ERROR'] ?? '')) . '</pre>';
    site_page_shell('خطأ', $body, 500);
}
/** Locked page: members-only pages send the visitor to the unified login (and back); admin-only pages offer the control-panel login. */
function site_lock_page(string $slug, string $path, string $access = 'admin'): never {
    $next = rawurlencode(url('s/' . $slug . '/' . $path));
    if ($access === 'members') {
        $here = url('s/' . $slug . '/' . $path);
        if (function_exists('member_current') && member_current()) {          // signed in, but the activation code was never entered
            $body = '<div style="font-size:56px">👥</div><h2>فعّل حسابك أولاً</h2><p style="color:#8fa9c3;line-height:1.9">هذه الصفحة للمسجّلين، وحسابك لم يُفعَّل بعد.</p>'
                  . '<a href="' . e(member_verify_url()) . '" style="display:inline-block;margin-top:8px;padding:10px 26px;border-radius:12px;background:#2dd4bf;color:#04121a;font-weight:700;text-decoration:none">إدخال رمز التفعيل</a>';
            site_page_shell('👥', $body, 403);
        }
        redirect(member_login_url($here));
    } else {
        $body = '<div style="font-size:56px">🔒</div><h2>هذه الصفحة خاصة</h2><p style="color:#8fa9c3;line-height:1.9">تظهر للمدير فقط بعد تسجيل الدخول.</p>'
              . '<a href="' . e(url('admin/') . '?next=' . $next) . '" style="display:inline-block;margin-top:8px;padding:10px 26px;border-radius:12px;background:#2dd4bf;color:#04121a;font-weight:700;text-decoration:none">تسجيل الدخول</a>';
    }
    site_page_shell('🔒', $body, 403);
}

/* ------------------------------------------------------------------ sitemap */

function site_visible_pages(array $site, bool $admin, ?bool $member = null): array {
    $out = [];
    foreach (rows('SELECT * FROM site_pages WHERE site_id=? ORDER BY sort, id', [$site['id']]) as $p) {
        if (site_can_view(site_access($site, $p), $admin, $member)) $out[] = $p;
    }
    return $out;
}
function site_page_url(array $site, string $file): string { return site_origin() . '/s/' . $site['slug'] . '/' . str_replace('%2F', '/', rawurlencode($file)); }
function site_sitemap_xml(array $site, bool $admin): never {
    header('Content-Type: application/xml; charset=utf-8'); header('Cache-Control: public, max-age=300');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach (site_visible_pages($site, $admin) as $p) {
        if (site_access($site, $p) !== 'public') continue;                    // protected pages never reach search engines
        echo '<url><loc>' . e(site_page_url($site, (string)$p['file'])) . '</loc><lastmod>' . e(fmt_date((int)($site['updated'] ?: $site['created']))) . '</lastmod><priority>0.6</priority></url>' . "\n";
    }
    echo '</urlset>'; exit;
}
function site_sitemap_html(array $site, bool $admin): never {
    $items = '';
    foreach (site_visible_pages($site, $admin) as $p) {
        $a = site_access($site, $p);
        $items .= '<li style="margin:0 0 10px"><a href="' . e(site_page_url($site, (string)$p['file'])) . '" style="color:#5eead4;font-weight:700;text-decoration:none">' . e((string)$p['title']) . '</a>'
                . ' <span dir="ltr" style="color:#64748b;font-size:.8rem">/' . e((string)$p['file']) . '</span>' . ($a !== 'public' ? ' <span style="color:#fbbf24;font-size:.75rem">(' . e(site_audience_label($a)) . ')</span>' : '') . '</li>';
    }
    $body = '<h1 style="font-size:1.3rem;margin:0 0 6px">خريطة الموقع — ' . e((string)$site['title']) . '</h1><p style="color:#8fa9c3;margin:0 0 18px">كل صفحة تُضاف إلى الموقع تظهر هنا تلقائياً.</p>'
          . '<ul style="list-style:none;padding:0;margin:0;text-align:start">' . ($items ?: '<li style="color:#8fa9c3">لا توجد صفحات بعد.</li>') . '</ul>'
          . '<a href="' . e(url('s/' . $site['slug'] . '/')) . '" style="display:inline-block;margin-top:18px;padding:10px 26px;border-radius:12px;background:#2dd4bf;color:#04121a;font-weight:700;text-decoration:none">رئيسية الموقع</a>';
    site_page_shell('خريطة الموقع — ' . (string)$site['title'], $body, 200);
}

/* ------------------------------------------------------------------ serving */

/** Files uploaded by a site itself (assets/uploads/sites/<slug>/) are served through the router, never executed. */
function site_serve_upload(array $site, string $name, bool $admin): never {
    $slug = (string)$site['slug'];
    if (!preg_match('/^[a-z0-9]{8,60}\.(jpg|jpeg|png|webp|gif|pdf|zip|txt|md|csv|mp4|webm|mp3|docx|xlsx|pptx)$/i', $name)) site_not_found($site);
    $dir = site_upload_dir($slug); $real = realpath($dir . '/' . $name); $base = realpath($dir);
    if (!$real || !$base || !str_starts_with($real, $base . DIRECTORY_SEPARATOR) || !is_file($real)) site_not_found($site);
    if (!site_can_view(site_access($site, null), $admin, member_signed_in())) site_not_found($site);
    $mime = SITE_MIME[strtolower(pathinfo($real, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    header('Content-Type: ' . $mime); header('X-Content-Type-Options: nosniff'); header('Cache-Control: public, max-age=604800');
    header('Content-Length: ' . filesize($real));
    readfile($real); exit;
}
/** Runs a PHP page of a hosted site (owner-uploaded, full trust) with the shared database through core/site_kit.php. */
function site_serve_php(array $site, string $clean, string $real, bool $admin): never {
    require_once ROOT . '/core/site_kit.php';
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = url('s/' . $site['slug'] . '/' . $clean);
    $_SERVER['SCRIPT_FILENAME'] = $real;
    $cwd = getcwd(); @chdir(dirname($real));
    site_kit_boot($site);
    $lvl = ob_get_level();
    ob_start();
    try { include $real; }
    catch (Throwable $e) {
        while (ob_get_level() > $lvl) @ob_end_clean();          // only what this page opened; the caller's buffers stay
        @chdir($cwd);
        $GLOBALS['YD_SITE_ERROR'] = get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
        error_log('[site:' . $site['slug'] . '] ' . $GLOBALS['YD_SITE_ERROR']);
        site_error_page($site, $admin);
    }
    $out = '';
    while (ob_get_level() > $lvl) { $chunk = ob_get_clean(); if ($chunk !== false) $out = $chunk . $out; }      // a page may leave its own buffers open
    @chdir($cwd);
    if (!headers_sent()) {
        $sent = array_map(static fn($h) => strtolower(trim(substr($h, 0, (int)strpos($h, ':')))), headers_list());
        if (!in_array('content-type', $sent, true)) header('Content-Type: text/html; charset=utf-8');
        if (!in_array('cache-control', $sent, true)) header('Cache-Control: private, no-store');
        if (stripos($out, '<html') !== false || stripos($out, '<body') !== false) $out = site_inject_chrome($out, $site, $admin);
        header('Content-Length: ' . strlen($out));
    }
    echo $out; exit;
}
/** Serves /s/<slug>/<path>. Access: admin (private / hidden type / admin page), members (signed-in members, v2.7.0) or public. */
function site_serve(string $slug, string $path): never {
    sites_ensure_schema();
    $site = preg_match('/^[a-z0-9][a-z0-9-]{0,79}$/', $slug) ? row('SELECT * FROM sites WHERE slug=?', [$slug]) : null;
    if (!$site) site_not_found(null);
    $admin = is_admin_viewer();
    $member = member_signed_in();
    $path = trim($path, '/');
    if ($path === 'sitemap.xml') site_sitemap_xml($site, $admin);
    if ($path === 'sitemap.html') site_sitemap_html($site, $admin);
    if (str_starts_with($path, 'uploads/')) site_serve_upload($site, substr($path, 8), $admin);
    $withPhp = (int)($site['php'] ?? 0) === 1;
    if ($path === '') $path = ($site['entry'] ?? '') !== '' ? (string)$site['entry'] : (site_detect_entry($slug, $withPhp) ?: 'index.html');
    elseif (is_dir(site_dir($slug) . '/' . $path)) $path .= $withPhp && is_file(site_dir($slug) . '/' . $path . '/index.php') ? '/index.php' : '/index.html';
    $page = row('SELECT * FROM site_pages WHERE site_id=? AND file=?', [$site['id'], $path]);
    if (!$page && !val('SELECT 1 FROM site_pages WHERE site_id=? LIMIT 1', [$site['id']])) {      // a site from before v2.6.0: index its pages once
        try { site_sync_pages((int)$site['id'], $slug); $page = row('SELECT * FROM site_pages WHERE site_id=? AND file=?', [$site['id'], $path]); }
        catch (Throwable $e) { error_log('[site:' . $slug . '] index: ' . $e->getMessage()); }
    }
    $clean = site_clean_path($path);
    $ext = strtolower(pathinfo((string)$clean, PATHINFO_EXTENSION));
    $real = $clean !== null ? realpath(site_dir($slug) . '/' . $clean) : false;
    $base = realpath(site_dir($slug));
    if ($clean === null || preg_match('#(^|/)_#', $clean)) site_not_found($site);               // _kit/, _partials/… are includes, never pages
    if (!$real || !$base || !str_starts_with($real, $base . DIRECTORY_SEPARATOR) || !is_file($real) || !isset(SITE_MIME[$ext]) || ($ext === 'php' && !$withPhp)) site_not_found($site);
    $access = site_access($site, $page);
    if (!site_can_view($access, $admin, $member)) { if ($page || in_array($ext, ['html', 'htm', 'php'], true)) site_lock_page($slug, $path, $access); site_not_found($site); }

    // Hosted sites never inherit the hub's script policy: they are self-contained pages with their own inline CSS/JS.
    $public = $access === 'public';
    if ($public && $ext !== 'php' && cfg('sites_sandbox', true)) header('Content-Security-Policy: sandbox allow-scripts allow-forms allow-popups allow-downloads allow-top-navigation-by-user-activation');   // public static sites run in an opaque origin → can never touch the admin session; top-navigation-by-user-activation lets the floating return button navigate out on click
    else header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https:; font-src 'self' data:; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
    if ($ext === 'php') site_serve_php($site, (string)$clean, $real, $admin);

    $isPage = in_array($ext, ['html', 'htm'], true);
    header('Content-Type: ' . SITE_MIME[$ext]); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: no-referrer');
    if (!$public || $admin) { header('Cache-Control: private, no-store'); if (!$public) header('X-Robots-Tag: noindex'); }      // the page depends on who is asking (floating button / access)
    elseif ($isPage) header('Cache-Control: public, max-age=300, stale-while-revalidate=86400');
    else header('Cache-Control: public, max-age=604800, stale-while-revalidate=2592000');                                        // assets: long-lived cache
    if ($isPage) {
        $html = site_inject_chrome((string)file_get_contents($real), $site, $admin);
        header('Content-Length: ' . strlen($html));
        echo $html; exit;
    }
    header('Content-Length: ' . filesize($real));
    readfile($real); exit;
}
