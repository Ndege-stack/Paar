<?php
/**
 * =====================================================================
 * PAAR — cron.php  (Reminder Engine)
 * ---------------------------------------------------------------------
 * Runs every five minutes (configure as a cron job). Performs four jobs:
 *
 *   1. Queue missing reminders for today and tomorrow for every active
 *      medication, so newly-prescribed meds and meds that span multiple
 *      days both get covered.
 *
 *   2. Send pending medication reminders whose reminder_time falls
 *      within the next MEDICATION_WINDOW_MINUTES.
 *
 *   3. Send scheduled appointments when their stored reminder time arrives.
 *
 *   4. Record each overdue dose independently using a persisted cursor.
 *
 * Each "send" performs two actions:
 *   (a) email via PHPMailer (if vendor/phpmailer is installed and SMTP
 *       creds in config.php are valid), and
 *   (b) creates an in-app row in `notifications` so the patient sees it
 *       in their inbox even if email fails.
 *
 * Activity is logged to logs/reminders.log.
 *
 * HOW TO RUN
 *   CLI:  php /path/to/paar/cron.php
 *   Cron: every five minutes, using /usr/bin/php /path/to/paar/cron.php >/dev/null 2>&1
 *   Web execution is disabled unless a secret token is configured.
 * =====================================================================
 */

declare(strict_types=1);
require_once __DIR__ . '/database.php';              // db(), config constants
require_once __DIR__ . '/includes/helpers.php';      // slots_for_medication()
require_once __DIR__ . '/includes/mailer.php';       // paar_send_mail() / paar_mail_available()

/* ------------------------------------------------------------------ */
/* Access guard                                                       */
/* ---------------------------------------------------------------- - */
/* Allow CLI runs unconditionally. Web requests must include          */
/* ?token=CRON_TOKEN that matches the secret in config.php.           */
/* ------------------------------------------------------------------ */
$token = $_GET['token'] ?? '';
if (PHP_SAPI !== 'cli' && (CRON_TOKEN === '' || !is_string($token) || !hash_equals(CRON_TOKEN, $token))) {
    http_response_code(403);
    exit('Forbidden');
}

$pdo = db();
// One worker per database. MySQL releases the advisory lock on disconnect.
if (!(int)$pdo->query("SELECT GET_LOCK(CONCAT('paar:',LEFT(DATABASE(),55)),0)")->fetchColumn()) {
    exit("Another reminder job is running.\n");
}

/* ------------------------------------------------------------------ */
/* PHPMailer is loaded lazily by includes/mailer.php. If missing,     */
/* paar_send_mail() simply logs and skips — we still queue in-app     */
/* notifications.                                                     */
/* ------------------------------------------------------------------ */
$mailerAvailable = paar_mail_available();

/* ------------------------------------------------------------------ */
/* Logging                                                            */
/* ------------------------------------------------------------------ */
function cron_log(string $msg): void
{
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
    @file_put_contents(LOG_PATH . '/reminders.log', $line, FILE_APPEND);
    if (PHP_SAPI === 'cli') echo $line;
}

/* ------------------------------------------------------------------ */
/* Email helper — delegates to includes/mailer.php so the same        */
/* SMTP plumbing is shared with the password-reset flow.              */
/* ------------------------------------------------------------------ */
function send_mail(string $to, string $toName, string $subject, string $bodyHtml): bool
{
    if (!paar_mail_available()) {
        cron_log("Mail SKIPPED (PHPMailer not installed) to {$to} — {$subject}");
        return false;
    }
    $ok = paar_send_mail($to, $toName, $subject, $bodyHtml);
    if (!$ok) cron_log('Mail ERROR to ' . $to . ' — see logs/mailer.log');
    return $ok;
}

