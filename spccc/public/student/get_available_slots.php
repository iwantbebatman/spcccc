<?php
/**
 * API: Get available appointment time slots for a date.
 * Returns only slots where at least one available doctor is free.
 * Called by request_appointment.php (Step 2).
 */
require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

header('Content-Type: application/json');
checkAuth(ROLE_STUDENT);

$date = $_GET['date'] ?? '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    echo json_encode(['ok' => false, 'slots' => [], 'error' => 'Invalid date']);
    exit;
}

$today = date('Y-m-d');
if ($date < $today) {
    echo json_encode(['ok' => true, 'slots' => []]);
    exit;
}

// Build list of all possible slots (e.g. 08:00–17:00 every 30 min)
$start = strtotime(CLINIC_START_TIME);
$end = strtotime(CLINIC_END_TIME);
$step = (int)(CLINIC_SLOT_MINUTES ?? 30) * 60;
$all_slots = [];
for ($t = $start; $t < $end; $t += $step) {
    $all_slots[] = date('H:i', $t);
}

// If today, filter out past slots
if ($date === $today) {
    $now_minutes = (int)date('G') * 60 + (int)date('i');
    $all_slots = array_filter($all_slots, function ($slot) use ($now_minutes) {
        $s = explode(':', $slot);
        return ($s[0] * 60 + (int)$s[1]) > $now_minutes;
    });
    $all_slots = array_values($all_slots);
}

try {
    $conn = getDBConnection();
    // Doctors who are available (not on_leave, retired)
    $stmt = $conn->prepare("SELECT doctor_id FROM doctors WHERE availability_status = 'available'");
    $stmt->execute();
    $doctor_ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (empty($doctor_ids)) {
        echo json_encode(['ok' => true, 'slots' => $all_slots]);
        exit;
    }

    // A slot is available if at least one doctor has no appointment at that date+time
    $placeholders = implode(',', array_fill(0, count($doctor_ids), '?'));
    $stmt = $conn->prepare("
        SELECT TIME_FORMAT(appointment_time, '%H:%i') as t, COUNT(*) as c
        FROM appointments
        WHERE appointment_date = ?
          AND status IN ('scheduled', 'ongoing')
          AND doctor_id IN ($placeholders)
        GROUP BY t
    ");
    $stmt->execute(array_merge([$date], $doctor_ids));
    $busy_at = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $busy_at[$row['t']] = (int)$row['c'];
    }
    $doctor_count = count($doctor_ids);
    $available = [];
    foreach ($all_slots as $slot) {
        $busy = $busy_at[$slot] ?? 0;
        if ($busy < $doctor_count) {
            $available[] = $slot;
        }
    }

    echo json_encode(['ok' => true, 'slots' => $available]);
} catch (Exception $e) {
    error_log('get_available_slots: ' . $e->getMessage());
    echo json_encode(['ok' => false, 'slots' => [], 'error' => 'Server error']);
}
