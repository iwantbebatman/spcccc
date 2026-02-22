<?php
/**
 * Application Constants
 * Centralized configuration for the entire application
 */

// Application Settings
define('APP_NAME', 'Clinic Management System');
define('APP_VERSION', '1.0.0');
define('APP_DEBUG', false); // Set to true only in development (set false in production)

// Paths
define('BASE_PATH', realpath(__DIR__ . '/../../'));
define('PUBLIC_PATH', BASE_PATH . '/public');
define('PRIVATE_PATH', BASE_PATH . '/private');
define('MODULES_PATH', PRIVATE_PATH . '/modules');
define('CLASSES_PATH', PRIVATE_PATH . '/classes');
define('INCLUDES_PATH', PRIVATE_PATH . '/includes');
define('LOGS_PATH', BASE_PATH . '/logs');
define('UPLOADS_PATH', PUBLIC_PATH . '/uploads');

// Web Paths
define('WEB_ROOT', '/spccc'); // Change based on your installation
define('ASSETS_URL', WEB_ROOT . '/assets');
define('UPLOADS_URL', WEB_ROOT . '/uploads');

// Security Settings
define('SESSION_TIMEOUT', 3600); // 1 hour in seconds
define('PASSWORD_MIN_LENGTH', 8);
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_TIME', 900); // 15 minutes

// User Roles
define('ROLE_ADMIN', 'Admin');
define('ROLE_DOCTOR', 'Doctor');
define('ROLE_STAFF', 'Staff');
define('ROLE_STUDENT', 'Student');

// File Upload Settings
define('MAX_FILE_SIZE', 5242880); // 5 MB in bytes
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/gif']);
define('ALLOWED_DOCUMENT_TYPES', ['application/pdf', 'application/msword']);

// Pagination
define('RECORDS_PER_PAGE', 10);

// Clinic appointment slots (for student request)
define('CLINIC_START_TIME', '08:00');
define('CLINIC_END_TIME', '17:00');
define('CLINIC_SLOT_MINUTES', 30);

// Email Settings (if needed)
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'your-email@example.com');
define('SMTP_PASS', 'your-password');
define('FROM_EMAIL', 'noreply@clinic-system.com');
define('FROM_NAME', APP_NAME);