/* ------------------------------------------------------------------ */
// Commit the inbox record once, separately from retryable SMTP delivery.
function deliver_reminder(PDO $pdo, array $r, string $subject, string $html, string $message): bool
{
    $id = $r['reminder_id'];
    $pdo->beginTransaction();
    try {
        $claim = $pdo->prepare("UPDATE reminders SET notified_at=NOW() WHERE reminder_id=? AND notified_at IS NULL");
        $claim->execute([$id]);
        if ($claim->rowCount()) {
            $pdo->prepare("INSERT INTO notifications (user_id,message) VALUES (?,?)")
                ->execute([$r['user_id'],$message]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    $ok = send_mail($r['email'], $r['patient_name'], $subject, $html);
    $attempt = (int)$r['attempts'] + 1;
    $status = $ok ? 'sent' : ($attempt >= 3 ? 'failed' : 'pending');
    $next = $status === 'pending' ? date('Y-m-d H:i:s',time()+($attempt===1 ? 600 : 1200)) : null;
    $pdo->prepare("UPDATE reminders SET attempts=?,sent_status=?,next_attempt_at=? WHERE reminder_id=?")
        ->execute([$attempt,$status,$next,$id]);
    cron_log("Reminder #$id attempt $attempt: $status");
    return $ok;
}

cron_log('===== cron run started =====');
cron_log('PHPMailer available: ' . ($mailerAvailable ? 'yes' : 'no'));

/* ================================================================== */
/* JOB 1 — Queue missing reminders for today & tomorrow              */
/* ================================================================== */

$activeMeds = $pdo->query("
    SELECT medication_id, patient_id, medication_name, frequency, start_date, end_date, created_at
      FROM medications
     WHERE end_date >= CURDATE()
")->fetchAll();

$queueCheck = $pdo->prepare("
    SELECT 1 FROM reminders
     WHERE reference_id = ? AND reminder_type = 'medication' AND reminder_time = ?
     LIMIT 1
");
$queueInsert = $pdo->prepare("
    INSERT INTO reminders (patient_id, reference_id, reminder_type, reminder_time, sent_status)
    VALUES (?, ?, 'medication', ?, 'pending')
");

$queued = 0;
foreach ($activeMeds as $m) {
    foreach ([date('Y-m-d'), date('Y-m-d', strtotime('+1 day'))] as $d) {
        foreach (slots_for_medication($m['frequency'], $m['start_date'], $m['end_date'], $d) as $slot) {
            $slotTs = $d . ' ' . $slot['time'] . ':00';
            if ($slotTs < $m['created_at']) continue;
            $queueCheck->execute([$m['medication_id'], $slotTs]);
            if ($queueCheck->fetchColumn()) continue;
            $queueInsert->execute([$m['patient_id'], $m['medication_id'], $slotTs]);
            $queued++;
        }
    }
}
cron_log("Job 1: queued $queued new medication reminder slots.");

/* ================================================================== */
/* JOB 2 — Send due medication reminders                              */
/* ================================================================== */

$dueMeds = $pdo->prepare("
    SELECT r.reminder_id, r.attempts, r.reminder_time, r.patient_id, r.reference_id AS medication_id,
           m.medication_name, m.dosage, m.frequency,
           u.user_id, u.email, u.name AS patient_name
      FROM reminders r
      JOIN medications m ON m.medication_id = r.reference_id
      JOIN patients   p ON p.patient_id    = r.patient_id
      JOIN users      u ON u.user_id       = p.user_id
     WHERE r.reminder_type = 'medication'
       AND r.sent_status='pending' AND r.attempts < 3
       AND (r.next_attempt_at IS NULL OR r.next_attempt_at <= NOW())
       AND r.reminder_time <= NOW() + INTERVAL ? MINUTE
       AND r.reminder_time > NOW() - INTERVAL ? MINUTE
       AND r.reminder_time >= m.created_at
       AND NOT EXISTS (SELECT 1 FROM adherence d WHERE d.medication_id=m.medication_id
                       AND d.scheduled_at=r.reminder_time AND d.status IN ('taken','missed'))
       AND u.status = 'active'
     ORDER BY r.reminder_time ASC
");
$dueMeds->execute([MEDICATION_WINDOW_MINUTES,DOSE_GRACE_MINUTES]);

$medCount = 0;
foreach ($dueMeds as $r) {
    $when     = date('l, j M Y · H:i', strtotime($r['reminder_time']));
    $subject  = 'PAAR Reminder: time for ' . $r['medication_name'];
    $bodyHtml = '
        <div style="font-family:Arial,sans-serif;color:#0d1f17">
          <h2 style="color:#0b3d2e">Hello ' . htmlspecialchars($r['patient_name']) . ',</h2>
          <p>It is almost time to take your medication:</p>
          <p style="font-size:18px;background:#f4f6f3;padding:12px;border-radius:8px;border-left:4px solid #00c896">
             <b>' . htmlspecialchars($r['medication_name']) . '</b><br>
             Dosage: ' . htmlspecialchars($r['dosage']) . '<br>
             Scheduled: ' . htmlspecialchars($when) . '
          </p>
          <p>After taking it, please open PAAR and tap <b>Confirm taken</b> on your dashboard.</p>
          <p><a href="' . SITE_URL . '/patient/dashboard.php"
                style="background:#0b3d2e;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;display:inline-block;font-weight:600">
                Open PAAR dashboard</a></p>
          <p style="color:#5a7066;font-size:12px;margin-top:24px">
             This is an automated reminder from ' . htmlspecialchars(SITE_NAME) . '.
          </p>
        </div>';
    $ok = deliver_reminder($pdo, $r, $subject, $bodyHtml,
        'Time to take ' . $r['medication_name'] . ' (' . $r['dosage'] . ') — ' .
        date('H:i', strtotime($r['reminder_time']))
    );



    cron_log(sprintf(
        'Med reminder #%d to %s (med #%d): email=%s, in-app=ok',
        $r['reminder_id'], $r['email'], $r['medication_id'], $ok ? 'sent' : 'failed'
    ));
    $medCount++;
}
cron_log("Job 2: processed $medCount medication reminders.");

/* ================================================================== */
/* JOB 3 — Send due appointment reminders                             */
/* ================================================================== */

$dueAppts = $pdo->prepare("
    SELECT r.reminder_id, r.attempts, r.reminder_time,
           a.appointment_id, a.appointment_date, a.doctor_name, a.department, a.reason,
           u.user_id, u.email, u.name AS patient_name
      FROM reminders r
      JOIN appointments a ON a.appointment_id = r.reference_id
      JOIN patients     p ON p.patient_id    = r.patient_id
      JOIN users        u ON u.user_id       = p.user_id
     WHERE r.reminder_type = 'appointment'
       AND r.sent_status='pending' AND r.attempts < 3
       AND (r.next_attempt_at IS NULL OR r.next_attempt_at <= NOW())
       AND r.reminder_time <= NOW()
       AND a.appointment_date > NOW()
       AND a.status = 'scheduled'
       AND u.status = 'active'
     ORDER BY r.reminder_time ASC
");
$dueAppts->execute();

$apptCount = 0;
foreach ($dueAppts as $r) {
    $when     = date('l, j M Y · H:i', strtotime($r['appointment_date']));
    $subject  = 'PAAR Reminder: appointment with Dr. ' . $r['doctor_name'];
    $bodyHtml = '
        <div style="font-family:Arial,sans-serif;color:#0d1f17">
          <h2 style="color:#0b3d2e">Hello ' . htmlspecialchars($r['patient_name']) . ',</h2>
          <p>This is a reminder that you have an upcoming appointment:</p>
          <p style="font-size:18px;background:#f4f6f3;padding:12px;border-radius:8px;border-left:4px solid #f0a500">
             <b>' . htmlspecialchars($when) . '</b><br>
             With: Dr. ' . htmlspecialchars($r['doctor_name']) . '<br>
             Department: ' . htmlspecialchars($r['department']) .
             ($r['reason'] ? '<br>Reason: ' . htmlspecialchars($r['reason']) : '') . '
          </p>
          <p><a href="' . SITE_URL . '/patient/appointments.php"
                style="background:#0b3d2e;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;display:inline-block;font-weight:600">
                View your appointments</a></p>
          <p style="color:#5a7066;font-size:12px;margin-top:24px">
             This is an automated reminder from ' . htmlspecialchars(SITE_NAME) . '.
          </p>
        </div>';
    $ok = deliver_reminder($pdo, $r, $subject, $bodyHtml,
        'Reminder: appointment with Dr. ' . $r['doctor_name'] .
        ' on ' . date('M j · H:i', strtotime($r['appointment_date']))
    );



    cron_log(sprintf(
        'Appt reminder #%d to %s (appt #%d): email=%s, in-app=ok',
        $r['reminder_id'], $r['email'], $r['appointment_id'], $ok ? 'sent' : 'failed'
    ));
    $apptCount++;
}
cron_log("Job 3: processed $apptCount appointment reminders.");

/* ================================================================== */
require_once __DIR__ . '/includes/doses.php';
$missedCount = mark_missed($pdo, new DateTimeImmutable(), DOSE_GRACE_MINUTES);
cron_log("Missed-dose detection: marked $missedCount doses.");

/* JOB 5 — Log retention                                             */
/* ================================================================== */

// 5a. Purge audit_log rows older than 365 days.
try {
    $deleted = $pdo->exec(
        "DELETE FROM audit_log WHERE created_at < (NOW() - INTERVAL 365 DAY)"
    );
    if ($deleted > 0) cron_log("Log retention: purged $deleted audit_log row(s) older than 1 year.");
} catch (Throwable $e) {
    cron_log('Log retention: audit_log purge failed — ' . $e->getMessage());
}

// 5b. Rotate reminders.log if it exceeds 5 MB.
$logFile = LOG_PATH . '/reminders.log';
if (is_file($logFile) && filesize($logFile) > 5 * 1024 * 1024) {
    $archive = LOG_PATH . '/reminders.' . date('Y-m-d') . '.log';
    @rename($logFile, $archive);
    cron_log("Log retention: rotated reminders.log → " . basename($archive));
}

// End retries when the reminder is no longer useful.
$pdo->exec("UPDATE reminders r LEFT JOIN appointments a ON r.reminder_type='appointment'
    AND a.appointment_id=r.reference_id LEFT JOIN medications m ON r.reminder_type='medication'
    AND m.medication_id=r.reference_id SET r.sent_status='failed',r.next_attempt_at=NULL
    WHERE r.sent_status='pending' AND (
      (r.reminder_type='appointment' AND (a.appointment_id IS NULL OR a.appointment_date<=NOW() OR a.status<>'scheduled'))
      OR (r.reminder_type='medication' AND (m.medication_id IS NULL OR
          r.reminder_time<=NOW() - INTERVAL " . DOSE_GRACE_MINUTES . " MINUTE)))");
cron_log('===== cron run finished =====');

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    echo "cron run finished. Queued: $queued · Medication reminders: $medCount · " .
         "Appointment reminders: $apptCount · Missed marked: $missedCount\n";
}

