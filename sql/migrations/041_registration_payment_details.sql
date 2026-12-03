-- 041: the bank account for registration payments, shown on the Join form and under Payments in the Member Portal.

INSERT INTO settings (k, v) VALUES ('payment_instructions', 'Pay into this account, then upload your receipt as proof of payment.
Bank: Pearl Bank, Gulu
Account name: Gulu University Convocation
Account number: 4050008000002')
ON DUPLICATE KEY UPDATE v = VALUES(v);
