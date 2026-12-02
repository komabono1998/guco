-- 037: corrects GUCO numbers where the 2025 lists differ from the October 2024 numbering, which is the right one.
-- The affected records are the ones whose note says what number the October 2024 register gives them.

DROP TEMPORARY TABLE IF EXISTS tmp_renumber;

CREATE TEMPORARY TABLE tmp_renumber AS
SELECT id, claimed_user_id, guco_no AS old_no,
  TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(note, 'Registered Voters October 2024 lists this person as ', -1), ';', 1)) AS new_no
FROM legacy_members
WHERE note LIKE '%Registered Voters October 2024 lists this person as GUCO-%';

UPDATE legacy_members l JOIN tmp_renumber t ON t.id = l.id SET
  l.guco_no = t.new_no,
  l.note = REPLACE(l.note, CONCAT('Registered Voters October 2024 lists this person as ', t.new_no), CONCAT('Number corrected from ', t.old_no, ' to the October 2024 numbering'));

-- Anyone who had already claimed one of these records keeps the corrected number on their account and ID.
DROP TEMPORARY TABLE IF EXISTS tmp_renumber_profiles;

CREATE TEMPORARY TABLE tmp_renumber_profiles AS
SELECT p.user_id, t.new_no, CAST(SUBSTRING(t.old_no, 6) AS UNSIGNED) AS old_int, CAST(SUBSTRING(t.new_no, 6) AS UNSIGNED) AS new_int, p.member_no, p.membership_id
FROM member_profiles p JOIN tmp_renumber t ON t.claimed_user_id = p.user_id;

UPDATE member_profiles p JOIN tmp_renumber_profiles t ON t.user_id = p.user_id SET p.member_no = NULL, p.membership_id = NULL
WHERE t.member_no = t.old_int;

UPDATE member_profiles p JOIN tmp_renumber_profiles t ON t.user_id = p.user_id SET
  p.legacy_guco_no = t.new_no,
  p.member_no = IF(t.member_no = t.old_int, t.new_int, t.member_no),
  p.membership_id = IF(t.member_no = t.old_int, REPLACE(t.membership_id, CONCAT('/', LPAD(t.old_int, 6, '0')), CONCAT('/', LPAD(t.new_int, 6, '0'))), t.membership_id);

-- Records that no longer share a number can be claimed again; numbers still shared stay with the Secretariat.
DROP TEMPORARY TABLE IF EXISTS tmp_shared;

CREATE TEMPORARY TABLE tmp_shared AS
SELECT guco_no FROM legacy_members GROUP BY guco_no HAVING COUNT(*) > 1;

UPDATE legacy_members SET
  status = 'unclaimed',
  note = NULLIF(TRIM(TRIM(BOTH ';' FROM TRIM(REPLACE(REPLACE(REPLACE(REPLACE(note,
    '; Number shared by more than one person across the registers', ''),
    'Number shared by more than one person across the registers', ''),
    '; Number shared by more than one person on the register', ''),
    'Number shared by more than one person on the register', '')))), '')
WHERE status = 'disputed' AND note LIKE '%shared by more than one person%' AND guco_no NOT IN (SELECT guco_no FROM tmp_shared);

UPDATE legacy_members SET status = 'disputed' WHERE status = 'unclaimed' AND guco_no IN (SELECT guco_no FROM tmp_shared);
