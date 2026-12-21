
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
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
    $base = 'birthday_templates.php';
    if (!empty($params)) $base .= '?' . http_build_query($params);
    header("Location: $base");
    exit;
}

// Create upload directory if it doesn't exist
$upload_dir = "../birthdaytemplate/";
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

// Ensure occasion_type column exists on birthday_templates and employee_wishes table exists
$chkOcc = @$mysqli->query("SHOW COLUMNS FROM `birthday_templates` LIKE 'occasion_type'");
if ($chkOcc && $chkOcc->num_rows === 0) {
    @$mysqli->query("ALTER TABLE `birthday_templates` ADD COLUMN `occasion_type` VARCHAR(20) NOT NULL DEFAULT 'birthday' AFTER `template_name`");
}
@$mysqli->query("CREATE TABLE IF NOT EXISTS `employee_wishes` (
    `wish_id` INT AUTO_INCREMENT PRIMARY KEY,
    `employee_id` INT NOT NULL,
    `occasion_type` VARCHAR(20) NOT NULL DEFAULT 'birthday',
    `template_id` INT NULL DEFAULT NULL,
    `wish_message` TEXT NOT NULL,
    `image_path` VARCHAR(255) NULL DEFAULT NULL,
    `text_color` VARCHAR(20) DEFAULT '#FFFFFF',
    `wish_date` DATE NOT NULL,
    `wished_by` VARCHAR(100) DEFAULT 'Super Admin',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_emp_date` (`employee_id`, `wish_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'send_wish') {
        $emp_id = (int)($_POST['employee_id'] ?? 0);
        $occasion_type = (($_POST['occasion_type'] ?? 'birthday') === 'wedding') ? 'wedding' : 'birthday';
        $template_id = (int)($_POST['template_id'] ?? 0);
        $wish_message = trim($_POST['wish_message'] ?? '');
        $wished_by = trim((string)($_SESSION['adminname'] ?? $_SESSION['ename'] ?? $_SESSION['username'] ?? 'Super Admin'));

        if ($emp_id <= 0 || $wish_message === '') {
            redirect_with(['msg' => 'Please select an employee and enter a wish message.', 'type' => 'danger']);
        }

        $image_path = null;
        $text_color = '#FFFFFF';
        if ($template_id > 0) {
            $t_stmt = $mysqli->prepare("SELECT image_path, text_color FROM birthday_templates WHERE template_id = ? LIMIT 1");
            if ($t_stmt) {
                $t_stmt->bind_param("i", $template_id);
                $t_stmt->execute();
                $t_row = $t_stmt->get_result()->fetch_assoc();
                $t_stmt->close();
                if ($t_row) {
                    $image_path = $t_row['image_path'];
                    $text_color = $t_row['text_color'] ?: '#FFFFFF';
                }
            }
        }

        $emp_name = '';
        $e_stmt = $mysqli->prepare("SELECT employee_name FROM employee_master WHERE employee_id = ? LIMIT 1");
        if ($e_stmt) {
            $e_stmt->bind_param("i", $emp_id);
            $e_stmt->execute();
            $e_row = $e_stmt->get_result()->fetch_assoc();
            $e_stmt->close();
            $emp_name = trim((string)($e_row['employee_name'] ?? ''));
        }

        $today_date = date('Y-m-d');
        $ins = $mysqli->prepare("INSERT INTO employee_wishes (employee_id, occasion_type, template_id, wish_message, image_path, text_color, wish_date, wished_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        if ($ins) {
            $tpl_val = $template_id > 0 ? $template_id : null;
            $ins->bind_param("isisssss", $emp_id, $occasion_type, $tpl_val, $wish_message, $image_path, $text_color, $today_date, $wished_by);
            if ($ins->execute()) {
                $ins->close();
                redirect_with(['msg' => 'Wish sent to ' . ($emp_name ?: 'employee') . '! It will be shown on their dashboard all day today.', 'type' => 'success']);
            }
            $ins->close();
        }
        redirect_with(['msg' => 'Failed to send wish.', 'type' => 'danger']);
    }

    if ($action === 'delete_wish') {
        $wish_id = (int)($_POST['wish_id'] ?? 0);
        if ($wish_id > 0) {
            $del_w = $mysqli->prepare("DELETE FROM employee_wishes WHERE wish_id = ?");
            if ($del_w) {
                $del_w->bind_param("i", $wish_id);
                if ($del_w->execute()) {
                    $del_w->close();
                    redirect_with(['msg' => 'Wish deleted successfully.', 'type' => 'warning', 'open_history' => 1]);
                }
                $del_w->close();
            }
        }
        redirect_with(['msg' => 'Failed to delete wish.', 'type' => 'danger', 'open_history' => 1]);
    }

    if ($action === 'add_template' || $action === 'edit_template') {
        $template_name = trim($_POST['template_name'] ?? '');
        $occasion_type = (($_POST['occasion_type'] ?? 'birthday') === 'wedding') ? 'wedding' : 'birthday';
        $wishes_text = trim($_POST['wishes_text'] ?? '');
        $text_color = trim($_POST['text_color'] ?? '#FFFFFF');
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        $created_by = $_SESSION['user_name'] ?? 'Admin';
        
        // Basic validation
        $errors = [];
        if (empty($template_name)) $errors[] = 'Template name is required';
        if (empty($wishes_text)) $errors[] = 'Wishes text is required';
        
        // Handle image upload
        $image_path = null;
        if (isset($_FILES['background_image']) && $_FILES['background_image']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['background_image'];
            
            // Check file type
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            
            $mime_type = '';
            if (function_exists('finfo_open')) {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                if ($finfo !== false) {
                    $mime_type = (string)finfo_file($finfo, $file['tmp_name']);
                    finfo_close($finfo);
                }
            }
            if ($mime_type === '' && function_exists('mime_content_type')) {
                $mime_type = (string)mime_content_type($file['tmp_name']);
            }
            if ($mime_type === '') {
                $image_info = @getimagesize($file['tmp_name']);
                if ($image_info !== false && !empty($image_info['mime'])) {
                    $mime_type = $image_info['mime'];
                }
            }
            
            if (!in_array($mime_type, $allowed_types) || !in_array($file_extension, $allowed_extensions)) {
                $errors[] = 'Only JPG, PNG, GIF, and WebP images are allowed. Your file type: ' . ($mime_type ?: 'unknown');
            }
            
            // Check file size (5MB max)
            if ($file['size'] > 5 * 1024 * 1024) {
                $errors[] = 'File size must be less than 5MB. Your file size: ' . round($file['size'] / 1024 / 1024, 2) . 'MB';
            }
            
            if (empty($errors)) {
                // Generate unique filename
                $filename = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $template_name) . '.' . $file_extension;
                $image_path = $upload_dir . $filename;
                
                // Move uploaded file
                if (!move_uploaded_file($file['tmp_name'], $image_path)) {
                    $errors[] = 'Failed to upload image. Please check directory permissions.';
                }
            }
        } elseif (isset($_FILES['background_image']) && $_FILES['background_image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $errors[] = 'File upload error: ' . $_FILES['background_image']['error'];
        }
        
        if (!empty($errors)) {
            $_SESSION['form_data'] = [
                'template_name' => $template_name,
                'wishes_text' => $wishes_text,
                'text_color' => $text_color,
                'is_active' => $is_active
            ];
            redirect_with(['msg' => implode(', ', $errors), 'type' => 'danger']);
        }
        
        try {
            if ($action === 'add_template') {
                // Insert new template
                if ($image_path) {
                    $stmt = $mysqli->prepare("INSERT INTO birthday_templates (template_name, occasion_type, wishes_text, image_path, text_color, is_active, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    if (!$stmt) {
                        throw new Exception("Prepare failed: " . $mysqli->error);
                    }
                    $stmt->bind_param("sssssis", $template_name, $occasion_type, $wishes_text, $image_path, $text_color, $is_active, $created_by);
                } else {
                    $stmt = $mysqli->prepare("INSERT INTO birthday_templates (template_name, occasion_type, wishes_text, text_color, is_active, created_by) VALUES (?, ?, ?, ?, ?, ?)");
                    if (!$stmt) {
                        throw new Exception("Prepare failed: " . $mysqli->error);
                    }
                    $stmt->bind_param("ssssis", $template_name, $occasion_type, $wishes_text, $text_color, $is_active, $created_by);
                }
                
                if ($stmt->execute()) {
                    unset($_SESSION['form_data']);
                    redirect_with(['msg' => "Birthday template added successfully", 'type' => 'success']);
                } else {
                    throw new Exception("Execute failed: " . $stmt->error);
                }
                $stmt->close();
            }
            
            if ($action === 'edit_template') {
                $template_id = (int)($_POST['template_id'] ?? 0);
                
                if ($template_id > 0) {
                    // Get current image path for deletion if needed
                    $current_image_path = null;
                    $res = $mysqli->prepare("SELECT image_path FROM birthday_templates WHERE template_id = ?");
                    if ($res) {
                        $res->bind_param("i", $template_id);
                        $res->execute();
                        $res->bind_result($current_image_path);
                        $res->fetch();
                        $res->close();
                    }
                    
                    if ($image_path) {
                        // Delete old image if exists
                        if ($current_image_path && file_exists($current_image_path)) {
                            unlink($current_image_path);
                        }
                        
                        $stmt = $mysqli->prepare("UPDATE birthday_templates SET template_name = ?, occasion_type = ?, wishes_text = ?, image_path = ?, text_color = ?, is_active = ? WHERE template_id = ?");
                        if (!$stmt) {
                            throw new Exception("Prepare failed: " . $mysqli->error);
                        }
                        $stmt->bind_param("sssssii", $template_name, $occasion_type, $wishes_text, $image_path, $text_color, $is_active, $template_id);
                    } else {
                        $stmt = $mysqli->prepare("UPDATE birthday_templates SET template_name = ?, occasion_type = ?, wishes_text = ?, text_color = ?, is_active = ? WHERE template_id = ?");
                        if (!$stmt) {
                            throw new Exception("Prepare failed: " . $mysqli->error);
                        }
                        $stmt->bind_param("ssssii", $template_name, $occasion_type, $wishes_text, $text_color, $is_active, $template_id);
                    }
                    
                    if ($stmt->execute()) {
                        redirect_with(['msg' => "Birthday template updated successfully", 'type' => 'success']);
                    } else {
                        throw new Exception("Execute failed: " . $stmt->error);
                    }
                    $stmt->close();
                }
            }
        } catch (Exception $e) {
            // Delete uploaded file if there was an error
            if ($image_path && file_exists($image_path)) {
                unlink($image_path);
            }
            redirect_with(['msg' => 'Database error: ' . $e->getMessage(), 'type' => 'danger']);
        }
    }
    
    if ($action === 'delete_template') {
        $template_id = (int)($_POST['template_id'] ?? 0);
        
        if ($template_id > 0) {
            try {
                // Get template details for image deletion
                $res = $mysqli->prepare("SELECT template_name, image_path FROM birthday_templates WHERE template_id = ?");
                if (!$res) {
                    throw new Exception("Prepare failed: " . $mysqli->error);
                }
                
                $res->bind_param("i", $template_id);
                $res->execute();
                $res->bind_result($template_name, $image_path);
                $res->fetch();
                $res->close();
                
                // Delete image file if exists
                if ($image_path && file_exists($image_path)) {
                    unlink($image_path);
                }
                
                // Delete template
                $del = $mysqli->prepare("DELETE FROM birthday_templates WHERE template_id = ?");
                if (!$del) {
                    throw new Exception("Prepare failed: " . $mysqli->error);
                }
                
                $del->bind_param("i", $template_id);
                if ($del->execute()) {
                    redirect_with(['msg' => "Template '$template_name' deleted successfully", 'type' => 'warning']);
                } else {
                    throw new Exception("Execute failed: " . $del->error);
                }
                $del->close();
                
            } catch (Exception $e) {
                redirect_with(['msg' => 'Database error: ' . $e->getMessage(), 'type' => 'danger']);
            }
        }
    }
    
    if ($action === 'toggle_active') {
        $template_id = (int)($_POST['template_id'] ?? 0);
        
        if ($template_id > 0) {
            try {
                $res = $mysqli->prepare("SELECT is_active, template_name FROM birthday_templates WHERE template_id = ?");
                if (!$res) {
                    throw new Exception("Prepare failed: " . $mysqli->error);
                }
                
                $res->bind_param("i", $template_id);
                $res->execute();
                $res->bind_result($current_status, $template_name);
                $res->fetch();
                $res->close();
                
                $newStatus = $current_status ? 0 : 1;
                
                $upd = $mysqli->prepare("UPDATE birthday_templates SET is_active = ? WHERE template_id = ?");
                if (!$upd) {
                    throw new Exception("Prepare failed: " . $mysqli->error);
                }
                
                $upd->bind_param("ii", $newStatus, $template_id);
                if ($upd->execute()) {
                    $status_text = $newStatus ? 'activated' : 'deactivated';
                    redirect_with(['msg' => "Template '$template_name' $status_text", 'type' => 'info']);
                } else {
                    throw new Exception("Execute failed: " . $upd->error);
                }
                $upd->close();
                
            } catch (Exception $e) {
                redirect_with(['msg' => 'Database error: ' . $e->getMessage(), 'type' => 'danger']);
            }
        }
    }
    
    redirect_with();
}

