-- 035: event notice document, membership-registration button and registration window; announces the 4th AGM (18 December 2026).

ALTER TABLE events
  ADD COLUMN IF NOT EXISTS notice_url VARCHAR(255) NULL AFTER flyer,
  ADD COLUMN IF NOT EXISTS join_cta TINYINT(1) NOT NULL DEFAULT 0 AFTER registration_open,
  ADD COLUMN IF NOT EXISTS reg_opens_at DATETIME NULL AFTER join_cta,
  ADD COLUMN IF NOT EXISTS reg_closes_at DATETIME NULL AFTER reg_opens_at;

-- The 4th AGM becomes the featured event.
UPDATE events SET featured = 0 WHERE category <> 'AGM';
UPDATE events SET
  title = '4th Annual General Meeting (AGM), 2026',
  starts_at = '2026-12-18 10:00:00',
  ends_at = '2026-12-18 17:00:00',
  location = 'New Library, Gulu University, Gulu City',
  flyer = 'assets/img/agm-notice-2026.webp',
  notice_url = 'assets/docs/GUCO-4th-AGM-Notice-2026.pdf',
  description = 'Notice is given that the 4th Annual General Meeting of the Gulu University Convocation (GUCO) for the year ended 2026 will be held on Friday 18 December 2026 at 10:00 a.m. in the New Library, Gulu University, Gulu City, in accordance with Article 18 of the Constitution.',
  extra_details = 'Business of the meeting:\n1. To receive and confirm the Minutes of the 3rd AGM and the Action Taken Report.\n2. To receive, consider and, if approved, adopt the Statement of Accounts for FY 2025/2026.\n3. To receive, consider and, if approved, adopt the Report of the Chairperson for FY 2025/2026.\n4. To receive, consider and approve the Work Plan and Budget for FY 2027/2028.\n5. To conduct any other business of which due notice has been given.\n\nHow to register: members wishing to take part should register on this website by following the Membership Registration and Renewal Guide. Registration opens on Monday 30 November 2026 at 8:00 a.m. and closes on Friday 18 December 2026 at 8:00 a.m.\n\nBy order of the EXCOM, Dr. Jerry Bagaya, General Secretary (Ref: GUCO/GS/AGM04/2026).',
  audience = 'All GUCO members',
  contact = 'Office of the General Secretary: +256 772 959 140, guco@gu.ac.ug',
  show_countdown = 1, featured = 1, registration_open = 0, join_cta = 1,
  reg_opens_at = '2026-11-30 08:00:00', reg_closes_at = '2026-12-18 08:00:00',
  status = 'scheduled', is_public = 1
WHERE category = 'AGM' ORDER BY id LIMIT 1;
