<?php
/**
 * Six-digit codes sent by email: to confirm the address of a new member account, and to reset a password.
 * Staff already receive a code at every sign-in (includes/twofactor.php).
 *
 * If the server cannot send email, set 'email_codes' => false in config.local.php to stop asking new
 * members for a code.
 */
require_once __DIR__ . '/twofactor.php';
require_once __DIR__ . '/portal_mail.php';

const EMAIL_CODE_TRIES = 5;
const EMAIL_CODE_VERIFY_MINUTES = 30;
const EMAIL_CODE_RESET_MINUTES = 30;
const EMAIL_CODE_ADMIN_RESET_MINUTES = 60;

/** False until Admin > Database updates has run, so a fresh deploy keeps working in the meantime. */
function email_codes_ready(): bool
{
    static $ready = null;
    return $ready ??= (bool) q("SHOW TABLES LIKE 'email_codes'")->fetchColumn();
}

/** A new member account must confirm its email address before using the portal. */
function needs_email_code(array $u): bool
{
    return config('email_codes') !== false && email_codes_ready() && ($u['role'] ?? '') === 'member'
        && array_key_exists('email_verified_at', $u) && $u['email_verified_at'] === null
        && (int) ($_SESSION['verify_skip'] ?? 0) !== (int) $u['id'];
}

function email_code_hash(int $uid, string $purpose, string $code): string
{
    return hash_hmac('sha256', "$uid:$purpose:$code", twofa_key());
}

/** Is there a code the user can still enter? */
function email_code_live(int $uid, string $purpose): bool
{
    return (bool) q('SELECT 1 FROM email_codes WHERE user_id = ? AND purpose = ? AND used_at IS NULL AND attempts < ? AND expires_at > NOW()',
        [$uid, $purpose, EMAIL_CODE_TRIES])->fetch();
}

/**
 * Emails a new code, which replaces any earlier one. Returns [sent, message for the person who asked].
 * $purpose: 'verify' or 'reset'. $byAdmin: an administrator pressed the reset button for this user.
 */
function email_code_send(array $u, string $purpose, bool $byAdmin = false): array
{
    $uid = (int) $u['id'];
    q('DELETE FROM email_codes WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
    $recent = (int) q('SELECT COUNT(*) FROM email_codes WHERE user_id = ? AND purpose = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)', [$uid, $purpose])->fetchColumn();
    if ($recent >= ($byAdmin ? 10 : 5)) {
        return [false, 'Too many codes were requested. Please wait an hour and try again.'];
    }
    $reset = $purpose === 'reset';
    $minutes = $byAdmin ? EMAIL_CODE_ADMIN_RESET_MINUTES : ($reset ? EMAIL_CODE_RESET_MINUTES : EMAIL_CODE_VERIFY_MINUTES);
    $code = (string) random_int(100000, 999999);
    q('UPDATE email_codes SET used_at = NOW() WHERE user_id = ? AND purpose = ? AND used_at IS NULL', [$uid, $purpose]);
    q('INSERT INTO email_codes (user_id, purpose, code_hash, expires_at) VALUES (?,?,?,DATE_ADD(NOW(), INTERVAL ' . $minutes . ' MINUTE))',
        [$uid, $purpose, email_code_hash($uid, $purpose, $code)]);

    // The code is kept out of the subject line, because subjects are listed in Admin > Mail log.
    $lead = "Dear {$u['full_name']}, " . ($reset
        ? ($byAdmin ? 'an administrator started a password reset for your account.' : 'we received a request to reset your password.') . ' Enter the code below, then choose a new password.'
        : 'enter the code below to confirm your email address and finish setting up your account.');
    $ok = portal_mail_send($u['email'], $reset ? 'Your GUCO password reset code' : 'Your GUCO confirmation code',
        $reset ? 'Reset your password' : 'Confirm your email address', $lead,
        [['title' => 'Your code', 'facts' => ['Code' => $code, 'Works for' => "$minutes minutes, once only"]],
         ['title' => 'Keep it safe', 'lines' => ['Never share this code with anyone.', $reset ? 'If you did not expect this, ignore this email. Your password has not changed.' : 'If you did not create an account, ignore this email.']]],
        [$reset ? 'Enter the code' : 'Open the website', absolute_url($reset ? 'reset.php' : 'verify_email.php')], 'email-code');
    // On a development computer without a mail server, show the code on screen so the pages can be tried.
    if (!$ok && config('dev_mode')) {
        $_SESSION['dev_code'] = $code;
        $ok = true;
    }
    return $ok
        ? [true, 'We emailed a 6-digit code to ' . twofa_mask_email($u['email']) . '. It works for ' . $minutes . ' minutes. Check your spam folder too.']
        : [false, 'We could not send the email. Please try again later, or contact the Secretariat.'];
}

/** Checks a code and uses it up. $u is null when the email given has no account: it fails the same way. */
function email_code_check(?array $u, string $purpose, string $input): array
{
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);
    $byIp = (int) q("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND email LIKE 'otp:%' AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)", [$ip])->fetchColumn();
    if ($byIp >= 15) {
        return [false, 'Too many wrong codes. Please wait 15 minutes and try again.'];
    }
    $code = preg_replace('/\D/', '', $input);
    $row = $u ? q('SELECT * FROM email_codes WHERE user_id = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1', [$u['id'], $purpose])->fetch() : null;
    if ($row && (int) $row['attempts'] < EMAIL_CODE_TRIES && hash_equals($row['code_hash'], email_code_hash((int) $u['id'], $purpose, $code))) {
        q('UPDATE email_codes SET used_at = NOW() WHERE id = ?', [$row['id']]);
        return [true, ''];
    }
    if ($row) {
        q('UPDATE email_codes SET attempts = attempts + 1 WHERE id = ?', [$row['id']]);
    }
    q('INSERT INTO login_attempts (ip, email) VALUES (?,?)', [$ip, 'otp:' . ($u['id'] ?? 0)]);
    return [false, 'That code is not correct or has expired. Check the latest email, or ask for a new code.'];
}

/**
 * An administrator's "Reset password" button: the account holder gets a code by email and chooses the new password,
 * so the administrator never sees it. Shows the outcome as a message.
 */
function admin_send_reset(array $u): void
{
    if (!email_codes_ready()) {
        flash('Run Admin > Database updates first.', 'error');
        return;
    }
    [$sent, $msg] = email_code_send($u, 'reset', true);
    audit('admin_password_reset', $u['email'] . ($sent ? '' : ' (not sent)'));
    if ($sent) {
        $msg = "A reset code was emailed to {$u['email']}. It works for " . EMAIL_CODE_ADMIN_RESET_MINUTES . ' minutes. Ask them to enter it at ' . absolute_url('reset.php') . ' with their email address and a new password.';
        if (config('dev_mode') && !empty($_SESSION['dev_code'])) {
            $msg .= ' Development mode code: ' . $_SESSION['dev_code'];
            unset($_SESSION['dev_code']);
        }
    }
    flash($msg, $sent ? 'success' : 'error');
}

function email_mark_verified(int $uid): void
{
    q('UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?', [$uid]);
}
