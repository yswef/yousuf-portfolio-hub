<?php
declare(strict_types=1);
/**
 * Course kit (v2.7.0) — courses, lessons, daily attendance and tests with levels for hosted PHP sites.
 *
 * Loaded by core/site_kit.php. Every table is site-owned (site_<slug>_<name>) and created on first use, so a
 * course site needs no SITE_MAP.json entry for them. Member identity comes from the unified login (site_member()).
 *
 * Daily login (owner's choice): the member records attendance once per day per course; consecutive days build a
 * streak, and the best streak decides how many "day" lessons are open (day 1 after enrolment, day 2 after two
 * consecutive days, …). Missed days reset the streak but never re-lock a lesson that was already opened.
 *
 * Tests have a level (1 = beginner … 3 = advanced), a pass score and unlimited attempts; the best attempt is kept.
 */
if (!function_exists('site_courses_ensure')) {

function site_courses_columns(): array {
    return [
        'courses' => ['slug' => "VARCHAR(80) NOT NULL DEFAULT ''", 'title' => "VARCHAR(190) NOT NULL DEFAULT ''", 'description' => 'TEXT NULL', 'level' => "VARCHAR(20) DEFAULT 'beginner'",
            'price' => 'INT DEFAULT 0', 'is_paid' => 'INT DEFAULT 0', 'published' => 'INT DEFAULT 1', 'sort' => 'INT DEFAULT 0', 'created' => 'INT DEFAULT 0'],
        'lessons' => ['course_id' => 'INT DEFAULT 0', 'title' => "VARCHAR(190) NOT NULL DEFAULT ''", 'body' => 'TEXT NULL', 'day' => 'INT DEFAULT 1', 'sort' => 'INT DEFAULT 0', 'created' => 'INT DEFAULT 0'],
        'enrollments' => ['member_id' => 'INT DEFAULT 0', 'course_id' => 'INT DEFAULT 0', 'status' => "VARCHAR(20) DEFAULT 'active'", 'enrolled' => 'INT DEFAULT 0',
            'streak' => 'INT DEFAULT 0', 'best_streak' => 'INT DEFAULT 0', 'days' => 'INT DEFAULT 0', 'last_day' => "VARCHAR(10) DEFAULT ''"],
        'attendance' => ['member_id' => 'INT DEFAULT 0', 'course_id' => 'INT DEFAULT 0', 'day' => "VARCHAR(10) DEFAULT ''", 'ts' => 'INT DEFAULT 0'],
        'tests' => ['course_id' => 'INT DEFAULT 0', 'level' => 'INT DEFAULT 1', 'title' => "VARCHAR(190) NOT NULL DEFAULT ''", 'pass_score' => 'INT DEFAULT 70', 'sort' => 'INT DEFAULT 0', 'created' => 'INT DEFAULT 0'],
        'questions' => ['test_id' => 'INT DEFAULT 0', 'q' => 'TEXT NULL', 'options' => 'TEXT NULL', 'answer' => 'INT DEFAULT 0', 'sort' => 'INT DEFAULT 0'],
        'attempts' => ['member_id' => 'INT DEFAULT 0', 'test_id' => 'INT DEFAULT 0', 'score' => 'INT DEFAULT 0', 'passed' => 'INT DEFAULT 0', 'ts' => 'INT DEFAULT 0'],
    ];
}
/** Creates the course tables (and adds missing columns to tables a site declared itself). Safe to call on every request. */
function site_courses_ensure(): void {
    static $done = [];
    $slug = site_kit_slug();
    if (isset($done[$slug])) return;
    $done[$slug] = true;
    $T = schema_types();
    foreach (site_courses_columns() as $name => $cols) {
        $full = site_table($name);
        try {
            if (!site_kit_has_table($full)) {
                $def = [];
                foreach ($cols as $c => $type) $def[] = "$c $type";
                db()->exec("CREATE TABLE IF NOT EXISTS $full (id {$T['id']}, " . implode(', ', $def) . "){$T['tail']}");
                try { db()->exec("CREATE INDEX idx_{$full}_" . (string)array_key_first($cols) . " ON $full (" . (string)array_key_first($cols) . ')'); } catch (Throwable $e) {}
                continue;
            }
            $have = [];
            if (db_driver() === 'mysql') { foreach (rows("SHOW COLUMNS FROM $full") as $r) $have[strtolower((string)$r['Field'])] = 1; }
            else { foreach (rows("PRAGMA table_info($full)") as $r) $have[strtolower((string)$r['name'])] = 1; }
            foreach ($cols as $c => $type) if (!isset($have[$c])) db()->exec("ALTER TABLE $full ADD COLUMN $c $type");
        } catch (Throwable $e) { error_log('[site:' . $slug . '] course table ' . $name . ': ' . $e->getMessage()); }
    }
}

/* ------------------------------------------------------------------ time */

/** Hours added to UTC to get the course "day" (Yemen = +3). Site setting course_tz_offset wins over the hub setting. */
function site_course_tz_offset(): int {
    $v = site_setting('course_tz_offset', '');
    if ($v === '') $v = setting('course_tz_offset', '3');
    return max(-12, min(14, (int)$v));
}
function site_course_today(?int $ts = null): string { return gmdate('Y-m-d', ($ts ?? time()) + site_course_tz_offset() * 3600); }
function site_course_day(?int $ts = null): string { return site_course_today($ts); }
function site_course_day_shift(string $day, int $days): string { return gmdate('Y-m-d', (int)strtotime($day . ' 00:00:00 UTC') + $days * 86400); }

/* ------------------------------------------------------------------ courses + lessons */

function site_courses(bool $onlyPublished = true): array {
    site_courses_ensure();
    try { return site_rows('SELECT * FROM {courses}' . ($onlyPublished ? ' WHERE published=1' : '') . ' ORDER BY sort, id'); } catch (Throwable $e) { return []; }
}
function site_course(string $slug): ?array { site_courses_ensure(); try { return site_row('SELECT * FROM {courses} WHERE slug=?', [$slug]); } catch (Throwable $e) { return null; } }
function site_course_by_id(int $id): ?array { site_courses_ensure(); try { return site_row('SELECT * FROM {courses} WHERE id=?', [$id]); } catch (Throwable $e) { return null; } }
function site_course_lessons(int $courseId): array { site_courses_ensure(); try { return site_rows('SELECT * FROM {lessons} WHERE course_id=? ORDER BY day, sort, id', [$courseId]); } catch (Throwable $e) { return []; } }
function site_course_lesson(int $lessonId): ?array { site_courses_ensure(); try { return site_row('SELECT * FROM {lessons} WHERE id=?', [$lessonId]); } catch (Throwable $e) { return null; } }
function site_course_member_id(?int $memberId = null): int {
    if ($memberId !== null) return $memberId;
    $m = site_member();
    return $m ? (int)$m['id'] : 0;
}

/* ------------------------------------------------------------------ enrolment + daily attendance */

/** The member's enrolment row for a course (null when not enrolled / not signed in). */
function site_course_enrollment(int $courseId, ?int $memberId = null): ?array {
    $mid = site_course_member_id($memberId);
    if ($mid <= 0) return null;
    site_courses_ensure();
    try { return site_row('SELECT * FROM {enrollments} WHERE course_id=? AND member_id=?', [$courseId, $mid]); } catch (Throwable $e) { return null; }
}
/** Free courses activate immediately; paid courses stay 'pending' until the owner activates them (no online payment). */
function site_course_enroll(int $courseId, ?int $memberId = null): array {
    $mid = site_course_member_id($memberId);
    if ($mid <= 0) return ['ok' => false, 'error' => 'login'];
    $c = site_course_by_id($courseId);
    if (!$c) return ['ok' => false, 'error' => 'missing'];
    $en = site_course_enrollment($courseId, $mid);
    if ($en) return ['ok' => true, 'status' => (string)$en['status'], 'already' => true];
    $status = (int)$c['is_paid'] === 1 ? 'pending' : 'active';
    try {
        site_ins('enrollments', ['member_id' => $mid, 'course_id' => $courseId, 'status' => $status, 'enrolled' => time(), 'streak' => 0, 'best_streak' => 0, 'days' => 0, 'last_day' => '']);
        return ['ok' => true, 'status' => $status, 'already' => false];
    } catch (Throwable $e) { error_log('[site:' . site_kit_slug() . '] enroll: ' . $e->getMessage()); return ['ok' => false, 'error' => 'db']; }
}
/** Records today's attendance. $day = 'Y-m-d' is only for owner corrections / tests (default: today). */
function site_course_attend(int $courseId, ?int $memberId = null, ?string $day = null): array {
    $mid = site_course_member_id($memberId);
    if ($mid <= 0) return ['ok' => false, 'error' => 'login'];
    $en = site_course_enrollment($courseId, $mid);
    if (!$en) return ['ok' => false, 'error' => 'not_enrolled'];
    if ((string)$en['status'] !== 'active') return ['ok' => false, 'error' => 'pending'];
    $day = $day !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) ? $day : site_course_today();
    $prev = (string)$en['last_day'];
    if ($prev === $day) return ['ok' => true, 'first' => false, 'streak' => (int)$en['streak'], 'best' => (int)$en['best_streak'], 'days' => (int)$en['days'], 'day' => $day];
    $streak = ($prev !== '' && site_course_day_shift($prev, 1) === $day) ? (int)$en['streak'] + 1 : 1;
    $best = max($streak, (int)$en['best_streak']);
    $days = (int)$en['days'] + 1;
    try {
        if (!site_row('SELECT id FROM {attendance} WHERE course_id=? AND member_id=? AND day=?', [$courseId, $mid, $day])) site_ins('attendance', ['member_id' => $mid, 'course_id' => $courseId, 'day' => $day, 'ts' => time()]);
        site_upd('enrollments', ['streak' => $streak, 'best_streak' => $best, 'days' => $days, 'last_day' => $day], 'id=?', [(int)$en['id']]);
    } catch (Throwable $e) { error_log('[site:' . site_kit_slug() . '] attend: ' . $e->getMessage()); return ['ok' => false, 'error' => 'db']; }
    return ['ok' => true, 'first' => true, 'streak' => $streak, 'best' => $best, 'days' => $days, 'day' => $day];
}
/** Has the member already recorded attendance today? */
function site_course_attended_today(int $courseId, ?int $memberId = null): bool {
    $en = site_course_enrollment($courseId, $memberId);
    return $en !== null && (string)$en['last_day'] === site_course_today();
}
/** Highest lesson "day" the member may open: 1 right after enrolment, then the best streak. 0 = not enrolled. */
function site_course_unlocked_day(int $courseId, ?int $memberId = null): int {
    $en = site_course_enrollment($courseId, $memberId);
    if (!$en || (string)$en['status'] !== 'active') return 0;
    return max(1, (int)$en['best_streak']);
}
function site_course_lesson_open(array $lesson, ?int $memberId = null): bool {
    return (int)($lesson['day'] ?? 1) <= site_course_unlocked_day((int)($lesson['course_id'] ?? 0), $memberId);
}
/** ['total'=>n,'open'=>n,'percent'=>0..100] */
function site_course_progress(int $courseId, ?int $memberId = null): array {
    $lessons = site_course_lessons($courseId); $open = 0;
    foreach ($lessons as $l) if (site_course_lesson_open($l, $memberId)) $open++;
    $total = count($lessons);
    return ['total' => $total, 'open' => $open, 'percent' => $total > 0 ? (int)round($open * 100 / $total) : 0];
}

