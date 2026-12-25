<?php
// Run on a disposable, initialized *_test database. Only connection-local tables are written.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../database.php';
require_once __DIR__.'/../includes/doses.php';
if (!str_ends_with(DB_NAME, '_test')) {
    fwrite(STDERR, "Set DB_NAME to an initialized database ending in _test.\n");
    exit(1);
}
$db = db();
foreach (['users','patients','medications','adherence','job_progress','notifications'] as $table) {
    $db->exec("CREATE TEMPORARY TABLE fixture_$table LIKE $table");
    $db->exec("CREATE TEMPORARY TABLE $table LIKE fixture_$table");
}

function expect_result(bool $result, string $name): void
{
    if (!$result) throw new RuntimeException($name);
    echo "PASS $name\n";
}

$day = '2025-01-01';
foreach (['once_daily'=>1, 'twice_daily'=>2, 'three_times_daily'=>3, 'weekly'=>1] as $frequency=>$count) {
    expect_result(count(slots_for_medication($frequency,$day,$day,$day)) === $count, $frequency);
}
expect_result(slots_for_medication('weekly',$day,'2025-01-12','2025-01-02') === [], 'weekly off-day');
expect_result(count(slots_for_medication('weekly',$day,'2025-01-12','2025-01-08')) === 1, 'next week');

$db->exec("INSERT INTO users (user_id,name,email,password,role,status)
    VALUES (1,'Test','test@example.invalid','disabled','patient','active')");
$db->exec("INSERT INTO patients (patient_id,user_id) VALUES (1,1)");
$db->exec("INSERT INTO medications
    (patient_id,medication_name,dosage,frequency,start_date,end_date,assigned_by,created_at)
    VALUES (1,'Test','example','three_times_daily','2025-01-01','2025-01-01',1,'2025-01-01 07:00:00')");
$med = $db->query('SELECT * FROM medications')->fetch();
$slots = slots_for_medication($med['frequency'],$day,$day,$day);
$now = new DateTimeImmutable('2025-01-01 08:05');
expect_result(confirm_dose($db,$med,$slots[0],$now), 'first confirmation');
expect_result(!confirm_dose($db,$med,$slots[0],$now), 'replay ignored');
try {
    confirm_dose($db,$med,$slots[1],$now);
    throw new RuntimeException('Early confirmation accepted');
} catch (DomainException $e) {
    echo "PASS early confirmation rejected\n";
}
foreach (['2025-01-01 14:59'=>0, '2025-01-01 15:00'=>1,
          '2025-01-02 01:00'=>1, '2025-01-02 01:01'=>0] as $time=>$expected) {
    expect_result(mark_missed($db,new DateTimeImmutable($time),60)===$expected,"missed count at $time");
}
expect_result((int)$db->query('SELECT COUNT(*) FROM notifications')->fetchColumn()===2,'one notice per miss');
expect_result((int)$db->query("SELECT COUNT(*) FROM adherence WHERE status='missed'")->fetchColumn()===2,
    'one taken and two missed');
expect_result(confirm_dose($db,$med,$slots[1],new DateTimeImmutable('2025-01-01 16:00')), 'late correction');
expect_result((int)$db->query("SELECT COUNT(*) FROM adherence")->fetchColumn()===3,'late correction reuses slot');

$db->exec("INSERT INTO users (user_id,name,email,password,role,status) VALUES (2,'Other','other@example.invalid','disabled','patient','active');
    INSERT INTO patients (patient_id,user_id) VALUES (2,2);
    INSERT INTO medications (patient_id,medication_name,dosage,frequency,start_date,end_date,assigned_by,created_at)
    VALUES (2,'Other','example','once_daily','2025-01-01','2025-01-01',1,'2025-01-01 07:00:00')");
$cursor = $db->query('SELECT checked_at FROM job_progress')->fetchColumn();
$manualTime = new DateTimeImmutable('2025-01-02 03:00');
expect_result(mark_missed($db,$manualTime,60,1)===0,'manual check excludes other patients');
expect_result(mark_missed($db,$manualTime,60,2)===1,'manual check covers previous day');
expect_result(mark_missed($db,$manualTime,60,2)===0,'repeat check creates no duplicates');
expect_result($db->query('SELECT checked_at FROM job_progress')->fetchColumn()===$cursor,'worker cursor preserved');
