<?php
const CATEGORY_CODES = ['founder' => 'FDR', 'ordinary' => 'ORD', 'honorary' => 'HON', 'life' => 'LIF'];

const QUALIFICATION_LEVELS = [
    'Certificate', 'Diploma', 'Bachelor\'s degree', 'Postgraduate diploma', 'Master\'s degree', 'PhD', 'Other',
];

const EMPLOYMENT_LABELS = [
    'employed' => 'Employed', 'self_employed' => 'Self-employed', 'unemployed' => 'Unemployed / seeking work',
    'student' => 'Further studies', 'retired' => 'Retired', 'other' => 'Other',
];

const GENDER_LABELS = ['female' => 'Female', 'male' => 'Male', 'other' => 'Other', 'undisclosed' => 'Prefer not to say'];

const MEMBER_TYPES = ['alumni' => 'Alumni (graduate of Gulu University)', 'staff' => 'Staff of Gulu University'];

const STAFF_TERMS = ['permanent' => 'Permanent', 'contract' => 'Contract', 'part_time' => 'Part-time', 'visiting' => 'Visiting', 'other' => 'Other'];

const STAFF_STATUS = ['current' => 'Currently serving', 'retired' => 'Retired', 'former' => 'Left the University'];

const PAYMENT_METHODS = ['Mobile money', 'Bank deposit / transfer', 'Cash at the Secretariat', 'Other'];

const MEMBER_INTERESTS = [
    'Mentorship', 'Fundraising', 'Events and networking', 'Community service', 'Research and academic support',
    'Sports', 'Career opportunities', 'Communications',
];

/** Display form of the auto-generated member number, e.g. M-000012. */
function member_no_label($n): string
{
    return $n ? 'M-' . str_pad((string) $n, 6, '0', STR_PAD_LEFT) : '';
}

/** Next free member number. Retries on a unique-key collision. */
function next_member_no(): int
{
    // Numbers already used anywhere (members, the register of existing members, numbers kept by claimed records) are reserved,
    // so a new member always continues from the highest one.
    return (int) db()->query("SELECT GREATEST(
        COALESCE((SELECT MAX(member_no) FROM member_profiles), 0),
        COALESCE((SELECT MAX(CAST(SUBSTRING(legacy_guco_no, 6) AS UNSIGNED)) FROM member_profiles WHERE legacy_guco_no LIKE 'GUCO-%'), 0),
        COALESCE((SELECT MAX(CAST(SUBSTRING(guco_no, 6) AS UNSIGNED)) FROM legacy_members WHERE guco_no LIKE 'GUCO-%'), 0)) + 1")->fetchColumn();
}

/** Membership ID issued on approval, e.g. GUCO/ORD/2026/000012. */
function make_membership_id(string $category, int $memberNo): string
{
    return 'GUCO/' . (CATEGORY_CODES[$category] ?? 'MEM') . '/' . date('Y') . '/' . str_pad((string) $memberNo, 6, '0', STR_PAD_LEFT);
}

/** The registration payment details from Admin > Settings, for public pages; empty until they are set. */
function payment_card(): string
{
    $text = trim(setting('payment_instructions'));
    return $text === '' ? '' : '<section class="pay-card" aria-label="Registration payment details"><span class="pc-ic">' . icon('wallet', 28) . '</span>'
        . '<div><h2>Registration payment details</h2><p>' . nl2br(e($text)) . '</p></div>'
        . '<a class="btn" href="' . url('register.php') . '">Register now</a></section>';
}

/** Dues under Article 9 of the Constitution, per category. Admin > Settings holds the figures, as a general meeting may revise them. */
function category_fees(): array
{
    $fees = [];
    foreach (['founder' => 100000, 'ordinary' => 20000, 'honorary' => 200000, 'life' => 400000] as $k => $constitution) {
        $set = (int) preg_replace('/\D/', '', setting('fee_' . $k));
        $fees[$k] = $set > 0 ? $set : $constitution;
    }
    return $fees;
}

/** Subscriptions and cards end on 31 December: the end of the year the given date falls in. */
function year_end(?string $date): ?string
{
    $t = $date ? strtotime($date) : false;
    return $t ? date('Y', $t) . '-12-31' : null;
}

/**
 * Card state for a user+profile row: none | valid | expired | revoked.
 * Every card runs to 31 December. Ordinary members' cards end with the year they have paid for; the other categories
 * never lapse, and their card simply shows the end of the current year.
 */
