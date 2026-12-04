<?php
declare(strict_types=1);
/** Member registration (v2.7.0). Without SMTP the activation code is shown on the next screen. */
require_once ROOT . '/core/members.php';
start_session();
$next = member_safe_next((string)($_GET['next'] ?? $_POST['next'] ?? ''), lurl('account'));
if (member_current()) redirect((int)member_current()['verified'] === 1 ? $next : lurl('verify'));
$err = ''; $old = ['name' => '', 'email' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['name'] = trim((string)($_POST['name'] ?? '')); $old['email'] = trim((string)($_POST['email'] ?? ''));
    $p1 = (string)($_POST['password'] ?? ''); $p2 = (string)($_POST['password2'] ?? '');
    if (!csrf_ok()) $err = t('member_err_csrf');
    elseif (!member_registration_open()) $err = t('member_err_closed');
    elseif ($p1 !== $p2) $err = t('member_err_passwords');
    else {
        $r = member_register($old['email'], $p1, $old['name']);
        if ($r['ok']) {
            member_session_create((int)$r['member_id']);
            if ($r['verified']) redirect($next);
            $_SESSION['member_code'] = (string)$r['code'];            // shown once on the verification screen
            redirect(lurl('verify') . '?next=' . rawurlencode($next));
        }
        $err = t('member_err_' . $r['error']);
    }
}
page_start(['title' => t('member_register_title')]);
page_head(t('member_eyebrow'), t('member_register_title'), t('member_register_sub'));
?>
<section><div class="container"><div class="auth-card">
  <?php if ($err): ?><div class="note bad"><?= e($err) ?></div><?php endif; ?>
  <form method="post" class="contact-form" action="<?= e(lurl('register')) ?>" novalidate>
    <?= csrf_field() ?><input type="hidden" name="next" value="<?= e($next) ?>">
    <label><?= e(t('member_name')) ?> *<input name="name" required maxlength="150" autocomplete="name" value="<?= e($old['name']) ?>"></label>
    <label><?= e(t('member_email')) ?> *<input name="email" type="email" required maxlength="190" dir="ltr" autocomplete="email" value="<?= e($old['email']) ?>"></label>
    <label><?= e(t('member_password')) ?> *<input name="password" type="password" required minlength="8" autocomplete="new-password"></label>
    <label><?= e(t('member_password2')) ?> *<input name="password2" type="password" required minlength="8" autocomplete="new-password"></label>
    <button class="btn btn-gold" type="submit"><?= e(t('member_register_btn')) ?></button>
  </form>
  <p class="muted" style="margin-top:14px"><?= e(t('member_have_account')) ?> <a href="<?= e(lurl('login')) ?>?next=<?= rawurlencode($next) ?>"><?= e(t('member_login_btn')) ?></a></p>
</div></div></section>
<?php page_end(); ?>
