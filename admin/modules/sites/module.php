<?php
declare(strict_types=1);
/**
 * Hosted sites, pages and documentation (v2.6.0).
 * Upload a zip / html / php → the panel detects the type, pages, entry, profile (site.json) and install map,
 * applies the category's defaults (who may see it, account, PHP) and keeps the previous version for restore.
 */

function sites_copy_btn(string $text, string $label): void {
    echo '<button type="button" class="btn ghost sm" data-copy="' . e($text) . '">' . e($label) . '</button>';
}
/** $_FILES['x'] with or without multiple="multiple" → list of single-file arrays (empty slots dropped). */
function sites_report(string $title, int $n, array $skipped): string {
    return $title . ': ' . $n . ' ملف' . ($skipped ? ' · تم تجاهل ' . count($skipped) . ' ملف غير مسموح (' . implode('، ', array_slice($skipped, 0, 4)) . (count($skipped) > 4 ? '…' : '') . ')' : '');
}
function sites_category_opts(): array {
    $o = [];
    foreach (site_categories() as $slug => $c) $o[$slug] = site_category_label($c) . ' — ' . site_audience_label((string)$c['audience']);
    return $o;
}
function sites_access_opts(): array { return ['public' => '🌐 عام للجميع', 'members' => '👥 للمسجّلين', 'admin' => '🔒 للأدمن فقط']; }
/** Default visibility of a new site from its type: public and members types are published, admin types stay private. */
function sites_default_public(array $cat): int { return (string)($cat['audience'] ?? 'public') === 'admin' ? 0 : 1; }
function sites_php_allowed(): bool { return function_exists('team_is_owner') && team_is_owner(); }
/** Prompt for a site (prefilled with the site's own data). */
function sites_prompt_for(array $site): string {
    $cat = site_category((string)($site['category'] ?? '')) ?? ['slug' => 'other', 'title_ar' => 'موقع', 'audience' => 'public', 'login' => 'optional', 'php' => 0, 'prompt_extra' => ''];
    $pages = array_column(rows('SELECT title FROM site_pages WHERE site_id=? ORDER BY sort, id', [$site['id']]), 'title');
    return site_prompt($cat, ['title' => (string)$site['title'], 'slug' => (string)$site['slug'], 'description' => (string)($site['description'] ?? ''), 'pages' => $pages, 'php' => (int)($site['php'] ?? 0) === 1]);
}
function sites_url(array $s): string { return site_origin() . '/s/' . $s['slug'] . '/'; }

require_once __DIR__ . '/courses.php';        // 🎓 course management views + template download (v2.7.0)

