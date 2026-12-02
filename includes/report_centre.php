<?php
/**
 * Report centre: the catalogue of reports an admin can preview and export. Each report names the permission it needs,
 * the filters it offers and builds [headings, rows, filter descriptions] from the query string.
 */
require_once __DIR__ . '/voter_register.php';

const RC_TYPES = ['alumni_any' => 'Alumni (including staff who are alumni)', 'staff_any' => 'Staff (including alumni who are staff)', 'alumnus' => 'Alumni only', 'staff' => 'Staff only', 'alumnus_staff' => 'Both alumni and staff'];
const RC_APP = ['approved' => 'Approved members', 'pending' => 'Pending approval', 'rejected' => 'Rejected', 'none' => 'No portal account'];
const RC_SEX = ['F' => 'Female', 'M' => 'Male'];
const RC_PAY = ['pending' => 'Waiting for verification', 'verified' => 'Verified', 'rejected' => 'Rejected'];

/** key => [group, title, description, permission]. Voters registers are added from what is stored. */
function rc_catalogue(): array
{
    $list = [];
    if (voter_ready()) {
        $held = [];
        foreach (voter_registers() as $r) {
            $held[$r['year']][$r['kind']] = true;
            $list['register-' . $r['id']] = ['Voters registers', $r['title'], $r['entries'] . ' names, as at ' . fmt_date($r['as_at'], 'j F Y'), 'member_lists'];
        }
        $year = (int) date('Y');
        if (empty($held[$year]['voters'])) {
            $list['register-current'] = ['Voters registers', 'Voters register ' . $year . ' (provisional)', 'Drawn from the records as they are today', 'member_lists'];
        }
    }
    return $list + [
        'alumni' => ['Membership databases', 'General alumni database', 'All alumni, including staff who are alumni', 'member_lists'],
        'staff' => ['Membership databases', 'Staff database', 'All staff members, including alumni who are staff', 'member_lists'],
        'everyone' => ['Membership databases', 'Complete members database', 'The register of existing members and every portal member', 'member_lists'],
        'approved' => ['Membership by status', 'Approved members', 'Applications that have been approved', 'member_lists'],
        'pending' => ['Membership by status', 'Pending applications', 'Waiting for review', 'member_lists'],
        'rejected' => ['Membership by status', 'Rejected applications', 'Applications that were not approved', 'member_lists'],
        'subscribed' => ['Membership by status', 'Subscribed members', 'Active subscriptions and people on a subscribed list', 'dues_lists'],
        'arrears' => ['Membership by status', 'Unpaid and in arrears', 'Portal members whose subscription is not active', 'dues_lists'],
        'no_account' => ['Membership by status', 'Not yet on the portal', 'On the register of existing members, no account', 'member_lists'],
        'disputed' => ['Membership by status', 'Numbers to be confirmed', 'Register entries the Secretariat needs to settle', 'member_lists'],
        'portal' => ['Membership by status', 'Portal accounts', 'Members who can sign in', 'member_lists'],
        'summary' => ['Summaries', 'Membership statistics', 'Totals by type, sex, faculty, series, chapter and status', 'dues_lists'],
        'payments' => ['Money', 'Membership payments', 'Registration and renewal payments with totals', 'finance_reports'],
        'donations' => ['Money', 'Donations', 'Gifts received and awaiting verification', 'finance_reports'],
        'events' => ['Activity', 'Event registrations', 'Who registered and who was checked in', 'events'],
        'chapters' => ['Activity', 'Chapter members', 'Members and join requests by chapter', 'chapters'],
        'subscribers' => ['Activity', 'Newsletter subscribers', 'Email addresses signed up for news', 'subscribers'],
        'failed' => ['Activity', 'Registrations that did not go through', 'Attempts the website refused or could not save', 'members'],
    ];
}

function rc_can(array $catalogue): array
{
    return array_filter($catalogue, fn($c) => can($c[3]));
}

