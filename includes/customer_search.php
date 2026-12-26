<?php

if (!function_exists('search_active_customer_master')) {
    /**
     * Search the shared customer master.
     *
     * Customer suggestions are intentionally not scoped by created_by: every
     * authenticated booking user must be able to select any active master record.
     */
    function search_active_customer_master($db, $query, $limit = 25, $customer_type = '') {
        $query = trim((string) $query);
        $limit = max(1, min(100, (int) $limit));
        $role = strtolower(trim((string) ($_SESSION['user_role'] ?? '')));
        $uid = $role === 'staff' ? (int) ($_SESSION['client_user_id'] ?? 0) : (int) ($_SESSION['user_id'] ?? 0);
        $userFilter = ($role !== 'admin' && $uid > 0) ? " AND user_id = $uid " : '';

        if ($query === '') {
            $sql = "SELECT id, code, name, mobile, email, company_name
                    FROM customer_master
                    WHERE status = 'Active' $userFilter
                    ORDER BY (CASE WHEN sort_order > 0 THEN 0 ELSE 1 END) ASC, sort_order ASC, name ASC, id DESC
                    LIMIT $limit";
            $stmt = mysqli_prepare($db, $sql);
            if (!$stmt) {
                return [];
            }
        } else {
            $search = '%' . $query . '%';
            $sql = "SELECT id, code, name, mobile, email, company_name
                    FROM customer_master
                    WHERE status = 'Active' $userFilter
                      AND (
                            name LIKE ?
                         OR code LIKE ?
                         OR mobile LIKE ?
                         OR company_name LIKE ?
                      )
                    ORDER BY (CASE WHEN sort_order > 0 THEN 0 ELSE 1 END) ASC, sort_order ASC, name ASC, id DESC
                    LIMIT $limit";
            $stmt = mysqli_prepare($db, $sql);
            if (!$stmt) {
                return [];
            }
            mysqli_stmt_bind_param($stmt, 'ssss', $search, $search, $search, $search);
        }

        $results = [];

        if (mysqli_stmt_execute($stmt)) {
            $result = mysqli_stmt_get_result($stmt);
            while ($row = mysqli_fetch_assoc($result)) {
                $results[] = [
                    'id' => (int) $row['id'],
                    'code' => (string) ($row['code'] ?? ''),
                    'name' => (string) $row['name'],
                    'mobile' => (string) ($row['mobile'] ?? ''),
                    'email' => (string) ($row['email'] ?? ''),
                    'company_name' => (string) ($row['company_name'] ?? ''),
                ];
            }
        }

        mysqli_stmt_close($stmt);
        return $results;
    }
}

if (!function_exists('booking_customer_type_allows_creation')) {
    function booking_customer_type_allows_creation($customer_type = '') {
        return true;
    }
}

if (!function_exists('booking_selected_customer_master_id')) {
    /**
     * Return the selected active master ID when the selected ID and name match.
     */
    function booking_selected_customer_master_id($db, $customer_id, $name, $customer_type = '') {
        $customer_id = (int) $customer_id;
        $name = trim((string) $name);
        if ($customer_id < 1 || $name === '') {
            return 0;
        }

        $stmt = mysqli_prepare(
            $db,
            "SELECT id
             FROM customer_master
             WHERE id = ? AND name = ? AND status = 'Active'
             LIMIT 1"
        );
        if (!$stmt) {
            return 0;
        }

        mysqli_stmt_bind_param($stmt, 'is', $customer_id, $name);
        $resolved_id = 0;
        if (mysqli_stmt_execute($stmt)) {
            $result = mysqli_stmt_get_result($stmt);
            $customer = mysqli_fetch_assoc($result);
            if ($customer) {
                $resolved_id = (int) $customer['id'];
            }
        }

        mysqli_stmt_close($stmt);
        return $resolved_id;
    }
}

if (!function_exists('search_active_suppliers')) {
    function search_active_suppliers($db, $query, $limit = 25) {
        $query = trim((string) $query);
        $limit = max(1, min(100, (int) $limit));
        $role = strtolower(trim((string) ($_SESSION['user_role'] ?? '')));
        $uid = $role === 'staff' ? (int) ($_SESSION['client_user_id'] ?? 0) : (int) ($_SESSION['user_id'] ?? 0);
        $userFilter = ($role !== 'admin' && $uid > 0) ? " AND user_id = $uid " : '';

        if ($query === '') {
            $sql = "SELECT id, code, name, mobile, email, location
                    FROM suppliers
                    WHERE status = 'Active' $userFilter
                    ORDER BY (CASE WHEN sort_order > 0 THEN 0 ELSE 1 END) ASC, sort_order ASC, name ASC, id DESC
                    LIMIT $limit";
            $stmt = mysqli_prepare($db, $sql);
            if (!$stmt) {
                return [];
            }
        } else {
            $search = '%' . $query . '%';
            $sql = "SELECT id, code, name, mobile, email, location
                    FROM suppliers
                    WHERE status = 'Active' $userFilter
                      AND (
                            name LIKE ?
                         OR code LIKE ?
                         OR mobile LIKE ?
                         OR location LIKE ?
                      )
                    ORDER BY (CASE WHEN sort_order > 0 THEN 0 ELSE 1 END) ASC, sort_order ASC, name ASC, id DESC
                    LIMIT $limit";
            $stmt = mysqli_prepare($db, $sql);
            if (!$stmt) {
                return [];
            }
            mysqli_stmt_bind_param($stmt, 'ssss', $search, $search, $search, $search);
        }

        $results = [];
        if (mysqli_stmt_execute($stmt)) {
            $result = mysqli_stmt_get_result($stmt);
            while ($row = mysqli_fetch_assoc($result)) {
                $results[] = [
                    'id' => (int) $row['id'],
                    'code' => (string) ($row['code'] ?? ''),
                    'name' => (string) $row['name'],
                    'mobile' => (string) ($row['mobile'] ?? ''),
                    'email' => (string) ($row['email'] ?? ''),
                    'location' => (string) ($row['location'] ?? ''),
                ];
            }
        }
        mysqli_stmt_close($stmt);
        return $results;
    }
}
