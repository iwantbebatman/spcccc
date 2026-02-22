<?php
/**
 * Request Appointment - Redirect to Appointments page.
 * The request appointment form is now a modal on the Appointments page (Add New Appointment button).
 */
require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_STUDENT);

header('Location: ' . WEB_ROOT . '/public/student/appointments.php');
exit;
