<?php
// ===============================================
// 1. DATABASE CONNECTION SETUP
// ===============================================
require_once 'db.php';
require_once __DIR__ . '/../includes/master_excel_helper.php';

if (isset($_GET['export_excel']) || isset($_GET['sample_excel']) || ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import_excel')) {
    if (session_status() === PHP_SESSION_NONE) { session_start(); }

    if (isset($_GET['sample_excel'])) {
        tapasi_output_csv('client_invoices_sample.csv', ['Client Folder Name'], [['Sample_Client_2026']]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import_excel') {
        if (empty($_FILES['excel_file']['tmp_name'])) {
            header("Location: client_invoices.php?msg=" . urlencode('Please select an Excel/CSV file.') . "&type=danger");
            exit;
        }
        $parsed = tapasi_parse_spreadsheet($_FILES['excel_file']['tmp_name'], $_FILES['excel_file']['name'] ?? '');
        if (!$parsed['ok']) {
            header("Location: client_invoices.php?msg=" . urlencode($parsed['error']) . "&type=danger");
            exit;
        }
        $baseInv = __DIR__ . '/invoices';
        if (!is_dir($baseInv)) { @mkdir($baseInv, 0777, true); }
        $added = 0; $skipped = 0;
        foreach ($parsed['rows'] as $idx => $r) {
            if ($idx === 0) continue;
            $fname = preg_replace('/[^a-zA-Z0-9 _.-]/', '', trim((string)($r[0] ?? '')));
            if ($fname === '' || $fname === '.' || $fname === '..') { $skipped++; continue; }
            $targetDir = $baseInv . '/' . $fname;
            if (!is_dir($targetDir) && @mkdir($targetDir, 0777, true)) {
                $added++;
            } else {
                $skipped++;
            }
        }
        header("Location: client_invoices.php?msg=" . urlencode("Import completed: $added folder(s) created, $skipped skipped.") . "&type=" . ($added > 0 ? 'success' : 'warning'));
        exit;
    }

    if (isset($_GET['export_excel'])) {
        $rows = [];
        $dir = __DIR__ . '/invoices';
        if (is_dir($dir)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile() && strtolower($file->getExtension()) === 'pdf') {
                    $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($dir))), '/');
                    $folder = dirname($rel);
                    $folderName = ($folder === '.') ? 'Root Directory' : basename($folder);
                    $isInv = (stripos($file->getFilename(), 'invoice') !== false) ? 'Invoice' : 'Journal';
                    $rows[] = [$folderName, $file->getFilename(), $isInv, $rel];
                }
            }
        }
        tapasi_output_excel_xls('client_invoices_' . date('Ymd') . '.xls', ['Folder', 'Filename', 'Type', 'Relative Path'], $rows);
    }
}

require_once 'header.php';

// ===============================================
// 2. FILE SYSTEM LISTING LOGIC
// ===============================================

// Set the base directory relative to index.php (assuming index.php is next to 'invoices/')
$upload_dir = 'invoices'; // No trailing slash here for cleaner path manipulation
$unique_invoices = [];

// Get search term from URL parameter
$search_term = isset($_GET['search']) ? trim($_GET['search']) : '';

/**
* Recursively find all PDF files in directory and subdirectories
* $base_dir_len is used to efficiently calculate the relative path.
*/
function findPdfFilesRecursively($dir, &$results = [], $base_dir_len = 0) {
    if ($base_dir_len === 0) {
        // Calculate the length of the base directory path plus one for the directory separator
        $base_dir_len = strlen($dir) + 1;
    }

    $files = scandir($dir);
    
    foreach ($files as $file) {
        if ($file === '.' || $file === '..') continue;
        
        $path = $dir . '/' . $file;
        
        if (is_dir($path)) {
            // Recursively search subdirectories, passing the base directory length
            findPdfFilesRecursively($path, $results, $base_dir_len);
        } elseif (is_file($path) && pathinfo($path, PATHINFO_EXTENSION) === 'pdf') {
            
            // Calculate relative path by stripping the base directory path
            $relative_path = substr($path, $base_dir_len); 
            $relative_path = ltrim($relative_path, '/'); // Ensure no leading slash

            // basename() for the folder name ensures we only get the last folder part
            $folder_path = dirname($relative_path);
            
            // Clean up the folder name to ensure we only group by the client/date part,
            // handling cases where the file might be in a complex or root path.
            $clean_folder_name = ($folder_path === '.') ? '' : basename($folder_path);

            $results[] = [
                'relative_path' => $relative_path,
                'filename' => basename($path),
                'folder' => $clean_folder_name
            ];
        }
    }
    
    return $results;
}

