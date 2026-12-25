<?php
/**
 * =====================================================================
 * PAAR — admin/medications.php
 * ---------------------------------------------------------------------
 * Assign new medications to patients, list all existing prescriptions,
 * and stop medications. Optionally pre-selects a patient via
 *   ?patient_id={id}  (used from patient_detail.php).
 *
 * Side-effect on insert: a row is queued in the `reminders` table at
 * (start_date, time-of-day depending on frequency) so cron.php can
 * process it. We seed only the next reminder slot; cron.php then keeps
 * generating future ones as needed.
 * =====================================================================
 */

require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/security.php';
require_role('admin');
require_once __DIR__.'/../includes/lists.php';

$pdo = db();

/* ---- POST: assign or stop --------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'stop') {
        $medId = (int) ($_POST['medication_id'] ?? 0);
        if ($medId > 0) {
            $pdo->prepare('UPDATE medications SET stopped_at=NOW() WHERE medication_id = ? AND stopped_at IS NULL')->execute([$medId]);
            audit_log('medication_stop', 'medication', $medId);
            flash('success', 'Medication stopped. History retained.');
        }
        redirect(base_url('admin/medications.php'));
    }

    if ($action === 'assign') {
        consume_submission('medications');
        $errors = [];
        $patientId = filter_var($_POST['patient_id'] ?? '', FILTER_VALIDATE_INT) ?: 0;
        $name      = trim($_POST['medication_name'] ?? '');
        $dosage    = trim($_POST['dosage'] ?? '');
        $freq      = $_POST['frequency'] ?? '';
        $start     = $_POST['start_date'] ?? '';
        $end       = $_POST['end_date'] ?? '';
        $notes     = trim($_POST['notes'] ?? '');

        if (!active_patient($pdo, $patientId))               $errors['patient_id'] = 'Pick a patient.';
        if ($name === '')                  $errors['medication_name'] = 'Enter a medication name.';
        if ($dosage === '')                $errors['dosage'] = 'Enter the dosage.';
        if (!in_array($freq, ['once_daily','twice_daily','three_times_daily','weekly'], true))
            $errors['frequency'] = 'Invalid frequency.';
        if (mb_strlen($name)>150) $errors['medication_name']='Medication name exceeds 150 characters.';
        if (mb_strlen($dosage)>100) $errors['dosage']='Dosage exceeds 100 characters.';
        if (strlen($notes)>65535) $errors['notes']='Notes are too long.';
        if (!valid_date($start)) $errors['start_date'] = 'Invalid date.';
        if (!valid_date($end))   $errors['end_date']   = 'Invalid date.';
        if (!isset($errors['start_date']) && !isset($errors['end_date']) && $start > $end)
            $errors['end_date'] = 'End date must be on/after start.';

        if (!$errors) {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare(
                    'INSERT INTO medications
                       (patient_id, medication_name, dosage, frequency,
                        start_date, end_date, notes, assigned_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $patientId, $name, $dosage, $freq,
                    $start, $end, $notes ?: null,
                    current_user_id(),
                ]);
                $medId = (int) $pdo->lastInsertId();

                // Seed today's (or start_date's) reminder slots for cron.php.
                $today = date('Y-m-d');
                $seedDay = $start > $today ? $start : $today;
                $stmtR = $pdo->prepare(
                    'INSERT INTO reminders
                        (patient_id, reference_id, reminder_type, reminder_time, sent_status)
                     VALUES (?, ?, "medication", ?, "pending")'
                );
                foreach (slots_for_medication($freq, $start, $end, $seedDay) as $slot) {
                    $hhmm = $slot['time'];
                    if ("$seedDay $hhmm:00" < date('Y-m-d H:i:s')) continue;
                    $stmtR->execute([$patientId, $medId, "$seedDay $hhmm:00"]);
                }

                // Notify the patient
                $stmtPU = $pdo->prepare(
                    'SELECT u.user_id FROM users u
                       JOIN patients p ON p.user_id = u.user_id
                      WHERE p.patient_id = ?'
                );
                $stmtPU->execute([$patientId]);
                if ($puId = $stmtPU->fetchColumn()) {
                    $pdo->prepare(
                        'INSERT INTO notifications (user_id, message) VALUES (?, ?)'
                    )->execute([
                        $puId,
                        'A new medication has been assigned to you: ' . $name . ' (' . $dosage . ').'
                    ]);
                }

                $pdo->commit();
                audit_log('medication_assign', 'medication', $medId, [
                    'patient_id' => $patientId,
                    'name'       => $name,
                    'dosage'     => $dosage,
                    'frequency'  => $freq,
                    'start_date' => $start,
                    'end_date'   => $end,
                ]);
                flash('success', 'Medication assigned.');
                redirect(base_url('admin/medications.php'));
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                flash('danger', DEBUG ? $e->getMessage() : 'Could not assign medication.');
            }
        } else {
            // Surface first error as a flash; full per-field errors require an
            // inline form re-render (kept simple for project scope).
            flash('danger', 'Please fix the form: ' . implode(' ', $errors));
        }
    }
}

/* ---- Patients dropdown -------------------------------------------- */
$patients = $pdo->query("
    SELECT p.patient_id, u.name
      FROM patients p JOIN users u ON u.user_id = p.user_id
     WHERE u.status = 'active'
     ORDER BY u.name
")->fetchAll();

$preselect = $patientId ?? (int) ($_GET['patient_id'] ?? 0);

/* ---- All medications ---------------------------------------------- */
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
[$rows,$page,$more] = list_page($pdo, "
    SELECT m.*, u.name AS patient_name, p.patient_id
      FROM medications m
      JOIN patients p ON p.patient_id = m.patient_id
      JOIN users    u ON u.user_id    = p.user_id
     WHERE CONCAT_WS(' ',u.name,m.medication_name,m.dosage,m.frequency) LIKE ?
     ORDER BY m.created_at DESC, m.medication_id DESC
", ['%'.$search.'%']);

$page_title   = 'Medications';
$page_section = 'medications';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar_admin.php';
?>

<div class="page-head">
    <div>
        <h1>Medications</h1>
        <div class="subtitle">Assign and manage prescriptions for your patients.</div>
    </div>
</div>

<div class="grid-2">
    <!-- Existing medications -->
    <div class="table-wrap">
        <form class="table-toolbar" method="get" role="search">
            <input type="search" class="input search" name="q" aria-label="Search medications"
                placeholder="Search medications" value="<?= e($search) ?>">
            <button class="btn" type="submit">Search</button>
            <span><?= count($rows) ?> shown</span>
        </form>
        <table class="table" id="medsTable">
            <thead><tr>
                <th data-sort="text">Patient</th>
                <th data-sort="text">Medication</th>
                <th data-sort="text">Dosage</th>
                <th data-sort="text">Frequency</th>
                <th data-sort="date">Period</th>
                <th>Actions</th>
            </tr></thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="6" class="table-empty">No medications yet.</td></tr>
            <?php else: foreach ($rows as $r): ?>
                <tr>
                    <td><a href="<?= e(base_url('admin/patient_detail.php?id=' . $r['patient_id'])) ?>"><?= e($r['patient_name']) ?></a></td>
                    <td><b><?= e($r['medication_name']) ?></b></td>
                    <td><?= e($r['dosage']) ?></td>
                    <td><?= e(str_replace('_',' ', $r['frequency'])) ?></td>
                    <td><?= e($r['start_date']) ?> → <?= e($r['end_date']) ?></td>
                    <td>
                        <?php if ($r['stopped_at']): ?>Stopped<?php else: ?><form method="post"
                              data-confirm="Stop the medication '<?= e($r['medication_name']) ?>' (<?= e($r['dosage']) ?>) for <?= e($r['patient_name']) ?>? Previous confirmations will be retained."
                              data-confirm-title="Stop medication?"
                              data-confirm-action="Stop medication"
                              data-confirm-variant="danger">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action"        value="stop">
                            <input type="hidden" name="medication_id" value="<?= (int) $r['medication_id'] ?>">
                            <button class="btn btn--danger btn--sm" type="submit">Stop</button>
                        </form><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
        <?php list_navigation($page,$more,$search); ?>
    </div>

    <!-- Assign form -->
    <div class="card">
        <div class="card__header"><h3 class="card__title">Assign new medication</h3></div>
        <form method="post" novalidate>
            <div class="form-group">
                <label for="patient_id">Patient *</label>
                <select id="patient_id" name="patient_id" class="input" required>
                    <option value="">Select patient...</option>
                    <?php foreach ($patients as $p): ?>
                        <option value="<?= (int) $p['patient_id'] ?>"
                            <?= $preselect === (int) $p['patient_id'] ? 'selected' : '' ?>>
                            <?= e($p['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="medication_name">Medication name *</label>
                    <input id="medication_name" maxlength="150" value="<?= e($name ?? '') ?>" name="medication_name" type="text" class="input" required
                           placeholder="e.g. Amoxicillin">
                </div>
                <div class="form-group">
                    <label for="dosage">Dosage *</label>
                    <input id="dosage" maxlength="100" value="<?= e($dosage ?? '') ?>" name="dosage" type="text" class="input" required
                           placeholder="e.g. 500 mg, 1 tablet">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="frequency">Frequency *</label>
                    <select id="frequency" name="frequency" class="input" required>
                        <option value="once_daily" <?= ($freq ?? '')==='once_daily' ? 'selected' : '' ?>>Once daily</option>
                        <option value="twice_daily" <?= ($freq ?? '')==='twice_daily' ? 'selected' : '' ?>>Twice daily</option>
                        <option value="three_times_daily" <?= ($freq ?? '')==='three_times_daily' ? 'selected' : '' ?>>Three times daily</option>
                        <option value="weekly" <?= ($freq ?? '')==='weekly' ? 'selected' : '' ?>>Weekly</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="start_date">Start date *</label>
                    <input id="start_date" name="start_date" type="date" class="input"
                           value="<?= e($start ?? date('Y-m-d')) ?>" required>
                </div>
                <div class="form-group">
                    <label for="end_date">End date *</label>
                    <input id="end_date" name="end_date" type="date" class="input"
                           value="<?= e($end ?? date('Y-m-d', strtotime('+7 days'))) ?>" required>
                </div>
            </div>

            <div class="form-group">
                <label for="notes">Notes</label>
                <textarea id="notes" name="notes" class="input" placeholder="Take with food..."><?= e($notes ?? '') ?></textarea>
            </div>

            <?= csrf_field() ?>
            <?= submission_field('medications') ?>
            <input type="hidden" name="action" value="assign">
            <button type="submit" class="btn btn--accent">Assign medication</button>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
