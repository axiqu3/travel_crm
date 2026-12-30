<?php

/**
 * Server-side Google Sheets API v4 integration (Service Account JWT + cURL).
 * Credentials remain strictly on the server and are never exposed to frontend JS.
 */

require_once __DIR__ . '/booking_export.php';

define('GSHEETS_DEFAULT_CREDENTIALS_FILE', __DIR__ . '/secrets/google_service_account.json');
define('GSHEETS_LOCAL_CONFIG_FILE', __DIR__ . '/google_sheets.local.php');

function gsheets_headers() {
    return array_values(booking_export_columns('entries'));
}

function gsheets_last_column_letter() {
    return booking_export_column_name(count(gsheets_headers()));
}

function gsheets_full_range_a1() {
    return 'A:' . gsheets_last_column_letter();
}

function gsheets_header_range_a1() {
    return 'A1:' . gsheets_last_column_letter() . '1';
}

function gsheets_sanitize_tab_name($name, $fallback = 'Sheet1') {
    $clean = trim((string) $name);
    $clean = preg_replace('/[\[\]\*\?:\/\\\\]+/', ' ', $clean);
    $clean = trim(preg_replace('/\s+/', ' ', $clean));
    if ($clean === '' || strcasecmp($clean, 'History') === 0) {
        $clean = trim((string) $fallback) ?: 'Sheet1';
    }
    if (function_exists('mb_substr')) {
        $clean = mb_substr($clean, 0, 95, 'UTF-8');
    } else {
        $clean = substr($clean, 0, 95);
    }
    return trim($clean) ?: 'Sheet1';
}

function gsheets_resolve_booking_client($db, array $booking) {
    $client_id = (int) ($booking['client_id'] ?? 0);
    $client_name = '';

    if ($client_id > 0) {
        $res = mysqli_query($db, "SELECT name FROM users WHERE id = $client_id LIMIT 1");
        if ($res && ($row = mysqli_fetch_assoc($res))) {
            $client_name = trim((string) ($row['name'] ?? ''));
        }
    }

    if ($client_id === 0 && !empty($booking['created_by_user_id'])) {
        $uid = (int) $booking['created_by_user_id'];
        $res = mysqli_query($db, "SELECT u.id, u.role, u.name, u.parent_user_id, p.name AS parent_name FROM users u LEFT JOIN users p ON p.id = u.parent_user_id WHERE u.id = $uid LIMIT 1");
        if ($res && ($row = mysqli_fetch_assoc($res))) {
            if (!empty($row['parent_user_id'])) {
                $client_id = (int) $row['parent_user_id'];
                $client_name = trim((string) ($row['parent_name'] ?? ''));
            } elseif (($row['role'] ?? '') === 'agent') {
                $client_id = (int) $row['id'];
                $client_name = trim((string) ($row['name'] ?? ''));
            }
        }
    }

    if ($client_id === 0) {
        foreach (['assigned_user', 'created_by'] as $uname_field) {
            $uname = trim((string) ($booking[$uname_field] ?? ''));
            if ($uname === '') {
                continue;
            }
            $safe = mysqli_real_escape_string($db, $uname);
            $res = mysqli_query($db, "SELECT u.id, u.role, u.name, u.parent_user_id, p.name AS parent_name FROM users u LEFT JOIN users p ON p.id = u.parent_user_id WHERE u.name = '$safe' LIMIT 1");
            if ($res && ($row = mysqli_fetch_assoc($res))) {
                if (!empty($row['parent_user_id'])) {
                    $client_id = (int) $row['parent_user_id'];
                    $client_name = trim((string) ($row['parent_name'] ?? ''));
                    break;
                }
                if (($row['role'] ?? '') === 'agent') {
                    $client_id = (int) $row['id'];
                    $client_name = trim((string) ($row['name'] ?? ''));
                    break;
                }
            }
        }
    }

    return [
        'client_id' => $client_id,
        'client_name' => $client_name,
    ];
}

function gsheets_resolve_client_sheet_name($db, array $booking, $default_sheet_name = 'Sheet1') {
    $resolved = gsheets_resolve_booking_client($db, $booking);
    $client_name = $resolved['client_name'] !== '' ? $resolved['client_name'] : $default_sheet_name;
    return gsheets_sanitize_tab_name($client_name, $default_sheet_name);
}

function gsheets_extract_spreadsheet_id($input) {
    $raw = trim((string) $input);
    if ($raw === '') {
        return '';
    }
    if (preg_match('~docs\.google\.com/spreadsheets/d/([a-zA-Z0-9-_]+)~i', $raw, $m)) {
        return $m[1];
    }
    if (preg_match('/^[a-zA-Z0-9-_]{15,120}$/', $raw)) {
        return $raw;
    }
    return '';
}

function gsheets_format_sheet_range($sheet_name, $cell_range = null) {
    $name = trim((string) $sheet_name) ?: 'Sheet1';
    $escaped = str_replace("'", "''", $name);
    $range = $cell_range !== null ? $cell_range : gsheets_full_range_a1();
    return "'" . $escaped . "'!" . $range;
}