## A. Fetch from File System (Recursive Search)
if (is_dir($upload_dir)) {
    $pdf_files = findPdfFilesRecursively($upload_dir);

    foreach ($pdf_files as $file_info) {
        $unique_invoices[$file_info['relative_path']] = $file_info;
    }
}

// Group invoices by folder for better organization
$invoices_by_folder = [];
foreach ($unique_invoices as $invoice) {
    // The 'folder' key now holds the dynamic client folder name (e.g., 'ClientA_2024-10')
    $folder = $invoice['folder'] ?: 'Root Directory'; // Group files directly in 'invoices/' into a 'Root Directory' group
    
    if (!isset($invoices_by_folder[$folder])) {
        $invoices_by_folder[$folder] = [];
    }
    $invoices_by_folder[$folder][] = $invoice;
}

// Apply search filter (This logic remains correct)
if (!empty($search_term)) {
    $filtered_invoices_by_folder = [];
    foreach ($invoices_by_folder as $folder_name => $invoices) {
        // Search in folder name (case-insensitive)
        if (stripos($folder_name, $search_term) !== false) {
            $filtered_invoices_by_folder[$folder_name] = $invoices;
        } else {
            // Also search in filenames within the folder
            $filtered_files = [];
            foreach ($invoices as $invoice) {
                if (stripos($invoice['filename'], $search_term) !== false) {
                    $filtered_files[] = $invoice;
                }
            }
            if (!empty($filtered_files)) {
                $filtered_invoices_by_folder[$folder_name] = $filtered_files;
            }
        }
    }
    $invoices_by_folder = $filtered_invoices_by_folder;
}

// Sort folders alphabetically
ksort($invoices_by_folder);

// Count totals
$total_folders = count($invoices_by_folder);
$total_files = 0;
foreach ($invoices_by_folder as $invoices) {
    $total_files += count($invoices);
}

// We don't need the DB connection open for file operations, so close it
if (isset($mysqli) && $mysqli) {
    $mysqli->close();
}

