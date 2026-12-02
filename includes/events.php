<?php
const EVENT_CATEGORIES = ['Dinner', 'AGM', 'Sports', 'Networking', 'Awards', 'Community Service', 'Chapter Event', 'Other'];

/** Where the event is held, as a short line. */
function event_where(array $ev): string
{
    return trim($ev['location'] . ($ev['online_link'] && !$ev['location'] ? 'Online' : ''));
}

/** "Fri 20 Nov 2026, 10:00am" or "Date to be announced". */
function event_when(array $ev, string $format = 'D j M Y, g:ia'): string
{
    return $ev['starts_at'] ? fmt_date($ev['starts_at'], $format) : 'Date to be announced';
}

function event_flyer_url(array $ev): ?string
{
    if (!$ev['flyer']) {
        return null;
    }
    return str_starts_with($ev['flyer'], 'assets/') ? asset($ev['flyer']) : url('uploads/' . rawurlencode($ev['flyer']));
}

/** The official notice (PDF) attached to an event, if any. */
function event_notice_url(array $ev): ?string
{
    return !empty($ev['notice_url']) ? asset($ev['notice_url']) : null;
}

/** Membership registration for an event: 'soon' before it opens, 'open', 'closed' after it closes, null when the event has none. */
function event_join_state(array $ev): ?string
{
    if (empty($ev['join_cta']) || $ev['status'] !== 'scheduled') {
        return null;
    }
    $now = time();
    if (!empty($ev['reg_opens_at']) && $now < strtotime($ev['reg_opens_at'])) {
        return 'soon';
    }
    $end = !empty($ev['reg_closes_at']) ? strtotime($ev['reg_closes_at']) : ($ev['starts_at'] ? strtotime($ev['starts_at']) : PHP_INT_MAX);
    return $now >= $end ? 'closed' : 'open';
}

/** The "Register" button (to the membership registration chooser) and the notice link for an event. */
function event_join_buttons(array $ev, bool $dark = false): string
{
    $state = event_join_state($ev);
    $out = '';
    if ($state === 'open') {
        $out .= '<a class="btn" href="' . e(url('event_join.php?id=' . (int) $ev['id'])) . '">Register now</a>';
    } elseif ($state === 'soon') {
        $out .= '<span class="badge">Registration opens ' . e(fmt_date($ev['reg_opens_at'], 'D j M, g:ia')) . '</span>';
    } elseif ($state === 'closed') {
        $out .= '<span class="badge bad">Registration closed</span>';
    }
    if ($notice = event_notice_url($ev)) {
        $out .= ' <a class="btn ' . ($dark ? 'outline' : 'secondary') . '" href="' . e($notice) . '" target="_blank" rel="noopener">Read the notice (PDF)</a>';
    }
    return $out;
}

/** A line giving when registration closes, with a live countdown to that time. */
function event_join_window(array $ev, string $class = ''): string
{
    if (event_join_state($ev) !== 'open' || empty($ev['reg_closes_at'])) {
        return '';
    }
    return '<p class="reg-window"><b>Registration closes ' . e(fmt_date($ev['reg_closes_at'], 'l j M Y, g:ia')) . '</b></p>'
        . countdown_box(strtotime($ev['reg_closes_at']), 'registration closing', 'small ' . $class);
}

/** Live countdown; shown only for confirmed, scheduled, future events with the countdown switched on. */
function event_countdown(array $ev, string $class = ''): string
{
    if (!$ev['show_countdown'] || !$ev['starts_at'] || $ev['status'] !== 'scheduled') {
        return '';
    }
    $ts = strtotime($ev['starts_at']);
    if ($ts <= time()) {
        return '';
    }
    return '<div class="countdown ' . e($class) . '" data-start="' . e(date('c', $ts)) . '" role="timer" aria-label="Time until ' . e($ev['title']) . '">'
        . '<span><b data-u="d">--</b>days</span><span><b data-u="h">--</b>hours</span>'
        . '<span><b data-u="m">--</b>minutes</span><span><b data-u="s">--</b>seconds</span></div>';
}

function event_status_badge(array $ev): string
{
    return $ev['status'] === 'scheduled' ? '' : '<span class="badge bad">' . e(ucfirst($ev['status'])) . '</span>';
}

/** iCalendar text for an event (used for downloads and email invitations). */
function event_ics_text(array $ev, string $method = 'PUBLISH'): string
{
    $fmt = fn($t) => gmdate('Ymd\THis\Z', strtotime($t));
    $esc = fn($s) => str_replace(["\\", ';', ',', "\r\n", "\n"], ["\\\\", '\;', '\,', '\n', '\n'], (string) $s);
    $end = $ev['ends_at'] ?: date('Y-m-d H:i:s', strtotime($ev['starts_at']) + 7200);
    $from = setting('contact_email', 'no-reply@localhost');
    $lines = [
        'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//GUCO//Events//EN', "METHOD:$method", 'BEGIN:VEVENT',
        'UID:guco-event-' . (int) $ev['id'] . '@guco', 'DTSTAMP:' . gmdate('Ymd\THis\Z'),
        'DTSTART:' . $fmt($ev['starts_at']), 'DTEND:' . $fmt($end),
        'SUMMARY:' . $esc($ev['title']), 'LOCATION:' . $esc($ev['location']), 'DESCRIPTION:' . $esc($ev['description']),
        "ORGANIZER:mailto:$from", 'STATUS:' . ($ev['status'] === 'cancelled' ? 'CANCELLED' : 'CONFIRMED'),
        'END:VEVENT', 'END:VCALENDAR',
    ];
    return implode("\r\n", $lines) . "\r\n";
}

/** Live countdown box for any future timestamp (used on the admin dashboard). */
function countdown_box(int $ts, string $label, string $class = ''): string
{
    if ($ts <= time()) {
        return '';
    }
    return '<div class="countdown ' . e($class) . '" data-start="' . e(date('c', $ts)) . '" role="timer" aria-label="Time until ' . e($label) . '">'
        . '<span><b data-u="d">--</b>days</span><span><b data-u="h">--</b>hours</span>'
        . '<span><b data-u="m">--</b>minutes</span><span><b data-u="s">--</b>seconds</span></div>';
}