function gsheets_get_config($db) {
    $config = [
        'enabled' => false,
        'spreadsheet_id' => '',
        'sheet_name' => 'Sheet1',
        'credentials_path' => GSHEETS_DEFAULT_CREDENTIALS_FILE,
        'service_account_email' => '',
        'credentials_configured' => false,
    ];

    $res = mysqli_query($db, "SELECT `key`, `value` FROM settings WHERE `key` IN ('gsheets_enabled', 'gsheets_spreadsheet_id', 'gsheets_sheet_name', 'gsheets_service_account_email', 'gsheets_credentials_path')");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $k = $row['key'];
            $v = (string) ($row['value'] ?? '');
            if ($k === 'gsheets_enabled') {
                $config['enabled'] = ($v === '1' || strtolower($v) === 'true');
            } elseif ($k === 'gsheets_spreadsheet_id') {
                $config['spreadsheet_id'] = trim($v);
            } elseif ($k === 'gsheets_sheet_name' && trim($v) !== '') {
                $config['sheet_name'] = trim($v);
            } elseif ($k === 'gsheets_service_account_email') {
                $config['service_account_email'] = trim($v);
            } elseif ($k === 'gsheets_credentials_path' && trim($v) !== '') {
                $config['credentials_path'] = trim($v);
            }
        }
    }

    if (is_file(GSHEETS_LOCAL_CONFIG_FILE)) {
        $local = require GSHEETS_LOCAL_CONFIG_FILE;
        if (is_array($local)) {
            foreach (['enabled', 'spreadsheet_id', 'sheet_name', 'credentials_path', 'service_account_email'] as $key) {
                if (array_key_exists($key, $local) && $local[$key] !== '' && $local[$key] !== null) {
                    $config[$key] = $key === 'enabled' ? (bool) $local[$key] : $local[$key];
                }
            }
        }
    }

    $creds = gsheets_load_credentials($config);
    if ($creds['ok']) {
        $config['credentials_configured'] = true;
        $config['service_account_email'] = $creds['data']['client_email'];
    }

    return $config;
}

function gsheets_load_credentials($config) {
    $path = $config['credentials_path'] ?? GSHEETS_DEFAULT_CREDENTIALS_FILE;
    if (!is_string($path) || $path === '' || !is_file($path) || !is_readable($path)) {
        return ['ok' => false, 'error' => 'Service account credentials JSON file not found.'];
    }
    $raw = file_get_contents($path);
    if ($raw === false || trim($raw) === '') {
        return ['ok' => false, 'error' => 'Service account credentials file is empty.'];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return ['ok' => false, 'error' => 'Service account credentials file is not valid JSON.'];
    }
    if (($data['type'] ?? '') !== 'service_account' || empty($data['client_email']) || empty($data['private_key'])) {
        return ['ok' => false, 'error' => 'JSON must be a Google Service Account key with client_email and private_key.'];
    }
    return ['ok' => true, 'data' => $data];
}