function card_state(array $m): array
{
    if (($m['card_status'] ?? 'none') === 'revoked') {
        return ['state' => 'revoked', 'label' => 'Revoked', 'until' => null];
    }
    if (empty($m['membership_id']) || ($m['status'] ?? '') !== 'approved' || ($m['card_status'] ?? 'none') !== 'active') {
        return ['state' => 'none', 'label' => 'Not issued', 'until' => null];
    }
    if ($m['category'] === 'ordinary') {
        $until = year_end(($m['paid_until'] ?? null) ?: ($m['approved_at'] ?? null) ?: date('Y-m-d'));
        if (($m['subscription_status'] ?? '') === 'arrears' || $until < date('Y-m-d')) {
            return ['state' => 'expired', 'label' => 'Expired - renewal due', 'until' => $until];
        }
        return ['state' => 'valid', 'label' => 'Valid', 'until' => $until];
    }
    return ['state' => 'valid', 'label' => 'Valid', 'until' => year_end(date('Y-m-d'))];
}

/**
 * Stores an uploaded file outside the web root (storage/members) and returns its stored name.
 * $kind: 'photo' accepts images; 'proof' accepts images or PDF. Pictures up to 12MB (large ones are shrunk), PDF up to 5MB.
 */
function save_private_file(array $file, string $kind): ?array
{
    $GLOBALS['upload_problem'] = null;
    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err !== UPLOAD_ERR_OK) {
        $GLOBALS['upload_problem'] = in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'The file is larger than this server accepts. Choose a smaller picture.'
            : 'The file did not upload completely. Please try again.';
        return null;
    }
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if ($kind === 'proof') {
        $types['application/pdf'] = 'pdf';
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    // Pictures are shrunk after upload, so phone camera pictures are welcome.
    $max = $mime === 'application/pdf' ? 5 * 1024 * 1024 : 12 * 1024 * 1024;
    if (!isset($types[$mime])) {
        // iPhones save HEIC pictures, sometimes under a .jpg name, which browsers cannot show.
        $GLOBALS['upload_problem'] = preg_match('~^image/hei[cf]~', (string) $mime) || preg_match('~\.hei[cf]$~i', (string) $file['name'])
            ? 'This is an iPhone HEIC picture. Take a screenshot of it and upload the screenshot, or save it as JPG.'
            : ($kind === 'photo' ? 'The photo must be a JPG, PNG or WebP picture.' : 'The file must be a JPG, PNG, WebP or PDF.');
        return null;
    }
    if ($file['size'] > $max) {
        $GLOBALS['upload_problem'] = 'The file is too large (limit ' . ($max / 1048576) . 'MB).';
        return null;
    }
    $dir = dirname(config('storage_dir')) . '/members';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        $GLOBALS['upload_problem'] = 'The server could not create the folder for member files. Please tell the site administrator.';
        error_log('GUCO: cannot create ' . $dir);
        return null;
    }
    $ext = $types[$mime];
    $shrunk = null;
    // A small proof is kept exactly as sent; a large one stays big enough to read the receipt.
    if ($mime !== 'application/pdf' && ($kind === 'photo' || $file['size'] > 2 * 1024 * 1024) && function_exists('imagecreatefromstring')) {
        $shrunk = shrink_photo($file['tmp_name'], $mime, $kind === 'photo' ? 800 : 2000);
        if ($shrunk !== null) {
            $ext = 'jpg';
        }
    }
    $name = $kind . '-' . bin2hex(random_bytes(10)) . '.' . $ext;
    $ok = $shrunk !== null ? (@file_put_contents("$dir/$name", $shrunk) !== false) : @move_uploaded_file($file['tmp_name'], "$dir/$name");
    if (!$ok) {
        $GLOBALS['upload_problem'] = 'The server could not save the file (folder not writable). Please tell the site administrator.';
        error_log('GUCO: cannot write ' . "$dir/$name");
        return null;
    }
    return ['name' => $name, 'original' => mb_substr(basename($file['name']), 0, 190)];
}

/** Why the last save_private_file() call failed, for showing to the person. */
function upload_problem(string $fallback = 'The file could not be saved.'): string
{
    return $GLOBALS['upload_problem'] ?? $fallback;
}

/** Returns the picture as a JPEG no larger than $side pixels, turned upright; null if it cannot be processed. */
function shrink_photo(string $path, string $mime, int $side = 800): ?string
{
    try {
        $data = @file_get_contents($path);
        $im = $data ? @imagecreatefromstring($data) : false;
        if (!$im) {
            return null;
        }
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $rot = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
            if ($rot) {
                $im = imagerotate($im, $rot, 0) ?: $im;
            }
        }
        $w = imagesx($im);
        $h = imagesy($im);
        $scale = min(1, $side / max($w, $h));
        if ($scale < 1) {
            $im = imagescale($im, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))) ?: $im;
        }
        $flat = imagecreatetruecolor(imagesx($im), imagesy($im));
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $im, 0, 0, 0, 0, imagesx($im), imagesy($im));
        ob_start();
        imagejpeg($flat, null, 85);
        $out = ob_get_clean();
        return $out !== '' && $out !== false ? $out : null;
    } catch (Throwable $e) {
        return null;
    }
}

