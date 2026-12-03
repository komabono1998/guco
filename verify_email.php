<?php
// A new member enters the code we emailed, to confirm the address on the account.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth_ui.php';
$u = current_user();
if (!$u) {
    flash('Please log in to continue.', 'error');
    redirect('member/login.php');
}
// Only pages on this list can be returned to.
$next = in_array($_SESSION['after_verify'] ?? '', ['register_success.php', 'member/payments.php', 'member/profile.php'], true) ? $_SESSION['after_verify'] : 'member/';
$done = function (string $to) {
    unset($_SESSION['after_verify'], $_SESSION['dev_code']);
    redirect($to);
};
if (!needs_email_code($u)) {
    $done($next);
}
// Never lock anyone out because the server cannot send email.
$send = function () use ($u, $next, $done) {
    [$ok, $msg] = email_code_send($u, 'verify');
    $_SESSION['verify_sent'] = time();
    if (!$ok && !email_code_live((int) $u['id'], 'verify')) {
        $_SESSION['verify_skip'] = (int) $u['id'];
        flash($msg . ' You can carry on for now.', 'error');
        $done($next);
    }
    flash($msg, $ok ? 'success' : 'error');
    redirect('verify_email.php');
};
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'resend') {
        if (time() - (int) ($_SESSION['verify_sent'] ?? 0) < 60) {
            flash('Please wait a minute before asking for another code.', 'error');
            redirect('verify_email.php');
        }
        $send();
    }
    [$ok, $err] = email_code_check($u, 'verify', $_POST['code'] ?? '');
    if (!$ok) {
        flash($err, 'error');
        redirect('verify_email.php');
    }
    email_mark_verified((int) $u['id']);
    audit('email_verified', $u['email']);
    if ($next !== 'register_success.php') {
        flash('Thank you. Your email address is confirmed.');
    }
    $done($next);
}
if (!email_code_live((int) $u['id'], 'verify')) {
    $send();
}
$pageTitle = 'Confirm your email';
require __DIR__ . '/includes/header.php';
auth_open('Confirm your email', 'Enter the 6-digit code we sent to ' . twofa_mask_email($u['email']) . '.');
?>
<?php if (config('dev_mode') && !empty($_SESSION['dev_code'])): ?>
  <p class="notice"><strong>Development mode:</strong> email is not configured, so here is your code: <b class="dev-code"><?= e($_SESSION['dev_code']) ?></b></p>
<?php endif; ?>
<form method="post" class="stack" autocomplete="off">
  <?= csrf_field() ?>
  <label>Code <input name="code" required autofocus inputmode="numeric" autocomplete="one-time-code" maxlength="8" placeholder="123456"></label>
  <button>Confirm my email</button>
</form>
<form method="post">
  <?= csrf_field() ?>
  <button class="secondary" name="action" value="resend">Send a new code</button>
</form>
<p class="alt">Wrong email address? <a href="<?= url('contact.php?category=Membership') ?>">Contact the Secretariat</a> &middot; <a href="<?= url('logout.php') ?>">Log out</a></p>
<?php auth_close(); ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
