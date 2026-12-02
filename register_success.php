<?php
require_once __DIR__ . '/includes/bootstrap.php';
$r = $_SESSION['reg_success'] ?? null;
$me = current_user();
if (!$r || !$me || (int) $me['id'] !== (int) $r['uid']) {
    redirect($me ? 'member/' : 'register.php');
}
$agm = q("SELECT * FROM events WHERE is_public = 1 AND category = 'AGM' AND status = 'scheduled' AND starts_at >= NOW() ORDER BY starts_at LIMIT 1")->fetch();
$pageTitle = 'Application submitted';
$pageDesc = 'Confirmation of your GUCO membership application.';
require __DIR__ . '/includes/header.php'; ?>
<section class="reg-done" role="status">
  <span class="rd-tick" aria-hidden="true"><svg viewBox="0 0 52 52" width="52" height="52"><path d="M14 27l8 8 16-17" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
  <h1>Submitted successfully</h1>
  <p class="rd-lead">Thank you, <?= e($r['name']) ?>. Your <?= $r['existing'] ? 'membership confirmation and renewal' : 'membership application' ?> has been received.</p>
  <dl class="rd-facts">
    <div><dt>GUCO number</dt><dd><?= e($r['guco']) ?></dd></div>
    <div><dt>Member number</dt><dd><?= e($r['member_no']) ?></dd></div>
    <div><dt>Your username</dt><dd><?= e($r['email']) ?></dd></div>
    <div><dt>Status</dt><dd>Pending approval</dd></div>
  </dl>
  <?php if ($r['mailed']): ?>
    <p class="rd-mail ok">A confirmation email with your login link has been sent to <b><?= e($r['email']) ?></b>. Check your spam folder if you do not see it.</p>
  <?php else: ?>
    <p class="rd-mail warn">Your application is saved, but we could not send the confirmation email just now. Please note the details above, and sign in with your email address and the password you chose.</p>
  <?php endif; ?>
  <p><?= $r['payment'] === 'due' ? 'Your payment is still to come: pay through the approved channel and upload your proof under Payments in your portal.' : 'Your proof of payment is waiting for verification.' ?> The Secretariat will check your details and approve your membership.</p>
  <?php if ($support = support_contact()): ?>
    <p class="rd-mail ok"><?= e($support[0]) ?> <a href="<?= e($support[1]) ?>" target="_blank" rel="noopener">Chat on WhatsApp</a></p>
  <?php endif; ?>
  <p class="rd-btns">
    <a class="btn" href="<?= url('member/') ?>">Go to my Member Portal</a>
    <?php if ($r['payment'] === 'due'): ?><a class="btn secondary" href="<?= url('member/payments.php#renew') ?>">Upload payment proof</a><?php endif; ?>
    <?php if ($agm): ?><a class="btn secondary" href="<?= url('event_view.php?id=' . (int) $agm['id']) ?>">View the AGM details</a><?php endif; ?>
  </p>
</section>
<?php require __DIR__ . '/includes/footer.php';
