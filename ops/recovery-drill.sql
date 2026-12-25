-- Read-only recovery inventory. Compare with the source while writes are paused.
SELECT DATABASE() AS selected_database,
 (SELECT COUNT(*) FROM users) AS users_count,
 (SELECT COUNT(*) FROM patients) AS patients_count,
 (SELECT COUNT(*) FROM medications) AS medications_count,
 (SELECT COUNT(*) FROM appointments) AS appointments_count,
 (SELECT COUNT(*) FROM adherence) AS dose_count,
 (SELECT COUNT(*) FROM reminders) AS reminder_count,
 (SELECT COUNT(*) FROM notifications) AS notification_count,
 (SELECT COUNT(*) FROM password_resets) AS reset_count,
 (SELECT COUNT(*) FROM login_attempts) AS attempt_count,
 (SELECT COUNT(*) FROM audit_log) AS audit_count;
SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL
ORDER BY TABLE_NAME, COLUMN_NAME;
