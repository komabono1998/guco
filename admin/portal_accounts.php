<?php
require_once __DIR__ . '/../includes/admin.php';
require_perm('members');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    $who = q('SELECT email FROM users WHERE id = ?', [(int) ($_POST['id'] ?? 0)])->fetchColumn();
    $err = delete_member_account((int) ($_POST['id'] ?? 0));
    $err ? flash($err, 'error') : flash('Member record deleted. ' . $who . ' can now register afresh.');
    redirect('admin/portal_accounts.php');
}

// Everyone who already has a Member Portal account, i.e. can sign in with their email and password.
$status = in_array($_GET['status'] ?? '', ['approved', 'pending', 'rejected'], true) ? $_GET['status'] : '';
$search = trim($_GET['q'] ?? '');
$where = MEMBER_ACCOUNTS;
$args = [];
if ($search !== '') {
    $where .= ' AND (u.full_name LIKE ? OR u.email LIKE ? OR p.phone LIKE ? OR p.membership_id LIKE ? OR l.guco_no LIKE ?)';
    array_push($args, "%$search%", "%$search%", "%$search%", "%$search%", "%$search%");
}
$from = "FROM users u LEFT JOIN member_profiles p ON p.user_id = u.id LEFT JOIN legacy_members l ON l.claimed_user_id = u.id WHERE $where";
$counts = q('SELECT ' . MEMBER_STATUS . " s, COUNT(DISTINCT u.id) $from GROUP BY s", $args)->fetchAll(PDO::FETCH_KEY_PAIR);
if ($status !== '') {
    $from .= ' AND ' . MEMBER_STATUS . ' = ?';
    $args[] = $status;
}
$total = $status !== '' ? (int) ($counts[$status] ?? 0) : array_sum($counts);
$per = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));
$rows = q("SELECT u.id, u.full_name, u.email, u.role, " . MEMBER_STATUS . " AS status, u.created_at, p.member_no, p.membership_id, p.category, p.phone, p.legacy_guco_no, MAX(l.guco_no) AS guco_no,
        (SELECT m.status FROM mail_log m WHERE m.to_email = u.email AND m.context = 'welcome' ORDER BY m.id DESC LIMIT 1) AS welcome
    $from GROUP BY u.id ORDER BY u.created_at DESC, u.id DESC LIMIT $per OFFSET " . ($page - 1) * $per, $args)->fetchAll();

$tab = fn(string $key, string $label, int $n) => '<a class="btn ' . ($status === $key ? '' : 'secondary') . '" href="?' . e(http_build_query(array_filter(['status' => $key, 'q' => $search]))) . '">' . e($label) . ' (' . $n . ')</a>';
admin_header('Portal accounts');
?>
<p class="meta">Members who already have a Member Portal account and can sign in with their email address and password.</p>
<div class="row-actions" style="margin-bottom:14px">
  <?= $tab('', 'All', array_sum($counts)) ?>
  <?= $tab('approved', 'Approved', (int) ($counts['approved'] ?? 0)) ?>
  <?= $tab('pending', 'Pending', (int) ($counts['pending'] ?? 0)) ?>
  <?= $tab('rejected', 'Rejected', (int) ($counts['rejected'] ?? 0)) ?>
</div>
<form method="get" class="filters">
  <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
  <label>Search <input type="search" name="q" value="<?= e($search) ?>" placeholder="Name, email, phone, GUCO no. or Membership ID"></label>
  <button>Search</button>
</form>
<div class="table-wrap"><table>
  <tr><th>Member</th><th>GUCO no.</th><th>Membership ID</th><th>Category</th><th>Account opened</th><th>Application</th><th>Welcome email</th><th></th></tr>
  <?php foreach ($rows as $r): $guco = $r['legacy_guco_no'] ?: $r['guco_no']; ?>
    <tr>
      <td><strong><?= e($r['full_name']) ?></strong><br><span class="meta"><?= e($r['email']) ?><?= $r['phone'] ? ' &middot; ' . e($r['phone']) : '' ?></span></td>
      <td class="mono"><?= e($guco ?: '-') ?></td>
      <td class="mono"><?= e($r['membership_id'] ?: '-') ?></td>
      <td><?= e(CATEGORY_LABELS[$r['category']] ?? '') ?></td>
      <td><?= e(fmt_date($r['created_at'], 'j M Y')) ?></td>
      <td><span class="badge <?= $r['status'] === 'approved' ? '' : ($r['status'] === 'pending' ? 'warn' : 'bad') ?>"><?= e($r['status']) ?></span></td>
      <td><?= $r['welcome'] ? '<span class="badge ' . ($r['welcome'] === 'sent' ? '' : 'bad') . '">' . e($r['welcome']) . '</span>' : '<span class="meta">none</span>' ?></td>
      <td><div class="row-actions"><a class="btn secondary" href="members.php?id=<?= (int) $r['id'] ?>">Open</a>
        <?php if ($r['role'] === 'member'): ?><form method="post" onsubmit="return confirm(this.dataset.ask)" data-ask="Permanently delete the record of <?= e($r['full_name']) ?> (<?= e($r['email']) ?>), including payments and uploaded files? This cannot be undone. They will be able to register afresh.">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="danger" name="action" value="delete">Delete</button></form><?php else: ?><span class="badge"><?= e(ROLE_LABELS[$r['role']]) ?></span><?php endif; ?></div></td>
    </tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="8">No portal accounts found.</td></tr><?php endif; ?>
</table></div>
<?= pagination($total, $per, $page, http_build_query(array_filter(['status' => $status, 'q' => $search]))) ?>
<?php admin_footer(); ?>