/** Distinct non-empty values of one field, for a drop-down. */
function rc_values(array $rows, string $key): array
{
    $v = array_values(array_unique(array_filter(array_map(fn($r) => (string) ($r[$key] ?? ''), $rows), fn($x) => $x !== '')));
    natcasesort($v);
    return array_combine($v, $v) ?: [];
}

/** The chosen value of a drop-down filter, only if it is one of its options. */
function rc_pick(array $filters, array $f, string $key): string
{
    $v = (string) ($f[$key] ?? '');
    return $v !== '' && isset($filters[$key][1][$v]) ? $v : '';
}

function rc_describe(array $filters, array $f): array
{
    $out = [];
    foreach ($filters as $key => [$label, $options]) {
        if (is_array($options)) {
            if (($v = rc_pick($filters, $f, $key)) !== '') {
                $out[] = $label . ': ' . $options[$v];
            }
        } elseif (trim((string) ($f[$key] ?? '')) !== '') {
            $out[] = $label . ': ' . trim((string) $f[$key]);
        }
    }
    return $out;
}

/** WHERE parts for a from/to date range on $column. */
function rc_dates(array $f, string $column, array &$where, array &$args): void
{
    foreach (['from' => '>=', 'to' => '<='] as $key => $op) {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($f[$key] ?? ''))) {
            $where[] = "DATE($column) $op ?";
            $args[] = $f[$key];
        }
    }
}

function rc_numbered(array $rows): array
{
    return array_map(fn($r, $i) => array_merge([(string) ($i + 1)], array_map('strval', array_values($r))), array_values($rows), array_keys(array_values($rows)));
}

/**
 * Builds a report. Returns ['title', 'head', 'rows', 'filters' => [key => [label, options|'date'|'text']], 'desc',
 * 'totals' => string, 'signoff' => bool] or null when the key is unknown.
 */
