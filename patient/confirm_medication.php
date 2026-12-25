<?php
/**
 * =====================================================================
 * PAAR — patient/confirm_medication.php
 * ---------------------------------------------------------------------
 * POST endpoint. Marks a dose as taken for the current patient.
 * Inputs (POST):
 *   csrf_token, medication_id, slot_idx
 *
 * Security:
 *   - Requires patient role.
 *   - Validates the medication belongs to the current patient.
 *   - Validates slot_idx against the medication's frequency.
 *   - Prevents duplicate confirmation within the same slot window today.
 * =====================================================================
 */

require_once __DIR__ . '/../includes/auth_check.php';
require_role('patient');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(base_url('patient/dashboard.php'));
}
verify_csrf();

$pdo       = db();
$patientId = current_patient_id();
$medId = filter_var($_POST['medication_id'] ?? '', FILTER_VALIDATE_INT);
$slotIdx = filter_var($_POST['slot_idx'] ?? '', FILTER_VALIDATE_INT);
$now = new DateTimeImmutable();

if (!$patientId || !$medId || $medId < 1 || $slotIdx === false || $slotIdx < 0
    || ($_POST['dose_date'] ?? '') !== $now->format('Y-m-d')) {
    flash('danger', 'Invalid or expired dose. Check today’s schedule.');
    redirect(base_url('patient/dashboard.php'));
}

/* ---- Load medication (and check ownership) ----------------------- */
$stmt = $pdo->prepare("
    SELECT * FROM medications WHERE stopped_at IS NULL AND medication_id = ? AND patient_id = ? LIMIT 1
");
$stmt->execute([$medId, $patientId]);
$med = $stmt->fetch();
if (!$med) {
    flash('danger', 'Medication not found.');
    redirect(base_url('patient/dashboard.php'));
}

$today = $now->format('Y-m-d');

/* ---- Validate slot_idx against today's slots --------------------- */
$slots = slots_for_medication($med['frequency'], $med['start_date'], $med['end_date'], $today);
$slot  = null;
foreach ($slots as $s) {
    if ($s['idx'] === $slotIdx) { $slot = $s; break; }
}
if (!$slot || $today . ' ' . $slot['time'] . ':00' < $med['created_at']) {
    flash('danger', 'That dose is not scheduled for today.');
    redirect(base_url('patient/dashboard.php'));
}

require_once __DIR__ . '/../includes/doses.php';
try {
    $changed = confirm_dose($pdo, $med, $slot, $now);
    flash($changed ? 'success' : 'info', $changed ? 'Dose confirmed.' : 'This dose was already confirmed.');
} catch (DomainException $e) {
    flash('info', $e->getMessage());
} catch (PDOException $e) {
    flash('danger', 'Could not save your confirmation. Please try again.');
}
redirect(base_url('patient/dashboard.php'));
