<?php
/**
 * Get Patient Details for Doctor Portal
 * 
 * Purpose: Fetch detailed patient information via AJAX
 * Returns: HTML with patient medical history, consultations, and prescriptions
 * 
 * Security: 
 * - Verifies doctor is requesting their own patient's data
 * - Uses PDO prepared statements
 * - Returns JSON response for AJAX handling
 */

require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

// Security: Check if user is doctor
checkAuth(ROLE_DOCTOR);

$user_id = $_SESSION['user_id'];
$patient_id = isset($_GET['patient_id']) ? intval($_GET['patient_id']) : 0;
$section = isset($_GET['section']) ? $_GET['section'] : 'overview';

if (!$patient_id) {
    die('<div class="alert alert-danger">Invalid patient ID</div>');
}

try {
    $conn = getDBConnection();
    
    // Get doctor_id from doctors table
    $doctor_query = "SELECT doctor_id FROM doctors WHERE user_id = :user_id";
    $doctor_stmt = $conn->prepare($doctor_query);
    $doctor_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $doctor_stmt->execute();
    $doctor_result = $doctor_stmt->fetch(PDO::FETCH_ASSOC);
    $doctor_id = $doctor_result['doctor_id'];
    
    // Verify this doctor has consultations with this patient
    $verify_query = "SELECT COUNT(*) as count FROM consultations 
                     WHERE doctor_id = :doctor_id AND student_patient_id = :patient_id";
    $verify_stmt = $conn->prepare($verify_query);
    $verify_stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
    $verify_stmt->bindParam(':patient_id', $patient_id, PDO::PARAM_INT);
    $verify_stmt->execute();
    $verify_result = $verify_stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($verify_result['count'] == 0) {
        die('<div class="alert alert-danger">Access denied: You do not have consultations with this patient</div>');
    }
    
    // Get patient basic information
    $patient_query = "SELECT 
                        u.user_id,
                        u.first_name,
                        u.last_name,
                        u.phone_number,
                        u.email,
                        sp.student_patient_id,
                        sp.date_of_birth,
                        sp.blood_group,
                        sp.gender,
                        sp.allergies,
                        sp.chronic_conditions,
                        sp.emergency_contact_name,
                        sp.emergency_contact_phone,
                        sp.emergency_contact_relationship,
                        sp.registration_date
                      FROM students_patients sp
                      INNER JOIN users u ON sp.user_id = u.user_id
                      WHERE sp.student_patient_id = :patient_id";
    
    $patient_stmt = $conn->prepare($patient_query);
    $patient_stmt->bindParam(':patient_id', $patient_id, PDO::PARAM_INT);
    $patient_stmt->execute();
    $patient = $patient_stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$patient) {
        die('<div class="alert alert-danger">Patient not found</div>');
    }
    
    // Get medical history
    $history_query = "SELECT * FROM medical_history 
                      WHERE student_patient_id = :patient_id 
                      ORDER BY diagnosis_date DESC LIMIT 10";
    $history_stmt = $conn->prepare($history_query);
    $history_stmt->bindParam(':patient_id', $patient_id, PDO::PARAM_INT);
    $history_stmt->execute();
    $medical_history = $history_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get consultations by this doctor with this patient
    $consultations_query = "SELECT 
                              c.consultation_id,
                              c.consultation_date,
                              c.consultation_time,
                              c.visit_type,
                              c.symptoms,
                              c.diagnosis,
                              c.treatment_plan,
                              c.follow_up_notes,
                              c.created_at
                            FROM consultations c
                            WHERE c.student_patient_id = :patient_id 
                            AND c.doctor_id = :doctor_id
                            ORDER BY c.consultation_date DESC, c.consultation_time DESC";
    
    $consultations_stmt = $conn->prepare($consultations_query);
    $consultations_stmt->bindParam(':patient_id', $patient_id, PDO::PARAM_INT);
    $consultations_stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
    $consultations_stmt->execute();
    $consultations = $consultations_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get prescriptions for this patient
    $prescriptions_query = "SELECT 
                              p.prescription_id,
                              p.prescription_date,
                              p.status,
                              p.special_instructions,
                              p.validity_end_date,
                              c.consultation_id,
                              c.consultation_date
                            FROM prescriptions p
                            INNER JOIN consultations c ON p.consultation_id = c.consultation_id
                            WHERE p.student_patient_id = :patient_id 
                            AND p.doctor_id = :doctor_id
                            ORDER BY p.prescription_date DESC";
    
    $prescriptions_stmt = $conn->prepare($prescriptions_query);
    $prescriptions_stmt->bindParam(':patient_id', $patient_id, PDO::PARAM_INT);
    $prescriptions_stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
    $prescriptions_stmt->execute();
    $prescriptions = $prescriptions_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Calculate age
    $dob = new DateTime($patient['date_of_birth']);
    $today = new DateTime();
    $age = $today->diff($dob)->y;
    
    // Output based on section
    if ($section === 'medical'): ?>
        <div class="detail-item">
            <label>Blood Group</label>
            <?php if (!empty($patient['blood_group'])): ?>
                <p style="display: inline-block; background: rgba(239, 68, 68, 0.1); color: #dc2626; padding: 4px 10px; border-radius: 6px; margin: 0;">
                    <?php echo htmlspecialchars($patient['blood_group']); ?>
                </p>
            <?php else: ?>
                <p>Not recorded</p>
            <?php endif; ?>
        </div>

        <div class="detail-item">
            <label>Allergies</label>
            <?php if (!empty($patient['allergies'])): ?>
                <p><?php echo nl2br(htmlspecialchars($patient['allergies'])); ?></p>
            <?php else: ?>
                <p style="color: var(--text-light);">No known allergies reported</p>
            <?php endif; ?>
        </div>

        <div class="detail-item">
            <label>Chronic Conditions</label>
            <?php if (!empty($patient['chronic_conditions'])): ?>
                <p><?php echo nl2br(htmlspecialchars($patient['chronic_conditions'])); ?></p>
            <?php else: ?>
                <p style="color: var(--text-light);">No chronic conditions recorded</p>
            <?php endif; ?>
        </div>

        <?php if (!empty($patient['emergency_contact_name'])): ?>
            <div style="border-top: 1px solid var(--border-color); padding-top: 16px; margin-top: 16px;">
                <h6 style="font-size: 12px; font-weight: 700; color: var(--text-gray); text-transform: uppercase; margin-bottom: 12px;">Emergency Contact</h6>
                <div class="detail-grid">
                    <div class="detail-item">
                        <label>Name</label>
                        <p><?php echo htmlspecialchars($patient['emergency_contact_name']); ?></p>
                    </div>
                    <div class="detail-item">
                        <label>Relationship</label>
                        <p><?php echo htmlspecialchars($patient['emergency_contact_relationship']); ?></p>
                    </div>
                    <div class="detail-item">
                        <label>Phone</label>
                        <p><?php echo htmlspecialchars($patient['emergency_contact_phone']); ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    <?php elseif ($section === 'consultations'): ?>
        <?php if (empty($consultations)): ?>
            <div style="text-align: center; padding: 24px; color: var(--text-light);">
                <div style="font-size: 24px; margin-bottom: 8px;">📋</div>
                <p>No consultations recorded yet</p>
            </div>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 12px;">
                <?php foreach ($consultations as $consultation): ?>
                    <div class="consultation-item">
                        <div class="consultation-date">
                            📅 <?php echo date('M d, Y \a\t H:i', strtotime($consultation['consultation_date'] . ' ' . ($consultation['consultation_time'] ?? '00:00'))); ?>
                        </div>
                        <div class="consultation-reason" style="margin-bottom: 8px;">
                            <?php echo htmlspecialchars($consultation['visit_type'] ?? 'Consultation'); ?>
                        </div>
                        <div style="margin-bottom: 8px; font-size: 12px; color: var(--text-gray);">
                            <strong>Symptoms:</strong> <?php echo htmlspecialchars(substr($consultation['symptoms'] ?? '', 0, 60)); ?>...
                        </div>
                        <div style="margin-bottom: 8px; font-size: 12px; color: var(--text-gray);">
                            <strong>Diagnosis:</strong> <?php echo htmlspecialchars(substr($consultation['diagnosis'] ?? '', 0, 60)); ?>...
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php else: // overview section ?>
        <div class="detail-grid">
            <div class="detail-item">
                <label>Full Name</label>
                <p><?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?></p>
            </div>
            <div class="detail-item">
                <label>Age</label>
                <p><?php echo $age; ?> years old</p>
            </div>
            <div class="detail-item">
                <label>Gender</label>
                <p><?php echo htmlspecialchars(ucfirst($patient['gender'] ?? 'N/A')); ?></p>
            </div>
            <div class="detail-item">
                <label>Email</label>
                <p><?php echo htmlspecialchars($patient['email']); ?></p>
            </div>
            <div class="detail-item">
                <label>Phone</label>
                <p><?php echo htmlspecialchars($patient['phone_number'] ?? 'N/A'); ?></p>
            </div>
            <div class="detail-item">
                <label>DOB</label>
                <p><?php echo htmlspecialchars($patient['date_of_birth']); ?></p>
            </div>
        </div>

        <div style="border-top: 1px solid var(--border-color); padding-top: 16px; margin-top: 16px;">
            <h6 style="font-size: 12px; font-weight: 700; color: var(--text-gray); text-transform: uppercase; margin-bottom: 12px;">Statistics</h6>
            <div class="detail-grid">
                <div class="detail-item">
                    <label>Total Consultations</label>
                    <p style="font-size: 18px; font-weight: 700; color: var(--primary-teal);"><?php echo count($consultations); ?></p>
                </div>
                <div class="detail-item">
                    <label>Total Prescriptions</label>
                    <p style="font-size: 18px; font-weight: 700; color: var(--primary-teal);"><?php echo count($prescriptions); ?></p>
                </div>
            </div>
        </div>
    <?php endif; ?>
    
} catch (Exception $e) {
    error_log('Error fetching patient details: ' . $e->getMessage());
    ?>
    <div class="alert alert-danger">
        Error loading patient details: <?php echo htmlspecialchars($e->getMessage()); ?>
    </div>
    <?php
}
?>
