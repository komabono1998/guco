-- 038: adds the Chairperson, General Secretary, Treasurer and Publicity Secretary roles.

ALTER TABLE users MODIFY role ENUM('member','super_admin','system_admin','secretariat','executive','membership_officer','finance_officer','communications','newsletter_editor','events_officer','career_officer','chapter_coordinator','chairperson','general_secretary','treasurer','publicity_secretary') NOT NULL DEFAULT 'member';
