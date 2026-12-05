<?php
require_once __DIR__ . '/../includes/admin.php';
$admin = require_perm('members');
$chapters = ['' => 'None'] + q('SELECT id, name FROM chapters ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int) ($_POST['id'] ?? 0);
    $user = q('SELECT * FROM users WHERE id = ?', [$id])->fetch();
    $action = $_POST['action'] ?? '';
    // Rejecting or resetting a staff account would affect admin access: that is done under Users & roles.
    if ($user && $user['role'] !== 'member' && in_array($action, ['reject', 'reset_password', 'delete', 'email_reset'], true)) {
        flash('This is also a staff account. Manage its sign-in under Users & roles.', 'error');
        redirect('admin/members.php?id=' . $id);
    }
    if ($user && $id === (int) $admin['id']) {
        flash('You cannot change or approve your own membership. Ask another approver, such as the Super Administrator.', 'error');
        redirect('admin/members.php?id=' . $id);
    }
    if ($user && $action === 'email_reset') {
        admin_send_reset($user);
        redirect('admin/members.php');
    }
    if ($user) {
        if ($action === 'delete') {
            if ($err = delete_member_account($id)) {
                flash($err, 'error');
                redirect('admin/members.php?id=' . $id);
            }
            flash('Member record deleted. ' . $user['email'] . ' can now register afresh.');
            redirect('admin/members.php');
        }
        if (in_array($action, ['pay_verified', 'pay_rejected'], true)) {
            decide_payment((int) $_POST['payment_id'], substr($action, 4), ($_POST['paid_until'] ?? '') ?: null, trim($_POST['note'] ?? ''));
            flash($action === 'pay_verified' ? 'Payment verified.' : 'Payment rejected.');
        } elseif ($action === 'reset_password') {
            $new = temp_password();
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $id]);
            audit('reset_member_password', $user['email']);
            flash('New temporary password for ' . $user['full_name'] . ': ' . $new . '  (shown once; ask the member to change it after logging in).');
        } elseif ($action === 'revoke') {
            $reason = trim($_POST['reason'] ?? '');
            if ($reason === '') {
                flash('Enter a reason for revoking the card.', 'error');
            } else {
                q("UPDATE member_profiles SET card_status = 'revoked', card_revoked_at = NOW(), card_revoke_reason = ? WHERE user_id = ? AND membership_id IS NOT NULL", [mb_substr($reason, 0, 300), $id]);
                audit('revoke_card', "{$user['email']}: $reason");
                flash('Membership card revoked. The member loses member-only access.');
            }
        } elseif ($action === 'reinstate') {
            q("UPDATE member_profiles SET card_status = 'active', card_revoked_at = NULL, card_revoke_reason = NULL WHERE user_id = ? AND membership_id IS NOT NULL", [$id]);
            audit('reinstate_card', $user['email']);
            flash('Membership card reinstated.');
        } elseif (in_array($action, ['save', 'approve', 'reject'], true)) {
            $cat = isset(CATEGORY_LABELS[$_POST['category'] ?? '']) ? $_POST['category'] : 'ordinary';
            $sub = in_array($_POST['subscription_status'] ?? '', ['unpaid', 'active', 'arrears'], true) ? $_POST['subscription_status'] : 'unpaid';
            $wasChapter = (int) q('SELECT chapter_id FROM member_profiles WHERE user_id = ?', [$id])->fetchColumn();
            q('UPDATE member_profiles SET member_type=?, category=?, subscription_status=?, paid_until=?, chapter_id=?, admin_notes=? WHERE user_id=?', [
                isset(MEMBER_TYPES[$_POST['member_type'] ?? '']) ? $_POST['member_type'] : 'alumni', $cat, $sub, year_end($_POST['paid_until'] ?? null), (int) ($_POST['chapter_id'] ?? 0) ?: null, trim($_POST['admin_notes'] ?? ''), $id,
            ]);
            chapter_sync($id, $wasChapter);
            if ($action === 'approve') {
                $err = approve_member($id, !empty($_POST['waive']));
                $err ? flash($err, 'error') : flash('Member approved: membership ID issued and card activated.');
            } elseif ($action === 'reject') {
                q("UPDATE users SET status = 'rejected' WHERE id = ?", [$id]);
                audit('reject_member', $user['email']);
                flash('Application rejected.');
            } else {
                audit('update_member', "{$user['email']}: category=$cat, subscription=$sub");
                flash('Member updated.');
            }
        }
    }
    redirect('admin/members.php' . ($id ? "?id=$id" : ''));
}

