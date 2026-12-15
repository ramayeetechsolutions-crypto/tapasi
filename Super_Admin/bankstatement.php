<?php 
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session and require DB connection FIRST
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require 'db.php'; // Assume this file provides $mysqli connection

// --- Handle Update Action ---
if (isset($_POST['update_remarks_date'])) {
    $id = (int)$_POST['id'];
    $remarks = $_POST['remarks'] ?? '';
    $date = $_POST['date'] ?? '';
    
    error_log("Update attempt - ID: $id, Remarks-1: $remarks, Remarks-2: $date");
    
    $stmt = $mysqli->prepare("UPDATE bank_transactions SET remarks = ?, date = ? WHERE id = ?");
    if (!$stmt) {
        $_SESSION['message'] = "Prepare failed: " . $mysqli->error;
        error_log("Prepare failed: " . $mysqli->error);
    } else {
        // 'ssi' type definition for string, string, integer
        $stmt->bind_param("ssi", $remarks, $date, $id);
        if ($stmt->execute()) {
            $_SESSION['message'] = "Remarks-1 and Remarks-2 updated successfully";
            error_log("Update successful for ID: $id");
        } else {
            $_SESSION['message'] = "Error updating: " . $stmt->error;
            error_log("Update failed: " . $stmt->error);
        }
        $stmt->close();
    }
    
    header("Location: ".$_SERVER['PHP_SELF']);
    exit;
}

// --- Handle Delete Action ---
if (isset($_GET['delete_id'])) {
    $delete_id = (int)$_GET['delete_id'];
    
    $stmt = $mysqli->prepare("DELETE FROM bank_transactions WHERE id = ?");
    
    if (!$stmt) {
        $_SESSION['message'] = "Prepare failed: " . $mysqli->error;
    } else {
        $stmt->bind_param("i", $delete_id);
        if ($stmt->execute()) {
            $_SESSION['message'] = "Transaction deleted successfully";
        } else {
            $_SESSION['message'] = "Error deleting transaction: " . $stmt->error;
        }
        $stmt->close();
    }
    
    header("Location: ".$_SERVER['PHP_SELF']);
    exit;
}

// Now include header.php after handling all POST/GET actions
require 'header.php';
?>

<div class="main-content">
    <div class="bank-transactions-container">

<?php
// session_start(); // REMOVED DUPLICATE
$_SESSION['username']='Audit'; // Setting a session variable

/**
 * HTML Escape function to prevent XSS.
 * @param string $s The string to escape.
 * @return string The escaped string.
 */
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES); }