function gsheets_upsert_setting($db, $key, $value) {
    $stmt = mysqli_prepare($db, "INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, 'ss', $key, $value);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $ok;
}

function gsheets_save_config($db, $enabled, $spreadsheet_input, $sheet_name, $service_account_json = '') {
    $spreadsheet_id = gsheets_extract_spreadsheet_id($spreadsheet_input);
    if ($spreadsheet_input !== '' && $spreadsheet_id === '') {
        return ['ok' => false, 'error' => 'Invalid Spreadsheet ID or Google Sheets URL.'];
    }

    $sheet_name = trim((string) $sheet_name) ?: 'Sheet1';
    $enabled_val = $enabled ? '1' : '0';

    if (trim((string) $service_account_json) !== '') {
        $parsed = json_decode($service_account_json, true);
        if (!is_array($parsed) || ($parsed['type'] ?? '') !== 'service_account' || empty($parsed['client_email']) || empty($parsed['private_key'])) {
            return ['ok' => false, 'error' => 'Invalid Google Service Account JSON. Make sure you pasted the full JSON key file.'];
        }
        if (!function_exists('openssl_pkey_get_private') || !@openssl_pkey_get_private($parsed['private_key'])) {
            return ['ok' => false, 'error' => 'The private_key in the JSON could not be parsed by OpenSSL.'];
        }

        $secrets_dir = dirname(GSHEETS_DEFAULT_CREDENTIALS_FILE);
        if (!is_dir($secrets_dir)) {
            @mkdir($secrets_dir, 0750, true);
        }
        if (file_put_contents(GSHEETS_DEFAULT_CREDENTIALS_FILE, json_encode($parsed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) === false) {
            return ['ok' => false, 'error' => 'Unable to write credentials file on the server.'];
        }
        @chmod(GSHEETS_DEFAULT_CREDENTIALS_FILE, 0600);
        gsheets_upsert_setting($db, 'gsheets_service_account_email', (string) $parsed['client_email']);
        gsheets_upsert_setting($db, 'gsheets_credentials_path', GSHEETS_DEFAULT_CREDENTIALS_FILE);
    }

    gsheets_upsert_setting($db, 'gsheets_enabled', $enabled_val);
    gsheets_upsert_setting($db, 'gsheets_spreadsheet_id', $spreadsheet_id);
    gsheets_upsert_setting($db, 'gsheets_sheet_name', $sheet_name);

    return ['ok' => true, 'spreadsheet_id' => $spreadsheet_id, 'sheet_name' => $sheet_name];
}

function gsheets_get_client_configs($db) {
    $clients = [];
    $res = mysqli_query($db, "SELECT id, name, email, status FROM users WHERE role = 'agent' ORDER BY name ASC, id ASC");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $cid = (int) $row['id'];
            $clients[$cid] = [
                'client_id' => $cid,
                'name' => trim((string) ($row['name'] ?? '')),
                'email' => trim((string) ($row['email'] ?? '')),
                'status' => trim((string) ($row['status'] ?? 'Active')),
                'spreadsheet_id' => '',
                'sheet_name' => 'Sheet1',
            ];
        }
    }

    $sres = mysqli_query($db, "SELECT `key`, `value` FROM settings WHERE `key` LIKE 'gsheets_client_spreadsheet_%' OR `key` LIKE 'gsheets_client_sheet_name_%'");
    if ($sres) {
        while ($srow = mysqli_fetch_assoc($sres)) {
            $k = (string) ($srow['key'] ?? '');
            $v = trim((string) ($srow['value'] ?? ''));
            if (preg_match('/^gsheets_client_spreadsheet_(\d+)$/', $k, $m)) {
                $cid = (int) $m[1];
                if (isset($clients[$cid])) {
                    $clients[$cid]['spreadsheet_id'] = $v;
                }
            } elseif (preg_match('/^gsheets_client_sheet_name_(\d+)$/', $k, $m)) {
                $cid = (int) $m[1];
                if (isset($clients[$cid]) && $v !== '') {
                    $clients[$cid]['sheet_name'] = $v;
                }
            }
        }
    }

    return array_values($clients);
}

function gsheets_save_client_configs($db, array $client_inputs) {
    foreach ($client_inputs as $cid_raw => $vals) {
        $cid = (int) $cid_raw;
        if ($cid <= 0 || !is_array($vals)) {
            continue;
        }
        $raw_ss = trim((string) ($vals['spreadsheet_id'] ?? ''));
        $ss_id = gsheets_extract_spreadsheet_id($raw_ss);
        if ($raw_ss !== '' && $ss_id === '') {
            return ['ok' => false, 'error' => "Invalid Spreadsheet ID or Google Sheets URL for client #$cid."];
        }
        $tab_name = gsheets_sanitize_tab_name((string) ($vals['sheet_name'] ?? 'Sheet1'), 'Sheet1');
        gsheets_upsert_setting($db, 'gsheets_client_spreadsheet_' . $cid, $ss_id);
        gsheets_upsert_setting($db, 'gsheets_client_sheet_name_' . $cid, $tab_name);
    }
    return ['ok' => true];
}

function gsheets_resolve_booking_target($db, array $booking, array $config) {
    $resolved = gsheets_resolve_booking_client($db, $booking);
    $cid = (int) ($resolved['client_id'] ?? 0);
    if ($cid > 0) {
        $ss_key = 'gsheets_client_spreadsheet_' . $cid;
        $tab_key = 'gsheets_client_sheet_name_' . $cid;
        $client_ss = '';
        $client_tab = 'Sheet1';
        $res = mysqli_query($db, "SELECT `key`, `value` FROM settings WHERE `key` IN ('$ss_key', '$tab_key')");
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                if ($row['key'] === $ss_key) {
                    $client_ss = trim((string) ($row['value'] ?? ''));
                } elseif ($row['key'] === $tab_key && trim((string) ($row['value'] ?? '')) !== '') {
                    $client_tab = gsheets_sanitize_tab_name((string) $row['value'], 'Sheet1');
                }
            }
        }
        if ($client_ss !== '') {
            return [
                'spreadsheet_id' => $client_ss,
                'sheet_name' => $client_tab,
                'client_id' => $cid,
                'client_name' => $resolved['client_name'],
                'is_client_sheet' => true,
            ];
        }
    }

    return [
        'spreadsheet_id' => (string) ($config['spreadsheet_id'] ?? ''),
        'sheet_name' => gsheets_resolve_client_sheet_name($db, $booking, $config['sheet_name'] ?? 'Sheet1'),
        'client_id' => $cid,
        'client_name' => $resolved['client_name'],
        'is_client_sheet' => false,
    ];
}

