<?php
/**
 * Members database: one combined list of everyone on the register of existing members and every portal member,
 * with filters and exports (CSV, Excel, Word and PDF). Written without extra libraries.
 */
const REPORT_COLUMNS = [
    'guco_no' => 'GUCO No.', 'name' => 'Name', 'sex' => 'Sex', 'type' => 'Alumni / staff', 'course' => 'Course', 'faculty' => 'Faculty',
    'qualification' => 'Qualification level', 'grad_year' => 'Graduation year', 'grad_series' => 'Graduation series', 'student_reg_no' => 'Student reg. no.',
    'category' => 'Membership category', 'subscription' => 'Subscription', 'subscribed_year' => 'Subscribed year', 'paid_until' => 'Paid until',
    'status' => 'Membership status', 'membership_id' => 'Membership ID', 'portal' => 'Portal account', 'email' => 'Email', 'phone' => 'Phone',
    'chapter' => 'Chapter', 'employment' => 'Employment', 'employer' => 'Employer', 'profession' => 'Profession / position', 'country' => 'Country', 'source' => 'Source',
];
const REPORT_DEFAULT_COLUMNS = ['guco_no', 'name', 'sex', 'type', 'course', 'faculty', 'grad_series', 'category', 'subscription', 'status'];
const REPORT_TYPES = ['alumnus' => 'Alumnus', 'staff' => 'Staff', 'alumnus_staff' => 'Alumnus and staff'];

/** Every person on the register and every portal member, in one normalised list. */
function member_report_all(): array
{
    $rows = [];
    $typeOf = ['alumni' => 'alumnus', 'staff' => 'staff'];
    $sql = "SELECT l.guco_no, l.title, l.full_name AS lname, l.sex AS lsex, l.designation, l.course AS lcourse, l.faculty AS lfaculty, l.faculty_suggested, l.graduation_series AS lseries,
            l.student_reg_no AS lreg, l.phone AS lphone, l.subscribed_year, l.status AS lstatus, l.source,
            u.id AS uid, u.full_name AS uname, u.email, u.status AS ustatus,
            p.member_type, p.category, p.gender, p.college, p.programme, p.qualification_level, p.graduation_year, p.graduation_series AS pseries, p.student_reg_no AS preg,
            p.phone AS pphone, p.subscription_status, p.paid_until, p.membership_id, p.employment_status, p.employer, p.profession, p.country, c.name AS chapter, p.legacy_guco_no
        FROM legacy_members l LEFT JOIN users u ON u.id = l.claimed_user_id LEFT JOIN member_profiles p ON p.user_id = u.id LEFT JOIN chapters c ON c.id = p.chapter_id";
    foreach (q($sql)->fetchAll() as $r) {
        $rows[] = member_report_row($r, true);
    }
    $sql2 = "SELECT NULL AS guco_no, '' AS title, NULL AS lname, NULL AS lsex, NULL AS designation, NULL AS lcourse, NULL AS lfaculty, 0 AS faculty_suggested, NULL AS lseries, NULL AS lreg, NULL AS lphone,
            NULL AS subscribed_year, NULL AS lstatus, 'Member Portal' AS source,
            u.id AS uid, u.full_name AS uname, u.email, u.status AS ustatus,
            p.member_type, p.category, p.gender, p.college, p.programme, p.qualification_level, p.graduation_year, p.graduation_series AS pseries, p.student_reg_no AS preg,
            p.phone AS pphone, p.subscription_status, p.paid_until, p.membership_id, p.employment_status, p.employer, p.profession, p.country, c.name AS chapter, p.legacy_guco_no
        FROM users u JOIN member_profiles p ON p.user_id = u.id LEFT JOIN chapters c ON c.id = p.chapter_id
        WHERE u.role = 'member' AND NOT EXISTS (SELECT 1 FROM legacy_members l WHERE l.claimed_user_id = u.id)";
    foreach (q($sql2)->fetchAll() as $r) {
        $rows[] = member_report_row($r, false);
    }
    return $rows;
}