return [
    'title' => ['ar' => 'المواقع المنشورة', 'en' => 'Hosted sites'], 'icon' => '🌐', 'group' => 'content', 'order' => 35, 'version' => 3,
    'schema' => fn(array $T) => sites_schema($T),
    'seed' => fn() => sites_seed_categories(),
    'widgets' => fn() => [['label' => 'المواقع المنشورة', 'value' => (int)val('SELECT COUNT(*) FROM sites')]],
    'download' => function (string $what): void {
        if ($what === 'prompt') {
            $cat = site_category((string)($_GET['cat'] ?? '')) ?? site_categories_defaults()[2];
            $pages = array_values(array_filter(array_map('trim', explode('،', str_replace(',', '،', (string)($_GET['pages'] ?? ''))))));
            $text = site_prompt($cat, ['title' => (string)($_GET['title'] ?? ''), 'slug' => (string)($_GET['slug'] ?? ''), 'description' => (string)($_GET['description'] ?? ''),
                'pages' => $pages, 'php' => !empty($_GET['php']) && (int)$cat['php'] === 1, 'extra' => (string)($_GET['extra'] ?? '')]);
            $fn = 'site-prompt-' . (string)($cat['slug'] ?? 'site');
            header('Content-Type: text/html; charset=utf-8'); header('Content-Disposition: attachment; filename="' . $fn . '.html"');
            echo prompt_html_file('برومت تطوير موقع — ' . (string)$cat['title_ar'], $text, ['filename' => $fn]); exit;
        }
        if ($what === 'site_prompt') {
            $s = row('SELECT * FROM sites WHERE id=?', [(int)($_GET['id'] ?? 0)]);
            if (!$s) { flash('الموقع غير موجود.', false); adm_back('sites'); }
            header('Content-Type: text/html; charset=utf-8'); header('Content-Disposition: attachment; filename="site-prompt-' . $s['slug'] . '.html"');
            echo prompt_html_file('برومت تطوير — ' . (string)$s['title'], sites_prompt_for($s), ['filename' => 'site-prompt-' . $s['slug']]); exit;
        }
        if ($what === 'map') {
            $s = row('SELECT * FROM sites WHERE id=?', [(int)($_GET['id'] ?? 0)]);
            $f = $s ? site_dir((string)$s['slug']) . '/SITE_MAP.json' : '';
            if (!$f || !is_file($f)) { flash('لا توجد خريطة تثبيت SITE_MAP.json لهذا الموقع.', false); adm_back('sites', $s ? ['edit' => $s['id']] : []); }
            header('Content-Type: application/json; charset=utf-8'); header('Content-Disposition: attachment; filename="SITE_MAP-' . $s['slug'] . '.json"');
            readfile($f); exit;
        }
        if ($what === 'course_template') sites_course_template_download();
        adm_back('sites');
    },
    'actions' => [
        'site_upload' => function (): void {
            $id = PN('id'); $site = $id ? row('SELECT * FROM sites WHERE id=?', [$id]) : null;
            $files = sites_files($_FILES['site_file'] ?? null);
            $back = fn() => adm_back('sites', $site ? ['edit' => $id] : []);
            if (!$files) { flash('لم يُرفع أي ملف (تحقق من حدّ الرفع في الاستضافة: ' . ini_get('upload_max_filesize') . ').', false); $back(); }
            if ($site) $files = [$files[0]];                                   // replacing content: one file only
            $single = count($files) === 1; $done = 0; $msgs = []; $lastId = $id;
            $cats = site_categories();
            foreach ($files as $f) {
                $name = (string)$f['name'];
                if ((int)$f['error'] !== UPLOAD_ERR_OK) { $msgs[] = $name . ': upload error ' . (int)$f['error']; continue; }
                $slug = $site['slug'] ?? unique_slug('sites', sites_ascii_slug(($single ? P('slug') : '') ?: pathinfo($name, PATHINFO_FILENAME)));
                $catSlug = $site ? (string)$site['category'] : P('category');
                if (!isset($cats[$catSlug])) $catSlug = 'docs';
                $cat = $cats[$catSlug];
                $wantPhp = $site ? (int)($site['php'] ?? 0) === 1 : (PB('php') && (int)$cat['php'] === 1);
                if ($wantPhp && !sites_php_allowed()) { $msgs[] = $name . ': رفع ملفات PHP متاح لحساب المالك فقط.'; continue; }
                if ($site && $wantPhp && (int)$cat['php'] !== 1) { $msgs[] = $name . ': فئة «' . $cat['title_ar'] . '» لا تقبل PHP — غيّر الفئة أولاً.'; continue; }
                try { [$kind, $n, $skip, $profile] = sites_store_upload($f, $slug, $wantPhp); }
                catch (Throwable $e) { if (!$site && !is_dir(site_dir($slug))) rm_tree(site_dir($slug)); $msgs[] = $name . ': ' . $e->getMessage(); continue; }
                if (!$site && $profile['category'] !== '' && isset($cats[$profile['category']])) { $catSlug = $profile['category']; $cat = $cats[$catSlug]; }   // the model's site.json wins
                $title = $single && P('title') !== '' ? mb_substr(P('title'), 0, 190) : ($profile['title'] !== '' ? $profile['title'] : sites_title_from_name($name));
                if (!$site) {
                    $lastId = ins('sites', ['slug' => $slug, 'title' => $title, 'kind' => $kind, 'description' => $single && P('description') !== '' ? mb_substr(P('description'), 0, 1000) : $profile['description'],
                        'is_public' => sites_default_public($cat), 'sort' => 0, 'created' => time(), 'updated' => time(), 'category' => $catSlug, 'php' => $wantPhp ? 1 : 0, 'colors' => $profile['colors']]);
                } else {
                    $d = ['kind' => $kind, 'updated' => time(), 'version' => (int)($site['version'] ?? 1) + 1];
                    if ($profile['colors'] !== '') $d['colors'] = $profile['colors'];
                    if ($profile['title'] !== '' && P('title') === '') $d['title'] = $profile['title'];
                    upd('sites', $d, 'id=?', [$id]);
                }
                site_sync_pages($lastId, $slug);
                sites_apply_profile_pages($lastId, $profile);
                if ($wantPhp) { try { site_kit_install(row('SELECT * FROM sites WHERE id=?', [$lastId]) ?: ['slug' => $slug, 'id' => $lastId]); } catch (Throwable $e) { error_log('[sites] kit install ' . $slug . ': ' . $e->getMessage()); } }   // _kit/site.php + SITE_MAP.json tables/settings
                if ($kind === 'page' && $single && P('page_title') !== '') upd('site_pages', ['title' => mb_substr(P('page_title'), 0, 190)], 'site_id=? AND file=?', [$lastId, 'index.' . strtolower(pathinfo($name, PATHINFO_EXTENSION))]);
                audit('site_upload', $slug . ' (' . $catSlug . ')'); $done++; $msgs[] = sites_report($title, $n, $skip);
            }
            $note = '';
            if ($done && !$site) {
                $c = site_categories()[(string)val('SELECT category FROM sites WHERE id=?', [$lastId])] ?? null;
                if ($c && (string)$c['audience'] === 'members') $note = ' · فئة للمسجّلين: تظهر للأعضاء المفعّلين بعد تسجيل الدخول.';
                elseif ($c && (string)$c['audience'] === 'admin') $note = ' · خاص بالمالك — لا يظهر للمستخدمين العاديين.';
            }
            if ($done && $site) $note = ' · النسخة السابقة محفوظة ويمكن استرجاعها.';
            flash(($done ? 'تم نشر ' . $done . ' من ' . count($files) . ' — ' : 'فشل الرفع — ') . implode(' | ', $msgs) . $note, $done > 0);
            adm_back('sites', $site || ($single && $done) ? ['edit' => $lastId] : []);
        },
        'site_save' => function (): void {
            $id = PN('id'); $site = row('SELECT * FROM sites WHERE id=?', [$id]);
            if (!$site) return;
            $files = array_column(rows('SELECT file FROM site_pages WHERE site_id=?', [$id]), 'file');
            $entry = in_array(P('entry'), $files, true) ? P('entry') : (string)$site['entry'];
            $cats = site_categories(); $catSlug = P('category');
            if (!isset($cats[$catSlug])) $catSlug = (string)$site['category'];
            $php = (int)($site['php'] ?? 0);
            if (PB('php') && !$php) { if (sites_php_allowed() && (int)$cats[$catSlug]['php'] === 1) $php = 1; else flash('PHP غير مسموح لهذه الفئة أو لحسابك.', false); }
            if (!PB('php')) $php = 0;
            $d = ['title' => mb_substr(P('title'), 0, 190) ?: 'site', 'description' => mb_substr(P('description'), 0, 1000), 'entry' => $entry, 'sort' => PN('sort'),
                'is_public' => PB('is_public'), 'colors' => mb_substr(P('colors'), 0, 4000), 'category' => $catSlug, 'php' => $php, 'updated' => time()];
            upd('sites', $d, 'id=?', [$id]);
            $opts = sites_access_opts();
            foreach ((array)($_POST['pt'] ?? []) as $pid => $t) {
                $a = (string)($_POST['pa'][$pid] ?? 'public'); if (!isset($opts[$a])) $a = 'public';
                upd('site_pages', ['title' => mb_substr(trim((string)$t), 0, 190), 'locked' => $a === 'admin' ? 1 : 0, 'access' => $a, 'sort' => (int)($_POST['ps'][$pid] ?? 0)], 'id=? AND site_id=?', [(int)$pid, $id]);
            }
            site_sync_pages($id, (string)$site['slug']);
            audit('site_save', (string)$id . ' (' . $catSlug . ')'); flash('تم الحفظ.');
            adm_back('sites', ['edit' => $id]);
        },
        'site_rescan' => function (): void {
            $id = PN('id'); $site = row('SELECT * FROM sites WHERE id=?', [$id]);
            if (!$site) return;
            site_sync_pages($id, (string)$site['slug']);
            if ((int)($site['php'] ?? 0) === 1) { try { site_kit_install($site); } catch (Throwable $e) { error_log('[sites] kit install: ' . $e->getMessage()); } }
            $n = (int)val('SELECT COUNT(*) FROM site_pages WHERE site_id=?', [$id]);
            $map = site_verify_map((string)$site['slug']);
            $extra = $map['has_map'] ? ($map['ok'] ? ' · خريطة التثبيت سليمة ✓' : ' · خريطة التثبيت تحتاج مراجعة (' . implode('، ', $map['errors'] ?: ['بصمة أو جدول غير مطابق']) . ')') : '';
            audit('site_rescan', (string)$site['slug']); flash('أُعيد فحص الموقع: ' . $n . ' صفحة' . $extra);
            adm_back('sites', ['edit' => $id]);
        },
        'site_restore' => function (): void {
            $id = PN('id'); $site = row('SELECT * FROM sites WHERE id=?', [$id]);
            if (!$site) return;
            $ts = PN('ts');
            if (!site_restore_version((string)$site['slug'], $ts)) { flash('تعذّر استرجاع هذه النسخة.', false); adm_back('sites', ['edit' => $id]); }
            site_sync_pages($id, (string)$site['slug']);
            upd('sites', ['updated' => time(), 'version' => (int)($site['version'] ?? 1) + 1], 'id=?', [$id]);
            audit('site_restore', $site['slug'] . ' @' . $ts); flash('تم استرجاع نسخة ' . ts_fmt($ts) . ' (النسخة الحالية حُفظت أيضاً).');
            adm_back('sites', ['edit' => $id]);
        },
        'site_delete' => function (): void {
            $s = row('SELECT * FROM sites WHERE id=?', [PN('id')]);
            if (!$s) return;
            rm_tree(site_dir($s['slug'])); rm_tree(site_versions_root() . '/' . $s['slug']); rm_tree(site_upload_dir((string)$s['slug']));
            q('DELETE FROM site_pages WHERE site_id=?', [$s['id']]); q('DELETE FROM sites WHERE id=?', [$s['id']]);
            audit('site_delete', $s['slug']); flash('تم حذف الموقع وملفاته.');
        },
        'cat_save' => function (): void {
            $id = PN('id'); $old = $id ? row('SELECT * FROM site_categories WHERE id=?', [$id]) : null;
            if ($id && !$old) { flash('الفئة غير موجودة.', false); adm_back('sites', ['tab' => 'cats']); }
            $title = mb_substr(P('title_ar'), 0, 120);
            if ($title === '') { flash('اسم الفئة مطلوب.', false); adm_back('sites', ['tab' => 'cats', 'edit' => $id]); }
            $slug = $old ? (string)$old['slug'] : sites_ascii_slug(P('slug') !== '' ? P('slug') : $title);
            $slug = substr(preg_replace('/[^a-z0-9-]/', '', strtolower($slug)), 0, 40);
            if ($slug === '') { flash('الرابط المختصر للفئة غير صالح (حروف إنجليزية وأرقام وشرطة فقط).', false); adm_back('sites', ['tab' => 'cats', 'edit' => $id]); }
            if (!$old && row('SELECT id FROM site_categories WHERE slug=?', [$slug])) { flash('يوجد فئة بهذا الرابط المختصر.', false); adm_back('sites', ['tab' => 'cats']); }
            $d = ['slug' => $slug, 'title_ar' => $title, 'title_en' => mb_substr(P('title_en'), 0, 120), 'icon' => mb_substr(P('icon'), 0, 20) ?: '📁',
                'audience' => in_array(P('audience'), ['public', 'members', 'admin'], true) ? P('audience') : 'public',
                'login' => in_array(P('login'), ['no', 'optional', 'required'], true) ? P('login') : 'no',
                'php' => PB('php'), 'tab' => P('tab') === 'main' ? 'main' : 'more', 'note' => mb_substr(P('note'), 0, 255), 'prompt_extra' => mb_substr(P('prompt_extra'), 0, 2000), 'sort' => PN('sort')];
            if ($old) upd('site_categories', $d, 'id=?', [$id]);
            else ins('site_categories', $d + ['is_system' => 0, 'created' => time()]);
            site_categories(true);
            audit('site_category_save', $slug); flash('تم حفظ الفئة.');
            adm_back('sites', ['tab' => 'cats']);
        },
        'cat_delete' => function (): void {
            $c = row('SELECT * FROM site_categories WHERE id=?', [PN('id')]);
            if (!$c) return;
            if ((int)$c['is_system'] === 1) { flash('الفئات الأساسية لا تُحذف (يمكن تعديلها).', false); adm_back('sites', ['tab' => 'cats']); }
            if ((int)val('SELECT COUNT(*) FROM sites WHERE category=?', [$c['slug']]) > 0) { flash('لا يمكن حذف فئة مستخدمة في مواقع منشورة — غيّر فئة تلك المواقع أولاً.', false); adm_back('sites', ['tab' => 'cats']); }
            q('DELETE FROM site_categories WHERE id=?', [$c['id']]); site_categories(true);
            audit('site_category_delete', (string)$c['slug']); flash('تم حذف الفئة.');
            adm_back('sites', ['tab' => 'cats']);
        },
        /* ---------- 🎓 courses (v2.7.0): data lives in the site's own tables ---------- */
        'course_save' => function (): void {
            $s = sites_course_site(PN('site')); if (!$s) { flash('الموقع غير موجود.', false); adm_back('sites', ['tab' => 'courses']); }
            try {
                site_course_save(['title' => P('title'), 'slug' => P('slug'), 'description' => P('description'), 'level' => P('level'), 'price' => PN('price'),
                    'is_paid' => PB('is_paid'), 'published' => PB('published'), 'sort' => PN('sort')], PN('id'));
                audit('course_save', $s['slug'] . ' #' . PN('id')); flash('تم حفظ الكورس.');
            } catch (Throwable $e) { flash($e->getMessage(), false); }
            sites_course_back((int)$s['id'], 'courses');
        },
        'course_delete' => function (): void {
            $s = sites_course_site(PN('site')); if (!$s) { flash('الموقع غير موجود.', false); adm_back('sites', ['tab' => 'courses']); }
            site_course_delete(PN('id'));
            audit('course_delete', $s['slug'] . ' #' . PN('id')); flash('تم حذف الكورس ودروسه واختباراته وتسجيلات أعضائه.');
            sites_course_back((int)$s['id'], 'courses');
        },
        'lesson_save' => function (): void {
            $s = sites_course_site(PN('site')); if (!$s) { flash('الموقع غير موجود.', false); adm_back('sites', ['tab' => 'courses']); }
            try {
                site_lesson_save(['course_id' => PN('course'), 'title' => P('title'), 'body' => P('body'), 'day' => PN('day'), 'sort' => PN('sort')], PN('id'));
                audit('lesson_save', $s['slug'] . ' #' . PN('id')); flash('تم حفظ الدرس.');
            } catch (Throwable $e) { flash($e->getMessage(), false); }
            sites_course_back((int)$s['id'], 'lessons', ['course' => PN('course')]);
        },
        'lesson_delete' => function (): void {
            $s = sites_course_site(PN('site')); if (!$s) { flash('الموقع غير موجود.', false); adm_back('sites', ['tab' => 'courses']); }
            site_lesson_delete(PN('id'));
            audit('lesson_delete', $s['slug'] . ' #' . PN('id')); flash('تم حذف الدرس.');
            sites_course_back((int)$s['id'], 'lessons', ['course' => PN('course')]);
        },
        'test_save' => function (): void {
            $s = sites_course_site(PN('site')); if (!$s) { flash('الموقع غير موجود.', false); adm_back('sites', ['tab' => 'courses']); }
            try {
                $tid = site_test_save(['course_id' => PN('course'), 'title' => P('title'), 'level' => PN('level'), 'pass_score' => PN('pass_score'), 'sort' => PN('sort')], PN('id'));
                audit('test_save', $s['slug'] . ' #' . $tid); flash('تم حفظ الاختبار.');
            } catch (Throwable $e) { flash($e->getMessage(), false); }
            sites_course_back((int)$s['id'], 'tests', ['course' => PN('course')]);
        },
        'test_delete' => function (): void {
            $s = sites_course_site(PN('site')); if (!$s) { flash('الموقع غير موجود.', false); adm_back('sites', ['tab' => 'courses']); }
            site_test_delete(PN('id'));
            audit('test_delete', $s['slug'] . ' #' . PN('id')); flash('تم حذف الاختبار وأسئلته ومحاولات الأعضاء.');
            sites_course_back((int)$s['id'], 'tests', ['course' => PN('course')]);
        },
        'question_save' => function (): void {
            $s = sites_course_site(PN('site')); if (!$s) { flash('الموقع غير موجود.', false); adm_back('sites', ['tab' => 'courses']); }
            try {
                site_question_save(['test_id' => PN('test'), 'q' => P('q'), 'options' => [P('opt0'), P('opt1'), P('opt2'), P('opt3')], 'answer' => PN('answer'), 'sort' => PN('sort')], PN('id'));
                audit('question_save', $s['slug'] . ' #' . PN('id')); flash('تم حفظ السؤال.');
            } catch (Throwable $e) { flash($e->getMessage(), false); }
            sites_course_back((int)$s['id'], 'tests', ['course' => PN('course'), 'test' => PN('test')]);
        },
        'question_delete' => function (): void {
            $s = sites_course_site(PN('site')); if (!$s) { flash('الموقع غير موجود.', false); adm_back('sites', ['tab' => 'courses']); }
            site_question_delete(PN('id'));
            audit('question_delete', $s['slug'] . ' #' . PN('id')); flash('تم حذف السؤال.');
            sites_course_back((int)$s['id'], 'tests', ['course' => PN('course'), 'test' => PN('test')]);
        },
        'enrollment_status' => function (): void {
            $s = sites_course_site(PN('site')); if (!$s) { flash('الموقع غير موجود.', false); adm_back('sites', ['tab' => 'courses']); }
            $ok = site_course_set_enrollment(PN('id'), P('status'));
            audit('enrollment_status', $s['slug'] . ' #' . PN('id') . ' → ' . P('status'));
            flash($ok ? 'تم تحديث حالة التسجيل.' : 'تعذّر تحديث الحالة.', $ok);
            sites_course_back((int)$s['id'], 'members');
        },
    ],
    'view' => function (array $mod): void {
        sites_ensure_schema();
        $tab = (string)($_GET['tab'] ?? 'list');
        adm_h('المواقع والصفحات والتوثيقات', 'ارفع ما شئت: يُكتشف النوع والصفحات وخريطة التثبيت تلقائياً ويبقى متزامناً مع اللوحة.');
        echo '<div class="row" style="margin-bottom:14px">';
        foreach (['list' => '🌐 المواقع', 'prompt' => '📋 مولّد البرومتات', 'cats' => '🗂 فئات المواقع', 'courses' => '🎓 الكورسات'] as $k => $l)
            echo '<a class="btn sm ' . ($tab === $k ? '' : 'ghost') . '" href="' . adm_url('sites', ['tab' => $k]) . '">' . $l . '</a>';
        echo '</div>';
        if ($tab === 'courses') { sites_courses_view(); return; }
        if ($tab === 'prompt') { sites_prompt_view(); return; }
        if ($tab === 'cats') { sites_cats_view(); return; }
        if (isset($_GET['edit'])) { sites_edit((int)$_GET['edit']); return; }
        sites_list_view();
    },
];

