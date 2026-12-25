-- Read only. Run in the selected PAAR database. Each count should be zero.
SELECT
 (SELECT COUNT(*) FROM medications m LEFT JOIN users u ON m.assigned_by=u.user_id WHERE m.assigned_by IS NOT NULL AND u.user_id IS NULL) AS missing_prescribers,
 (SELECT COUNT(*) FROM notifications n LEFT JOIN users u ON n.user_id=u.user_id WHERE n.user_id IS NOT NULL AND u.user_id IS NULL) AS missing_recipients,
 (SELECT COUNT(*) FROM adherence a LEFT JOIN medications m ON a.medication_id=m.medication_id WHERE m.medication_id IS NULL OR a.patient_id<>m.patient_id) AS invalid_doses,
 (SELECT COUNT(*) FROM reminders r LEFT JOIN medications m ON r.reminder_type='medication' AND m.medication_id=r.reference_id AND m.patient_id=r.patient_id
 LEFT JOIN appointments a ON r.reminder_type='appointment' AND a.appointment_id=r.reference_id AND a.patient_id=r.patient_id
 WHERE m.medication_id IS NULL AND a.appointment_id IS NULL) AS unmatched_reminders;
