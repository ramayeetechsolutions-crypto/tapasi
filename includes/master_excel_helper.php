<?php
/**
 * Shared Excel Import & Export Helper for Super Admin Master Pages
 * Supports .xlsx (via SimpleXLSX) and .csv for import, and .xls HTML-table export for Excel download.
 */
require_once __DIR__ . '/excel_activity_logger.php';

if (!function_exists('tapasi_parse_spreadsheet')) {
    function tapasi_parse_spreadsheet(string $tmpPath, string $originalName): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext === 'csv') {
            $rows = [];
            if (($handle = @fopen($tmpPath, 'r')) !== false) {
                while (($data = fgetcsv($handle)) !== false) {
                    $rows[] = $data;
                }
                fclose($handle);
            }
            if (empty($rows)) {
                return ['ok' => false, 'error' => 'CSV file is empty or unreadable.'];
            }
            if (isset($GLOBALS['mysqli']) && $GLOBALS['mysqli'] instanceof mysqli) {
                tapasi_log_excel_activity($GLOBALS['mysqli'], 'Import', basename((string)($_SERVER['PHP_SELF'] ?? '')), $originalName, max(0, count($rows) - 1));
            }
            return ['ok' => true, 'rows' => $rows];
        }

        if ($ext === 'xlsx') {
            $libPath = dirname(__DIR__) . '/simplexlsx-master/src/SimpleXLSX.php';
            if (!file_exists($libPath)) {
                $libPath = dirname(__DIR__) . '/simplexlsx-master/SimpleXLSX.php';
            }
            if (!file_exists($libPath)) {
                return ['ok' => false, 'error' => 'SimpleXLSX library not found.'];
            }
            require_once $libPath;
            $xlsx = \Shuchkin\SimpleXLSX::parse($tmpPath);
            if (!$xlsx) {
                return ['ok' => false, 'error' => 'Failed to parse XLSX: ' . \Shuchkin\SimpleXLSX::parseError()];
            }
            $parsedRows = $xlsx->rows();
            if (isset($GLOBALS['mysqli']) && $GLOBALS['mysqli'] instanceof mysqli) {
                tapasi_log_excel_activity($GLOBALS['mysqli'], 'Import', basename((string)($_SERVER['PHP_SELF'] ?? '')), $originalName, max(0, count($parsedRows) - 1));
            }
            return ['ok' => true, 'rows' => $parsedRows];
        }

        return ['ok' => false, 'error' => 'Please upload a valid .xlsx or .csv file.'];
    }
}

if (!function_exists('tapasi_output_csv')) {
    function tapasi_output_csv(string $filename, array $headers, array $rows): void
    {
        if (ob_get_level() > 0) {
            @ob_end_clean();
        }
        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
        if (stripos($safeName, '_sample') === false && isset($GLOBALS['mysqli']) && $GLOBALS['mysqli'] instanceof mysqli) {
            tapasi_log_excel_activity($GLOBALS['mysqli'], 'Export', basename((string)($_SERVER['PHP_SELF'] ?? '')), $safeName, count($rows));
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }
}

if (!function_exists('tapasi_output_excel_xls')) {
    function tapasi_output_excel_xls(string $filename, array $headers, array $rows): void
    {
        if (ob_get_level() > 0) {
            @ob_end_clean();
        }
        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
        if (isset($GLOBALS['mysqli']) && $GLOBALS['mysqli'] instanceof mysqli) {
            tapasi_log_excel_activity($GLOBALS['mysqli'], 'Export', basename((string)($_SERVER['PHP_SELF'] ?? '')), $safeName, count($rows));
        }
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        echo "\xEF\xBB\xBF";
        echo '<html><head><meta charset="UTF-8"></head><body>';
        echo '<table border="1" cellspacing="0" cellpadding="5">';
        echo '<thead><tr style="background-color:#495057;color:#ffffff;font-weight:bold;">';
        foreach ($headers as $h) {
            echo '<th>' . htmlspecialchars((string)$h, ENT_QUOTES, 'UTF-8') . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($rows as $row) {
            echo '<tr>';
            foreach ($row as $cell) {
                echo '<td>' . htmlspecialchars((string)$cell, ENT_QUOTES, 'UTF-8') . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></body></html>';
        exit;
    }
}

if (!function_exists('tapasi_render_import_modal')) {
    function tapasi_render_import_modal(string $modalId, string $title, string $sampleUrl, array $columns): void
    {
        ?>
        <div class="modal fade" id="<?= htmlspecialchars($modalId, ENT_QUOTES, 'UTF-8') ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form method="post" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="import_excel">
                        <div class="modal-header bg-primary text-white">
                            <h5 class="modal-title"><i class="fas fa-file-import me-2"></i><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-info small py-2 mb-3">
                                <div class="fw-semibold mb-1"><i class="fas fa-info-circle me-1"></i>Expected Columns (in order):</div>
                                <div><?= htmlspecialchars(implode(' | ', $columns), ENT_QUOTES, 'UTF-8') ?></div>
                            </div>
                            <div class="mb-3">
                                <a href="<?= htmlspecialchars($sampleUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-success btn-sm">
                                    <i class="fas fa-download me-1"></i>Download Sample Excel
                                </a>
                            </div>
                            <div class="mb-2">
                                <label class="form-label fw-semibold">Select Excel / CSV File <span class="text-danger">*</span></label>
                                <input type="file" name="excel_file" class="form-control" accept=".xlsx,.csv" required>
                                <small class="text-muted">Supported formats: .xlsx, .csv (Row 1 = Header, skipped automatically)</small>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-upload me-1"></i>Import Now</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }
}
