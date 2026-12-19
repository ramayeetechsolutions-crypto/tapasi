<?php
// dashboard.php - Compact Client Dashboard
require 'db.php';

// Start output buffering to prevent header errors
ob_start();

if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
}

$pageTitle = "Sales Dashboard";
$currentPage = "dashboard";

// Get current user
$current_user = $_SESSION['username'] ?? '';

// TOTAL CLIENTS & STATUS COUNTS (Dynamic and accurate directly from client_master)
$total_clients = 0;
$active_clients = 0;
$passive_clients = 0;
$inactive_clients = 0;

$status_res = $mysqli->query("SELECT status, COUNT(*) as total FROM client_master GROUP BY status");
if ($status_res) {
    while ($row = $status_res->fetch_assoc()) {
        $st = ucfirst(strtolower(trim((string)($row['status'] ?? ''))));
        $cnt = (int)($row['total'] ?? 0);
        $total_clients += $cnt;
        if ($st === 'Passive') {
            $passive_clients += $cnt;
        } elseif ($st === 'Inactive') {
            $inactive_clients += $cnt;
        } else {
            // Default Active or empty to Active
            $active_clients += $cnt;
        }
    }
}

// Calculate percentages accurately
$active_percentage = $total_clients > 0 ? round(($active_clients / $total_clients) * 100, 1) : 0;
$passive_percentage = $total_clients > 0 ? round(($passive_clients / $total_clients) * 100, 1) : 0;
$inactive_percentage = $total_clients > 0 ? round(($inactive_clients / $total_clients) * 100, 1) : 0;