function member_file_url(string $type, int $id): string
{
    return url('member_file.php?type=' . $type . '&id=' . $id);
}

/** Initials or photo for a member, used on the card and portal. */
function member_avatar(array $m, string $class = 'avatar'): string
{
    if (!empty($m['photo']) && !empty($m['user_id'])) {
        return '<img class="' . e($class) . '" src="' . e(member_file_url('photo', (int) $m['user_id'])) . '" alt="Photo of ' . e($m['full_name'] ?? 'member') . '">';
    }
    $ini = '';
    foreach (preg_split('/\s+/', trim($m['full_name'] ?? '')) as $w) {
        $ini .= $w !== '' ? mb_strtoupper(mb_substr($w, 0, 1)) : '';
    }
    return '<span class="' . e($class) . ' initials" role="img" aria-label="' . e($m['full_name'] ?? '') . '">' . e(mb_substr($ini, 0, 2)) . '</span>';
}

/*
 * One email is one account, and the same account can be both staff (admin) and a member.
 * A staff account is already "approved", so its application counts as waiting until the Membership ID is issued.
 */
const AWAITING_MEMBERSHIP = "(u.status = 'pending' OR (u.role <> 'member' AND u.status = 'approved' AND p.member_no IS NOT NULL AND p.membership_id IS NULL))";

/* Accounts listed under Members: ordinary accounts, and staff who also hold or have applied for a membership. */
const MEMBER_ACCOUNTS = "(u.role = 'member' OR p.member_no IS NOT NULL OR p.membership_id IS NOT NULL)";

/*
 * Fully subscribed and paid up: approved, card active, subscription paid, and for ordinary members the paid year has not
 * ended. Includes members who are also staff.
 */
const PAID_UP_MEMBERS = "(u.status = 'approved' AND p.membership_id IS NOT NULL AND p.card_status = 'active' AND p.subscription_status = 'active'
    AND (p.category <> 'ordinary' OR YEAR(COALESCE(p.paid_until, p.approved_at, CURDATE())) >= YEAR(CURDATE())))";

/* Approved members, and an account's application status as a member. Both need users u joined to member_profiles p. */
const APPROVED_MEMBERS = "(u.status = 'approved' AND (u.role = 'member' OR p.membership_id IS NOT NULL))";
const MEMBER_STATUS = "IF(u.role <> 'member' AND u.status = 'approved' AND p.member_no IS NOT NULL AND p.membership_id IS NULL, 'pending', u.status)";

/** A staff account that has no membership yet, so one can be added to it. */
function can_add_membership(?array $u): bool
{
    return $u && $u['role'] !== 'member' && $u['status'] !== 'rejected'
        && !q('SELECT 1 FROM member_profiles WHERE user_id = ? AND member_no IS NOT NULL', [$u['id']])->fetch();
}

/**
 * Approves an application: issues the membership ID and activates the card.
 * Returns an error string, or null on success. A verified payment is required unless $waive is true.
 */
function approve_member(int $userId, bool $waive): ?string
{
    $m = q('SELECT u.id, u.email, u.full_name, u.status, p.* FROM users u JOIN member_profiles p ON p.user_id = u.id WHERE u.id = ?', [$userId])->fetch();
    if (!$m) {
        return 'Member not found.';
    }
    $paid = (int) q("SELECT COUNT(*) FROM member_payments WHERE user_id = ? AND status = 'verified'", [$userId])->fetchColumn();
    if (!$paid && !$waive) {
        return 'Verify the proof of payment first, or tick "approve without payment" for a waiver.';
    }
    $no = (int) $m['member_no'] ?: next_member_no();
    $mid = $m['membership_id'] ?: make_membership_id($m['category'], $no);
    q("UPDATE users SET status = 'approved' WHERE id = ?", [$userId]);
    if ($m['category'] === 'ordinary' && !$m['paid_until']) {
        q('UPDATE member_profiles SET paid_until = ? WHERE user_id = ?', [year_end(date('Y-m-d')), $userId]);
    }
    q("UPDATE member_profiles SET member_no = ?, membership_id = ?, approved_at = COALESCE(approved_at, NOW()),
        card_status = 'active', card_issued_at = COALESCE(card_issued_at, NOW()), card_revoked_at = NULL, card_revoke_reason = NULL WHERE user_id = ?",
        [$no, $mid, $userId]);
    chapter_sync($userId);
    audit('approve_member', "{$m['email']} -> $mid" . ($paid ? '' : ' (payment waived)'));
    notify($userId, 'Membership approved', "Your Membership ID is $mid. Your card is ready.", 'member/card.php');
    portal_approved_mail($m['full_name'], $m['email'], $mid);
    return null;
}