/* ------------------------------------------------------------------ tests with levels */

function site_course_tests(int $courseId): array { site_courses_ensure(); try { return site_rows('SELECT * FROM {tests} WHERE course_id=? ORDER BY level, sort, id', [$courseId]); } catch (Throwable $e) { return []; } }
function site_test(int $testId): ?array { site_courses_ensure(); try { return site_row('SELECT * FROM {tests} WHERE id=?', [$testId]); } catch (Throwable $e) { return null; } }
/** Questions with 'options' decoded to a list. */
function site_test_questions(int $testId): array {
    site_courses_ensure();
    $out = [];
    try { foreach (site_rows('SELECT * FROM {questions} WHERE test_id=? ORDER BY sort, id', [$testId]) as $q) {
        $o = json_decode((string)$q['options'], true);
        $q['options'] = is_array($o) ? array_values($o) : [];
        $out[] = $q;
    } } catch (Throwable $e) {}
    return $out;
}
/** Grades a submission: $answers = [question_id => chosen index]. Returns ['ok'=>true,'score','passed','correct','total']. */
function site_test_submit(int $testId, array $answers, ?int $memberId = null): array {
    $mid = site_course_member_id($memberId);
    if ($mid <= 0) return ['ok' => false, 'error' => 'login'];
    $t = site_test($testId);
    if (!$t) return ['ok' => false, 'error' => 'missing'];
    $en = site_course_enrollment((int)$t['course_id'], $mid);
    if (!$en || (string)$en['status'] !== 'active') return ['ok' => false, 'error' => 'not_enrolled'];
    if (!site_test_unlocked($t, $mid)) return ['ok' => false, 'error' => 'locked'];        // level N needs level N-1 passed
    $qs = site_test_questions($testId); $correct = 0;
    foreach ($qs as $q) if (isset($answers[(int)$q['id']]) && (int)$answers[(int)$q['id']] === (int)$q['answer']) $correct++;
    $total = count($qs);
    $score = $total > 0 ? (int)round($correct * 100 / $total) : 0;
    $passed = $score >= (int)$t['pass_score'] ? 1 : 0;
    try { site_ins('attempts', ['member_id' => $mid, 'test_id' => $testId, 'score' => $score, 'passed' => $passed, 'ts' => time()]); }
    catch (Throwable $e) { error_log('[site:' . site_kit_slug() . '] attempt: ' . $e->getMessage()); return ['ok' => false, 'error' => 'db']; }
    return ['ok' => true, 'score' => $score, 'passed' => (bool)$passed, 'correct' => $correct, 'total' => $total];
}
function site_test_attempts(int $testId, ?int $memberId = null): array {
    $mid = site_course_member_id($memberId);
    if ($mid <= 0) return [];
    site_courses_ensure();
    try { return site_rows('SELECT * FROM {attempts} WHERE test_id=? AND member_id=? ORDER BY ts DESC, id DESC', [$testId, $mid]); } catch (Throwable $e) { return []; }
}
function site_test_best(int $testId, ?int $memberId = null): ?array {
    $mid = site_course_member_id($memberId);
    if ($mid <= 0) return null;
    site_courses_ensure();
    try { return site_row('SELECT * FROM {attempts} WHERE test_id=? AND member_id=? ORDER BY score DESC, passed DESC, ts DESC, id DESC LIMIT 1', [$testId, $mid]); } catch (Throwable $e) { return null; }
}
/** Highest test level the member has passed in this course (0 = none). */
function site_course_level(int $courseId, ?int $memberId = null): int {
    $mid = site_course_member_id($memberId);
    if ($mid <= 0) return 0;
    site_courses_ensure();
    try { return (int)site_val('SELECT MAX(t.level) FROM {tests} t JOIN {attempts} a ON a.test_id = t.id WHERE t.course_id=? AND a.member_id=? AND a.passed=1', [$courseId, $mid]); }
    catch (Throwable $e) { return 0; }
}
/** A level-N test opens once level N-1 is passed (level 1 is always open). */
function site_test_unlocked(array $test, ?int $memberId = null): bool {
    $lvl = (int)($test['level'] ?? 1);
    return $lvl <= 1 || site_course_level((int)$test['course_id'], $memberId) >= $lvl - 1;
}
function site_test_level_label(int $level): string { return [1 => 'مبتدئ', 2 => 'متوسط', 3 => 'متقدّم'][$level] ?? ('مستوى ' . $level); }
function site_course_level_label(string $level): string { return ['beginner' => 'مبتدئ', 'intermediate' => 'متوسط', 'advanced' => 'متقدّم'][$level] ?? $level; }

