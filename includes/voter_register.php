<?php
/**
 * Voters registers: a fixed copy of the register for each year, either loaded from the CSV of the list that was
 * issued or frozen from the current records, so that a past register never changes when member records change.
 */
require_once __DIR__ . '/legacy.php';
require_once __DIR__ . '/member_report.php';

const VOTER_KINDS = ['voters' => 'Voters register', 'subscribed' => 'List of subscribed members'];
const VOTER_BASES_SHORT = ['paid' => 'Paid-up members', 'approved' => 'Approved and subscribed', 'all' => 'Everyone eligible on record'];
const VOTER_BASES = [
    'paid' => 'Paid-up members: approved portal members with an active subscription, and people listed as subscribed for the year',
    'approved' => 'All approved portal members, and people listed as subscribed for the year',
    'all' => 'All approved portal members and everyone on the register of existing members',
];

/** False until migration 036 has been run. */
function voter_ready(): bool
{
    try {
        q('SELECT 1 FROM voter_register_entries LIMIT 1');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function voter_registers(): array
{
    return voter_ready() ? q('SELECT r.*, (SELECT COUNT(*) FROM voter_register_entries e WHERE e.register_id = r.id) AS entries
        FROM voter_registers r ORDER BY r.year DESC, r.kind DESC')->fetchAll() : [];
}

/** The people who would be on a register for $year if it were drawn up from the records as they are now. */
function voter_from_current(int $year, string $basis): array
{
    $out = [];
    foreach (member_report_all() as $r) {
        if (in_array($r['app_key'], ['pending', 'rejected'], true) || $r['register_status'] === 'withdrawn') {
            continue;
        }
        $approved = $r['app_key'] === 'approved';
        $subscribed = (int) $r['subscribed_year'] === $year;
        $in = match ($basis) {
            'all' => $approved || $r['on_register'],
            'approved' => $approved || $subscribed,
            default => ($approved && $r['sub_key'] === 'active') || $subscribed,
        };
        if ($in) {
            $out[] = ['guco_no' => $r['guco_no'], 'full_name' => $r['name'], 'sex' => $r['sex'], 'designation' => $r['type_key'], 'course' => $r['course'],
                'faculty' => $r['faculty'], 'graduation_series' => $r['grad_series'], 'student_reg_no' => $r['student_reg_no'], 'phone' => $r['phone']];
        }
    }
    usort($out, fn($a, $b) => strcmp($a['guco_no'] ?: 'zzz', $b['guco_no'] ?: 'zzz') ?: strcasecmp($a['full_name'], $b['full_name']));
    return $out;
}

/** Reads a register CSV (columns guco_no and full_name at least; the others as in the member import). Returns [entries, error]. */
function voter_read_csv(string $path): array
{
    $fh = fopen($path, 'r');
    if (!$fh) {
        return [[], 'The file could not be opened.'];
    }
    $head = fgetcsv($fh) ?: [];
    if ($head) {
        $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $head[0]);
    }
    $col = array_flip(array_map(fn($h) => strtolower(trim((string) $h)), $head));
    if (!isset($col['guco_no'], $col['full_name'])) {
        fclose($fh);
        return [[], 'The file needs the columns "guco_no" and "full_name".'];
    }
    $get = fn(array $r, string $k) => isset($col[$k]) ? trim((string) ($r[$col[$k]] ?? '')) : '';
    $out = [];
    while (($r = fgetcsv($fh)) !== false) {
        $name = trim($get($r, 'title') . ' ' . $get($r, 'full_name'));
        if ($get($r, 'full_name') === '') {
            continue;
        }
        if (!mb_check_encoding($name, 'UTF-8')) {
            fclose($fh);
            return [[], 'Save the file as "CSV UTF-8" and upload it again.'];
        }
        $des = strtolower(str_replace([' ', '/', '-'], '_', $get($r, 'designation')));
        $sex = strtoupper(substr($get($r, 'sex'), 0, 1));
        $out[] = ['guco_no' => legacy_norm_no($get($r, 'guco_no')) ?: $get($r, 'guco_no'), 'full_name' => $name, 'sex' => in_array($sex, ['F', 'M'], true) ? $sex : '',
            'designation' => isset(LEGACY_DESIGNATIONS[$des]) ? $des : 'alumnus', 'course' => $get($r, 'course'), 'faculty' => $get($r, 'faculty'),
            'graduation_series' => $get($r, 'graduation_series'), 'student_reg_no' => $get($r, 'student_reg_no'), 'phone' => $get($r, 'phone')];
    }
    fclose($fh);
    return [$out, $out ? null : 'The file has no names in it.'];
}

/** Stores a register, replacing the one already held for the same year and kind. */
function voter_save(int $year, string $kind, string $asAt, string $basis, array $entries, ?int $by): int
{
    $kind = isset(VOTER_KINDS[$kind]) ? $kind : 'voters';
    $db = db();
    $db->beginTransaction();
    try {
        q('DELETE FROM voter_registers WHERE year = ? AND kind = ?', [$year, $kind]);
        q('INSERT INTO voter_registers (year, kind, title, basis, as_at, created_by) VALUES (?,?,?,?,?,?)',
            [$year, $kind, VOTER_KINDS[$kind] . ' ' . $year, mb_substr($basis, 0, 300), $asAt, $by]);
        $id = (int) $db->lastInsertId();
        $cut = fn($v, int $n) => mb_substr((string) $v, 0, $n) ?: null;
        foreach ($entries as $e) {
            q('INSERT INTO voter_register_entries (register_id, guco_no, full_name, sex, designation, course, faculty, graduation_series, student_reg_no, phone) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$id, $cut($e['guco_no'], 20), mb_substr($e['full_name'], 0, 220), $cut($e['sex'], 1), $e['designation'] ?: 'alumnus', $cut($e['course'], 200),
                    $cut($e['faculty'], 150), $cut($e['graduation_series'], 10), $cut($e['student_reg_no'], 60), $cut($e['phone'], 40)]);
        }
        $db->commit();
        return $id;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/** Adds each entry's standing today (membership status and subscription), matched by GUCO number and name, else by full name. */
function voter_with_status(array $entries): array
{
    $byNo = $byName = [];
    $key = function (string $name) {
        $t = legacy_name_tokens($name);
        sort($t);
        return implode(' ', $t);
    };
    foreach (member_report_all() as $r) {
        if ($r['guco_no'] !== '') {
            $byNo[$r['guco_no']][] = $r;
        }
        $byName[$key($r['name'])] = $r;
    }
    foreach ($entries as &$e) {
        $now = null;
        foreach ($byNo[(string) $e['guco_no']] ?? [] as $r) {
            if (legacy_same_person((string) $e['full_name'], $r['name'], true)) {
                $now = $r;
                break;
            }
        }
        $now ??= $byName[$key((string) $e['full_name'])] ?? null;
        $e['app_key'] = $now['app_key'] ?? 'missing';
        $e['status_now'] = $now ? ['approved' => 'Approved member', 'pending' => 'Pending approval', 'rejected' => 'Rejected', 'none' => 'No portal account'][$now['app_key']] ?? $now['app_key'] : 'Not in current records';
        $e['subscription_now'] = $now['subscription'] ?? '';
    }
    unset($e);
    return $entries;
}
