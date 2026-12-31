<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['sales_exec']) && !isset($_SESSION['salesname'])) {
    header("Location: ../index.php");
    exit;
}

require_once 'db.php';
require_once __DIR__ . '/../includes/sales_uq_xml_page.php';

include 'header.php';
sales_xml_render_page($mysqli);
include 'footer.php';
