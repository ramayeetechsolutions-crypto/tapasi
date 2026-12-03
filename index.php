<?php
ob_start();
session_start();

/* Redirect if already logged in */
/*if (isset($_SESSION['uid']) && isset($_SESSION['role_name'])) {
    $team_id = isset($_SESSION['employee_details']['team_id']) ? $_SESSION['employee_details']['team_id'] : null;

    switch ($_SESSION['role_name']) {
        case "Super Admin":
            $_SESSION['supername']="Super Admin";
            header("Location: Super_Admin/dashboard_md.php");
            break;
        case "HR":
            $_SESSION['hrname']="HR Admin";
            header("Location: Admin/dashboard_hr.php");
            break;
        case "TL":
            $_SESSION['teamname']="Team Lead";
            if ($team_id == 4) {
                header("Location: xml/dashboard_tl.php");
            } else {
                header("Location: Team_Lead/dashboard_tl.php");
            }
            break;
        case "TM":
            $_SESSION['membername']="Team Member";
            if ($team_id == 4) {
                header("Location: xml/dashboard_tl.php");
            } else {
                header("Location: Executive/dashboard_exec.php");
            }
            break;
        case "Admin":
            $_SESSION['adminname']="Sub Admin";
            header("Location: SubAdmin/dashboard.php");
            break;
        case "Sub TL":
            $_SESSION['subname']="Sub TL";
            header("Location: SubTL/dashboard.php");
            break;
        case "SM":
            $_SESSION['salesname']="Sales Market";
            header("Location: Sales/dashboard.php");
            break;
        case "IT":
            $_SESSION['infoname']="Info Tech";
            header("Location: system/dashboard.php");
            break;
    }
    exit;
}
*/
require 'db.php';

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $u = trim($_POST["username"]);
    $p = $_POST["password"];

    if ($u && $p) {
        $hash = md5($p);
        
        // 1. Check in users table
        $stmt1 = $mysqli->prepare("SELECT id, username, password_hash, role_id FROM users WHERE username = ? LIMIT 1");
        $stmt1->bind_param("s", $u);
        $stmt1->execute();
        $res1 = $stmt1->get_result();
        $userRow = $res1->fetch_assoc();
        $stmt1->close();

        if ($userRow && password_verify($p, $userRow['password_hash'])) {
            // Fetch role_name from user_role_master
            $stmt2 = $mysqli->prepare("SELECT role_name FROM user_role_master WHERE role_id = ? LIMIT 1");
            $stmt2->bind_param("i", $userRow['role_id']);
            $stmt2->execute();
            $res2 = $stmt2->get_result();
            $roleRow = $res2->fetch_assoc();
            $stmt2->close();

            $roleName = $roleRow['role_name'] ?? 'User';

            session_regenerate_id(true);
            $_SESSION["uid"] = $userRow['id'];
            $_SESSION["username"] = $userRow['username'];
            $_SESSION["role_name"] = $roleName;
            
            if (($roleName!='Super Admin') and ($roleName!='Admin') or ($roleName!='IT') and ($roleName!='SM')){
                // Record login activity
                recordLoginActivity($mysqli, $userRow['id'], 'user', session_id());
            }
            
            // Redirect based on role
            switch ($roleName) {
                case "Super Admin":
                    $_SESSION['supername']="Super Admin";
                    header("Location: Super_Admin/dashboard_md.php");
                    break;
                case "HR":
                    $_SESSION['hrname']="HR Admin";
                    header("Location: Admin/dashboard_hr.php");
                    break;
                case "TL":
                    $_SESSION['teamname']="Team Lead";
                    header("Location: Team_Lead/dashboard_tl.php");
                    break;
                case "TM":
                    $_SESSION['membername']="Team Member";
                    header("Location: Executive/dashboard_exec.php");
                    break;
                case "Admin":
                    $_SESSION['adminname']="Sub Admin";
                    header("Location: SubAdmin/dashboard.php");
                    break;
                case "Sub TL":
                    $_SESSION['membername']="Sub TL";
                    header("Location: SubTL/dashboard_exec.php");
                    break;
                case "SM":
                    $_SESSION['salesname']="Sales Market";
                    header("Location: Sales/dashboard.php");
                    break;
                case "sales":
                case "Sales":
                case "Sales Executive":
                case "sales executive":
                case "SALES -EXE":
                case "Sales - Exe":
                    $_SESSION['sales_exec']="Sales Executive";
                    $_SESSION['salesname']="Sales Executive";
                    header("Location: Sales_Executive/dashboard.php");
                    break;
                case "IT":
                    if ($u === 'system') {
                        $_SESSION['infoname']="Info Tech";
                        header("Location: system/dashboard.php");
                    } else {
                        $_SESSION['itname']="IT";
                        $_SESSION['infoname']="Info Tech";
                        header("Location: IT/dashboard.php");
                    }
                    break;
                default:
                    header("Location: index.php?error=invalid_role");
            }
            exit;
        }

        // 2. Check in employee_master table
        $stmt3 = $mysqli->prepare("
            SELECT e.employee_id AS id, e.employee_name AS employee_name, e.employee_username AS username, 
                   r.role_name, e.email, e.phone, e.joining_date, e.process, e.reporting_manager,
                   e.designation_id, e.team_id, e.status, e.user_role_id
            FROM employee_master e
            LEFT JOIN user_role_master r ON e.user_role_id = r.role_id
            WHERE e.employee_username = ? AND e.status = 'Active' AND e.password_hash = ?
            LIMIT 1
        ");
        $stmt3->bind_param("ss", $u, $hash);
        $stmt3->execute();
        $res3 = $stmt3->get_result();
        $empRow = $res3->fetch_assoc();
        $stmt3->close();

        if ($empRow) {
            $roleName = $empRow["role_name"] ?? '';
            if (empty($roleName)) {
                if ($empRow['team_id'] == 9 || $empRow['user_role_id'] == 18) {
                    $roleName = 'sales';
                } else if ($empRow['team_id'] == 8) {
                    $roleName = 'IT';
                } else if ($empRow['team_id'] == 3) {
                    $roleName = 'TM';
                } else {
                    $roleName = 'TM';
                }
                $empRow["role_name"] = $roleName;
            }

            session_regenerate_id(true);
            $_SESSION["uid"] = $empRow["id"];
            $_SESSION["username"] = $empRow["username"];
            $_SESSION["role_name"] = $empRow["role_name"];
            $_SESSION["ename"] = $empRow['employee_name'];
            
            // Store additional employee details in session
            $_SESSION["employee_details"] = [
                'email' => $empRow['email'],
                'phone' => $empRow['phone'],
                'joining_date' => $empRow['joining_date'],
                'process' => $empRow['process'],
                'reporting_manager' => $empRow['reporting_manager'],
                'designation_id' => $empRow['designation_id'],
                'team_id' => $empRow['team_id'],
                'status' => $empRow['status']
            ];

            // Record login activity
            recordLoginActivity($mysqli, $empRow["id"], 'employee', session_id());
            // Redirect based on role
            
            switch ($empRow["role_name"]) {
                case "Super Admin":
                    $_SESSION['supername']="Super Admin";
                    header("Location: Super_Admin/dashboard_md.php");
                    break;
                case "HR":
                    $_SESSION['hrname']="HR Admin";
                    header("Location: Admin/dashboard_hr.php");
                    break;
                case "TL":
                    $_SESSION['teamname']="Team Lead";
                    if ($empRow['team_id'] == 3) {
                        header("Location: xml/dashboard_tl.php");
                    } else {
                        header("Location: Team_Lead/dashboard_tl.php");
                    }
                    break;
                case "TM":
                    $_SESSION['teamname']="Team Member";
                    if ($empRow['team_id'] == 3) {
                        header("Location: xml/dashboard_tl.php");
                    } else if ($empRow['team_id'] == 9) {
                        $_SESSION['sales_exec']="Sales Executive";
                        $_SESSION['salesname']="Sales Executive";
                        header("Location: Sales_Executive/dashboard.php");
                    } else if ($empRow['team_id'] == 8) {
                        $_SESSION['itname']="IT";
                        header("Location: IT/dashboard.php");
                    } else{
                        header("Location: Executive/dashboard_exec.php");
                    }
                    break;
                case "sales":
                case "Sales":
                case "Sales Executive":
                case "sales executive":
                case "SALES -EXE":
                case "Sales - Exe":
                    $_SESSION['sales_exec']="Sales Executive";
                    $_SESSION['salesname']="Sales Executive";
                    header("Location: Sales_Executive/dashboard.php");
                    break;
                case "Admin":
                    $_SESSION['adminname']="Sub Admin";
                    header("Location: SubAdmin/dashboard.php");
                    break;
                case "Sub TL":
                    $_SESSION['membername']="Sub TL";
                    header("Location: SubTL/dashboard_exec.php");
                    break;
                case "SM":
                    $_SESSION['salesname']="Sales Market";
                    header("Location: Sales/dashboard.php");
                    break;
                case "IT":
                    if ($u === 'system') {
                        $_SESSION['infoname']="Info Tech";
                        header("Location: system/dashboard.php");
                    } else {
                        $_SESSION['itname']="IT";
                        $_SESSION['infoname']="Info Tech";
                        header("Location: IT/dashboard.php");
                    }
                    break;
                default:
                    header("Location: index.php?error=invalid_role");
                    break;
            }
            exit;
        }
        $error = "Invalid username or password!";
    } else {
        $error = "Please enter username & password.";
    }
}

