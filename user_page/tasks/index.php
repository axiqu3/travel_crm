<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
check_auth();
header('Location: ../bookings/list.php');
exit;
require __DIR__ . '/../../admin_page/tasks/index.php';

