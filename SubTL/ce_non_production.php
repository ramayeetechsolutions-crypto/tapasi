<?php
require 'db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Handle AJAX update_process before header output
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_process') {
    require __DIR__ . '/../ce_non_production_common.php';
    exit;
}
include 'header.php';
require __DIR__ . '/../ce_non_production_common.php';
?>
</body>
</html>