// ===============================================
// 3. HTML DISPLAY
// ===============================================
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Super Admin: Available Invoice Files</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f8f9fa; }
        .container { max-width: 1200px; margin: 0 auto; background: transparent; padding: 0; box-shadow: none; border: none; }
        .invoices-card { background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.06); border: 1px solid #e9ecef; }
        .search-section { background: #e7f3ff; padding: 20px; border-radius: 8px; margin-bottom: 25px; }
        .search-form { display: flex; gap: 10px; align-items: center; }
        .search-input { flex: 1; padding: 10px 15px; border: 2px solid #007bff; border-radius: 25px; font-size: 16px; outline: none; }
        .search-button { background: #007bff; color: white; border: 1px solid transparent; padding: 9px 20px; border-radius: 25px; cursor: pointer; font-size: 16px; line-height: 1.5; display: inline-flex; align-items: center; box-sizing: border-box; }
        .clear-button { background: transparent; color: #6c757d; border: 1px solid #6c757d; padding: 9px 20px; border-radius: 25px; cursor: pointer; font-size: 16px; line-height: 1.5; text-decoration: none; display: inline-flex; align-items: center; box-sizing: border-box; transition: all 0.2s ease; }
        .clear-button:hover { background: #6c757d; color: #ffffff; text-decoration: none; }
        .folder-section { margin-bottom: 30px; padding: 15px; border: 1px solid #ddd; border-radius: 5px; background: #f9f9f9; }
        .folder-header { background: #707981; color: white; padding: 10px 15px; margin: -15px -15px 15px -15px; border-radius: 5px 5px 0 0; font-weight: bold; display: flex; justify-content: space-between; align-items: center; }
        .file-list { list-style: none; padding: 0; margin: 0; }
        .file-item { padding: 8px 0; border-bottom: 1px solid #eee; display: flex; justify-content: space-between; align-items: center; }
        .download-link {
            color: #198754 !important;
            background: transparent !important;
            border: none !important;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 4px 10px;
            border-radius: 6px;
            font-weight: 500;
            transition: background-color 0.2s ease, color 0.2s ease;
        }
        .download-link:hover {
            background-color: #198754 !important;
            color: #ffffff !important;
            text-decoration: none;
        }
        .download-link .file-icon,
        .download-link i {
            color: #198754 !important;
            transition: color 0.2s ease;
        }
        .download-link:hover .file-icon,
        .download-link:hover i {
            color: #ffffff !important;
        }
        .download-link:hover .highlight {
            background-color: rgba(255, 255, 255, 0.24);
            color: #ffffff;
        }
        .highlight {
            background-color: #fef3c7;
            color: #92400e;
            padding: 1px 5px;
            border-radius: 4px;
            font-weight: 700;
        }
        .folder-header .highlight {
            background-color: rgba(255, 255, 255, 0.22);
            color: #ffffff !important;
            border: 1px solid rgba(255, 255, 255, 0.35);
            padding: 1px 6px;
            border-radius: 4px;
            font-weight: 700;
        }
        .summary {
            margin-bottom: 14px;
            color: #495057;
            font-size: 0.92rem;
        }
        .search-results-info {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-left: 4px solid #0d6efd;
            border-radius: 8px;
            padding: 12px 16px;
            margin-bottom: 18px;
        }
        .search-results-info h3 {
            font-size: 1rem !important;
            margin: 0 0 4px 0;
        }
        .search-results-info p {
            margin: 0;
            font-size: 0.88rem;
            color: #64748b;
        }
        
        /* Send Invoice button styles */
        .send-invoice-btn { 
            background: transparent !important; 
            color: #198754 !important; 
            border: 1px solid transparent !important; 
            padding: 5px 12px; 
            border-radius: 6px; 
            cursor: pointer; 
            font-size: 13px; 
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: background-color 0.18s ease, color 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
        }
        .send-invoice-btn i {
            color: #198754 !important;
            transition: color 0.18s ease;
        }
        .send-invoice-btn:hover {
            background-color: #198754 !important;
            border-color: #198754 !important;
            color: #ffffff !important;
            box-shadow: 0 2px 6px rgba(25, 135, 84, 0.28);
            text-decoration: none;
        }
        .send-invoice-btn:hover i {
            color: #ffffff !important;
        }
        
        .journal-tag {
            display: inline-block; 
            width: 110px; 
            text-align: center; 
            color: white; 
            font-size: 12px; 
            background: linear-gradient(135deg, #ff4b2b, #ff416c); 
            padding: 2px 0px; 
            border-radius: 8px; 
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }
    </style>
    <script>
        function highlightText(text, searchTerm) {
            if (!searchTerm) return text;
            const escapedTerm = searchTerm.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            const regex = new RegExp(`(${escapedTerm})`, 'gi');
            return text.replace(regex, '<span class="highlight">$1</span>');
        }

        document.addEventListener('DOMContentLoaded', function() {
            const searchTerm = '<?php echo addslashes($search_term); ?>';
            if (searchTerm) {
                // Highlight folder names
                document.querySelectorAll('.folder-name-text').forEach(span => {
                    span.innerHTML = highlightText(span.textContent, searchTerm);
                });

                // Highlight file names
                document.querySelectorAll('.download-link').forEach(link => {
                    const icon = link.querySelector('.file-icon');
                    const iconHtml = icon ? icon.outerHTML : '';
                    let originalText = link.textContent.trim();
                    if (icon) {
                        const iconText = icon.textContent;
                        originalText = originalText.substring(iconText.length).trim();
                    }
                    link.innerHTML = iconHtml + ' ' + highlightText(originalText, searchTerm);
                });
            }
        });
    </script>
</head>
<body>
    <div class="container main-content" style="max-width: 1200px; margin: 0 auto; padding: 0;">
        <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
            <h4 class="mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important;"><i class="fas fa-folder me-2"></i>Client Completed Journals & Invoice</h4>
            <div class="d-flex gap-2">
                <a href="client_invoices.php?export_excel=1" class="btn btn-success btn-sm fw-semibold"><i class="fas fa-file-excel me-1"></i> Export Excel</a>
                <button type="button" class="btn btn-info btn-sm fw-semibold text-white" data-bs-toggle="modal" data-bs-target="#importClientInvModal"><i class="fas fa-file-import me-1"></i> Import Excel</button>
            </div>
        </div>
        <?php if (!empty($_GET['msg'])): ?>
        <div class="alert alert-<?= htmlspecialchars($_GET['type'] ?? 'info') ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($_GET['msg']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <div class="invoices-card">
            <div class="search-section">
            <form method="GET" class="search-form">
                <input
                    type="text"
                    name="search"
                    class="search-input"
                    placeholder="Search by client name, folder name, or filename..."
                    value="<?php echo htmlspecialchars($search_term); ?>"
                >
                <button type="submit" class="search-button"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                <?php if (!empty($search_term)): ?>
                    <a href="?" class="clear-button"><i class="fas fa-undo me-1"></i> Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="summary">
            <strong>Total Folders:</strong> <?php echo $total_folders; ?> |
            <strong>Total Files:</strong> <?php echo $total_files; ?>
            <?php if (!empty($search_term)): ?>
                | <strong>Search Results for:</strong> "<em><?php echo htmlspecialchars($search_term); ?></em>"
            <?php endif; ?>
        </div>

        <?php if (!empty($search_term) && empty($invoices_by_folder)): ?>
            <div class="search-results-info">
                <h3>🔍 No results found for "<?php echo htmlspecialchars($search_term); ?>"</h3>
                <p>Try searching with different terms or <a href="?">clear the search</a> to see all files.</p>
            </div>
        <?php elseif (empty($invoices_by_folder)): ?>
            <div class="empty-message">
                <p>No invoice files found in the system.</p>
                <p>Check if the **invoices/** directory exists and contains PDF files.</p>
            </div>
        <?php else: ?>
            <?php if (!empty($search_term)): ?>
                <div class="search-results-info">
                    <h3>🔍 Search Results for "<?php echo htmlspecialchars($search_term); ?>"</h3>
                    <p>Found <?php echo $total_folders; ?> folder(s) with <?php echo $total_files; ?> matching file(s).</p>
                </div>
            <?php endif; ?>

            <?php foreach ($invoices_by_folder as $folder_name => $invoices): ?>
                <div class="folder-section">
                    <div class="folder-header">
                        <span class="folder-name-text">
                            📁 <?php echo htmlspecialchars($folder_name); ?>
                        </span>
                          
                        <span>
                            <span style="font-size: 0.9em; margin-right: 15px;">
                                (<?php echo count($invoices); ?> file<?php echo count($invoices) !== 1 ? 's' : ''; ?>)
                            </span>
                        </span>
                    </div>
                    

                    <ul class="file-list">
                        <?php foreach ($invoices as $invoice): ?>
                            <li class="file-item">
                                <div>
                                    <a href="download.php?file=<?php echo urlencode($invoice['relative_path']); ?>" class="download-link" target="_blank">
                                        <span class="file-icon"><i class="fas fa-file-pdf"></i></span>
                                        <?php echo htmlspecialchars($invoice['filename']); ?>
                                    </a>
                                </div>

                                <?php
                                // --- CONDITIONAL LOGIC: ONLY DISPLAY BUTTON IF FILENAME STARTS WITH 'INV' ---
                                if (str_starts_with($invoice['filename'], 'INV')) {
                                ?>
                                    <a href="send_client_invoices.php?file=<?php echo urlencode($invoice['relative_path']); ?>&client=<?php echo urlencode($folder_name); ?>" 
                                       class="send-invoice-btn" 
                                       onclick="return confirm('Send the file <?php echo addslashes($invoice['filename']); ?> to client <?php echo addslashes($folder_name); ?>?');">
                                        <i class="fas fa-envelope"></i> Send Invoice
                                    </a>
                                <?php 
                                } else {
                                    // Display Journal tag for non-invoice files
                                    echo '<b><span class="journal-tag">Journal</span></b>';
                                }
                                ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
        </div>
    </div>
    <?php tapasi_render_import_modal('importClientInvModal', 'Import Client Folders', 'client_invoices.php?sample_excel=1', ['Client Folder Name']); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>