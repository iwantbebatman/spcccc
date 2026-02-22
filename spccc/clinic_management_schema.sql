-- ============================================================================
-- CLINIC MANAGEMENT SYSTEM - MySQL Database Schema
-- ============================================================================
-- InnoDB Storage Engine with Full Normalization (3NF)
-- Designed for data privacy, performance, and scalability
-- ============================================================================

-- Create Database
CREATE DATABASE IF NOT EXISTS clinic_management;
USE clinic_management;

-- ============================================================================
-- 1. ROLES TABLE
-- Description: Defines system roles for role-based access control (RBAC)
-- Relationships: Linked to users via user_roles junction table
-- ============================================================================
CREATE TABLE roles (
    role_id INT PRIMARY KEY AUTO_INCREMENT,
    role_name VARCHAR(50) NOT NULL UNIQUE COMMENT 'Admin, Doctor, Staff, Student',
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 2. USERS TABLE
-- Description: Core authentication and user management
-- Primary: password hashed with bcrypt/argon2, never store plaintext
-- Normalization: Separated from role-specific data
-- ============================================================================
CREATE TABLE users (
    user_id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    phone_number VARCHAR(20),
    status ENUM('active', 'inactive', 'suspended') DEFAULT 'active',
    last_login TIMESTAMP NULL,
    password_changed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_username (username),
    INDEX idx_email (email),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 3. USER_ROLES JUNCTION TABLE
-- Description: Many-to-many relationship between users and roles
-- Normalization: Separates user identity from role assignment
-- Allows single user to have multiple roles (e.g., Doctor + Admin)
-- ============================================================================
CREATE TABLE user_roles (
    user_role_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    role_id INT NOT NULL,
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (role_id) REFERENCES roles(role_id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_role (user_id, role_id),
    INDEX idx_role_id (role_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 4. DEPARTMENTS TABLE
-- Description: Medical departments/specializations
-- Relationships: Referenced by doctors for their specialization
-- ============================================================================
CREATE TABLE departments (
    department_id INT PRIMARY KEY AUTO_INCREMENT,
    department_name VARCHAR(100) NOT NULL UNIQUE,
    description TEXT,
    head_doctor_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX idx_department_name (department_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 5. DOCTORS TABLE
-- Description: Doctor-specific information
-- Normalization: Extends users table via user_id foreign key
-- Privacy: Sensitive data (license, certifications) stored securely
-- ============================================================================
CREATE TABLE doctors (
    doctor_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL UNIQUE,
    license_number VARCHAR(50) NOT NULL UNIQUE,
    specialization VARCHAR(100),
    department_id INT,
    qualification VARCHAR(255),
    years_experience INT,
    availability_status ENUM('available', 'on_leave', 'retired') DEFAULT 'available',
    consultation_fee DECIMAL(10, 2),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(department_id),
    INDEX idx_license_number (license_number),
    INDEX idx_department_id (department_id),
    INDEX idx_availability (availability_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add foreign key to departments for head_doctor_id
ALTER TABLE departments 
ADD FOREIGN KEY (head_doctor_id) REFERENCES doctors(doctor_id);

-- ============================================================================
-- 6. STAFF TABLE
-- Description: Non-doctor clinical and administrative staff
-- Normalization: Extends users table via user_id foreign key
-- ============================================================================
CREATE TABLE staff (
    staff_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL UNIQUE,
    job_title VARCHAR(100) NOT NULL,
    department_id INT,
    hire_date DATE,
    employment_status ENUM('active', 'on_leave', 'terminated') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(department_id),
    INDEX idx_job_title (job_title),
    INDEX idx_employment_status (employment_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 7. STUDENTS_PATIENTS TABLE
-- Description: Student/patient records with demographic and emergency info
-- Normalization: Separated into demographic (address) and health data
-- Privacy: HIPAA/GDPR compliant structure
-- ============================================================================
CREATE TABLE students_patients (
    student_patient_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL UNIQUE,
    date_of_birth DATE NOT NULL,
    gender ENUM('male', 'female', 'other', 'prefer_not_to_say'),
    blood_group VARCHAR(5),
    allergies TEXT COMMENT 'Comma-separated list of allergies',
    chronic_conditions TEXT COMMENT 'Existing medical conditions',
    emergency_contact_name VARCHAR(100),
    emergency_contact_phone VARCHAR(20),
    emergency_contact_relationship VARCHAR(50),
    insurance_provider VARCHAR(100),
    insurance_policy_number VARCHAR(50),
    registration_date DATE NOT NULL,
    status ENUM('active', 'inactive', 'graduated') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_date_of_birth (date_of_birth),
    INDEX idx_registration_date (registration_date),
    INDEX idx_status (status),
    INDEX idx_blood_group (blood_group)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 8. ADDRESSES TABLE
-- Description: Address information for students/patients
-- Normalization: Separated for data integrity and reusability
-- ============================================================================
CREATE TABLE addresses (
    address_id INT PRIMARY KEY AUTO_INCREMENT,
    student_patient_id INT NOT NULL,
    address_type ENUM('residential', 'postal', 'billing') DEFAULT 'residential',
    street_address VARCHAR(255) NOT NULL,
    city VARCHAR(100) NOT NULL,
    state_province VARCHAR(100),
    postal_code VARCHAR(20),
    country VARCHAR(100),
    is_primary BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (student_patient_id) REFERENCES students_patients(student_patient_id) ON DELETE CASCADE,
    INDEX idx_address_type (address_type),
    INDEX idx_city (city)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 9. APPOINTMENTS TABLE
-- Description: Appointment requests and scheduling
-- Normalization: Stores appointment metadata; links doctor, student, and consultation
-- Privacy: Time slot can be encrypted if needed
-- ============================================================================
CREATE TABLE appointments (
    appointment_id INT PRIMARY KEY AUTO_INCREMENT,
    student_patient_id INT NOT NULL,
    doctor_id INT NOT NULL,
    appointment_date DATE NOT NULL,
    appointment_time TIME NOT NULL,
    appointment_type ENUM('general_checkup', 'follow_up', 'emergency', 'consultation') DEFAULT 'general_checkup',
    status ENUM('scheduled', 'completed', 'cancelled', 'no_show') DEFAULT 'scheduled',
    reason_for_visit TEXT,
    notes TEXT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (student_patient_id) REFERENCES students_patients(student_patient_id) ON DELETE RESTRICT,
    FOREIGN KEY (doctor_id) REFERENCES doctors(doctor_id) ON DELETE RESTRICT,
    FOREIGN KEY (created_by) REFERENCES users(user_id),
    INDEX idx_appointment_date (appointment_date),
    INDEX idx_status (status),
    INDEX idx_doctor_date (doctor_id, appointment_date),
    INDEX idx_student_patient_id (student_patient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 10. CONSULTATIONS TABLE
-- Description: Detailed consultation records and medical observations
-- Normalization: Separated from appointments for independent consultation tracking
-- Privacy: Diagnosis and observations are sensitive HIPAA data
-- ============================================================================
CREATE TABLE consultations (
    consultation_id INT PRIMARY KEY AUTO_INCREMENT,
    appointment_id INT NOT NULL,
    doctor_id INT NOT NULL,
    student_patient_id INT NOT NULL,
    consultation_date DATETIME NOT NULL,
    chief_complaint VARCHAR(255),
    history_of_present_illness TEXT,
    vital_signs_bp VARCHAR(20) COMMENT 'Systolic/Diastolic e.g., 120/80',
    vital_signs_heart_rate INT COMMENT 'Beats per minute',
    vital_signs_temperature DECIMAL(5, 2) COMMENT 'In Celsius',
    vital_signs_respiratory_rate INT,
    physical_examination TEXT,
    preliminary_diagnosis TEXT,
    treatment_plan TEXT,
    consultation_notes TEXT,
    follow_up_required BOOLEAN DEFAULT FALSE,
    follow_up_date DATE,
    consultation_status ENUM('completed', 'pending', 'incomplete') DEFAULT 'completed',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (appointment_id) REFERENCES appointments(appointment_id) ON DELETE RESTRICT,
    FOREIGN KEY (doctor_id) REFERENCES doctors(doctor_id) ON DELETE RESTRICT,
    FOREIGN KEY (student_patient_id) REFERENCES students_patients(student_patient_id) ON DELETE RESTRICT,
    INDEX idx_consultation_date (consultation_date),
    INDEX idx_doctor_id (doctor_id),
    INDEX idx_student_patient_id (student_patient_id),
    INDEX idx_follow_up_required (follow_up_required)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 11. MEDICAL_HISTORY TABLE
-- Description: Historical medical records and conditions
-- Normalization: Separated for maintaining complete patient history
-- Privacy: Core HIPAA-protected health information
-- ============================================================================
CREATE TABLE medical_history (
    history_id INT PRIMARY KEY AUTO_INCREMENT,
    student_patient_id INT NOT NULL,
    condition_name VARCHAR(255) NOT NULL,
    diagnosis_date DATE,
    status ENUM('active', 'resolved', 'chronic', 'cured') DEFAULT 'active',
    icd_code VARCHAR(20) COMMENT 'International Classification of Diseases code',
    severity ENUM('mild', 'moderate', 'severe') DEFAULT 'moderate',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (student_patient_id) REFERENCES students_patients(student_patient_id) ON DELETE CASCADE,
    INDEX idx_condition_name (condition_name),
    INDEX idx_status (status),
    INDEX idx_diagnosis_date (diagnosis_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 12. PRESCRIPTIONS TABLE
-- Description: Digital prescription records
-- Normalization: Main prescription record; line items in separate table
-- Privacy: Medication information is sensitive
-- ============================================================================
CREATE TABLE prescriptions (
    prescription_id INT PRIMARY KEY AUTO_INCREMENT,
    consultation_id INT NOT NULL,
    doctor_id INT NOT NULL,
    student_patient_id INT NOT NULL,
    prescription_date DATE NOT NULL,
    issued_date DATETIME NOT NULL,
    validity_end_date DATE,
    status ENUM('issued', 'filled', 'partially_filled', 'expired', 'cancelled') DEFAULT 'issued',
    special_instructions TEXT COMMENT 'Special handling or warnings',
    refills_allowed INT DEFAULT 0,
    refills_remaining INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (consultation_id) REFERENCES consultations(consultation_id) ON DELETE RESTRICT,
    FOREIGN KEY (doctor_id) REFERENCES doctors(doctor_id) ON DELETE RESTRICT,
    FOREIGN KEY (student_patient_id) REFERENCES students_patients(student_patient_id) ON DELETE RESTRICT,
    INDEX idx_prescription_date (prescription_date),
    INDEX idx_status (status),
    INDEX idx_validity_end_date (validity_end_date),
    INDEX idx_student_patient_id (student_patient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 13. PRESCRIPTION_ITEMS TABLE
-- Description: Individual medications/items within a prescription
-- Normalization: Separated from prescriptions for scalability
-- ============================================================================
CREATE TABLE prescription_items (
    item_id INT PRIMARY KEY AUTO_INCREMENT,
    prescription_id INT NOT NULL,
    medication_name VARCHAR(255) NOT NULL,
    dose VARCHAR(100),
    unit ENUM('mg', 'ml', 'mcg', 'g', 'iu', 'units', 'tablets', 'capsules', 'drops') DEFAULT 'mg',
    frequency VARCHAR(100) COMMENT 'e.g., "Twice daily", "Every 8 hours"',
    duration VARCHAR(100) COMMENT 'e.g., "For 5 days", "7 days course"',
    route ENUM('oral', 'topical', 'intravenous', 'intramuscular', 'inhalation', 'rectal') DEFAULT 'oral',
    quantity_dispensed INT,
    is_refillable BOOLEAN DEFAULT TRUE,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (prescription_id) REFERENCES prescriptions(prescription_id) ON DELETE CASCADE,
    INDEX idx_prescription_id (prescription_id),
    INDEX idx_medication_name (medication_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 14. SYSTEM_LOGS TABLE
-- Description: Audit trail for compliance, security, and accountability
-- Normalization: Comprehensive logging for all system actions
-- Privacy: Records user actions on sensitive data (HIPAA requirement)
-- ============================================================================
CREATE TABLE system_logs (
    log_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    action_type VARCHAR(100) NOT NULL COMMENT 'CREATE, UPDATE, DELETE, LOGIN, LOGOUT, VIEW, etc.',
    entity_type VARCHAR(100) COMMENT 'users, appointments, consultations, prescriptions, etc.',
    entity_id INT,
    table_affected VARCHAR(100),
    old_values JSON COMMENT 'Previous values for update/delete operations',
    new_values JSON COMMENT 'New values for create/update operations',
    ip_address VARCHAR(45) COMMENT 'IPv4 or IPv6',
    user_agent TEXT,
    status ENUM('success', 'failure', 'warning') DEFAULT 'success',
    error_message TEXT,
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(user_id),
    INDEX idx_timestamp (timestamp),
    INDEX idx_user_id (user_id),
    INDEX idx_action_type (action_type),
    INDEX idx_entity_type (entity_type),
    INDEX idx_table_affected (table_affected)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 15. REPORTS TABLE
-- Description: Generated reports for analytics and management
-- Normalization: Stores report metadata; actual report data in report_data
-- ============================================================================
CREATE TABLE reports (
    report_id INT PRIMARY KEY AUTO_INCREMENT,
    report_name VARCHAR(255) NOT NULL,
    report_type ENUM('patient_summary', 'appointment_analytics', 'prescription_usage', 'staff_performance', 'financial') DEFAULT 'patient_summary',
    generated_by INT NOT NULL,
    generated_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    report_period_start DATE,
    report_period_end DATE,
    filters JSON COMMENT 'Filter criteria used for report',
    data_format ENUM('csv', 'pdf', 'json', 'html') DEFAULT 'pdf',
    file_path VARCHAR(255),
    total_records INT,
    is_archived BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (generated_by) REFERENCES users(user_id),
    INDEX idx_report_type (report_type),
    INDEX idx_generated_date (generated_date),
    INDEX idx_report_period_start (report_period_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 16. AUDIT_LOG TABLE
-- Description: Sensitive data access audit (separate from system_logs)
-- Privacy: HIPAA/GDPR requirement - track all access to patient records
-- ============================================================================
CREATE TABLE audit_log (
    audit_id BIGINT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    accessed_by_role VARCHAR(50),
    patient_id INT NOT NULL COMMENT 'student_patient_id',
    data_type VARCHAR(100) COMMENT 'medical_history, prescription, consultation, etc.',
    action VARCHAR(50) COMMENT 'VIEW, DOWNLOAD, PRINT, EXPORT',
    purpose VARCHAR(255) COMMENT 'Clinical, Administrative, etc.',
    access_timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ip_address VARCHAR(45),
    duration_seconds INT,
    
    FOREIGN KEY (user_id) REFERENCES users(user_id),
    FOREIGN KEY (patient_id) REFERENCES students_patients(student_patient_id),
    INDEX idx_access_timestamp (access_timestamp),
    INDEX idx_patient_id (patient_id),
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- INDEXES FOR PERFORMANCE OPTIMIZATION
-- ============================================================================

-- Composite indexes for common queries
CREATE INDEX idx_appointments_doctor_status ON appointments(doctor_id, status, appointment_date);
CREATE INDEX idx_consultations_doctor_date ON consultations(doctor_id, consultation_date);
CREATE INDEX idx_prescriptions_patient_status ON prescriptions(student_patient_id, status, prescription_date);
CREATE INDEX idx_medical_history_patient_status ON medical_history(student_patient_id, status);

-- ============================================================================
-- SAMPLE DATA INSERTION (Optional - for testing)
-- ============================================================================

-- Insert roles
INSERT INTO roles (role_name, description) VALUES
('Admin', 'System administrator with full access'),
('Doctor', 'Medical doctor with consultation privileges'),
('Staff', 'Clinical or administrative staff'),
('Student', 'Student or patient user');

-- Insert departments
INSERT INTO departments (department_name, description) VALUES
('General Medicine', 'General medical consultation'),
('Pediatrics', 'Child health and medicine'),
('Surgery', 'Surgical procedures and consultation'),
('Psychiatry', 'Mental health and counseling'),
('Cardiology', 'Heart and cardiovascular health');

-- ============================================================================
-- VIEW FOR PATIENT SUMMARY (Optional - useful for queries)
-- ============================================================================
CREATE VIEW patient_summary_view AS
SELECT 
    u.user_id,
    CONCAT(u.first_name, ' ', u.last_name) AS patient_name,
    u.email,
    u.phone_number,
    sp.date_of_birth,
    sp.blood_group,
    sp.emergency_contact_name,
    sp.emergency_contact_phone,
    COUNT(DISTINCT a.appointment_id) AS total_appointments,
    COUNT(DISTINCT c.consultation_id) AS total_consultations,
    COUNT(DISTINCT p.prescription_id) AS total_prescriptions,
    sp.created_at AS registration_date
FROM users u
LEFT JOIN students_patients sp ON u.user_id = sp.user_id
LEFT JOIN appointments a ON sp.student_patient_id = a.student_patient_id
LEFT JOIN consultations c ON sp.student_patient_id = c.student_patient_id
LEFT JOIN prescriptions p ON sp.student_patient_id = p.student_patient_id
GROUP BY u.user_id, sp.student_patient_id;

-- ============================================================================
-- END OF SCHEMA
-- ============================================================================
