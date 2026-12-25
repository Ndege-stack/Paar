<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require 'database.php';
if (DB_NAME !== 'paar_test' || DB_HOST !== '127.0.0.1' || DB_PORT !== 33971) exit(1);
$db = db();
if ($db->query('SHOW TABLES')->fetchColumn()) throw new RuntimeException('Use an empty test database');
$db->exec(file_get_contents('paar_db.sql'));
$pw=password_hash('GoodTest9!',PASSWORD_DEFAULT);
$db->exec("INSERT INTO users(name,email,password,role,status) VALUES
 ('Admin','admin@example.org','$pw','admin','active'),('Patient','p@example.org','$pw','patient','active'),
 ('Other','q@example.org','$pw','patient','active'); INSERT INTO patients(user_id) VALUES (2),(3)");
$db->exec("INSERT INTO medications(patient_id,medication_name,dosage,frequency,start_date,end_date,assigned_by,created_at)
VALUES (1,'Example','one','three_times_daily','2025-01-01','2025-01-01',1,'2025-01-01 07:00:00')");
$db->exec("INSERT INTO appointments(patient_id,appointment_date,doctor_name,department) VALUES
 (1,NOW()+INTERVAL 23 HOUR,'Smith','Test'),(1,NOW()+INTERVAL 40 HOUR,'Lee','Test');
 INSERT INTO reminders(patient_id,reference_id,reminder_type,reminder_time)
 SELECT patient_id,appointment_id,'appointment',appointment_date-INTERVAL 24 HOUR FROM appointments");
$db->exec("INSERT INTO adherence(medication_id,patient_id,slot_idx,scheduled_at,status)
    VALUES(1,1,0,'2025-01-01 08:00:00','taken')");