/* ------------------------------------------------------------------ content management (owner pages) */

function site_course_save(array $d, int $id = 0): int {
    site_courses_ensure();
    $title = mb_substr(trim((string)($d['title'] ?? '')), 0, 190);
    if ($title === '') throw new InvalidArgumentException('عنوان الكورس مطلوب.');
    $base = mb_substr(trim((string)($d['slug'] ?? '')) !== '' ? trim((string)$d['slug']) : slugify($title), 0, 80);
    $slug = $base; $i = 2;
    while (site_row('SELECT id FROM {courses} WHERE slug=? AND id<>?', [$slug, $id])) $slug = mb_substr($base, 0, 76) . '-' . $i++;
    $row = ['slug' => $slug, 'title' => $title, 'description' => (string)($d['description'] ?? ''),
        'level' => in_array((string)($d['level'] ?? ''), ['beginner', 'intermediate', 'advanced'], true) ? (string)$d['level'] : 'beginner',
        'price' => max(0, (int)($d['price'] ?? 0)), 'is_paid' => !empty($d['is_paid']) ? 1 : 0, 'published' => !empty($d['published']) ? 1 : 0, 'sort' => (int)($d['sort'] ?? 0)];
    if ($id > 0) { site_upd('courses', $row, 'id=?', [$id]); return $id; }
    $row['created'] = time();
    return site_ins('courses', $row);
}
function site_lesson_save(array $d, int $id = 0): int {
    site_courses_ensure();
    $title = mb_substr(trim((string)($d['title'] ?? '')), 0, 190);
    if ($title === '') throw new InvalidArgumentException('عنوان الدرس مطلوب.');
    $row = ['course_id' => (int)($d['course_id'] ?? 0), 'title' => $title, 'body' => (string)($d['body'] ?? ''), 'day' => max(1, (int)($d['day'] ?? 1)), 'sort' => (int)($d['sort'] ?? 0)];
    if ($id > 0) { site_upd('lessons', $row, 'id=?', [$id]); return $id; }
    $row['created'] = time();
    return site_ins('lessons', $row);
}
function site_test_save(array $d, int $id = 0): int {
    site_courses_ensure();
    $title = mb_substr(trim((string)($d['title'] ?? '')), 0, 190);
    if ($title === '') throw new InvalidArgumentException('عنوان الاختبار مطلوب.');
    $row = ['course_id' => (int)($d['course_id'] ?? 0), 'level' => max(1, min(9, (int)($d['level'] ?? 1))), 'title' => $title,
        'pass_score' => max(1, min(100, (int)($d['pass_score'] ?? 70))), 'sort' => (int)($d['sort'] ?? 0)];
    if ($id > 0) { site_upd('tests', $row, 'id=?', [$id]); return $id; }
    $row['created'] = time();
    return site_ins('tests', $row);
}
/** $d['options'] = list of answer texts; $d['answer'] = index of the right one. */
function site_question_save(array $d, int $id = 0): int {
    site_courses_ensure();
    $q = trim((string)($d['q'] ?? ''));
    if ($q === '') throw new InvalidArgumentException('نص السؤال مطلوب.');
    $opts = array_values(array_filter(array_map(static fn($o) => mb_substr(trim((string)$o), 0, 300), (array)($d['options'] ?? [])), static fn($o) => $o !== ''));
    if (count($opts) < 2) throw new InvalidArgumentException('السؤال يحتاج خيارين على الأقل.');
    $answer = (int)($d['answer'] ?? 0);
    if ($answer < 0 || $answer >= count($opts)) $answer = 0;
    $row = ['test_id' => (int)($d['test_id'] ?? 0), 'q' => $q, 'options' => json_encode($opts, JSON_UNESCAPED_UNICODE), 'answer' => $answer, 'sort' => (int)($d['sort'] ?? 0)];
    if ($id > 0) { site_upd('questions', $row, 'id=?', [$id]); return $id; }
    return site_ins('questions', $row);
}
function site_course_delete(int $id): void {
    site_courses_ensure();
    foreach (site_rows('SELECT id FROM {tests} WHERE course_id=?', [$id]) as $t) site_test_delete((int)$t['id']);
    site_del('lessons', 'course_id=?', [$id]); site_del('enrollments', 'course_id=?', [$id]); site_del('attendance', 'course_id=?', [$id]);
    site_del('courses', 'id=?', [$id]);
}
function site_lesson_delete(int $id): void { site_courses_ensure(); site_del('lessons', 'id=?', [$id]); }
function site_test_delete(int $id): void {
    site_courses_ensure();
    site_del('questions', 'test_id=?', [$id]); site_del('attempts', 'test_id=?', [$id]); site_del('tests', 'id=?', [$id]);
}
function site_question_delete(int $id): void { site_courses_ensure(); site_del('questions', 'id=?', [$id]); }

