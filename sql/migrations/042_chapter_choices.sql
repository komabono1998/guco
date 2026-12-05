-- 042: chapters chosen on approved members' records were never added to the chapter lists, so chapter figures showed zero.
-- Members who left a chapter or were declined keep that decision.

INSERT IGNORE INTO chapter_members (chapter_id, user_id, status, decided_at)
SELECT p.chapter_id, u.id, 'approved', NOW()
FROM users u
JOIN member_profiles p ON p.user_id = u.id
JOIN chapters c ON c.id = p.chapter_id
WHERE u.status = 'approved' AND (u.role = 'member' OR p.membership_id IS NOT NULL);
