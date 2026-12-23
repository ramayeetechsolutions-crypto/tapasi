<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require 'db.php';

if (!isset($_SESSION['uid'])) {
    header("Location: ../index.php");
    exit;
}

// Ensure tables exist
$mysqli->query("CREATE TABLE IF NOT EXISTS client_instructions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    journal TEXT NOT NULL,
    casing TEXT,
    language_style TEXT,
    a_photo TEXT,
    orcid TEXT,
    category TEXT,
    a_degree TEXT,
    journal_cite_name TEXT,
    abstract_subheadings TEXT,
    keywords TEXT,
    other_instructions TEXT,
    new_journal TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

$mysqli->query("CREATE TABLE IF NOT EXISTS client_info_entries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    received_date DATE NOT NULL,
    client_name VARCHAR(255) NOT NULL,
    instruction TEXT NOT NULL,
    department VARCHAR(100) DEFAULT '',
    created_by VARCHAR(100) DEFAULT '',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

$active_tab = '#tabInstruction';
$success_msg = '';
$error_msg = '';
$current_user = $_SESSION['username'] ?? '';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add_instruction') {
        $active_tab = '#tabInstruction';
        $stmt = $mysqli->prepare("INSERT INTO client_instructions (journal, casing, language_style, a_photo, orcid, category, a_degree, journal_cite_name, abstract_subheadings, keywords, other_instructions, new_journal) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $journal = trim($_POST['journal'] ?? '');
            $casing = trim($_POST['casing'] ?? '');
            $lang = trim($_POST['language_style'] ?? '');
            $photo = trim($_POST['a_photo'] ?? '');
            $orcid = trim($_POST['orcid'] ?? '');
            $cat = trim($_POST['category'] ?? '');
            $deg = trim($_POST['a_degree'] ?? '');
            $cite = trim($_POST['journal_cite_name'] ?? '');
            $abs = trim($_POST['abstract_subheadings'] ?? '');
            $kw = trim($_POST['keywords'] ?? '');
            $other = trim($_POST['other_instructions'] ?? '');
            $newj = trim($_POST['new_journal'] ?? '');
            $stmt->bind_param("ssssssssssss", $journal, $casing, $lang, $photo, $orcid, $cat, $deg, $cite, $abs, $kw, $other, $newj);
            if ($stmt->execute()) {
                $success_msg = "Client instruction added successfully!";
            } else {
                $error_msg = "Failed to add instruction: " . $stmt->error;
            }
            $stmt->close();
        }
    } elseif ($action === 'add_client_info') {
        $active_tab = '#tabClientInfo';
        $r_date = trim($_POST['received_date'] ?? date('Y-m-d'));
        $c_name = trim($_POST['client_name'] ?? '');
        $instr = trim($_POST['instruction'] ?? '');
        $dept = trim($_POST['department'] ?? '');
        if ($c_name !== '' && $instr !== '') {
            $stmt = $mysqli->prepare("INSERT INTO client_info_entries (received_date, client_name, instruction, department, created_by) VALUES (?, ?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("sssss", $r_date, $c_name, $instr, $dept, $current_user);
                if ($stmt->execute()) {
                    $success_msg = "Client information entry added successfully!";
                } else {
                    $error_msg = "Failed to add entry: " . $stmt->error;
                }
                $stmt->close();
            }
        } else {
            $error_msg = "Client and Instruction are required.";
        }
    } elseif ($action === 'import_instructions' && isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] === UPLOAD_ERR_OK) {
        $active_tab = '#tabInstruction';
        $tmp = $_FILES['excel_file']['tmp_name'];
        $ext = strtolower(pathinfo($_FILES['excel_file']['name'], PATHINFO_EXTENSION));
        $rows = [];

        if ($ext === 'csv') {
            if (($fh = fopen($tmp, 'r')) !== false) {
                while (($data = fgetcsv($fh)) !== false) {
                    $rows[] = $data;
                }
                fclose($fh);
            }
        } elseif ($ext === 'xlsx') {
            $sx_path = __DIR__ . '/../simplexlsx-master/src/SimpleXLSX.php';
            if (file_exists($sx_path)) {
                require_once $sx_path;
                if ($xlsx = \Shuchkin\SimpleXLSX::parse($tmp)) {
                    $rows = $xlsx->rows();
                } else {
                    $error_msg = "Failed to parse XLSX: " . \Shuchkin\SimpleXLSX::parseError();
                }
            } else {
                $error_msg = "SimpleXLSX library not found.";
            }
        } else {
            $error_msg = "Please upload a valid .xlsx or .csv file.";
        }

        if ($error_msg === '' && !empty($rows)) {
            $header_idx = -1;
            foreach ($rows as $idx => $r) {
                $c0 = strtolower(trim((string)($r[0] ?? '')));
                $c1 = strtolower(trim((string)($r[1] ?? '')));
                if ($c0 === 'journal' || strpos($c1, 'running and article title') !== false) {
                    $header_idx = $idx;
                    break;
                }
            }
            $start_idx = ($header_idx >= 0) ? ($header_idx + 1) : 1;
            $imported = 0;
            $ins = $mysqli->prepare("INSERT INTO client_instructions (journal, casing, language_style, a_photo, orcid, category, a_degree, journal_cite_name, abstract_subheadings, keywords, other_instructions, new_journal) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if ($ins) {
                for ($i = $start_idx; $i < count($rows); $i++) {
                    $r = $rows[$i];
                    $j = trim((string)($r[0] ?? ''));
                    if ($j === '') continue;
                    // Skip general instruction banner rows if any
                    if (stripos($j, "Don't follow") === 0 || stripos($j, 'Statistical values') === 0) continue;
                    $c1  = trim((string)($r[1] ?? ''));
                    $c2  = trim((string)($r[2] ?? ''));
                    $c3  = trim((string)($r[3] ?? ''));
                    $c4  = trim((string)($r[4] ?? ''));
                    $c5  = trim((string)($r[5] ?? ''));
                    $c6  = trim((string)($r[6] ?? ''));
                    $c7  = trim((string)($r[7] ?? ''));
                    $c8  = trim((string)($r[8] ?? ''));
                    $c9  = trim((string)($r[9] ?? ''));
                    $c10 = trim((string)($r[10] ?? ''));
                    $c11 = trim((string)($r[11] ?? ''));
                    $ins->bind_param("ssssssssssss", $j, $c1, $c2, $c3, $c4, $c5, $c6, $c7, $c8, $c9, $c10, $c11);
                    if ($ins->execute()) $imported++;
                }
                $ins->close();
            }
            $success_msg = "$imported client instruction(s) imported successfully!";
        } elseif ($error_msg === '') {
            $error_msg = "No rows found in uploaded file.";
        }
    } elseif ($action === 'bulk_delete_instructions') {
        $ids = array_values(array_filter(array_map('intval', $_POST['delete_ids'] ?? []), function ($v) { return $v > 0; }));
        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $types = str_repeat('i', count($ids));
            $del = $mysqli->prepare("DELETE FROM client_instructions WHERE id IN ($placeholders)");
            if ($del) {
                $del->bind_param($types, ...$ids);
                if ($del->execute()) {
                    $deleted = $del->affected_rows;
                    $success_msg = "$deleted client instruction(s) deleted successfully!";
                } else {
                    $error_msg = "Error deleting selected instructions.";
                }
                $del->close();
            }
        } else {
            $error_msg = "Please select at least one row to delete.";
        }
    }
}