// Flush output buffer
ob_end_flush();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Ash Page Header Banner (Matching Navbar Color) */
        .page-title-container {
            background: var(--ash, #6c757d);
            color: white;
            padding: 12px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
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
            --success-color: #4cc9f0;
            --warning-color: #f8961e;
            --danger-color: #f94144;
            --border-radius: 8px;
            --box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
        }

        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 14px;
            padding: 10px;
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
        }

        .stat-label {
            font-size: 0.85rem;
            color: #6c757d;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 10px;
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

        /* Quick Actions */
        .quick-actions {
            background: white;
            border-radius: var(--border-radius);
            padding: 15px;
            box-shadow: var(--box-shadow);
            margin-top: 20px;
        }

        .quick-actions h6 {
            margin: 0 0 15px 0;
            font-weight: 600;
            color: #495057;
            font-size: 0.9rem;
            border-bottom: 1px solid #eef2f7;
            padding-bottom: 10px;
        }

        .quick-action-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            flex-direction: column;
            padding: 10px;
            border-radius: 6px;
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            transition: all 0.2s;
            text-decoration: none;
            color: #495057;
            height: 100%;
        }

        .quick-action-btn:hover {
            background: var(--primary-color);
            color: white;
            transform: translateY(-2px);
            border-color: var(--primary-color);
        }

        .quick-action-icon {
            font-size: 1.2rem;
            margin-bottom: 8px;
        }

        .quick-action-label {
            font-size: 0.75rem;
            font-weight: 500;
            text-align: center;
        }

        /* Responsive */
        @media (max-width: 768px) {
            body {
                padding: 8px;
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

        /* Dashboard Cards: White background + colored left border + rounded-square icon (matching Team Lead dashboard) */
        html body.sales-module .stat-card.total,
        html body.sales-module .stat-card.active,
        html body.sales-module .stat-card.passive,
        html body.sales-module .stat-card.inactive {
            background: #ffffff !important;
            background-color: #ffffff !important;
            border: none !important;
            border-radius: 12px !important;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.06) !important;
        }
        html body.sales-module .stat-card.total { border-left: 4px solid #4361ee !important; }
        html body.sales-module .stat-card.active { border-left: 4px solid #10b981 !important; }
        html body.sales-module .stat-card.passive { border-left: 4px solid #f59e0b !important; }
        html body.sales-module .stat-card.inactive { border-left: 4px solid #ef4444 !important; }

        html body.sales-module .stat-card.total .stat-number,
        html body.sales-module .stat-card.active .stat-number,
        html body.sales-module .stat-card.passive .stat-number,
        html body.sales-module .stat-card.inactive .stat-number {
            color: #212529 !important;
        }
        html body.sales-module .stat-card.total .stat-label,
        html body.sales-module .stat-card.active .stat-label,
        html body.sales-module .stat-card.passive .stat-label,
        html body.sales-module .stat-card.inactive .stat-label {
            color: #6c757d !important;
            font-weight: 700 !important;
        }
        html body.sales-module .stat-card.total .stat-percentage,
        html body.sales-module .stat-card.active .stat-percentage,
        html body.sales-module .stat-card.passive .stat-percentage,
        html body.sales-module .stat-card.inactive .stat-percentage {
            font-weight: 700 !important;
        }
        html body.sales-module .stat-card.total .stat-percentage.total { color: #4361ee !important; }
        html body.sales-module .stat-card.active .stat-percentage.active { color: #059669 !important; }
        html body.sales-module .stat-card.passive .stat-percentage.passive { color: #d97706 !important; }
        html body.sales-module .stat-card.inactive .stat-percentage.inactive { color: #dc2626 !important; }

        html body.sales-module .stat-card.total .stat-icon,
        html body.sales-module .stat-card.active .stat-icon,
        html body.sales-module .stat-card.passive .stat-icon,
        html body.sales-module .stat-card.inactive .stat-icon {
            width: 48px !important;
            min-width: 48px !important;
            max-width: 48px !important;
            height: 48px !important;
            min-height: 48px !important;
            max-height: 48px !important;
            flex: 0 0 48px !important;
            align-self: center !important;
            padding: 0 !important;
            margin: 0 !important;
            border-radius: 12px !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            font-size: 1.2rem !important;
            opacity: 1 !important;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.1) !important;
        }
        html body.sales-module .stat-card.total .stat-icon { background: linear-gradient(135deg, #4361ee, #3f37c9) !important; }
        html body.sales-module .stat-card.active .stat-icon { background: linear-gradient(135deg, #10b981, #059669) !important; }
        html body.sales-module .stat-card.passive .stat-icon { background: linear-gradient(135deg, #f59e0b, #d97706) !important; }
        html body.sales-module .stat-card.inactive .stat-icon { background: linear-gradient(135deg, #ef4444, #dc2626) !important; }

        html body.sales-module .stat-card.total .stat-icon i,
        html body.sales-module .stat-card.active .stat-icon i,
        html body.sales-module .stat-card.passive .stat-icon i,
        html body.sales-module .stat-card.inactive .stat-icon i {
            color: #ffffff !important;
            font-size: 1.2rem !important;
        }
    </style>
</head>
<body>
    <?php 
    include 'header.php'; 
    $current_user = !empty($displayName) ? $displayName : $current_user;
    ?>
    
    <!-- Dashboard -->
    <div class="container-fluid px-0">
    <?php require_once __DIR__ . '/../includes/celebration_wish_banner.php'; tapasi_render_celebration_wish_banner($mysqli); ?>
    <?php require_once __DIR__ . '/../includes/team_message_banner.php'; tapasi_render_team_message_banner($mysqli); ?>
        <!-- Header -->
        <div class="page-title-container">
            <div>
                <h1 class="dashboard-title mb-0 text-white"><i class="fas fa-chart-line me-2"></i>Client Dashboard</h1>
                <p class="dashboard-subtitle mb-0 text-white-50 small">
                    Welcome, <strong><?= htmlspecialchars($current_user) ?></strong> • 
                    <?= date('M j, Y') ?>
                </p>
            </div>
            <div class="user-badge">
                <i class="fas fa-user-circle me-1"></i><?= htmlspecialchars($current_user) ?>
            </div>
        </div>

        <!-- Stats Cards - Main Focus -->
        <div class="row">
            <!-- Total Clients -->
            <div class="col-md-3">
                <div class="stat-card total">
                    <div class="stat-icon text-primary">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-number"><?= number_format($total_clients) ?></div>
                    <div class="stat-label">Total Clients</div>
                    <div class="stat-percentage total">100% of total</div>
                    <div class="progress">
                        <div class="progress-bar bg-primary" style="width: 100%"></div>
                    </div>
                </div>
            </div>
            
            <!-- Active Clients -->
            <div class="col-md-3">
                <div class="stat-card active">
                    <div class="stat-icon text-success">
                        <i class="fas fa-user-check"></i>
                    </div>
                    <div class="stat-number"><?= number_format($active_clients) ?></div>
                    <div class="stat-label">Active Clients</div>
                    <div class="stat-percentage active"><?= $active_percentage ?>% of total</div>
                    <div class="progress">
                        <div class="progress-bar bg-success" style="width: <?= $active_percentage ?>%"></div>
                    </div>
                </div>
            </div>
            
            <!-- Passive Clients -->
            <div class="col-md-3">
                <div class="stat-card passive">
                    <div class="stat-icon text-warning">
                        <i class="fas fa-user-clock"></i>
                    </div>
                    <div class="stat-number"><?= number_format($passive_clients) ?></div>
                    <div class="stat-label">Passive Clients</div>
                    <div class="stat-percentage passive"><?= $passive_percentage ?>% of total</div>
                    <div class="progress">
                        <div class="progress-bar bg-warning" style="width: <?= $passive_percentage ?>%"></div>
                    </div>
                </div>
            </div>
            
            <!-- Inactive Clients -->
            <div class="col-md-3">
                <div class="stat-card inactive">
                    <div class="stat-icon text-danger">
                        <i class="fas fa-user-times"></i>
                    </div>
                    <div class="stat-number"><?= number_format($inactive_clients) ?></div>
                    <div class="stat-label">Inactive Clients</div>
                    <div class="stat-percentage inactive"><?= $inactive_percentage ?>% of total</div>
                    <div class="progress">
                        <div class="progress-bar bg-danger" style="width: <?= $inactive_percentage ?>%"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Summary Row -->
        <!--div class="row mt-2">
            <div class="col-12">
                <div class="quick-actions">
                    <h6><i class="fas fa-chart-pie me-2"></i>Client Distribution Summary</h6>
                    <div class="row text-center">
                        <div class="col-md-3 border-end">
                            <small class="text-muted d-block" style="font-size: 0.75rem;">Total Clients</small>
                            <strong class="text-primary" style="font-size: 1.2rem;"><?= number_format($total_clients) ?></strong>
                        </div>
                        <div class="col-md-3 border-end">
                            <small class="text-muted d-block" style="font-size: 0.75rem;">Active Clients</small>
                            <strong class="text-success" style="font-size: 1.2rem;"><?= number_format($active_clients) ?> (<?= $active_percentage ?>%)</strong>
                        </div>
                        <div class="col-md-3 border-end">
                            <small class="text-muted d-block" style="font-size: 0.75rem;">Passive Clients</small>
                            <strong class="text-warning" style="font-size: 1.2rem;"><?= number_format($passive_clients) ?> (<?= $passive_percentage ?>%)</strong>
                        </div>
                        <div class="col-md-3">
                            <small class="text-muted d-block" style="font-size: 0.75rem;">Inactive Clients</small>
                            <strong class="text-danger" style="font-size: 1.2rem;"><?= number_format($inactive_clients) ?> (<?= $inactive_percentage ?>%)</strong>
                        </div>
                    </div>
                </div>
            </div>
        </div-->

        <!-- Quick Actions Row -->
        <!--div class="row mt-3">
            <div class="col-12">
                <div class="quick-actions">
                    <h6><i class="fas fa-bolt me-2"></i>Quick Actions</h6>
                    <div class="row g-2">
                        <div class="col-md-3 col-6">
                            <a href="client_master.php?mode=add" class="quick-action-btn">
                                <div class="quick-action-icon text-primary">
                                    <i class="fas fa-plus"></i>
                                </div>
                                <div class="quick-action-label">Add Client</div>
                            </a>
                        </div>
                        <div class="col-md-3 col-6">
                            <a href="client_master.php" class="quick-action-btn">
                                <div class="quick-action-icon text-success">
                                    <i class="fas fa-list"></i>
                                </div>
                                <div class="quick-action-label">All Clients</div>
                            </a>
                        </div>
                        <div class="col-md-3 col-6">
                            <a href="client_master.php?status=Active" class="quick-action-btn">
                                <div class="quick-action-icon text-info">
                                    <i class="fas fa-user-check"></i>
                                </div>
                                <div class="quick-action-label">View Active</div>
                            </a>
                        </div>
                        <div class="col-md-3 col-6">
                            <a href="client_master.php?status=Inactive" class="quick-action-btn">
                                <div class="quick-action-icon text-danger">
                                    <i class="fas fa-user-times"></i>
                                </div>
                                <div class="quick-action-label">View Inactive</div>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div-->
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Add hover effects
            document.querySelectorAll('.stat-card').forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-3px)';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });
        });
    </script>
</body>
</html>