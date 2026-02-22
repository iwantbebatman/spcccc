<?php
/**
 * Login Page
 */

// Load configuration
require_once(__DIR__ . '/../private/config/constants.php');
require_once(__DIR__ . '/../private/config/database.php');
require_once(__DIR__ . '/../private/includes/sanitize.php');

session_start();

$page_title = 'Login';

// If already logged in, redirect to role-specific dashboard
if (isset($_SESSION['user_id'])) {
    $role_redirects = [
        'Admin' => '/public/admin/dashboard.php',
        'Doctor' => '/public/doctor/dashboard.php',
        'Staff' => '/public/staff/dashboard.php',
        'Student' => '/public/student/dashboard.php',
    ];
    $role = $_SESSION['user_role'] ?? null;
    $redirect = ($role && isset($role_redirects[$role])) ? $role_redirects[$role] : '/index.php';
    header('Location: ' . WEB_ROOT . $redirect);
    exit;
}

// Generate CSRF token
$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> | Login</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Syncopate:wght@400;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #0066cc;
            --secondary-teal: #00a896;
            --accent-green: #2dd4bf;
            --light-bg: #f8fafb;
            --white: #ffffff;
            --text-dark: #1f2937;
            --text-gray: #6b7280;
            --border-gray: #e5e7eb;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', sans-serif;
        }

        body {
            background: linear-gradient(135deg, #f0f9ff 0%, #f0fdf4 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .login-container {
            width: 100%;
            max-width: 420px;
        }

        /* Header Section */
        .login-header {
            text-align: center;
            margin-bottom: 40px;
        }

        .brand {
            font-family: 'Syncopate', sans-serif;
            font-weight: 700;
            letter-spacing: 2px;
            font-size: 1.3rem;
            text-transform: uppercase;
            color: var(--text-dark);
            margin-bottom: 10px;
        }

        .brand span {
            color: var(--secondary-teal);
        }

        .login-header p {
            color: var(--text-gray);
            font-size: 0.9rem;
            margin-bottom: 0;
        }

        /* Login Card */
        .login-card {
            background: var(--white);
            border: 1px solid var(--border-gray);
            padding: 45px 40px;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
        }

        .login-card:hover {
            box-shadow: 0 12px 40px rgba(0, 102, 204, 0.08);
            border-color: var(--secondary-teal);
        }

        .form-title {
            font-size: 1.1rem;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 30px;
            text-align: center;
        }

        form {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .input-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .input-group label {
            display: block;
            color: var(--text-gray);
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 600;
        }

        .input-group input {
            width: 100%;
            background: var(--light-bg);
            border: 1px solid var(--border-gray);
            padding: 12px 16px;
            border-radius: 8px;
            color: var(--text-dark);
            font-size: 0.95rem;
            outline: none;
            transition: all 0.3s ease;
            -webkit-appearance: none;
        }

        .input-group input:focus {
            border-color: var(--secondary-teal);
            background: var(--white);
            box-shadow: 0 0 0 3px rgba(0, 168, 150, 0.1);
        }

        .input-group input::placeholder {
            color: var(--text-gray);
        }

        .form-utils {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.85rem;
            margin-top: 5px;
            margin-bottom: 10px;
            flex-wrap: wrap;
            gap: 10px;
        }

        .remember {
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            color: var(--text-gray);
            user-select: none;
        }

        .remember input {
            accent-color: var(--secondary-teal);
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        .forgot {
            color: var(--secondary-teal);
            text-decoration: none;
            font-weight: 600;
            transition: color 0.3s ease;
        }

        .forgot:hover {
            color: var(--primary-blue);
        }

        .btn-login {
            width: 100%;
            background: var(--secondary-teal);
            color: var(--white);
            border: none;
            padding: 13px 24px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            cursor: pointer;
            transition: all 0.3s ease;
            touch-action: manipulation;
            margin-top: 10px;
        }

        .btn-login:hover {
            background: #0d9488;
            transform: translateY(-2px);
            box-shadow: 0 8px 16px rgba(0, 168, 150, 0.2);
        }

        .btn-login:active {
            transform: translateY(0);
        }

        .footer-links {
            margin-top: 25px;
            text-align: center;
            font-size: 0.85rem;
            color: var(--text-gray);
        }

        .footer-links a {
            color: var(--secondary-teal);
            text-decoration: none;
            font-weight: 600;
            transition: color 0.3s ease;
        }

        .footer-links a:hover {
            color: var(--primary-blue);
        }

        .back-to-home {
            text-align: center;
            margin-top: 20px;
        }

        .back-to-home a {
            color: var(--text-gray);
            text-decoration: none;
            font-size: 0.85rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: color 0.3s ease;
        }

        .back-to-home a:hover {
            color: var(--secondary-teal);
        }

        /* Responsive Design */
        @media screen and (max-width: 768px) {
            .login-card {
                padding: 35px 30px;
            }

            .brand {
                font-size: 1.1rem;
                letter-spacing: 1.5px;
            }

            body {
                padding: 15px;
            }
        }

        @media screen and (max-width: 480px) {
            .login-card {
                padding: 30px 25px;
                border-radius: 10px;
            }

            .login-header {
                margin-bottom: 30px;
            }

            .brand {
                font-size: 1rem;
                margin-bottom: 8px;
            }

            .login-header p {
                font-size: 0.85rem;
            }

            .form-title {
                font-size: 1rem;
                margin-bottom: 25px;
            }

            .btn-login {
                padding: 12px 20px;
                font-size: 0.85rem;
            }
        }

        @media screen and (max-height: 600px) {
            body {
                align-items: flex-start;
                padding-top: 30px;
            }
        }
    </style>
</head>
<body>

    <div class="login-container">
        <div class="login-header">
            <div class="brand">SPCC <span>CLINIC</span></div>
            <p>Clinic Management System</p>
        </div>

        <main class="login-card">
            <div class="form-title">Welcome Back</div>

            <form action="<?php echo WEB_ROOT; ?>/private/modules/auth/login_process.php" method="POST">
                <div class="input-group">
                    <label for="user">Username or Email</label>
                    <input type="text" id="user" name="username" placeholder="Enter your username" required>
                </div>

                <div class="input-group">
                    <label for="pass">Password</label>
                    <input type="password" id="pass" name="password" placeholder="Enter your password" required>
                </div>

                <div class="form-utils">
                    <label class="remember">
                        <input type="checkbox" name="remember" id="remember"> Remember me
                    </label>
                    <a href="#" class="forgot">Forgot password?</a>
                </div>

                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <button type="submit" class="btn-login">Sign In</button>
            </form>

            <div class="footer-links">
                Need help? <a href="#">Contact Support</a>
            </div>
        </main>

        <div class="back-to-home">
            <a href="<?php echo WEB_ROOT; ?>/public/index.php">← Back to Home</a>
        </div>
    </div>

</body>
</html>