// Filters
$search_inst = trim($_GET['q_inst'] ?? '');
$sort_inst = ($_GET['sort_inst'] ?? 'az') === 'excel' ? 'excel' : 'az';
$filter_ci_client = trim($_GET['ci_client'] ?? '');
$filter_ci_dept = trim($_GET['ci_dept'] ?? '');
if (isset($_GET['ci_client']) || isset($_GET['ci_dept'])) {
    $active_tab = '#tabClientInfo';
}

// Fetch Client Instructions
$inst_order_by = ($sort_inst === 'excel') ? 'ORDER BY id ASC' : 'ORDER BY journal ASC, id ASC';
$inst_rows = [];
if ($search_inst !== '') {
    $like = '%' . $search_inst . '%';
    $st = $mysqli->prepare("SELECT * FROM client_instructions WHERE journal LIKE ? OR journal_cite_name LIKE ? OR other_instructions LIKE ? $inst_order_by");
    $st->bind_param("sss", $like, $like, $like);
    $st->execute();
    $res_inst = $st->get_result();
    while ($r = $res_inst->fetch_assoc()) $inst_rows[] = $r;
    $st->close();
} else {
    $res_inst = $mysqli->query("SELECT * FROM client_instructions $inst_order_by");
    if ($res_inst) {
        while ($r = $res_inst->fetch_assoc()) $inst_rows[] = $r;
    }
}