// Get mode
$mode = $_GET['mode'] ?? 'view';
$editTemplate = null;

if ($mode === 'edit') {
    $template_id = (int)($_GET['id'] ?? 0);
    if ($template_id > 0) {
        try {
            $stmt = $mysqli->prepare("SELECT template_id, template_name, occasion_type, wishes_text, image_path, text_color, is_active, created_date, changed_date FROM birthday_templates WHERE template_id = ?");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $mysqli->error);
            }
            
            $stmt->bind_param("i", $template_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $editTemplate = $result->fetch_assoc();
            $stmt->close();
        } catch (Exception $e) {
            // Error will be displayed in the template
        }
    }
    if (!$editTemplate) {
        $mode = 'view';
    }
}

// Get templates
$templates_list = [];
try {
    $sql = "SELECT template_id, template_name, occasion_type, wishes_text, image_path, text_color, is_active, created_date, changed_date FROM birthday_templates ORDER BY created_date DESC";
    $templates = $mysqli->query($sql);
    if (!$templates) {
        throw new Exception("Query failed: " . $mysqli->error);
    }
    while ($tr = $templates->fetch_assoc()) {
        $templates_list[] = $tr;
    }
} catch (Exception $e) {
    $templates = false;
}

// Get form data from session if exists
$formData = $_SESSION['form_data'] ?? [];
unset($_SESSION['form_data']);

