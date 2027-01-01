<?php
if (!function_exists('td_start_session')) {
    function td_start_session() {
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }

        $lifetime = 86400; // 24 hours
        @ini_set('session.gc_maxlifetime', (string) $lifetime);
        @ini_set('session.cookie_lifetime', (string) $lifetime);

        $custom_save_path = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'travel_crm_sessions_' . substr(md5(__DIR__), 0, 8);
        if (!is_dir($custom_save_path)) {
            @mkdir($custom_save_path, 0750, true);
        }
        if (is_dir($custom_save_path) && is_writable($custom_save_path)) {
            @session_save_path($custom_save_path);
        }

        $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443')
            || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

        @session_set_cookie_params([
            'lifetime' => $lifetime,
            'path' => '/',
            'secure' => $is_https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();

        // Sliding cookie expiration: refresh session cookie at most once per hour for active users
        $now = time();
        if (isset($_SESSION['user_id']) && ($now - (int) ($_SESSION['_cookie_refreshed_at'] ?? 0)) >= 3600) {
            $_SESSION['_cookie_refreshed_at'] = $now;
            if (!headers_sent()) {
                @setcookie(session_name(), session_id(), [
                    'expires' => $now + $lifetime,
                    'path' => '/',
                    'secure' => $is_https,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
        }
    }
}
