<?php
require '../db.php'; // db.php is one level above Admin
require_once __DIR__ . '/../includes/master_excel_helper.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function formatDateTime($dt) {
    if (empty($dt) || $dt === '0000-00-00 00:00:00') return '—';
    return date('d-m-Y H:i:s', strtotime($dt));
}

$mode = $_GET['mode'] ?? 'view';

$company = null;
if ($mode === 'view' || $mode === 'edit' || isset($_GET['export_excel']) || isset($_GET['sample_excel']) || ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import_excel')) {
    $stmt = $mysqli->prepare("SELECT * FROM company_master ORDER BY id LIMIT 1");
    $stmt->execute();
    $company = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$company) {
        die("No company record found in the database.");
    }
}

$companyHeaders = ['Company Name', 'PAN Number', 'GST Number', 'TAN Number', 'Bank Name', 'Bank Account Name', 'Bank Account Number', 'Bank IFSC Code', 'Bank Swift Code', 'Company Address', 'Reg Address', 'SAC', 'ESI Details', 'ESI Link', 'EPF Details', 'EPF Link'];

if (isset($_GET['export_excel'])) {
    $rowOut = [
        $company['company_name'] ?? '', $company['pan_number'] ?? '', $company['gst_number'] ?? '', $company['tan_number'] ?? '',
        $company['bank_name'] ?? '', $company['bank_account_name'] ?? '', $company['bank_account_number'] ?? '', $company['bank_ifsc_code'] ?? '',
        $company['bank_swift_code'] ?? '', $company['company_address'] ?? '', $company['reg_address'] ?? '', $company['sac'] ?? '',
        $company['esi_details'] ?? '', $company['esi_link'] ?? '', $company['epf_details'] ?? '', $company['epf_link'] ?? ''
    ];
    tapasi_output_excel_xls('company_master_' . date('Ymd') . '.xls', $companyHeaders, [$rowOut]);
}