/**
 * Function to record login activity
 */
function recordLoginActivity($mysqli, $employeeId, $userType, $sessionId) {
    $ipAddress = $_SERVER['REMOTE_ADDR'];
    $userAgent = $_SERVER['HTTP_USER_AGENT'];
    
    $stmt = $mysqli->prepare("
        INSERT INTO employee_login_logs 
        (employee_id, login_time, ip_address, user_agent, session_id, user_type) 
        VALUES (?, NOW(), ?, ?, ?, ?)
    ");
    $stmt->bind_param("issss", $employeeId, $ipAddress, $userAgent, $sessionId, $userType);
    $stmt->execute();
    $stmt->close();
    
    // Store the login log ID in session for logout tracking
    $_SESSION['login_log_id'] = $mysqli->insert_id;
}

/**
 * Function to get basic employee details from employee_master
 */
function getEmployeeBasicDetails($mysqli, $employeeId) {
    $stmt = $mysqli->prepare("
        SELECT 
            employee_id, employee_name, employee_username, email, phone, 
            date_of_birth, joining_date, process, process1, reporting_manager, 
            user_role_id, status, pan_no, employee_name_pan, aadhar_no, 
            esi_name, esi_no, epd_name, uan_no, member_id, address, 
            referred_by, team_id, designation_id, shift, salary, tds_per,
            account_no, ifsc_code
        FROM employee_master 
        WHERE employee_id = ?
    ");
    $stmt->bind_param("i", $employeeId);
    $stmt->execute();
    $result = $stmt->get_result();
    $employeeDetails = $result->fetch_assoc();
    $stmt->close();
    
    return $employeeDetails;
}

/**
 * Function to check session timeout
 */
function checkSessionTimeout($mysqli) {
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > 1800)) {
        // 30 minutes timeout
        if (isset($_SESSION['login_log_id']) && isset($_SESSION['uid'])) {
            $stmt = $mysqli->prepare("
                UPDATE employee_login_logs 
                SET logout_time = NOW(), status = 'timeout' 
                WHERE id = ? AND employee_id = ?
            ");
            $stmt->bind_param("ii", $_SESSION['login_log_id'], $_SESSION['uid']);
            $stmt->execute();
            $stmt->close();
        }
        
        session_unset();
        session_destroy();
        header("Location: index.php?error=session_timeout");
        exit;
    }
    $_SESSION['last_activity'] = time();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tapasi Solutions LLP - Login</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" type="image/png" href="slogo.png">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        :root {
            --primary: #3498db;
            --primary-dark: #2980b9;
            --secondary: #2c3e50;
            --light: #f5f7fa;
            --dark: #34495e;
            --gray: #6c757d;
            --gray-light: #8c959d;
            --gray-dark: #5a6268;
            --white: #ffffff;
            --error: #e74c3c;
        }

        body {
            background: radial-gradient(circle at 12% 18%, rgba(52, 152, 219, 0.12) 0%, transparent 42%),
                        radial-gradient(circle at 88% 82%, rgba(44, 62, 80, 0.10) 0%, transparent 45%),
                        linear-gradient(135deg, #e9ecef 0%, #f5f7fa 100%);
            color: var(--secondary);
            line-height: 1.6;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 24px;
        }

        @keyframes cardReveal {
            from {
                opacity: 0;
                transform: translateY(14px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .login-container {
            display: flex;
            width: 100%;
            max-width: 980px;
            min-height: 590px;
            border-radius: 18px;
            overflow: hidden;
            background: var(--white);
            border: 1px solid rgba(44, 62, 80, 0.08);
            box-shadow: 0 22px 55px rgba(44, 62, 80, 0.14), 0 6px 16px rgba(44, 62, 80, 0.06);
            animation: cardReveal 0.45s ease-out;
        }

        /* Left Panel - Branding */
        .brand-panel {
            flex: 1.05;
            background: linear-gradient(145deg, var(--secondary) 0%, var(--dark) 100%);
            color: var(--white);
            padding: 52px 44px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: flex-start;
            position: relative;
            overflow: hidden;
        }

        .brand-panel::before {
            content: '';
            position: absolute;
            top: -70px;
            right: -70px;
            width: 240px;
            height: 240px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(52, 152, 219, 0.18) 0%, rgba(255, 255, 255, 0.03) 70%);
            pointer-events: none;
        }

        .brand-panel::after {
            content: '';
            position: absolute;
            bottom: -95px;
            left: -85px;
            width: 280px;
            height: 280px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.05);
            pointer-events: none;
        }

        .brand-ring {
            position: absolute;
            right: -110px;
            bottom: -110px;
            width: 300px;
            height: 300px;
            border-radius: 50%;
            border: 1px solid rgba(255, 255, 255, 0.08);
            pointer-events: none;
        }

        .logo {
            margin-bottom: 34px;
            position: relative;
            z-index: 1;
            width: 100%;
            display: flex;
            justify-content: center;
        }

        .logo-frame {
            background: var(--white);
            padding: 14px 24px;
            border-radius: 14px;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.20);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: transform 0.25s ease, box-shadow 0.25s ease;
        }

        .logo-frame:hover {
            transform: translateY(-2px);
            box-shadow: 0 16px 32px rgba(0, 0, 0, 0.24);
        }

        .logo img {
            max-width: 190px;
            height: auto;
            display: block;
        }

        .brand-divider {
            width: 48px;
            height: 3px;
            border-radius: 3px;
            background: var(--primary);
            margin-bottom: 20px;
            position: relative;
            z-index: 1;
        }

        .welcome-text {
            margin-top: 4px;
            position: relative;
            z-index: 1;
        }

        .welcome-text h3 {
            font-size: 30px;
            font-weight: 600;
            letter-spacing: -0.3px;
            margin-bottom: 14px;
            color: var(--white);
        }

        .welcome-text p {
            font-size: 15.5px;
            opacity: 0.86;
            line-height: 1.75;
            color: rgba(255, 255, 255, 0.9);
        }

        /* Right Panel - Login Form */
        .login-panel {
            flex: 1;
            background-color: var(--white);
            padding: 54px 48px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .login-header {
            margin-bottom: 32px;
            text-align: center;
        }

        .login-icon-badge {
            width: 52px;
            height: 52px;
            border-radius: 14px;
            background: rgba(52, 152, 219, 0.12);
            color: var(--primary);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 21px;
            margin-bottom: 16px;
        }

        .login-header h2 {
            font-size: 27px;
            font-weight: 700;
            color: var(--secondary);
            margin-bottom: 6px;
            letter-spacing: -0.3px;
        }

        .login-header p {
            color: var(--gray);
            font-size: 15px;
        }

        .error-message {
            background-color: rgba(231, 76, 60, 0.08);
            border: 1px solid rgba(231, 76, 60, 0.25);
            border-left: 4px solid var(--error);
            color: var(--error);
            padding: 12px 14px;
            border-radius: 8px;
            margin-bottom: 22px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            font-weight: 500;
        }

        .login-form {
            width: 100%;
        }

        .form-group {
            margin-bottom: 22px;
            position: relative;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-size: 14px;
            font-weight: 600;
            color: var(--dark);
        }

        .input-with-icon {
            position: relative;
        }

        .input-with-icon > i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray-light);
            pointer-events: none;
            font-size: 15px;
            transition: color 0.25s ease;
        }

        .input-with-icon:focus-within > i {
            color: var(--primary);
        }

        .form-control {
            width: 100%;
            padding: 13px 44px 13px 44px;
            border: 1.5px solid #dee2e6;
            border-radius: 10px;
            font-size: 15px;
            color: var(--secondary);
            transition: border-color 0.25s ease, box-shadow 0.25s ease, background-color 0.25s ease;
            background-color: #f8f9fa;
        }

        .form-control::placeholder {
            color: var(--gray-light);
        }

        .form-control:hover {
            border-color: #cbd5e1;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(52, 152, 219, 0.15);
            background-color: var(--white);
        }

        .password-toggle {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            width: 34px;
            height: 34px;
            border: none;
            background: transparent;
            border-radius: 8px;
            color: var(--gray);
            cursor: pointer;
            z-index: 2;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background-color 0.2s ease, color 0.2s ease;
        }

        .password-toggle:hover {
            background-color: rgba(52, 152, 219, 0.1);
            color: var(--primary);
        }

        .password-toggle i {
            position: static;
            left: auto;
            top: auto;
            transform: none;
            color: inherit;
        }

        .form-options {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }

        .remember-me {
            display: flex;
            align-items: center;
        }

        .remember-me input {
            margin-right: 8px;
        }

        .forgot-password {
            color: var(--primary);
            text-decoration: none;
            font-size: 14px;
            transition: color 0.3s ease;
        }

        .forgot-password:hover {
            color: var(--primary-dark);
            text-decoration: underline;
        }

        .btn-login {
            width: 100%;
            margin-top: 4px;
            padding: 14px 18px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: var(--white);
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            letter-spacing: 0.3px;
            cursor: pointer;
            box-shadow: 0 8px 20px rgba(52, 152, 219, 0.28);
            transition: transform 0.2s ease, box-shadow 0.2s ease, filter 0.2s ease;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .btn-login:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 24px rgba(41, 128, 185, 0.34);
            filter: brightness(1.03);
        }

        .btn-login:active {
            transform: translateY(0);
            box-shadow: 0 4px 12px rgba(41, 128, 185, 0.26);
        }

        .btn-login i {
            margin-left: 8px;
            transition: transform 0.2s ease;
        }

        .btn-login:hover i {
            transform: translateX(4px);
        }

        .login-footer {
            margin-top: 28px;
            padding-top: 18px;
            border-top: 1px solid #eef2f6;
            text-align: center;
            color: var(--gray);
            font-size: 13.5px;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .login-container {
                flex-direction: column;
                max-width: 450px;
                min-height: auto;
            }
            
            .brand-panel {
                padding: 36px 28px;
                align-items: center;
                text-align: center;
            }

            .brand-divider {
                margin-left: auto;
                margin-right: auto;
            }
            
            .login-panel {
                padding: 38px 28px;
            }
        }

        @media (max-width: 480px) {
            body {
                padding: 12px;
            }
            
            .brand-panel {
                padding: 28px 20px;
            }
            
            .login-panel {
                padding: 30px 20px;
            }

            .welcome-text h3 {
                font-size: 24px;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <!-- Left Panel - Branding -->
        <div class="brand-panel">
            <div class="brand-ring"></div>
            <div class="logo">
                <div class="logo-frame">
                    <img src="tlogo.jpg" alt="Company Logo" />
                </div>
            </div>
            <div class="brand-divider"></div>
            <div class="welcome-text">
                <h3>Welcome Back</h3>
                <p>Access your account to manage your business operations and track performance metrics.</p>
            </div>
        </div>
        
        <!-- Right Panel - Login Form -->
        <div class="login-panel">
            <div class="login-header">
                <div class="login-icon-badge">
                    <i class="fas fa-user-shield"></i>
                </div>
                <h2>Account Login</h2>
                <p>Enter your credentials to continue</p>
            </div>
            
            <?php if (!empty($error)): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?php echo htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>
            
            <form class="login-form" id="loginForm" method="POST" action="">
                <div class="form-group">
                    <label for="username">Username</label>
                    <div class="input-with-icon">
                        <i class="fas fa-user"></i>
                        <input type="text" id="username" name="username" class="form-control" placeholder="Enter your username" autocomplete="username" required value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-with-icon">
                        <i class="fas fa-lock"></i>
                        <input type="password" id="password" name="password" class="form-control" placeholder="Enter your password" autocomplete="current-password" required>
                        <button type="button" class="password-toggle" id="passwordToggle" aria-label="Toggle password visibility">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                </div>
                
                <!--div class="form-options">
                    <div class="remember-me">
                        <input type="checkbox" id="remember" name="remember">
                        <label for="remember">Remember me</label>
                    </div>
                    <a href="#" class="forgot-password">Forgot Password?</a>
                </div-->
                
                <button type="submit" class="btn-login">
                    Login <i class="fas fa-arrow-right"></i>
                </button>
                
                <div class="login-footer">
                  <p>&copy; <?php echo date("Y"); ?> Tapasi Solutions LLP. All rights reserved.</p>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Password visibility toggle
        const passwordToggle = document.getElementById('passwordToggle');
        const passwordInput = document.getElementById('password');
        
        if (passwordToggle && passwordInput) {
            passwordToggle.addEventListener('click', function() {
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                
                // Toggle eye icon
                const eyeIcon = this.querySelector('i');
                if (type === 'text') {
                    eyeIcon.classList.remove('fa-eye');
                    eyeIcon.classList.add('fa-eye-slash');
                } else {
                    eyeIcon.classList.remove('fa-eye-slash');
                    eyeIcon.classList.add('fa-eye');
                }
            });
        }
    </script>
</body>
</html>