function sites_list_view(): void {
    $lim = 'حد الرفع: ' . ini_get('upload_max_filesize') . ' (post: ' . ini_get('post_max_size') . ')';
    $cats = site_categories(); $owner = sites_php_allowed();
    echo '<div class="panel"><h2>نشر مواقع / صفحات / توثيق</h2>'; f_open('sites', 'site_upload', [], true, 'form');
    f_in('site_file[]', 'الملفات: zip (موقع كامل) · html (صفحة منفردة) · php (للمالك)', '', 'file', 'required multiple accept=".zip,.html,.htm,.php"');
    f_sel('category', 'فئة الموقع (تحدد من يراه وهل يحتاج حساباً وهل يقبل PHP)', sites_category_opts(), 'docs');
    echo '<div class="two">'; f_in('title', 'اسم البطاقة (اختياري — يُقرأ من site.json إن تُرك فارغاً)', '', 'text', 'maxlength="190"');
    f_in('slug', 'الرابط المختصر (اختياري)', '', 'text', 'dir="ltr" maxlength="60" placeholder="my-site"'); echo '</div>';
    f_ta('description', 'وصف مختصر (اختياري)', '', 2, 'maxlength="1000"');
    if ($owner) f_chk('php', 'قبول ملفات PHP داخل الرفع (للمالك فقط — ثقة كاملة بلا عزل)', false);
    echo '<p class="muted hint">' . e($lim) . ' · كل ملف يُرفع يصبح موقعاً مستقلاً. عند استبدال موقع تُحفظ النسخة السابقة.</p><div class="row"><button class="btn" type="submit">رفع ونشر</button>'
       . '<a class="btn ghost" href="' . adm_url('sites', ['tab' => 'prompt']) . '">📋 برومت جاهز لهذه الفئة</a></div>'
       . '<p class="muted hint">الفوتر الموحّد والشعار وزر «العودة للوحة التحكم» (للمسجّل في اللوحة فقط) وخريطة الموقع تُحقن تلقائياً في كل صفحة. لإخفاء الفوتر والشعار في صفحة معيّنة أضف <code dir="ltr">&lt;meta name="yd-chrome" content="off"&gt;</code> في رأسها.</p></form></div>';

    $q = trim((string)($_GET['q'] ?? '')); $pub = (string)($_GET['pub'] ?? ''); $kind = (string)($_GET['kind'] ?? ''); $catF = (string)($_GET['cat'] ?? ''); $tabF = (string)($_GET['ftab'] ?? '');
    $sortOpts = ['custom' => ['الترتيب المخصّص', 's.sort ASC, s.id DESC'], 'newest' => ['الأحدث', 's.id DESC'], 'oldest' => ['الأقدم', 's.id ASC'], 'pages' => ['الأكثر صفحات', 'pc DESC, s.id DESC'], 'alpha' => ['أبجدياً', 's.title ASC']];
    $sort = array_key_exists((string)($_GET['sort'] ?? ''), $sortOpts) ? (string)$_GET['sort'] : 'custom';
    $where = '1=1'; $p = [];
    if ($q !== '') { $where .= ' AND (s.title LIKE ? OR s.slug LIKE ? OR s.description LIKE ?)'; $p = array_merge($p, ['%' . $q . '%', '%' . $q . '%', '%' . $q . '%']); }
    if ($pub === '1' || $pub === '0') { $where .= ' AND s.is_public=?'; $p[] = (int)$pub; }
    if ($kind === 'site' || $kind === 'page') { $where .= ' AND s.kind=?'; $p[] = $kind; }
    if ($catF !== '' && isset($cats[$catF])) { $where .= ' AND s.category=?'; $p[] = $catF; }
    if ($tabF === 'main' || $tabF === 'more') { $where .= ' AND COALESCE(c.tab, \'more\')=?'; $p[] = $tabF; }
    $orderBy = $sortOpts[$sort][1];

    echo '<div class="row" style="margin-bottom:10px"><a class="btn sm ' . ($tabF === '' ? '' : 'ghost') . '" href="' . adm_url('sites') . '">الكل</a>'
       . '<a class="btn sm ' . ($tabF === 'main' ? '' : 'ghost') . '" href="' . adm_url('sites', ['ftab' => 'main']) . '">الفئات الرئيسية</a>'
       . '<a class="btn sm ' . ($tabF === 'more' ? '' : 'ghost') . '" href="' . adm_url('sites', ['ftab' => 'more']) . '">باقي الفئات</a></div>';
    echo '<form method="get" class="filter-bar"><input type="hidden" name="m" value="sites">' . ($tabF !== '' ? '<input type="hidden" name="ftab" value="' . e($tabF) . '">' : '')
       . '<input type="search" name="q" value="' . e($q) . '" placeholder="🔎 بحث بالاسم أو الوصف أو الرابط…">'
       . '<select name="cat" onchange="this.form.submit()"><option value="">الفئة: الكل</option>';
    foreach ($cats as $slug => $c) echo '<option value="' . e($slug) . '"' . ($catF === $slug ? ' selected' : '') . '>' . e(site_category_label($c)) . '</option>';
    echo '</select><select name="pub" onchange="this.form.submit()"><option value="">الخصوصية: الكل</option><option value="1"' . ($pub === '1' ? ' selected' : '') . '>🌐 عام</option><option value="0"' . ($pub === '0' ? ' selected' : '') . '>🔒 خاص</option></select>'
       . '<select name="kind" onchange="this.form.submit()"><option value="">النوع: الكل</option><option value="site"' . ($kind === 'site' ? ' selected' : '') . '>📘 موقع كامل</option><option value="page"' . ($kind === 'page' ? ' selected' : '') . '>📄 صفحة منفردة</option></select>'
       . '<select name="sort" onchange="this.form.submit()">';
    foreach ($sortOpts as $sk => $sv) echo '<option value="' . $sk . '"' . ($sort === $sk ? ' selected' : '') . '>الترتيب: ' . e($sv[0]) . '</option>';
    echo '</select><button class="btn ghost sm" type="submit">تصفية</button>';
    if ($q !== '' || $pub !== '' || $kind !== '' || $catF !== '' || $sort !== 'custom') echo '<a class="btn ghost sm" href="' . e(adm_url('sites', $tabF !== '' ? ['ftab' => $tabF] : [])) . '">إعادة تعيين</a>';
    echo '</form>';

    $sites = rows("SELECT s.*, c.icon AS c_icon, c.title_ar AS c_title, c.audience AS c_aud, (SELECT COUNT(*) FROM site_pages pg WHERE pg.site_id=s.id) AS pc FROM sites s LEFT JOIN site_categories c ON c.slug=s.category WHERE $where ORDER BY $orderBy", $p);
    if (!$sites) { echo '<div class="panel"><p class="muted">لا مواقع مطابقة.</p></div>'; return; }
    echo '<div class="panel tw"><table><thead><tr><th>الموقع</th><th>الفئة</th><th>الحالة</th><th>الصفحات</th><th></th></tr></thead><tbody>';
    foreach ($sites as $s) {
        $u = sites_url($s); $aud = site_access($s, null);
        echo '<tr><td>' . (($s['kind'] ?? 'site') === 'page' ? '📄 ' : '📘 ') . '<b>' . e($s['title']) . '</b>' . ((int)($s['php'] ?? 0) ? ' <span class="chip">PHP</span>' : '') . '<br><a dir="ltr" href="' . e($u) . '" target="_blank" rel="noopener">/s/' . e($s['slug']) . '/</a></td>'
           . '<td>' . e(trim((string)($s['c_icon'] ?? '') . ' ' . (string)($s['c_title'] ?? '—'))) . '</td>'
           . '<td>' . ($aud === 'public' ? '🌐 عام' : ($aud === 'members' ? '👥 للمسجّلين' : '🔒 للأدمن')) . '</td><td>' . (int)$s['pc'] . '</td><td class="acts">';
        echo '<a class="btn ghost sm" href="' . adm_url('sites', ['edit' => $s['id']]) . '">تعديل</a>'; sites_copy_btn($u, 'نسخ الرابط');
        btn_post('sites', 'site_delete', ['id' => $s['id']], 'حذف', 'btn danger sm', 'حذف الموقع وكل ملفاته ونسخه نهائياً؟'); echo '</td></tr>';
    }
    echo '</tbody></table></div>';
}