if (isset($_GET['sample_excel'])) {
    tapasi_output_csv('company_master_sample.csv', $companyHeaders, [[
        $company['company_name'] ?? 'Tapasi Solutions LLP', $company['pan_number'] ?? '', $company['gst_number'] ?? '', $company['tan_number'] ?? '',
        $company['bank_name'] ?? '', $company['bank_account_name'] ?? '', $company['bank_account_number'] ?? '', $company['bank_ifsc_code'] ?? '',
        $company['bank_swift_code'] ?? '', $company['company_address'] ?? '', $company['reg_address'] ?? '', $company['sac'] ?? '',
        $company['esi_details'] ?? '', $company['esi_link'] ?? '', $company['epf_details'] ?? '', $company['epf_link'] ?? ''
    ]]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import_excel') {
    if (empty($_FILES['excel_file']['tmp_name'])) {
        header("Location: company_master.php?mode=view&msg=Please select an Excel/CSV file.&type=danger");
        exit;
    }
    $parsed = tapasi_parse_spreadsheet($_FILES['excel_file']['tmp_name'], $_FILES['excel_file']['name'] ?? '');
    if (!$parsed['ok']) {
        header("Location: company_master.php?mode=view&msg=" . urlencode($parsed['error']) . "&type=danger");
        exit;
    }
    $rows = $parsed['rows'];
    $dataRow = $rows[1] ?? null;
    if (!$dataRow || trim((string)($dataRow[0] ?? '')) === '') {
        header("Location: company_master.php?mode=view&msg=No valid company data row found in file.&type=warning");
        exit;
    }
    $id = (int)($company['id'] ?? 0);
    if ($id > 0) {
        $vals = [];
        for ($i = 0; $i < 16; $i++) {
            $vals[$i] = trim((string)($dataRow[$i] ?? ''));
        }
        $stmt = $mysqli->prepare("UPDATE company_master SET company_name=?, pan_number=?, gst_number=?, tan_number=?, bank_name=?, bank_account_name=?, bank_account_number=?, bank_ifsc_code=?, bank_swift_code=?, company_address=?, reg_address=?, sac=?, esi_details=?, esi_link=?, epf_details=?, epf_link=? WHERE id=?");
        $stmt->bind_param("ssssssssssssssssi", $vals[0], $vals[1], $vals[2], $vals[3], $vals[4], $vals[5], $vals[6], $vals[7], $vals[8], $vals[9], $vals[10], $vals[11], $vals[12], $vals[13], $vals[14], $vals[15], $id);
        $stmt->execute();
        $stmt->close();
        header("Location: company_master.php?mode=view&msg=Company details imported successfully&type=success");
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mode === 'edit') {
    $id = (int)($company['id'] ?? 0);
    $name = trim($_POST['company_name'] ?? '');
    $pan = trim($_POST['pan_number'] ?? '');
    $gst = trim($_POST['gst_number'] ?? '');
    $tan = trim($_POST['tan_number'] ?? '');
    $bank_name = trim($_POST['bank_name'] ?? '');
    $bank_ac_name = trim($_POST['bank_account_name'] ?? '');
    $bank_ac_no = trim($_POST['bank_account_number'] ?? '');
    $bank_ifsc = trim($_POST['bank_ifsc_code'] ?? '');
    $bank_swift = trim($_POST['bank_swift_code'] ?? '');
    $address = trim($_POST['company_address'] ?? '');
    $raddress = trim($_POST['reg_address'] ?? '');
    $sac = trim($_POST['sac'] ?? '');
    $esi_details = trim($_POST['esi_details'] ?? '');
    $esi_link = trim($_POST['esi_link'] ?? '');
    $epf_details = trim($_POST['epf_details'] ?? '');
    $epf_link = trim($_POST['epf_link'] ?? '');

    if ($id > 0) {
        $stmt = $mysqli->prepare("UPDATE company_master 
            SET company_name=?, pan_number=?, gst_number=?, tan_number=?, bank_name=?, bank_account_name=?, 
                bank_account_number=?, bank_ifsc_code=?, bank_swift_code=?, 
                company_address=?, reg_address=?, sac=?, esi_details=?, esi_link=?, epf_details=?, epf_link=?
            WHERE id=?");
        $stmt->bind_param("ssssssssssssssssi", 
            $name, $pan, $gst, $tan, $bank_name, $bank_ac_name, $bank_ac_no, 
            $bank_ifsc, $bank_swift, $address, $raddress, $sac, 
            $esi_details, $esi_link, $epf_details, $epf_link, $id);

        if ($stmt->execute()) {
            header("Location: company_master.php?mode=view&msg=Company details updated successfully&type=success");
            exit;
        } else {
            header("Location: company_master.php?mode=edit&msg=Error updating company details&type=danger");
            exit;
        }
        $stmt->close();
    }
}
?>
<?php require 'header.php';?>
<div class="container mt-3">

<?php if (!empty($_GET['msg'])): ?>
    <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show" role="alert">
        <?= h($_GET['msg']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($mode === 'edit'): ?><div class="mx-auto" style="max-width:900px;"><?php endif; ?>
<div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
    <h5 class="mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important;"><i class="fas fa-building me-2"></i>Company Master</h5>
    <?php if ($mode === 'view'): ?>
        <div class="d-flex gap-2" style="margin-left: auto !important;">
            <a href="company_master.php?export_excel=1" class="btn btn-sm btn-success"><i class="fas fa-file-excel me-1"></i> Export Excel</a>
            <button type="button" class="btn btn-sm btn-info text-white" data-bs-toggle="modal" data-bs-target="#importCompanyModal"><i class="fas fa-file-import me-1"></i> Import Excel</button>
            <a href="company_master.php?mode=edit" class="btn btn-sm btn-primary"><i class="fas fa-edit me-1"></i> Edit</a>
        </div>
    <?php else: ?>
        <a href="company_master.php" class="btn btn-sm btn-secondary text-white" style="margin-left: auto !important;"><i class="fas fa-arrow-left me-1"></i> Back</a>
    <?php endif; ?>
</div>

<?php if ($mode === 'view'): ?>
    <div class="card">
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-3">Company Name</dt>
                <dd class="col-sm-9"><?= h($company['company_name']) ?></dd>

                <dt class="col-sm-3">PAN Number</dt>
                <dd class="col-sm-9"><?= h($company['pan_number']) ?></dd>

                <dt class="col-sm-3">GST Number</dt>
                <dd class="col-sm-9"><?= !empty($company['gst_number']) ? h($company['gst_number']) : '—' ?></dd>

                <dt class="col-sm-3">TAN Number</dt>
                <dd class="col-sm-9"><?= !empty($company['tan_number']) ? h($company['tan_number']) : '—' ?></dd>

                <dt class="col-sm-3">Bank Name</dt>
                <dd class="col-sm-9"><?= h($company['bank_name']) ?></dd>

                <dt class="col-sm-3">Bank Account Name</dt>
                <dd class="col-sm-9"><?= h($company['bank_account_name']) ?></dd>

                <dt class="col-sm-3">Bank Account Number</dt>
                <dd class="col-sm-9"><?= h($company['bank_account_number']) ?></dd>

                <dt class="col-sm-3">Bank IFSC Code</dt>
                <dd class="col-sm-9"><?= h($company['bank_ifsc_code']) ?></dd>

                <dt class="col-sm-3">Bank SWIFT Code</dt>
                <dd class="col-sm-9"><?= h($company['bank_swift_code']) ?></dd>

                <dt class="col-sm-3">SAC</dt>
                <dd class="col-sm-9"><?= h($company['sac']) ?></dd>

                <dt class="col-sm-3">ESI Details</dt>
                <dd class="col-sm-9"><?= !empty($company['esi_details']) ? h($company['esi_details']) : '—' ?></dd>
                
                <dt class="col-sm-3">ESI Link</dt>
                <dd class="col-sm-9">
                    <?php if (!empty($company['esi_link'])): ?>
                        <a href="<?= h($company['esi_link']) ?>" target="_blank" class="text-decoration-none">
                            <i class="fas fa-external-link-alt me-1"></i>Visit ESI Link
                        </a>
                    <?php else: ?>
                        —
                    <?php endif; ?>
                </dd>
                
                <dt class="col-sm-3">EPF Details</dt>
                <dd class="col-sm-9"><?= !empty($company['epf_details']) ? h($company['epf_details']) : '—' ?></dd>
                
                <dt class="col-sm-3">EPF Link</dt>
                <dd class="col-sm-9">
                    <?php if (!empty($company['epf_link'])): ?>
                        <a href="<?= h($company['epf_link']) ?>" target="_blank" class="text-decoration-none">
                            <i class="fas fa-external-link-alt me-1"></i>Visit EPF Link
                        </a>
                    <?php else: ?>
                        —
                    <?php endif; ?>
                </dd>

                <dt class="col-sm-3">Registered Address</dt>
                <dd class="col-sm-9" style="white-space: pre-wrap;"><?= h($company['reg_address']) ?></dd>
                
                <dt class="col-sm-3">Operational Address</dt>
                <dd class="col-sm-9" style="white-space: pre-wrap;"><?= h($company['company_address']) ?></dd>
            </dl>
        </div>
    </div>

<?php else: // edit ?>

    <div class="card">
        <div class="card-body">
            <form method="post" autocomplete="off">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Company Name</label>
                        <input type="text" name="company_name" class="form-control form-control-sm" required value="<?= h($company['company_name']) ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">PAN Number</label>
                        <input type="text" name="pan_number" class="form-control form-control-sm" required value="<?= h($company['pan_number']) ?>">
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">GST Number</label>
                        <input type="text" name="gst_number" class="form-control form-control-sm" value="<?= h($company['gst_number']) ?>" placeholder="Enter GST number">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">TAN Number</label>
                        <input type="text" name="tan_number" class="form-control form-control-sm" value="<?= h($company['tan_number']) ?>" placeholder="Enter TAN number">
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Bank Name</label>
                        <input type="text" name="bank_name" class="form-control form-control-sm" required value="<?= h($company['bank_name']) ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Bank Account Name</label>
                        <input type="text" name="bank_account_name" class="form-control form-control-sm" required value="<?= h($company['bank_account_name']) ?>">
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Bank Account Number</label>
                        <input type="text" name="bank_account_number" class="form-control form-control-sm" required value="<?= h($company['bank_account_number']) ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Bank IFSC Code</label>
                        <input type="text" name="bank_ifsc_code" class="form-control form-control-sm" required value="<?= h($company['bank_ifsc_code']) ?>">
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Bank SWIFT Code</label>
                        <input type="text" name="bank_swift_code" class="form-control form-control-sm" required value="<?= h($company['bank_swift_code']) ?>">
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label class="form-label">SAC</label>
                        <input type="text" name="sac" class="form-control form-control-sm" required value="<?= h($company['sac']) ?>">
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">ESI Details</label>
                        <input type="text" name="esi_details" class="form-control form-control-sm" value="<?= h($company['esi_details']) ?>" placeholder="Enter ESI details">
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">ESI Link</label>
                        <input type="url" name="esi_link" class="form-control form-control-sm" value="<?= h($company['esi_link']) ?>" placeholder="https://example.com">
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">EPF Details</label>
                        <input type="text" name="epf_details" class="form-control form-control-sm" value="<?= h($company['epf_details']) ?>" placeholder="Enter EPF details">
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">EPF Link</label>
                        <input type="url" name="epf_link" class="form-control form-control-sm" value="<?= h($company['epf_link']) ?>" placeholder="https://example.com">
                    </div>

                    <div class="col-12 mb-3">
                        <small class="form-text text-muted">For links, enter the full URL including https://</small>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Registered Address</label>
                        <textarea name="reg_address" rows="2" class="form-control form-control-sm" required><?= h($company['reg_address']) ?></textarea>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Operational Address</label>
                        <textarea name="company_address" rows="2" class="form-control form-control-sm" required><?= h($company['company_address']) ?></textarea>
                    </div>
                </div>   

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-sm text-white" style="background-color:#8B4513;">Update</button>
                    <a href="company_master.php" class="btn btn-sm btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>

<?php endif; ?>

</div>

<?php tapasi_render_import_modal('importCompanyModal', 'Import Company Details', 'company_master.php?sample_excel=1', $companyHeaders); ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>