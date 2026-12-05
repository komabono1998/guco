<?php
require_once __DIR__ . '/../includes/admin.php';
$admin = require_perm('users');
// Only a Super Administrator may grant or change the Super Administrator role.
$isSuper = $admin['role'] === 'super_admin';
$roleOptions = array_filter(ROLE_LABELS, fn($k) => $isSuper || $k !== 'super_admin', ARRAY_FILTER_USE_KEY);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (isset($_POST['create'])) {
        $name = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        // An existing member is picked from a list instead of typing the email.
        if (!empty($_POST['member_id'])) {
            $email = (string) q("SELECT email FROM users WHERE id = ? AND role = 'member'", [(int) $_POST['member_id']])->fetchColumn();
        }
        $role = $_POST['role'] ?? '';
        $have = q('SELECT * FROM users WHERE email = ?', [$email])->fetch();
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !isset($roleOptions[$role])) {
            flash('Enter a valid email and choose a role.', 'error');
        } elseif ($have) {
            // The person already has an account (for example as a member): the same account gets the staff role.
            if ($role === 'member' || $have['role'] !== 'member') {
                flash("$email already has an account as " . ROLE_LABELS[$have['role']] . '. Change the role in the table below.', 'error');
            } elseif ($have['status'] === 'rejected') {
                flash("$email has a rejected application. Set its status in the table below first.", 'error');
            } elseif (needs_email_code($have)) {
                // Otherwise someone who registered with another person's address would receive that person's role.
                flash("$email has not confirmed the email address yet. Ask them to log in and enter the code, then try again.", 'error');
            } else {
                q('UPDATE users SET role = ? WHERE id = ?', [$role, $have['id']]);
                audit('update_user', "$email: member given role=$role");
                flash($have['full_name'] . ' is now ' . ROLE_LABELS[$role] . ' and stays a member. They sign in with the password they already have.'
                    . ($have['status'] === 'pending' ? ' Staff access starts once their membership application is approved.' : ''));
            }
        } elseif ($name === '' || strlen($_POST['password'] ?? '') < 8) {
            flash('A new account needs a name and a temporary password of at least 8 characters.', 'error');
        } else {
            q("INSERT INTO users (full_name, email, password_hash, role, status) VALUES (?,?,?,?,'approved')", [$name, $email, password_hash($_POST['password'], PASSWORD_DEFAULT), $role]);
            q('INSERT INTO member_profiles (user_id) VALUES (?)', [db()->lastInsertId()]);
            audit('create_user', "$email as $role");
            flash('Account created. Ask the user to change the password after first login.');
        }
    } else {
        $id = (int) ($_POST['id'] ?? 0);
        $u = q('SELECT * FROM users WHERE id = ?', [$id])->fetch();
        if (isset($_POST['reset_password'])) {
            if ($u && $id !== (int) $admin['id'] && ($isSuper || $u['role'] !== 'super_admin')) {
                admin_send_reset($u);
            }
        } elseif ($u && $id !== (int) $admin['id'] && isset($roleOptions[$_POST['role'] ?? '']) && ($isSuper || $u['role'] !== 'super_admin')) {
            $status = in_array($_POST['status'] ?? '', ['pending', 'approved', 'rejected'], true) ? $_POST['status'] : $u['status'];
            q('UPDATE users SET role = ?, status = ? WHERE id = ?', [$_POST['role'], $status, $id]);
            audit('update_user', "{$u['email']}: role={$_POST['role']}, status=$status");
            flash('User updated.');
        }
    }
    redirect('admin/users.php' . (isset($_POST['create']) && ($_SESSION['flash'][1] ?? '') === 'error' ? '?add=1' : ''));
}
$rows = q("SELECT u.id, u.full_name, u.email, u.role, u.status, p.member_no, p.membership_id FROM users u
    LEFT JOIN member_profiles p ON p.user_id = u.id WHERE u.role <> 'member' ORDER BY u.full_name")->fetchAll();
// "Member" is not a role to create here; on an existing row it takes the admin role away.
$staffRoles = array_diff_key($roleOptions, ['member' => 0]);
$seesMembers = can('members');
// Adding an admin has its own screen, apart from adding a member (Members tab).
if (isset($_GET['add'])):
    $candidates = q("SELECT id, full_name, email FROM users WHERE role = 'member' AND status <> 'rejected' ORDER BY full_name")->fetchAll();
    admin_header('Add an admin', 'Admin and staff roles are given here. To add a member without an admin role, use the Members tab.');
    account_tabs('admins');
?>
<p><a href="<?= url('admin/users.php') ?>">&larr; All admins &amp; staff</a></p>
<h2>Option 1: make an existing member an admin</h2>
<p class="meta">They keep their membership and password, and appear on both tabs.</p>
<?php if ($candidates): ?>
<form method="post" class="stack">
  <?= csrf_field() ?><input type="hidden" name="create" value="1">
  <div class="cols">
    <label>Member <select name="member_id" required><option value="">Choose a member</option><?php foreach ($candidates as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['full_name'] . ' (' . $c['email'] . ')') ?></option><?php endforeach; ?></select></label>
    <label>Admin role <select name="role" required><option value="">Choose a role</option><?php foreach ($staffRoles as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
  </div>
  <button>Give admin role</button>
</form>
<?php else: ?><p class="meta">There are no member accounts without an admin role yet.</p><?php endif; ?>
<h2>Option 2: new admin account, for someone with no account</h2>
<form method="post" class="stack">
  <?= csrf_field() ?><input type="hidden" name="create" value="1">
  <div class="cols">
    <label>Full name <input name="full_name" required></label>
    <label>Email <input type="email" name="email" required></label>
  </div>
  <div class="cols">
    <label>Temporary password <span class="hint">(at least 8 characters)</span> <input type="text" name="password" required minlength="8"></label>
    <label>Admin role <select name="role" required><option value="">Choose a role</option><?php foreach ($staffRoles as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
  </div>
  <button>Create admin account</button>
</form>
<?php
    admin_footer();
    exit;
endif;
admin_header('Users & roles');
account_tabs('admins');
?>
<p class="row-actions"><a class="btn" href="<?= url('admin/users.php?add=1') ?>">+ Add admin</a></p>
<h2>Admins &amp; staff</h2>
<?php if (!email_codes_ready()): ?><p class="flash error">Password reset buttons appear after <a href="database.php">Database updates</a> has run.</p>
<?php else: ?><p class="meta">Reset password emails the person a 6-digit code so they can choose a new password. You never see it.</p><?php endif; ?>
<div class="table-wrap"><table>
  <tr><th>Name</th><th>Role</th><th>Status</th><th>Membership</th><th></th></tr>
  <?php foreach ($rows as $r): $mine = (int) $r['id'] === (int) $admin['id']; ?>
  <tr>
    <td><form method="post" id="u<?= (int) $r['id'] ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"></form><?= e($r['full_name']) ?><br><span class="meta"><?= e($r['email']) ?></span></td>
    <?php if ($mine): ?>
      <td><?= e(ROLE_LABELS[$r['role']]) ?> (you)</td><td><?= e($r['status']) ?></td>
    <?php else: ?>
      <td><select name="role" aria-label="Role" form="u<?= (int) $r['id'] ?>"><?php foreach (($isSuper || $r['role'] !== 'super_admin' ? $roleOptions : ROLE_LABELS) as $k => $l): ?><option value="<?= $k ?>"<?= $r['role'] === $k ? ' selected' : '' ?>><?= e($k === 'member' ? 'Member only (remove admin access)' : $l) ?></option><?php endforeach; ?></select></td>
      <td><select name="status" aria-label="Status" form="u<?= (int) $r['id'] ?>"><?php foreach (['pending', 'approved', 'rejected'] as $s): ?><option<?= $r['status'] === $s ? ' selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></td>
    <?php endif; ?>
    <td>
      <?php if ($r['membership_id']): ?><span class="mono"><?= e($r['membership_id']) ?></span>
      <?php elseif ($r['member_no']): ?><span class="badge warn">Awaiting approval</span>
      <?php else: ?><span class="meta">Not a member</span><?php endif; ?>
      <?php if ($seesMembers): ?><br><a class="meta" href="<?= $r['member_no'] || $r['membership_id'] ? 'members.php?id=' . (int) $r['id'] : 'member_add.php?user=' . (int) $r['id'] ?>"><?= $r['member_no'] || $r['membership_id'] ? 'Open membership' : 'Add membership' ?></a><?php endif; ?>
    </td>
    <td><?php if (!$mine): ?><div class="row-actions">
      <button class="secondary" form="u<?= (int) $r['id'] ?>">Save</button>
      <?php if (email_codes_ready() && ($isSuper || $r['role'] !== 'super_admin')): ?>
        <button class="secondary" form="u<?= (int) $r['id'] ?>" name="reset_password" value="1" onclick="return confirm('Email a password reset code to this person?')">Reset password</button>
      <?php endif; ?>
    </div><?php endif; ?></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php admin_footer(); ?>