/**
 * Permanently deletes a member account so the person can register afresh. Returns an error message, or null when done.
 * Only ordinary member accounts can be removed here (staff are managed under Users & roles).
 */
function delete_member_account(int $userId): ?string
{
    $u = q('SELECT id, email, role FROM users WHERE id = ?', [$userId])->fetch();
    if (!$u) {
        return 'Member not found.';
    }
    if ($u['role'] !== 'member') {
        return 'This is a staff account. Manage it under Users & roles.';
    }
    $files = q('SELECT photo FROM member_profiles WHERE user_id = ? UNION SELECT proof_file FROM member_payments WHERE user_id = ?', [$userId, $userId])->fetchAll(PDO::FETCH_COLUMN);
    $pdo = db();
    $pdo->beginTransaction();
    // A number the website created for this registration is removed; an entry from the old register becomes unclaimed again.
    q("DELETE FROM legacy_members WHERE claimed_user_id = ? AND source LIKE 'Website registration%'", [$userId]);
    q("UPDATE legacy_members SET status = IF(guco_no IN (SELECT guco_no FROM (SELECT guco_no FROM legacy_members GROUP BY guco_no HAVING COUNT(*) > 1) d), 'disputed', 'unclaimed'),
        claimed_user_id = NULL, claimed_at = NULL WHERE claimed_user_id = ?", [$userId]);
    foreach (['notifications', 'mentorship_profiles', 'job_applications'] as $table) {
        q("DELETE FROM $table WHERE user_id = ?", [$userId]);
    }
    q('DELETE FROM event_registrations WHERE user_id = ? OR email = ?', [$userId, $u['email']]);
    q('DELETE FROM login_attempts WHERE email = ?', [$u['email']]);
    // Profile, payments, chapter membership and projects go with the account.
    q('DELETE FROM users WHERE id = ?', [$userId]);
    $pdo->commit();
    foreach (array_filter($files) as $file) {
        $path = dirname(config('storage_dir')) . '/members/' . basename($file);
        if (is_file($path)) {
            @unlink($path);
        }
    }
    audit('delete_member', "{$u['email']} (id $userId)");
    return null;
}

/**
 * Default end of subscription cover for a payment: 31 December of the year it was paid, or of the following year for
 * a renewal when that year is already covered. None for the categories that never lapse.
 */
function default_paid_until(array $payment, string $category): ?string
{
    if ($category !== 'ordinary') {
        return null;
    }
    $until = year_end($payment['paid_on'] ?: date('Y-m-d'));
    if (($payment['purpose'] ?? '') === 'renewal') {
        $have = (string) q('SELECT paid_until FROM member_profiles WHERE user_id = ?', [$payment['user_id']])->fetchColumn();
        if ($have >= $until) {
            $until = ((int) $until + 1) . '-12-31';
        }
    }
    return $until;
}

/** Verifies or rejects a member payment; a verified registration/renewal activates the subscription. */
function decide_payment(int $paymentId, string $decision, ?string $paidUntil, string $note): void
{
    $pay = q('SELECT * FROM member_payments WHERE id = ?', [$paymentId])->fetch();
    $me = current_user();
    if (!$pay || !in_array($decision, ['verified', 'rejected'], true)) {
        return;
    }
    q('UPDATE member_payments SET status = ?, admin_note = ?, verified_by = ?, verified_at = NOW() WHERE id = ?',
        [$decision, mb_substr($note, 0, 300), $me['id'], $paymentId]);
    if ($decision === 'verified' && in_array($pay['purpose'], ['registration', 'renewal'], true)) {
        q("UPDATE member_profiles SET subscription_status = 'active', paid_until = ? WHERE user_id = ?", [year_end($paidUntil), $pay['user_id']]);
    }
    notify((int) $pay['user_id'], $decision === 'verified' ? 'Payment verified' : 'Payment not verified', 'UGX ' . number_format((float) $pay['amount']) . ($note !== '' ? ": $note" : ''), 'member/payments.php');
    audit($decision === 'verified' ? 'verify_payment' : 'reject_payment', "payment $paymentId, user {$pay['user_id']}, UGX " . number_format((float) $pay['amount']));
}

/** A readable temporary password (no look-alike characters). */
function temp_password(): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $p = '';
    for ($i = 0; $i < 10; $i++) {
        $p .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $p;
}
