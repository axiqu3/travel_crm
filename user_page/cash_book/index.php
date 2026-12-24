<?php
require_once(__DIR__ . "/../../includes/db.php");
require_once(__DIR__ . "/../../includes/auth.php");
check_auth();

$td_is_admin = false;
require_once(__DIR__ . "/../../includes/views/cash_book_view.php");