// --- Search Parameters ---
$search_trans_id = $_GET['search_trans_id'] ?? '';
$search_remarks = $_GET['search_remarks'] ?? '';
$search_cheque_ref = $_GET['search_cheque_ref'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

// Build WHERE clause for search
$where_conditions = [];
$params = [];
$types = '';

if (!empty($search_trans_id)) {
    $where_conditions[] = "trans_id LIKE ?";
    $params[] = "%$search_trans_id%";
    $types .= 's';
}

if (!empty($search_remarks)) {
    $where_conditions[] = "transaction_remarks LIKE ?";
    $params[] = "%$search_remarks%";
    $types .= 's';
}

if (!empty($search_cheque_ref)) {
    $where_conditions[] = "cheque_ref_no LIKE ?";
    $params[] = "%$search_cheque_ref%";
    $types .= 's';
}

if (!empty($date_from)) {
    $where_conditions[] = "transaction_date >= ?";
    $params[] = $date_from;
    $types .= 's';
}

if (!empty($date_to)) {
    $where_conditions[] = "transaction_date <= ?";
    $params[] = $date_to;
    $types .= 's';
}

$where_sql = "";
if (!empty($where_conditions)) {
    $where_sql = " WHERE " . implode(" AND ", $where_conditions);
}

// Main query 
$sql = "SELECT 
    id, sn, trans_id, value_date, transaction_date, transaction_posted_date, 
    cheque_ref_no, transaction_remarks, withdrawal, deposit, balance, remarks,
    created_at, date
FROM bank_transactions
$where_sql
ORDER BY transaction_date DESC, id DESC";

$stmt = $mysqli->prepare($sql);
if (!$stmt) die("Prepare failed: ".$mysqli->error);

if (!empty($params)) {
    // Note: The splat operator (...) unpacks the $params array for bind_param
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$results = $stmt->get_result();

// Calculate totals
$total_withdrawal = 0;
$total_deposit = 0;
$transactions = [];
while($row = $results->fetch_assoc()) {
    $transactions[] = $row;
    $total_withdrawal += $row['withdrawal'];
    $total_deposit += $row['deposit'];
}

$stmt->close();
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"/>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css"/>
<link rel="stylesheet" href="https://cdn.datatables.net/2.0.8/css/dataTables.bootstrap5.css">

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

/* Custom styles */
body { background-color: #f4f6f9; }
.dataTables_wrapper .dt-paging a.current { background-color: #007bff !important; color: white !important; }
table td,th { vertical-align: middle; padding: 8px 10px; white-space: nowrap; font-size: 0.86rem; }
.amount-withdrawal { color: #dc3545; font-weight: 600; }
.amount-deposit { color: #198754; font-weight: 600; }
.amount-balance { color: #0d6efd; font-weight: 700; }
.btn-action { padding: 0.25rem 0.5rem; font-size: 0.8rem; margin: 1px; }
.search-form .form-control { font-size: 0.88rem; }
.totals-card { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; }
.remarks-cell { min-width: 260px; max-width: 340px; white-space: normal !important; word-break: break-word; overflow: visible; line-height: 1.35; cursor: pointer; }
.remarks-cell:hover { background: #f1f5f9; }
html body .sys-kpi-card.kpi-emerald { background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important; background-color: #ecfdf5 !important; }
html body .sys-kpi-card.kpi-rose { background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%) !important; background-color: #fef2f2 !important; }
html body .sys-kpi-card.kpi-cyan { background: linear-gradient(135deg, #ecfeff 0%, #cffafe 100%) !important; background-color: #ecfeff !important; }

.bs-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
}
.bs-card-header {
    background: #5c646c;
    color: #ffffff !important;
    padding: 12px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
}
.bs-card-header h5,
.bs-card-header > h5 > i {
    color: #ffffff !important;
}
.bs-table-wrap {
    max-height: 60vh;
    overflow: auto !important;
    position: relative;
}
.bs-table-wrap .dt-layout-table,
.bs-table-wrap .dt-layout-cell,
.bs-table-wrap .table-responsive {
    overflow: visible !important;
}
html body .bs-card table#dataTable thead th,
html body .bs-card table#dataTable thead th.col-date,
html body .bs-card table#dataTable thead th.col-datetime,
html body .bs-card table#dataTable thead th .dt-column-title {
    position: sticky !important;
    top: 0 !important;
    z-index: 100 !important;
    background-color: #495057 !important;
    color: #ffffff !important;
    font-size: 0.74rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    padding: 11px 12px;
    border-bottom: 2px solid #343a40;
    white-space: nowrap;
}
html body .bs-card table#dataTable tbody tr:hover td {
    background-color: #f1f5f9 !important;
}
html body .bs-card table#dataTable th.sticky-actions,
html body .bs-card table#dataTable td.sticky-actions {
    position: sticky !important;
    right: 0 !important;
    z-index: 20 !important;
    background: #ffffff !important;
    box-shadow: -4px 0 8px rgba(0, 0, 0, 0.06);
}
html body .bs-card table#dataTable thead th.sticky-actions {
    z-index: 110 !important;
    background: #495057 !important;
    color: #ffffff !important;
}
#dataTable tbody tr:hover td.sticky-actions {
    background: #f1f5f9 !important;
}
</style>

<div class="container-fluid px-4 mt-3 mb-4">
    <div class="page-title-container"><h2 class="mb-0 text-white">Bank Transactions Management</h2></div>

    <?php if (isset($_SESSION['message'])): ?>
        <div class="alert alert-info alert-dismissible fade show" role="alert">
            <?= h($_SESSION['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php unset($_SESSION['message']); ?>
    <?php endif; ?>

    <div class="sys-kpi-grid">
        <div class="sys-kpi-card kpi-emerald">
            <div class="sys-kpi-icon">
                <i class="fas fa-arrow-down"></i>
            </div>
            <div class="sys-kpi-body">
                <div class="sys-kpi-label">Total Deposits</div>
                <div class="sys-kpi-value">₹<?= number_format($total_deposit, 2) ?></div>
                <div class="sys-kpi-sub">Bank credits</div>
            </div>
        </div>
        <div class="sys-kpi-card kpi-rose">
            <div class="sys-kpi-icon">
                <i class="fas fa-arrow-up"></i>
            </div>
            <div class="sys-kpi-body">
                <div class="sys-kpi-label">Total Withdrawals</div>
                <div class="sys-kpi-value">₹<?= number_format($total_withdrawal, 2) ?></div>
                <div class="sys-kpi-sub">Bank debits</div>
            </div>
        </div>
        <div class="sys-kpi-card kpi-cyan">
            <div class="sys-kpi-icon">
                <i class="fas fa-balance-scale"></i>
            </div>
            <div class="sys-kpi-body">
                <div class="sys-kpi-label">Net Flow</div>
                <div class="sys-kpi-value">₹<?= number_format($total_deposit - $total_withdrawal, 2) ?></div>
                <div class="sys-kpi-sub">Balance delta</div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">
            <h6 class="mb-0">Search Filters</h6>
        </div>
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-center search-form">
                <div class="col-md-2">
                    <input type="text" name="search_trans_id" class="form-control form-control-sm" 
                           placeholder="Transaction ID" value="<?= h($search_trans_id) ?>">
                </div>
                <div class="col-md-2">
                    <input type="text" name="search_remarks" class="form-control form-control-sm" 
                           placeholder="Search Remarks" value="<?= h($search_remarks) ?>">
                </div>
                <div class="col-md-2">
                    <input type="text" name="search_cheque_ref" class="form-control form-control-sm" 
                           placeholder="Cheque/Ref No" value="<?= h($search_cheque_ref) ?>">
                </div>
                <div class="col-md-2">
                    <label for="date_from" class="form-label visually-hidden">From Date</label>
                    <input type="date" name="date_from" class="form-control form-control-sm" 
                           value="<?= h($date_from) ?>" id="date_from">
                </div>
                <div class="col-md-2">
                    <label for="date_to" class="form-label visually-hidden">To Date</label>
                    <input type="date" name="date_to" class="form-control form-control-sm" 
                           value="<?= h($date_to) ?>" id="date_to">
                </div>
                <div class="col-md-2 d-flex align-items-center gap-2">
                    <button type="submit" class="btn btn-primary btn-sm text-nowrap">
                        <i class="fas fa-filter me-1"></i> Apply Filters
                    </button>
                    <a href="<?= $_SERVER['PHP_SELF'] ?>" class="btn btn-outline-secondary btn-sm text-nowrap">
                        <i class="fas fa-undo me-1"></i> Reset
                    </a>
                </div>
            </form>
        </div>
    </div>

    <div class="bs-card">
        <div class="bs-card-header">
            <h5 class="mb-0 fw-semibold d-flex align-items-center gap-2 text-white" style="font-size: 1rem; color: #ffffff !important;">
                <i class="fas fa-university" style="color: #ffffff !important;"></i> Bank Transactions
            </h5>
            <div class="d-flex align-items-center gap-2">
                <button type="button" onclick="exportTableToExcel('dataTable','bank_transactions')" class="btn btn-success btn-sm px-3 fw-semibold">
                    <i class="bi bi-download me-1"></i> Export to Excel
                </button>
                <button type="button" class="btn btn-info btn-sm text-white px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#importModal">
                    <i class="bi bi-file-earmark-arrow-up me-1"></i> Import Excel
                </button>
            </div>
        </div>
        <div class="card-body p-3">
            <div class="bs-table-wrap">
                <table class="table table-hover align-middle mb-0" id="dataTable" style="width:100%">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>S.N.</th>
                            <th>Trans. ID</th>
                            <th class="col-date">Value Date</th>
                            <th class="col-date">Trans. Date</th>
                            <th class="col-date">Posted Date</th>
                            <th>Cheque/Ref No</th>
                            <th>Transaction Remarks</th>
                            <th>Withdrawal (₹)</th>
                            <th>Deposit (₹)</th>
                            <th>Balance (₹)</th>
                            <th class="col-datetime">Created At</th>
                            <th>Remarks-1</th>
                            <th>Remarks-2</th>
                            <th class="sticky-actions text-center">Actions</th>
                        </tr>
                    </thead>
          <tbody>
           <?php if (!empty($transactions)): foreach($transactions as $row): 
    
    // FIX APPLIED HERE: Use ?? '' to ensure a string is passed to addslashes()
    $js_safe_remarks1 = addslashes($row['remarks'] ?? '');
    
    // Also ensuring 'date' (which is now remarks-2) is a string for the onclick parameter
    $js_safe_remarks2 = addslashes($row['date'] ?? '');
?>            <tr>
                <td><?= h($row['id']) ?></td>
                <td><?= h($row['sn']) ?></td>
                <td><strong><?= h($row['trans_id']) ?></strong></td>
                <td><?= h($row['value_date']) ?></td>
                <td><?= h($row['transaction_date']) ?></td>
                <td><?= h($row['transaction_posted_date']) ?></td>
                <td><?= h($row['cheque_ref_no']) ?></td>
                <td class="remarks-cell" title="<?= h($row['transaction_remarks']) ?>"><?= h($row['transaction_remarks']) ?></td>
                <td class="amount-withdrawal"><?= $row['withdrawal'] > 0 ? '₹' . number_format($row['withdrawal'], 2) : '—' ?></td>
                <td class="amount-deposit"><?= $row['deposit'] > 0 ? '₹' . number_format($row['deposit'], 2) : '—' ?></td>
                <td class="amount-balance">₹<?= number_format($row['balance'], 2) ?></td>
                <td><?= h($row['created_at']) ?></td>
                
                 <td class="remarks-cell" title="<?= h($row['remarks']) ?>" 
        onclick="openEditModal(<?= $row['id'] ?>, '<?= $js_safe_remarks1 ?>', '<?= $js_safe_remarks2 ?>')">
        <?= h($row['remarks']) ?>
    </td>
    
    <td class="remarks-cell" title="<?= h($row['date']) ?>">
        <?= h($row['date']) ?>
    </td>                <td class="sticky-actions text-center">
                    <div class="btn-group" role="group">
                        <!--a href="edit_transaction.php?id=<?= $row['id'] ?>" class="btn btn-warning btn-sm btn-action" title="Edit Full Record">
                            <i class="bi bi-pencil"></i>
                        </a-->
                        
                        <button type="button" class="btn btn-info btn-sm btn-action" 
            onclick="openEditModal(<?= $row['id'] ?>, '<?= $js_safe_remarks1 ?>', '<?= $js_safe_remarks2 ?>')" title="Edit Remarks-1 & Remarks-2">
        <i class="bi bi-chat-text"></i>
    </button> 
                        <button type="button" class="btn btn-danger btn-sm btn-action" 
                                onclick="confirmDelete(<?= $row['id'] ?>)" title="Delete">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </td>
            </tr>
            <?php endforeach; else: ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>
</div>
</div>
</div>

<div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="upload.php" method="POST" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title" id="importModalLabel">Upload Excel File</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Select an Excel file (.xlsx, .xls, .csv) to import bank transactions.</p>
                    <input type="file" name="import_file" accept=".xlsx,.xls,.csv" class="form-control" required/>
                    <small class="text-muted">File should contain columns: SN, Trans ID, Value Date, Transaction Date, etc.</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" name="save_excel_data" class="btn btn-primary">
                        <i class="bi bi-cloud-upload"></i> Upload & Import
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="editRemarksModal" tabindex="-1" aria-labelledby="editRemarksModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="#">
                <div class="modal-header">
                    <h5 class="modal-title" id="editRemarksModalLabel">Edit Remarks-1 & Remarks-2</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id" id="edit_id">
                    <div class="mb-3">
                        <label for="edit_remarks" class="form-label">Remarks-1</label>
                        <textarea class="form-control" id="edit_remarks" name="remarks" rows="4" placeholder="Enter remarks-1..."></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="edit_date" class="form-label">Remarks-2</label>
                        <textarea  class="form-control" id="edit_date" name="date" rows="4" placeholder="Enter remarks-2..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_remarks_date" class="btn btn-primary">
                        <i class="bi bi-check-circle"></i> Update
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/2.0.8/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.8/js/dataTables.bootstrap5.js"></script>

<script>
$(document).ready(function() {
    // Initialize Datatables (single table inside .bs-table-wrap so sticky header & sticky actions work natively)
    $('#dataTable').DataTable({
        scrollX: false,
        autoWidth: false,
        pageLength: 25,
        order: [[4, 'desc']] // Column 4 is "Trans. Date"
    });
});

function exportTableToExcel(tableID, filename='') {
    var tab_text = '<html xmlns:x="urn:schemas-microsoft-com:office:excel">';
    tab_text = tab_text + '<head><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet>';
    tab_text = tab_text + '<x:Name>Bank Transactions</x:Name>';
    tab_text = tab_text + '<x:WorksheetOptions><x:Panes></x:Panes></x:WorksheetOptions></x:ExcelWorksheet>';
    tab_text = tab_text + '</x:ExcelWorksheets></x:ExcelWorkbook></xml></head><body>';
    
    var table = document.getElementById(tableID).cloneNode(true);
    var headRow = table.querySelector('thead tr');
    // Remove the "Actions" header column
    if (headRow && headRow.children.length > 0) {
        headRow.children[headRow.children.length - 1].remove();
    }

    // Remove the "Actions" data cells
    table.querySelectorAll('tbody tr').forEach(function(row) {
        if (row.children.length > 0) {
            row.children[row.children.length - 1].remove();
        }
    });

    tab_text = tab_text + '<table>' + table.innerHTML + '</table>';
    tab_text = tab_text + '</body></html>';

    var downloadLink = document.createElement("a");
    filename = filename ? filename + '.xls' : 'bank_transactions.xls';
    downloadLink.href = 'data:application/vnd.ms-excel,' + encodeURIComponent(tab_text);
    downloadLink.download = filename;
    document.body.appendChild(downloadLink);
    downloadLink.click();
    document.body.removeChild(downloadLink);
}

function confirmDelete(id) {
    var msg = 'Are you sure you want to delete this transaction? This action cannot be undone.';
    var proceed = function () {
        window.location.href = '<?= $_SERVER['PHP_SELF'] ?>?delete_id=' + id;
    };
    if (typeof window.saConfirmDelete === 'function') {
        window.saConfirmDelete(msg, proceed);
    } else if (confirm(msg)) {
        proceed();
    }
}

/**
 * Opens the Edit Remarks & Date Modal and populates the fields.
 * @param {number} id - The transaction ID.
 * @param {string} remarks - The remarks text (should be PHP addslashes escaped).
 * @param {string} date - The date.
 */
function openEditModal(id, remarks1, remarks2) {
    console.log('Opening modal for ID:', id, 'Remarks-1:', remarks1, 'Remarks-2:', remarks2);
    
    try {
        // Set the hidden ID field
        document.getElementById('edit_id').value = id;
        
        // Clean up remarks-1
        let cleanRemarks1 = remarks1 ? remarks1.replace(/\\'/g, "'").replace(/\\"/g, '"') : '';
        document.getElementById('edit_remarks').value = cleanRemarks1;
        
        // Clean up remarks-2 (previously called 'date')
        let cleanRemarks2 = remarks2 ? remarks2.replace(/\\'/g, "'").replace(/\\"/g, '"') : '';
        document.getElementById('edit_date').value = cleanRemarks2;
        
        // Show the modal
        var modalElement = document.getElementById('editRemarksModal');
        if (modalElement) {
            var modal = bootstrap.Modal.getOrCreateInstance(modalElement);
            modal.show();
            console.log('Modal shown successfully');
        } else {
            console.error('Modal element not found');
        }
    } catch (error) {
        console.error('Error opening modal:', error);
        alert('Error opening edit form. Please check console for details.');
    }
}
</script>

</div>
</div>