<?php
/**
 * قالب موقع كورسات (v2.7.0) — الصفحة الرئيسية العامة: قائمة الكورسات.
 * الدوال كلها من حقيبة الموقع: site_courses() · site_course_progress() · site_member() …
 * المحتوى (الكورسات والدروس والاختبارات) يُدار من لوحة التحكم ← المواقع ← الكورسات.
 */
require_once __DIR__ . '/_kit/site.php';

$courses = site_courses(true);
$currency = site_setting('course_currency', 'ر.ي');
$PAGE = ['title' => 'الكورسات', 'description' => site_setting('welcome_text', 'كورسات مجانية ومدفوعة مع حضور يومي واختبارات بمستويات.'), 'path' => 'index.php'];
require __DIR__ . '/_partials/head.php';
?>
<h1>الكورسات</h1>
<p class="lead"><?= site_e(site_setting('welcome_text', 'تعلّم خطوة بخطوة: سجّل حضورك كل يوم لتفتح الدروس التالية.')) ?></p>
<?php if (!$courses): ?>
  <div class="note">لا توجد كورسات بعد. أضف الكورسات من لوحة التحكم ← المواقع ← 🎓 الكورسات.</div>
<?php else: ?>
<div class="grid">
<?php foreach ($courses as $c): $p = site_course_progress((int)$c['id']); ?>
  <article class="card">
    <span class="badge"><?= site_e(site_course_level_label((string)$c['level'])) ?></span>
    <h2><a href="<?= site_e(site_url('course.php?slug=' . rawurlencode((string)$c['slug']))) ?>"><?= site_e((string)$c['title']) ?></a></h2>
    <p><?= site_e((string)$c['description']) ?></p>
    <div class="meta">
      <span>📚 <?= (int)$p['total'] ?> درس</span>
      <span><?= (int)$c['is_paid'] === 1 ? '💳 مدفوع · ' . (int)$c['price'] . ' ' . site_e($currency) : '🆓 مجاني' ?></span>
    </div>
  </article>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/_partials/foot.php'; ?>
