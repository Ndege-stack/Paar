-- For a disposable recovery copy named paar_recovery_drill ONLY.
-- Execute after the export's data and primary keys, BEFORE adding foreign keys.
-- The guard fails outside that database. Stop at the first error. Never deploy this schema.
CREATE TEMPORARY TABLE drill_guard (active INT NOT NULL PRIMARY KEY);
INSERT INTO drill_guard VALUES (1);
INSERT INTO drill_guard SELECT 1 WHERE DATABASE() <> 'paar_recovery_drill';
ALTER TABLE medications ADD COLUMN unresolved_assigner INT NULL, MODIFY assigned_by INT NULL;
ALTER TABLE notifications ADD COLUMN unresolved_recipient INT NULL, MODIFY user_id INT NULL;
UPDATE medications m LEFT JOIN users u ON u.user_id=m.assigned_by
 SET m.unresolved_assigner=m.assigned_by WHERE u.user_id IS NULL AND m.assigned_by IS NOT NULL;
UPDATE medications SET assigned_by=NULL WHERE unresolved_assigner IS NOT NULL;
UPDATE notifications n LEFT JOIN users u ON u.user_id=n.user_id
 SET n.unresolved_recipient=n.user_id WHERE u.user_id IS NULL AND n.user_id IS NOT NULL;
UPDATE notifications SET user_id=NULL WHERE unresolved_recipient IS NOT NULL;
DROP TEMPORARY TABLE drill_guard;
