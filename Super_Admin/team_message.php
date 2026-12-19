<?php
date_default_timezone_set('Asia/Kolkata');
require 'db.php';
if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
}

// Helper functions
function h($s) { 
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); 
}

function formatDate($d) {
    if (empty($d) || $d === '0000-00-00' || $d === '0000-00-00 00:00:00') return '—';
    return date('d-m-Y H:i', strtotime($d));
}

function redirect_with($params = []) {
    $base = 'team_message.php';
    if (!empty($params)) $base .= '?' . http_build_query($params);
    header("Location: $base");
    exit;
}

// Ensure message_views table exists
@$mysqli->query("CREATE TABLE IF NOT EXISTS `message_views` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `message_id` INT NOT NULL,
    `employee_id` INT NOT NULL,
    `viewed_at` DATETIME NOT NULL,
    UNIQUE KEY `uniq_msg_emp` (`message_id`, `employee_id`),
    INDEX `idx_msg` (`message_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// AJAX endpoint for Message Details + Viewed By list
if (isset($_GET['ajax']) && $_GET['ajax'] === 'view_message') {
    header('Content-Type: application/json; charset=utf-8');
    $mid = (int)($_GET['id'] ?? 0);
    if ($mid <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Invalid message ID']);
        exit;
    }

    $msgRow = null;
    $ms = $mysqli->prepare("SELECT message_id, team_id, team_name, message_text, message_date, status FROM message_master WHERE message_id = ? LIMIT 1");
    if ($ms) {
        $ms->bind_param('i', $mid);
        $ms->execute();
        $msgRow = $ms->get_result()->fetch_assoc();
        $ms->close();
    }
    if (!$msgRow) {
        echo json_encode(['ok' => false, 'error' => 'Message not found']);
        exit;
    }

    $viewers = [];
    $vs = @$mysqli->prepare("
        SELECT mv.employee_id, mv.viewed_at, em.employee_name, em.employee_username, tm.team_name
        FROM message_views mv
        LEFT JOIN employee_master em ON mv.employee_id = em.employee_id
        LEFT JOIN team_master tm ON em.team_id = tm.team_id
        WHERE mv.message_id = ?
        ORDER BY mv.viewed_at DESC
    ");
    if ($vs) {
        $vs->bind_param('i', $mid);
        $vs->execute();
        $vres = $vs->get_result();
        while ($vr = $vres->fetch_assoc()) {
            $viewers[] = [
                'employee_name' => $vr['employee_name'] ?: ('Employee #' . $vr['employee_id']),
                'employee_username' => $vr['employee_username'] ?? '',
                'team_name' => $vr['team_name'] ?? '',
                'viewed_at' => !empty($vr['viewed_at']) ? date('d-m-Y h:i A', strtotime($vr['viewed_at'])) : ''
            ];
        }
        $vs->close();
    }

    echo json_encode([
        'ok' => true,
        'message' => [
            'message_id' => (int)$msgRow['message_id'],
            'team_name' => $msgRow['team_name'] ?: 'All Company',
            'message_text' => $msgRow['message_text'],
            'message_date' => formatDate($msgRow['message_date']),
            'status' => $msgRow['status']
        ],
        'viewers' => $viewers
    ]);
    exit;
}

// Get all teams for dropdown
$teams_result = $mysqli->query("SELECT `team_id`, `team_name`, `status`, `created_date` FROM `team_master` WHERE `status` = 'Active' ORDER BY `team_name`");
$teams = [];
while($row = $teams_result->fetch_assoc()) {
    $teams[$row['team_id']] = $row;
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'send_message') {
        $team_id = trim($_POST['team_id'] ?? '');
        $message_text = trim($_POST['message_text'] ?? '');
        $message_date = $_POST['message_date'] ?? date('Y-m-d H:i:s');
        
        // Basic validation
        $errors = [];
        if (empty($team_id)) $errors[] = 'Team selection is required';
        if (empty($message_text)) $errors[] = 'Message text is required';
        if (strlen($message_text) > 500) $errors[] = 'Message must be 500 characters or less';
        
        if (!empty($errors)) {
            $_SESSION['form_data'] = [
                'team_id' => $team_id,
                'message_text' => $message_text,
                'message_date' => $message_date
            ];
            redirect_with(['msg' => implode(', ', $errors), 'type' => 'danger']);
        }
        
        // Get team name
        $team_name = 'All Company';
        if ($team_id !== 'all') {
            $team_name = $teams[$team_id]['team_name'] ?? 'Unknown Team';
        }
        
        // Insert message
        $stmt = $mysqli->prepare("INSERT INTO message_master (team_id, team_name, message_text, message_date, status) VALUES (?, ?, ?, ?, 'Active')");
        if ($stmt) {
            $stmt->bind_param("ssss", $team_id, $team_name, $message_text, $message_date);
            
            if ($stmt->execute()) {
                unset($_SESSION['form_data']);
                redirect_with(['msg' => "Message sent successfully to $team_name", 'type' => 'success']);
            } else {
                redirect_with(['msg' => 'Error sending message: ' . $stmt->error, 'type' => 'danger']);
            }
            $stmt->close();
        } else {
            redirect_with(['msg' => 'Database preparation error', 'type' => 'danger']);
        }
    }
    
    if ($action === 'delete_message') {
        $message_id = (int)($_POST['message_id'] ?? 0);
        
        if ($message_id > 0) {
            // Get message details for confirmation
            $res = $mysqli->prepare("SELECT team_name, message_text FROM message_master WHERE message_id = ?");
            if ($res) {
                $res->bind_param("i", $message_id);
                $res->execute();
                $res->bind_result($team_name, $message_text);
                $res->fetch();
                $res->close();
                
                // Delete message
                $del = $mysqli->prepare("DELETE FROM message_master WHERE message_id = ?");
                if ($del) {
                    $del->bind_param("i", $message_id);
                    $del->execute();
                    $del->close();
                    
                    redirect_with(['msg' => "Message to $team_name deleted successfully", 'type' => 'warning']);
                }
            }
        }
    }
    
    if ($action === 'toggle_status') {
        $message_id = (int)($_POST['message_id'] ?? 0);
        
        if ($message_id > 0) {
            $res = $mysqli->prepare("SELECT status, team_name FROM message_master WHERE message_id = ?");
            if ($res) {
                $res->bind_param("i", $message_id);
                $res->execute();
                $res->bind_result($current_status, $team_name);
                $res->fetch();
                $res->close();
                
                if ($team_name) {
                    $newStatus = ($current_status === 'Active') ? 'Archived' : 'Active';
                    
                    $upd = $mysqli->prepare("UPDATE message_master SET status = ? WHERE message_id = ?");
                    if ($upd) {
                        $upd->bind_param("si", $newStatus, $message_id);
                        $upd->execute();
                        $upd->close();
                        
                        redirect_with(['msg' => "Message status for $team_name changed to $newStatus", 'type' => 'info']);
                    }
                }
            }
        }
    }
    
    redirect_with();
}

// Get search and filter parameters
$q = trim($_GET['q'] ?? '');
$fteam = $_GET['team'] ?? '';
$fstatus = $_GET['status'] ?? '';
$fdate = $_GET['date'] ?? '';
$sort = $_GET['sort'] ?? 'message_date';
$dir = strtolower($_GET['dir'] ?? 'desc');

// Build query
$sql = "SELECT message_id, team_id, team_name, message_text, message_date, status, created_at FROM message_master";
$cond = [];
$params = [];
$types = '';

if ($q !== '') {
    $cond[] = "(team_name LIKE ? OR message_text LIKE ?)";
    $like = "%$q%";
    $params[] = $like;
    $params[] = $like;
    $types .= 'ss';
}

if ($fteam !== '') {
    if ($fteam === 'all') {
        $cond[] = "team_id = 'all'";
    } else {
        $cond[] = "team_id = ?";
        $params[] = $fteam;
        $types .= 's';
    }
}

if ($fstatus === 'Active' || $fstatus === 'Archived') {
    $cond[] = "status = ?";
    $params[] = $fstatus;
    $types .= 's';
}

if ($fdate !== '') {
    $cond[] = "DATE(message_date) = ?";
    $params[] = $fdate;
    $types .= 's';
}

if (!empty($cond)) {
    $sql .= " WHERE " . implode(" AND ", $cond);
}

$sql .= " ORDER BY $sort $dir";

// Execute query
if (!empty($types)) {
    $stmt = $mysqli->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $messages = $stmt->get_result();
    } else {
        $messages = false;
    }
} else {
    $messages = $mysqli->query($sql);
}

// If query fails, show empty result
if (!$messages) {
    $messages = false;
}

// Get form data from session if exists
$formData = $_SESSION['form_data'] ?? [];
unset($_SESSION['form_data']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Team &amp; Company Messages</title>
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

        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .main-content { margin-top: 70px;
            padding: 20px;
            max-width: 1600px;
            margin: 0 auto;
        }
        .table th {
            background-color: var(--ash, #6c757d) !important;
            color: white;
            border: none;
        }
        .table td {
            vertical-align: middle;
        }
        .card {
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            border: 1px solid rgba(0, 0, 0, 0.125);
        }
        .btn-group-sm > .btn {
            padding: 0.25rem 0.5rem;
        }
        .message-cell {
            max-width: 300px;
            word-wrap: break-word;
        }
        .status-badge {
            font-size: 0.75em;
        }
        .team-chip {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 3px 10px 3px 4px;
            border-radius: 9999px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            max-width: 190px;
            transition: transform 0.16s ease, box-shadow 0.16s ease;
        }
        .team-chip:hover {
            transform: translateY(-1px);
            box-shadow: 0 3px 8px rgba(15, 23, 42, 0.07);
        }
        .team-chip.is-all {
            background: #eef2ff;
            border-color: #c7d2fe;
        }
        .team-avatar-dot {
            width: 22px;
            height: 22px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.68rem;
            font-weight: 700;
            flex-shrink: 0;
            text-transform: uppercase;
            border: 1px solid transparent;
        }
        .team-avatar-dot.tone-slate { background: #e2e8f0; color: #334155; border-color: #cbd5e1; }
        .team-avatar-dot.tone-blue { background: #dbeafe; color: #1d4ed8; border-color: #bfdbfe; }
        .team-avatar-dot.tone-emerald { background: #d1fae5; color: #047857; border-color: #a7f3d0; }
        .team-avatar-dot.tone-indigo { background: #e0e7ff; color: #4338ca; border-color: #c7d2fe; }
        .team-avatar-dot.tone-amber { background: #fef3c7; color: #b45309; border-color: #fde68a; }
        .team-avatar-dot.tone-teal { background: #ccfbf1; color: #0f766e; border-color: #99f6e4; }
        .team-avatar-dot.is-all {
            background: #4f46e5;
            color: #ffffff;
            border-color: #4338ca;
        }
        .team-name-label {
            font-size: 0.76rem;
            font-weight: 600;
            color: #0f172a;
            line-height: 1.25;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .team-chip.is-all .team-name-label {
            color: #3730a3;
        }
        .char-count {
            font-size: 0.875em;
        }
    </style>
</head>
<body>
    <?php if (file_exists('header.php')) require 'header.php'; ?>
    
    <div class="main-content">
        <?php if (!empty($_GET['msg'])): ?>
        <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show" role="alert">
            <?= h($_GET['msg']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <!-- Header -->
        <div class="page-title-container">
            <h4 class="mb-0 text-white"><i class="fas fa-comments me-2"></i>Team &amp; Company Messages</h4>
            <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#messageModal">
                <i class="fas fa-plus me-1"></i> New Message
            </button>
        </div>

        <?php
            $total_messages = 0;
            $active_messages = 0;
            $archived_messages = 0;
            $team_counts = [];
            if ($messages && $messages->num_rows > 0) {
                while ($srow = $messages->fetch_assoc()) {
                    $total_messages++;
                    if ($srow['status'] === 'Active') $active_messages++;
                    if ($srow['status'] === 'Archived') $archived_messages++;
                    $team_counts[$srow['team_name']] = ($team_counts[$srow['team_name']] ?? 0) + 1;
                }
                $messages->data_seek(0);
            }
            $unique_teams = count($team_counts);
        ?>
        <!-- Summary KPI Cards -->
        <style>
            .msg-kpi-grid {
                display: grid;
                grid-template-columns: repeat(4, minmax(0, 1fr));
                gap: 16px;
                margin-bottom: 18px;
            }
            @media (max-width: 992px) {
                .msg-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            }
            @media (max-width: 576px) {
                .msg-kpi-grid { grid-template-columns: 1fr; }
            }
            html body .sys-kpi-card.kpi-blue { background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important; }
            html body .sys-kpi-card.kpi-cyan { background: linear-gradient(135deg, #ecfeff 0%, #cffafe 100%) !important; border-left: 4px solid #0891b2 !important; }
            html body .sys-kpi-card.kpi-cyan .sys-kpi-icon { background: #0891b2 !important; color: #ffffff !important; }
            html body .sys-kpi-card.kpi-cyan .sys-kpi-sub { color: #0e7490 !important; }
            html body .sys-kpi-card.kpi-emerald { background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important; }
            html body .sys-kpi-card.kpi-amber { background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important; }
            html body .sys-kpi-card .sys-kpi-label { color: #64748b !important; }
            html body .sys-kpi-card .sys-kpi-value { color: #0f172a !important; }
        </style>
        <div class="msg-kpi-grid">
            <div class="sys-kpi-card kpi-blue">
                <div class="sys-kpi-icon">
                    <i class="fas fa-envelope"></i>
                </div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Total Messages</div>
                    <div class="sys-kpi-value"><?= $total_messages ?></div>
                    <div class="sys-kpi-sub">All sent messages</div>
                </div>
            </div>
            <div class="sys-kpi-card kpi-cyan">
                <div class="sys-kpi-icon">
                    <i class="fas fa-users"></i>
                </div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Teams</div>
                    <div class="sys-kpi-value"><?= $unique_teams ?></div>
                    <div class="sys-kpi-sub">Teams messaged</div>
                </div>
            </div>
            <div class="sys-kpi-card kpi-emerald">
                <div class="sys-kpi-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Active</div>
                    <div class="sys-kpi-value"><?= $active_messages ?></div>
                    <div class="sys-kpi-sub">Visible on dashboards</div>
                </div>
            </div>
            <div class="sys-kpi-card kpi-amber">
                <div class="sys-kpi-icon">
                    <i class="fas fa-archive"></i>
                </div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Archived</div>
                    <div class="sys-kpi-value"><?= $archived_messages ?></div>
                    <div class="sys-kpi-sub">Hidden from dashboards</div>
                </div>
            </div>
        </div>

        <!-- Search and Filter Form -->
        <div class="card mb-4">
            <div class="card-body py-3">
                <form method="get" class="row g-2 align-items-center">
                    <div class="col-md-2">
                        <input type="text" name="q" class="form-control form-control-sm" 
                               placeholder="Search messages..." value="<?= h($q) ?>">
                    </div>
                    <div class="col-md-2">
                        <select name="team" class="form-select form-select-sm">
                            <option value="">All Teams</option>
                            <option value="all" <?= $fteam === 'all' ? 'selected' : '' ?>>All Company</option>
                            <?php foreach($teams as $team_id => $team): ?>
                                <option value="<?= h($team_id) ?>" <?= $fteam === $team_id ? 'selected' : '' ?>>
                                    <?= h($team['team_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <input type="date" name="date" class="form-control form-control-sm" value="<?= h($fdate) ?>">
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select form-select-sm">
                            <option value="">All Status</option>
                            <option value="Active" <?= $fstatus === 'Active' ? 'selected' : '' ?>>Active</option>
                            <option value="Archived" <?= $fstatus === 'Archived' ? 'selected' : '' ?>>Archived</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="sort" class="form-select form-select-sm">
                            <option value="message_date" <?= $sort === 'message_date' ? 'selected' : '' ?>>Sort by Date</option>
                            <option value="team_name" <?= $sort === 'team_name' ? 'selected' : '' ?>>Sort by Team</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-center gap-2">
                        <button type="submit" class="btn btn-primary btn-sm text-nowrap">
                            <i class="fas fa-filter me-1"></i> Apply Filters
                        </button>
                        <a href="team_message.php" class="btn btn-outline-secondary btn-sm text-nowrap">
                            <i class="fas fa-undo me-1"></i> Reset
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Messages Table -->
        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th width="60">S.No</th>
                                <th width="185">Team</th>
                                <th>Message</th>
                                <th class="col-datetime">Date & Time</th>
                                <th width="100">Status</th>
                                <th width="150" class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if($messages && $messages->num_rows > 0): ?>
                                <?php $sno = 1; while($row = $messages->fetch_assoc()): ?>
                                <?php
                                    $tName = trim((string)($row['team_name'] ?? ''));
                                    $isAllCompany = (strcasecmp($tName, 'All Company') === 0 || ($row['team_id'] ?? '') === 'all');
                                    $tInitial = $tName !== '' ? strtoupper(substr($tName, 0, 1)) : '?';
                                ?>
                                <tr>
                                    <td class="fw-bold"><?= $sno++ ?></td>
                                    <td>
                                        <span class="team-chip <?= $isAllCompany ? 'is-all' : '' ?>">
                                            <span class="team-avatar-dot <?= $isAllCompany ? 'is-all' : getTeamToneClass($tName) ?>">
                                                <?php if ($isAllCompany): ?>
                                                    <i class="fas fa-users" style="font-size: 0.6rem;"></i>
                                                <?php else: ?>
                                                    <?= h($tInitial) ?>
                                                <?php endif; ?>
                                            </span>
                                            <span class="team-name-label"><?= h($tName) ?></span>
                                        </span>
                                    </td>
                                    <td class="message-cell">
                                        <div class="fw-semibold"><?= h(truncateMessage($row['message_text'])) ?></div>
                                    </td>
                                    <td>
                                        <small class="text-muted"><?= h(formatDate($row['message_date'])) ?></small>
                                    </td>
                                    <td>
                                        <form method="post" style="display:inline;">
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="message_id" value="<?= (int)$row['message_id'] ?>">
                                            <button type="submit" class="btn btn-sm <?= $row['status'] === 'Active' ? 'btn-success' : 'btn-secondary' ?> status-badge">
                                                <?= h($row['status']) ?>
                                            </button>
                                        </form>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm" role="group">
                                            <button class="btn btn-info" onclick="viewMessage(<?= (int)$row['message_id'] ?>)" 
                                                    data-bs-toggle="modal" data-bs-target="#viewMessageModal" title="View Message">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <form method="post" style="display:inline;" 
                                                  onsubmit="return confirm('Are you sure you want to delete this message?')">
                                                <input type="hidden" name="action" value="delete_message">
                                                <input type="hidden" name="message_id" value="<?= (int)$row['message_id'] ?>">
                                                <button type="submit" class="btn btn-danger" title="Delete Message">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center py-5">
                                        <div class="text-muted">
                                            <i class="fas fa-comments fa-3x mb-3"></i>
                                            <h5>No messages found</h5>
                                            <p class="mb-0 mb-0 text-white-50 small">Get started by sending your first message.</p>
                                            <button class="btn btn-primary mt-2" data-bs-toggle="modal" data-bs-target="#messageModal">
                                                <i class="fas fa-plus me-1"></i> New Message
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Message Modal -->
    <div class="modal fade" id="messageModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-paper-plane me-2"></i>Send New Message</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" id="messageForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="send_message">
                        <div class="mb-3">
                            <label for="teamSelect" class="form-label">Select Team <span class="text-danger">*</span></label>
                            <select class="form-select" id="teamSelect" name="team_id" required>
                                <option value="">Choose Team...</option>
                                <option value="all" <?= ($formData['team_id'] ?? '') === 'all' ? 'selected' : '' ?>>All Company</option>
                                <?php foreach($teams as $team_id => $team): ?>
                                    <option value="<?= h($team_id) ?>" 
                                        <?= ($formData['team_id'] ?? '') === $team_id ? 'selected' : '' ?>>
                                        <?= h($team['team_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="messageText" class="form-label">Message <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="messageText" name="message_text" rows="5" 
                                      placeholder="Enter your message here..." required maxlength="500"><?= h($formData['message_text'] ?? '') ?></textarea>
                            <div class="form-text char-count">
                                <span id="charCount">0</span>/500 characters
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="messageDate" class="form-label">Schedule Date & Time</label>
                            <input type="datetime-local" class="form-control" id="messageDate" name="message_date" 
                                   value="<?= h($formData['message_date'] ?? date('Y-m-d\TH:i')) ?>">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-paper-plane me-1"></i> Send Message
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- View Message Modal -->
    <div class="modal fade" id="viewMessageModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-eye me-2"></i>Message Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="viewMessageContent">
                    <!-- Content will be loaded via JavaScript -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Auto-dismiss alerts after 5 seconds
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    if (alert.isConnected) {
                        const bsAlert = new bootstrap.Alert(alert);
                        bsAlert.close();
                    }
                }, 5000);
            });

            // Message character count
            const messageText = document.getElementById('messageText');
            const charCount = document.getElementById('charCount');
            
            if (messageText && charCount) {
                charCount.textContent = messageText.value.length;
                messageText.addEventListener('input', function() {
                    charCount.textContent = this.value.length;
                });
            }

            const newMsgModal = document.getElementById('messageModal');
            const msgDateInput = document.getElementById('messageDate');
            if (newMsgModal && msgDateInput) {
                newMsgModal.addEventListener('show.bs.modal', function() {
                    const now = new Date();
                    const pad = n => String(n).padStart(2, '0');
                    const localVal = now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate()) +
                                     'T' + pad(now.getHours()) + ':' + pad(now.getMinutes());
                    msgDateInput.value = localVal;
                });
            }
        });

        function escapeHtml(str) {
            return String(str || '').replace(/[&<>"']/g, function(m) {
                return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[m];
            });
        }

        function viewMessage(messageId) {
            const body = document.getElementById('viewMessageContent');
            if (!body) return;
            body.innerHTML = '<div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin me-2"></i>Loading details...</div>';

            fetch('team_message.php?ajax=view_message&id=' + encodeURIComponent(messageId))
                .then(r => r.json())
                .then(data => {
                    if (!data.ok || !data.message) {
                        body.innerHTML = '<div class="alert alert-danger mb-0">' + escapeHtml(data.error || 'Failed to load message.') + '</div>';
                        return;
                    }
                    const m = data.message;
                    const viewers = data.viewers || [];
                    const statusBadge = m.status === 'Active'
                        ? '<span class="badge bg-success">Active</span>'
                        : '<span class="badge bg-secondary">' + escapeHtml(m.status) + '</span>';

                    let html = `
                        <div class="mb-3 p-3 bg-light border rounded">
                            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                                <div>
                                    <span class="badge bg-primary me-1">${escapeHtml(m.team_name)}</span>
                                    ${statusBadge}
                                </div>
                                <small class="text-muted"><i class="far fa-clock me-1"></i>${escapeHtml(m.message_date)}</small>
                            </div>
                            <div class="text-dark" style="white-space: pre-wrap;">${escapeHtml(m.message_text)}</div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="mb-0 fw-semibold"><i class="fas fa-users text-primary me-1"></i>Viewed By</h6>
                            <span class="badge bg-info text-dark">${viewers.length}</span>
                        </div>
                    `;

                    if (viewers.length === 0) {
                        html += '<p class="text-muted small mb-0">No one has viewed this message yet.</p>';
                    } else {
                        html += '<div class="list-group list-group-flush" style="max-height: 240px; overflow-y: auto;">';
                        viewers.forEach(v => {
                            html += `
                                <div class="list-group-item px-0 py-2 d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong>${escapeHtml(v.employee_name)}</strong>
                                        ${v.employee_username ? '<small class="text-muted ms-1">(' + escapeHtml(v.employee_username) + ')</small>' : ''}
                                        ${v.team_name ? '<span class="badge bg-light text-dark border ms-1">' + escapeHtml(v.team_name) + '</span>' : ''}
                                    </div>
                                    <small class="text-muted">${escapeHtml(v.viewed_at)}</small>
                                </div>
                            `;
                        });
                        html += '</div>';
                    }
                    body.innerHTML = html;
                })
                .catch(() => {
                    body.innerHTML = '<div class="alert alert-danger mb-0">Error loading message details.</div>';
                });
        }

        function truncateMessage(message, length = 80) {
            return message.length > length ? message.substring(0, length) + '...' : message;
        }
    </script>
</body>
</html>

<?php
// PHP helper functions
function getTeamToneClass($teamName) {
    $tones = ['tone-slate', 'tone-blue', 'tone-emerald', 'tone-indigo', 'tone-amber', 'tone-teal'];
    $index = abs(crc32(strtolower(trim((string)$teamName)))) % count($tones);
    return $tones[$index];
}

function truncateMessage($message, $length = 80) {
    return strlen($message) > $length ? substr($message, 0, $length) . '...' : $message;
}
?>