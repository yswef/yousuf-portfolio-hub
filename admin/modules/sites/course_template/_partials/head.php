<?php
/**
 * قالب موقع كورسات — رأس الصفحة المشترك.
 * المتغيرات: $PAGE = ['title' => …, 'description' => …, 'path' => 'index.php'] (اختياري).
 */
$u = site_member();
$PAGE = $PAGE ?? [];
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light dark">
<?= site_seo(['title' => (string)($PAGE['title'] ?? ''), 'description' => (string)($PAGE['description'] ?? ''), 'path' => (string)($PAGE['path'] ?? '')]) ?>
<link rel="stylesheet" href="<?= site_e(site_asset('assets/style.css')) ?>?v=1">
</head>
<body>
<header class="top">
  <?= site_logo('أكاديمية الدروس') ?>
  <nav>
    <a href="<?= site_e(site_url('index.php')) ?>">الكورسات</a>
    <?php if ($u): ?><a href="<?= site_e(site_member_account_url()) ?>">حسابي · <?= site_e($u['name']) ?></a>
    <?php else: ?><a href="<?= site_e(site_member_login_url()) ?>">دخول</a><a class="cta" href="<?= site_e(site_member_register_url()) ?>">حساب جديد</a><?php endif; ?>
  </nav>
</header>
<main>
