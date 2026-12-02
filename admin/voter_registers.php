<?php
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/voter_register.php';
$admin = require_perm('members');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && voter_ready()) {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $year = (int) ($_POST['year'] ?? 0);
    $validYear = $year >= 2015 && $year <= (int) date('Y') + 1;
    $asAt = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['as_at'] ?? '')) ? $_POST['as_at'] : date('Y-m-d');
    if ($action === 'delete') {
        $reg = q('SELECT * FROM voter_registers WHERE id = ?', [(int) ($_POST['id'] ?? 0)])->fetch();
        if ($reg) {
            q('DELETE FROM voter_registers WHERE id = ?', [$reg['id']]);
            audit('delete_voter_register', $reg['title']);
            flash($reg['title'] . ' was deleted.');
        }
    } elseif (!$validYear) {
        flash('Choose a year between 2015 and ' . ((int) date('Y') + 1) . '.', 'error');
    } elseif ($action === 'upload') {
        $file = $_FILES['csv'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024) {
            flash('Choose a CSV file of up to 2 MB.', 'error');
        } else {
            [$entries, $error] = voter_read_csv($file['tmp_name']);
            if ($error) {
                flash($error, 'error');
            } else {
                $kind = isset(VOTER_KINDS[$_POST['kind'] ?? '']) ? $_POST['kind'] : 'voters';
                voter_save($year, $kind, $asAt, 'Loaded from the issued list', $entries, (int) $admin['id']);
                audit('upload_voter_register', VOTER_KINDS[$kind] . ' ' . $year . ', ' . count($entries) . ' names');
                flash(VOTER_KINDS[$kind] . ' ' . $year . ' saved with ' . count($entries) . ' names.');
            }
        }
    } elseif ($action === 'freeze') {
        $basis = isset(VOTER_BASES[$_POST['basis'] ?? '']) ? $_POST['basis'] : 'paid';
        $entries = voter_from_current($year, $basis);
        if (!$entries) {
            flash('Nobody in the records meets that rule for ' . $year . ', so nothing was saved.', 'error');
        } else {
            voter_save($year, 'voters', date('Y-m-d'), VOTER_BASES[$basis], $entries, (int) $admin['id']);
            audit('freeze_voter_register', $year . ', ' . count($entries) . ' names, rule: ' . $basis);
            flash('Voters register ' . $year . ' saved with ' . count($entries) . ' names.');
        }
    }
    redirect('admin/voter_registers.php');
}

$year = (int) date('Y');
$registers = voter_registers();
admin_header('Voters registers', 'Keep each year\'s register exactly as it was issued');
?>
<p><a href="report_centre.php">&larr; Report centre</a></p>
<?php if (!voter_ready()): ?>
  <p class="flash error">Run the database update first. <a href="database.php">Open Database updates</a>.</p>
<?php else: ?>
<div class="table-wrap"><table>
  <tr><th>Register</th><th>Names</th><th>As at</th><th>How it was made</th><th></th></tr>
  <?php foreach ($registers as $r): ?>
    <tr>
      <td><strong><?= e($r['title']) ?></strong></td>
      <td><?= (int) $r['entries'] ?></td>
      <td><?= e(fmt_date($r['as_at'])) ?></td>
      <td><?= e($r['basis']) ?></td>
      <td><div class="row-actions">
        <a class="btn secondary" href="report_centre.php?r=register-<?= (int) $r['id'] ?>">Open</a>
        <form method="post" onsubmit="return confirm('Delete this saved register?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="danger" name="action" value="delete">Delete</button></form>
      </div></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$registers): ?><tr><td colspan="5">No registers saved yet. Load the 2024 and 2025 lists below.</td></tr><?php endif; ?>
</table></div>

<div class="rc-two">
  <form method="post" enctype="multipart/form-data" class="card stack">
    <?= csrf_field() ?>
    <h3 style="margin:0">Load a past register (CSV)</h3>
    <label>Year <input type="number" name="year" min="2015" max="<?= $year + 1 ?>" value="<?= $year - 1 ?>" required></label>
    <label>List <select name="kind"><?php foreach (VOTER_KINDS as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
    <label>Date of the register <input type="date" name="as_at" required></label>
    <label>CSV file <input type="file" name="csv" accept=".csv,text/csv" required></label>
    <p class="meta">Needs the columns <code>guco_no</code> and <code>full_name</code>. It may also have title, sex, designation, course, faculty, graduation_series, student_reg_no and phone. Loading the same year and list again replaces it. Member records are not changed.</p>
    <button name="action" value="upload">Save register</button>
  </form>

  <form method="post" class="card stack">
    <?= csrf_field() ?>
    <h3 style="margin:0">Save the <?= $year ?> register from current records</h3>
    <input type="hidden" name="year" value="<?= $year ?>">
    <label>Who is included
      <select name="basis"><?php foreach (VOTER_BASES_SHORT as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?> (<?= count(voter_from_current($year, $k)) ?> now)</option><?php endforeach; ?></select></label>
    <ul class="meta"><?php foreach (VOTER_BASES as $k => $l): ?><li><strong><?= e(VOTER_BASES_SHORT[$k]) ?>:</strong> <?= e(lcfirst(str_replace('Paid-up members: ', '', $l))) ?></li><?php endforeach; ?></ul>
    <p class="meta">Pending and rejected applications are never included. Check the rule against the Constitution and the electoral guidelines before issuing the register. Saving again replaces the saved <?= $year ?> register.</p>
    <button name="action" value="freeze" onclick="return confirm('Save the <?= $year ?> voters register as it stands today?')">Save <?= $year ?> register</button>
  </form>
</div>
<?php endif;
admin_footer(); ?>
