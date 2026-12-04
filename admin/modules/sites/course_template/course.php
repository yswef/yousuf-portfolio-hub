<?php
/**
 * قالب موقع كورسات (v2.7.0) — صفحة الكورس: التسجيل، الحضور اليومي، الدروس، الاختبارات.
 * المنطق كله في الحقيبة: site_course_enroll() · site_course_attend() · site_course_progress() · site_test_best() …
 */
require_once __DIR__ . '/_kit/site.php';

$c = site_course((string)($_GET['slug'] ?? ''));
if (!$c || (int)$c['published'] !== 1) {
    http_response_code(404);
    $PAGE = ['title' => 'الكورس غير موجود', 'path' => 'course.php'];
    require __DIR__ . '/_partials/head.php';
    echo '<h1>الكورس غير موجود</h1><p><a class="btn" href="' . site_e(site_url('index.php')) . '">كل الكورسات</a></p>';
    require __DIR__ . '/_partials/foot.php';
    exit;
}
$cid = (int)$c['id'];
$currency = site_setting('course_currency', 'ر.ي');
$u = site_member();
$en = site_course_enrollment($cid);
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!site_csrf_ok()) $err = 'انتهت الجلسة، أعد تحميل الصفحة.';
    else {
        $do = (string)($_POST['do'] ?? '');
        if ($do === 'enroll') {
            $r = site_course_enroll($cid);
            if ($r['ok']) $msg = $r['status'] === 'pending' ? 'تم إرسال طلب التسجيل — يُفعَّل بعد مراجعة الإدارة.' : 'تم التسجيل في الكورس. سجّل حضورك اليوم لتبدأ.';
            else $err = $r['error'] === 'login' ? 'سجّل الدخول أولاً.' : 'تعذّر التسجيل، حاول مرة أخرى.';
        } elseif ($do === 'attend') {
            $r = site_course_attend($cid);
            if ($r['ok']) $msg = $r['first'] ? 'تم تسجيل حضور اليوم — سلسلة الأيام: ' . (int)$r['streak'] : 'حضور اليوم مسجّل مسبقاً.';
            else $err = ['login' => 'سجّل الدخول أولاً.', 'not_enrolled' => 'سجّل في الكورس أولاً.', 'pending' => 'تسجيلك بانتظار التفعيل من الإدارة.'][$r['error']] ?? 'تعذّر تسجيل الحضور.';
        }
        $en = site_course_enrollment($cid);
    }
}

$lessons = site_course_lessons($cid);
$tests = site_course_tests($cid);
$prog = site_course_progress($cid);
$active = $en !== null && (string)$en['status'] === 'active';
$PAGE = ['title' => (string)$c['title'], 'description' => (string)$c['description'], 'path' => 'course.php?slug=' . (string)$c['slug']];
require __DIR__ . '/_partials/head.php';
?>
<p class="crumb"><a href="<?= site_e(site_url('index.php')) ?>">الكورسات</a> / <?= site_e((string)$c['title']) ?></p>
<h1><?= site_e((string)$c['title']) ?></h1>
<p class="lead"><?= site_e((string)$c['description']) ?></p>
<div class="meta">
  <span class="badge"><?= site_e(site_course_level_label((string)$c['level'])) ?></span>
  <span><?= (int)$c['is_paid'] === 1 ? '💳 مدفوع · ' . (int)$c['price'] . ' ' . site_e($currency) : '🆓 مجاني' ?></span>
  <span>📚 <?= (int)$prog['total'] ?> درس</span>
</div>

<?php if ($msg): ?><div class="note ok"><?= site_e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="note bad"><?= site_e($err) ?></div><?php endif; ?>

<section class="panel">
<?php if (!$u): ?>
  <h2>سجّل الدخول للالتحاق بالكورس</h2>
  <p>الحساب واحد لكل المواقع والكورسات. الدروس تُفتح يوماً بيوم مع حضورك اليومي.</p>
  <p><a class="btn" href="<?= site_e(site_member_login_url()) ?>">دخول</a> <a class="btn ghost" href="<?= site_e(site_member_register_url()) ?>">حساب جديد</a></p>