function member_report_row(array $r, bool $onRegister): array
{
    $hasPortal = !empty($r['uid']);
    $type = $onRegister && !empty($r['designation']) ? $r['designation'] : (($r['member_type'] ?? '') === 'staff' ? 'staff' : 'alumnus');
    if ($hasPortal && ($r['member_type'] ?? '') === 'staff' && $type === 'alumnus') {
        $type = 'staff';
    }
    $sub = '';
    if ($hasPortal && !empty($r['subscription_status'])) {
        $sub = ['active' => 'Active', 'arrears' => 'In arrears', 'unpaid' => 'Unpaid'][$r['subscription_status']] ?? $r['subscription_status'];
    } elseif (!empty($r['subscribed_year'])) {
        $sub = 'Subscribed ' . $r['subscribed_year'];
    }
    $status = $hasPortal ? ['pending' => 'Pending approval', 'approved' => 'Approved member', 'rejected' => 'Rejected'][$r['ustatus']] ?? $r['ustatus'] : 'On the register, no account yet';
    if (!$hasPortal && ($r['lstatus'] ?? '') === 'disputed') {
        $status = 'On the register, number to be confirmed';
    }
    $name = $onRegister ? trim(($r['title'] ?? '') . ' ' . $r['lname']) : $r['uname'];
    $sex = $onRegister ? ($r['lsex'] ?? '') : (['female' => 'F', 'male' => 'M'][$r['gender'] ?? ''] ?? '');
    $fac = trim((string) ($r['college'] ?? '')) !== '' ? $r['college'] : ($r['lfaculty'] ?? '');
    return [
        'guco_no' => $r['guco_no'] ?: ($r['legacy_guco_no'] ?? ''),
        'name' => $name, 'sex' => $sex, 'type' => REPORT_TYPES[$type] ?? 'Alumnus', 'type_key' => $type,
        'course' => trim((string) ($r['programme'] ?? '')) !== '' ? $r['programme'] : ($r['lcourse'] ?? ''),
        'faculty' => $fac, 'faculty_suggested' => (trim((string) ($r['college'] ?? '')) === '' && !empty($r['faculty_suggested'])) ? 1 : 0,
        'qualification' => $r['qualification_level'] ?? '', 'grad_year' => $r['graduation_year'] ?? '',
        'grad_series' => ($r['pseries'] ?? '') ?: ($r['lseries'] ?? ''), 'student_reg_no' => ($r['preg'] ?? '') ?: ($r['lreg'] ?? ''),
        'category' => isset($r['category']) ? (CATEGORY_LABELS[$r['category']] ?? '') : '', 'category_key' => $r['category'] ?? '',
        'subscription' => $sub, 'sub_key' => $hasPortal ? ($r['subscription_status'] ?? '') : (!empty($r['subscribed_year']) ? 'subscribed' : 'none'),
        'subscribed_year' => $r['subscribed_year'] ?? '', 'paid_until' => $r['paid_until'] ?? '',
        'status' => $status, 'app_key' => $hasPortal ? $r['ustatus'] : 'none', 'membership_id' => $r['membership_id'] ?? '',
        'portal' => $hasPortal ? 'Yes' : 'No', 'email' => $r['email'] ?? '', 'phone' => ($r['pphone'] ?? '') ?: ($r['lphone'] ?? ''),
        'chapter' => $r['chapter'] ?? '', 'employment' => isset($r['employment_status']) && $r['employment_status'] ? (EMPLOYMENT_LABELS[$r['employment_status']] ?? '') : '',
        'employer' => $r['employer'] ?? '', 'profession' => $r['profession'] ?? '', 'country' => $r['country'] ?? '', 'source' => $r['source'] ?? '',
        'on_register' => $onRegister, 'register_status' => $r['lstatus'] ?? '',
    ];
}

