<?php
declare(strict_types=1);
/** Unified member login (v2.7.0): one account for the hub and every hosted site. */
require_once ROOT . '/core/members.php';
start_session();
$next = member_safe_next((string)($_GET['next'] ?? $_POST['next'] ?? ''), lurl('account'));
if (member_current()) redirect((int)member_current()['verified'] === 1 ? $next : lurl('verify'));
$err = ''; $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string)($_POST['email'] ?? ''));
    if (!csrf_ok()) $err = t('member_err_csrf');
    else {
        $r = member_login($email, (string)($_POST['password'] ?? ''));
        if ($r['ok']) redirect($r['verified'] ? $next : lurl('verify') . '?next=' . rawurlencode($next));
        $err = t('member_err_' . $r['error']);
    }
}
page_start(['title' => t('member_login_title')]);
page_head(t('member_eyebrow'), t('member_login_title'), t('member_login_sub'));
?>
<section><div class="container"><div class="auth-card">
  <?php if ($err): ?><div class="note bad"><?= e($err) ?></div><?php endif; ?>
  <form method="post" class="contact-form" action="<?= e(lurl('login')) ?>" novalidate>
    <?= csrf_field() ?><input type="hidden" name="next" value="<?= e($next) ?>">
    <label><?= e(t('member_email')) ?> *<input name="email" type="email" required maxlength="190" dir="ltr" autocomplete="email" value="<?= e($email) ?>"></label>
    <label><?= e(t('member_password')) ?> *<input name="password" type="password" required minlength="8" autocomplete="current-password"></label>
    <button class="btn btn-gold" type="submit"><?= e(t('member_login_btn')) ?></button>
  </form>
  <p class="muted" style="margin-top:14px"><?= e(t('member_no_account')) ?> <a href="<?= e(lurl('register')) ?>?next=<?= rawurlencode($next) ?>"><?= e(t('member_register_btn')) ?></a></p>
</div></div></section>
<?php page_end(); ?>