function gsheets_base64url_encode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function gsheets_get_access_token($config) {
    if (!function_exists('openssl_sign')) {
        return ['ok' => false, 'error' => 'PHP OpenSSL extension is required for Google Sheets authentication.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'PHP cURL extension is required for Google Sheets API requests.'];
    }

    $creds_res = gsheets_load_credentials($config);
    if (!$creds_res['ok']) {
        return $creds_res;
    }
    $creds = $creds_res['data'];

    $cache_key = sha1(($creds['client_email'] ?? '') . '|' . ($creds['private_key_id'] ?? ''));
    $cache_file = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'td_gsheets_tok_' . $cache_key . '.json';
    if (is_file($cache_file)) {
        $cached = json_decode((string) @file_get_contents($cache_file), true);
        if (is_array($cached) && !empty($cached['access_token']) && (int) ($cached['expires_at'] ?? 0) > (time() + 120)) {
            return ['ok' => true, 'access_token' => $cached['access_token']];
        }
    }

    $now = time();
    $token_uri = $creds['token_uri'] ?? 'https://oauth2.googleapis.com/token';
    $header = gsheets_base64url_encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claims = gsheets_base64url_encode(json_encode([
        'iss' => $creds['client_email'],
        'scope' => 'https://www.googleapis.com/auth/spreadsheets',
        'aud' => $token_uri,
        'iat' => $now,
        'exp' => $now + 3600,
    ]));

    $signing_input = $header . '.' . $claims;
    $signature = '';
    if (!@openssl_sign($signing_input, $signature, $creds['private_key'], OPENSSL_ALGO_SHA256)) {
        return ['ok' => false, 'error' => 'Failed to sign JWT using service account private key.'];
    }
    $jwt = $signing_input . '.' . gsheets_base64url_encode($signature);

    $ch = curl_init($token_uri);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]),
    ]);

    $resp = curl_exec($ch);
    $curl_err = curl_error($ch);
    $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false) {
        return ['ok' => false, 'error' => 'OAuth connection error: ' . $curl_err];
    }

    $json = json_decode($resp, true);
    if ($http_code < 200 || $http_code >= 300 || empty($json['access_token'])) {
        $msg = $json['error_description'] ?? ($json['error'] ?? ('HTTP ' . $http_code));
        return ['ok' => false, 'error' => 'Google OAuth error: ' . $msg];
    }

    $expires_in = max(60, (int) ($json['expires_in'] ?? 3600));
    @file_put_contents($cache_file, json_encode([
        'access_token' => $json['access_token'],
        'expires_at' => $now + $expires_in,
    ]));

    return ['ok' => true, 'access_token' => $json['access_token']];
}

function gsheets_api_request($method, $url, $access_token, $payload = null) {
    $ch = curl_init($url);
    $headers = [
        'Authorization: Bearer ' . $access_token,
        'Accept: application/json',
    ];
    $opts = [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 12,
    ];
    if ($payload !== null) {
        $json_body = json_encode($payload);
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_POSTFIELDS] = $json_body;
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);

    $resp = curl_exec($ch);
    $curl_err = curl_error($ch);
    $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false) {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'Network error: ' . $curl_err];
    }

    $decoded = json_decode($resp, true);
    if ($http_code < 200 || $http_code >= 300) {
        $api_msg = $decoded['error']['message'] ?? ('Google Sheets API HTTP ' . $http_code);
        return ['ok' => false, 'status' => $http_code, 'data' => $decoded, 'error' => $api_msg];
    }

    return ['ok' => true, 'status' => $http_code, 'data' => $decoded, 'error' => ''];
}

function gsheets_build_sale_row($booking) {
    $prepared = booking_export_prepare_bookings([$booking]);
    $row_data = $prepared[0] ?? $booking;
    $columns = booking_export_columns('entries');
    $values = [];
    foreach ($columns as $field => $heading) {
        $val = booking_export_field_value($row_data, $field);
        $values[] = $val === null ? '' : $val;
    }
    return $values;
}

function gsheets_row_matches($existing_row, $target_row) {
    if (!is_array($existing_row) || empty($existing_row)) {
        return false;
    }
    $key_indices = [0, 16, 17, 19, 23, 25];
    foreach ($key_indices as $i) {
        $a = trim((string) ($existing_row[$i] ?? ''));
        $b = trim((string) ($target_row[$i] ?? ''));
        if ($b !== '' && is_numeric($b)) {
            $a_clean = str_replace(',', '', $a);
            $a_num = is_numeric($a_clean) ? round((float) $a_clean, 2) : null;
            $b_num = round((float) $b, 2);
            if ($a_num === null || abs($a_num - $b_num) > 0.009) {
                return false;
            }
        } elseif ($a !== $b) {
            return false;
        }
    }
    return true;
}

