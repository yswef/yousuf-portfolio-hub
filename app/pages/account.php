<?php
declare(strict_types=1);
/** Member account page (v2.7.0): profile, password and sign-out. */
require_once ROOT . '/core/members.php';
start_session();
$m = member_current();
if (!$m) redirect(lurl('login') . '?next=' . rawurlencode(lurl('account')));
if ((int)$m['verified'] !== 1) redirect(lurl('verify'));
$err = ''; $msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) $err = t('member_err_csrf');
    else {
        $do = (string)($_POST['do'] ?? '');
        if ($do === 'logout') { member_logout(); redirect(lurl('login')); }
        if ($do === 'profile') {
            $name = trim((string)($_POST['name'] ?? ''));
            if (mb_strlen($name) < 2) $err = t('member_err_name');
            elseif (member_update_profile((int)$m['id'], $name)) { $msg = t('member_ok_saved'); $m = member_current(true) ?? $m; }
            else $err = t('member_err_db');
        } elseif ($do === 'password') {
            $r = member_change_password((int)$m['id'], (string)($_POST['current'] ?? ''), (string)($_POST['new'] ?? ''));
            if ($r['ok']) $msg = t('member_ok_password'); else $err = t('member_err_' . $r['error']);
        }
    }
}
$statusLabel = ['active' => t('member_status_active'), 'pending' => t('member_status_pending'), 'disabled' => t('member_status_disabled')][(string)$m['status']] ?? (string)$m['status'];
page_start(['title' => t('member_account_title')]);
page_head(t('member_eyebrow'), t('member_account_title'), t('member_account_sub'));
?>
<section><div class="container"><div class="auth-card">
  <?php if ($msg): ?><div class="note ok"><?= e($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="note bad"><?= e($err) ?></div><?php endif; ?>
  <div class="card" style="margin-bottom:16px">
    <h3><?= e(t('member_welcome')) ?>، <?= e((string)($m['display_name'] ?? '')) ?></h3>
    <p dir="ltr"><?= e((string)$m['email']) ?></p>
    <div class="meta"><span class="chip"><?= e($statusLabel) ?></span><?php if (!empty($m['created'])): ?><span><?= e(t('member_since')) ?> <?= e(fmt_date((int)$m['created'])) ?></span><?php endif; ?></div>
    <p class="muted" style="margin-top:10px"><?= e(t('member_sites_note')) ?></p>
  </div>
  <form method="post" class="contact-form" action="<?= e(lurl('account')) ?>" novalidate>
    <?= csrf_field() ?><input type="hidden" name="do" value="profile">
    <label><?= e(t('member_name')) ?> *<input name="name" required maxlength="150" autocomplete="name" value="<?= e((string)($m['display_name'] ?? '')) ?>"></label>
    <button class="btn btn-gold" type="submit"><?= e(t('member_save_btn')) ?></button>
  </form>
  <form method="post" class="contact-form" action="<?= e(lurl('account')) ?>" style="margin-top:18px" novalidate>
    <?= csrf_field() ?><input type="hidden" name="do" value="password">
    <label><?= e(t('member_current_password')) ?> *<input name="current" type="password" required autocomplete="current-password"></label>
    <label><?= e(t('member_new_password')) ?> *<input name="new" type="password" required minlength="8" autocomplete="new-password"></label>
    <button class="btn btn-ghost" type="submit"><?= e(t('member_password_btn')) ?></button>
  </form>
  <form method="post" action="<?= e(lurl('account')) ?>" style="margin-top:18px"><?= csrf_field() ?><input type="hidden" name="do" value="logout">
    <button class="btn btn-ghost" type="submit"><?= e(t('member_logout_btn')) ?></button>
  </form>
</div></div></section>
<?php page_end(); ?>