function sites_edit(int $id): void {
    $s = row('SELECT * FROM sites WHERE id=?', [$id]);
    if (!$s) { echo '<div class="note bad">غير موجود.</div>'; return; }
    $cats = site_categories(); $cat = $cats[(string)$s['category']] ?? null; $owner = sites_php_allowed(); $slug = (string)$s['slug'];
    $u = sites_url($s);
    echo '<div class="panel"><div class="row" style="justify-content:space-between"><h2 style="margin:0">' . e($s['title']) . '</h2><div class="row"><a class="btn ghost sm" href="' . e($u) . '" target="_blank" rel="noopener">↗ فتح الموقع</a>'
       . '<a class="btn ghost sm" href="' . e(url('s/' . $slug . '/sitemap.html')) . '" target="_blank" rel="noopener">🗺 خريطة الموقع</a></div></div>';
    f_open('sites', 'site_save', ['id' => $id], false, 'form');
    f_in('title', 'اسم الموقع', $s['title'], 'text', 'required maxlength="190"');
    f_ta('description', 'وصف قصير يظهر في البطاقة', (string)($s['description'] ?? ''), 2, 'maxlength="1000"');
    f_sel('category', 'الفئة', sites_category_opts(), (string)$s['category']);
    $pg = rows('SELECT file, title FROM site_pages WHERE site_id=? ORDER BY sort, id', [$id]);
    f_sel('entry', 'صفحة الدخول (التي تفتحها البطاقة)', array_column($pg, 'file', 'file') ?: ['' => '—'], (string)($s['entry'] ?? ''));
    echo '<div class="two">'; f_in('sort', 'ترتيب البطاقة (الأصغر أولاً)', (string)(int)($s['sort'] ?? 0), 'number', 'style="max-width:120px"');
    f_chk('is_public', 'منشور (غير مفعّل = للأدمن فقط)', !empty($s['is_public'])); echo '</div>';
    if ($owner) f_chk('php', 'تشغيل ملفات PHP لهذا الموقع (للمالك فقط — ثقة كاملة بلا عزل)', (int)($s['php'] ?? 0) === 1);
    f_ta('colors', 'ألوان الموقع كما كتبها الموديل في site.json (للمرجع)', (string)($s['colors'] ?? ''), 3, 'class="mono" dir="ltr"');
    if ($cat) echo '<p class="muted hint">الفئة: ' . e(site_audience_label((string)$cat['audience'])) . ' · الدخول: ' . e(['no' => 'بلا حساب', 'optional' => 'اختياري', 'required' => 'إلزامي'][(string)$cat['login']] ?? '') . ' · PHP: ' . ((int)$cat['php'] ? 'مسموح' : 'غير مسموح') . ($cat['note'] ? ' · ' . e((string)$cat['note']) : '') . '</p>';
    echo '<h3>الصفحات</h3><p class="muted hint">«عام» للجميع · «للمسجّلين» يُنفَّذ كـ«للأدمن» حتى يُفعَّل الدخول الموحّد (v2.7.0) · «للأدمن» يخفي الصفحة عن الزوار. أي صفحة جديدة تُرفع تظهر هنا وفي خريطة الموقع تلقائياً.</p><div class="tw"><table><thead><tr><th>الملف</th><th>الاسم الظاهر</th><th>ترتيب</th><th>الصلاحية</th></tr></thead><tbody>';
    $opts = sites_access_opts();
    foreach (rows('SELECT * FROM site_pages WHERE site_id=? ORDER BY sort, id', [$id]) as $p) {
        $cur = site_access($s, $p);
        echo '<tr><td dir="ltr"><a href="' . e(url('s/' . $slug . '/' . $p['file'])) . '" target="_blank" rel="noopener">' . e($p['file']) . '</a></td><td><input name="pt[' . (int)$p['id'] . ']" value="' . e($p['title']) . '" maxlength="190"></td>'
           . '<td><input type="number" name="ps[' . (int)$p['id'] . ']" value="' . (int)$p['sort'] . '" style="width:70px"></td><td><select name="pa[' . (int)$p['id'] . ']">';
        foreach ($opts as $k => $l) echo '<option value="' . $k . '"' . ($cur === $k ? ' selected' : '') . '>' . e($l) . '</option>';
        echo '</select></td></tr>';
    }
    echo '</tbody></table></div><div class="row"><button class="btn" type="submit">حفظ</button><a class="btn ghost" href="' . adm_url('sites') . '">رجوع</a></div></form></div>';

    // prompt for this site
    echo '<div class="panel"><h2>📋 برومت التطوير لهذا الموقع</h2><p class="muted">عدّل بيانات الموقع أعلاه ثم انسخ البرومت وأرسله للموديل، أو نزّله كملف HTML تفاعلي.</p>'
       . '<textarea class="prompt-box" readonly style="min-height:260px">' . e(sites_prompt_for($s)) . '</textarea><div class="row" style="margin-top:10px">'
       . '<button type="button" class="btn ghost sm" data-copy="' . e(sites_prompt_for($s)) . '">📋 نسخ البرومت</button>'
       . '<a class="btn ghost sm" href="' . adm_url('sites', ['dl' => 'site_prompt', 'id' => $id]) . '">⬇ تنزيل كملف HTML</a></div></div>';

    // rescan + install map
    $map = site_verify_map($slug);
    echo '<div class="panel"><h2>🔄 إعادة الفحص وخريطة التثبيت</h2><p class="muted">يعيد قراءة صفحات الموقع من القرص ويحدّث الخريطة، ويتحقق من بصمات SITE_MAP.json والجداول.</p><div class="row">';
    btn_post('sites', 'site_rescan', ['id' => $id], '🔄 إعادة فحص الآن', 'btn ghost sm');
    if ($map['has_map']) echo '<a class="btn ghost sm" href="' . adm_url('sites', ['dl' => 'map', 'id' => $id]) . '">⬇ تنزيل SITE_MAP.json</a>';
    echo '</div>';
    if ($map['has_map']) {
        echo '<p class="muted" style="margin-top:10px">' . ($map['ok'] ? '✅ خريطة التثبيت سليمة.' : '⚠ خريطة التثبيت تحتاج مراجعة.') . ' · ملفات: ' . count($map['files']) . ' · جداول: ' . count($map['tables']) . '</p><div class="tw"><table><thead><tr><th>الملف / الجدول</th><th>الحالة</th></tr></thead><tbody>';
        foreach ($map['files'] as $f) echo '<tr><td dir="ltr">' . e($f['path']) . '</td><td>' . ($f['ok'] ? '✓' : '✗ بصمة غير مطابقة أو الملف مفقود') . '</td></tr>';
        foreach ($map['tables'] as $t) echo '<tr><td dir="ltr">' . e($t['name']) . '</td><td>' . ($t['ok'] ? '✓ موجود' : '✗ غير موجود') . '</td></tr>';
        echo '</tbody></table></div>';
    } else echo '<p class="muted hint">لا يوجد SITE_MAP.json (موقع ثابت أو بلا خريطة تثبيت).</p>';
    echo '</div>';

    // versions
    $versions = site_versions($slug);
    echo '<div class="panel"><h2>🕘 النسخ السابقة</h2>';
    if (!$versions) echo '<p class="muted">لا توجد نسخ سابقة بعد — تُحفظ تلقائياً عند كل استبدال.</p>';
    else {
        echo '<div class="tw"><table><thead><tr><th>التاريخ</th><th>الملفات</th><th>الحجم</th><th></th></tr></thead><tbody>';
        foreach ($versions as $v) { echo '<tr><td dir="ltr">' . e(ts_fmt($v['ts'])) . '</td><td>' . (int)$v['files'] . '</td><td dir="ltr">' . e(fmt_size($v['bytes'])) . '</td><td class="acts">'; btn_post('sites', 'site_restore', ['id' => $id, 'ts' => $v['ts']], 'استرجاع', 'btn ghost sm', 'استرجاع هذه النسخة؟ النسخة الحالية ستُحفظ أيضاً.'); echo '</td></tr>'; }
        echo '</tbody></table></div>';
    }
    echo '</div>';

    // replace + delete
    echo '<div class="panel"><h2>استبدال المحتوى</h2><p class="muted">يرفع ملفات جديدة للموقع نفسه؛ أسماء الصفحات المعدّلة تبقى لنفس أسماء الملفات، والنسخة الحالية تُحفظ للاسترجاع.</p>'; f_open('sites', 'site_upload', ['id' => $id], true, 'form');
    f_in('site_file', 'zip أو html' . ((int)($s['php'] ?? 0) ? ' أو php' : ''), '', 'file', 'required accept=".zip,.html,.htm' . ((int)($s['php'] ?? 0) ? ',.php' : '') . '"'); echo '<div class="row"><button class="btn" type="submit">استبدال</button></div></form></div>';
    echo '<div class="panel"><h2>حذف</h2><div class="row">'; btn_post('sites', 'site_delete', ['id' => $id], '🗑 حذف الموقع وكل ملفاته ونسخه', 'btn danger', 'حذف الموقع وكل ملفاته ونسخه نهائياً؟'); echo '</div></div>';
}