function gsheets_ensure_sheet_tab($spreadsheet_id, $sheet_name, $access_token) {
    $url = "https://sheets.googleapis.com/v4/spreadsheets/" . rawurlencode($spreadsheet_id) . "?fields=properties.title,sheets.properties(sheetId,title)";
    $meta = gsheets_api_request('GET', $url, $access_token);
    if (!$meta['ok']) {
        return $meta;
    }

    $title = $meta['data']['properties']['title'] ?? 'Spreadsheet';
    $tabs = [];
    $tab_ids = [];
    foreach (($meta['data']['sheets'] ?? []) as $sheet) {
        if (!empty($sheet['properties']['title'])) {
            $t = $sheet['properties']['title'];
            $tabs[] = $t;
            $tab_ids[$t] = $sheet['properties']['sheetId'] ?? null;
        }
    }

    foreach ($tabs as $existing_tab) {
        if (strcasecmp($existing_tab, $sheet_name) === 0) {
            return ['ok' => true, 'title' => $title, 'sheet_name' => $existing_tab, 'sheet_id' => $tab_ids[$existing_tab] ?? null, 'tabs' => $tabs];
        }
    }

    foreach ($tabs as $existing_tab) {
        if (strlen($existing_tab) >= 3 && (stripos($sheet_name, $existing_tab) === 0 || stripos($existing_tab, $sheet_name) === 0)) {
            return ['ok' => true, 'title' => $title, 'sheet_name' => $existing_tab, 'sheet_id' => $tab_ids[$existing_tab] ?? null, 'tabs' => $tabs];
        }
    }

    $batch_url = "https://sheets.googleapis.com/v4/spreadsheets/" . rawurlencode($spreadsheet_id) . ":batchUpdate";
    $add_res = gsheets_api_request('POST', $batch_url, $access_token, [
        'requests' => [
            [
                'addSheet' => [
                    'properties' => [
                        'title' => $sheet_name,
                    ],
                ],
            ],
        ],
    ]);
    if (!$add_res['ok']) {
        return $add_res;
    }

    $new_sheet_id = $add_res['data']['replies'][0]['addSheet']['properties']['sheetId'] ?? null;
    $tabs[] = $sheet_name;
    return ['ok' => true, 'title' => $title, 'sheet_name' => $sheet_name, 'sheet_id' => $new_sheet_id, 'tabs' => $tabs];
}

function gsheets_format_header_row($spreadsheet_id, $sheet_id, $col_count, $access_token) {
    if ($sheet_id === null) {
        return;
    }
    $batch_url = "https://sheets.googleapis.com/v4/spreadsheets/" . rawurlencode($spreadsheet_id) . ":batchUpdate";
    gsheets_api_request('POST', $batch_url, $access_token, [
        'requests' => [
            [
                'repeatCell' => [
                    'range' => [
                        'sheetId' => (int) $sheet_id,
                        'startRowIndex' => 0,
                        'startColumnIndex' => 0,
                        'endColumnIndex' => (int) $col_count,
                    ],
                    'cell' => [
                        'userEnteredFormat' => [
                            'textFormat' => [
                                'bold' => false,
                            ],
                        ],
                    ],
                    'fields' => 'userEnteredFormat.textFormat.bold',
                ],
            ],
            [
                'updateSheetProperties' => [
                    'properties' => [
                        'sheetId' => (int) $sheet_id,
                        'gridProperties' => [
                            'frozenRowCount' => 0,
                        ],
                    ],
                    'fields' => 'gridProperties.frozenRowCount',
                ],
            ],
            [
                'autoResizeDimensions' => [
                    'dimensions' => [
                        'sheetId' => (int) $sheet_id,
                        'dimension' => 'COLUMNS',
                        'startIndex' => 0,
                        'endIndex' => (int) $col_count,
                    ],
                ],
            ],
        ],
    ]);
}

function gsheets_ensure_header($spreadsheet_id, $sheet_name, $access_token, $sheet_id = null) {
    $headers = gsheets_headers();
    $header_a1 = gsheets_header_range_a1();
    $header_range = rawurlencode(gsheets_format_sheet_range($sheet_name, $header_a1));
    $get_url = "https://sheets.googleapis.com/v4/spreadsheets/" . rawurlencode($spreadsheet_id) . "/values/{$header_range}";
    $res = gsheets_api_request('GET', $get_url, $access_token);
    if (!$res['ok']) {
        return $res;
    }

    $values = $res['data']['values'] ?? [];
    $first_cell = trim((string) ($values[0][0] ?? ''));
    $expected_first = trim((string) ($headers[0] ?? 'Ticket Number'));
    if (empty($values) || empty($values[0]) || $first_cell !== $expected_first) {
        $put_url = "https://sheets.googleapis.com/v4/spreadsheets/" . rawurlencode($spreadsheet_id) . "/values/{$header_range}?valueInputOption=RAW";
        $put_res = gsheets_api_request('PUT', $put_url, $access_token, [
            'range' => gsheets_format_sheet_range($sheet_name, $header_a1),
            'majorDimension' => 'ROWS',
            'values' => [$headers],
        ]);
        if (!$put_res['ok']) {
            return $put_res;
        }
        gsheets_format_header_row($spreadsheet_id, $sheet_id, count($headers), $access_token);
    }
    return ['ok' => true];
}

