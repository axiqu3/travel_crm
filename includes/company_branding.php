<?php

if (!function_exists('td_company_logo_public_path')) {
    function td_company_logo_public_path($path) {
        $path = str_replace('\\', '/', trim((string) $path));
        return preg_match('~^uploads/company_logos/[a-zA-Z0-9._-]+$~', $path)
            ? $path
            : '';
    }
}

if (!function_exists('td_delete_company_logo_file')) {
    function td_delete_company_logo_file($path) {
        $safe_path = td_company_logo_public_path($path);
        if ($safe_path === '') {
            return;
        }
        $full_path = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $safe_path);
        if (is_file($full_path)) {
            @unlink($full_path);
        }
    }
}

if (!function_exists('td_upload_company_logo')) {
    function td_upload_company_logo($file, $user_id = 0) {
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return ['ok' => true, 'uploaded' => false, 'path' => ''];
        }

        $upload_error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($upload_error !== UPLOAD_ERR_OK) {
            $message = ($upload_error === UPLOAD_ERR_INI_SIZE || $upload_error === UPLOAD_ERR_FORM_SIZE)
                ? 'Company logo file is too large (max 5MB).'
                : 'Failed to upload company logo.';
            return ['ok' => false, 'uploaded' => false, 'path' => '', 'message' => $message];
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size < 1 || $size > 5 * 1024 * 1024) {
            return ['ok' => false, 'uploaded' => false, 'path' => '', 'message' => 'Company logo must be 5MB or smaller.'];
        }

        $tmp_path = (string) ($file['tmp_name'] ?? '');
        if ($tmp_path === '' || !is_uploaded_file($tmp_path)) {
            return ['ok' => false, 'uploaded' => false, 'path' => '', 'message' => 'Uploaded company logo could not be verified.'];
        }

        $image_info = @getimagesize($tmp_path);
        $mime = is_array($image_info) ? (string) ($image_info['mime'] ?? '') : '';
        $allowed_mimes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];
        if (!isset($allowed_mimes[$mime])) {
            return ['ok' => false, 'uploaded' => false, 'path' => '', 'message' => 'Use a PNG, JPG, WebP, or GIF image for the company logo.'];
        }

        $upload_dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'company_logos';
        if (!is_dir($upload_dir) && !@mkdir($upload_dir, 0755, true) && !is_dir($upload_dir)) {
            return ['ok' => false, 'uploaded' => false, 'path' => '', 'message' => 'Could not create company logo directory.'];
        }

        $prefix_id = max(0, (int) $user_id);
        $filename = 'logo_' . ($prefix_id > 0 ? $prefix_id . '_' : '') . bin2hex(random_bytes(8)) . '.' . $allowed_mimes[$mime];
        $dest_path = $upload_dir . DIRECTORY_SEPARATOR . $filename;
        if (!@move_uploaded_file($tmp_path, $dest_path)) {
            return ['ok' => false, 'uploaded' => false, 'path' => '', 'message' => 'Could not save uploaded company logo.'];
        }

        return [
            'ok' => true,
            'uploaded' => true,
            'path' => 'uploads/company_logos/' . $filename,
        ];
    }
}

if (!function_exists('td_get_user_branding')) {
    function td_get_user_branding($db, $user_id) {
        $user_id = (int) $user_id;
        if ($user_id < 1 || !($db instanceof mysqli)) {
            return ['company_name' => '', 'company_logo' => ''];
        }

        $stmt = @mysqli_prepare($db, 'SELECT company_name, company_logo, parent_user_id FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return ['company_name' => '', 'company_logo' => ''];
        }

        $company_name = '';
        $company_logo = '';
        $parent_user_id = 0;
        mysqli_stmt_bind_param($stmt, 'i', $user_id);
        if (mysqli_stmt_execute($stmt)) {
            $res = mysqli_stmt_get_result($stmt);
            $row = $res ? mysqli_fetch_assoc($res) : null;
            if ($row) {
                $company_name = trim((string) ($row['company_name'] ?? ''));
                $parent_user_id = (int) ($row['parent_user_id'] ?? 0);
                $candidate_logo = td_company_logo_public_path($row['company_logo'] ?? '');
                if ($candidate_logo !== '') {
                    $full_path = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $candidate_logo);
                    if (is_file($full_path)) {
                        $company_logo = $candidate_logo;
                    }
                }
            }
        }
        mysqli_stmt_close($stmt);

        if ($parent_user_id > 0 && ($company_name === '' || $company_logo === '')) {
            $parent_branding = td_get_user_branding($db, $parent_user_id);
            if ($company_name === '') {
                $company_name = $parent_branding['company_name'];
            }
            if ($company_logo === '') {
                $company_logo = $parent_branding['company_logo'];
            }
        }

        return [
            'company_name' => $company_name,
            'company_logo' => $company_logo,
        ];
    }
}
