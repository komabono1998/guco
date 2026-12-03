<?php
/**
 * The registration guide (PDF) shared on the Join, Existing member, Membership and Payments pages.
 * The page numbers point to the start of each route inside the PDF: update them if the guide is rewritten.
 */
const GUIDE_PDF = 'assets/docs/GUCO-Membership-Registration-and-Renewal-Guide.pdf';
const GUIDE_DOCX = 'assets/docs/GUCO-Membership-Registration-and-Renewal-Guide.docx';
const GUIDE_PAGE_NEW = 3;       // Route A: new registration
const GUIDE_PAGE_EXISTING = 5;  // Route B: existing GUCO members
const GUIDE_PAGE_RENEW = 6;     // Route C: updating details and renewing

function guide_url(int $page = 1): string
{
    return asset(GUIDE_PDF) . '#page=' . $page;
}

function guide_size(): string
{
    $f = __DIR__ . '/../' . GUIDE_PDF;
    return is_file($f) ? number_format(filesize($f) / 1024) . ' KB' : '';
}

/** A banner with a button that starts each kind of registration, and the guide to download. $focus: new | existing | renew | all. */
function guide_strip(string $focus = 'all'): string
{
    if (!is_file(__DIR__ . '/../' . GUIDE_PDF)) {
        return '';
    }
    $v = (int) @filemtime(__DIR__ . '/../' . GUIDE_PDF);
    $btn = function (string $key, string $label, string $to) use ($focus): string {
        return '<a class="gs-btn' . ($focus === $key ? ' main' : '') . '" href="' . e(url($to)) . '">' . e($label) . '</a>';
    };
    return '<section class="guide-strip" aria-label="Registration guide">'
        . '<span class="gs-ic" aria-hidden="true">' . icon('file', 26) . '</span>'
        . '<div class="gs-tx"><b>Register or renew</b><small>Choose what you want to do. The step-by-step guide is also here to download (PDF, ' . e(guide_size()) . ').</small></div>'
        . '<div class="gs-btns">'
        . $btn('new', 'I am new to GUCO', 'register.php#apply')
        . $btn('existing', 'I subscribed before', 'claim.php#find')
        . $btn('renew', 'Renew or update', 'member/payments.php#renew')
        . '<a class="gs-btn full" href="' . e(url('guide_download.php?f=pdf&v=' . $v)) . '" download>Download guide (PDF)</a>'
        . (is_file(__DIR__ . '/../' . GUIDE_DOCX) ? '<a class="gs-btn full" href="' . e(url('guide_download.php?f=docx&v=' . $v)) . '" download>Download Word</a>' : '')
        . '</div></section>';
}