/** Filters come from the query string. Returns [rows, active filter descriptions]. */
function member_report_filter(array $all, array $f): array
{
    $desc = [];
    $has = fn($k) => isset($f[$k]) && trim((string) $f[$k]) !== '';
    $contains = fn($hay, $needle) => mb_stripos((string) $hay, trim((string) $needle)) !== false;
    $out = array_values(array_filter($all, function ($r) use ($f, $has, $contains) {
        if ($has('q') && !$contains($r['name'] . ' ' . $r['guco_no'] . ' ' . $r['email'] . ' ' . $r['course'] . ' ' . $r['phone'], $f['q'])) return false;
        if ($has('type')) {
            if ($f['type'] === 'alumni_any' ? !in_array($r['type_key'], ['alumnus', 'alumnus_staff'], true) : ($f['type'] === 'staff_any' ? !in_array($r['type_key'], ['staff', 'alumnus_staff'], true) : $r['type_key'] !== $f['type'])) return false;
        }
        if ($has('course') && !$contains($r['course'], $f['course'])) return false;
        if ($has('faculty') && $r['faculty'] !== $f['faculty']) return false;
        if ($has('series') && (string) $r['grad_series'] !== (string) $f['series']) return false;
        if ($has('year') && (string) $r['grad_year'] !== (string) $f['year']) return false;
        if ($has('sex') && $r['sex'] !== $f['sex']) return false;
        if ($has('category') && $r['category_key'] !== $f['category']) return false;
        if ($has('subscription')) {
            $k = $f['subscription'];
            if ($k === 'subscribed_any' ? $r['subscribed_year'] === '' : ($k === 'none' ? ($r['subscription'] !== '') : ($r['sub_key'] !== $k && !($k === 'subscribed' && $r['sub_key'] === 'subscribed')))) return false;
        }
        if ($has('subscribed_year') && (string) $r['subscribed_year'] !== (string) $f['subscribed_year']) return false;
        if ($has('chapter') && $r['chapter'] !== $f['chapter']) return false;
        if ($has('portal') && $r['portal'] !== ($f['portal'] === 'yes' ? 'Yes' : 'No')) return false;
        if ($has('status') && $r['app_key'] !== $f['status']) return false;
        if ($has('source') && $r['source'] !== $f['source']) return false;
        if ($has('employment') && $r['employment'] !== $f['employment']) return false;
        return true;
    }));
    $labels = ['q' => 'Search', 'type' => 'Type', 'course' => 'Course', 'faculty' => 'Faculty', 'series' => 'Graduation series', 'year' => 'Graduation year', 'sex' => 'Sex', 'category' => 'Category',
        'subscription' => 'Subscription', 'subscribed_year' => 'Subscribed year', 'chapter' => 'Chapter', 'portal' => 'Portal account', 'status' => 'Membership status', 'source' => 'Source', 'employment' => 'Employment'];
    $pretty = [
        'type' => ['alumnus' => 'Alumni only', 'staff' => 'Staff only', 'alumnus_staff' => 'Both alumni and staff', 'alumni_any' => 'Alumni (including staff who are alumni)', 'staff_any' => 'Staff (including alumni who are staff)'],
        'sex' => ['F' => 'Female', 'M' => 'Male'],
        'subscription' => ['subscribed_any' => 'On a subscribed-members list', 'active' => 'Active (portal)', 'arrears' => 'In arrears (portal)', 'unpaid' => 'Unpaid (portal)', 'none' => 'No subscription recorded'],
        'portal' => ['yes' => 'Has an account', 'no' => 'No account yet'],
        'status' => ['approved' => 'Approved members', 'pending' => 'Pending approval', 'rejected' => 'Rejected', 'none' => 'On the register only'],
        'category' => CATEGORY_LABELS,
    ];
    foreach ($labels as $k => $l) {
        if ($has($k)) {
            $desc[] = $l . ': ' . ($pretty[$k][$f[$k]] ?? $f[$k]);
        }
    }
    $sort = $f['sort'] ?? 'guco';
    usort($out, function ($a, $b) use ($sort) {
        return match ($sort) {
            'name' => strcasecmp($a['name'], $b['name']),
            'course' => strcasecmp($a['course'], $b['course']) ?: strcasecmp($a['name'], $b['name']),
            'series' => ((int) $a['grad_series'] <=> (int) $b['grad_series']) ?: strcasecmp($a['name'], $b['name']),
            default => strcmp((string) $a['guco_no'] ?: 'zzz', (string) $b['guco_no'] ?: 'zzz'),
        };
    });
    return [$out, $desc];
}

/** Rows as plain arrays for the chosen columns. */
function member_report_table(array $rows, array $cols): array
{
    return array_map(fn($r) => array_map(fn($c) => (string) ($r[$c] ?? '') . ($c === 'faculty' && !empty($r['faculty_suggested']) ? ' (to confirm)' : ''), $cols), $rows);
}

/* ---------- a tiny ZIP writer (stored files) for Excel and Word ---------- */
function mr_zip(array $files): string
{
    $out = '';
    $central = '';
    $offset = 0;
    foreach ($files as $name => $data) {
        $crc = crc32($data);
        $len = strlen($data);
        $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, 0, 0x21, $crc, $len, $len, strlen($name), 0) . $name . $data;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, 0, 0x21, $crc, $len, $len, strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
        $out .= $local;
        $offset += strlen($local);
    }
    return $out . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($central), $offset, 0);
}

function mr_x(string $s): string
{
    return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function mr_col(int $i): string
{
    $s = '';
    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
        $s = chr(65 + ($i - 1) % 26) . $s;
    }
    return $s;
}

/* ---------- headed paper, shared by the PDF, Word and Excel exports ---------- */
const LETTER_ORG = 'GULU UNIVERSITY CONVOCATION (GUCO)';
const LETTER_TAGLINE = 'Community Transformation Actualized';
const LETTER_ADDRESS = 'Gulu University, P.O. Box 166, Laroo Road, Gulu City, Uganda';
const LETTER_CONTACT = ['www.guconvocation.com', 'guco@gu.ac.ug', 'Tel: +256 772 959 140'];
const LETTER_LOGO = __DIR__ . '/../assets/img/logo-print.jpg';
const LETTER_LOGO_FAINT = __DIR__ . '/../assets/img/logo-watermark.jpg'; // the same logo already faded, as not every viewer fades images
const LETTER_WATERMARK = 'GUCO CONFIDENTIAL';