function sites_prompt_view(): void {
    $cats = site_categories(); $catSlug = (string)($_GET['cat'] ?? 'docs'); if (!isset($cats[$catSlug])) $catSlug = 'docs';
    $cat = $cats[$catSlug]; $owner = sites_php_allowed();
    $title = (string)($_GET['title'] ?? ''); $slug = (string)($_GET['slug'] ?? ''); $desc = (string)($_GET['description'] ?? ''); $pages = (string)($_GET['pages'] ?? ''); $extra = (string)($_GET['extra'] ?? '');
    $php = isset($_GET['php']) ? ((int)$cat['php'] === 1) : ((int)$cat['php'] === 1);
    echo '<div class="panel"><h2>📋 مولّد برومتات المواقع</h2><p class="muted">اختر الفئة وبيانات الموقع، ثم انسخ البرومت أو نزّله كملف HTML تفاعلي وأرسله للموديل. الملف الناتج يُرفع من تبويب «المواقع».</p>'
       . '<form method="get" class="form"><input type="hidden" name="m" value="sites"><input type="hidden" name="tab" value="prompt">';
    f_sel('cat', 'فئة الموقع', sites_category_opts(), $catSlug);
    echo '<div class="two">'; f_in('title', 'اسم الموقع', $title, 'text', 'maxlength="190"'); f_in('slug', 'الرابط المختصر (يُنشأ تلقائياً إن تُرك فارغاً)', $slug, 'text', 'dir="ltr" maxlength="60"'); echo '</div>';
    f_ta('description', 'وصف مختصر', $desc, 2, 'maxlength="1000"');
    f_in('pages', 'الصفحات المطلوبة (افصل بينها بفاصلة)', $pages, 'text', 'maxlength="500" placeholder="الرئيسية، الدروس، الأسعار، تواصل"');
    if ($owner && (int)$cat['php'] === 1) { echo '<label class="chk"><input type="checkbox" name="php" value="1" ' . ($php ? 'checked' : '') . '>موقع PHP (قاعدة البيانات الموحّدة + خريطة تثبيت)</label>'; }
    f_ta('extra', 'ملاحظات إضافية للموديل (اختياري)', $extra, 3, 'maxlength="1500"');
    echo '<div class="row"><button class="btn" type="submit">توليد البرومت</button></div></form></div>';
    $o = ['title' => $title, 'slug' => $slug, 'description' => $desc, 'pages' => array_values(array_filter(array_map('trim', explode('،', str_replace(',', '،', $pages))))), 'php' => $php, 'extra' => $extra];
    $text = site_prompt($cat, $o);
    $dl = adm_url('sites', ['dl' => 'prompt', 'cat' => $catSlug, 'title' => $title, 'slug' => $slug, 'description' => $desc, 'pages' => $pages, 'php' => $php ? 1 : 0, 'extra' => $extra]);
    if ($catSlug === 'educational') echo '<div class="note ok">🎓 لمواقع الكورسات: <a href="' . adm_url('sites', ['dl' => 'course_template']) . '">نزّل قالب موقع كورسات جاهز</a> (يرفع فوراً ويعمل بدوال الحقيبة) — أو انسخ البرومت أدناه ليطوّر النموذج موقعاً مخصصاً.</div>';
    echo '<div class="panel"><h2>البرومت — ' . e(site_category_label($cat)) . '</h2><textarea class="prompt-box" readonly style="min-height:420px">' . e($text) . '</textarea><div class="row" style="margin-top:10px">'
       . '<button type="button" class="btn" data-copy="' . e($text) . '">📋 نسخ البرومت</button><a class="btn ghost" href="' . e($dl) . '">⬇ تنزيل كملف HTML تفاعلي</a></div></div>';
}