$statusF = $_GET['status'] ?? '';
$cardF = $_GET['card'] ?? '';
$paidF = !empty($_GET['paid']) ? '1' : '';
$search = trim($_GET['q'] ?? '');
$where = MEMBER_ACCOUNTS;
$args = [];
if ($statusF === 'pending') {
    $where .= ' AND ' . AWAITING_MEMBERSHIP;
} elseif (in_array($statusF, ['approved', 'rejected'], true)) {
    $where .= ' AND ' . MEMBER_STATUS . ' = ?';
    $args[] = $statusF;
}
if (in_array($cardF, ['none', 'active', 'revoked'], true)) {
    $where .= ' AND p.card_status = ?';
    $args[] = $cardF;
}
if ($paidF) {
    $where .= ' AND ' . PAID_UP_MEMBERS;
}
if ($search !== '') {
    $where .= ' AND (u.full_name LIKE ? OR u.email LIKE ? OR p.programme LIKE ? OR p.membership_id LIKE ? OR p.member_no = ?)';
    array_push($args, "%$search%", "%$search%", "%$search%", "%$search%", (int) ltrim(preg_replace('/\D/', '', $search), '0'));
}
$base = "FROM users u LEFT JOIN member_profiles p ON p.user_id = u.id WHERE $where";

if (isset($_GET['export'])) {
    $rows = q("SELECT p.member_no, p.membership_id, u.full_name, u.email, u.role, u.status, p.category, p.card_status, p.subscription_status, p.paid_until, p.gender, p.date_of_birth, p.nationality, p.phone, p.address, p.location, p.country, p.college, p.programme, p.qualification_level, p.graduation_year, p.employment_status, p.employer, p.profession, p.interests, p.approved_at, p.member_type, p.staff_joined_on, p.staff_position, p.staff_department, p.staff_no, p.staff_terms, p.staff_status $base ORDER BY p.member_no, u.full_name", $args)->fetchAll();
    audit('export_members', count($rows) . ' records');
    csv_download('guco-members-' . date('Ymd') . '.csv', ['Member no', 'Membership ID', 'Name', 'Email', 'Role', 'Status', 'Category', 'Card', 'Subscription', 'Paid until', 'Gender', 'Date of birth', 'Nationality', 'Phone', 'Address', 'City/district', 'Country', 'College', 'Programme', 'Qualification', 'Graduation year', 'Employment', 'Employer', 'Profession', 'Interests', 'Approved', 'Member type', 'Staff: date joined', 'Staff: position', 'Staff: department', 'Staff no', 'Staff: terms', 'Staff: status'], $rows);
}

