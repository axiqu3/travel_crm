<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
check_auth();
header('Location: ../bookings/list.php');
exit;
$enquiry_is_admin_page = false;
require __DIR__ . '/../../includes/enquiry_view_page.php';

