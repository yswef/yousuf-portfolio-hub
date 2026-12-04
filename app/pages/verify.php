<?php
declare(strict_types=1);
/** Account activation (v2.7.0): the 6-digit code is shown here because the hosting has no mail server. */
require_once ROOT . '/core/members.php';
start_session();
$m = member_current();
if (!$m) redirect(lurl('login'));
if ((int)$m['verified'] === 1) redirect(lurl('account'));
$next = member_safe_next((string)($_GET['next'] ?? $_POST['next'] ?? ''), lurl('account'));
$err = ''; $msg = ''; $code = (string)($_SESSION['member_code'] ?? '');
unset($_SESSION['member_code']);                    // the code is shown once
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) $err = t('member_err_csrf');
    elseif (($_POST['do'] ?? '') === 'resend') {
        $r = member_resend_code((int)$m['id']);
        if ($r['ok'] && !empty($r['code'])) { $code = (string)$r['code']; $msg = t('member_ok_resent'); }
        elseif ($r['ok']) redirect($next);
        else $err = t('member_err_' . $r['error']);
    } else {
        $r = member_verify_code((int)$m['id'], (string)($_POST['code'] ?? ''));
        if ($r['ok']) redirect($next);
        $err = t('member_err_' . $r['error']);
    }
}
page_start(['title' => t('member_verify_title')]);
page_head(t('member_eyebrow'), t('member_verify_title'), t('member_verify_sub'));
?>
<section><div class="container"><div class="auth-card">
  <?php if ($msg): ?><div class="note ok"><?= e($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="note bad"><?= e($err) ?></div><?php endif; ?>
  <?php if ($code !== ''): ?><div class="note ok"><p><?= e(t('member_code_shown')) ?></p><p class="auth-code"><?= e($code) ?></p><p class="muted" style="font-weight:400"><?= e(t('member_code_note')) ?></p></div><?php endif; ?>
  <form method="post" class="contact-form" action="<?= e(lurl('verify')) ?>" novalidate>
    <?= csrf_field() ?><input type="hidden" name="next" value="<?= e($next) ?>">
    <label><?= e(t('member_code_enter')) ?> *<input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required dir="ltr" autocomplete="one-time-code"></label>
    <button class="btn btn-gold" type="submit"><?= e(t('member_verify_btn')) ?></button>
  </form>
  <form method="post" action="<?= e(lurl('verify')) ?>" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="do" value="resend"><input type="hidden" name="next" value="<?= e($next) ?>">
    <button class="btn btn-ghost" type="submit"><?= e(t('member_resend_btn')) ?></button>
  </form>
</div></div></section>
<?php page_end(); ?>
