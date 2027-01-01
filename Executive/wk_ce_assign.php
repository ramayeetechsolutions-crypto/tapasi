<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require 'db.php';
$wk_ce_uq_is_tl_or_subtl = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_uq_wk_ce_stage') {
    define('WK_CE_UQ_AJAX_ONLY', true);
    require __DIR__ . '/../includes/wk_ce/wk_ce_uq_assign_view.php';
    exit;
}
require 'header.php';
require __DIR__ . '/../includes/wk_ce/wk_ce_uq_assign_view.php';
?>
</body>
</html>