/* ------------------------------------------------------------------ control-panel overview */

function site_course_overview(): array {
    site_courses_ensure();
    $out = [];
    try {
        foreach (site_rows('SELECT * FROM {courses} ORDER BY sort, id') as $c) {
            $id = (int)$c['id'];
            $c['lessons'] = (int)site_val('SELECT COUNT(*) FROM {lessons} WHERE course_id=?', [$id]);
            $c['tests'] = (int)site_val('SELECT COUNT(*) FROM {tests} WHERE course_id=?', [$id]);
            $c['active'] = (int)site_val("SELECT COUNT(*) FROM {enrollments} WHERE course_id=? AND status='active'", [$id]);
            $c['pending'] = (int)site_val("SELECT COUNT(*) FROM {enrollments} WHERE course_id=? AND status='pending'", [$id]);
            $out[] = $c;
        }
    } catch (Throwable $e) { error_log('[site:' . site_kit_slug() . '] overview: ' . $e->getMessage()); }
    return $out;
}
/** Enrolments with the member's e-mail and name (course_id 0 = every course). */
function site_course_enrollments(int $courseId = 0): array {
    site_courses_ensure();
    try {
        $sql = 'SELECT e.*, m.email, m.display_name, c.title AS course_title FROM {enrollments} e JOIN members m ON m.id = e.member_id JOIN {courses} c ON c.id = e.course_id';
        $p = [];
        if ($courseId > 0) { $sql .= ' WHERE e.course_id=?'; $p[] = $courseId; }
        return site_rows($sql . ' ORDER BY e.id DESC', $p);
    } catch (Throwable $e) { return []; }
}
function site_course_set_enrollment(int $enrollmentId, string $status): bool {
    if (!in_array($status, ['active', 'pending', 'cancelled'], true)) return false;
    site_courses_ensure();
    try { site_upd('enrollments', ['status' => $status], 'id=?', [$enrollmentId]); return true; } catch (Throwable $e) { return false; }
}

}
