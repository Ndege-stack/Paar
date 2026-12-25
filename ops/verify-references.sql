-- Read-only after migration 004. The first three counts must be zero.
SELECT
 (SELECT COUNT(*) FROM medications m LEFT JOIN users u ON m.assigned_by=u.user_id
  WHERE (m.assigned_by IS NULL AND m.unresolved_assigner IS NULL) OR (m.assigned_by IS NOT NULL AND (u.user_id IS NULL OR m.unresolved_assigner IS NOT NULL))) AS invalid_assignments,
 (SELECT COUNT(*) FROM notifications n LEFT JOIN users u ON n.user_id=u.user_id
  WHERE (n.user_id IS NULL AND n.unresolved_recipient IS NULL) OR (n.user_id IS NOT NULL AND (u.user_id IS NULL OR n.unresolved_recipient IS NOT NULL))) AS invalid_recipients,
 (SELECT COUNT(*) FROM reminders r LEFT JOIN medications m ON r.reminder_type='medication' AND m.medication_id=r.reference_id AND m.patient_id=r.patient_id
 LEFT JOIN appointments a ON r.reminder_type='appointment' AND a.appointment_id=r.reference_id AND a.patient_id=r.patient_id
 WHERE r.quarantined_at IS NULL AND m.medication_id IS NULL AND a.appointment_id IS NULL) AS unsafe_reminders,
 (SELECT COUNT(*) FROM medications WHERE unresolved_assigner IS NOT NULL) AS preserved_assigners,
 (SELECT COUNT(*) FROM notifications WHERE unresolved_recipient IS NOT NULL) AS isolated_recipients,
 (SELECT COUNT(*) FROM reminders WHERE quarantined_at IS NOT NULL) AS isolated_reminders;
