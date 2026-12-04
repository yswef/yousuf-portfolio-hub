<?php
declare(strict_types=1);
/**
 * 🎓 الكورسات (v2.7.0) — إدارة محتوى الكورسات للمواقع التي تعمل بحقيبة PHP:
 * الكورسات، الدروس، الاختبارات وأسئلتها، والمسجّلون (تفعيل الكورس المدفوع يدوياً).
 * البيانات كلها في جداول الموقع نفسه (site_<slug>_courses …) عبر core/site_courses.php، وتظهر فوراً في صفحاته.
 */

/** Loads the site and makes it the current kit context. */
function sites_course_site(int $id): ?array {
    $s = $id > 0 ? row('SELECT * FROM sites WHERE id=?', [$id]) : null;
    if ($s) { site_kit_use($s); site_courses_ensure(); }
    return $s;
}
function sites_course_back(int $siteId, string $ct = 'courses', array $extra = []): never {
    adm_back('sites', array_merge(['tab' => 'courses', 'site' => $siteId, 'ct' => $ct], $extra));
}
function sites_course_url(int $siteId, string $ct, array $extra = []): string {
    return adm_url('sites', array_merge(['tab' => 'courses', 'site' => $siteId, 'ct' => $ct], $extra));
}
/** Zips admin/modules/sites/course_template/ and sends it (the ZIP is built on demand — no archive is stored in the repo). */
function sites_course_template_download(): never {
    $dir = __DIR__ . '/course_template';
    if (!is_dir($dir) || !class_exists('ZipArchive')) { flash('تعذّر تجهيز القالب على هذا السيرفر.', false); adm_back('sites', ['tab' => 'courses']); }
    $tmp = (string)tempnam(sys_get_temp_dir(), 'course-tpl-');
    $z = new ZipArchive();
    if ($z->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { @unlink($tmp); flash('تعذّر تجهيز القالب على هذا السيرفر.', false); adm_back('sites', ['tab' => 'courses']); }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        if (!$f->isFile()) continue;
        $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($dir))), '/');
        $z->addFile($f->getPathname(), 'course-site/' . $rel);
    }
    $z->close();
    header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="course-site-template.zip"');
    header('Content-Length: ' . (string)filesize($tmp));
    readfile($tmp); @unlink($tmp); exit;
}

function sites_courses_view(): void {
    $sites = rows('SELECT * FROM sites WHERE php=1 ORDER BY sort, id');
    $id = (int)($_GET['site'] ?? 0);
    echo '<div class="panel"><h2>🎓 الكورسات</h2><p class="muted">أضف الكورسات والدروس والاختبارات هنا، أو ارفع القالب الجاهز وابدأ منه. كل شيء يُحفظ في جداول الموقع نفسه ويظهر فوراً في صفحاته.</p>';
    if (!$sites) {
        echo '<div class="note bad">لا يوجد موقع PHP منشور — الكورسات تعمل داخل مواقع PHP فقط (فئة «دروس تعليمية»).</div>'
           . '<div class="row"><a class="btn" href="' . adm_url('sites', ['dl' => 'course_template']) . '">⬇ تنزيل قالب موقع كورسات (ZIP)</a><a class="btn ghost" href="' . adm_url('sites') . '">رفع موقع</a></div></div>';
        return;
    }
    $cur = $sites[0];
    foreach ($sites as $s) if ((int)$s['id'] === $id) $cur = $s;
    $sid = (int)$cur['id'];
    echo '<div class="row">';
    foreach ($sites as $s) echo '<a class="btn sm ' . ((int)$s['id'] === $sid ? '' : 'ghost') . '" href="' . sites_course_url((int)$s['id'], 'courses') . '">' . e((string)$s['title']) . '</a>';
    echo '</div><div class="row" style="margin-top:10px"><a class="btn ghost sm" href="' . adm_url('sites', ['dl' => 'course_template']) . '">⬇ تنزيل قالب موقع كورسات (ZIP)</a>'
       . '<a class="btn ghost sm" href="' . e(url('s/' . $cur['slug'] . '/')) . '" target="_blank" rel="noopener">↗ فتح الموقع</a></div></div>';

    site_kit_use($cur); site_courses_ensure();
    $ct = (string)($_GET['ct'] ?? 'courses');
    $courses = site_courses(false);
    $cid = (int)($_GET['course'] ?? 0);
    $course = $cid > 0 ? site_course_by_id($cid) : null;
    echo '<div class="row" style="margin-bottom:12px">';
    foreach (['courses' => '📚 الكورسات', 'lessons' => '📖 الدروس', 'tests' => '📝 الاختبارات', 'members' => '👥 المسجّلون'] as $k => $l) {
        $q = [];
        if ($k !== 'courses' && $k !== 'members' && $course) $q['course'] = (int)$course['id'];
        echo '<a class="btn sm ' . ($ct === $k ? '' : 'ghost') . '" href="' . sites_course_url($sid, $k, $q) . '">' . $l . '</a>';
    }
    echo '</div>';
    if ($ct === 'lessons') { sites_course_lessons_view($sid, $course, $courses); return; }
    if ($ct === 'tests') { sites_course_tests_view($sid, $course, $courses); return; }
    if ($ct === 'members') { sites_course_members_view($sid); return; }
    sites_course_courses_view($sid, $courses);
}