/** The line printed in every footer: when the report was made, by whom, and its reference number. */
function report_stamp(array $opts): string
{
    return 'Generated ' . date('j F Y \a\t H:i') . (!empty($opts['by']) ? ' by ' . $opts['by'] : '')
        . (!empty($opts['ref']) ? ' | Ref: ' . $opts['ref'] : '') . ' | Confidential: contains personal data';
}

/** Relative column widths from the longest text in each column. */
function report_widths(array $head, array $rows): array
{
    $max = array_fill(0, count($head), 0);
    foreach (array_merge([$head], array_slice($rows, 0, 400)) as $n => $r) {
        foreach (array_values($r) as $i => $v) {
            // A heading may wrap onto two lines, so only its longest word has to fit.
            $len = $n === 0 ? max(array_map('mb_strlen', preg_split('/\s+/u', (string) $v) ?: [''])) : mb_strlen((string) $v);
            $max[$i] = max($max[$i], min($len, 42));
        }
    }
    return array_map(fn($m) => max(4, $m), $max);
}

function member_report_xlsx(string $title, array $head, array $rows, string $subtitle, array $opts = []): string
{
    $cells = function (array $row, int $r, int $style) {
        $x = '';
        foreach (array_values($row) as $i => $v) {
            $x .= '<c r="' . mr_col($i) . $r . '" t="inlineStr"' . ($style ? ' s="' . $style . '"' : '') . '><is><t xml:space="preserve">' . mr_x((string) $v) . '</t></is></c>';
        }
        return '<row r="' . $r . '">' . $x . '</row>';
    };
    $top = [[LETTER_ORG, 2], [LETTER_ADDRESS . ' | ' . implode(' | ', LETTER_CONTACT), 3], [$title, 2], [$subtitle, 3], [report_stamp($opts), 3]];
    $headRow = count($top) + 1;
    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><sheetViews><sheetView workbookViewId="0"><pane ySplit="' . $headRow . '" topLeftCell="A' . ($headRow + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
    foreach (report_widths($head, $rows) as $i => $w) {
        $sheet .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . max(7, min(46, $w + 3)) . '" customWidth="1"/>';
    }
    $sheet .= '</cols><sheetData>';
    foreach ($top as $n => [$text, $style]) {
        $sheet .= $cells([$text], $n + 1, $style);
    }
    $sheet .= $cells($head, $headRow, 1);
    foreach (array_values($rows) as $n => $r) {
        $sheet .= $cells($r, $headRow + 1 + $n, 4);
    }
    $sheet .= '</sheetData><autoFilter ref="A' . $headRow . ':' . mr_col(count($head) - 1) . (count($rows) + $headRow) . '"/>'
        . '<printOptions horizontalCentered="1"/><pageMargins left="0.3" right="0.3" top="0.7" bottom="0.7" header="0.3" footer="0.3"/>'
        . '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
        . '<headerFooter><oddHeader>' . mr_x('&L&B' . LETTER_ORG . '&R' . LETTER_WATERMARK) . '</oddHeader><oddFooter>' . mr_x('&L&8' . str_replace('&', '&&', report_stamp($opts)) . '&R&8Page &P of &N') . '</oddFooter></headerFooter></worksheet>';
    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="4"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="14"/><color rgb="FF14532D"/><name val="Calibri"/></font><font><sz val="9"/><color rgb="FF555555"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF14532D"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="5"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs></styleSheet>';
    return mr_zip([
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets><definedNames><definedName name="_xlnm.Print_Titles" localSheetId="0">Report!$' . $headRow . ':$' . $headRow . '</definedName></definedNames></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/worksheets/sheet1.xml' => $sheet,
        'xl/styles.xml' => $styles,
    ]);
}

