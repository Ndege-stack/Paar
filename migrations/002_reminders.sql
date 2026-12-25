-- Review duplicate type/reference/time groups before applying. Never delete delivery history.
ALTER TABLE reminders
  ADD COLUMN attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN next_attempt_at DATETIME NULL,
  ADD COLUMN notified_at DATETIME NULL,
  ADD UNIQUE KEY uq_reminder (reminder_type,reference_id,reminder_time);
-- Leave legacy terminal states unchanged to avoid re-sending old reminders.