/** Row of course chips (selects the course for the lessons / tests tabs). */
function sites_course_chips(int $sid, string $ct, array $courses, ?array $course): void {
    echo '<div class="row" style="margin-bottom:10px">';
    foreach ($courses as $c) echo '<a class="btn sm ' . ($course && (int)$c['id'] === (int)$course['id'] ? '' : 'ghost') . '" href="' . sites_course_url($sid, $ct, ['course' => (int)$c['id']]) . '">' . e((string)$c['title']) . '</a>';
    echo '</div>';
}

function sites_course_courses_view(int $sid, array $courses): void {
    $editId = (int)($_GET['edit'] ?? 0); $ed = null;
    foreach ($courses as $c) if ((int)$c['id'] === $editId) $ed = $c;
    echo '<div class="panel"><h2>📚 الكورسات</h2>';
    if (!$courses) echo '<p class="muted">لا توجد كورسات بعد — أضف أول كورس من النموذج أدناه.</p>';
    else {
        echo '<div class="tw"><table><thead><tr><th>#</th><th>الكورس</th><th>المستوى</th><th>السعر</th><th>الدروس</th><th>الاختبارات</th><th>المسجّلون</th><th>منشور</th><th></th></tr></thead><tbody>';
        foreach ($courses as $c) {
            $id = (int)$c['id'];
            $pending = (int)site_val("SELECT COUNT(*) FROM {enrollments} WHERE course_id=? AND status='pending'", [$id]);
            echo '<tr><td>' . $id . '</td><td><b>' . e((string)$c['title']) . '</b><br><span class="muted" dir="ltr">' . e((string)$c['slug']) . '</span></td>'
               . '<td>' . e(site_course_level_label((string)$c['level'])) . '</td><td>' . ((int)$c['is_paid'] ? '💳 ' . (int)$c['price'] : '🆓 مجاني') . '</td>'
               . '<td><a href="' . sites_course_url($sid, 'lessons', ['course' => $id]) . '">' . (int)site_val('SELECT COUNT(*) FROM {lessons} WHERE course_id=?', [$id]) . '</a></td>'
               . '<td><a href="' . sites_course_url($sid, 'tests', ['course' => $id]) . '">' . (int)site_val('SELECT COUNT(*) FROM {tests} WHERE course_id=?', [$id]) . '</a></td>'
               . '<td>' . (int)site_val("SELECT COUNT(*) FROM {enrollments} WHERE course_id=? AND status='active'", [$id]) . ($pending ? ' <span class="chip">+' . $pending . ' بانتظار</span>' : '') . '</td>'
               . '<td>' . ((int)$c['published'] ? '✓' : '—') . '</td><td class="acts"><a class="btn ghost sm" href="' . sites_course_url($sid, 'courses', ['edit' => $id]) . '">تعديل</a>';
            btn_post('sites', 'course_delete', ['site' => $sid, 'id' => $id], 'حذف', 'btn danger sm', 'حذف الكورس ودروسه واختباراته وتسجيلات أعضائه؟');
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';
    echo '<div class="panel"><h2>' . ($ed ? 'تعديل الكورس #' . (int)$ed['id'] : '➕ كورس جديد') . '</h2>';
    f_open('sites', 'course_save', ['site' => $sid, 'id' => $ed ? (int)$ed['id'] : 0], false, 'form');
    echo '<div class="two">';
    f_in('title', 'عنوان الكورس *', (string)($ed['title'] ?? ''), 'text', 'required maxlength="190"');
    f_in('slug', 'الرابط المختصر (يُولَّد من العنوان إن تُرك فارغاً)', (string)($ed['slug'] ?? ''), 'text', 'dir="ltr" maxlength="80"');
    echo '</div>';
    f_ta('description', 'وصف قصير', (string)($ed['description'] ?? ''), 3, 'maxlength="2000"');
    echo '<div class="two">';
    f_sel('level', 'المستوى', ['beginner' => 'مبتدئ', 'intermediate' => 'متوسط', 'advanced' => 'متقدّم'], (string)($ed['level'] ?? 'beginner'));
    f_in('price', 'السعر (رقم — يظهر للكورس المدفوع)', (string)(int)($ed['price'] ?? 0), 'number', 'min="0" style="max-width:160px"');
    echo '</div><div class="two">';
    f_in('sort', 'الترتيب', (string)(int)($ed['sort'] ?? 0), 'number', 'style="max-width:120px"');
    echo '<div>';
    f_chk('is_paid', 'كورس مدفوع (يُفعَّل تسجيل العضو يدوياً)', !empty($ed['is_paid']));
    f_chk('published', 'منشور للزوار', $ed ? (int)$ed['published'] === 1 : true);
    echo '</div></div>';
    echo '<div class="row"><button class="btn" type="submit">حفظ الكورس</button>' . ($ed ? '<a class="btn ghost" href="' . sites_course_url($sid, 'courses') . '">إلغاء</a>' : '') . '</div></form></div>';
}

function sites_course_lessons_view(int $sid, ?array $course, array $courses): void {
    echo '<div class="panel"><h2>📖 الدروس</h2>';
    if (!$courses) { echo '<p class="muted">أضف كورساً أولاً.</p></div>'; return; }
    sites_course_chips($sid, 'lessons', $courses, $course);
    if (!$course) { echo '<p class="muted">اختر كورساً لعرض دروسه.</p></div>'; return; }
    $cid = (int)$course['id'];
    $lessons = site_course_lessons($cid);
    $editId = (int)($_GET['edit'] ?? 0); $ed = null;
    foreach ($lessons as $l) if ((int)$l['id'] === $editId) $ed = $l;
    if (!$lessons) echo '<p class="muted">لا توجد دروس في هذا الكورس بعد.</p>';
    else {
        echo '<div class="tw"><table><thead><tr><th>#</th><th>الدرس</th><th>اليوم</th><th>الترتيب</th><th></th></tr></thead><tbody>';
        foreach ($lessons as $l) {
            $id = (int)$l['id'];
            echo '<tr><td>' . $id . '</td><td>' . e((string)$l['title']) . '</td><td>' . (int)$l['day'] . '</td><td>' . (int)$l['sort'] . '</td><td class="acts">'
               . '<a class="btn ghost sm" href="' . sites_course_url($sid, 'lessons', ['course' => $cid, 'edit' => $id]) . '">تعديل</a>';
            btn_post('sites', 'lesson_delete', ['site' => $sid, 'course' => $cid, 'id' => $id], 'حذف', 'btn danger sm', 'حذف هذا الدرس؟');
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '<p class="muted hint">رقم «اليوم» يحدد متى يُفتح الدرس: دروس اليوم 1 تُفتح فور التسجيل، ودروس اليوم 2 بعد يومين متتاليين من الحضور، وهكذا.</p></div>';
    echo '<div class="panel"><h2>' . ($ed ? 'تعديل الدرس #' . (int)$ed['id'] : '➕ درس جديد في «' . e((string)$course['title']) . '»') . '</h2>';
    f_open('sites', 'lesson_save', ['site' => $sid, 'course' => $cid, 'id' => $ed ? (int)$ed['id'] : 0], false, 'form');
    f_in('title', 'عنوان الدرس *', (string)($ed['title'] ?? ''), 'text', 'required maxlength="190"');
    f_ta('body', 'محتوى الدرس (نص عادي — كل سطر يظهر كفقرة)', (string)($ed['body'] ?? ''), 8, 'maxlength="20000"');
    echo '<div class="two">';
    f_in('day', 'رقم اليوم (1 = يُفتح فور التسجيل)', (string)(int)($ed['day'] ?? 1), 'number', 'min="1" style="max-width:160px"');
    f_in('sort', 'الترتيب داخل اليوم', (string)(int)($ed['sort'] ?? 0), 'number', 'style="max-width:160px"');
    echo '</div><div class="row"><button class="btn" type="submit">حفظ الدرس</button>' . ($ed ? '<a class="btn ghost" href="' . sites_course_url($sid, 'lessons', ['course' => $cid]) . '">إلغاء</a>' : '') . '</div></form></div>';
}

function sites_course_tests_view(int $sid, ?array $course, array $courses): void {
    echo '<div class="panel"><h2>📝 الاختبارات</h2>';
    if (!$courses) { echo '<p class="muted">أضف كورساً أولاً.</p></div>'; return; }
    sites_course_chips($sid, 'tests', $courses, $course);
    if (!$course) { echo '<p class="muted">اختر كورساً لعرض اختباراته.</p></div>'; return; }
    $cid = (int)$course['id'];
    $tests = site_course_tests($cid);
    $editId = (int)($_GET['edit'] ?? 0); $ed = null; $sel = null;
    foreach ($tests as $t) { if ((int)$t['id'] === $editId) $ed = $t; if ((int)$t['id'] === (int)($_GET['test'] ?? 0)) $sel = $t; }
    if (!$tests) echo '<p class="muted">لا توجد اختبارات في هذا الكورس بعد.</p>';
    else {
        echo '<div class="tw"><table><thead><tr><th>#</th><th>الاختبار</th><th>المستوى</th><th>درجة النجاح</th><th>الأسئلة</th><th></th></tr></thead><tbody>';
        foreach ($tests as $t) {
            $id = (int)$t['id'];
            echo '<tr><td>' . $id . '</td><td>' . e((string)$t['title']) . '</td><td>' . e(site_test_level_label((int)$t['level'])) . '</td><td>' . (int)$t['pass_score'] . '%</td>'
               . '<td><a href="' . sites_course_url($sid, 'tests', ['course' => $cid, 'test' => $id]) . '">' . (int)site_val('SELECT COUNT(*) FROM {questions} WHERE test_id=?', [$id]) . '</a></td><td class="acts">'
               . '<a class="btn ghost sm" href="' . sites_course_url($sid, 'tests', ['course' => $cid, 'test' => $id]) . '">الأسئلة</a>'
               . '<a class="btn ghost sm" href="' . sites_course_url($sid, 'tests', ['course' => $cid, 'edit' => $id]) . '">تعديل</a>';
            btn_post('sites', 'test_delete', ['site' => $sid, 'course' => $cid, 'id' => $id], 'حذف', 'btn danger sm', 'حذف الاختبار وأسئلته ومحاولات الأعضاء؟');
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '<p class="muted hint">اختبار المستوى 2 يُفتح بعد اجتياز المستوى 1، والمستوى 3 بعد اجتياز 2. المحاولات غير محدودة وأفضل نتيجة تُحفظ للعضو.</p></div>';

    echo '<div class="panel"><h2>' . ($ed ? 'تعديل الاختبار #' . (int)$ed['id'] : '➕ اختبار جديد في «' . e((string)$course['title']) . '»') . '</h2>';
    f_open('sites', 'test_save', ['site' => $sid, 'course' => $cid, 'id' => $ed ? (int)$ed['id'] : 0], false, 'form');
    f_in('title', 'عنوان الاختبار *', (string)($ed['title'] ?? ''), 'text', 'required maxlength="190"');
    echo '<div class="two">';
    f_sel('level', 'المستوى', [1 => '1 — مبتدئ', 2 => '2 — متوسط', 3 => '3 — متقدّم'], (int)($ed['level'] ?? 1));
    f_in('pass_score', 'درجة النجاح %', (string)(int)($ed['pass_score'] ?? 70), 'number', 'min="1" max="100" style="max-width:160px"');
    echo '</div><div class="row"><button class="btn" type="submit">حفظ الاختبار</button>' . ($ed ? '<a class="btn ghost" href="' . sites_course_url($sid, 'tests', ['course' => $cid]) . '">إلغاء</a>' : '') . '</div></form></div>';

    if (!$sel) return;
    $tid = (int)$sel['id'];
    $qs = site_test_questions($tid);
    $qEdit = (int)($_GET['q'] ?? 0); $qe = null;
    foreach ($qs as $q) if ((int)$q['id'] === $qEdit) $qe = $q;
    echo '<div class="panel"><h2>أسئلة: ' . e((string)$sel['title']) . '</h2>';
    if (!$qs) echo '<p class="muted">لا توجد أسئلة بعد.</p>';
    else {
        echo '<div class="tw"><table><thead><tr><th>#</th><th>السؤال</th><th>الخيارات</th><th>الصحيحة</th><th></th></tr></thead><tbody>';
        foreach ($qs as $q) {
            $id = (int)$q['id'];
            echo '<tr><td>' . $id . '</td><td>' . e((string)$q['q']) . '</td><td>' . e(implode(' · ', array_map('strval', $q['options']))) . '</td><td>' . (int)$q['answer'] + 1 . '</td><td class="acts">'
               . '<a class="btn ghost sm" href="' . sites_course_url($sid, 'tests', ['course' => $cid, 'test' => $tid, 'q' => $id]) . '">تعديل</a>';
            btn_post('sites', 'question_delete', ['site' => $sid, 'course' => $cid, 'test' => $tid, 'id' => $id], 'حذف', 'btn danger sm', 'حذف هذا السؤال؟');
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';
    echo '<div class="panel"><h2>' . ($qe ? 'تعديل السؤال #' . (int)$qe['id'] : '➕ سؤال جديد') . '</h2>';
    f_open('sites', 'question_save', ['site' => $sid, 'course' => $cid, 'test' => $tid, 'id' => $qe ? (int)$qe['id'] : 0], false, 'form');
    f_ta('q', 'نص السؤال *', (string)($qe['q'] ?? ''), 2, 'required maxlength="1000"');
    echo '<div class="two">';
    for ($i = 0; $i < 4; $i++) f_in('opt' . $i, 'الخيار ' . ($i + 1) . ($i < 2 ? ' *' : ' (اختياري)'), (string)($qe['options'][$i] ?? ''), 'text', 'maxlength="300"' . ($i < 2 ? ' required' : ''));
    echo '</div><div class="two">';
    f_sel('answer', 'الإجابة الصحيحة', [0 => 'الخيار 1', 1 => 'الخيار 2', 2 => 'الخيار 3', 3 => 'الخيار 4'], (int)($qe['answer'] ?? 0));
    f_in('sort', 'الترتيب', (string)(int)($qe['sort'] ?? 0), 'number', 'style="max-width:160px"');
    echo '</div><div class="row"><button class="btn" type="submit">حفظ السؤال</button>' . ($qe ? '<a class="btn ghost" href="' . sites_course_url($sid, 'tests', ['course' => $cid, 'test' => $tid]) . '">إلغاء</a>' : '') . '</div></form></div>';
}

function sites_course_members_view(int $sid): void {
    $list = site_course_enrollments(0);
    echo '<div class="panel"><h2>👥 المسجّلون في الكورسات</h2><p class="muted">الكورس المدفوع يُسجَّل فيه العضو ويبقى «بانتظار التفعيل» حتى تؤكد الدفع وتضغط «تفعيل».</p>';
    if (!$list) { echo '<p class="muted">لا يوجد مسجّلون بعد.</p></div>'; return; }
    $labels = ['active' => '🟢 مفعّل', 'pending' => '🟡 بانتظار التفعيل', 'cancelled' => '🔴 ملغى'];
    echo '<div class="tw"><table><thead><tr><th>العضو</th><th>الكورس</th><th>الحالة</th><th>السلسلة / أطول</th><th>أيام الحضور</th><th>آخر حضور</th><th>التسجيل</th><th></th></tr></thead><tbody>';
    foreach ($list as $en) {
        $id = (int)$en['id'];
        echo '<tr><td>' . e((string)$en['display_name']) . '<br><span class="muted" dir="ltr">' . e((string)$en['email']) . '</span></td><td>' . e((string)$en['course_title']) . '</td>'
           . '<td>' . e($labels[(string)$en['status']] ?? (string)$en['status']) . '</td><td>' . (int)$en['streak'] . ' / ' . (int)$en['best_streak'] . '</td><td>' . (int)$en['days'] . '</td>'
           . '<td dir="ltr">' . e((string)$en['last_day']) . '</td><td dir="ltr">' . e(ts_fmt($en['enrolled'])) . '</td><td class="acts">';
        foreach (['active' => 'تفعيل', 'pending' => 'بانتظار', 'cancelled' => 'إلغاء'] as $st => $lab) {
            if ((string)$en['status'] !== $st) btn_post('sites', 'enrollment_status', ['site' => $sid, 'id' => $id, 'status' => $st], $lab, $st === 'active' ? 'btn ghost sm' : 'btn ghost sm');
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></div></div>';
}