// Fetch Clients for dropdown
$clients_list = [];
$cl_res = $mysqli->query("SELECT DISTINCT COALESCE(NULLIF(TRIM(team_client_name), ''), client_name) AS cname FROM client_master WHERE COALESCE(NULLIF(TRIM(team_client_name), ''), client_name) != '' ORDER BY cname ASC");
if ($cl_res) {
    while ($c = $cl_res->fetch_assoc()) $clients_list[] = $c['cname'];
}

// Fetch Client Information entries
$ci_rows = [];
$ci_where = [];
$ci_types = '';
$ci_params = [];
if ($filter_ci_client !== '') {
    $ci_where[] = 'client_name = ?';
    $ci_types .= 's';
    $ci_params[] = $filter_ci_client;
}
if ($filter_ci_dept !== '') {
    $ci_where[] = 'department = ?';
    $ci_types .= 's';
    $ci_params[] = $filter_ci_dept;
}
$ci_sql = 'SELECT * FROM client_info_entries' . (!empty($ci_where) ? ' WHERE ' . implode(' AND ', $ci_where) : '') . ' ORDER BY received_date DESC, id DESC';
if (!empty($ci_params)) {
    $st2 = $mysqli->prepare($ci_sql);
    $st2->bind_param($ci_types, ...$ci_params);
    $st2->execute();
    $res_ci = $st2->get_result();
    while ($r = $res_ci->fetch_assoc()) $ci_rows[] = $r;
    $st2->close();
} else {
    $res_ci = $mysqli->query($ci_sql);
    if ($res_ci) {
        while ($r = $res_ci->fetch_assoc()) $ci_rows[] = $r;
    }
}

