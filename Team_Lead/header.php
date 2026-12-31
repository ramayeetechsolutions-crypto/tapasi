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
if (!isset($_SESSION['teamname'])) {
    header("Location: ../index.php");
    exit;
}

// Detect current page for menu highlighting
$currentPage = basename($_SERVER['PHP_SELF']);
// Release session lock early to prevent session file blocking across requests/tabs
session_write_close();
$username    = htmlspecialchars($_SESSION['username'] ?? 'User');
$employee_id = $_SESSION['uid'] ?? 0; // set at login

require_once 'db.php'; // Ensure db connection is available

// Step 1: Fetch employee process IDs
$sql = "SELECT em.*, tm.team_name FROM employee_master em LEFT JOIN team_master tm ON em.team_id = tm.team_id WHERE em.employee_id = ?";
$stmt = $mysqli->prepare($sql);
$stmt->bind_param("i", $employee_id);
$stmt->execute();
$result = $stmt->get_result();

$tl = $team = false;
// Matched by username: logins from the `users` table put users.id (not employee_id) in the session.
$apStmt = $mysqli->prepare("SELECT 1 FROM employee_master em JOIN team_master tm ON em.team_id = tm.team_id WHERE em.employee_username = ? AND em.status = 'Active' AND tm.team_name = 'WK_AP' LIMIT 1");
$apUser = (string)($_SESSION['username'] ?? '');
$apStmt->bind_param("s", $apUser);
$apStmt->execute();
$is_wk_ap_tl = (bool)$apStmt->get_result()->fetch_row();
$apStmt->close();
$is_image_team = (stripos((string)($_SESSION['teamname'] ?? ''), 'image') !== false);
require_once __DIR__ . '/../includes/wk_ts/wk_ts_access.php';
$is_wk_ts_tl = tapasi_is_wk_ts_member($mysqli, $employee_id, $_SESSION['username'] ?? '');

