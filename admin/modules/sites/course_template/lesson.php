<?php
/**
 * قالب موقع كورسات (v2.7.0) — صفحة درس واحد (للمسجّلين فقط، وبعد أن يُفتح الدرس بسلسلة الحضور).
 */
require_once __DIR__ . '/_kit/site.php';
site_require_member();

$l = site_course_lesson((int)($_GET['id'] ?? 0));
$c = $l ? site_course_by_id((int)$l['course_id']) : null;
if (!$l || !$c || (int)$c['published'] !== 1) {
    http_response_code(404);
    $PAGE = ['title' => 'الدرس غير موجود', 'path' => 'lesson.php'];
    require __DIR__ . '/_partials/head.php';
    echo '<h1>الدرس غير موجود</h1><p><a class="btn" href="' . site_e(site_url('index.php')) . '">كل الكورسات</a></p>';
    require __DIR__ . '/_partials/foot.php';
    exit;
}
$courseUrl = site_url('course.php?slug=' . rawurlencode((string)$c['slug']));
$open = site_course_lesson_open($l);
$PAGE = ['title' => (string)$l['title'], 'description' => (string)$c['title'], 'path' => 'lesson.php?id=' . (int)$l['id']];
require __DIR__ . '/_partials/head.php';

if (!$open) {
    http_response_code(403);
    echo '<p class="crumb"><a href="' . site_e($courseUrl) . '">' . site_e((string)$c['title']) . '</a></p>'
       . '<div class="note bad">🔒 هذا الدرس يُفتح بعد حضور ' . (int)$l['day'] . ' أيام متتالية. سجّل حضورك اليومي من صفحة الكورس.</div>'
       . '<p><a class="btn" href="' . site_e($courseUrl) . '">العودة للكورس</a></p>';
    require __DIR__ . '/_partials/foot.php';
    exit;
}
site_sync_set('last_lesson', (int)$l['id']);                 // آخر درس زاره العضو — يُستعاد من أي جهاز
$all = site_course_lessons((int)$c['id']);
$pos = 0;
foreach ($all as $i => $x) if ((int)$x['id'] === (int)$l['id']) $pos = $i;
$prev = $pos > 0 ? $all[$pos - 1] : null;
$next = isset($all[$pos + 1]) ? $all[$pos + 1] : null;
?>
<p class="crumb"><a href="<?= site_e(site_url('index.php')) ?>">الكورسات</a> / <a href="<?= site_e($courseUrl) ?>"><?= site_e((string)$c['title']) ?></a></p>
<article class="lesson">
  <span class="badge">اليوم <?= (int)$l['day'] ?></span>
  <h1><?= site_e((string)$l['title']) ?></h1>
  <div class="body"><?= nl2br(site_e((string)$l['body'])) ?></div>
</article>
<nav class="pager">
  <?php if ($prev && site_course_lesson_open($prev)): ?><a class="btn ghost" href="<?= site_e(site_url('lesson.php?id=' . (int)$prev['id'])) ?>">→ الدرس السابق</a><?php endif; ?>
  <a class="btn ghost" href="<?= site_e($courseUrl) ?>">صفحة الكورس</a>
  <?php if ($next && site_course_lesson_open($next)): ?><a class="btn ghost" href="<?= site_e(site_url('lesson.php?id=' . (int)$next['id'])) ?>">الدرس التالي ←</a><?php endif; ?>
</nav>
<?php require __DIR__ . '/_partials/foot.php'; ?>