require 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Client Information</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f4f6f9; }
        .page-title-container {
            background: #6c757d;
            color: #fff;
            padding: 12px 20px;
            border-radius: 12px;
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        .page-title-container h4 { margin: 0; font-size: 1.2rem; font-weight: 600; color: #fff; }
        .table thead th {
            background-color: #5e6b77 !important;
            color: #ffffff !important;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
            vertical-align: middle;
        }
        .table tbody td {
            font-size: 12.5px;
            vertical-align: middle;
        }
    </style>
</head>
<body>
<div class="container-fluid px-4 py-3" style="max-width: 1400px; margin: 0 auto;">
    <div class="page-title-container">
        <h4><i class="fas fa-book-open me-2"></i>Client Information</h4>
    </div>

    <?php if ($success_msg !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm">
            <i class="fas fa-check-circle me-1"></i> <?= h($success_msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($error_msg !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm">
            <i class="fas fa-exclamation-circle me-1"></i> <?= h($error_msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Tabs -->
    <ul class="nav nav-pills mb-3 gap-2" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $active_tab === '#tabInstruction' ? 'active' : '' ?> fw-semibold px-3 py-2" data-bs-toggle="pill" data-bs-target="#tabInstruction" type="button" role="tab">
                Client Instruction
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $active_tab === '#tabClientInfo' ? 'active' : '' ?> fw-semibold px-3 py-2" data-bs-toggle="pill" data-bs-target="#tabClientInfo" type="button" role="tab">
                Client Information
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- Tab 1: Client Instruction -->
        <div class="tab-pane fade <?= $active_tab === '#tabInstruction' ? 'show active' : '' ?>" id="tabInstruction" role="tabpanel">
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body py-2">
                    <form method="get" class="row g-2 align-items-center">
                        <div class="col-md-4">
                            <input type="text" name="q_inst" class="form-control form-control-sm" placeholder="Search journal or instruction..." value="<?= h($search_inst) ?>">
                        </div>
                        <div class="col-md-auto">
                            <select name="sort_inst" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="az" <?= $sort_inst === 'az' ? 'selected' : '' ?>>Sort: A to Z</option>
                                <option value="excel" <?= $sort_inst === 'excel' ? 'selected' : '' ?>>Sort: Excel Order</option>
                            </select>
                        </div>
                        <div class="col-md-auto d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter me-1"></i> Search</button>
                            <a href="client_information.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo me-1"></i> Reset</a>
                        </div>
                        <div class="col text-end d-flex justify-content-end gap-2">
                            <button type="button" id="bulkDeleteBtn" class="btn btn-danger btn-sm fw-semibold d-none" onclick="submitBulkDelete()">
                                <i class="fas fa-trash-alt me-1"></i> Delete Selected (<span id="bulkDeleteCount">0</span>)
                            </button>
                            <button type="button" class="btn btn-outline-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#importInstructionModal">
                                <i class="fas fa-file-excel me-1"></i> Import Excel
                            </button>
                            <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addInstructionModal">
                                <i class="fas fa-plus me-1"></i> Add New
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 70vh; overflow: auto;">
                        <table class="table table-bordered table-hover mb-0">
                            <thead class="sticky-top">
                                <tr>
                                    <th style="width: 36px; text-align: center;">
                                        <input type="checkbox" id="selectAllInst" class="form-check-input" title="Select All">
                                    </th>
                                    <th>Journal</th>
                                    <th>Running and Article Title (Casing)</th>
                                    <th>Language Style</th>
                                    <th>A. Photo</th>
                                    <th>ORCID</th>
                                    <th>Category</th>
                                    <th>A. Degree</th>
                                    <th>Journal name (How to cite this article)</th>
                                    <th>Abstract Subheadings (Original article only)</th>
                                    <th>Keywords</th>
                                    <th>Other Instructions</th>
                                    <th>New journal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($inst_rows)): ?>
                                    <tr><td colspan="13" class="text-center py-4 text-muted">No client instructions added yet. Click <strong>Add New</strong> to add an entry.</td></tr>
                                <?php else: foreach ($inst_rows as $r): ?>
                                    <tr>
                                        <td style="text-align: center;">
                                            <input type="checkbox" class="form-check-input inst-row-chk" value="<?= (int)$r['id'] ?>">
                                        </td>
                                        <td class="fw-semibold text-primary"><?= h($r['journal']) ?></td>
                                        <td><?= h($r['casing']) ?></td>
                                        <td><?= h($r['language_style']) ?></td>
                                        <td><?= h($r['a_photo']) ?></td>
                                        <td><?= h($r['orcid']) ?></td>
                                        <td><?= h($r['category']) ?></td>
                                        <td><?= h($r['a_degree']) ?></td>
                                        <td><?= h($r['journal_cite_name']) ?></td>
                                        <td style="min-width: 220px;"><?= nl2br(h($r['abstract_subheadings'])) ?></td>
                                        <td><?= h($r['keywords']) ?></td>
                                        <td style="min-width: 240px;"><?= nl2br(h($r['other_instructions'])) ?></td>
                                        <td><?= h($r['new_journal']) ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab 2: Client Information -->
        <div class="tab-pane fade <?= $active_tab === '#tabClientInfo' ? 'show active' : '' ?>" id="tabClientInfo" role="tabpanel">
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body py-2">
                    <form method="get" class="row g-2 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-muted mb-1">Filter: Client Name</label>
                            <select name="ci_client" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="">All Clients</option>
                                <?php foreach ($clients_list as $cl): ?>
                                    <option value="<?= h($cl) ?>" <?= $filter_ci_client === $cl ? 'selected' : '' ?>><?= h($cl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-bold text-muted mb-1">Filter: Department</label>
                            <select name="ci_dept" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="">All Departments</option>
                                <?php foreach (['CE', 'LE', 'TS', 'QC', 'AP'] as $d): ?>
                                    <option value="<?= $d ?>" <?= $filter_ci_dept === $d ? 'selected' : '' ?>><?= $d ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-auto d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter me-1"></i> Apply</button>
                            <a href="client_information.php?ci_client=" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo me-1"></i> Reset</a>
                        </div>
                        <div class="col text-end">
                            <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addClientInfoModal">
                                <i class="fas fa-plus me-1"></i> Add Entry
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover mb-0" style="table-layout: fixed; width: 100%;">
                            <thead>
                                <tr>
                                    <th style="width: 12%;">Received Date</th>
                                    <th style="width: 28%;">Client</th>
                                    <th style="width: 45%;">Instruction</th>
                                    <th style="width: 15%;">Department</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($ci_rows)): ?>
                                    <tr><td colspan="4" class="text-center py-4 text-muted">No entries found. Click <strong>Add Entry</strong> to add one.</td></tr>
                                <?php else: foreach ($ci_rows as $cr): ?>
                                    <tr>
                                        <td><?= h(date('d-m-Y', strtotime($cr['received_date']))) ?></td>
                                        <td class="fw-semibold text-primary"><?= h($cr['client_name']) ?></td>
                                        <td style="white-space: normal; word-break: break-word;"><?= nl2br(h($cr['instruction'])) ?></td>
                                        <td><span class="badge bg-secondary"><?= h($cr['department'] ?: '—') ?></span></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add Instruction Modal -->
<div class="modal fade" id="addInstructionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-secondary text-white">
                <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add Client Instruction</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="post">
                <input type="hidden" name="action" value="add_instruction">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label fw-semibold small">Journal *</label>
                            <input type="text" name="journal" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label fw-semibold small">Running and Article Title (Casing)</label>
                            <input type="text" name="casing" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold small">Language Style</label>
                            <input type="text" name="language_style" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold small">A. Photo</label>
                            <input type="text" name="a_photo" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold small">ORCID</label>
                            <input type="text" name="orcid" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold small">Category</label>
                            <input type="text" name="category" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold small">A. Degree</label>
                            <input type="text" name="a_degree" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Journal name (How to cite this article)</label>
                            <input type="text" name="journal_cite_name" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Abstract Subheadings (Original article only)</label>
                            <textarea name="abstract_subheadings" class="form-control form-control-sm" rows="2"></textarea>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold small">Keywords</label>
                            <input type="text" name="keywords" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold small">New journal</label>
                            <input type="text" name="new_journal" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-12">
                            <label class="form-label fw-semibold small">Other Instructions</label>
                            <textarea name="other_instructions" class="form-control form-control-sm" rows="3"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4"><i class="fas fa-save me-1"></i> Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Import Excel Modal -->
<div class="modal fade" id="importInstructionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-file-excel me-2"></i>Import Client Instructions</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="action" value="import_instructions">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Upload Excel (.xlsx) or CSV (.csv) *</label>
                        <input type="file" name="excel_file" class="form-control form-control-sm" accept=".xlsx,.csv" required>
                        <div class="form-text">Automatically detects the <code>Journal</code> header row and imports the 12 columns.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success btn-sm px-4"><i class="fas fa-upload me-1"></i> Import</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add Client Info Entry Modal -->
<div class="modal fade" id="addClientInfoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-secondary text-white">
                <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add Client Information Entry</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="post">
                <input type="hidden" name="action" value="add_client_info">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Received Date *</label>
                            <input type="date" name="received_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Client *</label>
                            <select name="client_name" class="form-select form-select-sm" required>
                                <option value="">Select Client</option>
                                <?php foreach ($clients_list as $cl): ?>
                                    <option value="<?= h($cl) ?>"><?= h($cl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Department</label>
                            <select name="department" class="form-select form-select-sm">
                                <option value="">Select Department</option>
                                <?php foreach (['CE', 'LE', 'TS', 'QC', 'AP'] as $d): ?>
                                    <option value="<?= $d ?>"><?= $d ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-12">
                            <label class="form-label fw-semibold small">Instruction *</label>
                            <textarea name="instruction" class="form-control form-control-sm" rows="4" required></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4"><i class="fas fa-save me-1"></i> Save Entry</button>
                </div>
            </form>
        </div>
    </div>
</div>
<form id="bulkDeleteForm" method="post" class="d-none">
    <input type="hidden" name="action" value="bulk_delete_instructions">
    <div id="bulkDeleteInputs"></div>
</form>
<script>
(function() {
    var selectAll = document.getElementById('selectAllInst');
    var bulkBtn = document.getElementById('bulkDeleteBtn');
    var countSpan = document.getElementById('bulkDeleteCount');

    function updateBulkState() {
        var chks = document.querySelectorAll('.inst-row-chk');
        var checked = document.querySelectorAll('.inst-row-chk:checked');
        if (countSpan) countSpan.textContent = checked.length;
        if (bulkBtn) bulkBtn.classList.toggle('d-none', checked.length === 0);
        if (selectAll && chks.length > 0) {
            selectAll.checked = (checked.length === chks.length);
            selectAll.indeterminate = (checked.length > 0 && checked.length < chks.length);
        }
    }

    if (selectAll) {
        selectAll.addEventListener('change', function() {
            document.querySelectorAll('.inst-row-chk').forEach(function(cb) {
                cb.checked = selectAll.checked;
            });
            updateBulkState();
        });
    }

    document.addEventListener('change', function(e) {
        if (e.target && e.target.classList && e.target.classList.contains('inst-row-chk')) {
            updateBulkState();
        }
    });

    window.submitBulkDelete = function() {
        var checked = document.querySelectorAll('.inst-row-chk:checked');
        if (!checked.length) return;
        if (!confirm('Delete ' + checked.length + ' selected instruction(s)?')) return;
        var container = document.getElementById('bulkDeleteInputs');
        container.innerHTML = '';
        checked.forEach(function(cb) {
            var inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'delete_ids[]';
            inp.value = cb.value;
            container.appendChild(inp);
        });
        document.getElementById('bulkDeleteForm').submit();
    };
})();
</script>
</body>
</html>
