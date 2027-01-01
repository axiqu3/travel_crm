<?php
require_once __DIR__ . '/session_bootstrap.php';
td_start_session();

if (!function_exists('td_is_ajax_request')) {
    function td_is_ajax_request() {
        $xrw = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
        if ($xrw === 'xmlhttprequest') {
            return true;
        }
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        if (strpos($accept, 'application/json') !== false) {
            return true;
        }
        $sec_dest = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? ''));
        $sec_mode = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? ''));
        if ($sec_dest === 'empty' && in_array($sec_mode, ['cors', 'same-origin'], true)) {
            return true;
        }
        $script_base = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if (
            isset($_POST['ajax']) || isset($_GET['ajax']) ||
            isset($_POST['ajax_extract_item']) || isset($_GET['ajax_search_sales']) ||
            strpos($script_base, 'ajax_') === 0 ||
            strpos($script_base, 'search_') === 0 ||
            $script_base === 'poll_messages.php'
        ) {
            return true;
        }
        return false;
    }
}

function check_auth($required_role = null) {
    $current_script = $_SERVER['SCRIPT_NAME'];
    $base_url = "/";
    if (stripos($current_script, '/admin_page/') !== false) {
        $parts = preg_split('~/admin_page/~i', $current_script);
        $base_url = $parts[0] . "/";
    } elseif (stripos($current_script, '/user_page/') !== false) {
        $parts = preg_split('~/user_page/~i', $current_script);
        $base_url = $parts[0] . "/";
    }

    if (!isset($_SESSION['user_id'])) {
        if (td_is_ajax_request()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'status' => 'error',
                'code' => 'SESSION_EXPIRED',
                'message' => 'Your session has expired. Please log in again.',
                'login_url' => $base_url . 'login.php',
            ]);
            exit;
        }
        header("Location: " . $base_url . "login.php");
        exit;
    }

    // Check if profile is completed for non-admin users
    if ($_SESSION['user_role'] !== 'admin' && (!isset($_SESSION['profile_completed']) || $_SESSION['profile_completed'] == 0)) {
        // Allow access to complete_profile.php and logout.php, redirect everything else
        if (strpos($current_script, 'complete_profile.php') === false && strpos($current_script, 'logout.php') === false) {
            if (td_is_ajax_request()) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'status' => 'error',
                    'code' => 'PROFILE_INCOMPLETE',
                    'message' => 'Please complete your profile to continue.',
                    'redirect_url' => $base_url . 'user_page/complete_profile.php',
                ]);
                exit;
            }
            header("Location: " . $base_url . "user_page/complete_profile.php");
            exit;
        }
    }

    if ($required_role !== null && $_SESSION['user_role'] !== $required_role) {
        if (td_is_ajax_request()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'status' => 'error',
                'code' => 'SESSION_EXPIRED',
                'message' => 'Your session has expired or access is unauthorized. Please log in again.',
                'login_url' => $base_url . 'login.php',
            ]);
            exit;
        }
        // Enforce role check if specified (e.g. admin restriction)
        header("Location: " . $base_url . "login.php");
        exit;
    }
}
?>
