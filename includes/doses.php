<?php
require_once __DIR__ . '/helpers.php';

function confirm_dose(PDO $db, array $med, array $slot, DateTimeImmutable $now): bool
{
    $when = $now->format('Y-m-d') . ' ' . $slot['time'] . ':00';
    if ($when > $now->format('Y-m-d H:i:s')) {
        throw new DomainException('This dose is scheduled for ' . $slot['time'] . '.');
    }
    $save = $db->prepare("
        INSERT INTO adherence (medication_id,patient_id,slot_idx,scheduled_at,status,confirmation_time,notes)
        VALUES (?,?,?,?,'taken',NOW(),?)
        ON DUPLICATE KEY UPDATE
          notes=CASE WHEN status='missed' THEN 'Confirmed late' WHEN status='taken' THEN notes ELSE ? END,
          confirmation_time=IF(status='taken',confirmation_time,NOW()), status='taken'");
    $save->execute([$med['medication_id'],$med['patient_id'],$slot['idx'],$when,$slot['label'],$slot['label']]);
    return $save->rowCount() > 0;
}

// A persisted cursor recovers interrupted runs, including the previous evening.
// On first install examine yesterday and today only, never infer older history.
function mark_missed(PDO $db, DateTimeImmutable $now, int $graceMinutes, ?int $patientId = null): int
{
    $cutoff = $now->modify("-$graceMinutes minutes");
    // Manual checks never move the worker cursor and only cover yesterday and today.
    $last = $patientId !== null ? false : $db->query("SELECT checked_at FROM job_progress WHERE job_name='missed'")->fetchColumn();
    $first = $last ? substr($last,0,10) : $now->modify('-1 day')->format('Y-m-d');
    $through = $cutoff->format('Y-m-d H:i:s');
    $scope = $patientId === null ? '' : ' AND m.patient_id=?';
    $params = [$first,substr($through,0,10)];
    if ($patientId !== null) $params[] = $patientId;
    $meds = $db->prepare("SELECT m.*,p.user_id FROM medications m
        JOIN patients p ON p.patient_id=m.patient_id JOIN users u ON u.user_id=p.user_id
        WHERE m.stopped_at IS NULL AND u.status='active' AND m.end_date>=? AND m.start_date<=?".$scope);
    $meds->execute($params);
    $insert = $db->prepare("INSERT INTO adherence
        (medication_id,patient_id,slot_idx,scheduled_at,status,notes)
        VALUES (?,?,?,?,'missed','No confirmation by deadline')
        ON DUPLICATE KEY UPDATE adherence_id=adherence_id");
    $notify = $db->prepare("INSERT INTO notifications (user_id,message) VALUES (?,?)");
    $count = 0;
    foreach ($meds->fetchAll() as $med) {
        for ($day=max($first,$med['start_date']); $day<=min($med['end_date'],substr($through,0,10));
             $day=date('Y-m-d',strtotime($day . ' +1 day'))) {
            foreach (slots_for_medication($med['frequency'],$med['start_date'],$med['end_date'],$day) as $slot) {
                $when = $day . ' ' . $slot['time'] . ':00';
                if ($when > $through || $when < $med['created_at'] || ($last && $when <= $last)) continue;
                $db->beginTransaction();
                try {
                    $insert->execute([$med['medication_id'],$med['patient_id'],$slot['idx'],$when]);
                    if ($insert->rowCount() === 1) {
                        $notify->execute([$med['user_id'], "No confirmation recorded for {$med['medication_name']} at $when. Contact your clinic with questions."]);
                        $count++;
                    }
                    $db->commit();
                } catch (Throwable $e) {
                    $db->rollBack();
                    throw $e;
                }
            }
        }
    }
    if ($patientId !== null) return $count;
    $db->prepare("INSERT INTO job_progress VALUES ('missed',?)
        ON DUPLICATE KEY UPDATE checked_at=GREATEST(checked_at,?)")->execute([$through,$through]);
    return $count;
}
