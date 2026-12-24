<?php
require_once(__DIR__ . "/../../includes/db.php");
require_once(__DIR__ . "/../../includes/auth.php");
check_auth('admin');

$td_is_admin = true;
require_once(__DIR__ . "/../../includes/views/google_sheets_settings_view.php");
