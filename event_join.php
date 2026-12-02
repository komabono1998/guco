<?php
require_once __DIR__ . '/includes/bootstrap.php';
$ev = q('SELECT * FROM events WHERE id = ? AND is_public = 1 AND join_cta = 1', [(int) ($_GET['id'] ?? 0)])->fetch();
if (!$ev) {
    redirect('events.php');
}
$state = event_join_state($ev);
$pageTitle = 'Register for ' . $ev['title'];
$pageDesc = 'Register as a GUCO member to take part in ' . $ev['title'] . ': new registration or renewal.';
$me = current_user();
require __DIR__ . '/includes/header.php'; ?>
<div class="page-head"><span class="badge"><?= e($ev['category']) ?></span><h1>Register for the <?= e($ev['title']) ?></h1>
  <p><?= e(event_when($ev, 'l j F Y, g:ia')) ?><?= $ev['location'] ? ' &middot; ' . e($ev['location']) : '' ?></p></div>
<p><a href="<?= url('event_view.php?id=' . (int) $ev['id']) ?>">&larr; Event details</a></p>

<?php if ($state === 'soon'): ?>
  <p class="notice"><strong>Registration has not opened yet.</strong> It opens on <?= e(fmt_date($ev['reg_opens_at'], 'l j F Y, g:ia')) ?>.</p>
<?php elseif ($state !== 'open'): ?>
  <p class="notice"><strong>Registration for this event is closed.</strong> For help, contact the Secretariat through the <a href="<?= url('contact.php') ?>">Contact page</a>.</p>
<?php else: ?>
  <?= event_join_window($ev) ?>
  <p>Members take part in the meeting by registering with GUCO. Choose the option that describes you.</p>
  <div class="join-choices">
    <a class="join-choice" href="<?= url('register.php') ?>"><span class="jc-n">A</span><b>I am new to GUCO</b><small>Complete the membership application, pay or choose to pay later, and wait for approval.</small><span class="jc-go">New registration &rarr;</span></a>
    <a class="join-choice" href="<?= url('claim.php') ?>"><span class="jc-n">B</span><b>I subscribed before</b><small>Find your GUCO number, confirm your details and renew your subscription.</small><span class="jc-go">Existing member &rarr;</span></a>
    <a class="join-choice" href="<?= url($me ? 'member/payments.php#renew' : 'login.php') ?>"><span class="jc-n">C</span><b>I have a portal account</b><small>Sign in to update your details and renew or submit another payment.</small><span class="jc-go"><?= $me ? 'Renew now' : 'Sign in' ?> &rarr;</span></a>
  </div>
  <p class="muted">Not sure which one? Read the <a href="<?= e(guide_url()) ?>" target="_blank" rel="noopener">Membership Registration and Renewal Guide</a><?php if ($n = event_notice_url($ev)): ?> or the <a href="<?= e($n) ?>" target="_blank" rel="noopener">official notice</a><?php endif; ?>.</p>
<?php endif;
require __DIR__ . '/includes/footer.php';