function member_report_docx(string $title, array $head, array $rows, string $subtitle, array $opts = []): string
{
    $n = max(1, count($head));
    $total = 15398; // usable width in twentieths of a point: landscape A4 with 12.7 mm margins
    $rel = report_widths($head, $rows);
    $sum = array_sum($rel);
    $w = array_map(fn($x) => (int) floor($total * $x / $sum), $rel);
    $run = function (string $text, int $size, string $color = '1A1A1A', bool $bold = false) {
        return '<w:r><w:rPr>' . ($bold ? '<w:b/>' : '') . '<w:color w:val="' . $color . '"/><w:sz w:val="' . $size . '"/></w:rPr><w:t xml:space="preserve">' . mr_x($text) . '</w:t></w:r>';
    };
    $para = fn(string $runs, string $extra = '') => '<w:p><w:pPr>' . $extra . '<w:spacing w:before="0" w:after="20"/></w:pPr>' . $runs . '</w:p>';
    $cell = function (string $text, bool $header, int $width) use ($run, $para) {
        $fill = $header ? '<w:shd w:val="clear" w:color="auto" w:fill="14532D"/>' : '';
        return '<w:tc><w:tcPr><w:tcW w:w="' . $width . '" w:type="dxa"/>' . $fill . '</w:tcPr>' . $para($run($text, 15, $header ? 'FFFFFF' : '1A1A1A', $header)) . '</w:tc>';
    };
    $tr = function (array $r, bool $header) use ($cell, $w) {
        $x = '';
        foreach (array_values($r) as $i => $v) {
            $x .= $cell((string) $v, $header, $w[$i]);
        }
        return '<w:tr><w:trPr><w:cantSplit/>' . ($header ? '<w:tblHeader/>' : '') . '</w:trPr>' . $x . '</w:tr>';
    };
    $body = $para($run($title, 28, '14532D', true)) . $para($run($subtitle, 17, '555555'))
        . '<w:tbl><w:tblPr><w:tblW w:w="' . array_sum($w) . '" w:type="dxa"/><w:tblBorders><w:top w:val="single" w:sz="4" w:color="BBBBBB"/><w:left w:val="single" w:sz="4" w:color="BBBBBB"/><w:bottom w:val="single" w:sz="4" w:color="BBBBBB"/><w:right w:val="single" w:sz="4" w:color="BBBBBB"/><w:insideH w:val="single" w:sz="4" w:color="DDDDDD"/><w:insideV w:val="single" w:sz="4" w:color="DDDDDD"/></w:tblBorders><w:tblLayout w:type="fixed"/><w:tblCellMar><w:left w:w="60" w:type="dxa"/><w:right w:w="60" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid>'
        . implode('', array_map(fn($x) => '<w:gridCol w:w="' . $x . '"/>', $w)) . '</w:tblGrid>' . $tr($head, true);
    foreach ($rows as $r) {
        $body .= $tr($r, false);
    }
    $body .= '</w:tbl>';
    if (!$rows) {
        $body .= $para($run('No records match these filters.', 18));
    }
    if (!empty($opts['signoff'])) {
        $body .= $para('') . $para($run('Certified by (General Secretary): ______________________    Signature: ______________    Date: ____________', 18), '<w:keepNext/>')
            . $para('') . $para($run('Returning Officer: ____________________________________    Signature: ______________    Date: ____________', 18));
    }
    $body .= '<w:sectPr><w:headerReference w:type="default" r:id="rIdH"/><w:footerReference w:type="default" r:id="rIdF"/><w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/><w:pgMar w:top="1900" w:right="720" w:bottom="900" w:left="720" w:header="360" w:footer="360" w:gutter="0"/></w:sectPr>';

    $ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office"';
    $logo = is_file(LETTER_LOGO) ? (string) file_get_contents(LETTER_LOGO) : '';
    $img = $logo === '' ? '' : '<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="720000" cy="720000"/><wp:docPr id="1" name="GUCO logo"/><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="0" name="logo.jpg"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="rIdImg"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="720000" cy="720000"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>';
    $mark = '<w:r><w:pict><v:shapetype id="_x0000_t136" coordsize="21600,21600" o:spt="136" adj="10800" path="m@7,l@8,m@5,21600l@6,21600e"><v:path textpathok="t"/><v:textpath on="t" fitshape="t"/></v:shapetype>'
        . '<v:shape id="PowerPlusWaterMarkObject1" type="#_x0000_t136" style="position:absolute;margin-left:0;margin-top:0;width:560pt;height:80pt;rotation:330;z-index:-251654144;mso-position-horizontal:center;mso-position-horizontal-relative:margin;mso-position-vertical:center;mso-position-vertical-relative:margin" fillcolor="#14532d" stroked="f"><v:fill opacity=".09"/><v:textpath style="font-family:&quot;Arial&quot;;font-size:1pt;font-weight:bold" string="' . mr_x(LETTER_WATERMARK) . '"/></v:shape></w:pict></w:r>';
    $hcell = fn(int $width, string $content) => '<w:tc><w:tcPr><w:tcW w:w="' . $width . '" w:type="dxa"/><w:vAlign w:val="center"/></w:tcPr>' . $content . '</w:tc>';
    $header = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr ' . $ns . '>'
        . '<w:tbl><w:tblPr><w:tblW w:w="' . $total . '" w:type="dxa"/><w:tblLayout w:type="fixed"/><w:tblBorders><w:bottom w:val="single" w:sz="18" w:color="14532D"/></w:tblBorders></w:tblPr><w:tblGrid><w:gridCol w:w="1350"/><w:gridCol w:w="10500"/><w:gridCol w:w="3548"/></w:tblGrid><w:tr>'
        . $hcell(1350, $para($img))
        . $hcell(10500, $para($run(LETTER_ORG, 30, '14532D', true)) . $para($run(LETTER_TAGLINE, 17, 'B7791F', true)) . $para($run(LETTER_ADDRESS, 16, '444444')))
        . $hcell(3548, implode('', array_map(fn($c) => $para($run($c, 16, '444444'), '<w:jc w:val="right"/>'), LETTER_CONTACT)))
        . '</w:tr></w:tbl>' . $para($mark, '<w:pBdr><w:top w:val="single" w:sz="12" w:space="1" w:color="F2B807"/></w:pBdr>') . '</w:hdr>';
    $field = fn(string $f) => '<w:fldSimple w:instr=" ' . $f . ' ">' . $run('1', 15, '555555') . '</w:fldSimple>';
    $footer = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:ftr ' . $ns . '>'
        . $para($run(LETTER_ORG . ' | ' . LETTER_ADDRESS . ' | ' . LETTER_CONTACT[0], 15, '14532D', true), '<w:pBdr><w:top w:val="single" w:sz="12" w:space="4" w:color="F2B807"/></w:pBdr><w:jc w:val="center"/>')
        . $para($run(report_stamp($opts) . ' | Page ', 15, '555555') . $field('PAGE') . $run(' of ', 15, '555555') . $field('NUMPAGES'), '<w:jc w:val="center"/>') . '</w:ftr>';

    $rel = fn(array $items) => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . implode('', array_map(fn($i) => '<Relationship Id="' . $i[0] . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/' . $i[1] . '" Target="' . $i[2] . '"/>', $items)) . '</Relationships>';
    $type = fn(string $part, string $kind) => '<Override PartName="/word/' . $part . '.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.' . $kind . '+xml"/>';
    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="jpg" ContentType="image/jpeg"/>' . $type('document', 'document.main') . $type('header1', 'header') . $type('footer1', 'footer') . '</Types>',
        '_rels/.rels' => $rel([['rId1', 'officeDocument', 'word/document.xml']]),
        'word/document.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document ' . $ns . '><w:body>' . $body . '</w:body></w:document>',
        'word/_rels/document.xml.rels' => $rel([['rIdH', 'header', 'header1.xml'], ['rIdF', 'footer', 'footer1.xml']]),
        'word/header1.xml' => $header,
        'word/footer1.xml' => $footer,
    ];
    if ($logo !== '') {
        $files['word/_rels/header1.xml.rels'] = $rel([['rIdImg', 'image', 'media/logo.jpg']]);
        $files['word/media/logo.jpg'] = $logo;
    }
    return mr_zip($files);
}

/* ---------- a small PDF writer: A4 landscape headed paper, watermark, footer and a table with wrapped cells ---------- */
function member_report_pdf(string $title, array $head, array $rows, string $subtitle, array $opts = []): string
{
    $W = 842.0; $H = 595.0; $mx = 28.0; $top = 132.0; $bottom = 48.0; $fs = 7.5; $lh = 9.5; $pad = 3.0;
    $enc = fn($s) => (string) iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
    $esc = fn($s) => str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $enc($s));
    $cw = 0.54 * $fs; // average character width
    $text = fn(float $x, float $y, string $s, float $size, string $rgb = '0.1 0.1 0.1', bool $bold = false) =>
        sprintf("%s rg BT /F%d %.1f Tf 1 0 0 1 %.2f %.2f Tm (%s) Tj ET\n", $rgb, $bold ? 2 : 1, $size, $x, $y, $esc($s));
    $green = '0.078 0.325 0.176';
    $grey = '0.3 0.3 0.3';
    $n = count($head);
    $avail = $W - 2 * $mx;
    $want = array_map(fn($m) => $m * $cw + 2 * $pad, report_widths($head, $rows));
    $scale = min(1.6, $avail / array_sum($want));
    $cols = array_map(fn($w) => $w * $scale, $want);
    if (array_sum($cols) < $avail) {
        $cols = array_map(fn($w) => $w * $avail / array_sum($cols), $cols);
    }
    $wrap = function (string $value, float $width) use ($cw, $pad) {
        $per = max(3, (int) floor(($width - 2 * $pad) / $cw + 0.01));
        $lines = [];
        foreach (preg_split('/\s+/u', trim($value)) ?: [''] as $word) {
            while (mb_strlen($word) > $per) {
                $lines[] = mb_substr($word, 0, $per);
                $word = mb_substr($word, $per);
            }
            $last = count($lines) - 1;
            if ($last >= 0 && mb_strlen($lines[$last]) + 1 + mb_strlen($word) <= $per) {
                $lines[$last] .= ' ' . $word;
            } else {
                $lines[] = $word;
            }
        }
        return array_slice($lines ?: [''], 0, 4);
    };
    $rowHeight = function (array $r) use ($cols, $wrap, $lh, $pad) {
        $lines = 1;
        foreach (array_values($r) as $i => $v) {
            $lines = max($lines, count($wrap((string) $v, $cols[$i])));
        }
        return $lines * $lh + 2 * $pad - 1;
    };
    $pages = [];
    $cur = '';
    $y = $H - $top;
    $drawRow = function (array $r, bool $header) use (&$cur, &$y, $cols, $wrap, $rowHeight, $esc, $fs, $lh, $pad, $mx, $green) {
        $h = $rowHeight($r);
        if ($header) {
            $cur .= sprintf("%s rg %.2f %.2f %.2f %.2f re f\n", $green, $mx, $y - $h, array_sum($cols), $h);
        }
        $x = $mx;
        foreach (array_values($r) as $i => $v) {
            $cur .= $header ? "1 1 1 rg\nBT /F2 $fs Tf " : "0.1 0.1 0.1 rg\nBT /F1 $fs Tf ";
            foreach ($wrap((string) $v, $cols[$i]) as $k => $line) {
                $cur .= sprintf("1 0 0 1 %.2f %.2f Tm (%s) Tj ", $x + $pad, $y - $pad - $lh * ($k + 1) + 2.5, $esc($line));
            }
            $cur .= "ET\n";
            $x += $cols[$i];
        }
        $y -= $h;
        $cur .= sprintf("0.82 0.86 0.83 RG 0.4 w %.2f %.2f m %.2f %.2f l S\n", $mx, $y, $mx + array_sum($cols), $y);
    };
    $newPage = function () use (&$pages, &$cur, &$y, $H, $top, $head, $drawRow) {
        if ($cur !== '') {
            $pages[] = $cur;
        }
        $cur = '';
        $y = $H - $top;
        $drawRow($head, true);
    };
    $newPage();
    foreach ($rows as $r) {
        if ($y - $rowHeight($r) < $bottom) {
            $newPage();
        }
        $drawRow($r, false);
    }
    if (!$rows) {
        $cur .= $text($mx, $y - 18, 'No records match these filters.', 9);
    }
    if (!empty($opts['signoff'])) {
        if ($y - 62 < $bottom) {
            $newPage();
        }
        $cur .= $text($mx, $y - 28, 'Certified by (General Secretary): ______________________      Signature: ______________      Date: ____________', 9)
            . $text($mx, $y - 54, 'Returning Officer: ____________________________________      Signature: ______________      Date: ____________', 9);
    }
    $pages[] = $cur;

    $logo = null;
    if (is_file(LETTER_LOGO) && ($size = getimagesize(LETTER_LOGO))) {
        $logo = ['data' => (string) file_get_contents(LETTER_LOGO), 'w' => $size[0], 'h' => $size[1]];
    }
    $faint = $logo && is_file(LETTER_LOGO_FAINT) && ($faintSize = getimagesize(LETTER_LOGO_FAINT))
        ? ['data' => (string) file_get_contents(LETTER_LOGO_FAINT), 'w' => $faintSize[0], 'h' => $faintSize[1]] : null;
    $count = count($pages);
    $subLines = [];
    foreach (preg_split('/\R/', wordwrap($subtitle, 175, "\n", true)) as $line) {
        $subLines[] = $line;
    }
    foreach ($pages as $p => &$content) {
        // Headed paper.
        $letter = $logo ? sprintf("q 54 0 0 54 %.2f %.2f cm /Im1 Do Q\n", $mx, $H - 74) : '';
        $tx = $logo ? $mx + 66 : $mx;
        $letter .= $text($tx, $H - 36, LETTER_ORG, 16, $green, true)
            . $text($tx, $H - 50, LETTER_TAGLINE, 9, '0.72 0.47 0.12', true)
            . $text($tx, $H - 63, LETTER_ADDRESS, 8.5, $grey);
        foreach (LETTER_CONTACT as $i => $line) {
            $letter .= $text($W - $mx - 118, $H - 36 - 13 * $i, $line, 8.5, $grey);
        }
        $letter .= sprintf("%s rg %.2f %.2f %.2f 2.6 re f\n", $green, $mx, $H - 82, $avail)
            . sprintf("0.949 0.722 0.027 rg %.2f %.2f %.2f 1.4 re f\n", $mx, $H - 85, $avail)
            . $text($mx, $H - 101, $title, 12.5, $green, true);
        foreach (array_slice($subLines, 0, 2) as $i => $line) {
            $letter .= $text($mx, $H - 113 - 10 * $i, $line, 8, $grey);
        }
        // Footer.
        $foot = sprintf("0.949 0.722 0.027 rg %.2f 36 %.2f 1.4 re f\n", $mx, $avail)
            . $text($mx, 24, LETTER_ORG . '  |  ' . LETTER_ADDRESS . '  |  ' . LETTER_CONTACT[0], 7.5, $green, true)
            . $text($mx, 13, report_stamp($opts), 7.5, $grey)
            . $text($W - $mx - 52, 13, 'Page ' . ($p + 1) . ' of ' . $count, 7.5, $grey);
        // Watermark: the faded logo behind the table and the words faintly across the page.
        $a = deg2rad(28);
        $under = $faint ? sprintf("q 300 0 0 300 %.2f %.2f cm /Im2 Do Q\n", ($W - 300) / 2, ($H - 300) / 2 - 25) : '';
        $water = sprintf("q /GS1 gs 0.078 0.325 0.176 rg BT /F2 54 Tf %.4f %.4f %.4f %.4f 150 120 Tm (%s) Tj ET Q\n", cos($a), sin($a), -sin($a), cos($a), $esc(LETTER_WATERMARK));
        $content = $under . $letter . $content . $foot . $water;
    }
    unset($content);

    $objs = [];
    $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    $objs[5] = '<< /Type /ExtGState /ca 0.09 /CA 0.09 >>';
    $image = fn(?array $im) => $im ? '<< /Type /XObject /Subtype /Image /Width ' . $im['w'] . ' /Height ' . $im['h'] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($im['data']) . " >>\nstream\n" . $im['data'] . "\nendstream" : '<< >>';
    $objs[6] = $image($logo);
    $objs[7] = $image($faint);
    $xobjects = ($logo ? ' /Im1 6 0 R' : '') . ($faint ? ' /Im2 7 0 R' : '');
    $resources = '<< /Font << /F1 3 0 R /F2 4 0 R >> /ExtGState << /GS1 5 0 R >>' . ($xobjects ? ' /XObject <<' . $xobjects . ' >>' : '') . ' >>';
    $kids = [];
    foreach ($pages as $i => $content) {
        $pg = 8 + $i * 2;
        $kids[] = $pg . ' 0 R';
        $objs[$pg] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources ' . $resources . ' /Contents ' . ($pg + 1) . ' 0 R >>';
        $objs[$pg + 1] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "endstream";
    }
    $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $count . ' >>';
    ksort($objs);
    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objs as $num => $body) {
        $offsets[$num] = strlen($pdf);
        $pdf .= "$num 0 obj\n$body\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= 'xref' . "\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
    foreach ($offsets as $o) {
        $pdf .= sprintf("%010d 00000 n \n", $o);
    }
    return $pdf . 'trailer << /Size ' . (count($objs) + 1) . ' /Root 1 0 R >>' . "\nstartxref\n$xref\n%%EOF";
}

/** Sends the report as a download. $opts: by (who generated it), ref, signoff (signature lines), file (name stem). */
function member_report_send(string $format, string $title, array $head, array $rows, string $subtitle, array $opts = []): void
{
    $opts['ref'] ??= 'GUCO/RPT/' . date('Ymd-His');
    $base = 'guco-' . ($opts['file'] ?? 'members') . '-' . date('Ymd-His');
    if ($format === 'csv') {
        csv_download($base . '.csv', $head, $rows);
    }
    $types = [
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', fn() => member_report_xlsx($title, $head, $rows, $subtitle, $opts)],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', fn() => member_report_docx($title, $head, $rows, $subtitle, $opts)],
        'pdf' => ['application/pdf', fn() => member_report_pdf($title, $head, $rows, $subtitle, $opts)],
    ];
    if (!isset($types[$format])) {
        return;
    }
    $data = $types[$format][1]();
    header('Content-Type: ' . $types[$format][0]);
    header('Content-Disposition: attachment; filename="' . $base . '.' . $format . '"');
    header('Content-Length: ' . strlen($data));
    header('Cache-Control: private, no-store');
    echo $data;
    exit;
}
