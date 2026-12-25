ALTER TABLE medications ADD COLUMN stopped_at DATETIME NULL;
CREATE INDEX idx_patient_schedule ON adherence(patient_id, scheduled_at);