function rc_build(string $key, array $f): ?array
{
    if (str_starts_with($key, 'register-')) {
        return rc_register(substr($key, 9), $f);
    }
    $catalogue = rc_catalogue();
    if (!isset($catalogue[$key])) {
        return null;
    }
    $title = $catalogue[$key][1];
    $base = ['title' => $title, 'totals' => '', 'signoff' => false];

    if (in_array($key, ['alumni', 'staff', 'everyone', 'approved', 'pending', 'rejected', 'subscribed', 'arrears', 'no_account', 'disputed', 'portal'], true)) {
        return $base + rc_members($key, $f);
    }
    $where = [];
    $args = [];
    // By reference: the filters are added to $where and $args after this is defined.
    $sql = function (string $select, string $order) use (&$where, &$args): array {
        return q($select . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ' . $order, $args)->fetchAll();
    };

    if ($key === 'summary') {
        $all = member_report_all();
        $filters = ['type' => ['Alumni or staff', RC_TYPES], 'status' => ['Membership status', RC_APP]];
        [$people] = member_report_filter($all, ['type' => rc_pick($filters, $f, 'type'), 'status' => rc_pick($filters, $f, 'status')]);
        $rows = [['Total', 'People counted', count($people), '100%']];
        foreach (['type' => 'Alumni or staff', 'sex' => 'Sex', 'status' => 'Membership status', 'category' => 'Membership category', 'subscription' => 'Subscription',
            'faculty' => 'Faculty', 'grad_series' => 'Graduation series', 'chapter' => 'Chapter', 'portal' => 'Portal account'] as $field => $label) {
            $count = [];
            foreach ($people as $p) {
                $v = (string) $p[$field];
                if ($field === 'sex') {
                    $v = RC_SEX[$v] ?? '';
                }
                $v = $v === '' ? 'Not recorded' : $v;
                $count[$v] = ($count[$v] ?? 0) + 1;
            }
            $field === 'grad_series' ? ksort($count, SORT_NATURAL) : arsort($count);
            foreach ($count as $v => $c) {
                $rows[] = [$label, (string) $v, $c, round(100 * $c / count($people), 1) . '%'];
            }
        }
        return $base + ['head' => ['Group', 'Item', 'Number', 'Share'], 'rows' => array_map(fn($r) => array_map('strval', $r), $rows), 'filters' => $filters, 'desc' => rc_describe($filters, $f)];
    }

    if ($key === 'payments') {
        $filters = ['status' => ['Status', RC_PAY], 'purpose' => ['Purpose', ['registration' => 'Registration', 'renewal' => 'Renewal', 'other' => 'Other']], 'from' => ['Paid from', 'date'], 'to' => ['Paid to', 'date']];
        foreach (['status' => 'p.status', 'purpose' => 'p.purpose'] as $k => $col) {
            if (($v = rc_pick($filters, $f, $k)) !== '') {
                $where[] = "$col = ?";
                $args[] = $v;
            }
        }
        rc_dates($f, 'COALESCE(p.paid_on, p.created_at)', $where, $args);
        $data = $sql('SELECT p.*, u.full_name, u.email FROM member_payments p JOIN users u ON u.id = p.user_id', 'ORDER BY COALESCE(p.paid_on, p.created_at), p.id');
        $verified = array_sum(array_map(fn($r) => $r['status'] === 'verified' ? (float) $r['amount'] : 0, $data));
        $total = array_sum(array_map(fn($r) => (float) $r['amount'], $data));
        return ['totals' => 'Verified: UGX ' . number_format($verified) . ' | All listed: UGX ' . number_format($total)] + $base + [
            'head' => ['No.', 'Date', 'Member', 'Email', 'Purpose', 'Method', 'Reference', 'Amount (UGX)', 'Status'],
            'rows' => rc_numbered(array_map(fn($r) => [fmt_date($r['paid_on'] ?: $r['created_at']), $r['full_name'], $r['email'], ucfirst($r['purpose']), $r['method'], $r['reference'], number_format((float) $r['amount']), ucfirst($r['status'])], $data)),
            'filters' => $filters, 'desc' => rc_describe($filters, $f)];
    }

    if ($key === 'donations') {
        $filters = ['status' => ['Status', RC_PAY], 'from' => ['Given from', 'date'], 'to' => ['Given to', 'date']];
        if (($v = rc_pick($filters, $f, 'status')) !== '') {
            $where[] = 'd.status = ?';
            $args[] = $v;
        }
        rc_dates($f, 'd.created_at', $where, $args);
        $data = $sql('SELECT d.*, c.title AS campaign FROM donations d LEFT JOIN campaigns c ON c.id = d.campaign_id', 'ORDER BY d.created_at, d.id');
        $sums = [];
        foreach ($data as $r) {
            if ($r['status'] === 'verified') {
                $sums[$r['currency']] = ($sums[$r['currency']] ?? 0) + (float) $r['amount'];
            }
        }
        $totals = 'Verified: ' . ($sums ? implode(', ', array_map(fn($c, $s) => $c . ' ' . number_format($s), array_keys($sums), $sums)) : 'none');
        return ['totals' => $totals] + $base + [
            'head' => ['No.', 'Date', 'Donor', 'Campaign', 'Method', 'Reference', 'Currency', 'Amount', 'Status', 'Receipt no.'],
            'rows' => rc_numbered(array_map(fn($r) => [fmt_date($r['created_at']), $r['donor_name'] . ($r['is_anonymous'] ? ' (anonymous in public)' : ''), $r['campaign'] ?: 'General', ucwords(str_replace('_', ' ', $r['method'])), $r['reference'], $r['currency'], number_format((float) $r['amount']), ucfirst($r['status']), $r['receipt_no']], $data)),
            'filters' => $filters, 'desc' => rc_describe($filters, $f)];
    }

    if ($key === 'events') {
        $events = [];
        foreach (q('SELECT DISTINCT e.id, e.title, e.starts_at FROM events e JOIN event_registrations r ON r.event_id = e.id ORDER BY e.starts_at DESC')->fetchAll() as $e) {
            $events[$e['id']] = $e['title'] . ' (' . fmt_date($e['starts_at']) . ')';
        }
        $filters = ['event' => ['Event', $events], 'attended' => ['Attendance', ['yes' => 'Checked in', 'no' => 'Not checked in']]];
        if (($v = rc_pick($filters, $f, 'event')) !== '') {
            $where[] = 'r.event_id = ?';
            $args[] = $v;
        }
        if (($v = rc_pick($filters, $f, 'attended')) !== '') {
            $where[] = 'r.checked_in_at IS ' . ($v === 'yes' ? 'NOT NULL' : 'NULL');
        }
        $data = $sql('SELECT r.*, e.title FROM event_registrations r JOIN events e ON e.id = r.event_id', 'ORDER BY e.starts_at DESC, r.name');
        return $base + ['head' => ['No.', 'Event', 'Name', 'Email', 'Phone', 'Ticket', 'Registered', 'Checked in'],
            'rows' => rc_numbered(array_map(fn($r) => [$r['title'], $r['name'], $r['email'], $r['phone'], $r['ticket_code'], fmt_date($r['created_at']), $r['checked_in_at'] ? fmt_date($r['checked_in_at'], 'j M Y H:i') : 'No'], $data)),
            'filters' => $filters, 'desc' => rc_describe($filters, $f)];
    }

    if ($key === 'chapters') {
        $names = q('SELECT id, name FROM chapters ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
        $filters = ['chapter' => ['Chapter', $names], 'status' => ['Status', ['approved' => 'Approved', 'pending' => 'Waiting', 'rejected' => 'Rejected', 'left' => 'Left']]];
        foreach (['chapter' => 'm.chapter_id', 'status' => 'm.status'] as $k => $col) {
            if (($v = rc_pick($filters, $f, $k)) !== '') {
                $where[] = "$col = ?";
                $args[] = $v;
            }
        }
        $data = $sql('SELECT m.*, c.name AS chapter, u.full_name, u.email FROM chapter_members m JOIN chapters c ON c.id = m.chapter_id JOIN users u ON u.id = m.user_id', 'ORDER BY c.name, u.full_name');
        return $base + ['head' => ['No.', 'Chapter', 'Name', 'Email', 'Role', 'Status', 'District', 'Country', 'Requested'],
            'rows' => rc_numbered(array_map(fn($r) => [$r['chapter'], $r['full_name'], $r['email'], ucwords(str_replace('_', ' ', $r['role'])), ucfirst($r['status']), $r['district'], $r['country'], fmt_date($r['created_at'])], $data)),
            'filters' => $filters, 'desc' => rc_describe($filters, $f)];
    }

    if ($key === 'subscribers') {
        $filters = ['from' => ['Signed up from', 'date'], 'to' => ['Signed up to', 'date']];
        rc_dates($f, 'created_at', $where, $args);
        $data = $sql('SELECT email, created_at FROM subscribers', 'ORDER BY created_at, id');
        return $base + ['head' => ['No.', 'Email', 'Signed up'], 'rows' => rc_numbered(array_map(fn($r) => [$r['email'], fmt_date($r['created_at'])], $data)),
            'filters' => $filters, 'desc' => rc_describe($filters, $f)];
    }

    // Failed registrations, from the audit log.
    $filters = ['from' => ['From', 'date'], 'to' => ['To', 'date']];
    $where[] = "action = 'registration_failed'";
    rc_dates($f, 'created_at', $where, $args);
    $data = $sql('SELECT created_at, detail FROM audit_log', 'ORDER BY id DESC');
    return $base + ['head' => ['No.', 'When', 'Email', 'Reason'],
        'rows' => rc_numbered(array_map(function ($r) {
            [$email, $why] = array_pad(explode(' | ', (string) $r['detail'], 2), 2, '');
            return [fmt_date($r['created_at'], 'j M Y H:i'), $email, $why];
        }, $data)),
        'filters' => $filters, 'desc' => rc_describe($filters, $f)];
}

/** The reports that are cuts of the combined members database. */
function rc_members(string $key, array $f): array
{
    $all = member_report_all();
    $preset = match ($key) {
        'alumni' => ['type' => 'alumni_any'],
        'staff' => ['type' => 'staff_any'],
        'approved', 'pending', 'rejected' => ['status' => $key],
        'no_account' => ['status' => 'none'],
        'portal' => ['portal' => 'yes'],
        default => [],
    };
    $scope = match ($key) {
        'subscribed' => array_filter($all, fn($r) => $r['sub_key'] === 'active' || $r['subscribed_year'] !== ''),
        'arrears' => array_filter($all, fn($r) => in_array($r['sub_key'], ['unpaid', 'arrears'], true)),
        'disputed' => array_filter($all, fn($r) => $r['register_status'] === 'disputed'),
        default => $all,
    };
    [$scope] = member_report_filter(array_values($scope), $preset);

    $filters = [];
    if (!isset($preset['type'])) {
        $filters['type'] = ['Alumni or staff', RC_TYPES];
    }
    if (!isset($preset['status'])) {
        $filters['status'] = ['Membership status', RC_APP];
    }
    $filters += ['sex' => ['Sex', RC_SEX], 'faculty' => ['Faculty', rc_values($scope, 'faculty')], 'series' => ['Graduation series', rc_values($scope, 'grad_series')],
        'category' => ['Category', CATEGORY_LABELS], 'chapter' => ['Chapter', rc_values($scope, 'chapter')], 'subscribed_year' => ['Subscribed year', rc_values($scope, 'subscribed_year')]];
    $chosen = ['sort' => ($f['sort'] ?? '') === 'name' ? 'name' : 'guco'];
    foreach (array_keys($filters) as $k) {
        $chosen[$k] = rc_pick($filters, $f, $k);
    }
    [$rows] = member_report_filter($scope, $chosen);

    $cols = match ($key) {
        'alumni' => ['guco_no', 'name', 'sex', 'course', 'faculty', 'grad_series', 'phone', 'email', 'status'],
        'staff' => ['guco_no', 'name', 'sex', 'type', 'profession', 'faculty', 'phone', 'email', 'status'],
        'approved' => ['membership_id', 'guco_no', 'name', 'sex', 'type', 'category', 'subscription', 'paid_until', 'phone', 'email'],
        'pending', 'rejected' => ['guco_no', 'name', 'sex', 'type', 'course', 'faculty', 'category', 'phone', 'email'],
        'subscribed', 'arrears' => ['guco_no', 'name', 'sex', 'type', 'subscription', 'subscribed_year', 'paid_until', 'phone', 'email', 'status'],
        'no_account', 'disputed' => ['guco_no', 'name', 'sex', 'type', 'course', 'grad_series', 'phone', 'source'],
        'portal' => ['guco_no', 'membership_id', 'name', 'type', 'email', 'phone', 'status', 'subscription'],
        default => ['guco_no', 'name', 'sex', 'type', 'faculty', 'grad_series', 'category', 'subscription', 'phone', 'status'],
    };
    $table = member_report_table($rows, $cols);
    return ['head' => array_merge(['No.'], array_map(fn($c) => REPORT_COLUMNS[$c], $cols)), 'rows' => rc_numbered($table), 'filters' => $filters, 'desc' => rc_describe($filters, $f)];
}

/** One voters register (a stored one by id, or "current" for the provisional register of this year). */
function rc_register(string $id, array $f): ?array
{
    if (!voter_ready()) {
        return null;
    }
    $filters = ['type' => ['Alumni or staff', RC_TYPES], 'status' => ['Membership status today', RC_APP + ['missing' => 'Not in current records']], 'sex' => ['Sex', RC_SEX]];
    $extra = [];
    if ($id === 'current') {
        $year = (int) date('Y');
        $title = 'Voters register ' . $year . ' (provisional)';
        $basisKey = isset(VOTER_BASES[$f['basis'] ?? '']) ? $f['basis'] : 'paid';
        $entries = voter_from_current($year, $basisKey);
        $asAt = date('Y-m-d');
        $extra = ['basis' => ['Who is included', VOTER_BASES_SHORT]];
    } else {
        $reg = q('SELECT * FROM voter_registers WHERE id = ?', [(int) $id])->fetch();
        if (!$reg) {
            return null;
        }
        $title = $reg['title'];
        $asAt = $reg['as_at'];
        $entries = q('SELECT guco_no, full_name, sex, designation, course, faculty, graduation_series, student_reg_no, phone FROM voter_register_entries WHERE register_id = ? ORDER BY id', [$reg['id']])->fetchAll();
    }
    $entries = voter_with_status($entries);
    $filters += ['faculty' => ['Faculty', rc_values($entries, 'faculty')], 'series' => ['Graduation series', rc_values($entries, 'graduation_series')]];
    $want = fn(string $k) => rc_pick($filters, $f, $k);
    $entries = array_values(array_filter($entries, function ($e) use ($want) {
        $type = $want('type');
        $des = $e['designation'];
        if ($type !== '' && !match ($type) {
            'alumni_any' => $des !== 'staff',
            'staff_any' => $des !== 'alumnus',
            default => $des === $type,
        }) {
            return false;
        }
        return ($want('status') === '' || $e['app_key'] === $want('status'))
            && ($want('sex') === '' || $e['sex'] === $want('sex'))
            && ($want('faculty') === '' || $e['faculty'] === $want('faculty'))
            && ($want('series') === '' || (string) $e['graduation_series'] === $want('series'));
    }));
    if (($f['sort'] ?? '') === 'name') {
        usort($entries, fn($a, $b) => strcasecmp($a['full_name'], $b['full_name']));
    }
    $sign = !empty($f['sign']);
    $head = ['No.', 'GUCO No.', 'Name', 'Sex', 'Alumni / staff', 'Course', 'Faculty', 'Graduation series', 'Status today'];
    $rows = array_map(fn($e) => [$e['guco_no'], $e['full_name'], $e['sex'], REPORT_TYPES[$e['designation']] ?? 'Alumnus', $e['course'], $e['faculty'], $e['graduation_series'], $e['status_now']], $entries);
    if ($sign) {
        // The voting-day copy: room to sign in place of the course and today's status.
        $head = ['No.', 'GUCO No.', 'Name', 'Sex', 'Alumni / staff', 'Signature'];
        $rows = array_map(fn($e) => [$e['guco_no'], $e['full_name'], $e['sex'], REPORT_TYPES[$e['designation']] ?? 'Alumnus', str_repeat(' ', 40)], $entries);
    }
    $alumni = count(array_filter($entries, fn($e) => $e['designation'] !== 'staff'));
    $staff = count(array_filter($entries, fn($e) => $e['designation'] !== 'alumnus'));
    $female = count(array_filter($entries, fn($e) => $e['sex'] === 'F'));
    $male = count(array_filter($entries, fn($e) => $e['sex'] === 'M'));
    $desc = array_merge(['As at ' . fmt_date($asAt, 'j F Y')], rc_describe($filters + $extra, $id === 'current' ? $f + ['basis' => $basisKey] : $f));
    // Columns the issued list never carried are left out rather than printed empty.
    $rows = rc_numbered($rows);
    if ($rows) {
        $keep = array_keys(array_filter($head, fn($h, $i) => $h === 'Signature' || array_filter(array_column($rows, $i), fn($v) => trim($v) !== ''), ARRAY_FILTER_USE_BOTH));
        $head = array_map(fn($i) => $head[$i], $keep);
        $rows = array_map(fn($r) => array_map(fn($i) => $r[$i], $keep), $rows);
    }
    return ['title' => $title, 'head' => $head, 'rows' => $rows, 'filters' => $filters, 'extra' => $extra, 'desc' => $desc,
        'totals' => "Alumni: $alumni | Staff: $staff (people who are both are counted in each) | Female: $female | Male: $male", 'signoff' => true, 'register' => true];
}
