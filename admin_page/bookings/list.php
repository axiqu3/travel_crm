<?php
require_once(__DIR__ . "/../../includes/db.php");
require_once(__DIR__ . "/../../includes/auth.php");

$booking_is_user_page = stripos((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/user_page/bookings/') !== false;
if ($booking_is_user_page) {
    check_auth();
} else {
    check_auth('admin');
}

$td_is_admin = (($_SESSION['user_role'] ?? '') === 'admin') && !$booking_is_user_page;
require_once(__DIR__ . "/../../includes/views/entries_view.php");
