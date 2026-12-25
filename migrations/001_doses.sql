-- Run once in maintenance mode with the clinic timezone selected.
-- Stop on the first error. Review ambiguous legacy records before applying.
CREATE TABLE IF NOT EXISTS job_progress (
    job_name VARCHAR(32) PRIMARY KEY,
    checked_at DATETIME NOT NULL
) ENGINE=InnoDB;

ALTER TABLE adherence
  ADD COLUMN scheduled_at DATETIME NULL,
  MODIFY confirmation_time TIMESTAMP NULL DEFAULT NULL;
UPDATE adherence a JOIN medications m ON m.medication_id=a.medication_id
SET a.scheduled_at=TIMESTAMP(DATE(a.confirmation_time),
  CASE WHEN a.slot_idx=0 THEN '08:00:00'
       WHEN a.slot_idx=1 AND m.frequency='three_times_daily' THEN '14:00:00'
       WHEN (a.slot_idx=1 AND m.frequency='twice_daily') OR
            (a.slot_idx=2 AND m.frequency='three_times_daily') THEN '20:00:00' END);
-- No records are merged or discarded. Require strict SQL mode.
ALTER TABLE adherence MODIFY scheduled_at DATETIME NOT NULL,
  MODIFY slot_idx TINYINT NOT NULL,
  ADD UNIQUE KEY uq_dose (medication_id,patient_id,slot_idx,scheduled_at),
  ADD INDEX idx_scheduled (scheduled_at);
