<?php
require_once __DIR__ . '/../includes/admin.php';
require_perm('settings');
$fields = [
    'Contact details (publish only verified details)' => [
        'contact_email' => ['Official GUCO email', 'text'], 'contact_phone' => ['Official telephone number', 'text'],
        'office_hours' => ['Secretariat office hours', 'text'], 'membership_contact' => ['Membership support contact', 'text'],
        'chapter_contact' => ['Chapter enquiries contact', 'text'],
        'support_name' => ['Guidance and support person (name shown in member emails)', 'text'],
        'support_phone' => ['Guidance and support number for calls and WhatsApp (shown in member emails and after registration)', 'text'],
    ],
    'Security' => [
        'admin_2fa' => ['Require an email code (two-step sign-in) for every staff login. Keep this on. Turn it off only if the site cannot send email, and tell the Secretariat.', 'check'],
    ],
    'Website welcome' => [
        'show_welcome_logo' => ['Show the animated logo welcome to first-time visitors (10 seconds)', 'check'],
    ],
    'Official social media (leave blank until confirmed)' => [
        'social_facebook' => ['Facebook URL', 'text'], 'social_x' => ['X (Twitter) URL', 'text'],
        'social_linkedin' => ['LinkedIn URL', 'text'], 'social_youtube' => ['YouTube URL', 'text'],
    ],
    'Giving and donations (shown on the Give page; publish only verified accounts)' => [
        'mtn_momo_number' => ['MTN Mobile Money number and account name', 'text'], 'airtel_money_number' => ['Airtel Money number and account name', 'text'],
        'bank_details' => ['Bank name, account name and account number', 'textarea'],
        'donation_note' => ['Extra note shown to donors (for example how to use the reference)', 'textarea'],
    ],
    'Registration notifications' => [
        'registration_notify_email' => ['Send an email to these addresses for every new registration (separate several with commas; leave blank to switch off)', 'text'],
    ],
    'Membership' => [
        'applications_open' => ['Accept online membership applications', 'check'],
        'require_payment_proof' => ['Require proof of payment on the membership application form', 'check'],
        'allow_pay_later' => ['Let applicants register now and pay later (they upload proof from the portal)', 'check'],
        'show_fees' => ['Show membership fees on the Membership page (only after the Secretariat confirms them)', 'check'],
        'fee_founder' => ['Founder Member one-time fee (UGX)', 'text'], 'fee_ordinary' => ['Ordinary Member annual subscription (UGX)', 'text'],
        'fee_honorary' => ['Honorary Member one-time fee (UGX)', 'text'], 'fee_life' => ['Life Member one-time fee (UGX)', 'text'],
        'payment_instructions' => ['Payment instructions (shown to everyone on the Join form, and under Payments in the Member Portal)', 'textarea'],
    ],
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $given = array_filter(array_map('trim', explode(',', (string) ($_POST['registration_notify_email'] ?? ''))));
    if (count(valid_emails($given)) !== count(array_unique(array_map('strtolower', $given)))) {
        flash('Check the registration notification addresses: one of them is not a valid email. Nothing was saved.', 'error');
        redirect('admin/settings.php');
    }
    $changed = [];
    foreach ($fields as $group) {
        foreach ($group as $k => [$label, $type]) {
            $v = $type === 'check' ? (isset($_POST[$k]) ? '1' : '0') : trim($_POST[$k] ?? '');
            if ($v !== setting($k) && !($v === '' && setting($k) === '')) {
                $changed[] = $k;
            }
            q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
        }
    }
    audit('update_settings', implode(', ', $changed) ?: 'no changes');
    flash('Settings saved.');
    redirect('admin/settings.php');
}
admin_header('Site settings');
?>
<form method="post" class="stack wide">
  <?= csrf_field() ?>
  <?php foreach ($fields as $group => $items): ?>
    <h2><?= e($group) ?></h2>
    <?php foreach ($items as $k => [$label, $type]): ?>
      <?php if ($type === 'check'): ?>
        <label class="check"><input type="checkbox" name="<?= $k ?>" <?= setting($k) === '1' ? 'checked' : '' ?>> <?= e($label) ?></label>
      <?php elseif ($type === 'textarea'): ?>
        <label><?= e($label) ?><textarea name="<?= $k ?>" rows="4"><?= e(setting($k)) ?></textarea></label>
      <?php else: ?>
        <label><?= e($label) ?><input name="<?= $k ?>" value="<?= e(setting($k)) ?>"></label>
      <?php endif; ?>
    <?php endforeach; ?>
  <?php endforeach; ?>
  <button>Save settings</button>
</form>
<?php admin_footer(); ?>