// Get today's birthdays and wedding anniversaries
$today = date('m-d');
$today_date = date('Y-m-d');
$birthdays_today = [];
$weddings_today = [];
$wished_today_map = [];
$wished_today_employees = [];
$all_sent_wishes = [];
$wish_years = [(int)date('Y')];

$w_res = @$mysqli->query("
    SELECT ew.wish_id, ew.employee_id, ew.occasion_type, ew.wish_message, ew.wish_date, ew.wished_by, ew.created_at,
           em.employee_name, em.employee_username, tm.team_name
    FROM employee_wishes ew
    LEFT JOIN employee_master em ON ew.employee_id = em.employee_id
    LEFT JOIN team_master tm ON em.team_id = tm.team_id
    ORDER BY ew.wish_date DESC, ew.wish_id DESC
");
if ($w_res) {
    while ($wr = $w_res->fetch_assoc()) {
        $all_sent_wishes[] = $wr;
        if (!empty($wr['wish_date'])) {
            $yr = (int)substr((string)$wr['wish_date'], 0, 4);
            if ($yr > 0 && !in_array($yr, $wish_years, true)) {
                $wish_years[] = $yr;
            }
        }
        if (($wr['wish_date'] ?? '') === $today_date) {
            $occ = (($wr['occasion_type'] ?? 'birthday') === 'wedding') ? 'wedding' : 'birthday';
            $eid = (int)$wr['employee_id'];
            $wished_today_map[$eid . '_' . $occ] = true;
            if (!isset($wished_today_employees[$occ][$eid])) {
                $wished_today_employees[$occ][$eid] = [
                    'employee_id' => $eid,
                    'employee_username' => $wr['employee_username'] ?? '',
                    'employee_name' => $wr['employee_name'] ?: ('Employee #' . $eid),
                    'team_name' => $wr['team_name'] ?? '',
                ];
            }
        }
    }
}
rsort($wish_years);

$b_res = @$mysqli->query("
    SELECT em.employee_id, em.employee_username, em.employee_name, tm.team_name
    FROM employee_master em
    LEFT JOIN team_master tm ON em.team_id = tm.team_id
    WHERE DATE_FORMAT(em.date_of_birth, '%m-%d') = '$today' AND em.status = 'Active'
    ORDER BY em.employee_name ASC
");
$b_seen = [];
if ($b_res) {
    while ($br = $b_res->fetch_assoc()) {
        $birthdays_today[] = $br;
        $b_seen[(int)$br['employee_id']] = true;
    }
}
if (!empty($wished_today_employees['birthday'])) {
    foreach ($wished_today_employees['birthday'] as $eid => $wemp) {
        if (empty($b_seen[$eid])) {
            $birthdays_today[] = $wemp;
            $b_seen[$eid] = true;
        }
    }
}

$m_res = @$mysqli->query("
    SELECT em.employee_id, em.employee_username, em.employee_name, tm.team_name
    FROM employee_master em
    LEFT JOIN team_master tm ON em.team_id = tm.team_id
    WHERE DATE_FORMAT(em.marriage_date, '%m-%d') = '$today' AND em.status = 'Active'
    ORDER BY em.employee_name ASC
");
$m_seen = [];
if ($m_res) {
    while ($mr = $m_res->fetch_assoc()) {
        $weddings_today[] = $mr;
        $m_seen[(int)$mr['employee_id']] = true;
    }
}
if (!empty($wished_today_employees['wedding'])) {
    foreach ($wished_today_employees['wedding'] as $eid => $wemp) {
        if (empty($m_seen[$eid])) {
            $weddings_today[] = $wemp;
            $m_seen[$eid] = true;
        }
    }
}

$all_active_employees = [];
$ae_res = @$mysqli->query("SELECT employee_id, employee_username, employee_name FROM employee_master WHERE status = 'Active' ORDER BY employee_name ASC");
if ($ae_res) {
    while ($ae = $ae_res->fetch_assoc()) { $all_active_employees[] = $ae; }
}

require_once 'header.php'; // HTML header (optional, but kept for context)
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Birthday &amp; Wedding Templates</title>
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

        .template-card {
            height: 300px;
            background-size: cover;
            background-position: center;
            position: relative;
        }
        .template-overlay {
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.6);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .template-text {
            color: white;
            text-align: center;
            white-space: pre-wrap;
        }
        .color-preview {
            width: 30px;
            height: 30px;
            border-radius: 4px;
            display: inline-block;
            border: 2px solid #dee2e6;
        }
    </style>
</head>
<body>
    <div class="container-fluid mt-2">
        <!-- Display any PHP errors at top -->
        <?php if (isset($e)): ?>
            <div class="alert alert-danger">
                <strong>PHP Error:</strong> <?= h($e->getMessage()) ?>
            </div>
        <?php endif; ?>

        <!-- Rest of your HTML content goes here -->
        <div class="row">
            <div class="col-12">
                <div class="page-title-container">
                    <h1 class="mb-0 text-white">Birthday &amp; Wedding Templates</h1>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-info btn-sm fw-semibold text-white" data-bs-toggle="modal" data-bs-target="#sentWishesModal">
                            <i class="fas fa-history me-1"></i> Sent Wishes
                        </button>
                        <button type="button" class="btn btn-warning btn-sm fw-semibold" onclick="openWishModal(0, '', 'birthday')">
                            <i class="fas fa-paper-plane me-1"></i> Send Wish
                        </button>
                        <a href="?mode=add" class="btn btn-success btn-sm fw-semibold">
                            <i class="fas fa-plus me-1"></i> Add Template
                        </a>
                    </div>
                </div>
                <?php if (!empty($_GET['msg'])): ?>
                    <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show">
                        <?= h($_GET['msg']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if ($mode === 'add' || $mode === 'edit'): ?>
                    <!-- Add/Edit Form -->
                    <div class="card">
                        <div class="card-body">
                            <form method="post" enctype="multipart/form-data">
                                <input type="hidden" name="action" value="<?= $mode === 'edit' ? 'edit_template' : 'add_template' ?>">
                                <?php if ($mode === 'edit'): ?>
                                    <input type="hidden" name="template_id" value="<?= $editTemplate['template_id'] ?>">
                                <?php endif; ?>
                                
                                <div class="mb-3">
                                    <label class="form-label">Template Name</label>
                                    <input type="text" name="template_name" class="form-control" 
                                           value="<?= h($editTemplate['template_name'] ?? $formData['template_name'] ?? '') ?>" required>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Occasion Type</label>
                                    <?php $occVal = $editTemplate['occasion_type'] ?? $formData['occasion_type'] ?? 'birthday'; ?>
                                    <select name="occasion_type" class="form-select">
                                        <option value="birthday" <?= $occVal === 'birthday' ? 'selected' : '' ?>>Birthday</option>
                                        <option value="wedding" <?= $occVal === 'wedding' ? 'selected' : '' ?>>Wedding Anniversary</option>
                                    </select>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Wishes Text</label>
                                    <textarea name="wishes_text" class="form-control" rows="4" required><?= h($editTemplate['wishes_text'] ?? $formData['wishes_text'] ?? '') ?></textarea>
                                    <small class="text-muted">Use {employee_name} as placeholder</small>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Background Image</label>
                                    <input type="file" name="background_image" class="form-control" accept="image/*">
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Text Color</label>
                                    <input type="color" name="text_color" class="form-control form-control-color"
                                           value="<?= h($editTemplate['text_color'] ?? $formData['text_color'] ?? '#FFFFFF') ?>">
                                </div>
                                
                                <div class="mb-3 form-check">
                                    <input type="checkbox" name="is_active" class="form-check-input" 
                                           <?= ($editTemplate['is_active'] ?? $formData['is_active'] ?? 1) ? 'checked' : '' ?>>
                                    <label class="form-check-label">Active Template</label>
                                </div>
                                
                                <button type="submit" class="btn btn-primary">Save Template</button>
                                <a href="birthday_templates.php" class="btn btn-secondary">Cancel</a>
                            </form>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- Today's Celebrations (Birthdays & Wedding Anniversaries) -->
                    <div class="row mb-4">
                        <div class="col-md-6 mb-3 mb-md-0">
                            <div class="card shadow-sm border-0 h-100">
                                <div class="card-header bg-warning bg-opacity-25 d-flex justify-content-between align-items-center">
                                    <h6 class="mb-0 fw-bold text-dark"><i class="fas fa-birthday-cake text-warning me-2"></i>Today's Birthdays (<?= date('d M') ?>)</h6>
                                    <span class="badge bg-warning text-dark"><?= count($birthdays_today) ?></span>
                                </div>
                                <div class="card-body">
                                    <?php if (empty($birthdays_today)): ?>
                                        <p class="text-muted small mb-0">No birthdays today.</p>
                                    <?php else: ?>
                                        <div class="list-group list-group-flush">
                                            <?php foreach ($birthdays_today as $b):
                                                $isWished = !empty($wished_today_map[(int)$b['employee_id'] . '_birthday']);
                                            ?>
                                            <div class="list-group-item d-flex justify-content-between align-items-center px-0">
                                                <div>
                                                    <strong><?= h($b['employee_name']) ?></strong>
                                                    <small class="text-muted ms-1">(<?= h($b['employee_username']) ?>)</small>
                                                    <?php if (!empty($b['team_name'])): ?>
                                                        <span class="badge bg-light text-dark border ms-1"><?= h($b['team_name']) ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($isWished): ?>
                                                    <span class="badge bg-success"><i class="fas fa-check me-1"></i>Wished</span>
                                                <?php else: ?>
                                                    <button type="button" class="btn btn-sm btn-primary" onclick="openWishModal(<?= (int)$b['employee_id'] ?>, <?= json_encode($b['employee_name']) ?>, 'birthday')">
                                                        <i class="fas fa-paper-plane me-1"></i> Send Wish
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="card shadow-sm border-0 h-100">
                                <div class="card-header bg-danger bg-opacity-10 d-flex justify-content-between align-items-center">
                                    <h6 class="mb-0 fw-bold text-dark"><i class="fas fa-heart text-danger me-2"></i>Today's Wedding Anniversaries (<?= date('d M') ?>)</h6>
                                    <span class="badge bg-danger"><?= count($weddings_today) ?></span>
                                </div>
                                <div class="card-body">
                                    <?php if (empty($weddings_today)): ?>
                                        <p class="text-muted small mb-0">No wedding anniversaries today.</p>
                                    <?php else: ?>
                                        <div class="list-group list-group-flush">
                                            <?php foreach ($weddings_today as $m):
                                                $isWished = !empty($wished_today_map[(int)$m['employee_id'] . '_wedding']);
                                            ?>
                                            <div class="list-group-item d-flex justify-content-between align-items-center px-0">
                                                <div>
                                                    <strong><?= h($m['employee_name']) ?></strong>
                                                    <small class="text-muted ms-1">(<?= h($m['employee_username']) ?>)</small>
                                                    <?php if (!empty($m['team_name'])): ?>
                                                        <span class="badge bg-light text-dark border ms-1"><?= h($m['team_name']) ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($isWished): ?>
                                                    <span class="badge bg-success"><i class="fas fa-check me-1"></i>Wished</span>
                                                <?php else: ?>
                                                    <button type="button" class="btn btn-sm btn-danger" onclick="openWishModal(<?= (int)$m['employee_id'] ?>, <?= json_encode($m['employee_name']) ?>, 'wedding')">
                                                        <i class="fas fa-paper-plane me-1"></i> Send Wish
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Template List -->
                    <div class="row">
                        <?php if (!empty($templates_list)): ?>
                            <?php foreach ($templates_list as $template): ?>
                                <div class="col-md-4 mb-4">
                                    <div class="card">
                                        <div class="template-card" 
                                             style="background-image: url('<?= $template['image_path'] ?>')">
                                                                                    
                                        </div>
                                         <b><div style="font-size:16px;color: <?= $template['text_color'] ?>">
                                                    <?= nl2br(h(str_replace('{employee_name}', 'Employee Name', $template['wishes_text']))) ?>
                                                </div></b>
    
                                        <div class="card-body">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <h5 class="mb-0"><?= h($template['template_name']) ?></h5>
                                                <span class="badge <?= ($template['occasion_type'] ?? 'birthday') === 'wedding' ? 'bg-danger' : 'bg-warning text-dark' ?>">
                                                    <?= ($template['occasion_type'] ?? 'birthday') === 'wedding' ? 'Wedding' : 'Birthday' ?>
                                                </span>
                                            </div>
                                            <div class="btn-group">
                                                <a href="?mode=edit&id=<?= $template['template_id'] ?>" class="btn btn-success">Change Template</a>
                                                <form method="post" class="d-inline">
                                                    <input type="hidden" name="action" value="delete_template">
                                                    <input type="hidden" name="template_id" value="<?= $template['template_id'] ?>">
                                                    <!--button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Delete this template?')">Delete</button-->
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="col-12">
                                <div class="alert alert-info">No templates found. <a href="?mode=add">Create the first template</a></div>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!--a href="?mode=add" class="btn btn-success">Add New Template</a-->
                <?php endif; ?>
            </div>
        </div>
    </div>
    <!-- Send Wish Modal -->
    <div class="modal fade" id="sendWishModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="post" id="sendWishForm" onsubmit="return validateWishForm()">
                    <input type="hidden" name="action" value="send_wish">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title"><i class="fas fa-paper-plane me-2"></i>Send Celebration Wish</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3 position-relative" id="wishEmployeeWrap">
                            <label class="form-label fw-semibold">Employee <small class="text-muted fw-normal">(<?= count($all_active_employees) ?> active)</small></label>
                            <input type="hidden" name="employee_id" id="wishEmployeeSelect" value="">
                            <div class="input-group">
                                <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                                <input type="text" id="wishEmployeeSearch" class="form-control" placeholder="Search by name or ID..." autocomplete="off"
                                       onfocus="showWishEmployeeList()" oninput="filterWishEmployees()">
                                <button type="button" class="btn btn-outline-secondary" onclick="clearWishEmployee()" title="Clear"><i class="fas fa-times"></i></button>
                            </div>
                            <div id="wishEmployeeDropdown" class="list-group position-absolute w-100 shadow bg-white border rounded mt-1" style="z-index: 1060; max-height: 220px; overflow-y: auto; display: none;">
                                <?php foreach ($all_active_employees as $ae):
                                    $aeLabel = $ae['employee_name'] . ' (' . $ae['employee_username'] . ')';
                                ?>
                                    <button type="button" class="list-group-item list-group-item-action py-2 small wish-emp-item"
                                            data-id="<?= (int)$ae['employee_id'] ?>"
                                            data-label="<?= h($aeLabel) ?>"
                                            data-search="<?= h(strtolower($aeLabel)) ?>"
                                            onclick="selectWishEmployee(this)">
                                        <?= h($aeLabel) ?>
                                    </button>
                                <?php endforeach; ?>
                                <div id="wishEmployeeNoMatch" class="list-group-item text-muted small text-center py-2" style="display: none;">
                                    No matching employee found
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Occasion</label>
                            <select name="occasion_type" id="wishOccasionSelect" class="form-select">
                                <option value="birthday">Birthday</option>
                                <option value="wedding">Wedding Anniversary</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Template</label>
                            <select name="template_id" id="wishTemplateSelect" class="form-select" onchange="applyWishTemplate()">
                                <option value="0">-- Custom Message (No Template Image) --</option>
                                <?php foreach ($templates_list as $tl): ?>
                                    <option value="<?= (int)$tl['template_id'] ?>"
                                            data-occasion="<?= h($tl['occasion_type'] ?? 'birthday') ?>"
                                            data-text="<?= h($tl['wishes_text']) ?>">
                                        <?= h($tl['template_name']) ?> (<?= ($tl['occasion_type'] ?? 'birthday') === 'wedding' ? 'Wedding' : 'Birthday' ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Wish Message</label>
                            <textarea name="wish_message" id="wishMessageText" class="form-control" rows="4" required placeholder="Enter birthday or wedding anniversary wish..."></textarea>
                            <small class="text-muted">Use {employee_name} or type a personalized message.</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-paper-plane me-1"></i>Send Wish</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Sent Wishes History Modal -->
    <div class="modal fade" id="sentWishesModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title"><i class="fas fa-history me-2"></i>Sent Wishes List</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 mb-3 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Month</label>
                            <select id="historyMonthFilter" class="form-select form-select-sm" onchange="filterSentWishes()">
                                <option value="">All Months</option>
                                <?php
                                $curMonth = date('m');
                                for ($m = 1; $m <= 12; $m++):
                                    $mVal = str_pad((string)$m, 2, '0', STR_PAD_LEFT);
                                    $mName = date('F', mktime(0, 0, 0, $m, 1));
                                ?>
                                    <option value="<?= $mVal ?>" <?= $mVal === $curMonth ? 'selected' : '' ?>><?= $mName ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Year</label>
                            <select id="historyYearFilter" class="form-select form-select-sm" onchange="filterSentWishes()">
                                <option value="">All Years</option>
                                <?php
                                $curYear = (int)date('Y');
                                foreach ($wish_years as $wy):
                                ?>
                                    <option value="<?= $wy ?>" <?= $wy === $curYear ? 'selected' : '' ?>><?= $wy ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Occasion</label>
                            <select id="historyOccasionFilter" class="form-select form-select-sm" onchange="filterSentWishes()">
                                <option value="">All</option>
                                <option value="birthday">Birthday</option>
                                <option value="wedding">Wedding Anniversary</option>
                            </select>
                        </div>
                    </div>

                    <div id="sentWishesEmpty" class="alert alert-light border text-muted text-center small mb-0" style="display: <?= empty($all_sent_wishes) ? 'block' : 'none' ?>;">
                        No wishes found for the selected month and year.
                    </div>

                    <div class="list-group list-group-flush" id="sentWishesList">
                        <?php foreach ($all_sent_wishes as $sw):
                            $wDate = (string)($sw['wish_date'] ?? '');
                            $wYear = strlen($wDate) >= 4 ? substr($wDate, 0, 4) : '';
                            $wMonth = strlen($wDate) >= 7 ? substr($wDate, 5, 2) : '';
                            $wOcc = (($sw['occasion_type'] ?? 'birthday') === 'wedding') ? 'wedding' : 'birthday';
                            $wTime = !empty($sw['created_at']) ? date('h:i A', strtotime($sw['created_at'])) : '';
                            $wDateDisp = $wDate ? date('d M Y', strtotime($wDate)) : '';
                        ?>
                        <div class="list-group-item sent-wish-row px-0"
                             data-year="<?= h($wYear) ?>"
                             data-month="<?= h($wMonth) ?>"
                             data-occasion="<?= h($wOcc) ?>">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <strong><?= h($sw['employee_name'] ?: ('Employee #' . $sw['employee_id'])) ?></strong>
                                    <?php if (!empty($sw['employee_username'])): ?>
                                        <small class="text-muted ms-1">(<?= h($sw['employee_username']) ?>)</small>
                                    <?php endif; ?>
                                    <?php if (!empty($sw['team_name'])): ?>
                                        <span class="badge bg-light text-dark border ms-1"><?= h($sw['team_name']) ?></span>
                                    <?php endif; ?>
                                    <span class="badge <?= $wOcc === 'wedding' ? 'bg-danger' : 'bg-warning text-dark' ?> ms-1">
                                        <?= $wOcc === 'wedding' ? 'Wedding' : 'Birthday' ?>
                                    </span>
                                    <div class="text-muted small mt-1">
                                        <?= h(mb_strimwidth(preg_replace('/\s+/', ' ', (string)$sw['wish_message']), 0, 120, '...')) ?>
                                    </div>
                                    <div class="text-muted small mt-1">
                                        <i class="far fa-calendar-alt me-1"></i><?= h($wDateDisp) ?><?= $wTime ? ' • ' . h($wTime) : '' ?> • by <?= h($sw['wished_by'] ?: 'Super Admin') ?>
                                    </div>
                                </div>
                                <form method="post" class="flex-shrink-0" onsubmit="return confirm('Delete this wish?');">
                                    <input type="hidden" name="action" value="delete_wish">
                                    <input type="hidden" name="wish_id" value="<?= (int)$sw['wish_id'] ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm" title="Delete Wish">
                                        <i class="fas fa-trash-alt"></i> Delete
                                    </button>
                                </form>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <span class="text-muted small me-auto" id="sentWishesCountLabel"></span>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    function openWishModal(empId, empName, occasion) {
        var empSel = document.getElementById('wishEmployeeSelect');
        var empSearch = document.getElementById('wishEmployeeSearch');
        var empDrop = document.getElementById('wishEmployeeDropdown');
        var occSel = document.getElementById('wishOccasionSelect');
        var tplSel = document.getElementById('wishTemplateSelect');
        var msgBox = document.getElementById('wishMessageText');

        if (empSel) empSel.value = empId > 0 ? String(empId) : '';
        if (empSearch) {
            empSearch.value = '';
            if (empId > 0) {
                var item = document.querySelector('.wish-emp-item[data-id="' + empId + '"]');
                if (item) empSearch.value = item.getAttribute('data-label') || empName || '';
            }
        }
        if (empDrop) empDrop.style.display = 'none';
        if (occSel) occSel.value = occasion || 'birthday';

        var matched = false;
        if (tplSel) {
            for (var i = 0; i < tplSel.options.length; i++) {
                if (tplSel.options[i].getAttribute('data-occasion') === (occasion || 'birthday')) {
                    tplSel.selectedIndex = i;
                    matched = true;
                    break;
                }
            }
            if (!matched && tplSel.options.length > 1) tplSel.selectedIndex = 1;
        }
        applyWishTemplate(empName);
        if (msgBox && !msgBox.value.trim()) {
            msgBox.value = (occasion === 'wedding')
                ? 'Happy Wedding Anniversary! Wishing you a lifetime of love and happiness.'
                : 'Happy Birthday! May your year ahead be as amazing as you are.';
        }
        var modal = new bootstrap.Modal(document.getElementById('sendWishModal'));
        modal.show();
    }

    function applyWishTemplate(empName) {
        var tplSel = document.getElementById('wishTemplateSelect');
        var msgBox = document.getElementById('wishMessageText');
        if (!tplSel || !msgBox) return;
        var opt = tplSel.options[tplSel.selectedIndex];
        var txt = opt ? (opt.getAttribute('data-text') || '') : '';
        if (txt) {
            if (empName) {
                txt = txt.replace(/\{employee_name\}/g, empName);
            }
            msgBox.value = txt;
        }
    }

    function filterSentWishes() {
        var mSel = document.getElementById('historyMonthFilter');
        var ySel = document.getElementById('historyYearFilter');
        var oSel = document.getElementById('historyOccasionFilter');
        var rows = document.querySelectorAll('.sent-wish-row');
        var emptyBox = document.getElementById('sentWishesEmpty');
        var countLabel = document.getElementById('sentWishesCountLabel');
        if (!mSel || !ySel || !oSel) return;

        var mVal = mSel.value;
        var yVal = ySel.value;
        var oVal = oSel.value;
        var visible = 0;

        rows.forEach(function(row) {
            var matchM = !mVal || row.getAttribute('data-month') === mVal;
            var matchY = !yVal || row.getAttribute('data-year') === yVal;
            var matchO = !oVal || row.getAttribute('data-occasion') === oVal;
            if (matchM && matchY && matchO) {
                row.style.display = '';
                visible++;
            } else {
                row.style.display = 'none';
            }
        });

        if (emptyBox) emptyBox.style.display = visible === 0 ? 'block' : 'none';
        if (countLabel) countLabel.textContent = visible + ' wish(es) shown';
    }

    function showWishEmployeeList() {
        var drop = document.getElementById('wishEmployeeDropdown');
        if (drop) drop.style.display = 'block';
        filterWishEmployees();
    }

    function filterWishEmployees() {
        var search = document.getElementById('wishEmployeeSearch');
        var drop = document.getElementById('wishEmployeeDropdown');
        var noMatch = document.getElementById('wishEmployeeNoMatch');
        var empSel = document.getElementById('wishEmployeeSelect');
        if (!search || !drop) return;

        var q = search.value.trim().toLowerCase();
        var items = drop.querySelectorAll('.wish-emp-item');
        var shown = 0;

        items.forEach(function(item) {
            var txt = item.getAttribute('data-search') || '';
            if (!q || txt.indexOf(q) !== -1) {
                item.style.display = '';
                shown++;
            } else {
                item.style.display = 'none';
            }
        });

        if (empSel && q === '') empSel.value = '';
        if (noMatch) noMatch.style.display = shown === 0 ? '' : 'none';
        drop.style.display = 'block';
    }

    function selectWishEmployee(btn) {
        var empSel = document.getElementById('wishEmployeeSelect');
        var empSearch = document.getElementById('wishEmployeeSearch');
        var drop = document.getElementById('wishEmployeeDropdown');
        if (empSel) empSel.value = btn.getAttribute('data-id') || '';
        if (empSearch) empSearch.value = btn.getAttribute('data-label') || '';
        if (drop) drop.style.display = 'none';
    }

    function clearWishEmployee() {
        var empSel = document.getElementById('wishEmployeeSelect');
        var empSearch = document.getElementById('wishEmployeeSearch');
        if (empSel) empSel.value = '';
        if (empSearch) {
            empSearch.value = '';
            empSearch.focus();
        }
        filterWishEmployees();
    }

    function validateWishForm() {
        var empSel = document.getElementById('wishEmployeeSelect');
        if (!empSel || !empSel.value) {
            alert('Please search and select an employee from the list.');
            showWishEmployeeList();
            return false;
        }
        return true;
    }

    document.addEventListener('click', function(e) {
        var wrap = document.getElementById('wishEmployeeWrap');
        var drop = document.getElementById('wishEmployeeDropdown');
        if (wrap && drop && !wrap.contains(e.target)) {
            drop.style.display = 'none';
        }
    });

    document.addEventListener('DOMContentLoaded', function() {
        filterSentWishes();
        <?php if (!empty($_GET['open_history'])): ?>
        var histModal = new bootstrap.Modal(document.getElementById('sentWishesModal'));
        histModal.show();
        <?php endif; ?>
    });
    </script>
</body>
</html>