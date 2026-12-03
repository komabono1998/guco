-- 040: subscriptions and membership cards end on 31 December. Every ID already issued is valid to 31 December 2026.

UPDATE member_profiles SET paid_until = '2026-12-31', subscription_status = IF(subscription_status = 'arrears', 'active', subscription_status)
 WHERE membership_id IS NOT NULL AND category = 'ordinary';

UPDATE member_profiles SET paid_until = CONCAT(YEAR(paid_until), '-12-31') WHERE paid_until IS NOT NULL;
