<?php
/**
 * Database Configuration
 * 
 * SECURITY NOTES:
 * - This file is in /private - NOT directly accessible via web
 * - Sensitive data should be in .env file (not in version control)
 * - Use environment variables instead of hardcoding credentials
 */

// Load environment variables (use .env file in production)
$env_file = __DIR__ . '/../../.env';
if (file_exists($env_file)) {
    $env = parse_ini_file($env_file);
} else {
    // Fallback to defaults (development only)
    // Use 127.0.0.1 on Windows/XAMPP to avoid socket connection issues
    $env = [
        'DB_HOST' => '127.0.0.1',
        'DB_USER' => 'root',
        'DB_PASS' => '',
        'DB_NAME' => 'clinic_management',
        'DB_PORT' => 3307
    ];
}

// Database credentials
define('DB_HOST', $env['DB_HOST']);
define('DB_USER', $env['DB_USER']);
define('DB_PASS', $env['DB_PASS']);
define('DB_NAME', $env['DB_NAME']);
define('DB_PORT', $env['DB_PORT']);

// Connection string (PDO)
define('DB_DSN', 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4');

/**
 * Create PDO Connection
 * Uses prepared statements to prevent SQL injection.
 * Tries DB_HOST first, then localhost (socket) if connection refused on Windows/XAMPP.
 */
function getDBConnection() {
    $hosts_to_try = [DB_HOST];
    if (DB_HOST === '127.0.0.1') {
        $hosts_to_try[] = 'localhost';
    }
    $last_error = null;
    foreach ($hosts_to_try as $host) {
        $dsn = 'mysql:host=' . $host . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $conn = new PDO($dsn, DB_USER, DB_PASS);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            return $conn;
        } catch (PDOException $e) {
            $last_error = $e;
            error_log('Database Connection Error (' . $host . '): ' . $e->getMessage());
        }
    }
    if (defined('APP_DEBUG') && APP_DEBUG && $last_error) {
        die('Database connection failed: ' . htmlspecialchars($last_error->getMessage()) . '. Ensure MySQL is running in XAMPP (green "Running") and port 3306 is not blocked.');
    }
    die('Database connection failed. Please contact administrator.');
}

// Global database connection
$conn = getDBConnection();
