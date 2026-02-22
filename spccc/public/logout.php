<?php
/**
 * Logout Script
 */

// Load configuration
require_once(__DIR__ . '/../private/config/constants.php');
require_once(__DIR__ . '/../private/includes/auth_check.php');

// Destroy session
logout();
