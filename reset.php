<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Choose a new password';
$token = (string) ($_GET['token'] ?? '');
// With a 6-digit code from the email; a link token is only used until Database updates has run.
$byCode = $token === '' && email_codes_ready();
$row = $byCode ? null : q('SELECT * FROM password_resets WHERE token_hash = ? AND used = 0 AND expires_at > NOW()', [hash('sha256', $token)])->fetch();
if (($byCode || $row) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $pass = (string) ($_POST['password'] ?? '');
    $back = $byCode ? 'reset.php' : 'reset.php?token=' . urlencode($token);
    if ($byCode) {
        $_SESSION['reset_email'] = strtolower(trim($_POST['email'] ?? ''));
    }
    // Checked before the code, so a short password does not use the code up.
    if (strlen($pass) < 8) {
        flash('Password must be at least 8 characters.', 'error');
        redirect($back);
    }
    if ($byCode) {
        $user = q('SELECT * FROM users WHERE email = ?', [$_SESSION['reset_email']])->fetch() ?: null;
        [$ok, $err] = email_code_check($user, 'reset', $_POST['code'] ?? '');
        if (!$ok) {
            flash($err, 'error');
            redirect($back);
        }
    } else {
        $user = q('SELECT * FROM users WHERE id = ?', [$row['user_id']])->fetch();
    }
    q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $user['id']]);
    q('UPDATE password_resets SET used = 1 WHERE user_id = ?', [$user['id']]);
    q('DELETE FROM login_attempts WHERE email = ?', [$user['email']]);
    if (email_codes_ready()) {
        // The code reached them, so the address is confirmed too.
        email_mark_verified((int) $user['id']);
    }
    audit_for((int) $user['id'], 'password_reset', $user['email']);
    unset($_SESSION['reset_email'], $_SESSION['dev_code']);
    flash('Password updated. You can now log in.');
    redirect($user['role'] === 'member' ? 'member/login.php' : 'admin/login.php');
}
require __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/auth_ui.php';
auth_open('Choose a new password', $byCode ? 'Enter the 6-digit code from your email, then your new password.' : 'Pick a strong password of at least 8 characters.');
?>
<?php if (!$byCode && !$row): ?>
  <p>This reset link is invalid or has expired. <a href="<?= url('forgot.php') ?>">Request a new one</a>.</p>
<?php else: ?>
<?php if ($byCode && config('dev_mode') && !empty($_SESSION['dev_code'])): ?>
  <p class="notice"><strong>Development mode:</strong> email is not configured, so here is your code: <b class="dev-code"><?= e($_SESSION['dev_code']) ?></b></p>
<?php endif; ?>
<form method="post" class="stack">
  <?= csrf_field() ?>
  <?php if ($byCode): ?>
    <label>Email <input type="email" name="email" required autocomplete="username" value="<?= e($_SESSION['reset_email'] ?? '') ?>"></label>
    <label>Code from the email <input name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="8" placeholder="123456"></label>
  <?php endif; ?>
  <label>New password <span class="hint">(at least 8 characters)</span> <input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
  <button>Update password</button>
</form>
<?php if ($byCode): ?><p class="alt"><a href="<?= url('forgot.php') ?>">Send me a new code</a></p><?php endif; ?>
<?php endif; ?>
<?php auth_close(); ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