<?php elseif (!$en): ?>
  <h2>التحق بهذا الكورس</h2>
  <form method="post"><?= site_csrf_field() ?><input type="hidden" name="do" value="enroll"><button class="btn" type="submit"><?= (int)$c['is_paid'] === 1 ? 'طلب تسجيل (يُفعَّل بعد مراجعة الإدارة)' : 'التسجيل الآن' ?></button></form>
<?php elseif ((string)$en['status'] === 'pending'): ?>
  <h2>طلبك قيد المراجعة</h2>
  <p>هذا الكورس مدفوع؛ يُفعَّل تسجيلك يدوياً من الإدارة بعد تأكيد الدفع.</p>
<?php elseif (!$active): ?>
  <h2>التسجيل ملغى</h2>
  <p>تواصل مع الإدارة لإعادة تفعيل تسجيلك.</p>
<?php else: ?>
  <h2>حضورك اليومي</h2>
  <p>سلسلة الأيام المتتالية: <b><?= (int)$en['streak'] ?></b> · أطول سلسلة: <b><?= (int)$en['best_streak'] ?></b> · أيام الحضور: <b><?= (int)$en['days'] ?></b></p>
  <p class="muted">كل يوم حضور متتالٍ يفتح دروس اليوم التالي، وانقطاع يوم يعيد السلسلة من جديد دون أن تُغلق الدروس التي فُتحت.</p>
  <form method="post"><?= site_csrf_field() ?><input type="hidden" name="do" value="attend">
    <button class="btn" type="submit"<?= site_course_attended_today($cid) ? ' disabled' : '' ?>><?= site_course_attended_today($cid) ? '✓ حضور اليوم مسجّل' : 'تسجيل حضور اليوم' ?></button>
  </form>
  <div class="bar"><i style="width:<?= (int)$prog['percent'] ?>%"></i></div>
  <p class="muted">فُتح <?= (int)$prog['open'] ?> من <?= (int)$prog['total'] ?> درس.</p>
<?php endif; ?>
</section>

<section>
  <h2>الدروس</h2>
  <?php if (!$lessons): ?><p class="muted">لا توجد دروس بعد.</p><?php endif; ?>
  <ol class="list">
  <?php foreach ($lessons as $l): $open = site_course_lesson_open($l); ?>
    <li class="<?= $open ? '' : 'locked' ?>">
      <span class="day">اليوم <?= (int)$l['day'] ?></span>
      <?php if ($open): ?><a href="<?= site_e(site_url('lesson.php?id=' . (int)$l['id'])) ?>"><?= site_e((string)$l['title']) ?></a>
      <?php else: ?><span><?= site_e((string)$l['title']) ?></span> <span class="muted">🔒 يُفتح بعد حضور <?= (int)$l['day'] ?> أيام متتالية</span><?php endif; ?>
    </li>
  <?php endforeach; ?>
  </ol>
</section>

<section>
  <h2>الاختبارات</h2>
  <?php if (!$tests): ?><p class="muted">لا توجد اختبارات بعد.</p><?php endif; ?>
  <div class="grid">
  <?php foreach ($tests as $t): $best = site_test_best((int)$t['id']); $open = site_test_unlocked($t); ?>
    <article class="card <?= $open ? '' : 'locked' ?>">
      <span class="badge"><?= site_e(site_test_level_label((int)$t['level'])) ?></span>
      <h3><?= site_e((string)$t['title']) ?></h3>
      <p class="muted">درجة النجاح <?= (int)$t['pass_score'] ?>%<?= $best ? ' · أفضل نتيجة: ' . (int)$best['score'] . '% ' . ((int)$best['passed'] === 1 ? '✅' : '❌') : '' ?></p>
      <?php if ($open && $active): ?><a class="btn ghost" href="<?= site_e(site_url('test.php?id=' . (int)$t['id'])) ?>">ابدأ الاختبار</a>
      <?php elseif (!$open): ?><p class="muted">🔒 اجتز المستوى السابق أولاً.</p><?php endif; ?>
    </article>
  <?php endforeach; ?>
  </div>
</section>
<?php require __DIR__ . '/_partials/foot.php'; ?>
