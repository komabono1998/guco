<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Reset password';
$devLink = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $u = q('SELECT * FROM users WHERE email = ?', [$email])->fetch();
    if (email_codes_ready()) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || is_spam()) {
            flash('Please check your email address and try again.', 'error');
            redirect('forgot.php');
        }
        $_SESSION['reset_email'] = $email;
        unset($_SESSION['dev_code']);
        if ($u) {
            email_code_send($u, 'reset');
        }
        // The same answer whether or not the address has an account.
        flash('If that email is registered, we have sent it a 6-digit code. Enter it below.');
        redirect('reset.php');
    }
    // Until Database updates has run: a reset link.
    if ($u && !is_spam()) {
        $token = bin2hex(random_bytes(24));
        q('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?,?,DATE_ADD(NOW(), INTERVAL 1 HOUR))', [$u['id'], hash('sha256', $token)]);
        $link = absolute_url('reset.php?token=' . $token);
        $sent = send_mail($u['email'], 'GUCO password reset', "Use this link within one hour to choose a new password:\n\n$link\n\nIf you did not ask for this, ignore this email.");
        if (!$sent && config('dev_mode')) {
            $devLink = $link;
        }
    }
    if (!$devLink) {
        flash('If that email is registered, a reset link has been sent.');
        redirect('forgot.php');
    }
}
require __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/auth_ui.php';
auth_open('Reset your password', email_codes_ready() ? 'Enter your email and we will send you a 6-digit code to choose a new password.' : 'Enter your email and we will send you a link to choose a new password.');
?>
<?php if ($devLink): ?>
  <p class="notice"><strong>Development mode:</strong> email is not configured, so here is your reset link: <a href="<?= e($devLink) ?>"><?= e($devLink) ?></a></p>
<?php endif; ?>
<form method="post" class="stack">
  <?= csrf_field() ?><?= spam_fields() ?>
  <label>Email <input type="email" name="email" required autocomplete="email"></label>
  <button><?= email_codes_ready() ? 'Send my code' : 'Send reset link' ?></button>
</form>
<?php if (email_codes_ready()): ?><p class="alt"><a href="<?= url('reset.php') ?>">I already have a code</a></p><?php endif; ?>
<p class="alt"><a href="<?= url('member/login.php') ?>">Member login</a> &middot; <a href="<?= url('admin/login.php') ?>">Admin login</a></p>
<?php auth_close(); ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