function gsheets_find_duplicate_row($spreadsheet_id, $sheet_name, $access_token, $sale_row) {
    $full_a1 = gsheets_full_range_a1();
    $last_col = gsheets_last_column_letter();
    $range = rawurlencode(gsheets_format_sheet_range($sheet_name, $full_a1));
    $url = "https://sheets.googleapis.com/v4/spreadsheets/" . rawurlencode($spreadsheet_id) . "/values/{$range}";
    $res = gsheets_api_request('GET', $url, $access_token);
    if (!$res['ok']) {
        return ['ok' => false, 'found' => false];
    }

    $rows = $res['data']['values'] ?? [];
    foreach ($rows as $idx => $row) {
        if ($idx === 0) {
            continue;
        }
        if (gsheets_row_matches($row, $sale_row)) {
            $row_num = $idx + 1;
            return ['ok' => true, 'found' => true, 'range' => gsheets_format_sheet_range($sheet_name, "A{$row_num}:{$last_col}{$row_num}")];
        }
    }
    return ['ok' => true, 'found' => false];
}

function gsheets_append_sale_row($spreadsheet_id, $sheet_name, $access_token, $sale_row) {
    $full_a1 = gsheets_full_range_a1();
    $last_col = gsheets_last_column_letter();
    $get_range = rawurlencode(gsheets_format_sheet_range($sheet_name, $full_a1));
    $get_url = "https://sheets.googleapis.com/v4/spreadsheets/" . rawurlencode($spreadsheet_id) . "/values/{$get_range}";
    $get_res = gsheets_api_request('GET', $get_url, $access_token);
    if (!$get_res['ok']) {
        return $get_res;
    }

    $rows = $get_res['data']['values'] ?? [];
    $next_row = max(2, count($rows) + 1);
    $target_a1 = "A{$next_row}:{$last_col}{$next_row}";
    $target_range_str = gsheets_format_sheet_range($sheet_name, $target_a1);
    $put_range = rawurlencode($target_range_str);
    $put_url = "https://sheets.googleapis.com/v4/spreadsheets/" . rawurlencode($spreadsheet_id) . "/values/{$put_range}?valueInputOption=USER_ENTERED";

    $res = gsheets_api_request('PUT', $put_url, $access_token, [
        'range' => $target_range_str,
        'majorDimension' => 'ROWS',
        'values' => [$sale_row],
    ]);
    if (!$res['ok']) {
        return $res;
    }
    $updated_range = $res['data']['updatedRange'] ?? $target_range_str;
    return ['ok' => true, 'updated_range' => $updated_range];
}

