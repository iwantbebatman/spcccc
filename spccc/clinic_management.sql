-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3307
-- Generation Time: Feb 22, 2026 at 05:19 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `clinic_management`
--

-- --------------------------------------------------------

--
-- Table structure for table `addresses`
--

CREATE TABLE `addresses` (
  `address_id` int(11) NOT NULL,
  `student_patient_id` int(11) NOT NULL,
  `address_type` enum('residential','postal','billing') DEFAULT 'residential',
  `street_address` varchar(255) NOT NULL,
  `city` varchar(100) NOT NULL,
  `state_province` varchar(100) DEFAULT NULL,
  `postal_code` varchar(20) DEFAULT NULL,
  `country` varchar(100) DEFAULT NULL,
  `is_primary` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `addresses`
--

INSERT INTO `addresses` (`address_id`, `student_patient_id`, `address_type`, `street_address`, `city`, `state_province`, `postal_code`, `country`, `is_primary`, `created_at`, `updated_at`) VALUES
(1, 10, 'residential', '', 'quezon', 'metro manila', '1107', 'Philippines', 1, '2026-02-22 15:18:57', '2026-02-22 15:18:57');

-- --------------------------------------------------------

--
-- Table structure for table `advisers`
--

CREATE TABLE `advisers` (
  `adviser_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL COMMENT 'Link to users table if adviser is a system user (staff/faculty)',
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone_number` varchar(20) DEFAULT NULL,
  `department` varchar(100) DEFAULT NULL COMMENT 'e.g., IT Department, Nursing Department',
  `status` enum('active','inactive') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `advisers`
--

INSERT INTO `advisers` (`adviser_id`, `user_id`, `first_name`, `last_name`, `email`, `phone_number`, `department`, `status`, `created_at`, `updated_at`) VALUES
(1, NULL, 'Jayboy Caspe', 'Colo', 'jayboy.colo@bcp.edu.ph', '09171234567', 'IT Department', 'active', '2026-02-22 14:06:58', '2026-02-22 14:06:58'),
(2, NULL, 'Maria', 'Santos', 'maria.santos@bcp.edu.ph', '09172345678', 'IT Department', 'active', '2026-02-22 14:06:58', '2026-02-22 14:06:58'),
(3, NULL, 'John', 'Dela Cruz', 'john.delacruz@bcp.edu.ph', '09173456789', 'Nursing Department', 'active', '2026-02-22 14:06:58', '2026-02-22 14:06:58');

-- --------------------------------------------------------

--
-- Table structure for table `announcements`
--

CREATE TABLE `announcements` (
  `announcement_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `image_path` varchar(500) NOT NULL COMMENT 'Relative path under uploads/announcements/',
  `media_type` varchar(10) DEFAULT 'image',
  `created_by` int(11) DEFAULT NULL COMMENT 'Admin user_id',
  `is_active` tinyint(1) DEFAULT 1,
  `display_order` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `announcements`
--

INSERT INTO `announcements` (`announcement_id`, `title`, `image_path`, `media_type`, `created_by`, `is_active`, `display_order`, `created_at`, `updated_at`) VALUES
(1, 'Announcement', 'uploads/announcements/ann_1771769889_ef101033.jpg', 'image', 1, 1, 0, '2026-02-22 14:18:09', '2026-02-22 14:18:09'),
(2, 'Announcement', 'uploads/announcements/ann_1771769930_35a385ec.jpg', 'image', 1, 1, 0, '2026-02-22 14:18:50', '2026-02-22 14:18:50'),
(4, 'Announcement', 'uploads/announcements/ann_1771774302_af3d2c58.jpg', 'image', 1, 1, 0, '2026-02-22 15:31:42', '2026-02-22 15:31:42'),
(5, 'Announcement', 'uploads/announcements/ann_1771774316_3df03ee7.jpg', 'image', 1, 1, 0, '2026-02-22 15:31:56', '2026-02-22 15:31:56'),
(6, 'Announcement', 'uploads/announcements/ann_1771774454_1a766b5e.mp4', 'video', 1, 1, 0, '2026-02-22 15:34:14', '2026-02-22 15:34:14');

-- --------------------------------------------------------

--
-- Table structure for table `appointments`
--

CREATE TABLE `appointments` (
  `appointment_id` int(11) NOT NULL,
  `student_patient_id` int(11) NOT NULL,
  `doctor_id` int(11) DEFAULT NULL,
  `appointment_date` date NOT NULL,
  `appointment_time` time NOT NULL,
  `appointment_type` enum('general_checkup','follow_up','emergency','consultation') DEFAULT 'general_checkup',
  `status` enum('pending','scheduled','ongoing','completed','cancelled','no_show','rejected') DEFAULT 'scheduled',
  `reason_for_visit` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `appointments`
--

INSERT INTO `appointments` (`appointment_id`, `student_patient_id`, `doctor_id`, `appointment_date`, `appointment_time`, `appointment_type`, `status`, `reason_for_visit`, `notes`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 1, 2, '2026-02-24', '09:30:00', 'general_checkup', 'completed', 'Regular health checkup', 'Student requested general medical consultation', 3, '2026-02-22 10:27:33', '2026-02-22 11:18:48'),
(2, 1, 2, '2026-02-17', '10:00:00', 'general_checkup', 'completed', 'Follow-up consultation for previous condition', 'Completed - Student showed up for appointment', 3, '2026-02-22 10:27:34', '2026-02-22 10:27:34'),
(3, 1, 2, '2026-03-01', '14:00:00', 'follow_up', '', 'Follow-up consultation', 'Scheduled follow-up from previous consultation', 3, '2026-02-22 10:27:34', '2026-02-22 11:15:12'),
(4, 1, 2, '2026-02-23', '11:00:00', 'consultation', 'cancelled', 'Initial consultation', 'Cancelled by student - schedule conflict', 3, '2026-02-22 10:27:34', '2026-02-22 10:27:34'),
(5, 10, 2, '2026-02-23', '08:00:00', 'general_checkup', 'completed', 'sakit poso', NULL, 67, '2026-02-22 13:44:29', '2026-02-22 13:49:03'),
(6, 10, NULL, '2026-02-23', '08:30:00', 'general_checkup', 'rejected', 'sakit poso', NULL, 67, '2026-02-22 14:44:17', '2026-02-22 14:45:37'),
(7, 10, NULL, '2026-02-23', '08:30:00', 'general_checkup', 'rejected', 'sakit poso', NULL, 67, '2026-02-22 14:44:55', '2026-02-22 14:45:39'),
(8, 10, 2, '2026-02-23', '08:30:00', 'general_checkup', 'scheduled', 'sakit poso', NULL, 67, '2026-02-22 14:45:07', '2026-02-22 14:45:48');

-- --------------------------------------------------------

--
-- Table structure for table `appointment_notifications`
--

CREATE TABLE `appointment_notifications` (
  `notification_id` int(11) NOT NULL,
  `appointment_id` int(11) NOT NULL,
  `student_patient_id` int(11) NOT NULL,
  `notification_type` enum('approved','rejected','rescheduled','reminder') NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `appointment_notifications`
--

INSERT INTO `appointment_notifications` (`notification_id`, `appointment_id`, `student_patient_id`, `notification_type`, `message`, `is_read`, `created_at`) VALUES
(1, 5, 10, 'approved', 'Your appointment has been approved. Date: Feb 23, 2026 at 08:00 AM. Doctor: Dr. John Smith.', 0, '2026-02-22 13:46:01'),
(2, 6, 10, 'rejected', 'Your appointment request has been declined. Please contact the clinic for more information.', 0, '2026-02-22 14:45:37'),
(3, 7, 10, 'rejected', 'Your appointment request has been declined. Please contact the clinic for more information.', 0, '2026-02-22 14:45:39'),
(4, 8, 10, 'approved', 'Your appointment has been approved. Date: Feb 23, 2026 at 08:30 AM. Doctor: Dr. John Smith.', 0, '2026-02-22 14:45:48');

-- --------------------------------------------------------

--
-- Table structure for table `audit_log`
--

CREATE TABLE `audit_log` (
  `audit_id` bigint(20) NOT NULL,
  `user_id` int(11) NOT NULL,
  `accessed_by_role` varchar(50) DEFAULT NULL,
  `patient_id` int(11) NOT NULL COMMENT 'student_patient_id',
  `data_type` varchar(100) DEFAULT NULL COMMENT 'medical_history, prescription, consultation, etc.',
  `action` varchar(50) DEFAULT NULL COMMENT 'VIEW, DOWNLOAD, PRINT, EXPORT',
  `purpose` varchar(255) DEFAULT NULL COMMENT 'Clinical, Administrative, etc.',
  `access_timestamp` timestamp NOT NULL DEFAULT current_timestamp(),
  `ip_address` varchar(45) DEFAULT NULL,
  `duration_seconds` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `consultations`
--

CREATE TABLE `consultations` (
  `consultation_id` int(11) NOT NULL,
  `appointment_id` int(11) NOT NULL,
  `doctor_id` int(11) NOT NULL,
  `student_patient_id` int(11) NOT NULL,
  `consultation_date` datetime NOT NULL,
  `chief_complaint` varchar(255) DEFAULT NULL,
  `history_of_present_illness` text DEFAULT NULL,
  `vital_signs_bp` varchar(20) DEFAULT NULL COMMENT 'Systolic/Diastolic e.g., 120/80',
  `vital_signs_heart_rate` int(11) DEFAULT NULL COMMENT 'Beats per minute',
  `vital_signs_temperature` decimal(5,2) DEFAULT NULL COMMENT 'In Celsius',
  `vital_signs_respiratory_rate` int(11) DEFAULT NULL,
  `physical_examination` text DEFAULT NULL,
  `preliminary_diagnosis` text DEFAULT NULL,
  `treatment_plan` text DEFAULT NULL,
  `consultation_notes` text DEFAULT NULL,
  `follow_up_required` tinyint(1) DEFAULT 0,
  `follow_up_date` date DEFAULT NULL,
  `consultation_status` enum('completed','pending','incomplete') DEFAULT 'completed',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `consultations`
--

INSERT INTO `consultations` (`consultation_id`, `appointment_id`, `doctor_id`, `student_patient_id`, `consultation_date`, `chief_complaint`, `history_of_present_illness`, `vital_signs_bp`, `vital_signs_heart_rate`, `vital_signs_temperature`, `vital_signs_respiratory_rate`, `physical_examination`, `preliminary_diagnosis`, `treatment_plan`, `consultation_notes`, `follow_up_required`, `follow_up_date`, `consultation_status`, `created_at`, `updated_at`) VALUES
(1, 2, 2, 1, '2026-02-17 18:27:34', 'Fever and sore throat', 'Patient reports onset of fever 3 days ago with associated sore throat. Denies cough or dyspnea.', '118/76', 72, 37.80, 18, 'Throat appears erythematous, no exudate visible. Lymph nodes slightly enlarged. Lungs clear.', 'Acute pharyngitis, likely viral', 'Rest, fluids, paracetamol for symptoms. Monitor temperature.', 'Patient tolerated exam well. Advised to return if symptoms worsen.', 1, '2026-03-01', 'completed', '2026-02-22 10:27:34', '2026-02-22 10:27:34'),
(2, 1, 2, 1, '2026-02-24 09:30:00', 'Regular health checkup', '', NULL, NULL, NULL, NULL, NULL, '', '', '', 0, NULL, 'completed', '2026-02-22 11:18:48', '2026-02-22 11:18:48'),
(3, 5, 2, 10, '2026-02-23 08:00:00', 'sakit poso', 'ghfhgfhgf', '80110', 90, 39.80, 43, NULL, 'panget kaya sakitin', 'retoke', 'suicide', 0, NULL, 'completed', '2026-02-22 13:49:03', '2026-02-22 13:49:03');

-- --------------------------------------------------------

--
-- Table structure for table `consultations_audit`
--

CREATE TABLE `consultations_audit` (
  `audit_id` int(11) NOT NULL,
  `consultation_id` int(11) NOT NULL,
  `action` varchar(50) NOT NULL COMMENT 'created, updated, viewed, deleted',
  `created_by` int(11) DEFAULT NULL COMMENT 'User ID who performed the action',
  `action_timestamp` timestamp NOT NULL DEFAULT current_timestamp(),
  `notes` varchar(500) DEFAULT NULL COMMENT 'Additional notes about the action'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `department_id` int(11) NOT NULL,
  `department_name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `head_doctor_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `departments`
--

INSERT INTO `departments` (`department_id`, `department_name`, `description`, `head_doctor_id`, `created_at`) VALUES
(1, 'General Medicine', 'General medical consultation', NULL, '2026-02-22 08:35:30'),
(2, 'Pediatrics', 'Child health and medicine', NULL, '2026-02-22 08:35:30'),
(3, 'Surgery', 'Surgical procedures and consultation', NULL, '2026-02-22 08:35:30'),
(4, 'Psychiatry', 'Mental health and counseling', NULL, '2026-02-22 08:35:30'),
(5, 'Cardiology', 'Heart and cardiovascular health', NULL, '2026-02-22 08:35:30');

-- --------------------------------------------------------

--
-- Table structure for table `doctors`
--

CREATE TABLE `doctors` (
  `doctor_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `license_number` varchar(50) NOT NULL,
  `specialization` varchar(100) DEFAULT NULL,
  `department_id` int(11) DEFAULT NULL,
  `qualification` varchar(255) DEFAULT NULL,
  `years_experience` int(11) DEFAULT NULL,
  `availability_status` enum('available','on_leave','retired') DEFAULT 'available',
  `consultation_fee` decimal(10,2) DEFAULT NULL,
  `digital_signature_path` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `doctors`
--

INSERT INTO `doctors` (`doctor_id`, `user_id`, `license_number`, `specialization`, `department_id`, `qualification`, `years_experience`, `availability_status`, `consultation_fee`, `digital_signature_path`, `created_at`, `updated_at`) VALUES
(2, 2, 'LIC-2024-001', 'General Practitioner', 1, 'MD, Bachelor of Medicine', 8, 'available', 500.00, 'uploads/signatures/sig_2_1771760446.png', '2026-02-22 10:20:49', '2026-02-22 11:40:46');

-- --------------------------------------------------------

--
-- Table structure for table `medical_history`
--

CREATE TABLE `medical_history` (
  `history_id` int(11) NOT NULL,
  `student_patient_id` int(11) NOT NULL,
  `condition_name` varchar(255) NOT NULL,
  `diagnosis_date` date DEFAULT NULL,
  `status` enum('active','resolved','chronic','cured') DEFAULT 'active',
  `icd_code` varchar(20) DEFAULT NULL COMMENT 'International Classification of Diseases code',
  `severity` enum('mild','moderate','severe') DEFAULT 'moderate',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Stand-in structure for view `patient_summary_view`
-- (See below for the actual view)
--
CREATE TABLE `patient_summary_view` (
`user_id` int(11)
,`patient_name` varchar(201)
,`email` varchar(100)
,`phone_number` varchar(20)
,`date_of_birth` date
,`blood_group` varchar(5)
,`emergency_contact_name` varchar(100)
,`emergency_contact_phone` varchar(20)
,`total_appointments` bigint(21)
,`total_consultations` bigint(21)
,`total_prescriptions` bigint(21)
,`registration_date` timestamp
);

-- --------------------------------------------------------

--
-- Table structure for table `prescriptions`
--

CREATE TABLE `prescriptions` (
  `prescription_id` int(11) NOT NULL,
  `consultation_id` int(11) NOT NULL,
  `doctor_id` int(11) NOT NULL,
  `student_patient_id` int(11) NOT NULL,
  `prescription_date` date NOT NULL,
  `issued_date` datetime NOT NULL,
  `validity_end_date` date DEFAULT NULL,
  `status` enum('issued','filled','partially_filled','expired','cancelled') DEFAULT 'issued',
  `special_instructions` text DEFAULT NULL COMMENT 'Special handling or warnings',
  `refills_allowed` int(11) DEFAULT 0,
  `refills_remaining` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `prescriptions`
--

INSERT INTO `prescriptions` (`prescription_id`, `consultation_id`, `doctor_id`, `student_patient_id`, `prescription_date`, `issued_date`, `validity_end_date`, `status`, `special_instructions`, `refills_allowed`, `refills_remaining`, `created_at`, `updated_at`) VALUES
(1, 2, 2, 1, '2026-02-22', '2026-02-22 12:18:48', '2026-03-24', 'issued', NULL, 0, 0, '2026-02-22 11:18:48', '2026-02-22 11:18:48'),
(2, 3, 2, 10, '2026-02-22', '2026-02-22 14:49:03', '2026-03-24', 'issued', NULL, 0, 0, '2026-02-22 13:49:03', '2026-02-22 13:49:03');

-- --------------------------------------------------------

--
-- Table structure for table `prescription_items`
--

CREATE TABLE `prescription_items` (
  `item_id` int(11) NOT NULL,
  `prescription_id` int(11) NOT NULL,
  `medication_name` varchar(255) NOT NULL,
  `dose` varchar(100) DEFAULT NULL,
  `unit` enum('mg','ml','mcg','g','iu','units','tablets','capsules','drops') DEFAULT 'mg',
  `frequency` varchar(100) DEFAULT NULL COMMENT 'e.g., "Twice daily", "Every 8 hours"',
  `duration` varchar(100) DEFAULT NULL COMMENT 'e.g., "For 5 days", "7 days course"',
  `route` enum('oral','topical','intravenous','intramuscular','inhalation','rectal') DEFAULT 'oral',
  `quantity_dispensed` int(11) DEFAULT NULL,
  `is_refillable` tinyint(1) DEFAULT 1,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `prescription_items`
--

INSERT INTO `prescription_items` (`item_id`, `prescription_id`, `medication_name`, `dose`, `unit`, `frequency`, `duration`, `route`, `quantity_dispensed`, `is_refillable`, `notes`, `created_at`) VALUES
(1, 1, 'parasatukmol 2g', '1000', 'mg', 'every minute', 'lifetime', 'oral', 59, 1, NULL, '2026-02-22 11:18:48'),
(2, 2, 'parasatukmol 2g', '1000', 'tablets', 'every minute', 'lifetime', 'oral', 26, 1, NULL, '2026-02-22 13:49:03');

-- --------------------------------------------------------

--
-- Table structure for table `reports`
--

CREATE TABLE `reports` (
  `report_id` int(11) NOT NULL,
  `report_name` varchar(255) NOT NULL,
  `report_type` enum('patient_summary','appointment_analytics','prescription_usage','staff_performance','financial') DEFAULT 'patient_summary',
  `generated_by` int(11) NOT NULL,
  `generated_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `report_period_start` date DEFAULT NULL,
  `report_period_end` date DEFAULT NULL,
  `filters` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Filter criteria used for report' CHECK (json_valid(`filters`)),
  `data_format` enum('csv','pdf','json','html') DEFAULT 'pdf',
  `file_path` varchar(255) DEFAULT NULL,
  `total_records` int(11) DEFAULT NULL,
  `is_archived` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `role_id` int(11) NOT NULL,
  `role_name` varchar(50) NOT NULL COMMENT 'Admin, Doctor, Staff, Student',
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `roles`
--

INSERT INTO `roles` (`role_id`, `role_name`, `description`, `created_at`, `updated_at`) VALUES
(1, 'Admin', 'System administrator with full access', '2026-02-22 08:35:30', '2026-02-22 08:35:30'),
(2, 'Doctor', 'Medical doctor with consultation privileges', '2026-02-22 08:35:30', '2026-02-22 08:35:30'),
(3, 'Staff', 'Clinical or administrative staff', '2026-02-22 08:35:30', '2026-02-22 08:35:30'),
(4, 'Student', 'Student or patient user', '2026-02-22 08:35:30', '2026-02-22 08:35:30');

-- --------------------------------------------------------

--
-- Table structure for table `sections`
--

CREATE TABLE `sections` (
  `section_id` int(11) NOT NULL,
  `section_code` varchar(50) NOT NULL COMMENT 'e.g., BSIT32024IS',
  `section_name` varchar(100) NOT NULL COMMENT 'e.g., BSIT 32024 IS',
  `course` varchar(120) NOT NULL COMMENT 'e.g., BSIT, BSN',
  `year_level` tinyint(3) UNSIGNED NOT NULL COMMENT '1-5',
  `semester` varchar(20) DEFAULT NULL COMMENT 'e.g., 1st Semester, 2nd Semester',
  `academic_year` varchar(20) DEFAULT NULL COMMENT 'e.g., 2024-2025',
  `adviser_id` int(11) DEFAULT NULL COMMENT 'Default adviser for this section',
  `status` enum('active','inactive','archived') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `sections`
--

INSERT INTO `sections` (`section_id`, `section_code`, `section_name`, `course`, `year_level`, `semester`, `academic_year`, `adviser_id`, `status`, `created_at`, `updated_at`) VALUES
(1, 'BSIT32024IS', 'BSIT 32024 IS', 'BSIT', 3, '1st Semester', '2024-2025', 1, 'active', '2026-02-22 14:06:58', '2026-02-22 14:06:58'),
(2, 'BSIT32024A', 'BSIT 32024 A', 'BSIT', 3, '1st Semester', '2024-2025', 2, 'active', '2026-02-22 14:06:58', '2026-02-22 14:06:58'),
(3, 'BSN32024A', 'BSN 32024 A', 'BSN', 3, '1st Semester', '2024-2025', 2, 'active', '2026-02-22 14:06:58', '2026-02-22 14:06:58');

-- --------------------------------------------------------

--
-- Table structure for table `staff`
--

CREATE TABLE `staff` (
  `staff_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `job_title` varchar(100) NOT NULL,
  `department_id` int(11) DEFAULT NULL,
  `hire_date` date DEFAULT NULL,
  `employment_status` enum('active','on_leave','terminated') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `students_patients`
--

CREATE TABLE `students_patients` (
  `student_patient_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `course` varchar(120) DEFAULT NULL COMMENT 'e.g. BSIT, BSN',
  `year_level` tinyint(3) UNSIGNED DEFAULT NULL COMMENT '1-5 typical',
  `current_section_id` int(11) DEFAULT NULL COMMENT 'Current active section (for quick reference)',
  `date_of_birth` date NOT NULL,
  `gender` enum('male','female','other','prefer_not_to_say') DEFAULT NULL,
  `blood_group` varchar(5) DEFAULT NULL,
  `allergies` text DEFAULT NULL COMMENT 'Comma-separated list of allergies',
  `chronic_conditions` text DEFAULT NULL COMMENT 'Existing medical conditions',
  `emergency_contact_name` varchar(100) DEFAULT NULL,
  `emergency_contact_phone` varchar(20) DEFAULT NULL,
  `emergency_contact_relationship` varchar(50) DEFAULT NULL,
  `insurance_provider` varchar(100) DEFAULT NULL,
  `insurance_policy_number` varchar(50) DEFAULT NULL,
  `registration_date` date NOT NULL,
  `status` enum('active','inactive','graduated') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `students_patients`
--

INSERT INTO `students_patients` (`student_patient_id`, `user_id`, `course`, `year_level`, `current_section_id`, `date_of_birth`, `gender`, `blood_group`, `allergies`, `chronic_conditions`, `emergency_contact_name`, `emergency_contact_phone`, `emergency_contact_relationship`, `insurance_provider`, `insurance_policy_number`, `registration_date`, `status`, `created_at`, `updated_at`) VALUES
(1, 35, NULL, NULL, NULL, '2005-03-15', 'male', 'O+', 'Penicillin, Shellfish', 'None', 'Maria Santos', '09175559876', 'Mother', 'PhilHealth', 'PH-202500012345', '2026-02-22', 'active', '2026-02-22 10:27:33', '2026-02-22 10:27:33'),
(2, 37, NULL, NULL, NULL, '2003-02-03', 'male', 'A-', 'allergy sa balahibo ng pusa', 'basta malala', 'bebang', '1231231232', 'ate', NULL, NULL, '2026-02-22', 'active', '2026-02-22 12:20:24', '2026-02-22 12:20:24'),
(3, 74, NULL, NULL, NULL, '2000-01-01', 'male', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-02-22', 'active', '2026-02-22 13:25:39', '2026-02-22 13:25:39'),
(4, 73, NULL, NULL, NULL, '2000-01-01', 'male', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-02-22', 'active', '2026-02-22 13:25:39', '2026-02-22 13:25:39'),
(5, 72, NULL, NULL, NULL, '2000-01-01', 'male', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-02-22', 'active', '2026-02-22 13:25:39', '2026-02-22 13:25:39'),
(6, 76, NULL, NULL, NULL, '2000-01-01', 'male', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-02-22', 'active', '2026-02-22 13:25:39', '2026-02-22 13:25:39'),
(7, 71, NULL, NULL, NULL, '2000-01-01', 'male', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-02-22', 'active', '2026-02-22 13:25:39', '2026-02-22 13:25:39'),
(8, 68, NULL, NULL, NULL, '2000-01-01', 'male', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-02-22', 'active', '2026-02-22 13:25:39', '2026-02-22 13:25:39'),
(9, 70, NULL, NULL, NULL, '2000-01-01', 'male', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-02-22', 'active', '2026-02-22 13:25:39', '2026-02-22 13:25:39'),
(10, 67, NULL, NULL, NULL, '2000-01-01', 'male', NULL, NULL, NULL, 'bebang', '1231231232', 'ate', NULL, NULL, '2026-02-22', 'active', '2026-02-22 13:25:39', '2026-02-22 15:18:57'),
(11, 75, NULL, NULL, NULL, '2000-01-01', 'male', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-02-22', 'active', '2026-02-22 13:25:39', '2026-02-22 13:25:39'),
(12, 69, NULL, NULL, NULL, '2000-01-01', 'male', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-02-22', 'active', '2026-02-22 13:25:39', '2026-02-22 13:25:39');

-- --------------------------------------------------------

--
-- Table structure for table `student_sections`
--

CREATE TABLE `student_sections` (
  `student_section_id` int(11) NOT NULL,
  `student_patient_id` int(11) NOT NULL,
  `section_id` int(11) NOT NULL,
  `adviser_id` int(11) DEFAULT NULL COMMENT 'Specific adviser assigned to this student (overrides section default)',
  `academic_year` varchar(20) NOT NULL COMMENT 'e.g., 2024-2025',
  `semester` varchar(20) DEFAULT NULL COMMENT 'e.g., 1st Semester, 2nd Semester',
  `enrollment_date` date DEFAULT NULL COMMENT 'Date student enrolled in this section',
  `status` enum('active','transferred','dropped') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `system_logs`
--

CREATE TABLE `system_logs` (
  `log_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action_type` varchar(100) NOT NULL COMMENT 'CREATE, UPDATE, DELETE, LOGIN, LOGOUT, VIEW, etc.',
  `entity_type` varchar(100) DEFAULT NULL COMMENT 'users, appointments, consultations, prescriptions, etc.',
  `entity_id` int(11) DEFAULT NULL,
  `table_affected` varchar(100) DEFAULT NULL,
  `old_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Previous values for update/delete operations' CHECK (json_valid(`old_values`)),
  `new_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'New values for create/update operations' CHECK (json_valid(`new_values`)),
  `ip_address` varchar(45) DEFAULT NULL COMMENT 'IPv4 or IPv6',
  `user_agent` text DEFAULT NULL,
  `status` enum('success','failure','warning') DEFAULT 'success',
  `error_message` text DEFAULT NULL,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `system_logs`
--

INSERT INTO `system_logs` (`log_id`, `user_id`, `action_type`, `entity_type`, `entity_id`, `table_affected`, `old_values`, `new_values`, `ip_address`, `user_agent`, `status`, `error_message`, `timestamp`, `created_at`) VALUES
(1, 3, 'LOGIN', 'auth', NULL, 'users', NULL, NULL, '::1', NULL, 'success', NULL, '2026-02-22 12:12:42', '2026-02-22 12:12:42'),
(2, 67, 'LOGIN', 'auth', NULL, 'users', NULL, NULL, '::1', NULL, 'success', NULL, '2026-02-22 13:07:42', '2026-02-22 13:07:42'),
(3, 3, 'LOGIN', 'auth', NULL, 'users', NULL, NULL, '::1', NULL, 'success', NULL, '2026-02-22 13:45:12', '2026-02-22 13:45:12'),
(4, 2, 'LOGIN', 'auth', NULL, 'users', NULL, NULL, '::1', NULL, 'success', NULL, '2026-02-22 13:47:16', '2026-02-22 13:47:16'),
(5, 3, 'LOGIN', 'auth', NULL, 'users', NULL, NULL, '::1', NULL, 'success', NULL, '2026-02-22 13:49:41', '2026-02-22 13:49:41'),
(6, 67, 'LOGIN', 'auth', NULL, 'users', NULL, NULL, '::1', NULL, 'success', NULL, '2026-02-22 13:50:39', '2026-02-22 13:50:39'),
(7, 1, 'LOGIN', 'auth', NULL, 'users', NULL, NULL, '::1', NULL, 'success', NULL, '2026-02-22 14:12:46', '2026-02-22 14:12:46'),
(8, 67, 'LOGIN', 'auth', NULL, 'users', NULL, NULL, '::1', NULL, 'success', NULL, '2026-02-22 14:18:21', '2026-02-22 14:18:21'),
(9, 1, 'LOGIN', 'auth', NULL, 'users', NULL, NULL, '::1', NULL, 'success', NULL, '2026-02-22 14:18:40', '2026-02-22 14:18:40'),
(10, 67, 'LOGIN', 'auth', NULL, 'users', NULL, NULL, '::1', NULL, 'success', NULL, '2026-02-22 14:19:09', '2026-02-22 14:19:09'),
(11, 3, 'LOGIN', 'auth', NULL, 'users', NULL, NULL, '::1', NULL, 'success', NULL, '2026-02-22 14:45:28', '2026-02-22 14:45:28'),
(12, 67, 'LOGIN', 'auth', NULL, 'users', NULL, NULL, '::1', NULL, 'success', NULL, '2026-02-22 14:45:55', '2026-02-22 14:45:55'),
(13, 3, 'LOGIN', 'auth', NULL, 'users', NULL, NULL, '::1', NULL, 'success', NULL, '2026-02-22 15:22:36', '2026-02-22 15:22:36'),
(14, 67, 'LOGIN', 'auth', NULL, 'users', NULL, NULL, '::1', NULL, 'success', NULL, '2026-02-22 15:23:18', '2026-02-22 15:23:18'),
(15, 1, 'LOGIN', 'auth', NULL, 'users', NULL, NULL, '::1', NULL, 'success', NULL, '2026-02-22 15:24:24', '2026-02-22 15:24:24'),
(16, 67, 'LOGIN', 'auth', NULL, 'users', NULL, NULL, '::1', NULL, 'success', NULL, '2026-02-22 15:34:34', '2026-02-22 15:34:34'),
(17, 67, 'LOGIN', 'auth', NULL, 'users', NULL, NULL, '::1', NULL, 'success', NULL, '2026-02-22 15:36:24', '2026-02-22 15:36:24');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `phone_number` varchar(20) DEFAULT NULL,
  `status` enum('active','inactive','suspended') DEFAULT 'active',
  `last_login` timestamp NULL DEFAULT NULL,
  `password_changed_at` timestamp NULL DEFAULT NULL,
  `profile_picture` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `username`, `email`, `password_hash`, `first_name`, `last_name`, `phone_number`, `status`, `last_login`, `password_changed_at`, `profile_picture`, `created_at`, `updated_at`) VALUES
(1, 'admin', 'admin@clinic.com', '$2y$12$BWDXtE4haja/ePz2sHy6w.R4SzmhA/LiV5S2/i2mRPrbNRLjUverm', 'System', 'Administrator', '1234567890', 'active', NULL, NULL, NULL, '2026-02-22 08:36:03', '2026-02-22 09:34:49'),
(2, 'doctor1', 'doctor@clinic.com', '$2y$12$GPspwBP5tJFY0DZqb40pF.9Uedq1dKRJxUpA4DOfjrzhKkHOGImtW', 'John', 'Smith', '9876543210', 'active', NULL, NULL, NULL, '2026-02-22 08:36:03', '2026-02-22 09:34:49'),
(3, 'staff1', 'staff@clinic.com', '$2y$12$c11iSS46KBMliApRNt/Uy.UClEdVMWUQyGme9oWitzccCCquLXwNi', 'Jane', 'Doe', '5555555555', 'active', NULL, NULL, NULL, '2026-02-22 08:36:03', '2026-02-22 09:34:49'),
(35, 'student001', 'student001@clinic.com', '$2y$12$N9qo8uLOickgx2ZMRZoMyeIjZAgcg7b3XeKeUxWdeS86E36P4/F/O', 'Juan', 'Santos', '09175551234', 'active', NULL, NULL, NULL, '2026-02-22 10:27:33', '2026-02-22 10:27:33'),
(37, '2024-00121211', '2024-00121211@spcc.edu.ph', '$2y$10$eGwgyNdoR.umh1cvr2BZruScVoykYLVgPe9j4SJUqRYpjZBP06YHG', 'baklang', 'naglalaptop', '09708209121', 'active', NULL, NULL, NULL, '2026-02-22 12:20:24', '2026-02-22 12:20:24'),
(67, 'lapulapu', 'lapulapu@spcc.edu.ph', '$2y$10$F2aH5ESroBDNCv8tr1k/p.24GTlILiLbKFoSP9ejK6jpa9rsgKpxe', 'Lapu', 'Lapu', '09171234001', 'active', NULL, NULL, 'profile_67_1771767619.jpg', '2026-02-22 13:07:10', '2026-02-22 13:40:19'),
(68, 'joserizal', 'joserizal@spcc.edu.ph', '$2y$10$F2aH5ESroBDNCv8tr1k/p.24GTlILiLbKFoSP9ejK6jpa9rsgKpxe', 'Jose', 'Rizal', '09171234002', 'active', NULL, NULL, NULL, '2026-02-22 13:07:10', '2026-02-22 13:07:10'),
(69, 'mariacl', 'mariacl@spcc.edu.ph', '$2y$10$F2aH5ESroBDNCv8tr1k/p.24GTlILiLbKFoSP9ejK6jpa9rsgKpxe', 'Maria', 'Clara', '09171234003', 'active', NULL, NULL, NULL, '2026-02-22 13:07:10', '2026-02-22 13:07:10'),
(70, 'juandelacruz', 'juandelacruz@spcc.edu.ph', '$2y$10$F2aH5ESroBDNCv8tr1k/p.24GTlILiLbKFoSP9ejK6jpa9rsgKpxe', 'Juan', 'Dela Cruz', '09171234004', 'active', NULL, NULL, NULL, '2026-02-22 13:07:10', '2026-02-22 13:07:10'),
(71, 'inesmont', 'inesmont@spcc.edu.ph', '$2y$10$F2aH5ESroBDNCv8tr1k/p.24GTlILiLbKFoSP9ejK6jpa9rsgKpxe', 'Ines', 'Montinola', '09171234005', 'active', NULL, NULL, NULL, '2026-02-22 13:07:10', '2026-02-22 13:07:10'),
(72, 'eagui', 'eagui@spcc.edu.ph', '$2y$10$F2aH5ESroBDNCv8tr1k/p.24GTlILiLbKFoSP9ejK6jpa9rsgKpxe', 'Emilio', 'Aguinaldo', '09171234006', 'active', NULL, NULL, NULL, '2026-02-22 13:07:10', '2026-02-22 13:07:10'),
(73, 'amabini', 'amabini@spcc.edu.ph', '$2y$10$F2aH5ESroBDNCv8tr1k/p.24GTlILiLbKFoSP9ejK6jpa9rsgKpxe', 'Apolinario', 'Mabini', '09171234007', 'active', NULL, NULL, NULL, '2026-02-22 13:07:10', '2026-02-22 13:07:10'),
(74, 'abonifacio', 'abonifacio@spcc.edu.ph', '$2y$10$F2aH5ESroBDNCv8tr1k/p.24GTlILiLbKFoSP9ejK6jpa9rsgKpxe', 'Andres', 'Bonifacio', '09171234008', 'active', NULL, NULL, NULL, '2026-02-22 13:07:10', '2026-02-22 13:07:10'),
(75, 'lunafelipe', 'lunafelipe@spcc.edu.ph', '$2y$10$F2aH5ESroBDNCv8tr1k/p.24GTlILiLbKFoSP9ejK6jpa9rsgKpxe', 'Luna', 'Felipe', '09171234009', 'active', NULL, NULL, NULL, '2026-02-22 13:07:10', '2026-02-22 13:07:10'),
(76, 'ghonasan', 'ghonasan@spcc.edu.ph', '$2y$10$F2aH5ESroBDNCv8tr1k/p.24GTlILiLbKFoSP9ejK6jpa9rsgKpxe', 'Gregorio', 'Honasan', '09171234010', 'active', NULL, NULL, NULL, '2026-02-22 13:07:10', '2026-02-22 13:07:10');

-- --------------------------------------------------------

--
-- Table structure for table `user_roles`
--

CREATE TABLE `user_roles` (
  `user_role_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `user_roles`
--

INSERT INTO `user_roles` (`user_role_id`, `user_id`, `role_id`, `assigned_at`) VALUES
(1, 1, 1, '2026-02-22 08:36:03'),
(2, 2, 2, '2026-02-22 08:36:03'),
(3, 3, 3, '2026-02-22 08:36:03'),
(20, 35, 4, '2026-02-22 10:27:33'),
(21, 37, 4, '2026-02-22 12:20:24'),
(22, 74, 4, '2026-02-22 13:07:10'),
(23, 73, 4, '2026-02-22 13:07:10'),
(24, 72, 4, '2026-02-22 13:07:10'),
(25, 76, 4, '2026-02-22 13:07:10'),
(26, 71, 4, '2026-02-22 13:07:10'),
(27, 68, 4, '2026-02-22 13:07:10'),
(28, 70, 4, '2026-02-22 13:07:10'),
(29, 67, 4, '2026-02-22 13:07:10'),
(30, 75, 4, '2026-02-22 13:07:10'),
(31, 69, 4, '2026-02-22 13:07:10');

-- --------------------------------------------------------

--
-- Structure for view `patient_summary_view`
--
DROP TABLE IF EXISTS `patient_summary_view`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `patient_summary_view`  AS SELECT `u`.`user_id` AS `user_id`, concat(`u`.`first_name`,' ',`u`.`last_name`) AS `patient_name`, `u`.`email` AS `email`, `u`.`phone_number` AS `phone_number`, `sp`.`date_of_birth` AS `date_of_birth`, `sp`.`blood_group` AS `blood_group`, `sp`.`emergency_contact_name` AS `emergency_contact_name`, `sp`.`emergency_contact_phone` AS `emergency_contact_phone`, count(distinct `a`.`appointment_id`) AS `total_appointments`, count(distinct `c`.`consultation_id`) AS `total_consultations`, count(distinct `p`.`prescription_id`) AS `total_prescriptions`, `sp`.`created_at` AS `registration_date` FROM ((((`users` `u` left join `students_patients` `sp` on(`u`.`user_id` = `sp`.`user_id`)) left join `appointments` `a` on(`sp`.`student_patient_id` = `a`.`student_patient_id`)) left join `consultations` `c` on(`sp`.`student_patient_id` = `c`.`student_patient_id`)) left join `prescriptions` `p` on(`sp`.`student_patient_id` = `p`.`student_patient_id`)) GROUP BY `u`.`user_id`, `sp`.`student_patient_id` ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `addresses`
--
ALTER TABLE `addresses`
  ADD PRIMARY KEY (`address_id`),
  ADD KEY `student_patient_id` (`student_patient_id`),
  ADD KEY `idx_address_type` (`address_type`),
  ADD KEY `idx_city` (`city`);

--
-- Indexes for table `advisers`
--
ALTER TABLE `advisers`
  ADD PRIMARY KEY (`adviser_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_name` (`last_name`,`first_name`);

--
-- Indexes for table `announcements`
--
ALTER TABLE `announcements`
  ADD PRIMARY KEY (`announcement_id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_active_order` (`is_active`,`display_order`,`created_at`);

--
-- Indexes for table `appointments`
--
ALTER TABLE `appointments`
  ADD PRIMARY KEY (`appointment_id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_appointment_date` (`appointment_date`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_doctor_date` (`doctor_id`,`appointment_date`),
  ADD KEY `idx_student_patient_id` (`student_patient_id`),
  ADD KEY `idx_appointments_doctor_status` (`doctor_id`,`status`,`appointment_date`);

--
-- Indexes for table `appointment_notifications`
--
ALTER TABLE `appointment_notifications`
  ADD PRIMARY KEY (`notification_id`),
  ADD KEY `appointment_id` (`appointment_id`),
  ADD KEY `idx_student_read` (`student_patient_id`,`is_read`),
  ADD KEY `idx_created` (`created_at`);

--
-- Indexes for table `audit_log`
--
ALTER TABLE `audit_log`
  ADD PRIMARY KEY (`audit_id`),
  ADD KEY `idx_access_timestamp` (`access_timestamp`),
  ADD KEY `idx_patient_id` (`patient_id`),
  ADD KEY `idx_user_id` (`user_id`);

--
-- Indexes for table `consultations`
--
ALTER TABLE `consultations`
  ADD PRIMARY KEY (`consultation_id`),
  ADD KEY `appointment_id` (`appointment_id`),
  ADD KEY `idx_consultation_date` (`consultation_date`),
  ADD KEY `idx_doctor_id` (`doctor_id`),
  ADD KEY `idx_student_patient_id` (`student_patient_id`),
  ADD KEY `idx_follow_up_required` (`follow_up_required`),
  ADD KEY `idx_consultations_doctor_date` (`doctor_id`,`consultation_date`);

--
-- Indexes for table `consultations_audit`
--
ALTER TABLE `consultations_audit`
  ADD PRIMARY KEY (`audit_id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_consultation` (`consultation_id`),
  ADD KEY `idx_timestamp` (`action_timestamp`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`department_id`),
  ADD UNIQUE KEY `department_name` (`department_name`),
  ADD KEY `idx_department_name` (`department_name`),
  ADD KEY `head_doctor_id` (`head_doctor_id`);

--
-- Indexes for table `doctors`
--
ALTER TABLE `doctors`
  ADD PRIMARY KEY (`doctor_id`),
  ADD UNIQUE KEY `user_id` (`user_id`),
  ADD UNIQUE KEY `license_number` (`license_number`),
  ADD KEY `idx_license_number` (`license_number`),
  ADD KEY `idx_department_id` (`department_id`),
  ADD KEY `idx_availability` (`availability_status`);

--
-- Indexes for table `medical_history`
--
ALTER TABLE `medical_history`
  ADD PRIMARY KEY (`history_id`),
  ADD KEY `idx_condition_name` (`condition_name`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_diagnosis_date` (`diagnosis_date`),
  ADD KEY `idx_medical_history_patient_status` (`student_patient_id`,`status`);

--
-- Indexes for table `prescriptions`
--
ALTER TABLE `prescriptions`
  ADD PRIMARY KEY (`prescription_id`),
  ADD KEY `consultation_id` (`consultation_id`),
  ADD KEY `doctor_id` (`doctor_id`),
  ADD KEY `idx_prescription_date` (`prescription_date`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_validity_end_date` (`validity_end_date`),
  ADD KEY `idx_student_patient_id` (`student_patient_id`),
  ADD KEY `idx_prescriptions_patient_status` (`student_patient_id`,`status`,`prescription_date`);

--
-- Indexes for table `prescription_items`
--
ALTER TABLE `prescription_items`
  ADD PRIMARY KEY (`item_id`),
  ADD KEY `idx_prescription_id` (`prescription_id`),
  ADD KEY `idx_medication_name` (`medication_name`);

--
-- Indexes for table `reports`
--
ALTER TABLE `reports`
  ADD PRIMARY KEY (`report_id`),
  ADD KEY `generated_by` (`generated_by`),
  ADD KEY `idx_report_type` (`report_type`),
  ADD KEY `idx_generated_date` (`generated_date`),
  ADD KEY `idx_report_period_start` (`report_period_start`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`role_id`),
  ADD UNIQUE KEY `role_name` (`role_name`);

--
-- Indexes for table `sections`
--
ALTER TABLE `sections`
  ADD PRIMARY KEY (`section_id`),
  ADD UNIQUE KEY `section_code` (`section_code`),
  ADD KEY `adviser_id` (`adviser_id`),
  ADD KEY `idx_course_year` (`course`,`year_level`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_section_code` (`section_code`);

--
-- Indexes for table `staff`
--
ALTER TABLE `staff`
  ADD PRIMARY KEY (`staff_id`),
  ADD UNIQUE KEY `user_id` (`user_id`),
  ADD KEY `department_id` (`department_id`),
  ADD KEY `idx_job_title` (`job_title`),
  ADD KEY `idx_employment_status` (`employment_status`);

--
-- Indexes for table `students_patients`
--
ALTER TABLE `students_patients`
  ADD PRIMARY KEY (`student_patient_id`),
  ADD UNIQUE KEY `user_id` (`user_id`),
  ADD KEY `idx_date_of_birth` (`date_of_birth`),
  ADD KEY `idx_registration_date` (`registration_date`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_blood_group` (`blood_group`),
  ADD KEY `current_section_id` (`current_section_id`);

--
-- Indexes for table `student_sections`
--
ALTER TABLE `student_sections`
  ADD PRIMARY KEY (`student_section_id`),
  ADD UNIQUE KEY `unique_student_section_year` (`student_patient_id`,`section_id`,`academic_year`),
  ADD KEY `idx_student` (`student_patient_id`),
  ADD KEY `idx_section` (`section_id`),
  ADD KEY `idx_adviser` (`adviser_id`),
  ADD KEY `idx_academic_year` (`academic_year`),
  ADD KEY `idx_status` (`status`);

--
-- Indexes for table `system_logs`
--
ALTER TABLE `system_logs`
  ADD PRIMARY KEY (`log_id`),
  ADD KEY `idx_timestamp` (`timestamp`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_action_type` (`action_type`),
  ADD KEY `idx_entity_type` (`entity_type`),
  ADD KEY `idx_table_affected` (`table_affected`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_username` (`username`),
  ADD KEY `idx_email` (`email`),
  ADD KEY `idx_status` (`status`);

--
-- Indexes for table `user_roles`
--
ALTER TABLE `user_roles`
  ADD PRIMARY KEY (`user_role_id`),
  ADD UNIQUE KEY `unique_user_role` (`user_id`,`role_id`),
  ADD KEY `idx_role_id` (`role_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `addresses`
--
ALTER TABLE `addresses`
  MODIFY `address_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `advisers`
--
ALTER TABLE `advisers`
  MODIFY `adviser_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `announcements`
--
ALTER TABLE `announcements`
  MODIFY `announcement_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `appointments`
--
ALTER TABLE `appointments`
  MODIFY `appointment_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `appointment_notifications`
--
ALTER TABLE `appointment_notifications`
  MODIFY `notification_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `audit_log`
--
ALTER TABLE `audit_log`
  MODIFY `audit_id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `consultations`
--
ALTER TABLE `consultations`
  MODIFY `consultation_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `consultations_audit`
--
ALTER TABLE `consultations_audit`
  MODIFY `audit_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `department_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `doctors`
--
ALTER TABLE `doctors`
  MODIFY `doctor_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `medical_history`
--
ALTER TABLE `medical_history`
  MODIFY `history_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `prescriptions`
--
ALTER TABLE `prescriptions`
  MODIFY `prescription_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `prescription_items`
--
ALTER TABLE `prescription_items`
  MODIFY `item_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `reports`
--
ALTER TABLE `reports`
  MODIFY `report_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `role_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `sections`
--
ALTER TABLE `sections`
  MODIFY `section_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `staff`
--
ALTER TABLE `staff`
  MODIFY `staff_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `students_patients`
--
ALTER TABLE `students_patients`
  MODIFY `student_patient_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `student_sections`
--
ALTER TABLE `student_sections`
  MODIFY `student_section_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `system_logs`
--
ALTER TABLE `system_logs`
  MODIFY `log_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=77;

--
-- AUTO_INCREMENT for table `user_roles`
--
ALTER TABLE `user_roles`
  MODIFY `user_role_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=37;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `addresses`
--
ALTER TABLE `addresses`
  ADD CONSTRAINT `addresses_ibfk_1` FOREIGN KEY (`student_patient_id`) REFERENCES `students_patients` (`student_patient_id`) ON DELETE CASCADE;

--
-- Constraints for table `advisers`
--
ALTER TABLE `advisers`
  ADD CONSTRAINT `advisers_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `announcements`
--
ALTER TABLE `announcements`
  ADD CONSTRAINT `announcements_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `appointments`
--
ALTER TABLE `appointments`
  ADD CONSTRAINT `appointments_ibfk_1` FOREIGN KEY (`student_patient_id`) REFERENCES `students_patients` (`student_patient_id`),
  ADD CONSTRAINT `appointments_ibfk_2` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`doctor_id`),
  ADD CONSTRAINT `appointments_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `appointment_notifications`
--
ALTER TABLE `appointment_notifications`
  ADD CONSTRAINT `appointment_notifications_ibfk_1` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`appointment_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `appointment_notifications_ibfk_2` FOREIGN KEY (`student_patient_id`) REFERENCES `students_patients` (`student_patient_id`) ON DELETE CASCADE;

--
-- Constraints for table `audit_log`
--
ALTER TABLE `audit_log`
  ADD CONSTRAINT `audit_log_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`),
  ADD CONSTRAINT `audit_log_ibfk_2` FOREIGN KEY (`patient_id`) REFERENCES `students_patients` (`student_patient_id`);

--
-- Constraints for table `consultations`
--
ALTER TABLE `consultations`
  ADD CONSTRAINT `consultations_ibfk_1` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`appointment_id`),
  ADD CONSTRAINT `consultations_ibfk_2` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`doctor_id`),
  ADD CONSTRAINT `consultations_ibfk_3` FOREIGN KEY (`student_patient_id`) REFERENCES `students_patients` (`student_patient_id`);

--
-- Constraints for table `consultations_audit`
--
ALTER TABLE `consultations_audit`
  ADD CONSTRAINT `consultations_audit_ibfk_1` FOREIGN KEY (`consultation_id`) REFERENCES `consultations` (`consultation_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `consultations_audit_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `departments`
--
ALTER TABLE `departments`
  ADD CONSTRAINT `departments_ibfk_1` FOREIGN KEY (`head_doctor_id`) REFERENCES `doctors` (`doctor_id`);

--
-- Constraints for table `doctors`
--
ALTER TABLE `doctors`
  ADD CONSTRAINT `doctors_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `doctors_ibfk_2` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`);

--
-- Constraints for table `medical_history`
--
ALTER TABLE `medical_history`
  ADD CONSTRAINT `medical_history_ibfk_1` FOREIGN KEY (`student_patient_id`) REFERENCES `students_patients` (`student_patient_id`) ON DELETE CASCADE;

--
-- Constraints for table `prescriptions`
--
ALTER TABLE `prescriptions`
  ADD CONSTRAINT `prescriptions_ibfk_1` FOREIGN KEY (`consultation_id`) REFERENCES `consultations` (`consultation_id`),
  ADD CONSTRAINT `prescriptions_ibfk_2` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`doctor_id`),
  ADD CONSTRAINT `prescriptions_ibfk_3` FOREIGN KEY (`student_patient_id`) REFERENCES `students_patients` (`student_patient_id`);

--
-- Constraints for table `prescription_items`
--
ALTER TABLE `prescription_items`
  ADD CONSTRAINT `prescription_items_ibfk_1` FOREIGN KEY (`prescription_id`) REFERENCES `prescriptions` (`prescription_id`) ON DELETE CASCADE;

--
-- Constraints for table `reports`
--
ALTER TABLE `reports`
  ADD CONSTRAINT `reports_ibfk_1` FOREIGN KEY (`generated_by`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `sections`
--
ALTER TABLE `sections`
  ADD CONSTRAINT `sections_ibfk_1` FOREIGN KEY (`adviser_id`) REFERENCES `advisers` (`adviser_id`) ON DELETE SET NULL;

--
-- Constraints for table `staff`
--
ALTER TABLE `staff`
  ADD CONSTRAINT `staff_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `staff_ibfk_2` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`);

--
-- Constraints for table `students_patients`
--
ALTER TABLE `students_patients`
  ADD CONSTRAINT `students_patients_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `students_patients_ibfk_2` FOREIGN KEY (`current_section_id`) REFERENCES `sections` (`section_id`) ON DELETE SET NULL;

--
-- Constraints for table `student_sections`
--
ALTER TABLE `student_sections`
  ADD CONSTRAINT `student_sections_ibfk_1` FOREIGN KEY (`student_patient_id`) REFERENCES `students_patients` (`student_patient_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `student_sections_ibfk_2` FOREIGN KEY (`section_id`) REFERENCES `sections` (`section_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `student_sections_ibfk_3` FOREIGN KEY (`adviser_id`) REFERENCES `advisers` (`adviser_id`) ON DELETE SET NULL;

--
-- Constraints for table `system_logs`
--
ALTER TABLE `system_logs`
  ADD CONSTRAINT `system_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `user_roles`
--
ALTER TABLE `user_roles`
  ADD CONSTRAINT `user_roles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `user_roles_ibfk_2` FOREIGN KEY (`role_id`) REFERENCES `roles` (`role_id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