if (isset($_GET['id'])) {
    $m = q('SELECT u.*, p.*, c.name AS chapter_name FROM users u LEFT JOIN member_profiles p ON p.user_id = u.id LEFT JOIN chapters c ON c.id = p.chapter_id WHERE u.id = ?', [(int) $_GET['id']])->fetch();
    if (!$m) {
        http_response_code(404);
        exit('Member not found.');
    }
    $pays = q('SELECT * FROM member_payments WHERE user_id = ? ORDER BY created_at DESC', [$m['id']])->fetchAll();
    $card = card_state($m);
    $payBadge = ['pending' => 'warn', 'verified' => '', 'rejected' => 'bad'];
    admin_header('Review member');
    // Label and value rows for the detail cards; empty values are left out.
    $rows = function (array $items): void {
        echo '<dl class="mr-dl">';
        foreach ($items as $label => $value) {
            if (trim((string) $value) !== '') {
                echo '<div><dt>' . e($label) . '</dt><dd>' . nl2br(e(trim((string) $value))) . '</dd></div>';
            }
        }
        echo '</dl>';
    };
    $statusBadge = $m['status'] === 'approved' ? '' : ($m['status'] === 'pending' ? 'warn' : 'bad');
    $verified = (bool) array_filter($pays, fn($x) => $x['status'] === 'verified');
    $waiting = (bool) array_filter($pays, fn($x) => $x['status'] === 'pending');
    // New registrants also get a GUCO number, so "existing member" depends on where the register entry came from.
    $existing = !empty($m['legacy_guco_no']) && !q("SELECT 1 FROM legacy_members WHERE claimed_user_id = ? AND source LIKE 'Website registration%'", [$m['id']])->fetch();
    $duplicate = str_contains((string) ($m['admin_notes'] ?? ''), 'POSSIBLE DUPLICATE');
    $address = implode(', ', array_unique(array_filter(array_map(fn($v) => trim((string) $v, " ,"), [$m['address'], $m['location'], $m['country']]))));
    $checks = [
        [!empty($m['photo']), 'Photo uploaded', 'No photo uploaded'],
        [$verified, 'Payment verified', $waiting ? 'Payment waiting for verification' : 'No payment received yet'],
        [!$duplicate, 'No duplicate flagged', 'Possible duplicate: see the internal notes'],
    ];
    ?>
<p><a href="<?= url('admin/members.php') ?>">&larr; All members</a></p>

<section class="card mr-head">
  <?php if (!empty($m['photo']) && !empty($m['user_id'])): ?>
    <a class="mr-photo" href="<?= e(member_file_url('photo', (int) $m['user_id'])) ?>" target="_blank" rel="noopener" title="Open the full photo"><?= member_avatar($m, 'mr-img') ?></a>
  <?php else: ?>
    <span class="mr-photo"><?= member_avatar($m, 'mr-img') ?></span>
  <?php endif; ?>
  <div class="mr-who">
    <h2><?= e($m['full_name']) ?></h2>
    <p><a href="mailto:<?= e($m['email']) ?>"><?= e($m['email']) ?></a><?php if ($m['phone']): ?> &middot; <a href="tel:<?= e(preg_replace('/[^\d+]/', '', $m['phone'])) ?>"><?= e($m['phone']) ?></a><?php endif; ?></p>
    <div class="mr-badges">
      <span class="badge <?= $statusBadge ?>"><?= e(ucfirst($m['status'])) ?></span>
      <span class="badge"><?= ($m['member_type'] ?? 'alumni') === 'staff' ? 'Staff' : 'Alumni' ?></span>
      <?php if ($m['role'] !== 'member'): ?><span class="badge"><?= e(ROLE_LABELS[$m['role']]) ?></span><?php if ($m['member_no'] && !$m['membership_id']): ?><span class="badge warn">Membership to approve</span><?php endif; ?><?php endif; ?>
      <?php if ($existing): ?><span class="badge">Existing GUCO member</span><?php endif; ?>
      <?php if (!empty($m['pay_later']) && !$pays): ?><span class="badge warn">Will pay later</span><?php endif; ?>
      <?php if ($duplicate): ?><span class="badge bad">Possible duplicate</span><?php endif; ?>
    </div>
  </div>
  <dl class="mr-keys">
    <div><dt>GUCO no.</dt><dd><?= e($m['legacy_guco_no'] ?: '-') ?></dd></div>
    <div><dt>Member no.</dt><dd><?= e($m['member_no'] ? member_no_label($m['member_no']) : '-') ?></dd></div>
    <div><dt>Membership ID</dt><dd><?= e($m['membership_id'] ?: 'Not issued') ?></dd></div>
    <div><dt>Applied</dt><dd><?= e(fmt_date($m['created_at'], 'j M Y')) ?></dd></div>
    <?php if ($m['membership_id']): ?><div><dt>Card</dt><dd><span class="badge <?= $card['state'] === 'valid' ? '' : 'bad' ?>"><?= e($card['label']) ?></span></dd></div><?php endif; ?>
  </dl>
  <?php if ($m['card_status'] === 'revoked'): ?><p class="meta mr-wide">Revoked <?= e(fmt_date($m['card_revoked_at'])) ?>: <?= e($m['card_revoke_reason']) ?></p><?php endif; ?>
</section>

<ul class="mr-checks">
  <?php foreach ($checks as [$ok, $yes, $no]): ?><li class="<?= $ok ? 'ok' : 'todo' ?>"><?= icon($ok ? 'check-circle' : 'alert', 18) ?> <?= e($ok ? $yes : $no) ?></li><?php endforeach; ?>
</ul>

<div class="mr-grid">
  <div class="mr-main">
    <section class="card">
      <h3>Personal</h3>
      <?php $rows([
          'Gender' => GENDER_LABELS[$m['gender']] ?? '',
          'Date of birth' => $m['date_of_birth'] ? fmt_date($m['date_of_birth']) : '',
          'Nationality' => $m['nationality'],
          'Address' => $address,
          'Chapter' => $m['chapter_name'] ?: 'None',
          'Directory consent' => $m['directory_consent'] ? 'Yes' : 'No',
      ]); ?>
    </section>

    <?php if (($m['member_type'] ?? 'alumni') === 'staff'): ?>
    <section class="card">
      <h3>Gulu University staff</h3>
      <?php $rows([
          'Position' => $m['staff_position'],
          'Department' => $m['staff_department'],
          'Date joined' => $m['staff_joined_on'] ? fmt_date($m['staff_joined_on']) . ' (' . max(0, (int) date_diff(date_create($m['staff_joined_on']), date_create('today'))->y) . ' years)' : 'Not given',
          'Terms' => $m['staff_terms'] ? (STAFF_TERMS[$m['staff_terms']] ?? '') : '',
          'Status' => STAFF_STATUS[$m['staff_status']] ?? '',
          'Staff no.' => $m['staff_no'],
      ]); ?>
    </section>
    <?php endif; ?>

    <section class="card">
      <h3>Academic and eligibility</h3>
      <?php $rows([
          'Programme' => $m['programme'],
          'Qualification' => $m['qualification_level'],
          'Faculty / college' => $m['college'],
          'Graduated' => $m['graduation_year'],
          'Registration no.' => $m['student_reg_no'],
          'Basis for eligibility' => $m['eligibility_details'],
      ]); ?>
    </section>

    <section class="card">
      <h3>Employment and interests</h3>
      <?php $rows([
          'Employment' => EMPLOYMENT_LABELS[$m['employment_status']] ?? '',
          'Employer' => $m['employer'],
          'Profession' => $m['profession'],
          'Interests' => $m['interests'] ?: 'None given',
      ]); ?>
    </section>

    <section class="card" id="payments">
      <h3>Payments and proof</h3>
      <?php foreach ($pays as $x): ?>
        <article class="mr-pay">
          <div class="mr-pay-top">
            <strong>UGX <?= e(number_format((float) $x['amount'])) ?></strong>
            <span class="badge <?= $payBadge[$x['status']] ?>"><?= e(ucfirst($x['status'])) ?></span>
            <?php if ($x['proof_file']): ?><a class="btn secondary" href="<?= e(member_file_url('proof', (int) $x['id'])) ?>" target="_blank" rel="noopener">View proof</a><?php else: ?><span class="meta">No proof attached</span><?php endif; ?>
          </div>
          <p class="meta"><?= e(ucfirst($x['purpose'])) ?> &middot; <?= e($x['method']) ?><?= $x['reference'] ? ' &middot; ref. ' . e($x['reference']) : '' ?> &middot; <?= e(fmt_date($x['paid_on'] ?: $x['created_at'])) ?></p>
          <?php if ($x['admin_note']): ?><p class="meta"><?= e($x['admin_note']) ?></p><?php endif; ?>
          <?php if ($x['status'] === 'pending'): ?>
            <form method="post" class="mr-pay-form">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><input type="hidden" name="payment_id" value="<?= (int) $x['id'] ?>">
              <label>Cover paid up to <input type="date" name="paid_until" value="<?= e(default_paid_until($x, $m['category'])) ?>"></label>
              <label>Note <span class="hint">(optional)</span> <input name="note"></label>
              <div class="row-actions"><button name="action" value="pay_verified">Verify</button><button class="danger" name="action" value="pay_rejected">Reject</button></div>
            </form>
          <?php endif; ?>
        </article>
      <?php endforeach; if (!$pays): ?><p class="meta">No payments recorded.</p><?php endif; ?>
    </section>
  </div>

  <div class="mr-side">
    <form method="post" class="stack card">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
      <h3 style="margin:0">Membership decision</h3>
      <div class="mr-two">
        <label>Membership category
          <select name="category"><?php foreach (CATEGORY_LABELS as $k => $l): ?><option value="<?= $k ?>"<?= $m['category'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label>Member type
          <select name="member_type"><?php foreach (MEMBER_TYPES as $k => $l): ?><option value="<?= $k ?>"<?= ($m['member_type'] ?? 'alumni') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label>Subscription status
          <select name="subscription_status"><?php foreach (['unpaid' => 'Unpaid / awaiting confirmation', 'active' => 'Active (paid up)', 'arrears' => 'In arrears'] as $k => $l): ?><option value="<?= $k ?>"<?= $m['subscription_status'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
        <label>Paid up to <input type="date" name="paid_until" value="<?= e($m['paid_until']) ?>"></label>
      </div>
      <p class="meta" style="margin:0">Subscriptions end on 31 December: any date is saved as 31 December of that year. Leave "Paid up to" blank for lifetime categories.<?= $m['membership_id'] ? ' The issued ID keeps its original category code.' : '' ?></p>
      <label>Chapter <select name="chapter_id"><?php foreach ($chapters as $k => $l): ?><option value="<?= e($k) ?>"<?= (string) $m['chapter_id'] === (string) $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
      <label>Internal notes <span class="hint">(never shown to the member)</span><textarea name="admin_notes" rows="3"><?= e($m['admin_notes']) ?></textarea></label>
      <?php $ownRecord = (int) $m['id'] === (int) $admin['id']; ?>
      <?php if ($ownRecord): ?>
        <p class="notice">This is your own membership. Another approver, such as the Super Administrator, must approve or change it.</p>
      <?php elseif (!$m['membership_id']): ?>
        <label class="check"><input type="checkbox" name="waive"> Approve without a verified payment (waiver, e.g. honorary invitation)</label>
        <button class="mr-approve" name="action" value="approve">Approve &amp; issue ID</button>
        <p class="meta" style="margin:0">Issues the membership ID, activates the card and emails the member.</p>
      <?php endif; ?>
      <div class="row-actions"<?= $ownRecord ? ' hidden style="display:none"' : '' ?>>
        <button class="secondary" name="action" value="save">Save changes</button>
        <?php if ($m['role'] === 'member'): ?><button class="secondary" name="action" value="reset_password" onclick="return confirm('Generate a new temporary password for this member?')">Set temporary password</button><?php endif; ?>
      </div>
      <?php if ($m['role'] !== 'member'): ?><p class="meta" style="margin:0">Also a staff account: password and access are managed under the Admins &amp; staff tab (Users &amp; roles).</p><?php else: ?>
      <div class="mr-danger">
        <?php if ($m['status'] !== 'rejected'): ?><button class="danger" name="action" value="reject" onclick="return confirm('Reject this application?')">Reject application</button><?php endif; ?>
        <?php if ((int) $m['id'] !== (int) $admin['id']): ?><button class="danger" name="action" value="delete" onclick="return confirm('Permanently delete this account, profile, payments and uploaded files? This cannot be undone. The person will be able to register afresh.')">Delete &amp; allow fresh registration</button><?php endif; ?>
      </div>
      <?php endif; ?>
    </form>

    <?php if ($m['membership_id']): ?>
    <form method="post" class="stack card">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
      <h3 style="margin:0">Membership card</h3>
      <?php if ($m['card_status'] === 'revoked'): ?>
        <p>This card is <strong>revoked</strong>. The member cannot use member-only features and verification shows the card as revoked.</p>
        <button name="action" value="reinstate">Reinstate card</button>
      <?php else: ?>
        <label>Reason for revoking <textarea name="reason" rows="2" placeholder="Required, e.g. disciplinary decision, fraudulent payment"></textarea></label>
        <button class="danger" name="action" value="revoke" onclick="return confirm('Revoke this membership card?')">Revoke card</button>
      <?php endif; ?>
    </form>
    <?php endif; ?>
  </div>
</div>
    <?php
    admin_footer();
    exit;
}

$rows = q("SELECT u.id, u.full_name, u.email, u.role, u.status, u.created_at, p.member_no, p.membership_id, p.category, p.card_status, p.subscription_status, p.paid_until, p.approved_at, p.graduation_year, p.member_type, p.pay_later, p.admin_notes, p.legacy_guco_no,
    (SELECT COUNT(*) FROM member_payments mp WHERE mp.user_id = u.id AND mp.status = 'pending') AS pending_pay $base
    ORDER BY FIELD(u.status,'pending','approved','rejected'), u.created_at DESC", $args)->fetchAll();
admin_header('Members & applications');
account_tabs('members');
?>
<form method="get" class="filters">
  <label>Search <input type="search" name="q" value="<?= e($search) ?>" placeholder="Name, email, ID or member no."></label>
  <label>Application <select name="status"><option value="">All</option><?php foreach (['pending', 'approved', 'rejected'] as $s): ?><option<?= $s === $statusF ? ' selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></label>
  <label>Card <select name="card"><option value="">All</option><?php foreach (['none' => 'Not issued', 'active' => 'Active', 'revoked' => 'Revoked'] as $k => $l): ?><option value="<?= $k ?>"<?= $k === $cardF ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
  <label>Payment <select name="paid"><option value="">All</option><option value="1"<?= $paidF ? ' selected' : '' ?>>Fully paid up</option></select></label>
  <button>Filter</button>
  <a class="btn secondary" href="?<?= e(http_build_query(array_filter(['q' => $search, 'status' => $statusF, 'card' => $cardF, 'paid' => $paidF]) + ['export' => 1])) ?>">Export CSV</a>
  <a class="btn" href="member_add.php">+ Add member</a>
</form>
<div class="table-wrap"><table>
  <tr><th>No.</th><th>Name</th><th>Membership ID</th><th>Category</th><th>Application</th><th>Card</th><th>Subscription</th><th></th></tr>
  <?php foreach ($rows as $r): $cs = card_state($r + ['status' => $r['status']]); ?>
  <tr>
    <td><?= e(member_no_label($r['member_no'])) ?></td>
    <td><?= e($r['full_name']) ?><?= str_contains((string) ($r['admin_notes'] ?? ''), 'POSSIBLE DUPLICATE') ? ' <span class="badge bad" title="The applicant says they are new, but similar records exist. Check the notes before approving.">Possible duplicate</span>' : '' ?><?= $r['role'] !== 'member' ? ' <span class="badge">' . e(ROLE_LABELS[$r['role']]) . '</span>' : '' ?><?= ($r['member_type'] ?? '') === 'staff' ? ' <span class="badge">Staff</span>' : '' ?><br><span class="meta"><?= e($r['email']) ?></span></td>
    <td class="mono"><?= e($r['membership_id']) ?></td><td><?= e(CATEGORY_LABELS[$r['category']] ?? '') ?></td>
    <td><span class="badge <?= $r['status'] === 'approved' ? '' : ($r['status'] === 'pending' ? 'warn' : 'bad') ?>"><?= e($r['status']) ?></span>
      <?= $r['pending_pay'] ? '<br><span class="badge warn">payment to verify</span>' : '' ?>
      <?= $r['pay_later'] && !$r['pending_pay'] && $r['status'] === 'pending' ? '<br><span class="badge warn">will pay later</span>' : '' ?></td>
    <td><?= $cs['state'] === 'none' ? '<span class="meta">-</span>' : '<span class="badge ' . ($cs['state'] === 'valid' ? '' : 'bad') . '">' . e($cs['label']) . '</span>' ?></td>
    <td><?= e($r['subscription_status']) ?></td>
    <td><div class="row-actions">
      <a class="btn secondary" href="?id=<?= (int) $r['id'] ?>">Review</a>
      <?php if ($r['role'] === 'member' && email_codes_ready()): ?>
        <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="secondary" name="action" value="email_reset" onclick="return confirm('Email a password reset code to this person?')">Reset password</button></form>
      <?php endif; ?>
    </div></td>
  </tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="8">No members found.</td></tr><?php endif; ?>
</table></div>
<?php admin_footer(); ?>