function sites_cats_view(): void {
    $cats = site_categories();
    $editId = (int)($_GET['edit'] ?? 0); $ed = null;
    foreach ($cats as $c) if ((int)$c['id'] === $editId) { $ed = $c; break; }
    echo '<div class="panel"><h2>🗂 فئات المواقع</h2><p class="muted">الفئة تحدد من يرى الموقع افتراضياً، وهل يحتاج حساباً، وهل يقبل PHP، وتضيف بنوداً خاصة إلى البرومت. الفئات الأساسية قابلة للتعديل ولا تُحذف.</p><div class="tw"><table><thead><tr><th>الفئة</th><th>من يراها</th><th>الدخول</th><th>PHP</th><th>التبويب</th><th>المواقع</th><th></th></tr></thead><tbody>';
    foreach ($cats as $c) {
        echo '<tr><td>' . e(site_category_label($c)) . ' <span class="muted" dir="ltr">' . e((string)$c['slug']) . '</span>' . ((int)$c['is_system'] ? '' : ' <span class="chip">مضافة</span>') . '</td>'
           . '<td>' . e(site_audience_label((string)$c['audience'])) . '</td><td>' . e(['no' => 'بلا', 'optional' => 'اختياري', 'required' => 'إلزامي'][(string)$c['login']] ?? '') . '</td><td>' . ((int)$c['php'] ? '✓' : '—') . '</td>'
           . '<td>' . ((string)$c['tab'] === 'main' ? 'رئيسية' : 'باقي') . '</td><td>' . (int)val('SELECT COUNT(*) FROM sites WHERE category=?', [$c['slug']]) . '</td><td class="acts">'
           . '<a class="btn ghost sm" href="' . adm_url('sites', ['tab' => 'cats', 'edit' => $c['id']]) . '">تعديل</a>';
        if (!(int)$c['is_system']) btn_post('sites', 'cat_delete', ['id' => $c['id']], 'حذف', 'btn danger sm', 'حذف هذه الفئة؟');
        echo '</td></tr>';
    }
    echo '</tbody></table></div></div>';
    echo '<div class="panel"><h2>' . ($ed ? 'تعديل: ' . e((string)$ed['title_ar']) : 'إضافة فئة جديدة') . '</h2>'; f_open('sites', 'cat_save', ['id' => $ed ? (int)$ed['id'] : 0], false, 'form');
    echo '<div class="two">'; f_in('title_ar', 'اسم الفئة (عربي) *', (string)($ed['title_ar'] ?? ''), 'text', 'required maxlength="120"'); f_in('title_en', 'الاسم بالإنجليزية', (string)($ed['title_en'] ?? ''), 'text', 'maxlength="120" dir="ltr"'); echo '</div>';
    echo '<div class="two">'; f_in('icon', 'أيقونة (إيموجي)', (string)($ed['icon'] ?? '📁'), 'text', 'maxlength="20" style="max-width:120px"');
    if ($ed) echo '<label>الرابط المختصر (ثابت)<input value="' . e((string)$ed['slug']) . '" readonly dir="ltr"></label>'; else f_in('slug', 'الرابط المختصر (اختياري — يُولَّد من الاسم)', '', 'text', 'dir="ltr" maxlength="40"');
    echo '</div>';
    f_sel('audience', 'من يراها افتراضياً', ['public' => 'عام للجميع', 'members' => 'للمسجّلين', 'admin' => 'للأدمن فقط'], (string)($ed['audience'] ?? 'public'));
    f_sel('login', 'الدخول', ['no' => 'بلا حساب', 'optional' => 'اختياري', 'required' => 'إلزامي'], (string)($ed['login'] ?? 'no'));
    f_sel('tab', 'التبويب', ['main' => 'الفئات الرئيسية', 'more' => 'باقي الفئات'], (string)($ed['tab'] ?? 'more'));
    f_chk('php', 'تقبل PHP', !empty($ed['php']));
    f_in('note', 'ملاحظة قصيرة', (string)($ed['note'] ?? ''), 'text', 'maxlength="255"');
    f_ta('prompt_extra', 'بند خاص يُضاف إلى البرومت (سطر أو أكثر)', (string)($ed['prompt_extra'] ?? ''), 3, 'maxlength="2000"');
    f_in('sort', 'الترتيب', (string)(int)($ed['sort'] ?? 100), 'number', 'style="max-width:120px"');
    echo '<div class="row"><button class="btn" type="submit">حفظ الفئة</button>' . ($ed ? '<a class="btn ghost" href="' . adm_url('sites', ['tab' => 'cats']) . '">إلغاء</a>' : '') . '</div></form></div>';
}
