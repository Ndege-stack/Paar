<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require 'database.php';
if (DB_NAME !== 'paar_test' || DB_HOST !== '127.0.0.1' || DB_PORT !== 33971) exit(1);
$db = db();
// All affected tables are connection-local shadows of the application tables.
$db->exec("CREATE TEMPORARY TABLE users (user_id INT PRIMARY KEY);
CREATE TEMPORARY TABLE notifications (user_id INT NOT NULL);
CREATE TEMPORARY TABLE medications (medication_id INT,patient_id INT,assigned_by INT NOT NULL);
CREATE TEMPORARY TABLE appointments (appointment_id INT,patient_id INT);
CREATE TEMPORARY TABLE reminders (reminder_type VARCHAR(30),reference_id INT,patient_id INT,next_attempt_at DATETIME);
INSERT INTO users VALUES (1);
INSERT INTO medications VALUES (1,1,1),(2,2,90);
INSERT INTO notifications VALUES (1),(91);
INSERT INTO appointments VALUES (1,1);
INSERT INTO reminders VALUES ('medication',1,1,NOW()),('medication',2,1,NOW()),('appointment',5,1,NOW()),('appointment',1,1,NOW())");
$db->exec(file_get_contents('migrations/004_references.sql'));
$counts = $db->query(file_get_contents('ops/verify-references.sql'))->fetch(PDO::FETCH_NUM);
if (array_map('intval',$counts) !== [0,0,0,1,1,2]
    || (int)$db->query('SELECT MAX(unresolved_assigner) FROM medications')->fetchColumn() !== 90
    || (int)$db->query('SELECT MAX(unresolved_recipient) FROM notifications')->fetchColumn() !== 91
    || (int)$db->query('SELECT COUNT(*) FROM reminders WHERE quarantined_at IS NULL AND next_attempt_at IS NOT NULL')->fetchColumn() !== 2) {
    throw new RuntimeException('Reference quarantine failed');
}
echo "PASS preserved unresolved IDs, isolated missing and mismatched targets and retained valid reminders\n";
