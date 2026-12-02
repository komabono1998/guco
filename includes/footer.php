</main>
<?php
$ftName = setting('site_name', 'Gulu University Convocation');
$ftSocials = ['social_facebook' => 'Facebook', 'social_x' => 'X', 'social_linkedin' => 'LinkedIn', 'social_youtube' => 'YouTube'];
?>
<footer class="ft">
  <div class="container ft-news-wrap">
    <section class="ft-news" aria-label="Newsletter">
      <div class="ft-news-text">
        <span class="ft-ic"><?= icon('mail', 26) ?></span>
        <div><strong><?= ct('footer.news_title') ?></strong><span><?= ct('footer.news_text') ?></span></div>
      </div>
      <form method="post" action="<?= url('subscribe.php') ?>" class="ft-news-form">
        <?= csrf_field() ?><?= spam_fields() ?>
        <label class="sr-only" for="nb-email">Email address</label>
        <input id="nb-email" type="email" name="email" required autocomplete="email" placeholder="Enter your email address">
        <button>Subscribe</button>
      </form>
    </section>
  </div>

  <div class="ft-bg">
    <div class="container ft-grid">
      <div class="ft-brand">
        <a class="ft-logo" href="<?= url() ?>"><img src="<?= e(logo_url()) ?>" alt="" width="84" height="84"><strong><?= e($ftName) ?></strong></a>
        <p class="ft-tag"><?= e(setting('site_tagline', 'Community Transformation Actualized')) ?></p>
        <div class="ft-about"><?= cr('footer.about') ?></div>
        <div class="ft-actions">
          <a class="btn gold" href="<?= url('register.php') ?>">Join GUCO</a>
          <a class="btn outline" href="<?= url('donate.php') ?>"><?= icon('heart', 16) ?> Give</a>
        </div>
        <?php $ftHasSocial = array_filter(array_map('setting', array_keys($ftSocials))); if ($ftHasSocial): ?>
          <div class="ft-social">
            <?php foreach ($ftSocials as $k => $label): if (setting($k)): ?><a href="<?= e(setting($k)) ?>" rel="noopener" target="_blank"><?= $label ?></a><?php endif; endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <nav class="ft-col" aria-label="Explore GUCO">
        <h2>Explore</h2>
        <ul>
          <li><a href="<?= url('about.php') ?>">About GUCO</a></li>
          <li><a href="<?= url('leadership.php') ?>">Leadership &amp; Governance</a></li>
          <li><a href="<?= url('programmes.php') ?>">Programmes</a></li>
          <li><a href="<?= url('chapters.php') ?>">Alumni Chapters</a></li>
          <li><a href="<?= url('awards.php') ?>">Awards &amp; Hall of Fame</a></li>
          <li><a href="<?= url('partnerships.php') ?>">Partnerships</a></li>
        </ul>
      </nav>

      <nav class="ft-col" aria-label="Membership and information">
        <h2>Members &amp; updates</h2>
        <ul>
          <li><a href="<?= url('membership.php') ?>">Categories &amp; benefits</a></li>
          <li><a href="<?= url('member/') ?>">Member Portal</a></li>
          <li><a href="<?= url('news.php') ?>">News</a></li>
          <li><a href="<?= url('events.php') ?>">Events</a></li>
          <li><a href="<?= url('resources.php') ?>">Resources</a></li>
          <li><a href="<?= url('careers.php') ?>">Scholarships &amp; jobs</a></li>
        </ul>
      </nav>

      <div class="ft-col ft-contact">
        <h2>Contact us</h2>
        <ul>
          <li><span class="ft-ci"><?= icon('map-pin', 18) ?></span><span><?= ct('footer.address') ?></span></li>
          <?php if (setting('contact_email')): ?><li><span class="ft-ci"><?= icon('mail', 18) ?></span><a href="mailto:<?= e(setting('contact_email')) ?>"><?= e(setting('contact_email')) ?></a></li><?php endif; ?>
          <?php if (setting('contact_phone')): ?><li><span class="ft-ci"><?= icon('phone', 18) ?></span><span><?= e(setting('contact_phone')) ?></span></li><?php endif; ?>
          <?php if ($ftSupport = support_contact()): ?><li><span class="ft-ci"><?= icon('phone', 18) ?></span><span><?= e($ftSupport[0]) ?> <a href="<?= e($ftSupport[1]) ?>" target="_blank" rel="noopener">Chat on WhatsApp</a></span></li><?php endif; ?>
          <?php if (setting('office_hours')): ?><li><span class="ft-ci"><?= icon('clock', 18) ?></span><span><?= e(setting('office_hours')) ?></span></li><?php endif; ?>
        </ul>
        <a class="ft-msg" href="<?= url('contact.php') ?>">Send us a message <?= icon('arrow-right', 16) ?></a>
      </div>
    </div>

    <div class="container">
      <ul class="ft-trust">
        <?php $ftTrustTo = ['verify.php', 'resources.php', 'member/login.php']; $ftTrustIc = ['shield', 'file', 'lock'];
        foreach (array_slice(c_pairs('footer.trust'), 0, 3) as $tk => [$tt, $tx]): ?>
          <li><span class="ft-ci"><?= icon($ftTrustIc[$tk], 20) ?></span><div><strong><a href="<?= e(url($ftTrustTo[$tk])) ?>"><?= e($tt) ?></a></strong><span><?= e($tx) ?></span></div></li>
        <?php endforeach; ?>
      </ul>
    </div>

    <div class="ft-bottom">
      <div class="container ft-bottom-in">
        <span>&copy; <?= date('Y') ?> <?= e($ftName) ?>. All rights reserved.</span>
        <span class="ft-legal"><a href="<?= url('privacy.php') ?>">Privacy Notice</a><a href="<?= url('accessibility.php') ?>">Accessibility</a><a href="<?= url('contact.php') ?>">Contact</a><a href="<?= url('admin/login.php') ?>">Admin</a></span>
      </div>
    </div>
  </div>
</footer>
<button type="button" class="to-top" id="toTop" aria-label="Back to top" onclick="window.scrollTo({top:0,behavior:'smooth'})"><?= icon('arrow-right', 20) ?></button>
<?= support_float() ?>
<script src="<?= asset('assets/js/countdown.js') ?>"></script>
<script src="<?= asset('assets/js/site.js') ?>" defer></script>
<script>
(function () {
  var b = document.getElementById('toTop');
  if (!b) return;
  b.firstElementChild.style.transform = 'rotate(-90deg)';
  window.addEventListener('scroll', function () { b.classList.toggle('show', window.scrollY > 600); }, { passive: true });
})();
</script>
</body>
</html>