if ($row = $result->fetch_assoc()) {
    $tl=$row['user_role_id'];
    $team=$row['team_id'];
    if (stripos((string)($row['team_name'] ?? ''), 'image') !== false) {
        $is_image_team = true;
    }
}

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
            position: relative;
        }
        .nav-subdropdown {
            position: absolute;
            top: 0;
            left: 100%;
            background-color: var(--white);
            min-width: 200px;
            border-radius: 8px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.12);
            opacity: 0;
            visibility: hidden;
            transform: translateX(-8px);
            transition: all 0.25s ease;
            list-style: none;
            padding: 8px 0;
            z-index: 1001;
        }
        .nav-dropdown li:hover > .nav-subdropdown {
            opacity: 1;
            visibility: visible;
            transform: translateX(0);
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
    <script>document.documentElement.classList.add('erp-unified-font-portal', 'tl-portal');</script>
    <style>
        @keyframes meetingFadeUp {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        html.meeting-page-ui .page-title-container,
        html.meeting-page-ui .card,
        html.meeting-page-ui .chart-card,
        html.meeting-page-ui .table-container,
        html.meeting-page-ui .stats-card,
        html.meeting-page-ui .stat-card,
        html.meeting-page-ui .sys-kpi-card,
        html.meeting-page-ui .meeting-kpi-card {
            animation: meetingFadeUp 0.35s ease both;
            transition: transform 0.24s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.24s ease !important;
        }
        html.meeting-page-ui .meeting-kpi-card:nth-child(2) { animation-delay: 0.06s; }
        html.meeting-page-ui .meeting-kpi-card:nth-child(3) { animation-delay: 0.12s; }
        html.meeting-page-ui .meeting-kpi-card:nth-child(4) { animation-delay: 0.18s; }
        html.meeting-page-ui .chart-card:hover,
        html.meeting-page-ui .stats-card:hover,
        html.meeting-page-ui .stat-card:hover,
        html.meeting-page-ui .sys-kpi-card:hover,
        html.meeting-page-ui .meeting-kpi-card:hover {
            transform: translateY(-5px) !important;
            box-shadow: 0 12px 26px rgba(15, 23, 42, 0.14) !important;
        }
        html.meeting-page-ui .meeting-kpi-icon {
            transition: transform 0.24s cubic-bezier(0.22, 1, 0.36, 1) !important;
        }
        html.meeting-page-ui .meeting-kpi-card:hover .meeting-kpi-icon {
            transform: scale(1.1) rotate(3deg) !important;
        }
        html.meeting-page-ui .card:hover {
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.09) !important;
        }
        html.meeting-page-ui .btn {
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        html.meeting-page-ui .btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(15, 23, 42, 0.12);
        }
        html.meeting-page-ui table tbody tr td {
            transition: background-color 0.15s ease;
        }
        html.meeting-page-ui table tbody tr:hover td:not(.sticky-assign-col) {
            background-color: #f1f5f9 !important;
        }
    </style>
    <script>if (/meeting/i.test(window.location.pathname)) document.documentElement.classList.add('meeting-page-ui');</script>
    <style>
        .table-sticky-assign th.sticky-article-col {
            position: sticky !important;
            top: 0 !important;
            z-index: 260 !important;
            background-color: #6c757d !important;
            --bs-table-bg: #6c757d !important;
            color: #ffffff !important;
        }
        .table-sticky-assign td.sticky-article-col {
            position: sticky !important;
            z-index: 45 !important;
            background-color: #ffffff !important;
            --bs-table-bg: #ffffff !important;
        }
        .table-sticky-assign.table-striped tbody tr:nth-of-type(odd) td.sticky-article-col,
        .table-sticky-assign tbody tr:nth-child(even) td.sticky-article-col {
            background-color: #f8fafc !important;
            --bs-table-bg: #f8fafc !important;
        }
        .table-sticky-assign tbody tr:hover td.sticky-article-col {
            background-color: #f1f5f9 !important;
            --bs-table-bg: #f1f5f9 !important;
        }
        .table-sticky-assign th.sticky-article-last,
        .table-sticky-assign td.sticky-article-last {
            border-right: 2px solid #94a3b8 !important;
            box-shadow: 3px 0 6px rgba(15, 23, 42, 0.08);
        }
    </style>
</head>
<body>
    <?php if (empty($_GET['embed'])): ?>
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
                $masterPages = ['job_master.php', 'process_master.php', 'team_view.php', 'add_team_member.php'];
                $myAccountPages = ['employee_regby_emp.php', 'employee.php', 'employee_leave.php'];
                $employeePages = ['employee_master.php', 'target_assignment.php', 'teamleader_ot_approval.php'];
                $systemPages = ['my_system_details.php', 'team_system_details.php', 'ticketmanagementexecutive.php'];
                $reportPages = ['client_report.php', 'team_count_report.php', 'CE_report.php', 'error_entry_team.php', 'error_view_sales.php', 'error_entry_wk.php', 'error_entry_uq.php', 'summary.php', 'production.php', 'meeting.php', 'production_report.php', 'wk_client_report.php', 'wk_team_summary.php', 'wk_production_report.php', 'wk_meeting_report.php', 'wk_error_log.php', 'wk_ce_invoice.php', 'wk_ce_tat_report.php', 'wk_ts_client_report.php', 'wk_ts_team_summary.php', 'wk_ts_production_report.php', 'wk_ts_meeting_report.php', 'wk_ts_error_log.php', 'wk_ts_invoice.php', 'wk_ts_tat_report.php'];
                $jobsPages = ['client_overview.php', 'client_data.php', 'client_information.php', 'client_status.php', 'client_priority.php', 'job_management.php', 'tm_queries.php'];
                $xmlPages = ['template_master.php', 'specialty.php', 'xml_clients.php', 'pubcode.php', 'journal_master.php', 'xml_unique_start.php', 'unassigned_xml_jobs.php', 'alljobs_xml.php'];
                ?>
                <ul class="nav-menu">
                    <li>
                        <a href="dashboard_tl.php" class="<?php echo in_array($currentPage, ['dashboard', 'dashboard.php', 'dashboard_tl.php', 'wk_ce.php', 'wk_ts.php', 'wk_ap.php']) ? 'active' : ''; ?>"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                        <ul class="nav-dropdown">
                            <li><a href="wk_ce.php" class="<?= $currentPage === 'wk_ce.php' ? 'active' : '' ?>"><i class="fas fa-tachometer-alt"></i> WK-CE</a></li>
                            <li><a href="wk_ts.php" class="<?= $currentPage === 'wk_ts.php' ? 'active' : '' ?>"><i class="fas fa-tachometer-alt"></i> WK-TS</a></li>
                            <li><a href="wk_ap.php" class="<?= $currentPage === 'wk_ap.php' ? 'active' : '' ?>"><i class="fas fa-tachometer-alt"></i> WK-AP</a></li>
                        </ul>
                    </li>
                    
                    <!-- Master Main Menu -->
                     <!--li>
                        <a href="#"><i class="fas fa-star"></i> Team Lead</a>
                        <ul class="nav-dropdown">
                       
                            <li><a href="../logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                            
                        </ul>
                    </li-->
                <!-- Master -->
                  <li>
                    <a href="#" class="<?= in_array($currentPage, $masterPages) ? 'active' : '' ?>"><i class="fas fa-sitemap"></i> Master</a>
                    <ul class="nav-dropdown">
                        <li><a href="job_master.php" class="<?= $currentPage === 'job_master.php' ? 'active' : '' ?>"><i class="fas fa-briefcase"></i> Job</a></li>
                        <li><a href="process_master.php" class="<?= $currentPage === 'process_master.php' ? 'active' : '' ?>"><i class="fas fa-diagram-project"></i> Process</a></li>
                        <li><a href="#"><i class="fas fa-layer-group"></i> Placement</a></li>
                        <?php if (in_array(strtoupper(trim($_SESSION['username'] ?? '')), ['TPS006', 'TPS021', 'TPS001', 'TPS003'])): ?>
                        <li><a href="pubcode.php" class="<?= $currentPage === 'pubcode.php' ? 'active' : '' ?>"><i class="fas fa-code"></i> WK Pubcode</a></li>
                        <?php endif; ?>
                        <li><a href="team_view.php" class="<?= in_array($currentPage, ['team_view.php', 'add_team_member.php']) ? 'active' : '' ?>"><i class="fas fa-users"></i> Team</a></li>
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
<!-- System -->
<li>
    <a href="#" class="<?= in_array($currentPage, $systemPages) ? 'active' : '' ?>"><i class="fas fa-tools"></i> System</a>
    <ul class="nav-dropdown">
        <li>
            <a href="my_system_details.php" class="<?= $currentPage === 'my_system_details.php' ? 'active' : '' ?>">
                <i class="fas fa-desktop"></i>My System Details
            </a>
        </li>
        <li>
            <a href="team_system_details.php" class="<?= $currentPage === 'team_system_details.php' ? 'active' : '' ?>">
                <i class="fas fa-boxes"></i>Team System Details
            </a>
        </li>
        <li><a href="ticketmanagementexecutive.php" class="<?= $currentPage === 'ticketmanagementexecutive.php' ? 'active' : '' ?>"><i class="fas fa-headset"></i> System Complaints</a></li>
    </ul>
    
</li>
<!-- Reports -->
<li>
    <a href="#" class="<?= in_array($currentPage, $reportPages) ? 'active' : '' ?>"><i class="fas fa-file-invoice"></i> Reports</a>
    <ul class="nav-dropdown">
    <?php
    $is_tps001 = (strtoupper(trim((string)($_SESSION['username'] ?? ''))) === 'TPS001');
    if ($is_tps001): ?>
        <li><a href="wk_client_report.php" class="<?= $currentPage === 'wk_client_report.php' ? 'active' : '' ?>"><i class="fas fa-chart-line"></i> Client Report</a></li>
        <li><a href="wk_team_summary.php" class="<?= $currentPage === 'wk_team_summary.php' ? 'active' : '' ?>"><i class="fas fa-users"></i> Team Summary</a></li>
        <li><a href="wk_production_report.php" class="<?= $currentPage === 'wk_production_report.php' ? 'active' : '' ?>"><i class="fas fa-chart-bar"></i> Production Report</a></li>
        <li><a href="wk_meeting_report.php" class="<?= $currentPage === 'wk_meeting_report.php' ? 'active' : '' ?>"><i class="fas fa-file-alt"></i> Meeting Report</a></li>
        <li><a href="wk_error_log.php" class="<?= $currentPage === 'wk_error_log.php' ? 'active' : '' ?>"><i class="fas fa-exclamation-triangle"></i> Error Log</a></li>
        <li><a href="wk_ce_invoice.php" class="<?= $currentPage === 'wk_ce_invoice.php' ? 'active' : '' ?>"><i class="fas fa-file-invoice-dollar"></i> CE Invoice</a></li>
        <li><a href="wk_ce_tat_report.php" class="<?= $currentPage === 'wk_ce_tat_report.php' ? 'active' : '' ?>"><i class="fas fa-clock"></i> CE TAT Report</a></li>
    <?php elseif (!empty($is_wk_ts_tl)): ?>
        <li><a href="wk_ts_client_report.php" class="<?= $currentPage === 'wk_ts_client_report.php' ? 'active' : '' ?>"><i class="fas fa-chart-line"></i> Client Report</a></li>
        <li><a href="wk_ts_team_summary.php" class="<?= $currentPage === 'wk_ts_team_summary.php' ? 'active' : '' ?>"><i class="fas fa-users"></i> Team Summary</a></li>
        <li><a href="wk_ts_production_report.php" class="<?= $currentPage === 'wk_ts_production_report.php' ? 'active' : '' ?>"><i class="fas fa-chart-bar"></i> Production Report</a></li>
        <li><a href="wk_ts_meeting_report.php" class="<?= $currentPage === 'wk_ts_meeting_report.php' ? 'active' : '' ?>"><i class="fas fa-file-alt"></i> Meeting Report</a></li>
        <li><a href="wk_ts_error_log.php" class="<?= $currentPage === 'wk_ts_error_log.php' ? 'active' : '' ?>"><i class="fas fa-exclamation-triangle"></i> Error Log</a></li>
        <li><a href="wk_ts_invoice.php" class="<?= $currentPage === 'wk_ts_invoice.php' ? 'active' : '' ?>"><i class="fas fa-file-invoice-dollar"></i> TS Invoice</a></li>
        <li><a href="wk_ts_tat_report.php" class="<?= $currentPage === 'wk_ts_tat_report.php' ? 'active' : '' ?>"><i class="fas fa-clock"></i> TS TAT Report</a></li>
    <?php else:
        if (empty($is_image_team)):
    ?>
    <li>
        <a href="client_report.php" class="<?= $currentPage === 'client_report.php' ? 'active' : '' ?>"><i class="fas fa-chart-line"></i> Client Report</a></li>
    <?php endif; ?>
         <li><a href="team_count_report.php" class="<?= $currentPage === 'team_count_report.php' ? 'active' : '' ?>"><i class="fas fa-diagram-project"></i> Team Report</a></li>
             <li class="nav-item">
        <a class="nav-link <?= $currentPage === 'CE_report.php' ? 'active' : '' ?>" href="CE_report.php">
            <i class="fas fa-file-alt"></i> Meeting Report
        </a>
    </li>

        <?php if (!empty($is_image_team)): ?>
        <li class="nav-item">
            <a class="nav-link <?= $currentPage === 'production_report.php' ? 'active' : '' ?>" href="production_report.php">
                <i class="fas fa-chart-bar"></i> Production Report
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $currentPage === 'error_entry_wk.php' ? 'active' : '' ?>" href="error_entry_wk.php">
                <i class="fa fa-calculator"></i> Error Log (WK)
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $currentPage === 'error_entry_uq.php' ? 'active' : '' ?>" href="error_entry_uq.php">
                <i class="fa fa-calculator"></i> Error Log (UQ)
            </a>
        </li>
        <?php else: ?>
         <li class="nav-item">
            <a class="nav-link <?= $currentPage === 'error_entry_team.php' ? 'active' : '' ?>" href="error_entry_team.php">
                <i class="fa fa-calculator"></i> Error Log (Team)
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $currentPage === 'error_view_sales.php' ? 'active' : '' ?>" href="error_view_sales.php">
                <i class="fa fa-calculator"></i> Error Log (Sales)
            </a>
        </li>
        <?php endif; ?>
        <?php if ($team == 2): ?>
        <li><a href="summary.php" class="<?= $currentPage === 'summary.php' ? 'active' : '' ?>"><i class="fas fa-chart-bar"></i> Summary</a></li>
        <li><a href="production.php" class="<?= $currentPage === 'production.php' ? 'active' : '' ?>"><i class="fas fa-industry"></i> Production</a></li>
        <li><a href="meeting.php" class="<?= $currentPage === 'meeting.php' ? 'active' : '' ?>"><i class="fas fa-handshake"></i> Meeting</a></li>
        <?php endif; ?>
    <?php endif; ?>
    </ul>
</li>
<?php if (!empty($is_wk_ap_tl)):
    $wkApPages = ['wk_ap_process.php', 'wk_ap_status.php', 'wk_ap_queries.php', 'wk_ap_upload.php', 'wk_ap_meeting.php', 'wk_ap_report.php', 'wk_ap_client_report.php', 'wk_ap_error_report.php', 'wk_ap_notification.php', 'wk_ap_instruction.php'];
?>
<!-- WK_AP (WK-AP TL) -->
<li>
    <a href="wk_ap_process.php" class="<?= in_array($currentPage, $wkApPages, true) ? 'active' : '' ?>"><i class="fas fa-briefcase"></i> WK_AP</a>
    <ul class="nav-dropdown">
    <?php $wkApTab = strtoupper((string)($_GET['tab'] ?? 'CRX')); ?>
        <li>
            <a href="wk_ap_process.php" class="<?= $currentPage === 'wk_ap_process.php' ? 'active' : '' ?>" style="display:flex; justify-content:space-between; align-items:center;">
                <span><i class="fas fa-tasks"></i> AP Process</span>
                <i class="fas fa-chevron-right" style="font-size:10px; margin:0;"></i>
            </a>
            <ul class="nav-subdropdown">
                <li><a href="wk_ap_process.php?tab=CRX" class="<?= $currentPage === 'wk_ap_process.php' && $wkApTab === 'CRX' ? 'active' : '' ?>"><i class="fas fa-file-alt"></i> WK_Crx</a></li>
                <li><a href="wk_ap_process.php?tab=CWDC" class="<?= $currentPage === 'wk_ap_process.php' && $wkApTab === 'CWDC' ? 'active' : '' ?>"><i class="fas fa-file-alt"></i> WK_CWDC</a></li>
            </ul>
        </li>
        <li>
            <a href="wk_ap_status.php" class="<?= $currentPage === 'wk_ap_status.php' ? 'active' : '' ?>" style="display:flex; justify-content:space-between; align-items:center;">
                <span><i class="fas fa-palette"></i> AP Job Status</span>
                <i class="fas fa-chevron-right" style="font-size:10px; margin:0;"></i>
            </a>
            <ul class="nav-subdropdown">
                <li><a href="wk_ap_status.php?tab=CRX" class="<?= $currentPage === 'wk_ap_status.php' && $wkApTab === 'CRX' ? 'active' : '' ?>"><i class="fas fa-file-alt"></i> WK_Crx</a></li>
                <li><a href="wk_ap_status.php?tab=CWDC" class="<?= $currentPage === 'wk_ap_status.php' && $wkApTab === 'CWDC' ? 'active' : '' ?>"><i class="fas fa-file-alt"></i> WK_CWDC</a></li>
            </ul>
        </li>
        <li>
            <a href="wk_ap_queries.php" class="<?= $currentPage === 'wk_ap_queries.php' ? 'active' : '' ?>" style="display:flex; justify-content:space-between; align-items:center;">
                <span><i class="fas fa-question-circle"></i> AP Query</span>
                <i class="fas fa-chevron-right" style="font-size:10px; margin:0;"></i>
            </a>
            <ul class="nav-subdropdown">
                <li><a href="wk_ap_queries.php?tab=CRX" class="<?= $currentPage === 'wk_ap_queries.php' && $wkApTab === 'CRX' ? 'active' : '' ?>"><i class="fas fa-file-alt"></i> WK_Crx</a></li>
                <li><a href="wk_ap_queries.php?tab=CWDC" class="<?= $currentPage === 'wk_ap_queries.php' && $wkApTab === 'CWDC' ? 'active' : '' ?>"><i class="fas fa-file-alt"></i> WK_CWDC</a></li>
            </ul>
        </li>
        <li>
            <a href="wk_ap_upload.php" class="<?= $currentPage === 'wk_ap_upload.php' ? 'active' : '' ?>" style="display:flex; justify-content:space-between; align-items:center;">
                <span><i class="fas fa-cloud-upload-alt"></i> AP Upload</span>
                <i class="fas fa-chevron-right" style="font-size:10px; margin:0;"></i>
            </a>
            <ul class="nav-subdropdown">
                <li><a href="wk_ap_upload.php?tab=CRX" class="<?= $currentPage === 'wk_ap_upload.php' && $wkApTab === 'CRX' ? 'active' : '' ?>"><i class="fas fa-file-alt"></i> WK_Crx</a></li>
                <li><a href="wk_ap_upload.php?tab=CWDC" class="<?= $currentPage === 'wk_ap_upload.php' && $wkApTab === 'CWDC' ? 'active' : '' ?>"><i class="fas fa-file-alt"></i> WK_CWDC</a></li>
            </ul>
        </li>
        <li><a href="wk_ap_meeting.php" class="<?= $currentPage === 'wk_ap_meeting.php' ? 'active' : '' ?>"><i class="fas fa-handshake"></i> AP Meeting</a></li>
        <li><a href="wk_ap_report.php" class="<?= $currentPage === 'wk_ap_report.php' ? 'active' : '' ?>"><i class="fas fa-chart-bar"></i> AP Report</a></li>
        <li><a href="wk_ap_client_report.php" class="<?= $currentPage === 'wk_ap_client_report.php' ? 'active' : '' ?>"><i class="fas fa-chart-line"></i> AP Client Report</a></li>
        <li><a href="wk_ap_error_report.php" class="<?= $currentPage === 'wk_ap_error_report.php' ? 'active' : '' ?>"><i class="fas fa-exclamation-triangle"></i> AP Error Report</a></li>
        <li><a href="wk_ap_notification.php" class="<?= $currentPage === 'wk_ap_notification.php' ? 'active' : '' ?>"><i class="fas fa-bell"></i> AP Notification</a></li>
        <li><a href="wk_ap_instruction.php" class="<?= $currentPage === 'wk_ap_instruction.php' ? 'active' : '' ?>"><i class="fas fa-clipboard-list"></i> AP Instruction</a></li>
    </ul>
</li>
<?php endif; ?>

<?php if (!empty($is_tps001)):
    $wkCeJobPages = ['wk_ce_summary.php', 'wk_ce_process.php', 'wk_ce_status.php', 'wk_ce_queries.php', 'wk_ce_upload.php', 'wk_ce_notifications.php'];
?>
<!-- CE Jobs (WK-CE for TPS001) -->
<li>
    <a href="wk_ce_summary.php" class="<?= in_array($currentPage, $wkCeJobPages, true) ? 'active' : '' ?>"><i class="fas fa-briefcase"></i> CE Jobs</a>
    <ul class="nav-dropdown">
        <li><a href="wk_ce_summary.php" class="<?= $currentPage === 'wk_ce_summary.php' ? 'active' : '' ?>"><i class="fas fa-chart-pie"></i> CE Summary</a></li>
        <li><a href="wk_ce_process.php" class="<?= $currentPage === 'wk_ce_process.php' ? 'active' : '' ?>"><i class="fas fa-tasks"></i> CE Process</a></li>
        <li><a href="wk_ce_status.php" class="<?= $currentPage === 'wk_ce_status.php' ? 'active' : '' ?>"><i class="fas fa-palette"></i> CE Job Status</a></li>
        <li><a href="wk_ce_queries.php" class="<?= $currentPage === 'wk_ce_queries.php' ? 'active' : '' ?>"><i class="fas fa-question-circle"></i> CE Queries</a></li>
        <li><a href="wk_ce_upload.php" class="<?= $currentPage === 'wk_ce_upload.php' ? 'active' : '' ?>"><i class="fas fa-cloud-upload-alt"></i> CE Upload</a></li>
        <li><a href="wk_ce_notifications.php" class="<?= $currentPage === 'wk_ce_notifications.php' ? 'active' : '' ?>"><i class="fas fa-bell"></i> CE Notification</a></li>
    </ul>
</li>
<?php endif; ?>

<?php if (!empty($is_wk_ts_tl)):
    $wkTsJobPages = ['wk_ts_summary.php', 'wk_ts_process.php', 'wk_ts_status.php', 'wk_ts_queries.php', 'wk_ts_upload.php', 'wk_ts_notifications.php'];
?>
<!-- TS (WK-TS TL) -->
<li>
    <a href="wk_ts_summary.php" class="<?= in_array($currentPage, $wkTsJobPages, true) ? 'active' : '' ?>"><i class="fas fa-briefcase"></i> TS</a>
    <ul class="nav-dropdown">
        <li><a href="wk_ts_summary.php" class="<?= $currentPage === 'wk_ts_summary.php' ? 'active' : '' ?>"><i class="fas fa-chart-pie"></i> TS Summary</a></li>
        <li><a href="wk_ts_process.php" class="<?= $currentPage === 'wk_ts_process.php' ? 'active' : '' ?>"><i class="fas fa-tasks"></i> TS Process</a></li>
        <li><a href="wk_ts_status.php" class="<?= $currentPage === 'wk_ts_status.php' ? 'active' : '' ?>"><i class="fas fa-palette"></i> TS Job Status</a></li>
        <li><a href="wk_ts_queries.php" class="<?= $currentPage === 'wk_ts_queries.php' ? 'active' : '' ?>"><i class="fas fa-question-circle"></i> TS Queries</a></li>
        <li><a href="wk_ts_upload.php" class="<?= $currentPage === 'wk_ts_upload.php' ? 'active' : '' ?>"><i class="fas fa-cloud-upload-alt"></i> TS Upload</a></li>
        <li><a href="wk_ts_notifications.php" class="<?= $currentPage === 'wk_ts_notifications.php' ? 'active' : '' ?>"><i class="fas fa-bell"></i> TS Notification</a></li>
    </ul>
</li>
<?php endif; ?>

<!-- Image Jobs (Image Team Only - TL & Team Members) -->
<?php if (!empty($is_image_team)): ?>
<li>
    <a href="#"><i class="fas fa-images"></i> Image Jobs</a>
    <ul class="nav-dropdown">
        <li>
            <a href="#" style="display:flex; justify-content:space-between; align-items:center;">
                <span><i class="fas fa-code"></i> UQ XML</span>
                <i class="fas fa-chevron-right" style="font-size:10px; margin:0;"></i>
            </a>
            <ul class="nav-subdropdown">
                <li><a href="uq_xml_process.php" class="<?= $currentPage === 'uq_xml_process.php' ? 'active' : '' ?>"><i class="fas fa-cogs"></i> UQ XML Process</a></li>
            </ul>
        </li>
        <li>
            <a href="#" style="display:flex; justify-content:space-between; align-items:center;">
                <span><i class="fas fa-file-alt"></i> UQ PAG</span>
                <i class="fas fa-chevron-right" style="font-size:10px; margin:0;"></i>
            </a>
            <ul class="nav-subdropdown">
                <li><a href="uq_pag_process.php" class="<?= $currentPage === 'uq_pag_process.php' ? 'active' : '' ?>"><i class="fas fa-cogs"></i> UQ PAG Process</a></li>
            </ul>
        </li>
        <li>
            <a href="#" style="display:flex; justify-content:space-between; align-items:center;">
                <span><i class="fas fa-layer-group"></i> UQ AP</span>
                <i class="fas fa-chevron-right" style="font-size:10px; margin:0;"></i>
            </a>
            <ul class="nav-subdropdown">
                <li><a href="uq_ap_process.php" class="<?= $currentPage === 'uq_ap_process.php' ? 'active' : '' ?>"><i class="fas fa-cogs"></i> UQ AP Process</a></li>
            </ul>
        </li>
        <li>
            <a href="#" style="display:flex; justify-content:space-between; align-items:center;">
                <span><i class="fas fa-code"></i> WK XML</span>
                <i class="fas fa-chevron-right" style="font-size:10px; margin:0;"></i>
            </a>
            <ul class="nav-subdropdown">
                <li><a href="#"><i class="fas fa-cogs"></i> WK XML Process</a></li>
            </ul>
        </li>
        <li>
            <a href="#" style="display:flex; justify-content:space-between; align-items:center;">
                <span><i class="fas fa-layer-group"></i> WK AP</span>
                <i class="fas fa-chevron-right" style="font-size:10px; margin:0;"></i>
            </a>
            <ul class="nav-subdropdown">
                <li><a href="#"><i class="fas fa-cogs"></i> WK AP Process</a></li>
            </ul>
        </li>
        <li>
            <a href="#" style="display:flex; justify-content:space-between; align-items:center;">
                <span><i class="fas fa-file-alt"></i> WK PAG</span>
                <i class="fas fa-chevron-right" style="font-size:10px; margin:0;"></i>
            </a>
            <ul class="nav-subdropdown">
                <li><a href="#"><i class="fas fa-cogs"></i> WK PAG Process</a></li>
            </ul>
        </li>
        <li>
            <a href="#" style="display:flex; justify-content:space-between; align-items:center;">
                <span><i class="fas fa-edit"></i> WK CRX</span>
                <i class="fas fa-chevron-right" style="font-size:10px; margin:0;"></i>
            </a>
            <ul class="nav-subdropdown">
                <li><a href="#"><i class="fas fa-cogs"></i> WK CRX Process</a></li>
            </ul>
        </li>
    </ul>
</li>
<?php endif; ?>

<!-- Job Management (UQ Team Only - other teams show till Reports) -->
<?php if ($team == 2): ?>
<li>
    <a href="#" class="<?= in_array($currentPage, $jobsPages) ? 'active' : '' ?>"><i class="fas fa-briefcase"></i> Jobs</a>
    <ul class="nav-dropdown">
        <li>
            <a href="job_management.php" class="<?= $currentPage === 'job_management.php' ? 'active' : '' ?>">
                <i class="fas fa-chart-pie"></i> Input &amp; Output
            </a>
        </li>
        <li><a href="client_overview.php" class="<?= $currentPage === 'client_overview.php' ? 'active' : '' ?>"><i class="fas fa-users"></i> Client Overview</a></li>
        <!-- <li><a href="client_data.php" class="<?= $currentPage === 'client_data.php' ? 'active' : '' ?>"><i class="fas fa-users"></i> Client Data</a></li>
        <li><a href="client_information.php" class="<?= $currentPage === 'client_information.php' ? 'active' : '' ?>"><i class="fas fa-book-open"></i> Client Information</a></li>
        <li><a href="client_status.php" class="<?= $currentPage === 'client_status.php' ? 'active' : '' ?>"><i class="fas fa-tasks"></i> Client Status</a></li>
        <li><a href="client_priority.php" class="<?= $currentPage === 'client_priority.php' ? 'active' : '' ?>"><i class="fas fa-exclamation-circle"></i> Client Priority</a></li> -->
        <li><a href="tm_queries.php" class="<?= $currentPage === 'tm_queries.php' ? 'active' : '' ?>"><i class="fas fa-question-circle"></i> Queries</a></li>
    </ul>
</li>
<?php include __DIR__ . '/../uq_tl_nav.php'; ?>
<?php endif; ?>
<?php if (($tl==3) and ($team==3)): ?>
<li>
<a href="#" class="<?= in_array($currentPage, $xmlPages) ? 'active' : '' ?>"><i class="fas fa-cogs"></i> XML Jobs</a>
    <ul class="nav-dropdown">
    
<li class="nav-item">
       <li class="nav-item">
        <a class="nav-link <?= $currentPage === 'template_master.php' ? 'active' : '' ?>" href="template_master.php">
            <i class="fa fa-line-chart"></i> Template Master
        </a>
    </li> 
    <li class="nav-item">
        <a class="nav-link <?= $currentPage === 'specialty.php' ? 'active' : '' ?>" href="specialty.php">
            <i class="fa fa-line-chart"></i> Speciality Master
        </a>
    </li>
        <a class="nav-link <?= $currentPage === 'xml_clients.php' ? 'active' : '' ?>" href="xml_clients.php">
            <i class="fa fa-line-chart"></i> XML Clients
        </a>
    </li>
     <li class="nav-item">
        <a class="nav-link <?= $currentPage === 'pubcode.php' ? 'active' : '' ?>" href="pubcode.php">
            <i class="fa fa-line-chart"></i> Pub Code
        </a>
    </li>
     <li class="nav-item">
        <a class="nav-link <?= $currentPage === 'journal_master.php' ? 'active' : '' ?>" href="journal_master.php">
            <i class="fa fa-line-chart"></i> New Journals
        </a>
    </li>
     <li class="nav-item">
        <a class="nav-link <?= $currentPage === 'xml_unique_start.php' ? 'active' : '' ?>" href="xml_unique_start.php">
            <i class="fa fa-line-chart"></i> Unique XML Jobs
        </a>
    </li>
     <li class="nav-item">
        <a class="nav-link <?= $currentPage === 'unassigned_xml_jobs.php' ? 'active' : '' ?>" href="unassigned_xml_jobs.php">
            <i class="fa fa-line-chart"></i> XML Jobs
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $currentPage === 'alljobs_xml.php' ? 'active' : '' ?>" href="alljobs_xml.php">
            <i class="fa fa-line-chart"></i> All XML Jobs
        </a>
    </li>
     </ul>
     </li>
<?php endif; ?>

  
                    <!-- Invoice Management -->
                    <!--li>
                        <a href="#"><i class="fas fa-file-invoice"></i> Invoice</a>
                        <ul class="nav-dropdown">
                            <li><a href="gen_invoice.php"><i class="fas fa-file-invoice-dollar"></i> Generate Invoice</a></li>

<li><a href="gen_invoice1.php"><i class="fas fa-file-invoice"></i> Generate Invoice I/O</a></li>

                            <!--li><a href="list_invoice.php"><i class="fas fa-receipt"></i> Invoices</a></li-->
                            <!--li><a href="#"><i class="fas fa-file-alt"></i> Invoice Templates</a></li>
                        </ul>
                    </li-->
                    
                    <!--li><a href="reports.php" class="<?php echo ($currentPage == 'reports') ? 'active' : ''; ?>"><i class="fas fa-chart-bar"></i> Reports</a></li-->
                </ul>
            </nav>
            
            <!-- Right Side - User Menu and Logo -->
             <div class="header-right">
                   <ul class="nav-menu">
                    
                     <li>
                        <a href="#"><i class="fas fa-star"></i> TL- <?php echo $_SESSION["username"]?></a>
                        <ul class="nav-dropdown">
                            <li><a href="change_password.php"><i class="fas fa-key"></i> Change Password</a></li>
                            <?php if ($_SESSION["username"]=='TPS002') {?>
                            <li><a href="switch_tm.php"><i class="fas fa-list"></i> Switch to TL</a></li>
                            <?php }?>
                             <li><a href="../logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                            
                        </ul>
                    </li>              
                    
                    </ul>
                      <img src="tlogo.jpg" alt="Company Logo" class="logo-img" />
                </div>
   
            </div>
        </div>
    </header>
    <?php endif; ?>
    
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

        // Sticky Columns Support for TL/SubTL/Executive Assign & Report Pages (From S.No until Journal field, except WK Report)
        function applyStickyAssignColumns() {
            if (window.location.pathname.indexOf('wk_report') !== -1) return;

            var isAssignPage = window.location.pathname.indexOf('assign') !== -1 || window.location.pathname.indexOf('alljobs') !== -1;
            var isReportPage = window.location.pathname.indexOf('jobmgmt_') !== -1 || window.location.pathname.indexOf('report') !== -1;
            var tables = document.querySelectorAll('.table-sticky-assign' + (isAssignPage || isReportPage ? ', .table-responsive table, .table-container table' : ''));
            if (!tables || tables.length === 0) return;

            var processedTables = new Set();

            tables.forEach(function(table) {
                if (processedTables.has(table)) return;
                processedTables.add(table);

                var thead = table.querySelector('thead');
                if (!thead) return;
                var headerTr = thead.querySelector('tr');
                if (!headerTr) return;
                var ths = Array.from(headerTr.children);
                if (ths.length === 0) return;

                if (isReportPage) {
                    var leftAlignCols = [];
                    ths.forEach(function(th, idx) {
                        var hTxt = th.textContent.trim().toUpperCase();
                        if (hTxt === 'CLIENT' || hTxt === 'JOURNAL' || hTxt === 'JOURNALS' || hTxt === 'ARTICLE' || hTxt === 'ARTICLES') {
                            leftAlignCols.push(idx);
                        }
                    });
                    if (leftAlignCols.length > 0) {
                        table.querySelectorAll('tbody tr').forEach(function(tr) {
                            leftAlignCols.forEach(function(idx) {
                                var td = tr.children[idx];
                                if (td) td.style.setProperty('text-align', 'left', 'important');
                            });
                        });
                    }
                }

                // 1. Locate the Articles column index (Freeze from S.No through Articles), fallback to Journal/Client
                var journalIndex = -1;
                for (var i = 0; i < ths.length; i++) {
                    var text = ths[i].textContent.trim().toUpperCase();
                    if ((text === 'ARTICLES' || text === 'ARTICLE') || (text.indexOf('ARTICLE') !== -1 && text.indexOf('COUNT') === -1)) {
                        journalIndex = i;
                        break;
                    }
                }
                if (journalIndex === -1) {
                    for (var i = 0; i < ths.length; i++) {
                        var text = ths[i].textContent.trim().toUpperCase();
                        if (text === 'JOURNAL' || text.indexOf('JOURNAL') !== -1) {
                            journalIndex = i;
                            break;
                        }
                    }
                }
                if (journalIndex === -1 && !table.classList.contains('table-sticky-assign')) {
                    return;
                }
                if (journalIndex === -1) {
                    // Fallback: If no Journal column, try Client or default to 4 (S.No to Client/Journal)
                    for (var i = 0; i < ths.length; i++) {
                        var text = ths[i].textContent.trim().toUpperCase();
                        if (text === 'CLIENT' || text.indexOf('CLIENT') !== -1) {
                            journalIndex = i;
                            break;
                        }
                    }
                }
                if (journalIndex === -1) {
                    journalIndex = Math.min(4, ths.length - 1);
                }

                var freezeIndex = journalIndex;
                table.classList.add('table-sticky-assign');
                table.style.setProperty('border-collapse', 'separate', 'important');
                table.style.setProperty('border-spacing', '0', 'important');
                var respWrap = table.closest('.table-responsive');
                if (respWrap) {
                    respWrap.style.setProperty('overflow', 'auto', 'important');
                    if (!respWrap.style.maxHeight) {
                        respWrap.style.setProperty('max-height', 'calc(100vh - 210px)', 'important');
                    }
                }

                // Ensure thead and tbody have proper stacking contexts so headers stay on top when scrolling vertically
                if (thead) {
                    thead.style.setProperty('position', 'sticky', 'important');
                    thead.style.setProperty('top', '0', 'important');
                    thead.style.setProperty('z-index', '150', 'important');
                }
                var tbody = table.querySelector('tbody');
                if (tbody) {
                    tbody.style.setProperty('position', 'relative', 'important');
                    tbody.style.setProperty('z-index', '1', 'important');
                }

                // If Articles column exists in the table, keep standard 135px width formatting
                for (var i = 0; i < ths.length; i++) {
                    var text = ths[i].textContent.trim().toUpperCase();
                    if ((text === 'ARTICLES' || text === 'ARTICLE') || (text.indexOf('ARTICLE') !== -1 && text.indexOf('COUNT') === -1)) {
                        ths[i].classList.add('col-article');
                        ths[i].style.setProperty('width', '135px', 'important');
                        ths[i].style.setProperty('min-width', '135px', 'important');
                        ths[i].style.setProperty('max-width', '135px', 'important');
                        
                        var tbodyRows = table.querySelectorAll('tbody tr');
                        tbodyRows.forEach(function(row) {
                            if (row.children[i]) {
                                var c = row.children[i];
                                c.classList.add('col-article');
                                c.style.setProperty('width', '135px', 'important');
                                c.style.setProperty('min-width', '135px', 'important');
                                c.style.setProperty('max-width', '135px', 'important');
                            }
                        });
                        break;
                    }
                }

                // 2. Measure cumulative left offsets
                var leftOffsets = [];
                var acc = 0;
                for (var i = 0; i <= freezeIndex; i++) {
                    leftOffsets[i] = acc;
                    acc += ths[i].offsetWidth;
                }

                // 3. Apply sticky left to header cells (0 to freezeIndex)
                for (var i = 0; i < ths.length; i++) {
                    var th = ths[i];
                    if (i <= freezeIndex) {
                        th.classList.add('sticky-assign-col');
                        th.style.setProperty('position', 'sticky', 'important');
                        th.style.setProperty('top', '0', 'important');
                        th.style.setProperty('left', leftOffsets[i] + 'px', 'important');
                        th.style.setProperty('z-index', (i === freezeIndex ? '165' : '160'), 'important');
                        th.style.setProperty('background-color', '#5e6b77', 'important');
                        th.style.setProperty('color', '#ffffff', 'important');
                        if (i === freezeIndex) {
                            th.classList.add('sticky-assign-col-last');
                        } else {
                            th.classList.remove('sticky-assign-col-last');
                        }
                    } else {
                        th.classList.remove('sticky-assign-col', 'sticky-assign-col-last');
                        th.style.setProperty('position', 'sticky', 'important');
                        th.style.setProperty('top', '0', 'important');
                        th.style.removeProperty('left');
                        th.style.setProperty('z-index', '150', 'important');
                        th.style.setProperty('background-color', '#5e6b77', 'important');
                        th.style.setProperty('color', '#ffffff', 'important');
                    }
                }

                // 4. Apply sticky left to all tbody rows (0 to freezeIndex) with White & Light Ash zebra striping
                var rows = table.querySelectorAll('tbody tr');
                rows.forEach(function(row, rowIdx) {
                    var isEven = (rowIdx % 2 === 1); // Row 1 (0) = White, Row 2 (1) = Light Ash
                    var rowBg = isEven ? '#f2f4f6' : '#ffffff';
                    var cells = row.children;
                    for (var i = 0; i < cells.length; i++) {
                        var cell = cells[i];
                        var cellBg = rowBg;
                        if (cell.classList.contains('cell-dark-purple')) {
                            cellBg = '#d8b4fe';
                        } else if (cell.classList.contains('cell-light-purple')) {
                            cellBg = '#f3e8ff';
                        }
                        if (i <= freezeIndex) {
                            cell.classList.add('sticky-assign-col', 'sticky-assign-cell');
                            cell.style.setProperty('position', 'sticky', 'important');
                            cell.style.setProperty('left', leftOffsets[i] + 'px', 'important');
                            cell.style.setProperty('z-index', (i === freezeIndex ? '15' : '10'), 'important');
                            cell.style.setProperty('background-color', cellBg, 'important');
                            if (i === freezeIndex) {
                                cell.classList.add('sticky-assign-col-last');
                            } else {
                                cell.classList.remove('sticky-assign-col-last');
                            }
                        } else {
                            cell.classList.remove('sticky-assign-col', 'sticky-assign-cell', 'sticky-assign-col-last');
                            cell.style.removeProperty('position');
                            cell.style.removeProperty('left');
                            cell.style.removeProperty('z-index');
                            cell.style.removeProperty('background-color');
                        }
                    }

                    // Hover interaction for sticky columns
                    if (!row.dataset.stickyHoverBound) {
                        row.dataset.stickyHoverBound = '1';
                        row.addEventListener('mouseenter', function() {
                            var sCells = this.querySelectorAll('.sticky-assign-col, .sticky-assign-cell');
                            sCells.forEach(function(sc) {
                                var hoverBg = '#e9ecef';
                                if (sc.classList.contains('cell-dark-purple')) {
                                    hoverBg = '#c49bfb';
                                } else if (sc.classList.contains('cell-light-purple')) {
                                    hoverBg = '#ede9fe';
                                }
                                sc.style.setProperty('background-color', hoverBg, 'important');
                            });
                        });
                        row.addEventListener('mouseleave', function() {
                            var curEven = (Array.from(this.parentNode.children).indexOf(this) % 2 === 1);
                            var bg = curEven ? '#f2f4f6' : '#ffffff';
                            var sCells = this.querySelectorAll('.sticky-assign-col, .sticky-assign-cell');
                            sCells.forEach(function(sc) {
                                var cBg = bg;
                                if (sc.classList.contains('cell-dark-purple')) {
                                    cBg = '#d8b4fe';
                                } else if (sc.classList.contains('cell-light-purple')) {
                                    cBg = '#f3e8ff';
                                }
                                sc.style.setProperty('background-color', cBg, 'important');
                            });
                        });
                    }
                });
            });
        }

        window.addEventListener('DOMContentLoaded', applyStickyAssignColumns);
        window.addEventListener('load', applyStickyAssignColumns);
        window.addEventListener('resize', applyStickyAssignColumns);
        setTimeout(applyStickyAssignColumns, 200);
        setTimeout(applyStickyAssignColumns, 600);
    </script>
    <?php
        $__pag_pages = [
            'job_management.php','jobmgmt_ce.php','jobmgmt_le.php','jobmgmt_pag.php','jobmgmt_qc.php','jobmgmt_ap.php',
            'ce_assign_tm.php','le_assign_tm.php','pag_assign_tm.php','qc_assign_tm.php','qc_crx_assign_tm.php','ap_assign.php'
        ];
        if (in_array(basename($_SERVER['PHP_SELF'] ?? ''), $__pag_pages, true)):
    ?>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        if (document.querySelector('ul.pagination')) return;
        const tables = Array.from(document.querySelectorAll('.table-responsive table.table, table.table'));
        let targetTable = null;
        let maxRows = 0;
        tables.forEach(tbl => {
            const tb = tbl.querySelector('tbody');
            if (!tb) return;
            const rows = Array.from(tb.children).filter(tr => !(tr.children.length === 1 && tr.children[0].hasAttribute('colspan')));
            if (rows.length > maxRows) {
                maxRows = rows.length;
                targetTable = tbl;
            }
        });
        if (!targetTable || maxRows === 0) return;

        const tbody = targetTable.querySelector('tbody');
        const allRows = Array.from(tbody.children).filter(tr => !(tr.children.length === 1 && tr.children[0].hasAttribute('colspan')));
        const storageKey = 'tbl_pag_' + window.location.pathname + window.location.search;
        const sizeKey = 'tbl_pag_size_' + window.location.pathname;

        let pageSize = parseInt(sessionStorage.getItem(sizeKey) || '15', 10);
        if (![10, 15, 25, 50].includes(pageSize)) pageSize = 15;
        let currentPage = Math.max(1, parseInt(sessionStorage.getItem(storageKey) || '1', 10) || 1);

        const bar = document.createElement('div');
        bar.id = 'globalTablePaginationBar';
        bar.className = 'd-flex flex-wrap justify-content-between align-items-center gap-2 px-3 py-2 bg-white border-top';
        bar.style.fontSize = '0.82rem';

        const container = targetTable.closest('.table-container, .card, .table-responsive') || targetTable.parentNode;
        if (container.classList.contains('table-responsive')) {
            container.parentNode.insertBefore(bar, container.nextSibling);
        } else {
            container.appendChild(bar);
        }

        function renderPage(scrollTop) {
            const total = allRows.length;
            const totalPages = Math.max(1, Math.ceil(total / pageSize));
            if (currentPage > totalPages) currentPage = totalPages;
            if (currentPage < 1) currentPage = 1;
            sessionStorage.setItem(storageKey, String(currentPage));

            const startIdx = (currentPage - 1) * pageSize;
            const endIdx = Math.min(startIdx + pageSize, total);

            allRows.forEach((tr, idx) => {
                tr.style.display = (idx >= startIdx && idx < endIdx) ? '' : 'none';
            });

            let pageBtns = '';
            const maxBtns = 5;
            let pStart = Math.max(1, currentPage - 2);
            let pEnd = Math.min(totalPages, pStart + maxBtns - 1);
            if (pEnd - pStart + 1 < maxBtns) pStart = Math.max(1, pEnd - maxBtns + 1);

            for (let p = pStart; p <= pEnd; p++) {
                pageBtns += `<li class="page-item ${p === currentPage ? 'active' : ''}"><a class="page-link" href="javascript:void(0)" data-page="${p}">${p}</a></li>`;
            }

            bar.innerHTML = `
                <div class="d-flex align-items-center gap-2 text-muted">
                    <span>Showing <strong>${startIdx + 1}–${endIdx}</strong> of <strong>${total}</strong></span>
                    <select id="globalPageSizeSel" class="form-select form-select-sm" style="width:auto; font-size:0.78rem;">
                        <option value="10" ${pageSize===10?'selected':''}>10 / page</option>
                        <option value="15" ${pageSize===15?'selected':''}>15 / page</option>
                        <option value="25" ${pageSize===25?'selected':''}>25 / page</option>
                        <option value="50" ${pageSize===50?'selected':''}>50 / page</option>
                    </select>
                </div>
                <nav aria-label="Table pagination">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item ${currentPage <= 1 ? 'disabled' : ''}">
                            <a class="page-link" href="javascript:void(0)" data-page="${currentPage - 1}">Previous</a>
                        </li>
                        ${pageBtns}
                        <li class="page-item ${currentPage >= totalPages ? 'disabled' : ''}">
                            <a class="page-link" href="javascript:void(0)" data-page="${currentPage + 1}">Next</a>
                        </li>
                    </ul>
                </nav>
            `;

            bar.querySelectorAll('a.page-link[data-page]').forEach(a => {
                a.addEventListener('click', function() {
                    const p = parseInt(this.getAttribute('data-page'), 10);
                    if (!isNaN(p) && p >= 1 && p <= totalPages && p !== currentPage) {
                        currentPage = p;
                        renderPage(true);
                    }
                });
            });

            const sel = document.getElementById('globalPageSizeSel');
            if (sel) {
                sel.addEventListener('change', function() {
                    pageSize = parseInt(this.value, 10) || 15;
                    sessionStorage.setItem(sizeKey, String(pageSize));
                    currentPage = 1;
                    renderPage(true);
                });
            }

            if (scrollTop) {
                const resp = targetTable.closest('.table-responsive');
                if (resp) resp.scrollTop = 0;
            }
        }

        if (typeof window.exportTableToExcel === 'function') {
            const origExport = window.exportTableToExcel;
            window.exportTableToExcel = function() {
                allRows.forEach(tr => tr.style.display = '');
                try {
                    return origExport.apply(this, arguments);
                } finally {
                    renderPage(false);
                }
            };
        }

        renderPage(false);
    });
    </script>
    <?php endif; ?>
    <?php
        $__autofilter_pages = [
            'summary.php', 'production.php',
            'job_management.php', 'client_data.php', 'client_status.php', 'client_priority.php', 'tm_queries.php'
        ];
        if (in_array(basename($_SERVER['PHP_SELF'] ?? ''), $__autofilter_pages, true)):
    ?>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const filterForm = document.querySelector('form[method="get"], form[method="GET"]');
        if (!filterForm) return;
        const submitNow = () => filterForm.submit();
        const startInp = filterForm.querySelector('input[name="start_date"], input[name="from_date"]');
        const endInp = filterForm.querySelector('input[name="end_date"], input[name="to_date"]');

        filterForm.querySelectorAll('select').forEach(sel => {
            sel.addEventListener('change', submitNow);
        });
        if (window.jQuery) {
            window.jQuery(filterForm).find('select').on('select2:select select2:clear', submitNow);
        }

        filterForm.querySelectorAll('input[type="date"]').forEach(dt => {
            dt.addEventListener('change', function() {
                if (startInp && endInp && (this === startInp || this === endInp)) {
                    if (startInp.value && endInp.value) submitNow();
                    else if (!startInp.value && !endInp.value) submitNow();
                } else {
                    submitNow();
                }
            });
        });

        let searchTimer = null;
        filterForm.querySelectorAll('input[type="text"], input[type="search"]').forEach(txt => {
            txt.addEventListener('input', function() {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(submitNow, 450);
            });
        });
    });
    </script>
    <?php endif; ?>
    <?php include __DIR__ . '/../portal_popconfirm_toast.php'; ?>
    <script src="../includes/excel_activity_tracker.js" defer></script>
</body>
</html>
