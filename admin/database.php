<?php
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/migrate.php';
$admin = require_perm('settings');
if ($admin['role'] !== 'super_admin') {
    http_response_code(403);
    exit('Only the Super Administrator can update the database.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    // Only files that are really pending can be named, and they run in their numbered order.
    $chosen = array_intersect_key(migrations_pending(db()), array_flip((array) ($_POST['names'] ?? [])));
    if (!$chosen) {
        flash('Tick at least one update first.', 'error');
    } elseif ($action === 'apply') {
        $applied = [];
        try {
            foreach ($chosen as $name => $path) {
                migration_apply(db(), $name, $path);
                $applied[] = $name;
            }
            flash(count($applied) . ' database update(s) applied.');
        } catch (Throwable $e) {
            flash('Stopped at ' . $name . ': ' . $e->getMessage() . ' (' . count($applied) . ' applied before it). If this change is already in the database, tick it and choose "Mark as already done".', 'error');
        }
        if ($applied) {
            audit('database_update', implode(', ', $applied));
        }
    } elseif ($action === 'mark') {
        foreach (array_keys($chosen) as $name) {
            migration_record(db(), $name);
        }
        audit('database_update_marked', implode(', ', array_keys($chosen)));
        flash(count($chosen) . ' update(s) marked as already done. Nothing in the database was changed.');
    }
    redirect('admin/database.php');
}

$done = migrations_done(db());
$pending = migrations_pending(db());
// With no history at all, the database was probably set up by importing a copy: nothing is ticked, to avoid running everything twice.
$noHistory = !$done;
admin_header('Database updates');
?>
<p class="meta">When the website gets new features, the database sometimes needs a matching change. Those changes are listed here.</p>

<?php if (!$pending): ?>
  <div class="card"><strong>The database is up to date.</strong><br><span class="meta"><?= count($done) ?> update(s) recorded. Nothing to do.</span></div>
<?php else: ?>
  <div class="notice"><strong>Before you update:</strong> <a href="backup.php">download a backup</a>. If you already ran a file by hand in phpMyAdmin, tick it and choose <em>Mark as already done</em>, because running a content update again can overwrite later edits.</div>
  <?php if ($noHistory): ?><div class="flash error">No update history was found. If this database already works with the site, mark the old updates as already done and apply only the new ones.</div><?php endif; ?>
  <form method="post" class="card">
    <?= csrf_field() ?>
    <div class="table-wrap"><table>
      <tr><th></th><th>Update</th><th>What it does</th></tr>
      <?php foreach ($pending as $name => $path): ?>
        <tr>
          <td><input type="checkbox" name="names[]" value="<?= e($name) ?>" id="m-<?= e($name) ?>"<?= $noHistory ? '' : ' checked' ?>></td>
          <td><label for="m-<?= e($name) ?>" class="mono"><?= e($name) ?></label></td>
          <td><?= e(migration_summary($path)) ?></td>
        </tr>
      <?php endforeach; ?>
    </table></div>
    <div class="row-actions" style="margin-top:14px">
      <button name="action" value="apply" onclick="return confirm('Apply the ticked updates to the database now?')">Update database</button>
      <button class="secondary" name="action" value="mark" onclick="return confirm('Mark the ticked updates as already done, without running them?')">Mark as already done</button>
    </div>
  </form>
<?php endif; ?>
<?php admin_footer(); ?>
