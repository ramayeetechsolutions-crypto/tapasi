<?php
// IT/dashboard.php - Client Dashboard
require 'db.php';

if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
}

// Session guard for IT
if (!isset($_SESSION['itname']) && !isset($_SESSION['infoname']) && !isset($_SESSION['uid'])) { 
    header("Location: ../index.php"); 
    exit; 
}

$pageTitle = "IT Dashboard";
$currentPage = "dashboard.php";

// Current user
$current_user = $_SESSION['username'] ?? 'User';

include 'header.php';
$current_user = !empty($displayName) ? $displayName : ($current_user ?? 'User');
?>

<style>
        /* Ash Page Header Banner (Matching Navbar Color) */
        .page-title-container {
            background: var(--ash, #6c757d);
            color: white;
            padding: 12px 20px;
            border-radius: 12px;
            margin-bottom: 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            flex-wrap: wrap;
            gap: 15px;
        }

        .page-title-container h1,
        .page-title-container h2,
        .page-title-container h3,
        .page-title-container h4,
        .page-title-container h5,
        .page-title-container h6 {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 600;
            color: white;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .page-title-container p {
            color: rgba(255, 255, 255, 0.85);
            margin: 0;
        }

        .page-title-container i {
            color: white;
        }

    :root {
        --primary-color: #4361ee;
        --secondary-color: #3f37c9;
        --success-color: #198754;
        --warning-color: #f8961e;
        --danger-color: #f94144;
        --border-radius: 8px;
        --box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
    }

    body {
        background-color: #f8f9fa;
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        font-size: 14px;
    }

    .dashboard-container {
        padding: 0 20px 30px 20px;
        width: 100%;
    }

    /* Compact Header */
    .dashboard-header {
        margin-bottom: 20px;
    }

    .dashboard-title {
        font-size: 1.5rem;
        font-weight: 600;
        margin: 0;
        color: var(--primary-color);
    }

    .dashboard-subtitle {
        color: #6c757d;
        font-size: 0.85rem;
        margin: 5px 0 0 0;
    }

    .user-badge {
        background: #e9ecef;
        padding: 5px 12px;
        border-radius: 20px;
        font-size: 0.85rem;
        color: #495057;
    }

    /* Stat Cards */
    .stat-card {
        background: white;
        border-radius: var(--border-radius);
        padding: 20px;
        margin-bottom: 20px;
        box-shadow: var(--box-shadow);
        transition: all 0.2s;
        height: 100%;
        border-left: 4px solid;
        position: relative;
        overflow: hidden;
    }

    .stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    }

    .stat-card.total { border-left-color: var(--primary-color); }
    .stat-card.active { border-left-color: var(--success-color); }
    .stat-card.passive { border-left-color: var(--warning-color); }
    .stat-card.inactive { border-left-color: var(--danger-color); }

    .stat-icon {
        font-size: 2rem;
        margin-bottom: 10px;
        opacity: 0.8;
    }

    .stat-number {
        font-size: 2.5rem;
        font-weight: 700;
        line-height: 1;
        margin-bottom: 5px;
        color: #212529;
    }

    .stat-label {
        font-size: 0.85rem;
        color: #6c757d;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-bottom: 10px;
        font-weight: 600;
    }

    .stat-percentage {
        font-size: 0.85rem;
        font-weight: 600;
        margin-bottom: 10px;
    }

    .stat-percentage.total { color: var(--primary-color); }
    .stat-percentage.active { color: var(--success-color); }
    .stat-percentage.passive { color: var(--warning-color); }
    .stat-percentage.inactive { color: var(--danger-color); }

    /* Progress Bars */
    .progress {
        height: 6px;
        border-radius: 3px;
        background-color: #e9ecef;
        margin-top: 5px;
    }

    .progress-bar {
        border-radius: 3px;
    }

    @media (max-width: 768px) {
        .dashboard-container {
            padding: 0 10px 20px 10px;
        }
        .dashboard-title {
            font-size: 1.3rem;
        }
        .stat-number {
            font-size: 2rem;
        }
        .stat-icon {
            font-size: 1.8rem;
        }
    }
</style>

<div class="dashboard-container">
    <div class="container-fluid px-0">
    <?php require_once __DIR__ . '/../includes/celebration_wish_banner.php'; tapasi_render_celebration_wish_banner($mysqli); ?>
    <?php require_once __DIR__ . '/../includes/team_message_banner.php'; tapasi_render_team_message_banner($mysqli); ?>
        <!-- Header -->
        <div class="page-title-container">
            <div>
                <h1 class="dashboard-title mb-0 text-white"><i class="fas fa-home me-2"></i>Welcome</h1>
                <p class="dashboard-subtitle mb-0 text-white-50 small">
                    Welcome, <strong><?= htmlspecialchars($current_user) ?></strong> • 
                    <?= date('M j, Y') ?>
                </p>
            </div>
            <div class="user-badge">
                <i class="fas fa-user-circle me-1"></i><?= htmlspecialchars($current_user) ?>
            </div>
        </div>

        <!-- Welcome Information -->
        <div class="card border-0 shadow mt-4 overflow-hidden" style="border-radius: 16px; background: linear-gradient(135deg, #4361ee 0%, #3a0ca3 55%, #7209b7 100%); color: #ffffff; position: relative;">
            <div style="position: absolute; top: -40px; right: -40px; width: 180px; height: 180px; border-radius: 50%; background: rgba(255, 255, 255, 0.08); pointer-events: none;"></div>
            <div style="position: absolute; bottom: -55px; right: 90px; width: 130px; height: 130px; border-radius: 50%; background: rgba(76, 201, 240, 0.14); pointer-events: none;"></div>
            <div class="card-body p-4 p-md-5 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3" style="position: relative; z-index: 1;">
                <div class="d-flex align-items-center gap-3">
                    <div class="d-flex align-items-center justify-content-center flex-shrink-0" style="width: 56px; height: 56px; border-radius: 14px; background: rgba(255, 255, 255, 0.18); backdrop-filter: blur(6px); font-size: 1.5rem; color: #ffd166;">
                        <i class="fas fa-hand-sparkles"></i>
                    </div>
                    <div>
                        <h4 class="fw-bold mb-1 text-white">Welcome, <?= htmlspecialchars($current_user) ?>!</h4>
                        <p class="mb-0" style="color: rgba(255, 255, 255, 0.88); font-size: 0.95rem;">
                            You are logged in to the <strong>IT Portal</strong>. Use the navigation menu above to access your account, employee details, system tools, and reports.
                        </p>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                    <span class="badge px-3 py-2" style="background: rgba(255, 255, 255, 0.18); color: #ffffff; border-radius: 999px; font-weight: 500; font-size: 0.85rem;">
                        <i class="fas fa-calendar-alt me-1 text-warning"></i> <?= date('l, M j, Y') ?>
                    </span>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
