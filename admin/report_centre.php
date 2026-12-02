<?php
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/report_centre.php';
$admin = require_perm('report_centre');

$catalogue = rc_can(rc_catalogue());
$key = (string) ($_GET['r'] ?? '');
$report = null;
if ($key !== '') {
    if (!isset($catalogue[$key])) {
        http_response_code(403);
        exit('This report does not exist or you do not have access to it.');
    }
    $report = rc_build($key, $_GET);
}

$format = $_GET['export'] ?? '';
if ($report && in_array($format, ['csv', 'xlsx', 'docx', 'pdf'], true)) {
    $count = count($report['rows']);
    audit('export_report', $report['title'] . ', ' . strtoupper($format) . ', ' . $count . ' rows' . ($report['desc'] ? ' (' . implode('; ', $report['desc']) . ')' : ''));
    $subtitle = implode(' | ', array_filter([$count . ($count === 1 ? ' record' : ' records'), implode(' | ', $report['desc']) ?: 'All records', $report['totals']]));
    member_report_send($format, $report['title'], $report['head'], $report['rows'], $subtitle,
        ['by' => $admin['full_name'], 'signoff' => $report['signoff'], 'file' => trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($report['title'])), '-')]);
}

admin_header($report ? $report['title'] : 'Report centre', $report ? $catalogue[$key][2] : 'Preview any report, then export it on GUCO headed paper');

if (!$report): ?>
  <?php if (!voter_ready()): ?><p class="flash error">The voters registers need a database update first. <a href="database.php">Open Database updates</a>.</p><?php endif; ?>
  <?php if (can('member_lists')): ?>
  <p class="row-actions">
    <?php if (can('members')): ?><a class="btn" href="voter_registers.php">Load or save a voters register</a><?php endif; ?>
    <a class="btn secondary" href="member_reports.php">Build a custom members report</a>
  </p>
  <?php endif;
  $groups = [];
  foreach ($catalogue as $k => $c) {
      $groups[$c[0]][$k] = $c;
  }
  foreach ($groups as $group => $items): ?>
    <h2 class="rc-h"><?= e($group) ?></h2>
    <div class="rc-grid">
      <?php foreach ($items as $k => [, $title, $about]): ?>
        <a class="card rc-card" href="report_centre.php?r=<?= e(urlencode($k)) ?>"><span class="ic"><?= icon('file', 20) ?></span><span><strong><?= e($title) ?></strong><small><?= e($about) ?></small></span></a>
      <?php endforeach; ?>
    </div>
  <?php endforeach;
  if (!$catalogue): ?><p>Your role has no reports to export.</p><?php endif;
else:
    $shown = array_slice($report['rows'], 0, 200);
    $all = $report['filters'] + ($report['extra'] ?? []);
?>
  <p><a href="report_centre.php">&larr; All reports</a></p>
  <form method="get" class="card stack wide">
    <input type="hidden" name="r" value="<?= e($key) ?>">
    <div class="rc-filters">
      <?php foreach ($all as $k => [$label, $options]): ?>
        <label><?= e($label) ?>
          <?php if (is_array($options)): ?>
            <select name="<?= e($k) ?>"><?php if ($k !== 'basis'): ?><option value="">Any</option><?php endif; ?>
              <?php foreach ($options as $v => $text): ?><option value="<?= e((string) $v) ?>"<?= (string) ($_GET[$k] ?? ($k === 'basis' ? 'paid' : '')) === (string) $v ? ' selected' : '' ?>><?= e((string) $text) ?></option><?php endforeach; ?></select>
          <?php else: ?>
            <input type="<?= e($options) ?>" name="<?= e($k) ?>" value="<?= e($_GET[$k] ?? '') ?>">
          <?php endif; ?>
        </label>
      <?php endforeach; ?>
      <?php if (!empty($report['register']) || isset($report['filters']['sex'])): ?>
        <label>Sort by <select name="sort"><option value="">GUCO number</option><option value="name"<?= ($_GET['sort'] ?? '') === 'name' ? ' selected' : '' ?>>Name</option></select></label>
      <?php endif; ?>
    </div>
    <?php if (!empty($report['register'])): ?><label class="check"><input type="checkbox" name="sign" value="1"<?= !empty($_GET['sign']) ? ' checked' : '' ?>> Voting-day copy with a signature column</label><?php endif; ?>
    <div class="row-actions">
      <button>Apply filters</button>
      <a class="btn secondary" href="report_centre.php?r=<?= e(urlencode($key)) ?>">Clear</a>
      <span style="flex:1"></span>
      <span class="meta">Export <?= count($report['rows']) ?> rows as</span>
      <button class="secondary" name="export" value="pdf">PDF</button>
      <button class="secondary" name="export" value="docx">Word</button>
      <button class="secondary" name="export" value="xlsx">Excel</button>
      <button class="secondary" name="export" value="csv">CSV</button>
    </div>
  </form>
  <?php if ($report['totals']): ?><p><strong><?= e($report['totals']) ?></strong></p><?php endif; ?>
  <?php if ($report['desc']): ?><p class="meta"><?= e(implode(' · ', $report['desc'])) ?></p><?php endif; ?>
  <div class="table-wrap"><table>
    <tr><?php foreach ($report['head'] as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr>
    <?php foreach ($shown as $r): ?><tr><?php foreach ($r as $v): ?><td><?= e($v) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
    <?php if (!$report['rows']): ?><tr><td colspan="<?= count($report['head']) ?>">No records match these filters.</td></tr><?php endif; ?>
  </table></div>
  <?php if (count($report['rows']) > count($shown)): ?><p class="meta">Showing the first <?= count($shown) ?> of <?= count($report['rows']) ?>. Exports include all of them.</p><?php endif; ?>
  <p class="meta">PDF and Word carry the headed paper, footer and watermark. Excel has the heading and a printed header and footer but no watermark; CSV is plain data. Exports contain personal data: keep them private.</p>
<?php endif;
admin_footer(); ?>
