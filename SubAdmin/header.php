<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Prevent caching issues
if (!headers_sent()) {
    header("Cache-Control: no-cache, no-store, must-revalidate");
    header("Pragma: no-cache");
    header("Expires: 0");
}

// Redirect to login if not logged in
if (!isset($_SESSION['adminname'])) {
    header("Location: ../index.php");
    exit;
}

// Detect current page for menu highlighting
$currentPage = basename($_SERVER['PHP_SELF']);
$username    = htmlspecialchars($_SESSION['username'] ?? 'User');

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tapasi Solutions LLP</title>
   <link rel="icon" type="image/png" href="slogo.png">
<link rel="shortcut icon" type="image/png" href="slogo.png">
<link rel="apple-touch-icon" href="slogo.png">
<meta name="theme-color" content="#ffffff">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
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
            --success: #2ecc71;
            --warning: #f39c12;
            --danger: #e74c3c;
            --gray: #95a5a6;
            --white: #ffffff;
            --ash: #6c757d;
            --ash-light: #8c959d;
            --ash-dark: #5a6268;
        }

        body {
            background-color: var(--light);
            color: var(--secondary);
            line-height: 1.6;
        }

        /* Header Styles */
        header {
            background-color: var(--ash);
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            position: fixed;
            width: 100%;
            top: 0;
            z-index: 1000;
        }

        .header-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 5%;
            height: 70px;
        }

        /* Mobile Menu Toggle */
        .menu-toggle {
            display: none;
            flex-direction: column;
            cursor: pointer;
            width: 30px;
            height: 25px;
            justify-content: space-between;
            margin-right: 20px;
        }

        .menu-toggle span {
            height: 3px;
            width: 100%;
            background-color: var(--white);
            border-radius: 2px;
            transition: all 0.3s ease;
        }

        /* Navigation Menu - Left Side */
        .main-nav {
            display: flex;
            align-items: center;
        }

        .nav-menu {
            display: flex;
            list-style: none;
            transition: all 0.3s ease;
        }

        .nav-menu li {
            position: relative;
        }

        .nav-menu a {
            text-decoration: none;
            color: var(--white);
            font-weight: 500;
            font-size: 14px;
            transition: all 0.3s ease;
            position: relative;
            padding: 23px 15px;
            display: flex;
            align-items: center;
            border-bottom: 3px solid transparent;
            white-space: nowrap;
        }

        .nav-menu a i {
            margin-right: 8px;
            font-size: 14px;
        }

        .nav-menu a:hover {
            background-color: var(--ash-dark);
            border-bottom-color: var(--white);
        }

        .nav-menu a.active {
            background-color: var(--ash-dark);
            border-bottom-color: var(--primary);
        }

        /* Dropdown Menus */
        .nav-dropdown {
            position: absolute;
            top: 100%;
            left: 0;
            background-color: var(--white);
            min-width: 200px;
            border-radius: 8px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: all 0.3s ease;
            z-index: 1001;
            list-style: none;
            padding: 0;
        }

        .nav-menu li:hover .nav-dropdown {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .nav-dropdown li {
            margin: 0;
        }

        .nav-dropdown a {
            color: var(--dark);
            padding: 12px 20px;
            border-bottom: 1px solid #f0f0f0;
            font-size: 13px;
            display: flex;
            align-items: center;
        }

        .nav-dropdown a:last-child {
            border-bottom: none;
        }

        .nav-dropdown a:hover {
            background-color: #f8f9fa;
            color: var(--primary);
            border-bottom-color: #f0f0f0;
        }

        /* Header Right */
        .header-right {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .logo-img {
            height: 40px;
            width: auto;
        }

        /* User Menu Dropdown */
        .user-menu {
            position: relative;
        }

        .user-profile {
            display: flex;
            align-items: center;
            cursor: pointer;
            padding: 10px 15px;
            border-radius: 4px;
            transition: background-color 0.3s ease;
        }

        .user-profile:hover {
            background-color: var(--ash-dark);
        }

        .user-name {
            font-weight: 500;
            color: var(--white);
            margin-right: 8px;
            font-size: 14px;
        }

        .user-profile i {
            color: var(--white);
            font-size: 12px;
            transition: transform 0.3s ease;
        }

        .user-profile.active i {
            transform: rotate(180deg);
        }

        .dropdown-menu {
            position: absolute;
            top: 100%;
            right: 0;
            background-color: var(--white);
            min-width: 180px;
            border-radius: 8px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: all 0.3s ease;
            z-index: 1001;
            list-style: none;
            padding: 0;
        }

        .dropdown-menu.active {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .dropdown-menu li {
            margin: 0;
        }

        .dropdown-menu a {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            color: var(--dark);
            text-decoration: none;
            transition: all 0.3s ease;
            border-bottom: 1px solid #f0f0f0;
            font-size: 13px;
        }

        .dropdown-menu a:last-child {
            border-bottom: none;
        }

        .dropdown-menu a:hover {
            background-color: #f8f9fa;
            color: var(--primary);
        }

        .dropdown-menu a i {
            margin-right: 10px;
            width: 16px;
            text-align: center;
            font-size: 12px;
        }

        /* Main Content */
        .main-content {
            margin-top: 0;
            padding: 15px 5%;
            transition: all 0.3s ease;
        }

        .page-title {
            font-size: 28px;
            margin-bottom: 10px;
            color: var(--secondary);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .page-title .logo-img {
            height: 35px;
        }

        .page-title i {
            margin-right: 10px;
            color: var(--primary);
        }

        .page-description {
            color: var(--gray);
            margin-bottom: 30px;
        }

        /* Cards */
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background-color: var(--white);
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center;
            transition: transform 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 24px;
        }

        .stat-icon.leads {
            background-color: rgba(52, 152, 219, 0.1);
            color: var(--primary);
        }

        .stat-icon.customers {
            background-color: rgba(46, 204, 113, 0.1);
            color: var(--success);
        }

        .stat-icon.deals {
            background-color: rgba(155, 89, 182, 0.1);
            color: #9b59b6;
        }

        .stat-icon.revenue {
            background-color: rgba(243, 156, 18, 0.1);
            color: var(--warning);
        }

        .stat-info h3 {
            font-size: 24px;
            margin-bottom: 5px;
        }

        .stat-info p {
            color: var(--gray);
            font-size: 14px;
        }

        /* Content Sections */
        .content-section {
            background-color: var(--white);
            border-radius: 8px;
            padding: 25px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            margin-bottom: 30px;
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .section-title {
            font-size: 20px;
            color: var(--secondary);
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
        }

        .btn i {
            margin-right: 8px;
        }

        .btn-primary {
            background-color: var(--primary);
            color: var(--white);
        }

        .btn-primary:hover {
            background-color: var(--primary-dark);
        }

        /* Table Styles */
        .table-responsive {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background-color: #f8f9fa;
        }

        th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: var(--dark);
            border-bottom: 1px solid #e0e0e0;
        }

        td {
            padding: 15px;
            border-bottom: 1px solid #e0e0e0;
        }

        tbody tr {
            transition: background-color 0.2s ease;
        }

        tbody tr:hover {
            background-color: #f8f9fa;
        }

        .status {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 500;
        }

        .status-active {
            background-color: rgba(46, 204, 113, 0.1);
            color: var(--success);
        }

        .status-pending {
            background-color: rgba(243, 156, 18, 0.1);
            color: var(--warning);
        }

        .status-closed {
            background-color: rgba(149, 165, 166, 0.1);
            color: var(--gray);
        }

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        .action-btn {
            width: 32px;
            height: 32px;
            border-radius: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .action-edit {
            background-color: rgba(52, 152, 219, 0.1);
            color: var(--primary);
        }

        .action-edit:hover {
            background-color: var(--primary);
            color: var(--white);
        }

        .action-delete {
            background-color: rgba(231, 76, 60, 0.1);
            color: var(--danger);
        }

        .action-delete:hover {
            background-color: var(--danger);
            color: var(--white);
        }

        /* Job Master Specific Styles */
        .job-master-container {
            max-width: 100%;
            margin: 0 auto;
        }

        .job-form-container {
            max-width: 500px;
            margin: 0 auto;
        }

        .btn-brown {
            background-color: brown;
            color: white;
            border: none;
        }

        .btn-brown:hover {
            background-color: #8B4513;
            color: white;
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .nav-menu a {
                padding: 23px 12px;
                font-size: 13px;
            }
            
            .nav-menu a i {
                margin-right: 6px;
                font-size: 13px;
            }
        }

        @media (max-width: 992px) {
            .menu-toggle {
                display: flex;
            }
            
            .main-nav {
                position: fixed;
                top: 70px;
                left: 0;
                width: 100%;
                background-color: var(--ash-dark);
                transform: translateY(-100%);
                opacity: 0;
                visibility: hidden;
                transition: all 0.3s ease;
                z-index: 999;
                flex-direction: column;
                align-items: flex-start;
                padding: 0;
            }
            
            .main-nav.active {
                transform: translateY(0);
                opacity: 1;
                visibility: visible;
            }
            
            .nav-menu {
                flex-direction: column;
                width: 100%;
                padding: 0;
            }
            
            .nav-menu li {
                width: 100%;
            }
            
            .nav-menu a {
                padding: 15px 20px;
                border-bottom: none;
                border-left: 3px solid transparent;
                width: 100%;
                font-size: 14px;
            }
            
            .nav-menu a.active {
                border-left-color: var(--primary);
                border-bottom: none;
            }

            .nav-dropdown {
                position: static;
                box-shadow: none;
                background-color: var(--ash);
                border-radius: 0;
                opacity: 1;
                visibility: visible;
                transform: none;
                max-height: 0;
                overflow: hidden;
                transition: max-height 0.3s ease;
            }

            .nav-menu li:hover .nav-dropdown,
            .nav-menu li.active .nav-dropdown {
                max-height: 500px;
            }

            .nav-dropdown a {
                padding-left: 40px;
                color: var(--white);
                border-bottom-color: var(--ash-light);
            }

            .menu-toggle.active span:nth-child(1) {
                transform: rotate(45deg) translate(6px, 6px);
            }
            
            .menu-toggle.active span:nth-child(2) {
                opacity: 0;
            }
            
            .menu-toggle.active span:nth-child(3) {
                transform: rotate(-45deg) translate(6px, -6px);
            }
        }

        @media (max-width: 768px) {
            .header-container {
                padding: 0 4%;
            }
            
            .header-right {
                gap: 15px;
            }
            
            .logo-img {
                height: 35px;
            }
            
            .user-name {
                display: none;
            }
            
            .user-profile {
                padding: 8px 12px;
            }
            
            .main-content {
                padding: 20px 4%;
            }
            
            .stats-cards {
                grid-template-columns: 1fr;
            }
            
            .section-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
        }

        @media (max-width: 576px) {
            .header-container {
                padding: 0 3%;
            }
            
            .logo-img {
                height: 30px;
            }
            
            .user-profile i {
                display: none;
            }
            
            .main-content {
                padding: 15px 3%;
            }
            
            .content-section {
                padding: 15px;
            }
            
            th, td {
                padding: 10px;
            }
        }

        @media (max-width: 400px) {
            .header-container {
                padding: 0 2%;
            }
            
            .logo-img {
                height: 25px;
            }
            
            .main-content {
                padding: 10px 2%;
            }
        }
    </style>
    <!-- Tapasi Global Typography & Font Stylesheet -->
    <link rel="stylesheet" href="../custom_style.css?v=<?= file_exists(__DIR__ . '/../custom_style.css') ? filemtime(__DIR__ . '/../custom_style.css') : 1 ?>">
    <style>
        /* Senior UI Polish for Admin (SubAdmin) Portal */
        @keyframes subadminFadeUp {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes subadminCardBounce {
            0%   { transform: translateY(0); }
            40%  { transform: translateY(-6px); }
            70%  { transform: translateY(-2px); }
            100% { transform: translateY(-4px); }
        }
        .form-select,
        select.form-select,
        .form-select-sm,
        select.form-select-sm {
            padding-right: 2.25rem !important;
        }
        .page-title-container,
        .header-card {
            border-radius: 12px !important;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.08) !important;
            animation: subadminFadeUp 0.3s ease both;
        }
        .card {
            border-radius: 12px !important;
            border: 1px solid #e2e8f0 !important;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.05) !important;
            animation: subadminFadeUp 0.35s ease both;
            transition: box-shadow 0.22s ease;
        }
        .card:hover {
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.09) !important;
        }
        .stat-card,
        .stats-card,
        .sys-kpi-card {
            border-radius: 12px !important;
            animation: subadminFadeUp 0.35s ease both;
            transition: transform 0.24s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.24s ease !important;
        }
        .stat-card:hover,
        .stats-card:hover,
        .sys-kpi-card:hover {
            animation: subadminCardBounce 0.45s ease-in-out forwards !important;
            box-shadow: 0 12px 26px rgba(15, 23, 42, 0.13) !important;
        }
        .stat-card .stat-icon,
        .stats-card .stats-icon,
        .sys-kpi-card .sys-kpi-icon {
            transition: transform 0.24s cubic-bezier(0.22, 1, 0.36, 1) !important;
        }
        .stat-card:hover .stat-icon,
        .stats-card:hover .stats-icon,
        .sys-kpi-card:hover .sys-kpi-icon {
            transform: scale(1.1) rotate(3deg) !important;
        }
        .form-control:focus,
        .form-select:focus {
            border-color: #4361ee !important;
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.14) !important;
        }
        .btn {
            border-radius: 8px;
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(15, 23, 42, 0.1);
        }
        table tbody tr td {
            transition: background-color 0.15s ease;
        }
        .view-only-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 9999px;
            font-size: 0.72rem;
            font-weight: 600;
            background: rgba(255, 255, 255, 0.18);
            color: #ffffff;
            border: 1px solid rgba(255, 255, 255, 0.32);
            letter-spacing: 0.3px;
            text-transform: uppercase;
        }
    </style>
    <script>document.documentElement.classList.add('erp-unified-font-portal', 'super-admin-portal');</script>
</head>
<body>
    <header>
        <div class="header-container">
            <div class="menu-toggle" id="menuToggle">
                <span></span>
                <span></span>
                <span></span>
            </div>
            
            <!-- Left Side Navigation -->
            <nav class="main-nav" id="mainNav">
                <?php
                $masterPages = ['company_details.php', 'language_master.php', 'team_master.php', 'designation_master.php', 'client_master.php', 'job_master.php', 'process_master.php', 'employee_master.php'];
                $myAccountPages = ['employee_regby_emp.php', 'employee.php', 'employee_leave.php'];
                $employeePages = ['employee_master.php', 'target_assignment.php', 'teamleader_ot_approval.php'];
                $systemPages = ['my_system_details.php', 'ticketmanagementexecutive.php'];
                $reportPages = ['client_report.php', 'client_article.php', 'client_article_months.php'];
                $jobsPages = ['team_view.php', 'jobs.php', 'job_management.php', 'input_output_view.php'];
                $invoicePages = ['gen_invoice.php'];
                ?>
                <ul class="nav-menu">
                    <li><a href="dashboard.php" class="<?php echo in_array($currentPage, ['dashboard', 'dashboard.php']) ? 'active' : ''; ?>"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                    
                    <!-- Master Main Menu -->
                     <!--li>
                        <a href="#"><i class="fas fa-user-tie"></i> Admin</a>
                        <ul class="nav-dropdown">
                            <li><a href="change_password.php"><i class="fas fa-list"></i> Change Password</a></li>
                            <li><a href="../logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                            
                        </ul>
                    </li-->

                    <li>
                        <a href="#" class="<?= in_array($currentPage, $masterPages) ? 'active' : '' ?>"><i class="fas fa-cogs"></i> Master</a>
                        <ul class="nav-dropdown">
                            <li><a href="company_details.php" class="<?= $currentPage === 'company_details.php' ? 'active' : '' ?>"><i class="fas fa-building"></i> Company</a></li>
                            
                            <!--li><a href="user_role_master"><i class="fas fa-user-tag"></i> User Role</a></li-->
                              <li><a href="language_master.php" class="<?= $currentPage === 'language_master.php' ? 'active' : '' ?>"><i class="fas fa-building"></i> Language</a></li>
                            <li><a href="team_master.php" class="<?= $currentPage === 'team_master.php' ? 'active' : '' ?>"><i class="fas fa-user-tag"></i> Team</a></li>
                            <li><a href="designation_master.php" class="<?= $currentPage === 'designation_master.php' ? 'active' : '' ?>"><i class="fas fa-user-tag"></i> Designation</a></li>
                          
                            <li><a href="client_master.php" class="<?= $currentPage === 'client_master.php' ? 'active' : '' ?>"><i class="fas fa-users"></i> Client</a></li>
                            <li><a href="job_master.php" class="<?= $currentPage === 'job_master.php' ? 'active' : '' ?>"><i class="fas fa-briefcase"></i> Job</a></li>
                            <li><a href="process_master.php" class="<?= $currentPage === 'process_master.php' ? 'active' : '' ?>"><i class="fas fa-diagram-project"></i> Process</a></li>
                            <li><a href="employee_master.php" class="<?= $currentPage === 'employee_master.php' ? 'active' : '' ?>"><i class="fas fa-file-alt"></i> Employee</a></li>
                        </ul>
                    </li>
                    <!-- My Account -->
                    <li>
                    <a href="#" class="<?= in_array($currentPage, $myAccountPages) ? 'active' : '' ?>"><i class="fas fa-briefcase"></i> My Account</a>
                        <ul class="nav-dropdown">
                            <li><a href="employee_regby_emp.php" class="<?= $currentPage === 'employee_regby_emp.php' ? 'active' : '' ?>"><i class="fas fa-users"></i> Update</a></li>
                            <li><a href="employee.php" class="<?= $currentPage === 'employee.php' ? 'active' : '' ?>"><i class="fas fa-tasks"></i> Verify</a></li>
                            <li><a href="employee_leave.php" class="<?= $currentPage === 'employee_leave.php' ? 'active' : '' ?>"><i class="fas fa-tasks"></i> Leave / OT / Permission</a></li>
                            </ul>
                    </li>
                    <!-- Employee -->
                    <li>
                        <a href="#" class="<?= in_array($currentPage, $employeePages) ? 'active' : '' ?>"><i class="fas fa-user-tie"></i> Employee</a>
                        <ul class="nav-dropdown">
                            <li><a href="employee_master.php" class="<?= $currentPage === 'employee_master.php' ? 'active' : '' ?>"><i class="fas fa-id-card"></i> Profile</a></li>
                            <li><a href="target_assignment.php" class="<?= $currentPage === 'target_assignment.php' ? 'active' : '' ?>"><i class="fas fa-bullseye"></i> Target</a></li>
                            <li><a href="teamleader_ot_approval.php" class="<?= $currentPage === 'teamleader_ot_approval.php' ? 'active' : '' ?>"><i class="fas fa-bullseye"></i> Leave/OT/Permission Approval</a></li>
                        </ul>
                    </li>
                    <!-- System Dropdown -->
                    <li>
                        <a href="#" class="<?= in_array($currentPage, $systemPages) ? 'active' : '' ?>"><i class="fas fa-cog"></i> System</a>
                        <ul class="nav-dropdown">
                            <li>
                                <a href="my_system_details.php" class="<?= $currentPage === 'my_system_details.php' ? 'active' : '' ?>">
                                    <i class="fas fa-desktop"></i>System Details
                                </a>
                            </li>
                            <li>
                                <a href="ticketmanagementexecutive.php" class="<?= $currentPage === 'ticketmanagementexecutive.php' ? 'active' : '' ?>">
                                    <i class="fas fa-ticket-alt"></i> System Complaints
                                </a>
                            </li>
                        </ul>
                    </li>
                    <!-- Reports -->
                    <li>
                        <a href="#" class="<?= in_array($currentPage, $reportPages) ? 'active' : '' ?>"><i class="fas fa-file-invoice"></i> Reports</a>
                        <ul class="nav-dropdown">
                            <li><a href="client_report.php" class="<?= $currentPage === 'client_report.php' ? 'active' : '' ?>"><i class="fas fa-file-invoice-dollar"></i> Client Report</a></li>
                            <li><a href="client_article.php" class="<?= $currentPage === 'client_article.php' ? 'active' : '' ?>"><i class="fas fa-file-invoice-dollar"></i> Client Article & Pages</a></li>
                            <li><a href="client_article_months.php" class="<?= $currentPage === 'client_article_months.php' ? 'active' : '' ?>"><i class="fas fa-file-invoice-dollar"></i> Client Report(Month)</a></li>

<!--li><a href="gen_invoice1.php"><i class="fas fa-file-invoice"></i> Generate Invoice I/O</a></li-->

                            <!--li><a href="list_invoice.php"><i class="fas fa-receipt"></i> Invoices</a></li-->
                            <!--li><a href="#"><i class="fas fa-file-alt"></i> Invoice Templates</a></li-->
                        </ul>
                    </li>
                    
                    <!-- Job Management -->
                    <li>
                        <a href="#" class="<?= in_array($currentPage, $jobsPages) ? 'active' : '' ?>"><i class="fas fa-briefcase"></i> Jobs</a>
                        <ul class="nav-dropdown">
                             <li><a href="team_view.php" class="<?= $currentPage === 'team_view.php' ? 'active' : '' ?>"><i class="fas fa-users"></i> Team</a></li>

<li><a href="jobs.php" class="<?= $currentPage === 'jobs.php' ? 'active' : '' ?>"><i class="fas fa-briefcase"></i> Job Status</a></li>

<li><a href="job_management.php" class="<?= $currentPage === 'job_management.php' ? 'active' : '' ?>"><i class="fas fa-diagram-project"></i> Job Process</a></li>

<li><a href="input_output_view.php" class="<?= $currentPage === 'input_output_view.php' ? 'active' : '' ?>"><i class="fas fa-exchange-alt"></i> Input Output</a></li>


                        </ul>
                    </li>
                    
                    <!-- Invoice Management -->
                    <li>
                        <a href="#" class="<?= in_array($currentPage, $invoicePages) ? 'active' : '' ?>"><i class="fas fa-file-invoice"></i> Invoice</a>
                        <ul class="nav-dropdown">
                            <li><a href="gen_invoice.php" class="<?= $currentPage === 'gen_invoice.php' ? 'active' : '' ?>"><i class="fas fa-file-invoice-dollar"></i> Generate Invoice</a></li>

<!--li><a href="gen_invoice1.php"><i class="fas fa-file-invoice"></i> Generate Invoice I/O</a></li-->

                            <!--li><a href="list_invoice.php"><i class="fas fa-receipt"></i> Invoices</a></li-->
                            <!--li><a href="#"><i class="fas fa-file-alt"></i> Invoice Templates</a></li-->
                        </ul>
                    </li>
                    
                    <!--li><a href="reports.php" class="<?php echo ($currentPage == 'reports') ? 'active' : ''; ?>"><i class="fas fa-chart-bar"></i> Reports</a></li-->
                </ul>
            </nav>
            
              <div class="header-right">
                   <ul class="nav-menu">
                    
                     <li>
                        <a href="#"><i class="fas fa-star"></i> Admin</a>
                        <ul class="nav-dropdown">
                            <li><a href="change_password.php"><i class="fas fa-list"></i> Change Password</a></li>
                             <li><a href="../logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                            
                        </ul>
                    </li>              
                    
                    </ul>
                      <img src="tlogo.jpg" alt="Company Logo" class="logo-img" />
                </div>
  
            </div>
        </div>
    </header>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Mobile menu toggle functionality
        document.addEventListener('DOMContentLoaded', function() {
            const menuToggle = document.getElementById('menuToggle');
            const mainNav = document.getElementById('mainNav');
            const userProfile = document.getElementById('userProfile');
            const dropdownMenu = document.getElementById('dropdownMenu');
            
            // Mobile navigation toggle
            if (menuToggle && mainNav) {
                menuToggle.addEventListener('click', function() {
                    menuToggle.classList.toggle('active');
                    mainNav.classList.toggle('active');
                });
                
                // Close menu when clicking on a link (for mobile)
                const navLinks = document.querySelectorAll('.nav-menu a');
                navLinks.forEach(link => {
                    link.addEventListener('click', () => {
                        if (window.innerWidth <= 992) {
                            menuToggle.classList.remove('active');
                            mainNav.classList.remove('active');
                        }
                    });
                });
                
                // Close menu when clicking outside (for mobile)
                document.addEventListener('click', function(event) {
                    if (window.innerWidth <= 992) {
                        const isClickInsideNav = mainNav.contains(event.target);
                        const isClickOnToggle = menuToggle.contains(event.target);
                        
                        if (!isClickInsideNav && !isClickOnToggle && mainNav.classList.contains('active')) {
                            menuToggle.classList.remove('active');
                            mainNav.classList.remove('active');
                        }
                    }
                });
            }
            
            // User dropdown toggle
            if (userProfile && dropdownMenu) {
                userProfile.addEventListener('click', function(e) {
                    e.stopPropagation();
                    userProfile.classList.toggle('active');
                    dropdownMenu.classList.toggle('active');
                });
                
                // Close dropdown when clicking outside
                document.addEventListener('click', function() {
                    userProfile.classList.remove('active');
                    dropdownMenu.classList.remove('active');
                });
            }
            
            // Handle window resize
            window.addEventListener('resize', function() {
                if (window.innerWidth > 992) {
                    menuToggle.classList.remove('active');
                    mainNav.classList.remove('active');
                }
            });
        });
    </script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var path = window.location.pathname || '';
            var isPersonalPage = /change_password\.php|employee_leave\.php|ticketmanagementexecutive\.php/i.test(path);

            // Always hide Edit / Delete controls across all Admin login pages
            document.querySelectorAll('a[href*="mode=edit"], form:has(input[name="action"][value="delete"]), form:has(input[name="action"][value="edit"]), button:has(.fa-edit), button:has(.fa-trash), a:has(.fa-edit), a:has(.fa-trash), .action-edit, .action-delete').forEach(function(el) {
                el.style.display = 'none';
            });

            if (!isPersonalPage) {
                var banner = document.querySelector('.page-title-container');
                if (banner && !banner.querySelector('.view-only-pill') && !/dashboard\.php/i.test(path)) {
                    var badge = document.createElement('span');
                    badge.className = 'view-only-pill';
                    badge.innerHTML = '<i class="fas fa-eye"></i> View Only';
                    banner.appendChild(badge);
                }
                // Hide Add buttons & forms (View-only for Admin login)
                document.querySelectorAll('a[href*="mode=add"], a.btn:has(.fa-plus), button.btn:has(.fa-plus)').forEach(function(el) {
                    el.style.display = 'none';
                });
                // Disable status toggle buttons (read-only display)
                document.querySelectorAll('form:has(input[name="action"][value="toggle"])').forEach(function(frm) {
                    frm.addEventListener('submit', function(e) { e.preventDefault(); });
                    frm.querySelectorAll('button').forEach(function(btn) {
                        btn.type = 'button';
                        btn.style.pointerEvents = 'none';
                        btn.style.cursor = 'default';
                    });
                });
            }

            document.querySelectorAll('table').forEach(function(tbl) {
                var ths = tbl.querySelectorAll('thead th');
                if (!ths.length) return;
                var lastIdx = ths.length - 1;
                var lastText = (ths[lastIdx].textContent || '').trim().toLowerCase();
                if (lastText === 'actions' || lastText === 'action') {
                    if (!isPersonalPage) {
                        // Hide Actions column completely in view-only mode
                        ths[lastIdx].style.display = 'none';
                        tbl.querySelectorAll('tbody tr').forEach(function(tr) {
                            if (tr.children.length > lastIdx && !tr.children[lastIdx].hasAttribute('colspan')) {
                                tr.children[lastIdx].style.display = 'none';
                            }
                        });
                    } else {
                        tbl.classList.add('sticky-actions-table');
                    }
                }
            });
        });
    </script>
    <?php include __DIR__ . '/../portal_popconfirm_toast.php'; ?>
    <script src="../includes/excel_activity_tracker.js" defer></script>
</body>
</html>