function gsheets_mark_booking_failed($db, $booking_id, $error_message) {
    $booking_id = (int) $booking_id;
    $err = substr(trim((string) $error_message), 0, 1000);
    $stmt = mysqli_prepare($db, "UPDATE bookings SET gsheets_sync_status = 'failed', gsheets_last_error = ?, gsheets_retry_count = gsheets_retry_count + 1, gsheets_last_attempt_at = NOW() WHERE id = ?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'si', $err, $booking_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

function gsheets_mark_booking_synced($db, $booking_id, $updated_range) {
    $booking_id = (int) $booking_id;
    $range = substr(trim((string) $updated_range), 0, 100);
    $stmt = mysqli_prepare($db, "UPDATE bookings SET gsheets_sync_status = 'synced', gsheets_synced_at = NOW(), gsheets_row_range = ?, gsheets_last_error = NULL, gsheets_last_attempt_at = NOW() WHERE id = ?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'si', $range, $booking_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

/**
 * Syncs a single booking row to Google Sheets safely without ever throwing or affecting MySQL persistence.
 * Optional $transport callable allows injecting a mock transport for automated testing.
 */
function gsheets_sync_booking($db, $booking_id, $transport = null) {
    $booking_id = (int) $booking_id;
    if ($booking_id <= 0) {
        return ['ok' => false, 'status' => 'failed', 'error' => 'Invalid booking ID.'];
    }

    try {
        $config = gsheets_get_config($db);
        if (!$config['enabled']) {
            return ['ok' => false, 'status' => 'pending', 'error' => 'Google Sheets sync is disabled.'];
        }
        if (!$config['credentials_configured']) {
            $missing_msg = 'Service Account JSON key is not uploaded yet. Upload/paste the JSON key in Google Sheets Sync settings and share your Google Sheet with its client_email as Editor.';
            gsheets_mark_booking_failed($db, $booking_id, $missing_msg);
            return ['ok' => false, 'status' => 'failed', 'error' => $missing_msg];
        }

        $res_pre = mysqli_query($db, "SELECT * FROM bookings WHERE id = $booking_id LIMIT 1");
        $booking_pre = $res_pre ? mysqli_fetch_assoc($res_pre) : null;
        if (!$booking_pre) {
            return ['ok' => false, 'status' => 'failed', 'error' => 'Booking not found.'];
        }
        $target = gsheets_resolve_booking_target($db, $booking_pre, $config);
        $target_spreadsheet_id = $target['spreadsheet_id'];
        if ($target_spreadsheet_id === '') {
            $missing_msg = 'Spreadsheet ID is missing for ' . ($target['client_name'] !== '' ? $target['client_name'] : 'this client') . ' and no default Spreadsheet ID is set in Google Sheets Sync settings.';
            gsheets_mark_booking_failed($db, $booking_id, $missing_msg);
            return ['ok' => false, 'status' => 'failed', 'error' => $missing_msg];
        }

        // Atomic claim prevents duplicate appends from concurrent requests/retries.
        $claim_sql = "UPDATE bookings SET gsheets_sync_status = 'syncing', gsheets_last_attempt_at = NOW() WHERE id = $booking_id AND gsheets_sync_status IN ('pending', 'failed') AND (gsheets_row_range IS NULL OR gsheets_row_range = '')";
        mysqli_query($db, $claim_sql);
        if (mysqli_affected_rows($db) !== 1) {
            $check_q = mysqli_query($db, "SELECT gsheets_sync_status, gsheets_row_range FROM bookings WHERE id = $booking_id LIMIT 1");
            $existing = $check_q ? mysqli_fetch_assoc($check_q) : null;
            if ($existing && ($existing['gsheets_sync_status'] === 'synced' || !empty($existing['gsheets_row_range']))) {
                return ['ok' => true, 'status' => 'synced', 'already_synced' => true, 'range' => $existing['gsheets_row_range']];
            }
            return ['ok' => false, 'status' => $existing['gsheets_sync_status'] ?? 'pending', 'error' => 'Booking is already syncing or missing.'];
        }

        $booking = $booking_pre;
        $sale_row = gsheets_build_sale_row($booking);
        $target_sheet_name = $target['sheet_name'];
        $is_retry = ((int) ($booking['gsheets_retry_count'] ?? 0)) > 0;

        if (is_callable($transport)) {
            $effective_config = array_merge($config, [
                'spreadsheet_id' => $target_spreadsheet_id,
                'sheet_name' => $target_sheet_name,
            ]);
            $result = $transport($effective_config, $booking, $sale_row, $is_retry, $target_sheet_name);
            if (!empty($result['ok'])) {
                $range = $result['updated_range'] ?? gsheets_format_sheet_range($target_sheet_name);
                gsheets_mark_booking_synced($db, $booking_id, $range);
                return ['ok' => true, 'status' => 'synced', 'range' => $range];
            }
            $err = $result['error'] ?? 'Transport sync failed.';
            gsheets_mark_booking_failed($db, $booking_id, $err);
            return ['ok' => false, 'status' => 'failed', 'error' => $err];
        }

        $tok = gsheets_get_access_token($config);
        if (!$tok['ok']) {
            gsheets_mark_booking_failed($db, $booking_id, $tok['error']);
            return ['ok' => false, 'status' => 'failed', 'error' => $tok['error']];
        }
        $access_token = $tok['access_token'];

        $tab_res = gsheets_ensure_sheet_tab($target_spreadsheet_id, $target_sheet_name, $access_token);
        if (!$tab_res['ok']) {
            gsheets_mark_booking_failed($db, $booking_id, $tab_res['error']);
            return ['ok' => false, 'status' => 'failed', 'error' => $tab_res['error']];
        }
        $target_sheet_name = $tab_res['sheet_name'];
        $target_sheet_id = $tab_res['sheet_id'] ?? null;

        $header_res = gsheets_ensure_header($target_spreadsheet_id, $target_sheet_name, $access_token, $target_sheet_id);
        if (!$header_res['ok']) {
            gsheets_mark_booking_failed($db, $booking_id, $header_res['error']);
            return ['ok' => false, 'status' => 'failed', 'error' => $header_res['error']];
        }

        if ($is_retry) {
            $dup = gsheets_find_duplicate_row($target_spreadsheet_id, $target_sheet_name, $access_token, $sale_row);
            if (!empty($dup['found'])) {
                gsheets_mark_booking_synced($db, $booking_id, $dup['range']);
                return ['ok' => true, 'status' => 'synced', 'deduplicated' => true, 'range' => $dup['range']];
            }
        }

        $append_res = gsheets_append_sale_row($target_spreadsheet_id, $target_sheet_name, $access_token, $sale_row);
        if (!$append_res['ok']) {
            gsheets_mark_booking_failed($db, $booking_id, $append_res['error']);
            return ['ok' => false, 'status' => 'failed', 'error' => $append_res['error']];
        }

        gsheets_mark_booking_synced($db, $booking_id, $append_res['updated_range']);
        return ['ok' => true, 'status' => 'synced', 'range' => $append_res['updated_range']];
    } catch (Throwable $e) {
        gsheets_mark_booking_failed($db, $booking_id, $e->getMessage());
        return ['ok' => false, 'status' => 'failed', 'error' => $e->getMessage()];
    }
}

function gsheets_retry_unsynced($db, $limit = 25, $scope_user = null, $transport = null) {
    $config = gsheets_get_config($db);
    if (!$config['enabled'] || !$config['credentials_configured']) {
        return ['attempted' => 0, 'synced' => 0, 'failed' => 0, 'errors' => ['Google Sheets is disabled or credentials are not configured.']];
    }

    $limit = max(1, min(200, (int) $limit));
    $where = ["gsheets_sync_status IN ('pending', 'failed')", "(gsheets_row_range IS NULL OR gsheets_row_range = '')"];
    if (function_exists('td_scope_sql')) {
        $scope_cond = td_scope_sql($db, $scope_user, '', 'bookings');
        if ($scope_cond !== '') {
            $where[] = ltrim(preg_replace('/^\s*AND\s+/i', '', $scope_cond));
        }
    } elseif ($scope_user !== null && $scope_user !== '' && !is_array($scope_user)) {
        $safe_user = mysqli_real_escape_string($db, $scope_user);
        $where[] = "(assigned_user = '$safe_user' OR created_by = '$safe_user')";
    }

    $sql = "SELECT id FROM bookings WHERE " . implode(' AND ', $where) . " ORDER BY id ASC LIMIT $limit";
    $res = mysqli_query($db, $sql);
    $summary = ['attempted' => 0, 'synced' => 0, 'failed' => 0, 'errors' => []];
    if (!$res) {
        return $summary;
    }

    while ($row = mysqli_fetch_assoc($res)) {
        $bid = (int) $row['id'];
        $summary['attempted']++;
        $sync_res = gsheets_sync_booking($db, $bid, $transport);
        if (!empty($sync_res['ok'])) {
            $summary['synced']++;
        } else {
            $summary['failed']++;
            $summary['errors'][] = "Booking #$bid: " . ($sync_res['error'] ?? 'Unknown error');
        }
    }
    return $summary;
}

function gsheets_count_unsynced($db, $scope_user = null) {
    $where = ["gsheets_sync_status IN ('pending', 'failed')", "(gsheets_row_range IS NULL OR gsheets_row_range = '')"];
    if (function_exists('td_scope_sql')) {
        $scope_cond = td_scope_sql($db, $scope_user, '', 'bookings');
        if ($scope_cond !== '') {
            $where[] = ltrim(preg_replace('/^\s*AND\s+/i', '', $scope_cond));
        }
    } elseif ($scope_user !== null && $scope_user !== '' && !is_array($scope_user)) {
        $safe_user = mysqli_real_escape_string($db, $scope_user);
        $where[] = "(assigned_user = '$safe_user' OR created_by = '$safe_user')";
    }
    $res = mysqli_query($db, "SELECT COUNT(*) AS cnt FROM bookings WHERE " . implode(' AND ', $where));
    return $res ? (int) (mysqli_fetch_assoc($res)['cnt'] ?? 0) : 0;
}

function gsheets_test_connection($db, $spreadsheet_id_override = null, $sheet_name_override = null) {
    $config = gsheets_get_config($db);
    $target_spreadsheet_id = $spreadsheet_id_override !== null ? trim((string) $spreadsheet_id_override) : $config['spreadsheet_id'];
    $target_sheet_name = $sheet_name_override !== null && trim((string) $sheet_name_override) !== '' ? trim((string) $sheet_name_override) : $config['sheet_name'];

    if ($target_spreadsheet_id === '') {
        return ['ok' => false, 'error' => 'Spreadsheet ID is not configured.'];
    }
    if (!$config['credentials_configured']) {
        return ['ok' => false, 'error' => 'Google Service Account JSON credentials are not configured.'];
    }

    $tok = gsheets_get_access_token($config);
    if (!$tok['ok']) {
        return $tok;
    }

    $tab_res = gsheets_ensure_sheet_tab($target_spreadsheet_id, $target_sheet_name, $tok['access_token']);
    if (!$tab_res['ok']) {
        return ['ok' => false, 'error' => $tab_res['error']];
    }

    $title = $tab_res['title'];
    $tabs = $tab_res['tabs'];
    $resolved_sheet = $tab_res['sheet_name'];
    $resolved_sheet_id = $tab_res['sheet_id'] ?? null;

    $header_res = gsheets_ensure_header($target_spreadsheet_id, $resolved_sheet, $tok['access_token'], $resolved_sheet_id);
    if (!$header_res['ok']) {
        return ['ok' => false, 'error' => 'Connected, but failed to verify header row: ' . $header_res['error']];
    }
    gsheets_format_header_row($config['spreadsheet_id'], $resolved_sheet_id, count(gsheets_headers()), $tok['access_token']);

    return [
        'ok' => true,
        'title' => $title,
        'sheet_name' => $resolved_sheet,
        'tabs' => $tabs,
    ];
}
