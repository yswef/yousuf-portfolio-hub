<?php
/**
 * قالب موقع كورسات (v2.7.0) — اختبار بمستوى: أسئلة اختيار من متعدد، محاولات غير محدودة، وأفضل نتيجة محفوظة.
 */
require_once __DIR__ . '/_kit/site.php';
site_require_member();

$t = site_test((int)($_GET['id'] ?? 0));
$c = $t ? site_course_by_id((int)$t['course_id']) : null;
if (!$t || !$c || (int)$c['published'] !== 1) {
    http_response_code(404);
    $PAGE = ['title' => 'الاختبار غير موجود', 'path' => 'test.php'];
    require __DIR__ . '/_partials/head.php';
    echo '<h1>الاختبار غير موجود</h1><p><a class="btn" href="' . site_e(site_url('index.php')) . '">كل الكورسات</a></p>';
    require __DIR__ . '/_partials/foot.php';
    exit;
}
$courseUrl = site_url('course.php?slug=' . rawurlencode((string)$c['slug']));
$en = site_course_enrollment((int)$c['id']);
$active = $en !== null && (string)$en['status'] === 'active';
$unlocked = site_test_unlocked($t);
$questions = site_test_questions((int)$t['id']);
$msg = ''; $err = ''; $result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!site_csrf_ok()) $err = 'انتهت الجلسة، أعد تحميل الصفحة.';
    elseif (!$active || !$unlocked) $err = 'لا يمكنك دخول هذا الاختبار الآن.';
    else {
        $answers = [];
        foreach ((array)($_POST['a'] ?? []) as $qid => $v) $answers[(int)$qid] = (int)$v;
        $r = site_test_submit((int)$t['id'], $answers);
        if ($r['ok']) {
            $result = $r;
            $msg = $r['passed'] ? 'أحسنت! اجتزت الاختبار بنسبة ' . (int)$r['score'] . '%.' : 'حصلت على ' . (int)$r['score'] . '% — درجة النجاح ' . (int)$t['pass_score'] . '%. أعد المحاولة.';
        } else $err = 'تعذّر حفظ المحاولة، حاول مرة أخرى.';
    }
}
$attempts = site_test_attempts((int)$t['id']);
$PAGE = ['title' => (string)$t['title'], 'description' => (string)$c['title'], 'path' => 'test.php?id=' . (int)$t['id']];
require __DIR__ . '/_partials/head.php';
?>
<p class="crumb"><a href="<?= site_e(site_url('index.php')) ?>">الكورسات</a> / <a href="<?= site_e($courseUrl) ?>"><?= site_e((string)$c['title']) ?></a></p>
<h1><?= site_e((string)$t['title']) ?></h1>
<div class="meta"><span class="badge"><?= site_e(site_test_level_label((int)$t['level'])) ?></span><span>درجة النجاح <?= (int)$t['pass_score'] ?>%</span><span><?= count($questions) ?> سؤال</span></div>

<?php if ($msg): ?><div class="note <?= $result && $result['passed'] ? 'ok' : 'bad' ?>"><?= site_e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="note bad"><?= site_e($err) ?></div><?php endif; ?>

<?php if (!$active): ?>
  <div class="note bad">يجب أن تكون مسجّلاً في الكورس لتدخل الاختبار.</div>
  <p><a class="btn" href="<?= site_e($courseUrl) ?>">العودة للكورس</a></p>
<?php elseif (!$unlocked): ?>
  <div class="note bad">🔒 اجتز اختبار المستوى السابق أولاً.</div>
  <p><a class="btn" href="<?= site_e($courseUrl) ?>">العودة للكورس</a></p>
<?php elseif (!$questions): ?>
  <p class="muted">لا توجد أسئلة في هذا الاختبار بعد.</p>
<?php else: ?>
<form method="post" class="quiz">
  <?= site_csrf_field() ?>
  <?php foreach ($questions as $i => $q): ?>
    <fieldset>
      <legend><?= ($i + 1) . '. ' . site_e((string)$q['q']) ?></legend>
      <?php foreach ($q['options'] as $k => $opt): ?>
        <label><input type="radio" name="a[<?= (int)$q['id'] ?>]" value="<?= (int)$k ?>" required> <?= site_e((string)$opt) ?></label>
      <?php endforeach; ?>
    </fieldset>
  <?php endforeach; ?>
  <button class="btn" type="submit">إرسال الإجابات</button>
</form>
<?php endif; ?>

<?php if ($attempts): ?>
<section>
  <h2>محاولاتك السابقة</h2>
  <ul class="list">
    <?php foreach (array_slice($attempts, 0, 10) as $a): ?>
      <li><span><?= (int)$a['score'] ?>%</span> <span><?= (int)$a['passed'] === 1 ? '✅ ناجح' : '❌ غير مجتاز' ?></span> <span class="muted" dir="ltr"><?= site_e(gmdate('Y-m-d H:i', (int)$a['ts'])) ?></span></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<?php require __DIR__ . '/_partials/foot.php'; ?>
