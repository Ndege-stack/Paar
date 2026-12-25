-- One-time upgrade after 003. Pause writes and jobs and save a verified backup first.
-- Retain historical identifiers, never infer a user or discard a notification.
ALTER TABLE medications ADD COLUMN unresolved_assigner INT NULL, MODIFY assigned_by INT NULL;
ALTER TABLE notifications ADD COLUMN unresolved_recipient INT NULL, MODIFY user_id INT NULL;
ALTER TABLE reminders ADD COLUMN quarantined_at DATETIME NULL;

START TRANSACTION;
UPDATE medications m LEFT JOIN users u ON u.user_id=m.assigned_by
 SET m.unresolved_assigner=m.assigned_by WHERE u.user_id IS NULL AND m.assigned_by IS NOT NULL;
UPDATE medications SET assigned_by=NULL WHERE unresolved_assigner IS NOT NULL;
UPDATE notifications n LEFT JOIN users u ON u.user_id=n.user_id
 SET n.unresolved_recipient=n.user_id WHERE u.user_id IS NULL AND n.user_id IS NOT NULL;
UPDATE notifications SET user_id=NULL WHERE unresolved_recipient IS NOT NULL;
UPDATE reminders r
 LEFT JOIN medications m ON r.reminder_type='medication' AND m.medication_id=r.reference_id AND m.patient_id=r.patient_id
 LEFT JOIN appointments a ON r.reminder_type='appointment' AND a.appointment_id=r.reference_id AND a.patient_id=r.patient_id
 SET r.quarantined_at=NOW(), r.next_attempt_at=NULL
 WHERE m.medication_id IS NULL AND a.appointment_id IS NULL;
COMMIT;
