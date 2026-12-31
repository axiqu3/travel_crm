<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/booking_export.php';
check_auth('admin');
td_ensure_schema($db);

if (isset($_GET['download_template'])) {
    $raw_target = (string) ($_GET['download_template'] ?? 'suppliers');
    $tpl_target = in_array($raw_target, ['customers', 'banks', 'pos', 'airlines', 'supplier_cards', 'staff'], true) ? $raw_target : 'suppliers';
    $tpl_fmt = ($_GET['fmt'] ?? 'xlsx') === 'csv' ? 'csv' : 'xlsx';
    if ($tpl_target === 'customers') {
        $cols = ['Code', 'Customer Name', 'Phone', 'Email', 'Location', 'Status'];
        $sample = ['C0001', 'Sample Customer', '55001122', 'contact@example.com', 'Doha, Qatar', 'Active'];
    } elseif ($tpl_target === 'banks') {
        $cols = ['Code', 'Bank Name', 'Phone', 'Email', 'Location', 'Status'];
        $sample = ['QNB', 'Sample Bank', '55001122', 'contact@example.com', 'Doha, Qatar', 'Active'];
    } elseif ($tpl_target === 'pos') {
        $cols = ['Code', 'Account', 'Phone', 'Email', 'Location', 'Status'];
        $sample = ['CC009', 'HIMYAN', '', '', 'Doha, Qatar', 'Active'];
    } elseif ($tpl_target === 'airlines') {
        $cols = ['A/C Code', 'Air line Code', 'Numeric Code', 'Airline Name', 'Status'];
        $sample = ['QR157', 'QR', '157', 'Qatar Airways', 'Active'];
    } elseif ($tpl_target === 'supplier_cards') {
        $cols = ['Code', 'Card Name', 'Phone', 'Email', 'Location', 'Status'];
        $sample = ['CCC008', 'ADNAN CARD - 0498', '', '', 'Doha, Qatar', 'Active'];
    } elseif ($tpl_target === 'staff') {
        $cols = ['Code', 'Staff Name', 'Phone', 'Email', 'Location', 'Status'];
        $sample = ['ST001', 'ADNAN', '', '', 'Doha, Qatar', 'Active'];
    } else {
        $cols = ['Code', 'Supplier Name', 'Phone', 'Email', 'Location', 'Status'];
        $sample = ['S0001', 'Sample Supplier', '55001122', 'contact@example.com', 'Doha, Qatar', 'Active'];
    }

    if ($tpl_fmt === 'csv') {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $cols);
        fputcsv($handle, $sample);
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $tpl_target . '_import_template.csv"');
        header('Content-Length: ' . strlen($csv));
        echo $csv;
        exit;
    }

    $rows = [$cols, $sample];
    $sheetRowsXml = '';
    foreach ($rows as $rIdx => $rVals) {
        $rNum = $rIdx + 1;
        $cellsXml = '';
        foreach ($rVals as $cIdx => $cVal) {
            $colLetter = booking_export_col_name($cIdx);
            $cellsXml .= '<c r="' . $colLetter . $rNum . '" t="inlineStr"><is><t>' . booking_export_xml($cVal) . '</t></is></c>';
        }
        $sheetRowsXml .= '<row r="' . $rNum . '">' . $cellsXml . '</row>';
    }
    $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $sheetRowsXml . '</sheetData></worksheet>';
    $created = gmdate('Y-m-d\TH:i:s\Z');
    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>',
        'docProps/core.xml' => '<?xml version="1.0" encoding="UTF-8"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/"><dc:creator>Travel CRM</dc:creator><dcterms:created>' . $created . '</dcterms:created></cp:coreProperties>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Template" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
        'xl/worksheets/sheet1.xml' => $sheetXml,
    ];
    $xlsxPayload = booking_export_zip($files);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $tpl_target . '_import_template.xlsx"');
    header('Content-Length: ' . strlen($xlsxPayload));
    echo $xlsxPayload;
    exit;
}

if (empty($_SESSION['parties_csrf_token'])) {
    $_SESSION['parties_csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['parties_csrf_token'];
$current_user_name = (string) ($_SESSION['user_name'] ?? 'Admin');

$flash_message = '';
$flash_type = '';
$valid_tabs = ['suppliers', 'customers', 'banks', 'pos', 'airlines', 'supplier_cards', 'staff'];
$req_tab = (string) ($_POST['active_tab'] ?? $_GET['tab'] ?? 'suppliers');
$active_tab = in_array($req_tab, $valid_tabs, true) ? $req_tab : 'suppliers';

$selected_client_id = (int) ($_POST['client_id'] ?? $_GET['client_id'] ?? 0);
$selected_client = null;
if ($selected_client_id > 0) {
    $cstmt = mysqli_prepare($db, "SELECT id, name, email, phone, role, company_name FROM users WHERE id = ? AND role = 'agent' LIMIT 1");
    if ($cstmt) {
        mysqli_stmt_bind_param($cstmt, 'i', $selected_client_id);
        mysqli_stmt_execute($cstmt);
        $cres = mysqli_stmt_get_result($cstmt);
        $selected_client = $cres ? mysqli_fetch_assoc($cres) : null;
        mysqli_stmt_close($cstmt);
    }
    if (!$selected_client) {
        $selected_client_id = 0;
    }
}
$show_supplier_cards = ($selected_client && stripos((string) ($selected_client['name'] ?? ''), 'AZIZIYA') === false);
if (!$show_supplier_cards && $active_tab === 'supplier_cards') {
    $active_tab = 'suppliers';
}

$client_redirect = function (string $tab, string $msg) use ($selected_client_id) {
    header('Location: index.php?client_id=' . $selected_client_id . '&tab=' . rawurlencode($tab) . '&msg=' . rawurlencode($msg));
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $posted_token = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrf_token, $posted_token)) {
        $flash_message = 'Session token expired. Please try again.';
        $flash_type = 'error';
    } elseif ($selected_client_id <= 0) {
        $flash_message = 'Please select a client first.';
        $flash_type = 'error';
    } elseif (isset($_POST['save_sort_order'])) {
        $allowed_tables = ['suppliers', 'customer_master', 'banks', 'pos_accounts', 'airlines', 'supplier_cards', 'client_staff'];
        $tbl = trim((string) ($_POST['table'] ?? ''));
        $row_id = (int) ($_POST['id'] ?? 0);
        $sort_order = max(0, (int) ($_POST['sort_order'] ?? 0));
        header('Content-Type: application/json; charset=utf-8');
        if (!in_array($tbl, $allowed_tables, true) || $row_id <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Invalid request']);
            exit;
        }
        $stmt = mysqli_prepare($db, "UPDATE `$tbl` SET sort_order = ? WHERE id = ? AND user_id = ?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'iii', $sort_order, $row_id, $selected_client_id);
            $ok = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            echo json_encode(['ok' => (bool) $ok, 'sort_order' => $sort_order]);
            exit;
        }
        http_response_code(500);
        echo json_encode(['ok' => false]);
        exit;
    } elseif (isset($_POST['save_supplier'])) {
        $active_tab = 'suppliers';
        $sup_id = (int) ($_POST['supplier_id'] ?? 0);
        $code = trim((string) ($_POST['code'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        $mobile = trim((string) ($_POST['mobile'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $location = trim((string) ($_POST['location'] ?? ''));
        $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

        if ($name === '') {
            $flash_message = 'Please enter supplier name.';
            $flash_type = 'error';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $flash_message = 'Please enter a valid supplier email.';
            $flash_type = 'error';
        } else {
            $chk = mysqli_prepare($db, 'SELECT id FROM suppliers WHERE user_id = ? AND LOWER(name) = LOWER(?) AND id <> ? LIMIT 1');
            mysqli_stmt_bind_param($chk, 'isi', $selected_client_id, $name, $sup_id);
            mysqli_stmt_execute($chk);
            $chk_res = mysqli_stmt_get_result($chk);
            $exists = $chk_res && mysqli_num_rows($chk_res) > 0;
            mysqli_stmt_close($chk);

            if ($exists) {
                $flash_message = 'A supplier with this name already exists for this client.';
                $flash_type = 'error';
            } elseif ($sup_id > 0) {
                $stmt = mysqli_prepare($db, 'UPDATE suppliers SET code = ?, name = ?, mobile = ?, email = ?, location = ?, status = ? WHERE id = ? AND user_id = ?');
                mysqli_stmt_bind_param($stmt, 'ssssssii', $code, $name, $mobile, $email, $location, $status, $sup_id, $selected_client_id);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                    $safe_action = mysqli_real_escape_string($db, "Updated supplier #$sup_id ($name)");
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Suppliers', NOW())");
                    $client_redirect('suppliers', 'Supplier updated successfully.');
                }
                mysqli_stmt_close($stmt);
                $flash_message = 'Could not update supplier.';
                $flash_type = 'error';
            } else {
                $stmt = mysqli_prepare($db, 'INSERT INTO suppliers (user_id, code, name, mobile, email, location, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                mysqli_stmt_bind_param($stmt, 'isssssss', $selected_client_id, $code, $name, $mobile, $email, $location, $status, $current_user_name);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                    $safe_action = mysqli_real_escape_string($db, "Created supplier $name");
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Suppliers', NOW())");
                    $client_redirect('suppliers', 'Supplier added successfully.');
                }
                mysqli_stmt_close($stmt);
                $flash_message = 'Could not add supplier.';
                $flash_type = 'error';
            }
        }
    } elseif (isset($_POST['toggle_supplier'])) {
        $sup_id = (int) ($_POST['supplier_id'] ?? 0);
        $next_status = ($_POST['next_status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
        if ($sup_id > 0) {
            $stmt = mysqli_prepare($db, 'UPDATE suppliers SET status = ? WHERE id = ? AND user_id = ?');
            mysqli_stmt_bind_param($stmt, 'sii', $next_status, $sup_id, $selected_client_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $client_redirect('suppliers', 'Supplier status updated.');
        }
    } elseif (isset($_POST['delete_supplier'])) {
        $sup_id = (int) ($_POST['supplier_id'] ?? 0);
        if ($sup_id > 0) {
            $stmt = mysqli_prepare($db, 'DELETE FROM suppliers WHERE id = ? AND user_id = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'ii', $sup_id, $selected_client_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $client_redirect('suppliers', 'Supplier deleted.');
        }
    } elseif (isset($_POST['save_customer'])) {
        $active_tab = 'customers';
        $cust_id = (int) ($_POST['customer_id'] ?? 0);
        $code = trim((string) ($_POST['code'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        $mobile = trim((string) ($_POST['mobile'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $location = trim((string) ($_POST['location'] ?? ''));
        $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

        if ($name === '') {
            $flash_message = 'Please enter customer name.';
            $flash_type = 'error';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $flash_message = 'Please enter a valid customer email.';
            $flash_type = 'error';
        } else {
            if ($cust_id > 0) {
                $stmt = mysqli_prepare($db, 'UPDATE customer_master SET code = ?, name = ?, mobile = ?, email = ?, address = ?, status = ? WHERE id = ? AND user_id = ?');
                mysqli_stmt_bind_param($stmt, 'ssssssii', $code, $name, $mobile, $email, $location, $status, $cust_id, $selected_client_id);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                    $safe_action = mysqli_real_escape_string($db, "Updated customer #$cust_id ($name)");
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Customers', NOW())");
                    $client_redirect('customers', 'Customer updated successfully.');
                }
                mysqli_stmt_close($stmt);
                $flash_message = 'Could not update customer.';
                $flash_type = 'error';
            } else {
                $cust_type = 'Customer';
                $stmt = mysqli_prepare($db, 'INSERT INTO customer_master (user_id, customer_type, code, name, mobile, email, address, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                mysqli_stmt_bind_param($stmt, 'issssssss', $selected_client_id, $cust_type, $code, $name, $mobile, $email, $location, $status, $current_user_name);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                    $safe_action = mysqli_real_escape_string($db, "Created customer $name");
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Customers', NOW())");
                    $client_redirect('customers', 'Customer added successfully.');
                }
                mysqli_stmt_close($stmt);
                $flash_message = 'Could not add customer.';
                $flash_type = 'error';
            }
        }
    } elseif (isset($_POST['toggle_customer'])) {
        $cust_id = (int) ($_POST['customer_id'] ?? 0);
        $next_status = ($_POST['next_status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
        if ($cust_id > 0) {
            $stmt = mysqli_prepare($db, 'UPDATE customer_master SET status = ? WHERE id = ? AND user_id = ?');
            mysqli_stmt_bind_param($stmt, 'sii', $next_status, $cust_id, $selected_client_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $client_redirect('customers', 'Customer status updated.');
        }
    } elseif (isset($_POST['delete_customer'])) {
        $cust_id = (int) ($_POST['customer_id'] ?? 0);
        if ($cust_id > 0) {
            $stmt = mysqli_prepare($db, 'DELETE FROM customer_master WHERE id = ? AND user_id = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'ii', $cust_id, $selected_client_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $client_redirect('customers', 'Customer deleted.');
        }
    } elseif (isset($_POST['save_bank'])) {
        $active_tab = 'banks';
        $bank_id = (int) ($_POST['bank_id'] ?? 0);
        $code = trim((string) ($_POST['code'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        $mobile = trim((string) ($_POST['mobile'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $location = trim((string) ($_POST['location'] ?? ''));
        $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

        if ($name === '') {
            $flash_message = 'Please enter bank name.';
            $flash_type = 'error';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $flash_message = 'Please enter a valid bank email.';
            $flash_type = 'error';
        } else {
            $chk = mysqli_prepare($db, 'SELECT id FROM banks WHERE user_id = ? AND LOWER(name) = LOWER(?) AND id <> ? LIMIT 1');
            mysqli_stmt_bind_param($chk, 'isi', $selected_client_id, $name, $bank_id);
            mysqli_stmt_execute($chk);
            $chk_res = mysqli_stmt_get_result($chk);
            $exists = $chk_res && mysqli_num_rows($chk_res) > 0;
            mysqli_stmt_close($chk);

            if ($exists) {
                $flash_message = 'A bank with this name already exists for this client.';
                $flash_type = 'error';
            } elseif ($bank_id > 0) {
                $stmt = mysqli_prepare($db, 'UPDATE banks SET code = ?, name = ?, mobile = ?, email = ?, location = ?, status = ? WHERE id = ? AND user_id = ?');
                mysqli_stmt_bind_param($stmt, 'ssssssii', $code, $name, $mobile, $email, $location, $status, $bank_id, $selected_client_id);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                    $safe_action = mysqli_real_escape_string($db, "Updated bank #$bank_id ($name)");
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Banks', NOW())");
                    $client_redirect('banks', 'Bank updated successfully.');
                }
                mysqli_stmt_close($stmt);
                $flash_message = 'Could not update bank.';
                $flash_type = 'error';
            } else {
                $stmt = mysqli_prepare($db, 'INSERT INTO banks (user_id, code, name, mobile, email, location, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                mysqli_stmt_bind_param($stmt, 'isssssss', $selected_client_id, $code, $name, $mobile, $email, $location, $status, $current_user_name);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                    $safe_action = mysqli_real_escape_string($db, "Created bank $name");
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Banks', NOW())");
                    $client_redirect('banks', 'Bank added successfully.');
                }
                mysqli_stmt_close($stmt);
                $flash_message = 'Could not add bank.';
                $flash_type = 'error';
            }
        }
    } elseif (isset($_POST['toggle_bank'])) {
        $bank_id = (int) ($_POST['bank_id'] ?? 0);
        $next_status = ($_POST['next_status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
        if ($bank_id > 0) {
            $stmt = mysqli_prepare($db, 'UPDATE banks SET status = ? WHERE id = ? AND user_id = ?');
            mysqli_stmt_bind_param($stmt, 'sii', $next_status, $bank_id, $selected_client_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $client_redirect('banks', 'Bank status updated.');
        }
    } elseif (isset($_POST['delete_bank'])) {
        $bank_id = (int) ($_POST['bank_id'] ?? 0);
        if ($bank_id > 0) {
            $stmt = mysqli_prepare($db, 'DELETE FROM banks WHERE id = ? AND user_id = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'ii', $bank_id, $selected_client_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $client_redirect('banks', 'Bank deleted.');
        }
    } elseif (isset($_POST['save_pos'])) {
        $active_tab = 'pos';
        $pos_id = (int) ($_POST['pos_id'] ?? 0);
        $code = trim((string) ($_POST['code'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        $pos_category = ($_POST['pos_category'] ?? 'pos_type') === 'pos_card_type' ? 'pos_card_type' : 'pos_type';
        $mobile = trim((string) ($_POST['mobile'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $location = trim((string) ($_POST['location'] ?? ''));
        $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

        if ($name === '') {
            $flash_message = 'Please enter POS account name.';
            $flash_type = 'error';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $flash_message = 'Please enter a valid POS email.';
            $flash_type = 'error';
        } else {
            $chk = mysqli_prepare($db, 'SELECT id FROM pos_accounts WHERE user_id = ? AND LOWER(name) = LOWER(?) AND pos_category = ? AND id <> ? LIMIT 1');
            mysqli_stmt_bind_param($chk, 'issi', $selected_client_id, $name, $pos_category, $pos_id);
            mysqli_stmt_execute($chk);
            $chk_res = mysqli_stmt_get_result($chk);
            $exists = $chk_res && mysqli_num_rows($chk_res) > 0;
            mysqli_stmt_close($chk);

            if ($exists) {
                $flash_message = 'A POS account with this name and type already exists for this client.';
                $flash_type = 'error';
            } elseif ($pos_id > 0) {
                $stmt = mysqli_prepare($db, 'UPDATE pos_accounts SET code = ?, name = ?, pos_category = ?, mobile = ?, email = ?, location = ?, status = ? WHERE id = ? AND user_id = ?');
                mysqli_stmt_bind_param($stmt, 'sssssssii', $code, $name, $pos_category, $mobile, $email, $location, $status, $pos_id, $selected_client_id);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                    $safe_action = mysqli_real_escape_string($db, "Updated POS #$pos_id ($name)");
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'POS', NOW())");
                    $client_redirect('pos', 'POS account updated successfully.');
                }
                mysqli_stmt_close($stmt);
                $flash_message = 'Could not update POS account.';
                $flash_type = 'error';
            } else {
                $stmt = mysqli_prepare($db, 'INSERT INTO pos_accounts (user_id, code, name, pos_category, mobile, email, location, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                mysqli_stmt_bind_param($stmt, 'issssssss', $selected_client_id, $code, $name, $pos_category, $mobile, $email, $location, $status, $current_user_name);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                    $safe_action = mysqli_real_escape_string($db, "Created POS $name");
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'POS', NOW())");
                    $client_redirect('pos', 'POS account added successfully.');
                }
                mysqli_stmt_close($stmt);
                $flash_message = 'Could not add POS account.';
                $flash_type = 'error';
            }
        }
    } elseif (isset($_POST['toggle_pos'])) {
        $pos_id = (int) ($_POST['pos_id'] ?? 0);
        $next_status = ($_POST['next_status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
        if ($pos_id > 0) {
            $stmt = mysqli_prepare($db, 'UPDATE pos_accounts SET status = ? WHERE id = ? AND user_id = ?');
            mysqli_stmt_bind_param($stmt, 'sii', $next_status, $pos_id, $selected_client_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $client_redirect('pos', 'POS status updated.');
        }
    } elseif (isset($_POST['delete_pos'])) {
        $pos_id = (int) ($_POST['pos_id'] ?? 0);
        if ($pos_id > 0) {
            $stmt = mysqli_prepare($db, 'DELETE FROM pos_accounts WHERE id = ? AND user_id = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'ii', $pos_id, $selected_client_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $client_redirect('pos', 'POS account deleted.');
        }
    } elseif (isset($_POST['save_airline'])) {
        $active_tab = 'airlines';
        $air_id = (int) ($_POST['airline_id'] ?? 0);
        $code = trim((string) ($_POST['code'] ?? ''));
        $airline_code = trim((string) ($_POST['airline_code'] ?? ''));
        $numeric_code = trim((string) ($_POST['numeric_code'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

        if ($name === '') {
            $flash_message = 'Please enter airline name.';
            $flash_type = 'error';
        } else {
            $chk = mysqli_prepare($db, 'SELECT id FROM airlines WHERE user_id = ? AND LOWER(name) = LOWER(?) AND id <> ? LIMIT 1');
            mysqli_stmt_bind_param($chk, 'isi', $selected_client_id, $name, $air_id);
            mysqli_stmt_execute($chk);
            $chk_res = mysqli_stmt_get_result($chk);
            $exists = $chk_res && mysqli_num_rows($chk_res) > 0;
            mysqli_stmt_close($chk);

            if ($exists) {
                $flash_message = 'An airline with this name already exists for this client.';
                $flash_type = 'error';
            } elseif ($air_id > 0) {
                $stmt = mysqli_prepare($db, 'UPDATE airlines SET code = ?, airline_code = ?, numeric_code = ?, name = ?, status = ? WHERE id = ? AND user_id = ?');
                mysqli_stmt_bind_param($stmt, 'sssssii', $code, $airline_code, $numeric_code, $name, $status, $air_id, $selected_client_id);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                    $safe_action = mysqli_real_escape_string($db, "Updated airline #$air_id ($name)");
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Airlines', NOW())");
                    $client_redirect('airlines', 'Airline updated successfully.');
                }
                mysqli_stmt_close($stmt);
                $flash_message = 'Could not update airline.';
                $flash_type = 'error';
            } else {
                $stmt = mysqli_prepare($db, 'INSERT INTO airlines (user_id, code, airline_code, numeric_code, name, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
                mysqli_stmt_bind_param($stmt, 'issssss', $selected_client_id, $code, $airline_code, $numeric_code, $name, $status, $current_user_name);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                    $safe_action = mysqli_real_escape_string($db, "Created airline $name");
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Airlines', NOW())");
                    $client_redirect('airlines', 'Airline added successfully.');
                }
                mysqli_stmt_close($stmt);
                $flash_message = 'Could not add airline.';
                $flash_type = 'error';
            }
        }
    } elseif (isset($_POST['toggle_airline'])) {
        $air_id = (int) ($_POST['airline_id'] ?? 0);
        $next_status = ($_POST['next_status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
        if ($air_id > 0) {
            $stmt = mysqli_prepare($db, 'UPDATE airlines SET status = ? WHERE id = ? AND user_id = ?');
            mysqli_stmt_bind_param($stmt, 'sii', $next_status, $air_id, $selected_client_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $client_redirect('airlines', 'Airline status updated.');
        }
    } elseif (isset($_POST['delete_airline'])) {
        $air_id = (int) ($_POST['airline_id'] ?? 0);
        if ($air_id > 0) {
            $stmt = mysqli_prepare($db, 'DELETE FROM airlines WHERE id = ? AND user_id = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'ii', $air_id, $selected_client_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $client_redirect('airlines', 'Airline deleted.');
        }
    } elseif (isset($_POST['save_supplier_card'])) {
        $active_tab = 'supplier_cards';
        $sc_id = (int) ($_POST['supplier_card_id'] ?? 0);
        $code = trim((string) ($_POST['code'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        $mobile = trim((string) ($_POST['mobile'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $location = trim((string) ($_POST['location'] ?? ''));
        $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

        if ($name === '') {
            $flash_message = 'Please enter card name.';
            $flash_type = 'error';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $flash_message = 'Please enter a valid email.';
            $flash_type = 'error';
        } else {
            $chk = mysqli_prepare($db, 'SELECT id FROM supplier_cards WHERE user_id = ? AND LOWER(name) = LOWER(?) AND id <> ? LIMIT 1');
            mysqli_stmt_bind_param($chk, 'isi', $selected_client_id, $name, $sc_id);
            mysqli_stmt_execute($chk);
            $chk_res = mysqli_stmt_get_result($chk);
            $exists = $chk_res && mysqli_num_rows($chk_res) > 0;
            mysqli_stmt_close($chk);

            if ($exists) {
                $flash_message = 'A supplier card with this name already exists for this client.';
                $flash_type = 'error';
            } elseif ($sc_id > 0) {
                $stmt = mysqli_prepare($db, 'UPDATE supplier_cards SET code = ?, name = ?, mobile = ?, email = ?, location = ?, status = ? WHERE id = ? AND user_id = ?');
                mysqli_stmt_bind_param($stmt, 'ssssssii', $code, $name, $mobile, $email, $location, $status, $sc_id, $selected_client_id);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                    $safe_action = mysqli_real_escape_string($db, "Updated supplier card #$sc_id ($name)");
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Supplier Cards', NOW())");
                    $client_redirect('supplier_cards', 'Supplier card updated successfully.');
                }
                mysqli_stmt_close($stmt);
                $flash_message = 'Could not update supplier card.';
                $flash_type = 'error';
            } else {
                $stmt = mysqli_prepare($db, 'INSERT INTO supplier_cards (user_id, code, name, mobile, email, location, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                mysqli_stmt_bind_param($stmt, 'isssssss', $selected_client_id, $code, $name, $mobile, $email, $location, $status, $current_user_name);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                    $safe_action = mysqli_real_escape_string($db, "Created supplier card $name");
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Supplier Cards', NOW())");
                    $client_redirect('supplier_cards', 'Supplier card added successfully.');
                }
                mysqli_stmt_close($stmt);
                $flash_message = 'Could not add supplier card.';
                $flash_type = 'error';
            }
        }
    } elseif (isset($_POST['toggle_supplier_card'])) {
        $sc_id = (int) ($_POST['supplier_card_id'] ?? 0);
        $next_status = ($_POST['next_status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
        if ($sc_id > 0) {
            $stmt = mysqli_prepare($db, 'UPDATE supplier_cards SET status = ? WHERE id = ? AND user_id = ?');
            mysqli_stmt_bind_param($stmt, 'sii', $next_status, $sc_id, $selected_client_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $client_redirect('supplier_cards', 'Supplier card status updated.');
        }
    } elseif (isset($_POST['delete_supplier_card'])) {
        $sc_id = (int) ($_POST['supplier_card_id'] ?? 0);
        if ($sc_id > 0) {
            $stmt = mysqli_prepare($db, 'DELETE FROM supplier_cards WHERE id = ? AND user_id = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'ii', $sc_id, $selected_client_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $client_redirect('supplier_cards', 'Supplier card deleted.');
        }
    } elseif (isset($_POST['save_staff'])) {
        $active_tab = 'staff';
        $st_id = (int) ($_POST['staff_id'] ?? 0);
        $code = trim((string) ($_POST['code'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        $mobile = trim((string) ($_POST['mobile'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $location = trim((string) ($_POST['location'] ?? ''));
        $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
        $login_password = (string) ($_POST['login_password'] ?? '');

        $existing_staff_user_id = 0;
        if ($st_id > 0) {
            $su_q = mysqli_prepare($db, 'SELECT staff_user_id FROM client_staff WHERE id = ? AND user_id = ? LIMIT 1');
            if ($su_q) {
                mysqli_stmt_bind_param($su_q, 'ii', $st_id, $selected_client_id);
                mysqli_stmt_execute($su_q);
                $su_res = mysqli_stmt_get_result($su_q);
                $su_row = $su_res ? mysqli_fetch_assoc($su_res) : null;
                $existing_staff_user_id = (int) ($su_row['staff_user_id'] ?? 0);
                mysqli_stmt_close($su_q);
            }
        }

        $wants_login = ($login_password !== '' || $existing_staff_user_id > 0);
        $login_email = $email !== '' ? $email : ($code !== '' ? strtolower(preg_replace('/[^a-zA-Z0-9._-]/', '', $code)) . '@staff.local' : '');

        if ($name === '') {
            $flash_message = 'Please enter staff name.';
            $flash_type = 'error';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $flash_message = 'Please enter a valid email.';
            $flash_type = 'error';
        } elseif ($login_password !== '' && strlen($login_password) < 6) {
            $flash_message = 'Login password must be at least 6 characters.';
            $flash_type = 'error';
        } elseif ($wants_login && $login_email === '') {
            $flash_message = 'Please enter an Email or Staff Code to enable login.';
            $flash_type = 'error';
        } else {
            $chk = mysqli_prepare($db, 'SELECT id FROM client_staff WHERE user_id = ? AND LOWER(name) = LOWER(?) AND id <> ? LIMIT 1');
            mysqli_stmt_bind_param($chk, 'isi', $selected_client_id, $name, $st_id);
            mysqli_stmt_execute($chk);
            $chk_res = mysqli_stmt_get_result($chk);
            $exists = $chk_res && mysqli_num_rows($chk_res) > 0;
            mysqli_stmt_close($chk);

            $login_conflict = '';
            if (!$exists && $wants_login) {
                $uchk = mysqli_prepare($db, 'SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
                mysqli_stmt_bind_param($uchk, 'si', $login_email, $existing_staff_user_id);
                mysqli_stmt_execute($uchk);
                $ures = mysqli_stmt_get_result($uchk);
                if ($ures && mysqli_num_rows($ures) > 0) {
                    $login_conflict = 'A login account with this email already exists.';
                }
                mysqli_stmt_close($uchk);

                if ($login_conflict === '' && $code !== '') {
                    $cchk = mysqli_prepare($db, 'SELECT id FROM users WHERE staff_code = ? AND id <> ? LIMIT 1');
                    mysqli_stmt_bind_param($cchk, 'si', $code, $existing_staff_user_id);
                    mysqli_stmt_execute($cchk);
                    $cres = mysqli_stmt_get_result($cchk);
                    if ($cres && mysqli_num_rows($cres) > 0) {
                        $login_conflict = 'A login account with this Staff Code already exists.';
                    }
                    mysqli_stmt_close($cchk);
                }
            }

            if ($exists) {
                $flash_message = 'A staff member with this name already exists for this client.';
                $flash_type = 'error';
            } elseif ($login_conflict !== '') {
                $flash_message = $login_conflict;
                $flash_type = 'error';
            } elseif ($st_id > 0) {
                $stmt = mysqli_prepare($db, 'UPDATE client_staff SET code = ?, name = ?, mobile = ?, email = ?, location = ?, status = ? WHERE id = ? AND user_id = ?');
                mysqli_stmt_bind_param($stmt, 'ssssssii', $code, $name, $mobile, $email, $location, $status, $st_id, $selected_client_id);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    if ($wants_login) {
                        $staff_role = 'staff';
                        $db_code = $code !== '' ? $code : null;
                        if ($existing_staff_user_id > 0) {
                            if ($login_password !== '') {
                                $hash = password_hash($login_password, PASSWORD_DEFAULT);
                                $ustmt = mysqli_prepare($db, 'UPDATE users SET name = ?, email = ?, password = ?, role = ?, phone = ?, parent_user_id = ?, staff_code = ?, updated_by = ? WHERE id = ?');
                                mysqli_stmt_bind_param($ustmt, 'sssssissi', $name, $login_email, $hash, $staff_role, $mobile, $selected_client_id, $db_code, $current_user_name, $existing_staff_user_id);
                            } else {
                                $ustmt = mysqli_prepare($db, 'UPDATE users SET name = ?, email = ?, role = ?, phone = ?, parent_user_id = ?, staff_code = ?, updated_by = ? WHERE id = ?');
                                mysqli_stmt_bind_param($ustmt, 'ssssissi', $name, $login_email, $staff_role, $mobile, $selected_client_id, $db_code, $current_user_name, $existing_staff_user_id);
                            }
                            if ($ustmt) {
                                mysqli_stmt_execute($ustmt);
                                mysqli_stmt_close($ustmt);
                            }
                        } elseif ($login_password !== '') {
                            $hash = password_hash($login_password, PASSWORD_DEFAULT);
                            $ustmt = mysqli_prepare($db, 'INSERT INTO users (name, email, password, role, phone, parent_user_id, staff_code, profile_completed, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)');
                            if ($ustmt) {
                                mysqli_stmt_bind_param($ustmt, 'sssssiss', $name, $login_email, $hash, $staff_role, $mobile, $selected_client_id, $db_code, $current_user_name);
                                if (mysqli_stmt_execute($ustmt)) {
                                    $new_su_id = (int) mysqli_insert_id($db);
                                    mysqli_query($db, "UPDATE client_staff SET staff_user_id = $new_su_id WHERE id = $st_id AND user_id = $selected_client_id");
                                }
                                mysqli_stmt_close($ustmt);
                            }
                        }
                    }
                    $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                    $safe_action = mysqli_real_escape_string($db, "Updated staff #$st_id ($name)");
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Staff', NOW())");
                    $client_redirect('staff', 'Staff updated successfully.');
                }
                mysqli_stmt_close($stmt);
                $flash_message = 'Could not update staff.';
                $flash_type = 'error';
            } else {
                $new_su_id = null;
                if ($login_password !== '') {
                    $hash = password_hash($login_password, PASSWORD_DEFAULT);
                    $staff_role = 'staff';
                    $db_code = $code !== '' ? $code : null;
                    $ustmt = mysqli_prepare($db, 'INSERT INTO users (name, email, password, role, phone, parent_user_id, staff_code, profile_completed, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)');
                    if ($ustmt) {
                        mysqli_stmt_bind_param($ustmt, 'sssssiss', $name, $login_email, $hash, $staff_role, $mobile, $selected_client_id, $db_code, $current_user_name);
                        if (mysqli_stmt_execute($ustmt)) {
                            $new_su_id = (int) mysqli_insert_id($db);
                        }
                        mysqli_stmt_close($ustmt);
                    }
                }
                $stmt = mysqli_prepare($db, 'INSERT INTO client_staff (user_id, staff_user_id, code, name, mobile, email, location, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                mysqli_stmt_bind_param($stmt, 'iisssssss', $selected_client_id, $new_su_id, $code, $name, $mobile, $email, $location, $status, $current_user_name);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                    $safe_action = mysqli_real_escape_string($db, "Created staff $name");
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Staff', NOW())");
                    $client_redirect('staff', 'Staff added successfully.');
                }
                mysqli_stmt_close($stmt);
                if ($new_su_id) {
                    mysqli_query($db, "DELETE FROM users WHERE id = " . (int) $new_su_id . " AND role = 'staff' LIMIT 1");
                }
                $flash_message = 'Could not add staff.';
                $flash_type = 'error';
            }
        }
    } elseif (isset($_POST['toggle_staff'])) {
        $st_id = (int) ($_POST['staff_id'] ?? 0);
        $next_status = ($_POST['next_status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
        if ($st_id > 0) {
            $stmt = mysqli_prepare($db, 'UPDATE client_staff SET status = ? WHERE id = ? AND user_id = ?');
            mysqli_stmt_bind_param($stmt, 'sii', $next_status, $st_id, $selected_client_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $client_redirect('staff', 'Staff status updated.');
        }
    } elseif (isset($_POST['delete_staff'])) {
        $st_id = (int) ($_POST['staff_id'] ?? 0);
        if ($st_id > 0) {
            $su_q = mysqli_prepare($db, 'SELECT staff_user_id FROM client_staff WHERE id = ? AND user_id = ? LIMIT 1');
            $del_su_id = 0;
            if ($su_q) {
                mysqli_stmt_bind_param($su_q, 'ii', $st_id, $selected_client_id);
                mysqli_stmt_execute($su_q);
                $su_res = mysqli_stmt_get_result($su_q);
                $su_row = $su_res ? mysqli_fetch_assoc($su_res) : null;
                $del_su_id = (int) ($su_row['staff_user_id'] ?? 0);
                mysqli_stmt_close($su_q);
            }
            $stmt = mysqli_prepare($db, 'DELETE FROM client_staff WHERE id = ? AND user_id = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'ii', $st_id, $selected_client_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            if ($del_su_id > 0) {
                mysqli_query($db, "DELETE FROM users WHERE id = $del_su_id AND role = 'staff' LIMIT 1");
            }
            $client_redirect('staff', 'Staff deleted.');
        }
    } elseif (isset($_POST['import_parties'])) {
        $raw_target = (string) ($_POST['import_target'] ?? 'suppliers');
        $target = in_array($raw_target, ['customers', 'banks', 'pos', 'airlines', 'supplier_cards', 'staff'], true) ? $raw_target : 'suppliers';
        $active_tab = $target;
        $dup_mode = ($_POST['duplicate_mode'] ?? 'skip') === 'update' ? 'update' : 'skip';
        $rawRows = [];
        $preferredSheetsMap = [
            'suppliers' => ['SUPPLIER', 'SUPPLIERS'],
            'customers' => ['CUSTOMER', 'CUSTOMERS'],
            'banks' => ['BANK', 'BANKS'],
            'pos' => ['POS'],
            'airlines' => ['AIRLINE', 'AIRLINES'],
            'supplier_cards' => ['SUPPLIER CARD', 'SUEPPLIER CARD', 'SUPPLIER CARDS', 'SUEPPLIER CARDS'],
            'staff' => ['STAFF'],
        ];
        $preferredSheets = $preferredSheetsMap[$target];

        $jsonRows = trim((string) ($_POST['parsed_rows_json'] ?? ''));
        if ($jsonRows !== '') {
            $decoded = json_decode($jsonRows, true);
            if (is_array($decoded)) {
                $rawRows = $decoded;
            }
        } elseif (isset($_FILES['import_file']) && ($_FILES['import_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $tmp = (string) $_FILES['import_file']['tmp_name'];
            $origName = (string) ($_FILES['import_file']['name'] ?? '');
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            if ($ext === 'xlsx') {
                $rawRows = td_read_xlsx_rows($tmp, $preferredSheets);
            } elseif ($ext === 'csv' || $ext === 'txt') {
                $rawRows = td_read_csv_rows($tmp);
            } else {
                $flash_message = 'Unsupported file format. Please upload an .xlsx or .csv file.';
                $flash_type = 'error';
            }
        } else {
            $flash_message = 'Please select an Excel (.xlsx) or CSV file to import.';
            $flash_type = 'error';
        }

        if ($flash_type !== 'error') {
            $records = td_map_party_import_rows($rawRows);
            if (empty($records)) {
                $flash_message = 'No valid rows found in the uploaded file. Ensure Name (and optional Code) headers are present.';
                $flash_type = 'error';
            } else {
                $inserted = 0;
                $updated = 0;
                $skipped = 0;
                mysqli_begin_transaction($db);
                try {
                    foreach ($records as $rec) {
                        $rCode = $rec['code'] ?? '';
                        $rName = $rec['name'];
                        $rMobile = $rec['mobile'];
                        $rEmail = ($rec['email'] !== '' && filter_var($rec['email'], FILTER_VALIDATE_EMAIL)) ? $rec['email'] : '';
                        $rLoc = $rec['location'];
                        $rStatus = $rec['status'];

                        if ($target === 'suppliers') {
                            $chk = mysqli_prepare($db, 'SELECT id FROM suppliers WHERE user_id = ? AND LOWER(name) = LOWER(?) LIMIT 1');
                            mysqli_stmt_bind_param($chk, 'is', $selected_client_id, $rName);
                            mysqli_stmt_execute($chk);
                            $cres = mysqli_stmt_get_result($chk);
                            $erow = $cres ? mysqli_fetch_assoc($cres) : null;
                            mysqli_stmt_close($chk);

                            if ($erow) {
                                if ($dup_mode === 'update') {
                                    $eid = (int) $erow['id'];
                                    $upd = mysqli_prepare($db, "UPDATE suppliers SET code = IF(? <> '', ?, code), name = ?, mobile = IF(? <> '', ?, mobile), email = IF(? <> '', ?, email), location = IF(? <> '', ?, location), status = ? WHERE id = ? AND user_id = ?");
                                    mysqli_stmt_bind_param($upd, 'ssssssssssii', $rCode, $rCode, $rName, $rMobile, $rMobile, $rEmail, $rEmail, $rLoc, $rLoc, $rStatus, $eid, $selected_client_id);
                                    mysqli_stmt_execute($upd);
                                    mysqli_stmt_close($upd);
                                    $updated++;
                                } else {
                                    $skipped++;
                                }
                            } else {
                                $ins = mysqli_prepare($db, 'INSERT INTO suppliers (user_id, code, name, mobile, email, location, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                                mysqli_stmt_bind_param($ins, 'isssssss', $selected_client_id, $rCode, $rName, $rMobile, $rEmail, $rLoc, $rStatus, $current_user_name);
                                mysqli_stmt_execute($ins);
                                mysqli_stmt_close($ins);
                                $inserted++;
                            }
                        } elseif ($target === 'customers') {
                            $chk = mysqli_prepare($db, 'SELECT id FROM customer_master WHERE user_id = ? AND LOWER(name) = LOWER(?) LIMIT 1');
                            mysqli_stmt_bind_param($chk, 'is', $selected_client_id, $rName);
                            mysqli_stmt_execute($chk);
                            $cres = mysqli_stmt_get_result($chk);
                            $erow = $cres ? mysqli_fetch_assoc($cres) : null;
                            mysqli_stmt_close($chk);

                            if ($erow) {
                                if ($dup_mode === 'update') {
                                    $eid = (int) $erow['id'];
                                    $upd = mysqli_prepare($db, "UPDATE customer_master SET code = IF(? <> '', ?, code), name = ?, mobile = IF(? <> '', ?, mobile), email = IF(? <> '', ?, email), address = IF(? <> '', ?, address), status = ? WHERE id = ? AND user_id = ?");
                                    mysqli_stmt_bind_param($upd, 'ssssssssssii', $rCode, $rCode, $rName, $rMobile, $rMobile, $rEmail, $rEmail, $rLoc, $rLoc, $rStatus, $eid, $selected_client_id);
                                    mysqli_stmt_execute($upd);
                                    mysqli_stmt_close($upd);
                                    $updated++;
                                } else {
                                    $skipped++;
                                }
                            } else {
                                $custType = 'Customer';
                                $ins = mysqli_prepare($db, 'INSERT INTO customer_master (user_id, customer_type, code, name, mobile, email, address, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                                mysqli_stmt_bind_param($ins, 'issssssss', $selected_client_id, $custType, $rCode, $rName, $rMobile, $rEmail, $rLoc, $rStatus, $current_user_name);
                                mysqli_stmt_execute($ins);
                                mysqli_stmt_close($ins);
                                $inserted++;
                            }
                        } elseif ($target === 'banks') {
                            $chk = mysqli_prepare($db, 'SELECT id FROM banks WHERE user_id = ? AND LOWER(name) = LOWER(?) LIMIT 1');
                            mysqli_stmt_bind_param($chk, 'is', $selected_client_id, $rName);
                            mysqli_stmt_execute($chk);
                            $cres = mysqli_stmt_get_result($chk);
                            $erow = $cres ? mysqli_fetch_assoc($cres) : null;
                            mysqli_stmt_close($chk);

                            if ($erow) {
                                if ($dup_mode === 'update') {
                                    $eid = (int) $erow['id'];
                                    $upd = mysqli_prepare($db, "UPDATE banks SET code = IF(? <> '', ?, code), name = ?, mobile = IF(? <> '', ?, mobile), email = IF(? <> '', ?, email), location = IF(? <> '', ?, location), status = ? WHERE id = ? AND user_id = ?");
                                    mysqli_stmt_bind_param($upd, 'ssssssssssii', $rCode, $rCode, $rName, $rMobile, $rMobile, $rEmail, $rEmail, $rLoc, $rLoc, $rStatus, $eid, $selected_client_id);
                                    mysqli_stmt_execute($upd);
                                    mysqli_stmt_close($upd);
                                    $updated++;
                                } else {
                                    $skipped++;
                                }
                            } else {
                                $ins = mysqli_prepare($db, 'INSERT INTO banks (user_id, code, name, mobile, email, location, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                                mysqli_stmt_bind_param($ins, 'isssssss', $selected_client_id, $rCode, $rName, $rMobile, $rEmail, $rLoc, $rStatus, $current_user_name);
                                mysqli_stmt_execute($ins);
                                mysqli_stmt_close($ins);
                                $inserted++;
                            }
                        } elseif ($target === 'pos') {
                            $chk = mysqli_prepare($db, 'SELECT id FROM pos_accounts WHERE user_id = ? AND LOWER(name) = LOWER(?) LIMIT 1');
                            mysqli_stmt_bind_param($chk, 'is', $selected_client_id, $rName);
                            mysqli_stmt_execute($chk);
                            $cres = mysqli_stmt_get_result($chk);
                            $erow = $cres ? mysqli_fetch_assoc($cres) : null;
                            mysqli_stmt_close($chk);

                            if ($erow) {
                                if ($dup_mode === 'update') {
                                    $eid = (int) $erow['id'];
                                    $upd = mysqli_prepare($db, "UPDATE pos_accounts SET code = IF(? <> '', ?, code), name = ?, mobile = IF(? <> '', ?, mobile), email = IF(? <> '', ?, email), location = IF(? <> '', ?, location), status = ? WHERE id = ? AND user_id = ?");
                                    mysqli_stmt_bind_param($upd, 'ssssssssssii', $rCode, $rCode, $rName, $rMobile, $rMobile, $rEmail, $rEmail, $rLoc, $rLoc, $rStatus, $eid, $selected_client_id);
                                    mysqli_stmt_execute($upd);
                                    mysqli_stmt_close($upd);
                                    $updated++;
                                } else {
                                    $skipped++;
                                }
                            } else {
                                $ins = mysqli_prepare($db, 'INSERT INTO pos_accounts (user_id, code, name, mobile, email, location, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                                mysqli_stmt_bind_param($ins, 'isssssss', $selected_client_id, $rCode, $rName, $rMobile, $rEmail, $rLoc, $rStatus, $current_user_name);
                                mysqli_stmt_execute($ins);
                                mysqli_stmt_close($ins);
                                $inserted++;
                            }
                        } elseif ($target === 'supplier_cards') {
                            $chk = mysqli_prepare($db, 'SELECT id FROM supplier_cards WHERE user_id = ? AND LOWER(name) = LOWER(?) LIMIT 1');
                            mysqli_stmt_bind_param($chk, 'is', $selected_client_id, $rName);
                            mysqli_stmt_execute($chk);
                            $cres = mysqli_stmt_get_result($chk);
                            $erow = $cres ? mysqli_fetch_assoc($cres) : null;
                            mysqli_stmt_close($chk);

                            if ($erow) {
                                if ($dup_mode === 'update') {
                                    $eid = (int) $erow['id'];
                                    $upd = mysqli_prepare($db, "UPDATE supplier_cards SET code = IF(? <> '', ?, code), name = ?, mobile = IF(? <> '', ?, mobile), email = IF(? <> '', ?, email), location = IF(? <> '', ?, location), status = ? WHERE id = ? AND user_id = ?");
                                    mysqli_stmt_bind_param($upd, 'ssssssssssii', $rCode, $rCode, $rName, $rMobile, $rMobile, $rEmail, $rEmail, $rLoc, $rLoc, $rStatus, $eid, $selected_client_id);
                                    mysqli_stmt_execute($upd);
                                    mysqli_stmt_close($upd);
                                    $updated++;
                                } else {
                                    $skipped++;
                                }
                            } else {
                                $ins = mysqli_prepare($db, 'INSERT INTO supplier_cards (user_id, code, name, mobile, email, location, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                                mysqli_stmt_bind_param($ins, 'isssssss', $selected_client_id, $rCode, $rName, $rMobile, $rEmail, $rLoc, $rStatus, $current_user_name);
                                mysqli_stmt_execute($ins);
                                mysqli_stmt_close($ins);
                                $inserted++;
                            }
                        } elseif ($target === 'staff') {
                            $chk = mysqli_prepare($db, 'SELECT id FROM client_staff WHERE user_id = ? AND LOWER(name) = LOWER(?) LIMIT 1');
                            mysqli_stmt_bind_param($chk, 'is', $selected_client_id, $rName);
                            mysqli_stmt_execute($chk);
                            $cres = mysqli_stmt_get_result($chk);
                            $erow = $cres ? mysqli_fetch_assoc($cres) : null;
                            mysqli_stmt_close($chk);

                            if ($erow) {
                                if ($dup_mode === 'update') {
                                    $eid = (int) $erow['id'];
                                    $upd = mysqli_prepare($db, "UPDATE client_staff SET code = IF(? <> '', ?, code), name = ?, mobile = IF(? <> '', ?, mobile), email = IF(? <> '', ?, email), location = IF(? <> '', ?, location), status = ? WHERE id = ? AND user_id = ?");
                                    mysqli_stmt_bind_param($upd, 'ssssssssssii', $rCode, $rCode, $rName, $rMobile, $rMobile, $rEmail, $rEmail, $rLoc, $rLoc, $rStatus, $eid, $selected_client_id);
                                    mysqli_stmt_execute($upd);
                                    mysqli_stmt_close($upd);
                                    $updated++;
                                } else {
                                    $skipped++;
                                }
                            } else {
                                $ins = mysqli_prepare($db, 'INSERT INTO client_staff (user_id, code, name, mobile, email, location, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                                mysqli_stmt_bind_param($ins, 'isssssss', $selected_client_id, $rCode, $rName, $rMobile, $rEmail, $rLoc, $rStatus, $current_user_name);
                                mysqli_stmt_execute($ins);
                                mysqli_stmt_close($ins);
                                $inserted++;
                            }
                        } else {
                            $rAirCode = $rec['airline_code'] ?? '';
                            $rNumCode = $rec['numeric_code'] ?? '';
                            $chk = mysqli_prepare($db, 'SELECT id FROM airlines WHERE user_id = ? AND LOWER(name) = LOWER(?) LIMIT 1');
                            mysqli_stmt_bind_param($chk, 'is', $selected_client_id, $rName);
                            mysqli_stmt_execute($chk);
                            $cres = mysqli_stmt_get_result($chk);
                            $erow = $cres ? mysqli_fetch_assoc($cres) : null;
                            mysqli_stmt_close($chk);

                            if ($erow) {
                                if ($dup_mode === 'update') {
                                    $eid = (int) $erow['id'];
                                    $upd = mysqli_prepare($db, "UPDATE airlines SET code = IF(? <> '', ?, code), airline_code = IF(? <> '', ?, airline_code), numeric_code = IF(? <> '', ?, numeric_code), name = ?, status = ? WHERE id = ? AND user_id = ?");
                                    mysqli_stmt_bind_param($upd, 'ssssssssii', $rCode, $rCode, $rAirCode, $rAirCode, $rNumCode, $rNumCode, $rName, $rStatus, $eid, $selected_client_id);
                                    mysqli_stmt_execute($upd);
                                    mysqli_stmt_close($upd);
                                    $updated++;
                                } else {
                                    $skipped++;
                                }
                            } else {
                                $ins = mysqli_prepare($db, 'INSERT INTO airlines (user_id, code, airline_code, numeric_code, name, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
                                mysqli_stmt_bind_param($ins, 'issssss', $selected_client_id, $rCode, $rAirCode, $rNumCode, $rName, $rStatus, $current_user_name);
                                mysqli_stmt_execute($ins);
                                mysqli_stmt_close($ins);
                                $inserted++;
                            }
                        }
                    }
                    $labelMap = ['customers' => 'customer(s)', 'banks' => 'bank(s)', 'pos' => 'POS account(s)', 'airlines' => 'airline(s)', 'supplier_cards' => 'supplier card(s)', 'staff' => 'staff member(s)', 'suppliers' => 'supplier(s)'];
                    $moduleMap = ['customers' => 'Customers', 'banks' => 'Banks', 'pos' => 'POS', 'airlines' => 'Airlines', 'supplier_cards' => 'Supplier Cards', 'staff' => 'Staff', 'suppliers' => 'Suppliers'];
                    $label = $labelMap[$target];
                    $module = $moduleMap[$target];
                    $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                    $safe_action = mysqli_real_escape_string($db, "Excel import: $inserted added, $updated updated, $skipped skipped $label");
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', '$module', NOW())");
                    mysqli_commit($db);

                    $summary = "Imported $inserted $label";
                    if ($updated > 0) $summary .= ", updated $updated";
                    if ($skipped > 0) $summary .= ", skipped $skipped existing";
                    header('Location: index.php?client_id=' . $selected_client_id . '&tab=' . rawurlencode($target) . '&msg=' . rawurlencode($summary . '.'));
                    exit;
                } catch (Throwable $e) {
                    mysqli_rollback($db);
                    $flash_message = 'Import failed: ' . $e->getMessage();
                    $flash_type = 'error';
                }
            }
        }
    }
}

if ($flash_message === '' && !empty($_GET['msg'])) {
    $flash_message = (string) $_GET['msg'];
    $flash_type = 'success';
}

$clients_list = [];
$suppliers_list = [];
$customers_list = [];
$banks_list = [];
$pos_list = [];
$airlines_list = [];
$supplier_cards_list = [];
$staff_list = [];

if ($selected_client_id <= 0) {
    $clients_sql = "SELECT u.id, u.name, u.email, u.phone, u.role, u.company_name,
                           (SELECT COUNT(*) FROM suppliers s WHERE s.user_id = u.id) AS sup_cnt,
                           (SELECT COUNT(*) FROM customer_master c WHERE c.user_id = u.id) AS cust_cnt,
                           (SELECT COUNT(*) FROM banks bk WHERE bk.user_id = u.id) AS bank_cnt,
                           (SELECT COUNT(*) FROM pos_accounts p WHERE p.user_id = u.id) AS pos_cnt,
                           (SELECT COUNT(*) FROM airlines al WHERE al.user_id = u.id) AS air_cnt,
                           (SELECT COUNT(*) FROM supplier_cards sc WHERE sc.user_id = u.id) AS sc_cnt,
                           (SELECT COUNT(*) FROM client_staff st WHERE st.user_id = u.id) AS staff_cnt
                    FROM users u
                    WHERE u.role = 'agent'
                    ORDER BY u.name ASC, u.id ASC";
    $clients_res = mysqli_query($db, $clients_sql);
    if ($clients_res) {
        while ($row = mysqli_fetch_assoc($clients_res)) {
            $clients_list[] = $row;
        }
    }
} else {
    $sup_sql = "SELECT s.*, COALESCE(b.cnt, 0) AS bookings_count, COALESCE(b.total_cost, 0) AS total_cost
                FROM suppliers s
                LEFT JOIN (
                    SELECT LOWER(TRIM(supplier_name)) AS s_key, COUNT(*) AS cnt, SUM(buying_cost) AS total_cost
                    FROM bookings
                    WHERE status <> 'Cancelled' AND supplier_name IS NOT NULL AND supplier_name <> ''
                    GROUP BY LOWER(TRIM(supplier_name))
                ) b ON b.s_key = LOWER(TRIM(s.name))
                WHERE s.user_id = $selected_client_id
                ORDER BY (CASE WHEN s.sort_order > 0 THEN 0 ELSE 1 END) ASC, s.sort_order ASC, s.name ASC, s.id DESC";
    $sup_res = mysqli_query($db, $sup_sql);
    if ($sup_res) {
        while ($row = mysqli_fetch_assoc($sup_res)) {
            $suppliers_list[] = $row;
        }
    }

    $cust_sql = "SELECT c.*, COALESCE(b.cnt, 0) AS bookings_count, COALESCE(b.total_sales, 0) AS total_sales, COALESCE(b.total_due, 0) AS total_due
                 FROM customer_master c
                 LEFT JOIN (
                     SELECT customer_master_id, COUNT(*) AS cnt, SUM(selling_cost) AS total_sales, SUM(GREATEST(selling_cost - COALESCE(paid_amount, 0), 0)) AS total_due
                     FROM bookings
                     WHERE status <> 'Cancelled' AND customer_master_id IS NOT NULL
                     GROUP BY customer_master_id
                 ) b ON b.customer_master_id = c.id
                 WHERE c.user_id = $selected_client_id
                 ORDER BY (CASE WHEN c.sort_order > 0 THEN 0 ELSE 1 END) ASC, c.sort_order ASC, c.name ASC, c.id DESC";
    $cust_res = mysqli_query($db, $cust_sql);
    if ($cust_res) {
        while ($row = mysqli_fetch_assoc($cust_res)) {
            $customers_list[] = $row;
        }
    }

    $bank_res = mysqli_query($db, "SELECT * FROM banks WHERE user_id = $selected_client_id ORDER BY (CASE WHEN sort_order > 0 THEN 0 ELSE 1 END) ASC, sort_order ASC, name ASC, id DESC");
    if ($bank_res) {
        while ($row = mysqli_fetch_assoc($bank_res)) {
            $banks_list[] = $row;
        }
    }

    $pos_res = mysqli_query($db, "SELECT * FROM pos_accounts WHERE user_id = $selected_client_id ORDER BY (CASE WHEN sort_order > 0 THEN 0 ELSE 1 END) ASC, sort_order ASC, name ASC, id DESC");
    if ($pos_res) {
        while ($row = mysqli_fetch_assoc($pos_res)) {
            $pos_list[] = $row;
        }
    }

    $air_res = mysqli_query($db, "SELECT * FROM airlines WHERE user_id = $selected_client_id ORDER BY (CASE WHEN sort_order > 0 THEN 0 ELSE 1 END) ASC, sort_order ASC, name ASC, id DESC");
    if ($air_res) {
        while ($row = mysqli_fetch_assoc($air_res)) {
            $airlines_list[] = $row;
        }
    }

    $sc_res = mysqli_query($db, "SELECT * FROM supplier_cards WHERE user_id = $selected_client_id ORDER BY (CASE WHEN sort_order > 0 THEN 0 ELSE 1 END) ASC, sort_order ASC, name ASC, id DESC");
    if ($sc_res) {
        while ($row = mysqli_fetch_assoc($sc_res)) {
            $supplier_cards_list[] = $row;
        }
    }

    $st_res = mysqli_query($db, "SELECT cs.*, u.email AS login_email, u.staff_code AS login_code FROM client_staff cs LEFT JOIN users u ON u.id = cs.staff_user_id WHERE cs.user_id = $selected_client_id ORDER BY (CASE WHEN cs.sort_order > 0 THEN 0 ELSE 1 END) ASC, cs.sort_order ASC, cs.name ASC, cs.id DESC");
    if ($st_res) {
        while ($row = mysqli_fetch_assoc($st_res)) {
            $staff_list[] = $row;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clients | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css?v=td11">
    <script src="../../assets/js/sidebar.js" defer></script>
    <style>
        .td-directory-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 16px;
        }
        .td-directory-title {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            margin: 0;
            font-size: 17px;
            font-weight: 700;
            color: #0d283f;
        }
        .td-count-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 26px;
            height: 24px;
            padding: 0 8px;
            border-radius: 999px;
            background: #f1f5f9;
            color: #475569;
            font-size: 12.5px;
            font-weight: 700;
        }
        .td-btn-dark {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            height: 38px;
            padding: 0 16px;
            border: 1px solid #0f172a;
            border-radius: 10px;
            background: #0f172a;
            color: #ffffff;
            font-family: inherit;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.15s ease;
        }
        .td-btn-dark:hover {
            background: #1e293b;
        }
        .td-sort-order-input {
            width: 58px;
            height: 30px;
            padding: 2px 6px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            font-family: inherit;
            font-size: 12.5px;
            font-weight: 600;
            color: #0d283f;
            text-align: center;
            background: #ffffff;
        }
        .td-sort-order-input:focus {
            outline: none;
            border-color: #0f172a;
            box-shadow: 0 0 0 2px rgba(15, 23, 42, 0.1);
        }
        .td-dir-toolbar {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 170px;
            gap: 12px;
            margin-bottom: 16px;
        }
        .td-dir-search-wrap {
            position: relative;
            display: flex;
            align-items: center;
        }
        .td-dir-search-icon {
            position: absolute;
            left: 13px;
            color: #94a3b8;
            pointer-events: none;
            display: inline-flex;
        }
        .td-dir-search-input {
            width: 100%;
            height: 40px;
            padding: 0 14px 0 38px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            background: #ffffff;
            color: #0f172a;
            font-family: inherit;
            font-size: 13.5px;
            outline: none;
        }
        .td-dir-search-input:focus,
        .td-dir-status-select:focus {
            border-color: #1d4ed8;
            box-shadow: 0 0 0 3px rgba(29, 78, 216, 0.12);
        }
        .td-dir-status-select {
            height: 40px;
            padding: 0 12px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            background: #ffffff;
            color: #0f172a;
            font-family: inherit;
            font-size: 13.5px;
            outline: none;
        }
        .td-party-sub {
            font-size: 12px;
            color: #64748b;
            font-weight: 400;
            margin-top: 2px;
        }
        .td-status-badge {
            display: inline-flex;
            align-items: center;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
        }
        .td-status-badge.active {
            background: #dcfce7;
            color: #166534;
        }
        .td-status-badge.inactive {
            background: #f1f5f9;
            color: #64748b;
        }
        .td-dir-actions {
            display: inline-flex;
            gap: 6px;
            align-items: center;
            justify-content: flex-end;
        }
        .td-dir-head-actions {
            display: inline-flex;
            gap: 8px;
            align-items: center;
            flex-wrap: wrap;
        }
        .td-import-note {
            font-size: 12.5px;
            color: #475569;
            background: #f8fafc;
            border: 1px dashed #cbd5e1;
            border-radius: 10px;
            padding: 10px 12px;
            line-height: 1.45;
        }
        .td-template-links {
            display: inline-flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
            margin-top: 6px;
        }
        .td-template-links a {
            color: #1d4ed8;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
        }
        .td-template-links a:hover {
            text-decoration: underline;
        }
        .td-btn-sm {
            height: 26px !important;
            padding: 0 9px !important;
            font-size: 11.5px !important;
            border-radius: 7px !important;
        }
        .td-btn-danger-outline {
            height: 26px;
            padding: 0 9px;
            border-radius: 7px;
            border: 1px solid #fecaca;
            background: #fff5f5;
            color: #b91c1c;
            font-size: 11.5px;
            font-weight: 600;
            cursor: pointer;
        }
        .td-card {
            padding: 16px 18px !important;
        }
        .td-directory-head {
            margin-bottom: 12px;
        }
        .td-dir-toolbar {
            margin-bottom: 12px;
        }
        .td-table th {
            padding: 9px 12px !important;
            font-size: 12px !important;
        }
        .td-table td {
            padding: 7px 12px !important;
            font-size: 13px !important;
            line-height: 1.35;
        }
        .td-status-badge {
            padding: 3px 9px !important;
            font-size: 11.5px !important;
        }
        .td-btn-danger-outline:hover {
            background: #fee2e2;
            border-color: #f87171;
        }
        .td-modal {
            max-height: calc(100vh - 32px);
            overflow-y: auto;
        }
        .td-modal-form-stack {
            display: grid;
            grid-template-columns: 1fr;
            gap: 14px;
        }
        .td-modal-form-stack .td-field {
            flex: none;
            min-width: 0;
        }
        .td-code-badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 6px;
            background: #f1f5f9;
            color: #0f172a;
            font-size: 12px;
            font-weight: 600;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            white-space: nowrap;
        }
        .td-clients-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 18px;
            padding: 6px;
            background: #f1f5f9;
            border-radius: 12px;
            width: fit-content;
            max-width: 100%;
        }
        .td-clients-tab {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            height: 36px;
            padding: 0 14px;
            border: none;
            border-radius: 9px;
            background: transparent;
            color: #475569;
            font-family: inherit;
            font-size: 13.5px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
        }
        .td-clients-tab:hover {
            color: #0f172a;
            background: rgba(255, 255, 255, 0.6);
        }
        .td-clients-tab.is-active {
            background: #ffffff;
            color: #0d283f;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.1);
        }
        .td-clients-tab .td-tab-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 22px;
            height: 20px;
            padding: 0 6px;
            border-radius: 999px;
            background: #e2e8f0;
            color: #334155;
            font-size: 11.5px;
            font-weight: 700;
        }
        .td-clients-tab.is-active .td-tab-count {
            background: #0d283f;
            color: #ffffff;
        }
        .td-tab-panel {
            display: none;
        }
        .td-tab-panel.is-active {
            display: block;
        }
        .td-clients-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 16px;
        }
        .td-client-card {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 14px;
            padding: 18px 20px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            text-decoration: none;
            color: inherit;
            transition: border-color 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease;
        }
        .td-client-card:hover {
            border-color: #38bdf8;
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.06);
            transform: translateY(-1px);
        }
        .td-client-card-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
        }
        .td-client-name {
            font-size: 16px;
            font-weight: 700;
            color: #0d283f;
            margin: 0;
        }
        .td-client-sub {
            font-size: 12.5px;
            color: #64748b;
            margin-top: 3px;
        }
        .td-client-stats {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .td-client-stat {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 9px;
            border-radius: 8px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            font-size: 12px;
            font-weight: 600;
            color: #334155;
        }
        .td-client-stat strong {
            color: #0d283f;
        }
        .td-client-back {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            height: 34px;
            padding: 0 12px;
            border-radius: 9px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #0d283f;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
        }
        .td-client-back:hover {
            background: #f8fafc;
            border-color: #94a3b8;
        }
        @media (max-width: 720px) {
            .td-dir-toolbar {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

<?php include __DIR__ . '/../../includes/sidebar.php'; ?>

<div class="main">
    <div class="td-page-header" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
        <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
            <?php if ($selected_client_id > 0): ?>
                <a href="index.php" class="td-client-back">&larr; All Clients</a>
                <div>
                    <h1 class="td-page-title" style="margin:0;"><?= htmlspecialchars($selected_client['name']) ?></h1>
                    <div style="font-size:13px; color:#64748b; margin-top:2px;">
                        <?= htmlspecialchars(trim((string) ($selected_client['company_name'] ?? '')) !== '' ? $selected_client['company_name'] . ' • ' : '') ?><?= htmlspecialchars($selected_client['email'] ?? '') ?>
                    </div>
                </div>
            <?php else: ?>
                <h1 class="td-page-title" style="margin:0;">Clients</h1>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($flash_message !== ''): ?>
        <div class="td-alert <?= htmlspecialchars($flash_type) ?>"><?= htmlspecialchars($flash_message) ?></div>
    <?php endif; ?>

    <?php if ($selected_client_id <= 0): ?>
        <div class="td-card">
            <div class="td-directory-head">
                <h2 class="td-directory-title">
                    All Clients
                    <span class="td-count-pill" id="clientsCountPill"><?= count($clients_list) ?></span>
                </h2>
                <div class="td-dir-head-actions">
                    <a href="../users/index.php" class="td-btn-outline" style="text-decoration:none;">+ Manage Users</a>
                </div>
            </div>

            <div class="td-dir-toolbar" style="grid-template-columns: 1fr;">
                <div class="td-dir-search-wrap">
                    <span class="td-dir-search-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                    </span>
                    <input type="text" class="td-dir-search-input" id="clientsSearchInput" placeholder="Search client by name, company, email or phone...">
                </div>
            </div>

            <?php if (!empty($clients_list)): ?>
                <div class="td-clients-grid" id="clientsGrid">
                    <?php foreach ($clients_list as $cl):
                        $clid = (int) $cl['id'];
                        $clSearch = strtolower(trim(($cl['name'] ?? '') . ' ' . ($cl['company_name'] ?? '') . ' ' . ($cl['email'] ?? '') . ' ' . ($cl['phone'] ?? '')));
                        ?>
                        <a href="index.php?client_id=<?= $clid ?>" class="td-client-card" data-client-search="<?= htmlspecialchars($clSearch, ENT_QUOTES, 'UTF-8') ?>">
                            <div class="td-client-card-head">
                                <div>
                                    <h3 class="td-client-name"><?= htmlspecialchars($cl['name']) ?></h3>
                                    <?php if (!empty($cl['company_name'])): ?>
                                        <div class="td-client-sub"><?= htmlspecialchars($cl['company_name']) ?></div>
                                    <?php endif; ?>
                                    <div class="td-client-sub"><?= htmlspecialchars($cl['email'] ?? '') ?><?= !empty($cl['phone']) ? ' • ' . htmlspecialchars($cl['phone']) : '' ?></div>
                                </div>
                                <span class="td-btn-outline td-btn-sm">Open &rarr;</span>
                            </div>
                            <div class="td-client-stats">
                                <span class="td-client-stat">Suppliers <strong><?= (int) $cl['sup_cnt'] ?></strong></span>
                                <span class="td-client-stat">Customers <strong><?= (int) $cl['cust_cnt'] ?></strong></span>
                                <span class="td-client-stat">Bank <strong><?= (int) $cl['bank_cnt'] ?></strong></span>
                                <span class="td-client-stat">POS <strong><?= (int) $cl['pos_cnt'] ?></strong></span>
                                <?php if (stripos((string) ($cl['name'] ?? ''), 'AZIZIYA') === false): ?>
                                    <span class="td-client-stat">Supplier Card <strong><?= (int) $cl['sc_cnt'] ?></strong></span>
                                <?php endif; ?>
                                <span class="td-client-stat">Staff <strong><?= (int) $cl['staff_cnt'] ?></strong></span>
                                <span class="td-client-stat">Airlines <strong><?= (int) $cl['air_cnt'] ?></strong></span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
                <div id="clientsEmptyMsg" class="td-empty" style="display:none; padding:24px 0; text-align:center;">No matching clients found.</div>
            <?php else: ?>
                <div class="td-empty" style="padding:28px 0; text-align:center;">No client accounts found in Users. Create a user in Users to manage their Suppliers, Customers, Bank, POS &amp; Airlines.</div>
            <?php endif; ?>
        </div>
    <?php else: ?>

    <div class="td-clients-tabs" role="tablist" aria-label="Client categories">
        <button type="button" class="td-clients-tab <?= $active_tab === 'suppliers' ? 'is-active' : '' ?>" data-client-tab="suppliers" role="tab" aria-selected="<?= $active_tab === 'suppliers' ? 'true' : 'false' ?>">
            Suppliers <span class="td-tab-count"><?= count($suppliers_list) ?></span>
        </button>
        <button type="button" class="td-clients-tab <?= $active_tab === 'customers' ? 'is-active' : '' ?>" data-client-tab="customers" role="tab" aria-selected="<?= $active_tab === 'customers' ? 'true' : 'false' ?>">
            Customers <span class="td-tab-count"><?= count($customers_list) ?></span>
        </button>
        <button type="button" class="td-clients-tab <?= $active_tab === 'banks' ? 'is-active' : '' ?>" data-client-tab="banks" role="tab" aria-selected="<?= $active_tab === 'banks' ? 'true' : 'false' ?>">
            Bank <span class="td-tab-count"><?= count($banks_list) ?></span>
        </button>
        <button type="button" class="td-clients-tab <?= $active_tab === 'pos' ? 'is-active' : '' ?>" data-client-tab="pos" role="tab" aria-selected="<?= $active_tab === 'pos' ? 'true' : 'false' ?>">
            POS <span class="td-tab-count"><?= count($pos_list) ?></span>
        </button>
        <?php if ($show_supplier_cards): ?>
        <button type="button" class="td-clients-tab <?= $active_tab === 'supplier_cards' ? 'is-active' : '' ?>" data-client-tab="supplier_cards" role="tab" aria-selected="<?= $active_tab === 'supplier_cards' ? 'true' : 'false' ?>">
            Supplier Card <span class="td-tab-count"><?= count($supplier_cards_list) ?></span>
        </button>
        <?php endif; ?>
        <button type="button" class="td-clients-tab <?= $active_tab === 'staff' ? 'is-active' : '' ?>" data-client-tab="staff" role="tab" aria-selected="<?= $active_tab === 'staff' ? 'true' : 'false' ?>">
            Staff <span class="td-tab-count"><?= count($staff_list) ?></span>
        </button>
        <button type="button" class="td-clients-tab <?= $active_tab === 'airlines' ? 'is-active' : '' ?>" data-client-tab="airlines" role="tab" aria-selected="<?= $active_tab === 'airlines' ? 'true' : 'false' ?>">
            Airlines <span class="td-tab-count"><?= count($airlines_list) ?></span>
        </button>
    </div>

    <!-- Suppliers Card -->
    <div class="td-card td-tab-panel <?= $active_tab === 'suppliers' ? 'is-active' : '' ?>" data-directory-card="suppliers" data-tab-panel="suppliers">
        <div class="td-directory-head">
            <h2 class="td-directory-title">
                Suppliers
                <span class="td-count-pill" id="supCountPill"><?= count($suppliers_list) ?></span>
            </h2>
            <div class="td-dir-head-actions">
                <button type="button" class="td-btn-outline" id="openImportSupplierBtn">Import Excel</button>
                <button type="button" class="td-btn-dark" id="openAddSupplierBtn">+ Add Supplier</button>
            </div>
        </div>

        <div class="td-dir-toolbar">
            <div class="td-dir-search-wrap">
                <span class="td-dir-search-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                </span>
                <input type="text" class="td-dir-search-input" id="supSearchInput" placeholder="Search by supplier name, phone, email or location...">
            </div>
            <select class="td-dir-status-select" id="supStatusFilter" aria-label="Filter suppliers by status">
                <option value="">All status</option>
                <option value="Active">Active</option>
                <option value="Inactive">Inactive</option>
            </select>
        </div>

        <div class="td-table-wrap">
            <table class="td-table" id="suppliersTable">
                <thead>
                    <tr>
                        <th style="width:76px;">Order</th>
                        <th>Code</th>
                        <th>Supplier Name</th>
                        <th>Phone</th>
                        <th>Location</th>
                        <th class="num">Entries</th>
                        <th class="num">Total Cost</th>
                        <th>Status</th>
                        <th class="num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($suppliers_list)): ?>
                        <?php foreach ($suppliers_list as $s):
                            $sid = (int) $s['id'];
                            $scode = trim((string) ($s['code'] ?? ''));
                            $sorder = (int) ($s['sort_order'] ?? 0);
                            $sstatus = ($s['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
                            $search_blob = strtolower(trim($scode . ' ' . ($s['name'] ?? '') . ' ' . ($s['mobile'] ?? '') . ' ' . ($s['email'] ?? '') . ' ' . ($s['location'] ?? '')));
                            ?>
                            <tr data-search="<?= htmlspecialchars($search_blob, ENT_QUOTES, 'UTF-8') ?>" data-status="<?= htmlspecialchars($sstatus) ?>" data-sort-name="<?= htmlspecialchars(strtolower((string) ($s['name'] ?? '')), ENT_QUOTES, 'UTF-8') ?>" data-sort-order="<?= $sorder ?>">
                                <td><input type="number" min="0" class="td-sort-order-input" data-table="suppliers" data-id="<?= $sid ?>" value="<?= $sorder > 0 ? $sorder : '' ?>" placeholder="Auto" title="Display order (1 = first, 2 = second...)"></td>
                                <td>
                                    <?php if ($scode !== ''): ?>
                                        <span class="td-code-badge"><?= htmlspecialchars($scode) ?></span>
                                    <?php else: ?>
                                        <span style="color:#94a3b8;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: #0d283f;"><?= htmlspecialchars($s['name']) ?></div>
                                    <?php if (!empty($s['email'])): ?>
                                        <div class="td-party-sub"><?= htmlspecialchars($s['email']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($s['mobile'] ?: '-') ?></td>
                                <td><?= htmlspecialchars($s['location'] ?: '-') ?></td>
                                <td class="num"><?= (int) ($s['bookings_count'] ?? 0) ?></td>
                                <td class="num"><?= td_format_money($s['total_cost'] ?? 0, 2, false) ?></td>
                                <td>
                                    <span class="td-status-badge <?= $sstatus === 'Active' ? 'active' : 'inactive' ?>"><?= htmlspecialchars($sstatus) ?></span>
                                </td>
                                <td class="num">
                                    <div class="td-dir-actions">
                                        <button
                                            type="button"
                                            class="td-btn-outline td-btn-sm edit-supplier-btn"
                                            data-id="<?= $sid ?>"
                                            data-code="<?= htmlspecialchars($scode, ENT_QUOTES, 'UTF-8') ?>"
                                            data-name="<?= htmlspecialchars((string) $s['name'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-mobile="<?= htmlspecialchars((string) ($s['mobile'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-email="<?= htmlspecialchars((string) ($s['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-location="<?= htmlspecialchars((string) ($s['location'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-status="<?= htmlspecialchars($sstatus, ENT_QUOTES, 'UTF-8') ?>"
                                        >Edit</button>
                                        <form method="POST" action="" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
                                            <input type="hidden" name="supplier_id" value="<?= $sid ?>">
                                            <input type="hidden" name="next_status" value="<?= $sstatus === 'Active' ? 'Inactive' : 'Active' ?>">
                                            <button type="submit" name="toggle_supplier" value="1" class="td-btn-outline td-btn-sm"><?= $sstatus === 'Active' ? 'Deactivate' : 'Activate' ?></button>
                                        </form>
                                        <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Delete this supplier?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
                                            <input type="hidden" name="supplier_id" value="<?= $sid ?>">
                                            <button type="submit" name="delete_supplier" value="1" class="td-btn-danger-outline">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <tr id="supEmptyRow" style="<?= empty($suppliers_list) ? '' : 'display:none;' ?>">
                        <td colspan="8" class="td-empty">No suppliers found.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Customers Card -->
    <div class="td-card td-tab-panel <?= $active_tab === 'customers' ? 'is-active' : '' ?>" data-directory-card="customers" data-tab-panel="customers">
        <div class="td-directory-head">
            <h2 class="td-directory-title">
                Customers
                <span class="td-count-pill" id="custCountPill"><?= count($customers_list) ?></span>
            </h2>
            <div class="td-dir-head-actions">
                <button type="button" class="td-btn-outline" id="openImportCustomerBtn">Import Excel</button>
                <button type="button" class="td-btn-dark" id="openAddCustomerBtn">+ Add Customer</button>
            </div>
        </div>

        <div class="td-dir-toolbar">
            <div class="td-dir-search-wrap">
                <span class="td-dir-search-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                </span>
                <input type="text" class="td-dir-search-input" id="custSearchInput" placeholder="Search by customer name, phone, email or location...">
            </div>
            <select class="td-dir-status-select" id="custStatusFilter" aria-label="Filter customers by status">
                <option value="">All status</option>
                <option value="Active">Active</option>
                <option value="Inactive">Inactive</option>
            </select>
        </div>

        <div class="td-table-wrap">
            <table class="td-table" id="customersTable">
                <thead>
                    <tr>
                        <th style="width:76px;">Order</th>
                        <th>Code</th>
                        <th>Customer Name</th>
                        <th>Phone</th>
                        <th>Location</th>
                        <th class="num">Entries</th>
                        <th class="num">Total Sales</th>
                        <th class="num">Due</th>
                        <th>Status</th>
                        <th class="num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($customers_list)): ?>
                        <?php foreach ($customers_list as $c):
                            $cid = (int) $c['id'];
                            $ccode = trim((string) ($c['code'] ?? ''));
                            $corder = (int) ($c['sort_order'] ?? 0);
                            $cstatus = ($c['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
                            $clocation = trim((string) ($c['address'] ?: ($c['company_name'] ?? '')));
                            $search_blob = strtolower(trim($ccode . ' ' . ($c['name'] ?? '') . ' ' . ($c['mobile'] ?? '') . ' ' . ($c['email'] ?? '') . ' ' . $clocation));
                            ?>
                            <tr data-search="<?= htmlspecialchars($search_blob, ENT_QUOTES, 'UTF-8') ?>" data-status="<?= htmlspecialchars($cstatus) ?>" data-sort-name="<?= htmlspecialchars(strtolower((string) ($c['name'] ?? '')), ENT_QUOTES, 'UTF-8') ?>" data-sort-order="<?= $corder ?>">
                                <td><input type="number" min="0" class="td-sort-order-input" data-table="customer_master" data-id="<?= $cid ?>" value="<?= $corder > 0 ? $corder : '' ?>" placeholder="Auto" title="Display order (1 = first, 2 = second...)"></td>
                                <td>
                                    <?php if ($ccode !== ''): ?>
                                        <span class="td-code-badge"><?= htmlspecialchars($ccode) ?></span>
                                    <?php else: ?>
                                        <span style="color:#94a3b8;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: #0d283f;"><?= htmlspecialchars($c['name']) ?></div>
                                    <?php if (!empty($c['email'])): ?>
                                        <div class="td-party-sub"><?= htmlspecialchars($c['email']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($c['mobile'] ?: '-') ?></td>
                                <td><?= htmlspecialchars($clocation ?: '-') ?></td>
                                <td class="num"><?= (int) ($c['bookings_count'] ?? 0) ?></td>
                                <td class="num"><?= td_format_money($c['total_sales'] ?? 0, 2, false) ?></td>
                                <td class="num" style="font-weight: 600; color: <?= ((float) ($c['total_due'] ?? 0) > 0) ? '#b91c1c' : '#166534' ?>;"><?= td_format_money($c['total_due'] ?? 0, 2, false) ?></td>
                                <td>
                                    <span class="td-status-badge <?= $cstatus === 'Active' ? 'active' : 'inactive' ?>"><?= htmlspecialchars($cstatus) ?></span>
                                </td>
                                <td class="num">
                                    <div class="td-dir-actions">
                                        <button
                                            type="button"
                                            class="td-btn-outline td-btn-sm edit-customer-btn"
                                            data-id="<?= $cid ?>"
                                            data-code="<?= htmlspecialchars($ccode, ENT_QUOTES, 'UTF-8') ?>"
                                            data-name="<?= htmlspecialchars((string) $c['name'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-mobile="<?= htmlspecialchars((string) ($c['mobile'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-email="<?= htmlspecialchars((string) ($c['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-location="<?= htmlspecialchars($clocation, ENT_QUOTES, 'UTF-8') ?>"
                                            data-status="<?= htmlspecialchars($cstatus, ENT_QUOTES, 'UTF-8') ?>"
                                        >Edit</button>
                                        <form method="POST" action="" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
                                            <input type="hidden" name="customer_id" value="<?= $cid ?>">
                                            <input type="hidden" name="next_status" value="<?= $cstatus === 'Active' ? 'Inactive' : 'Active' ?>">
                                            <button type="submit" name="toggle_customer" value="1" class="td-btn-outline td-btn-sm"><?= $cstatus === 'Active' ? 'Deactivate' : 'Activate' ?></button>
                                        </form>
                                        <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Delete this customer?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
                                            <input type="hidden" name="customer_id" value="<?= $cid ?>">
                                            <button type="submit" name="delete_customer" value="1" class="td-btn-danger-outline">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <tr id="custEmptyRow" style="<?= empty($customers_list) ? '' : 'display:none;' ?>">
                        <td colspan="9" class="td-empty">No customers found.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Banks Card -->
    <div class="td-card td-tab-panel <?= $active_tab === 'banks' ? 'is-active' : '' ?>" data-directory-card="banks" data-tab-panel="banks">
        <div class="td-directory-head">
            <h2 class="td-directory-title">
                Banks
                <span class="td-count-pill" id="bankCountPill"><?= count($banks_list) ?></span>
            </h2>
            <div class="td-dir-head-actions">
                <button type="button" class="td-btn-outline" id="openImportBankBtn">Import Excel</button>
                <button type="button" class="td-btn-dark" id="openAddBankBtn">+ Add Bank</button>
            </div>
        </div>

        <div class="td-dir-toolbar">
            <div class="td-dir-search-wrap">
                <span class="td-dir-search-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                </span>
                <input type="text" class="td-dir-search-input" id="bankSearchInput" placeholder="Search by bank code, name, phone or location...">
            </div>
            <select class="td-dir-status-select" id="bankStatusFilter" aria-label="Filter banks by status">
                <option value="">All status</option>
                <option value="Active">Active</option>
                <option value="Inactive">Inactive</option>
            </select>
        </div>

        <div class="td-table-wrap">
            <table class="td-table" id="banksTable">
                <thead>
                    <tr>
                        <th style="width:76px;">Order</th>
                        <th>Code</th>
                        <th>Bank Name</th>
                        <th>Phone</th>
                        <th>Location</th>
                        <th>Status</th>
                        <th class="num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($banks_list)): ?>
                        <?php foreach ($banks_list as $bk):
                            $bkid = (int) $bk['id'];
                            $bkcode = trim((string) ($bk['code'] ?? ''));
                            $bkorder = (int) ($bk['sort_order'] ?? 0);
                            $bkstatus = ($bk['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
                            $search_blob = strtolower(trim($bkcode . ' ' . ($bk['name'] ?? '') . ' ' . ($bk['mobile'] ?? '') . ' ' . ($bk['email'] ?? '') . ' ' . ($bk['location'] ?? '')));
                            ?>
                            <tr data-search="<?= htmlspecialchars($search_blob, ENT_QUOTES, 'UTF-8') ?>" data-status="<?= htmlspecialchars($bkstatus) ?>" data-sort-name="<?= htmlspecialchars(strtolower((string) ($bk['name'] ?? '')), ENT_QUOTES, 'UTF-8') ?>" data-sort-order="<?= $bkorder ?>">
                                <td><input type="number" min="0" class="td-sort-order-input" data-table="banks" data-id="<?= $bkid ?>" value="<?= $bkorder > 0 ? $bkorder : '' ?>" placeholder="Auto" title="Display order (1 = first, 2 = second...)"></td>
                                <td>
                                    <?php if ($bkcode !== ''): ?>
                                        <span class="td-code-badge"><?= htmlspecialchars($bkcode) ?></span>
                                    <?php else: ?>
                                        <span style="color:#94a3b8;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: #0d283f;"><?= htmlspecialchars($bk['name']) ?></div>
                                    <?php if (!empty($bk['email'])): ?>
                                        <div class="td-party-sub"><?= htmlspecialchars($bk['email']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($bk['mobile'] ?: '-') ?></td>
                                <td><?= htmlspecialchars($bk['location'] ?: '-') ?></td>
                                <td>
                                    <span class="td-status-badge <?= $bkstatus === 'Active' ? 'active' : 'inactive' ?>"><?= htmlspecialchars($bkstatus) ?></span>
                                </td>
                                <td class="num">
                                    <div class="td-dir-actions">
                                        <button
                                            type="button"
                                            class="td-btn-outline td-btn-sm edit-bank-btn"
                                            data-id="<?= $bkid ?>"
                                            data-code="<?= htmlspecialchars($bkcode, ENT_QUOTES, 'UTF-8') ?>"
                                            data-name="<?= htmlspecialchars((string) $bk['name'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-mobile="<?= htmlspecialchars((string) ($bk['mobile'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-email="<?= htmlspecialchars((string) ($bk['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-location="<?= htmlspecialchars((string) ($bk['location'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-status="<?= htmlspecialchars($bkstatus, ENT_QUOTES, 'UTF-8') ?>"
                                        >Edit</button>
                                        <form method="POST" action="" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
                                            <input type="hidden" name="bank_id" value="<?= $bkid ?>">
                                            <input type="hidden" name="next_status" value="<?= $bkstatus === 'Active' ? 'Inactive' : 'Active' ?>">
                                            <button type="submit" name="toggle_bank" value="1" class="td-btn-outline td-btn-sm"><?= $bkstatus === 'Active' ? 'Deactivate' : 'Activate' ?></button>
                                        </form>
                                        <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Delete this bank?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
                                            <input type="hidden" name="bank_id" value="<?= $bkid ?>">
                                            <button type="submit" name="delete_bank" value="1" class="td-btn-danger-outline">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <tr id="bankEmptyRow" style="<?= empty($banks_list) ? '' : 'display:none;' ?>">
                        <td colspan="6" class="td-empty">No banks found.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- POS Card -->
    <div class="td-card td-tab-panel <?= $active_tab === 'pos' ? 'is-active' : '' ?>" data-directory-card="pos" data-tab-panel="pos">
        <div class="td-directory-head">
            <h2 class="td-directory-title">
                POS
                <span class="td-count-pill" id="posCountPill"><?= count($pos_list) ?></span>
            </h2>
            <div class="td-dir-head-actions">
                <button type="button" class="td-btn-outline" id="openImportPosBtn">Import Excel</button>
                <button type="button" class="td-btn-dark" id="openAddPosBtn">+ Add POS</button>
            </div>
        </div>

        <div class="td-dir-toolbar">
            <div class="td-dir-search-wrap">
                <span class="td-dir-search-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                </span>
                <input type="text" class="td-dir-search-input" id="posSearchInput" placeholder="Search by POS code, account name or location...">
            </div>
            <select class="td-dir-status-select" id="posStatusFilter" aria-label="Filter POS by status">
                <option value="">All status</option>
                <option value="Active">Active</option>
                <option value="Inactive">Inactive</option>
            </select>
        </div>

        <div class="td-table-wrap">
            <table class="td-table" id="posTable">
                <thead>
                    <tr>
                        <th style="width:76px;">Order</th>
                        <th>Code</th>
                        <th>POS / Account Name</th>
                        <th>Type</th>
                        <th>Phone</th>
                        <th>Location</th>
                        <th>Status</th>
                        <th class="num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($pos_list)): ?>
                        <?php foreach ($pos_list as $p):
                            $pid = (int) $p['id'];
                            $pcode = trim((string) ($p['code'] ?? ''));
                            $porder = (int) ($p['sort_order'] ?? 0);
                            $pcat = ($p['pos_category'] ?? 'pos_type') === 'pos_card_type' ? 'pos_card_type' : 'pos_type';
                            $pcat_label = $pcat === 'pos_card_type' ? 'POS Card Type' : 'POS Type';
                            $pstatus = ($p['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
                            $search_blob = strtolower(trim($pcode . ' ' . ($p['name'] ?? '') . ' ' . $pcat_label . ' ' . ($p['mobile'] ?? '') . ' ' . ($p['email'] ?? '') . ' ' . ($p['location'] ?? '')));
                            ?>
                            <tr data-search="<?= htmlspecialchars($search_blob, ENT_QUOTES, 'UTF-8') ?>" data-status="<?= htmlspecialchars($pstatus) ?>" data-sort-name="<?= htmlspecialchars(strtolower((string) ($p['name'] ?? '')), ENT_QUOTES, 'UTF-8') ?>" data-sort-order="<?= $porder ?>">
                                <td><input type="number" min="0" class="td-sort-order-input" data-table="pos_accounts" data-id="<?= $pid ?>" value="<?= $porder > 0 ? $porder : '' ?>" placeholder="Auto" title="Display order (1 = first, 2 = second...)"></td>
                                <td>
                                    <?php if ($pcode !== ''): ?>
                                        <span class="td-code-badge"><?= htmlspecialchars($pcode) ?></span>
                                    <?php else: ?>
                                        <span style="color:#94a3b8;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: #0d283f;"><?= htmlspecialchars($p['name']) ?></div>
                                    <?php if (!empty($p['email'])): ?>
                                        <div class="td-party-sub"><?= htmlspecialchars($p['email']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="td-code-badge" style="<?= $pcat === 'pos_type' ? 'background:#dbeafe;color:#1e40af;' : 'background:#f3e8ff;color:#6b21a8;' ?>"><?= htmlspecialchars($pcat_label) ?></span>
                                </td>
                                <td><?= htmlspecialchars($p['mobile'] ?: '-') ?></td>
                                <td><?= htmlspecialchars($p['location'] ?: '-') ?></td>
                                <td>
                                    <span class="td-status-badge <?= $pstatus === 'Active' ? 'active' : 'inactive' ?>"><?= htmlspecialchars($pstatus) ?></span>
                                </td>
                                <td class="num">
                                    <div class="td-dir-actions">
                                        <button
                                            type="button"
                                            class="td-btn-outline td-btn-sm edit-pos-btn"
                                            data-id="<?= $pid ?>"
                                            data-code="<?= htmlspecialchars($pcode, ENT_QUOTES, 'UTF-8') ?>"
                                            data-name="<?= htmlspecialchars((string) $p['name'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-category="<?= htmlspecialchars($pcat, ENT_QUOTES, 'UTF-8') ?>"
                                            data-mobile="<?= htmlspecialchars((string) ($p['mobile'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-email="<?= htmlspecialchars((string) ($p['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-location="<?= htmlspecialchars((string) ($p['location'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-status="<?= htmlspecialchars($pstatus, ENT_QUOTES, 'UTF-8') ?>"
                                        >Edit</button>
                                        <form method="POST" action="" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
                                            <input type="hidden" name="pos_id" value="<?= $pid ?>">
                                            <input type="hidden" name="next_status" value="<?= $pstatus === 'Active' ? 'Inactive' : 'Active' ?>">
                                            <button type="submit" name="toggle_pos" value="1" class="td-btn-outline td-btn-sm"><?= $pstatus === 'Active' ? 'Deactivate' : 'Activate' ?></button>
                                        </form>
                                        <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Delete this POS account?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
                                            <input type="hidden" name="pos_id" value="<?= $pid ?>">
                                            <button type="submit" name="delete_pos" value="1" class="td-btn-danger-outline">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <tr id="posEmptyRow" style="<?= empty($pos_list) ? '' : 'display:none;' ?>">
                        <td colspan="6" class="td-empty">No POS accounts found.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Airlines Card -->
    <div class="td-card td-tab-panel <?= $active_tab === 'airlines' ? 'is-active' : '' ?>" data-directory-card="airlines" data-tab-panel="airlines">
        <div class="td-directory-head">
            <h2 class="td-directory-title">
                Airlines
                <span class="td-count-pill" id="airCountPill"><?= count($airlines_list) ?></span>
            </h2>
            <div class="td-dir-head-actions">
                <button type="button" class="td-btn-outline" id="openImportAirlineBtn">Import Excel</button>
                <button type="button" class="td-btn-dark" id="openAddAirlineBtn">+ Add Airline</button>
            </div>
        </div>

        <div class="td-dir-toolbar">
            <div class="td-dir-search-wrap">
                <span class="td-dir-search-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                </span>
                <input type="text" class="td-dir-search-input" id="airSearchInput" placeholder="Search by A/C code, airline code, numeric code or airline name...">
            </div>
            <select class="td-dir-status-select" id="airStatusFilter" aria-label="Filter airlines by status">
                <option value="">All status</option>
                <option value="Active">Active</option>
                <option value="Inactive">Inactive</option>
            </select>
        </div>

        <div class="td-table-wrap">
            <table class="td-table" id="airlinesTable">
                <thead>
                    <tr>
                        <th style="width:76px;">Order</th>
                        <th>A/C Code</th>
                        <th>Airline Code</th>
                        <th>Numeric Code</th>
                        <th>Airline Name</th>
                        <th>Status</th>
                        <th class="num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($airlines_list)): ?>
                        <?php foreach ($airlines_list as $al):
                            $alid = (int) $al['id'];
                            $alcode = trim((string) ($al['code'] ?? ''));
                            $alorder = (int) ($al['sort_order'] ?? 0);
                            $alair = trim((string) ($al['airline_code'] ?? ''));
                            $alnum = trim((string) ($al['numeric_code'] ?? ''));
                            $alstatus = ($al['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
                            $search_blob = strtolower(trim($alcode . ' ' . $alair . ' ' . $alnum . ' ' . ($al['name'] ?? '')));
                            ?>
                            <tr data-search="<?= htmlspecialchars($search_blob, ENT_QUOTES, 'UTF-8') ?>" data-status="<?= htmlspecialchars($alstatus) ?>" data-sort-name="<?= htmlspecialchars(strtolower((string) ($al['name'] ?? '')), ENT_QUOTES, 'UTF-8') ?>" data-sort-order="<?= $alorder ?>">
                                <td><input type="number" min="0" class="td-sort-order-input" data-table="airlines" data-id="<?= $alid ?>" value="<?= $alorder > 0 ? $alorder : '' ?>" placeholder="Auto" title="Display order (1 = first, 2 = second...)"></td>
                                <td>
                                    <?php if ($alcode !== ''): ?>
                                        <span class="td-code-badge"><?= htmlspecialchars($alcode) ?></span>
                                    <?php else: ?>
                                        <span style="color:#94a3b8;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($alair !== '' ? $alair : '-') ?></td>
                                <td><?= htmlspecialchars($alnum !== '' ? $alnum : '-') ?></td>
                                <td>
                                    <div style="font-weight: 600; color: #0d283f;"><?= htmlspecialchars($al['name']) ?></div>
                                </td>
                                <td>
                                    <span class="td-status-badge <?= $alstatus === 'Active' ? 'active' : 'inactive' ?>"><?= htmlspecialchars($alstatus) ?></span>
                                </td>
                                <td class="num">
                                    <div class="td-dir-actions">
                                        <button
                                            type="button"
                                            class="td-btn-outline td-btn-sm edit-airline-btn"
                                            data-id="<?= $alid ?>"
                                            data-code="<?= htmlspecialchars($alcode, ENT_QUOTES, 'UTF-8') ?>"
                                            data-airline-code="<?= htmlspecialchars($alair, ENT_QUOTES, 'UTF-8') ?>"
                                            data-numeric-code="<?= htmlspecialchars($alnum, ENT_QUOTES, 'UTF-8') ?>"
                                            data-name="<?= htmlspecialchars((string) $al['name'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-status="<?= htmlspecialchars($alstatus, ENT_QUOTES, 'UTF-8') ?>"
                                        >Edit</button>
                                        <form method="POST" action="" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
                                            <input type="hidden" name="airline_id" value="<?= $alid ?>">
                                            <input type="hidden" name="next_status" value="<?= $alstatus === 'Active' ? 'Inactive' : 'Active' ?>">
                                            <button type="submit" name="toggle_airline" value="1" class="td-btn-outline td-btn-sm"><?= $alstatus === 'Active' ? 'Deactivate' : 'Activate' ?></button>
                                        </form>
                                        <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Delete this airline?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
                                            <input type="hidden" name="airline_id" value="<?= $alid ?>">
                                            <button type="submit" name="delete_airline" value="1" class="td-btn-danger-outline">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <tr id="airEmptyRow" style="<?= empty($airlines_list) ? '' : 'display:none;' ?>">
                        <td colspan="6" class="td-empty">No airlines found.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Supplier Card -->
    <?php if ($show_supplier_cards): ?>
    <div class="td-card td-tab-panel <?= $active_tab === 'supplier_cards' ? 'is-active' : '' ?>" data-directory-card="supplier_cards" data-tab-panel="supplier_cards">
        <div class="td-directory-head">
            <h2 class="td-directory-title">
                Supplier Card
                <span class="td-count-pill" id="scCountPill"><?= count($supplier_cards_list) ?></span>
            </h2>
            <div class="td-dir-head-actions">
                <button type="button" class="td-btn-outline" id="openImportScBtn">Import Excel</button>
                <button type="button" class="td-btn-dark" id="openAddScBtn">+ Add Supplier Card</button>
            </div>
        </div>

        <div class="td-dir-toolbar">
            <div class="td-dir-search-wrap">
                <span class="td-dir-search-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                </span>
                <input type="text" class="td-dir-search-input" id="scSearchInput" placeholder="Search by card code, card name, phone or location...">
            </div>
            <select class="td-dir-status-select" id="scStatusFilter" aria-label="Filter supplier cards by status">
                <option value="">All status</option>
                <option value="Active">Active</option>
                <option value="Inactive">Inactive</option>
            </select>
        </div>

        <div class="td-table-wrap">
            <table class="td-table" id="supplierCardsTable">
                <thead>
                    <tr>
                        <th style="width:76px;">Order</th>
                        <th>Code</th>
                        <th>Card Name</th>
                        <th>Phone</th>
                        <th>Location</th>
                        <th>Status</th>
                        <th class="num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($supplier_cards_list)): ?>
                        <?php foreach ($supplier_cards_list as $sc):
                            $scid = (int) $sc['id'];
                            $sccode = trim((string) ($sc['code'] ?? ''));
                            $scorder = (int) ($sc['sort_order'] ?? 0);
                            $scstatus = ($sc['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
                            $search_blob = strtolower(trim($sccode . ' ' . ($sc['name'] ?? '') . ' ' . ($sc['mobile'] ?? '') . ' ' . ($sc['email'] ?? '') . ' ' . ($sc['location'] ?? '')));
                            ?>
                            <tr data-search="<?= htmlspecialchars($search_blob, ENT_QUOTES, 'UTF-8') ?>" data-status="<?= htmlspecialchars($scstatus) ?>" data-sort-name="<?= htmlspecialchars(strtolower((string) ($sc['name'] ?? '')), ENT_QUOTES, 'UTF-8') ?>" data-sort-order="<?= $scorder ?>">
                                <td><input type="number" min="0" class="td-sort-order-input" data-table="supplier_cards" data-id="<?= $scid ?>" value="<?= $scorder > 0 ? $scorder : '' ?>" placeholder="Auto" title="Display order (1 = first, 2 = second...)"></td>
                                <td>
                                    <?php if ($sccode !== ''): ?>
                                        <span class="td-code-badge"><?= htmlspecialchars($sccode) ?></span>
                                    <?php else: ?>
                                        <span style="color:#94a3b8;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: #0d283f;"><?= htmlspecialchars($sc['name']) ?></div>
                                    <?php if (!empty($sc['email'])): ?>
                                        <div class="td-party-sub"><?= htmlspecialchars($sc['email']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($sc['mobile'] ?: '-') ?></td>
                                <td><?= htmlspecialchars($sc['location'] ?: '-') ?></td>
                                <td>
                                    <span class="td-status-badge <?= $scstatus === 'Active' ? 'active' : 'inactive' ?>"><?= htmlspecialchars($scstatus) ?></span>
                                </td>
                                <td class="num">
                                    <div class="td-dir-actions">
                                        <button
                                            type="button"
                                            class="td-btn-outline td-btn-sm edit-sc-btn"
                                            data-id="<?= $scid ?>"
                                            data-code="<?= htmlspecialchars($sccode, ENT_QUOTES, 'UTF-8') ?>"
                                            data-name="<?= htmlspecialchars((string) $sc['name'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-mobile="<?= htmlspecialchars((string) ($sc['mobile'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-email="<?= htmlspecialchars((string) ($sc['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-location="<?= htmlspecialchars((string) ($sc['location'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-status="<?= htmlspecialchars($scstatus, ENT_QUOTES, 'UTF-8') ?>"
                                        >Edit</button>
                                        <form method="POST" action="" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                            <input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
                                            <input type="hidden" name="supplier_card_id" value="<?= $scid ?>">
                                            <input type="hidden" name="next_status" value="<?= $scstatus === 'Active' ? 'Inactive' : 'Active' ?>">
                                            <button type="submit" name="toggle_supplier_card" value="1" class="td-btn-outline td-btn-sm"><?= $scstatus === 'Active' ? 'Deactivate' : 'Activate' ?></button>
                                        </form>
                                        <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Delete this supplier card?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                            <input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
                                            <input type="hidden" name="supplier_card_id" value="<?= $scid ?>">
                                            <button type="submit" name="delete_supplier_card" value="1" class="td-btn-danger-outline">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <tr id="scEmptyRow" style="<?= empty($supplier_cards_list) ? '' : 'display:none;' ?>">
                        <td colspan="6" class="td-empty">No supplier cards found.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Staff Card -->
    <div class="td-card td-tab-panel <?= $active_tab === 'staff' ? 'is-active' : '' ?>" data-directory-card="staff" data-tab-panel="staff">
        <div class="td-directory-head">
            <h2 class="td-directory-title">
                Staff
                <span class="td-count-pill" id="staffCountPill"><?= count($staff_list) ?></span>
            </h2>
            <div class="td-dir-head-actions">
                <button type="button" class="td-btn-outline" id="openImportStaffBtn">Import Excel</button>
                <button type="button" class="td-btn-dark" id="openAddStaffBtn">+ Add Staff</button>
            </div>
        </div>

        <div class="td-dir-toolbar">
            <div class="td-dir-search-wrap">
                <span class="td-dir-search-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                </span>
                <input type="text" class="td-dir-search-input" id="staffSearchInput" placeholder="Search by staff code, name, phone or location...">
            </div>
            <select class="td-dir-status-select" id="staffStatusFilter" aria-label="Filter staff by status">
                <option value="">All status</option>
                <option value="Active">Active</option>
                <option value="Inactive">Inactive</option>
            </select>
        </div>

        <div class="td-table-wrap">
            <table class="td-table" id="staffTable">
                <thead>
                    <tr>
                        <th style="width:76px;">Order</th>
                        <th>Code</th>
                        <th>Staff Name</th>
                        <th>Phone</th>
                        <th>Location</th>
                        <th>Status</th>
                        <th class="num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($staff_list)): ?>
                        <?php foreach ($staff_list as $st):
                            $stid = (int) $st['id'];
                            $stcode = trim((string) ($st['code'] ?? ''));
                            $storder = (int) ($st['sort_order'] ?? 0);
                            $ststatus = ($st['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
                            $search_blob = strtolower(trim($stcode . ' ' . ($st['name'] ?? '') . ' ' . ($st['mobile'] ?? '') . ' ' . ($st['email'] ?? '') . ' ' . ($st['location'] ?? '')));
                            ?>
                            <tr data-search="<?= htmlspecialchars($search_blob, ENT_QUOTES, 'UTF-8') ?>" data-status="<?= htmlspecialchars($ststatus) ?>" data-sort-name="<?= htmlspecialchars(strtolower((string) ($st['name'] ?? '')), ENT_QUOTES, 'UTF-8') ?>" data-sort-order="<?= $storder ?>">
                                <td><input type="number" min="0" class="td-sort-order-input" data-table="client_staff" data-id="<?= $stid ?>" value="<?= $storder > 0 ? $storder : '' ?>" placeholder="Auto" title="Display order (1 = first, 2 = second...)"></td>
                                <td>
                                    <?php if ($stcode !== ''): ?>
                                        <span class="td-code-badge"><?= htmlspecialchars($stcode) ?></span>
                                    <?php else: ?>
                                        <span style="color:#94a3b8;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: #0d283f;"><?= htmlspecialchars($st['name']) ?></div>
                                    <?php if (!empty($st['staff_user_id'])): ?>
                                        <div class="td-party-sub" style="color:#0f766e;">Login: <?= htmlspecialchars($st['login_email'] ?: ($st['email'] ?: $st['code'])) ?><?= !empty($st['login_code']) ? ' (ID: ' . htmlspecialchars($st['login_code']) . ')' : '' ?></div>
                                    <?php elseif (!empty($st['email'])): ?>
                                        <div class="td-party-sub"><?= htmlspecialchars($st['email']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($st['mobile'] ?: '-') ?></td>
                                <td><?= htmlspecialchars($st['location'] ?: '-') ?></td>
                                <td>
                                    <span class="td-status-badge <?= $ststatus === 'Active' ? 'active' : 'inactive' ?>"><?= htmlspecialchars($ststatus) ?></span>
                                </td>
                                <td class="num">
                                    <div class="td-dir-actions">
                                        <button
                                            type="button"
                                            class="td-btn-outline td-btn-sm edit-staff-btn"
                                            data-id="<?= $stid ?>"
                                            data-code="<?= htmlspecialchars($stcode, ENT_QUOTES, 'UTF-8') ?>"
                                            data-name="<?= htmlspecialchars((string) $st['name'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-mobile="<?= htmlspecialchars((string) ($st['mobile'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-email="<?= htmlspecialchars((string) ($st['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-location="<?= htmlspecialchars((string) ($st['location'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-status="<?= htmlspecialchars($ststatus, ENT_QUOTES, 'UTF-8') ?>"
                                            data-has-login="<?= !empty($st['staff_user_id']) ? '1' : '0' ?>"
                                        >Edit</button>
                                        <form method="POST" action="" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                            <input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
                                            <input type="hidden" name="staff_id" value="<?= $stid ?>">
                                            <input type="hidden" name="next_status" value="<?= $ststatus === 'Active' ? 'Inactive' : 'Active' ?>">
                                            <button type="submit" name="toggle_staff" value="1" class="td-btn-outline td-btn-sm"><?= $ststatus === 'Active' ? 'Deactivate' : 'Activate' ?></button>
                                        </form>
                                        <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Delete this staff member?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                            <input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
                                            <input type="hidden" name="staff_id" value="<?= $stid ?>">
                                            <button type="submit" name="delete_staff" value="1" class="td-btn-danger-outline">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <tr id="staffEmptyRow" style="<?= empty($staff_list) ? '' : 'display:none;' ?>">
                        <td colspan="6" class="td-empty">No staff found.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Add / Edit Supplier Modal -->
<div class="td-modal-overlay" id="supplierModal" aria-hidden="true">
    <div class="td-modal" role="dialog" aria-modal="true" aria-labelledby="supplierModalTitle">
        <div class="td-modal-header">
            <h3 id="supplierModalTitle">Add Supplier</h3>
            <button type="button" class="td-modal-close" data-close-modal="supplierModal" aria-label="Close">&times;</button>
        </div>
        <form method="POST" action="" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
            <input type="hidden" name="supplier_id" id="supIdInput" value="0">
            <div class="td-modal-form-stack">
                <div class="td-field">
                    <label for="supCodeInput">Supplier code</label>
                    <input type="text" id="supCodeInput" name="code" placeholder="e.g. A0016">
                </div>
                <div class="td-field">
                    <label for="supNameInput">Supplier name *</label>
                    <input type="text" id="supNameInput" name="name" placeholder="Supplier Name" required>
                </div>
                <div class="td-field">
                    <label for="supMobileInput">Phone</label>
                    <input type="text" id="supMobileInput" name="mobile" placeholder="Phone Number">
                </div>
                <div class="td-field">
                    <label for="supEmailInput">Email</label>
                    <input type="email" id="supEmailInput" name="email" placeholder="supplier@example.com">
                </div>
                <div class="td-field">
                    <label for="supLocationInput">Location</label>
                    <input type="text" id="supLocationInput" name="location" placeholder="City / Country">
                </div>
                <div class="td-field">
                    <label for="supStatusInput">Status</label>
                    <select id="supStatusInput" name="status">
                        <option value="Active">Active</option>
                        <option value="Inactive">Inactive</option>
                    </select>
                </div>
                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 4px;">
                    <button type="button" class="td-btn-outline" data-close-modal="supplierModal">Cancel</button>
                    <button type="submit" name="save_supplier" value="1" class="td-btn-primary">Save Supplier</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Add / Edit Customer Modal -->
<div class="td-modal-overlay" id="customerModal" aria-hidden="true">
    <div class="td-modal" role="dialog" aria-modal="true" aria-labelledby="customerModalTitle">
        <div class="td-modal-header">
            <h3 id="customerModalTitle">Add Customer</h3>
            <button type="button" class="td-modal-close" data-close-modal="customerModal" aria-label="Close">&times;</button>
        </div>
        <form method="POST" action="" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
            <input type="hidden" name="customer_id" id="custIdInput" value="0">
            <div class="td-modal-form-stack">
                <div class="td-field">
                    <label for="custCodeInput">Customer code</label>
                    <input type="text" id="custCodeInput" name="code" placeholder="e.g. C0016">
                </div>
                <div class="td-field">
                    <label for="custNameInput">Customer name *</label>
                    <input type="text" id="custNameInput" name="name" placeholder="Customer Name" required>
                </div>
                <div class="td-field">
                    <label for="custMobileInput">Phone</label>
                    <input type="text" id="custMobileInput" name="mobile" placeholder="Phone Number">
                </div>
                <div class="td-field">
                    <label for="custEmailInput">Email</label>
                    <input type="email" id="custEmailInput" name="email" placeholder="customer@example.com">
                </div>
                <div class="td-field">
                    <label for="custLocationInput">Location</label>
                    <input type="text" id="custLocationInput" name="location" placeholder="City / Address">
                </div>
                <div class="td-field">
                    <label for="custStatusInput">Status</label>
                    <select id="custStatusInput" name="status">
                        <option value="Active">Active</option>
                        <option value="Inactive">Inactive</option>
                    </select>
                </div>
                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 4px;">
                    <button type="button" class="td-btn-outline" data-close-modal="customerModal">Cancel</button>
                    <button type="submit" name="save_customer" value="1" class="td-btn-primary">Save Customer</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Add / Edit Bank Modal -->
<div class="td-modal-overlay" id="bankModal" aria-hidden="true">
    <div class="td-modal" role="dialog" aria-modal="true" aria-labelledby="bankModalTitle">
        <div class="td-modal-header">
            <h3 id="bankModalTitle">Add Bank</h3>
            <button type="button" class="td-modal-close" data-close-modal="bankModal" aria-label="Close">&times;</button>
        </div>
        <form method="POST" action="" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
            <input type="hidden" name="bank_id" id="bankIdInput" value="0">
            <div class="td-modal-form-stack">
                <div class="td-field">
                    <label for="bankCodeInput">Bank code</label>
                    <input type="text" id="bankCodeInput" name="code" placeholder="e.g. QNB">
                </div>
                <div class="td-field">
                    <label for="bankNameInput">Bank name *</label>
                    <input type="text" id="bankNameInput" name="name" placeholder="Bank Name" required>
                </div>
                <div class="td-field">
                    <label for="bankMobileInput">Phone</label>
                    <input type="text" id="bankMobileInput" name="mobile" placeholder="Phone Number">
                </div>
                <div class="td-field">
                    <label for="bankEmailInput">Email</label>
                    <input type="email" id="bankEmailInput" name="email" placeholder="bank@example.com">
                </div>
                <div class="td-field">
                    <label for="bankLocationInput">Location</label>
                    <input type="text" id="bankLocationInput" name="location" placeholder="Branch / City">
                </div>
                <div class="td-field">
                    <label for="bankStatusInput">Status</label>
                    <select id="bankStatusInput" name="status">
                        <option value="Active">Active</option>
                        <option value="Inactive">Inactive</option>
                    </select>
                </div>
                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 4px;">
                    <button type="button" class="td-btn-outline" data-close-modal="bankModal">Cancel</button>
                    <button type="submit" name="save_bank" value="1" class="td-btn-primary">Save Bank</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Add / Edit POS Modal -->
<div class="td-modal-overlay" id="posModal" aria-hidden="true">
    <div class="td-modal" role="dialog" aria-modal="true" aria-labelledby="posModalTitle">
        <div class="td-modal-header">
            <h3 id="posModalTitle">Add POS</h3>
            <button type="button" class="td-modal-close" data-close-modal="posModal" aria-label="Close">&times;</button>
        </div>
        <form method="POST" action="" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
            <input type="hidden" name="pos_id" id="posIdInput" value="0">
            <div class="td-modal-form-stack">
                <div class="td-field">
                    <label for="posCodeInput">POS code</label>
                    <input type="text" id="posCodeInput" name="code" placeholder="e.g. CC009">
                </div>
                <div class="td-field">
                    <label for="posNameInput">POS / Account name *</label>
                    <input type="text" id="posNameInput" name="name" placeholder="Account Name" required>
                </div>
                <div class="td-field">
                    <label for="posCategoryInput">Category *</label>
                    <select id="posCategoryInput" name="pos_category">
                        <option value="pos_type">POS Type</option>
                        <option value="pos_card_type">POS Card Type</option>
                    </select>
                </div>
                <div class="td-field">
                    <label for="posMobileInput">Phone</label>
                    <input type="text" id="posMobileInput" name="mobile" placeholder="Phone Number">
                </div>
                <div class="td-field">
                    <label for="posEmailInput">Email</label>
                    <input type="email" id="posEmailInput" name="email" placeholder="pos@example.com">
                </div>
                <div class="td-field">
                    <label for="posLocationInput">Location</label>
                    <input type="text" id="posLocationInput" name="location" placeholder="Terminal / Branch">
                </div>
                <div class="td-field">
                    <label for="posStatusInput">Status</label>
                    <select id="posStatusInput" name="status">
                        <option value="Active">Active</option>
                        <option value="Inactive">Inactive</option>
                    </select>
                </div>
                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 4px;">
                    <button type="button" class="td-btn-outline" data-close-modal="posModal">Cancel</button>
                    <button type="submit" name="save_pos" value="1" class="td-btn-primary">Save POS</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Add / Edit Airline Modal -->
<div class="td-modal-overlay" id="airlineModal" aria-hidden="true">
    <div class="td-modal" role="dialog" aria-modal="true" aria-labelledby="airlineModalTitle">
        <div class="td-modal-header">
            <h3 id="airlineModalTitle">Add Airline</h3>
            <button type="button" class="td-modal-close" data-close-modal="airlineModal" aria-label="Close">&times;</button>
        </div>
        <form method="POST" action="" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
            <input type="hidden" name="airline_id" id="airIdInput" value="0">
            <div class="td-modal-form-stack">
                <div class="td-field">
                    <label for="airCodeInput">A/C Code</label>
                    <input type="text" id="airCodeInput" name="code" placeholder="e.g. QR157">
                </div>
                <div class="td-field">
                    <label for="airLineCodeInput">Airline Code</label>
                    <input type="text" id="airLineCodeInput" name="airline_code" placeholder="e.g. QR">
                </div>
                <div class="td-field">
                    <label for="airNumCodeInput">Numeric Code</label>
                    <input type="text" id="airNumCodeInput" name="numeric_code" placeholder="e.g. 157">
                </div>
                <div class="td-field">
                    <label for="airNameInput">Airline name *</label>
                    <input type="text" id="airNameInput" name="name" placeholder="Airline Name" required>
                </div>
                <div class="td-field">
                    <label for="airStatusInput">Status</label>
                    <select id="airStatusInput" name="status">
                        <option value="Active">Active</option>
                        <option value="Inactive">Inactive</option>
                    </select>
                </div>
                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 4px;">
                    <button type="button" class="td-btn-outline" data-close-modal="airlineModal">Cancel</button>
                    <button type="submit" name="save_airline" value="1" class="td-btn-primary">Save Airline</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Add / Edit Supplier Card Modal -->
<div class="td-modal-overlay" id="supplierCardModal" aria-hidden="true">
    <div class="td-modal" role="dialog" aria-modal="true" aria-labelledby="supplierCardModalTitle">
        <div class="td-modal-header">
            <h3 id="supplierCardModalTitle">Add Supplier Card</h3>
            <button type="button" class="td-modal-close" data-close-modal="supplierCardModal" aria-label="Close">&times;</button>
        </div>
        <form method="POST" action="" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
            <input type="hidden" name="supplier_card_id" id="scIdInput" value="0">
            <div class="td-modal-form-stack">
                <div class="td-field">
                    <label for="scCodeInput">Card code</label>
                    <input type="text" id="scCodeInput" name="code" placeholder="e.g. CCC008">
                </div>
                <div class="td-field">
                    <label for="scNameInput">Card name *</label>
                    <input type="text" id="scNameInput" name="name" placeholder="Card Name" required>
                </div>
                <div class="td-field">
                    <label for="scMobileInput">Phone</label>
                    <input type="text" id="scMobileInput" name="mobile" placeholder="Phone Number">
                </div>
                <div class="td-field">
                    <label for="scEmailInput">Email</label>
                    <input type="email" id="scEmailInput" name="email" placeholder="card@example.com">
                </div>
                <div class="td-field">
                    <label for="scLocationInput">Location</label>
                    <input type="text" id="scLocationInput" name="location" placeholder="Branch / City">
                </div>
                <div class="td-field">
                    <label for="scStatusInput">Status</label>
                    <select id="scStatusInput" name="status">
                        <option value="Active">Active</option>
                        <option value="Inactive">Inactive</option>
                    </select>
                </div>
                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 4px;">
                    <button type="button" class="td-btn-outline" data-close-modal="supplierCardModal">Cancel</button>
                    <button type="submit" name="save_supplier_card" value="1" class="td-btn-primary">Save Supplier Card</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Add / Edit Staff Modal -->
<div class="td-modal-overlay" id="staffModal" aria-hidden="true">
    <div class="td-modal" role="dialog" aria-modal="true" aria-labelledby="staffModalTitle">
        <div class="td-modal-header">
            <h3 id="staffModalTitle">Add Staff</h3>
            <button type="button" class="td-modal-close" data-close-modal="staffModal" aria-label="Close">&times;</button>
        </div>
        <form method="POST" action="" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
            <input type="hidden" name="staff_id" id="staffIdInput" value="0">
            <div class="td-modal-form-stack">
                <div class="td-field">
                    <label for="staffCodeInput">Staff code</label>
                    <input type="text" id="staffCodeInput" name="code" placeholder="e.g. ST001">
                </div>
                <div class="td-field">
                    <label for="staffNameInput">Staff name *</label>
                    <input type="text" id="staffNameInput" name="name" placeholder="Staff Name" required>
                </div>
                <div class="td-field">
                    <label for="staffMobileInput">Phone</label>
                    <input type="text" id="staffMobileInput" name="mobile" placeholder="Phone Number">
                </div>
                <div class="td-field">
                    <label for="staffEmailInput">Email</label>
                    <input type="email" id="staffEmailInput" name="email" placeholder="staff@example.com">
                </div>
                <div class="td-field">
                    <label for="staffLocationInput">Location</label>
                    <input type="text" id="staffLocationInput" name="location" placeholder="Branch / City">
                </div>
                <div class="td-field">
                    <label for="staffPasswordInput">Login password <span style="font-weight:400;color:#64748b;" id="staffPasswordHint">(min 6 chars to enable login)</span></label>
                    <input type="password" id="staffPasswordInput" name="login_password" minlength="6" placeholder="Set password for staff login">
                </div>
                <div class="td-field">
                    <label for="staffStatusInput">Status</label>
                    <select id="staffStatusInput" name="status">
                        <option value="Active">Active</option>
                        <option value="Inactive">Inactive</option>
                    </select>
                </div>
                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 4px;">
                    <button type="button" class="td-btn-outline" data-close-modal="staffModal">Cancel</button>
                    <button type="submit" name="save_staff" value="1" class="td-btn-primary">Save Staff</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Import Excel Modal (Suppliers / Customers / Banks / POS / Airlines / Supplier Card / Staff) -->
<div class="td-modal-overlay" id="partyImportModal" aria-hidden="true">
    <div class="td-modal" role="dialog" aria-modal="true" aria-labelledby="partyImportTitle">
        <div class="td-modal-header">
            <h3 id="partyImportTitle">Import from Excel</h3>
            <button type="button" class="td-modal-close" data-close-modal="partyImportModal" aria-label="Close">&times;</button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" id="partyImportForm">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="client_id" value="<?= $selected_client_id ?>">
            <input type="hidden" name="import_target" id="importTargetInput" value="suppliers">
            <input type="hidden" name="parsed_rows_json" id="parsedRowsJsonInput" value="">
            <div class="td-modal-form-stack">
                <div class="td-import-note">
                    Upload an <strong>.xlsx</strong> or <strong>.csv</strong> file with columns:
                    <strong>Code</strong>, <strong>Name</strong>, <strong>Phone</strong>, <strong>Email</strong>, <strong>Location</strong>, <strong>Status</strong>.
                    <div class="td-template-links">
                        <a href="index.php?download_template=suppliers&fmt=xlsx" id="tplXlsxLink">Download Sample Excel (.xlsx)</a>
                        <a href="index.php?download_template=suppliers&fmt=csv" id="tplCsvLink">Download Sample CSV</a>
                    </div>
                </div>
                <div class="td-field">
                    <label for="partyImportFile">Excel / CSV file *</label>
                    <input type="file" id="partyImportFile" name="import_file" accept=".xlsx,.csv" style="padding: 8px 12px; height: auto;" required>
                </div>
                <div class="td-field">
                    <label for="duplicateModeSelect">If name already exists</label>
                    <select id="duplicateModeSelect" name="duplicate_mode">
                        <option value="skip">Skip existing records</option>
                        <option value="update">Update existing phone, email, location &amp; status</option>
                    </select>
                </div>
                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 4px;">
                    <button type="button" class="td-btn-outline" data-close-modal="partyImportModal">Cancel</button>
                    <button type="submit" name="import_parties" value="1" class="td-btn-primary">Import</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    function openModal(id) {
        const el = document.getElementById(id);
        if (el) {
            el.classList.add('is-open');
            el.setAttribute('aria-hidden', 'false');
        }
    }
    function closeModal(id) {
        const el = document.getElementById(id);
        if (el) {
            el.classList.remove('is-open');
            el.setAttribute('aria-hidden', 'true');
        }
    }

    document.querySelectorAll('[data-close-modal]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            closeModal(btn.getAttribute('data-close-modal'));
        });
    });
    document.querySelectorAll('.td-modal-overlay').forEach(function (overlay) {
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) closeModal(overlay.id);
        });
    });

    function switchClientTab(tab) {
        const valid = ['suppliers', 'customers', 'banks', 'pos', 'supplier_cards', 'staff', 'airlines'];
        const nextTab = valid.includes(tab) ? tab : 'suppliers';
        document.querySelectorAll('[data-client-tab]').forEach(function (btn) {
            const active = btn.getAttribute('data-client-tab') === nextTab;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        document.querySelectorAll('[data-tab-panel]').forEach(function (panel) {
            panel.classList.toggle('is-active', panel.getAttribute('data-tab-panel') === nextTab);
        });
        try {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', nextTab);
            window.history.replaceState({}, '', url.toString());
        } catch (e) {}
    }

    document.querySelectorAll('[data-client-tab]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            switchClientTab(btn.getAttribute('data-client-tab'));
        });
    });

    function openImportModal(target) {
        const validTargets = ['suppliers', 'customers', 'banks', 'pos', 'supplier_cards', 'staff', 'airlines'];
        const cleanTarget = validTargets.includes(target) ? target : 'suppliers';
        const titleMap = {
            suppliers: 'Import Suppliers from Excel',
            customers: 'Import Customers from Excel',
            banks: 'Import Banks from Excel',
            pos: 'Import POS from Excel',
            supplier_cards: 'Import Supplier Cards from Excel',
            staff: 'Import Staff from Excel',
            airlines: 'Import Airlines from Excel'
        };
        document.getElementById('partyImportTitle').textContent = titleMap[cleanTarget];
        document.getElementById('importTargetInput').value = cleanTarget;
        document.getElementById('parsedRowsJsonInput').value = '';
        const fileEl = document.getElementById('partyImportFile');
        if (fileEl) fileEl.value = '';
        const xLink = document.getElementById('tplXlsxLink');
        const cLink = document.getElementById('tplCsvLink');
        if (xLink) xLink.href = 'index.php?download_template=' + cleanTarget + '&fmt=xlsx';
        if (cLink) cLink.href = 'index.php?download_template=' + cleanTarget + '&fmt=csv';
        openModal('partyImportModal');
    }

    document.getElementById('openImportSupplierBtn')?.addEventListener('click', function () {
        openImportModal('suppliers');
    });
    document.getElementById('openImportCustomerBtn')?.addEventListener('click', function () {
        openImportModal('customers');
    });
    document.getElementById('openImportBankBtn')?.addEventListener('click', function () {
        openImportModal('banks');
    });
    document.getElementById('openImportPosBtn')?.addEventListener('click', function () {
        openImportModal('pos');
    });
    document.getElementById('openImportAirlineBtn')?.addEventListener('click', function () {
        openImportModal('airlines');
    });
    document.getElementById('openImportScBtn')?.addEventListener('click', function () {
        openImportModal('supplier_cards');
    });
    document.getElementById('openImportStaffBtn')?.addEventListener('click', function () {
        openImportModal('staff');
    });

    document.getElementById('openAddSupplierBtn')?.addEventListener('click', function () {
        document.getElementById('supplierModalTitle').textContent = 'Add Supplier';
        document.getElementById('supIdInput').value = '0';
        document.getElementById('supCodeInput').value = '';
        document.getElementById('supNameInput').value = '';
        document.getElementById('supMobileInput').value = '';
        document.getElementById('supEmailInput').value = '';
        document.getElementById('supLocationInput').value = '';
        document.getElementById('supStatusInput').value = 'Active';
        openModal('supplierModal');
        document.getElementById('supCodeInput').focus();
    });

    document.querySelectorAll('.edit-supplier-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('supplierModalTitle').textContent = 'Edit Supplier';
            document.getElementById('supIdInput').value = btn.getAttribute('data-id') || '0';
            document.getElementById('supCodeInput').value = btn.getAttribute('data-code') || '';
            document.getElementById('supNameInput').value = btn.getAttribute('data-name') || '';
            document.getElementById('supMobileInput').value = btn.getAttribute('data-mobile') || '';
            document.getElementById('supEmailInput').value = btn.getAttribute('data-email') || '';
            document.getElementById('supLocationInput').value = btn.getAttribute('data-location') || '';
            document.getElementById('supStatusInput').value = btn.getAttribute('data-status') || 'Active';
            openModal('supplierModal');
        });
    });

    document.getElementById('openAddCustomerBtn')?.addEventListener('click', function () {
        document.getElementById('customerModalTitle').textContent = 'Add Customer';
        document.getElementById('custIdInput').value = '0';
        document.getElementById('custCodeInput').value = '';
        document.getElementById('custNameInput').value = '';
        document.getElementById('custMobileInput').value = '';
        document.getElementById('custEmailInput').value = '';
        document.getElementById('custLocationInput').value = '';
        document.getElementById('custStatusInput').value = 'Active';
        openModal('customerModal');
        document.getElementById('custCodeInput').focus();
    });

    document.querySelectorAll('.edit-customer-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('customerModalTitle').textContent = 'Edit Customer';
            document.getElementById('custIdInput').value = btn.getAttribute('data-id') || '0';
            document.getElementById('custCodeInput').value = btn.getAttribute('data-code') || '';
            document.getElementById('custNameInput').value = btn.getAttribute('data-name') || '';
            document.getElementById('custMobileInput').value = btn.getAttribute('data-mobile') || '';
            document.getElementById('custEmailInput').value = btn.getAttribute('data-email') || '';
            document.getElementById('custLocationInput').value = btn.getAttribute('data-location') || '';
            document.getElementById('custStatusInput').value = btn.getAttribute('data-status') || 'Active';
            openModal('customerModal');
        });
    });

    document.getElementById('openAddBankBtn')?.addEventListener('click', function () {
        document.getElementById('bankModalTitle').textContent = 'Add Bank';
        document.getElementById('bankIdInput').value = '0';
        document.getElementById('bankCodeInput').value = '';
        document.getElementById('bankNameInput').value = '';
        document.getElementById('bankMobileInput').value = '';
        document.getElementById('bankEmailInput').value = '';
        document.getElementById('bankLocationInput').value = '';
        document.getElementById('bankStatusInput').value = 'Active';
        openModal('bankModal');
        document.getElementById('bankCodeInput').focus();
    });

    document.querySelectorAll('.edit-bank-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('bankModalTitle').textContent = 'Edit Bank';
            document.getElementById('bankIdInput').value = btn.getAttribute('data-id') || '0';
            document.getElementById('bankCodeInput').value = btn.getAttribute('data-code') || '';
            document.getElementById('bankNameInput').value = btn.getAttribute('data-name') || '';
            document.getElementById('bankMobileInput').value = btn.getAttribute('data-mobile') || '';
            document.getElementById('bankEmailInput').value = btn.getAttribute('data-email') || '';
            document.getElementById('bankLocationInput').value = btn.getAttribute('data-location') || '';
            document.getElementById('bankStatusInput').value = btn.getAttribute('data-status') || 'Active';
            openModal('bankModal');
        });
    });

    document.getElementById('openAddPosBtn')?.addEventListener('click', function () {
        document.getElementById('posModalTitle').textContent = 'Add POS';
        document.getElementById('posIdInput').value = '0';
        document.getElementById('posCodeInput').value = '';
        document.getElementById('posNameInput').value = '';
        document.getElementById('posCategoryInput').value = 'pos_type';
        document.getElementById('posMobileInput').value = '';
        document.getElementById('posEmailInput').value = '';
        document.getElementById('posLocationInput').value = '';
        document.getElementById('posStatusInput').value = 'Active';
        openModal('posModal');
        document.getElementById('posCodeInput').focus();
    });

    document.querySelectorAll('.edit-pos-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('posModalTitle').textContent = 'Edit POS';
            document.getElementById('posIdInput').value = btn.getAttribute('data-id') || '0';
            document.getElementById('posCodeInput').value = btn.getAttribute('data-code') || '';
            document.getElementById('posNameInput').value = btn.getAttribute('data-name') || '';
            document.getElementById('posCategoryInput').value = btn.getAttribute('data-category') || 'pos_type';
            document.getElementById('posMobileInput').value = btn.getAttribute('data-mobile') || '';
            document.getElementById('posEmailInput').value = btn.getAttribute('data-email') || '';
            document.getElementById('posLocationInput').value = btn.getAttribute('data-location') || '';
            document.getElementById('posStatusInput').value = btn.getAttribute('data-status') || 'Active';
            openModal('posModal');
        });
    });

    document.getElementById('openAddAirlineBtn')?.addEventListener('click', function () {
        document.getElementById('airlineModalTitle').textContent = 'Add Airline';
        document.getElementById('airIdInput').value = '0';
        document.getElementById('airCodeInput').value = '';
        document.getElementById('airLineCodeInput').value = '';
        document.getElementById('airNumCodeInput').value = '';
        document.getElementById('airNameInput').value = '';
        document.getElementById('airStatusInput').value = 'Active';
        openModal('airlineModal');
        document.getElementById('airCodeInput').focus();
    });

    document.querySelectorAll('.edit-airline-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('airlineModalTitle').textContent = 'Edit Airline';
            document.getElementById('airIdInput').value = btn.getAttribute('data-id') || '0';
            document.getElementById('airCodeInput').value = btn.getAttribute('data-code') || '';
            document.getElementById('airLineCodeInput').value = btn.getAttribute('data-airline-code') || '';
            document.getElementById('airNumCodeInput').value = btn.getAttribute('data-numeric-code') || '';
            document.getElementById('airNameInput').value = btn.getAttribute('data-name') || '';
            document.getElementById('airStatusInput').value = btn.getAttribute('data-status') || 'Active';
            openModal('airlineModal');
        });
    });

    function bindDirectoryFilter(searchId, statusId, tableId, emptyRowId, countPillId) {
        const searchEl = document.getElementById(searchId);
        const statusEl = document.getElementById(statusId);
        const tableEl = document.getElementById(tableId);
        const emptyEl = document.getElementById(emptyRowId);
        const pillEl = document.getElementById(countPillId);
        if (!tableEl) return;

        function applyFilter() {
            const q = (searchEl?.value || '').trim().toLowerCase();
            const st = statusEl?.value || '';
            const rows = Array.from(tableEl.querySelectorAll('tbody tr[data-search]'));
            let visible = 0;
            rows.forEach(function (row) {
                const hay = row.getAttribute('data-search') || '';
                const rst = row.getAttribute('data-status') || '';
                const ok = (q === '' || hay.includes(q)) && (st === '' || rst === st);
                row.style.display = ok ? '' : 'none';
                if (ok) visible++;
            });
            if (emptyEl) emptyEl.style.display = visible === 0 ? '' : 'none';
            if (pillEl) pillEl.textContent = String(visible);
        }

        searchEl?.addEventListener('input', applyFilter);
        statusEl?.addEventListener('change', applyFilter);
    }

    document.getElementById('openAddScBtn')?.addEventListener('click', function () {
        document.getElementById('supplierCardModalTitle').textContent = 'Add Supplier Card';
        document.getElementById('scIdInput').value = '0';
        document.getElementById('scCodeInput').value = '';
        document.getElementById('scNameInput').value = '';
        document.getElementById('scMobileInput').value = '';
        document.getElementById('scEmailInput').value = '';
        document.getElementById('scLocationInput').value = '';
        document.getElementById('scStatusInput').value = 'Active';
        openModal('supplierCardModal');
        document.getElementById('scCodeInput').focus();
    });

    document.querySelectorAll('.edit-sc-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('supplierCardModalTitle').textContent = 'Edit Supplier Card';
            document.getElementById('scIdInput').value = btn.getAttribute('data-id') || '0';
            document.getElementById('scCodeInput').value = btn.getAttribute('data-code') || '';
            document.getElementById('scNameInput').value = btn.getAttribute('data-name') || '';
            document.getElementById('scMobileInput').value = btn.getAttribute('data-mobile') || '';
            document.getElementById('scEmailInput').value = btn.getAttribute('data-email') || '';
            document.getElementById('scLocationInput').value = btn.getAttribute('data-location') || '';
            document.getElementById('scStatusInput').value = btn.getAttribute('data-status') || 'Active';
            openModal('supplierCardModal');
        });
    });

    document.getElementById('openAddStaffBtn')?.addEventListener('click', function () {
        document.getElementById('staffModalTitle').textContent = 'Add Staff';
        document.getElementById('staffIdInput').value = '0';
        document.getElementById('staffCodeInput').value = '';
        document.getElementById('staffNameInput').value = '';
        document.getElementById('staffMobileInput').value = '';
        document.getElementById('staffEmailInput').value = '';
        document.getElementById('staffLocationInput').value = '';
        document.getElementById('staffPasswordInput').value = '';
        document.getElementById('staffPasswordHint').textContent = '(min 6 chars to enable login)';
        document.getElementById('staffStatusInput').value = 'Active';
        openModal('staffModal');
        document.getElementById('staffNameInput').focus();
    });

    document.querySelectorAll('.edit-staff-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('staffModalTitle').textContent = 'Edit Staff';
            document.getElementById('staffIdInput').value = btn.getAttribute('data-id') || '0';
            document.getElementById('staffCodeInput').value = btn.getAttribute('data-code') || '';
            document.getElementById('staffNameInput').value = btn.getAttribute('data-name') || '';
            document.getElementById('staffMobileInput').value = btn.getAttribute('data-mobile') || '';
            document.getElementById('staffEmailInput').value = btn.getAttribute('data-email') || '';
            document.getElementById('staffLocationInput').value = btn.getAttribute('data-location') || '';
            document.getElementById('staffPasswordInput').value = '';
            document.getElementById('staffPasswordHint').textContent = btn.getAttribute('data-has-login') === '1'
                ? '(leave blank to keep current password)'
                : '(min 6 chars to enable login)';
            document.getElementById('staffStatusInput').value = btn.getAttribute('data-status') || 'Active';
            openModal('staffModal');
        });
    });

    bindDirectoryFilter('supSearchInput', 'supStatusFilter', 'suppliersTable', 'supEmptyRow', 'supCountPill');
    bindDirectoryFilter('custSearchInput', 'custStatusFilter', 'customersTable', 'custEmptyRow', 'custCountPill');
    bindDirectoryFilter('bankSearchInput', 'bankStatusFilter', 'banksTable', 'bankEmptyRow', 'bankCountPill');
    bindDirectoryFilter('posSearchInput', 'posStatusFilter', 'posTable', 'posEmptyRow', 'posCountPill');
    bindDirectoryFilter('scSearchInput', 'scStatusFilter', 'supplierCardsTable', 'scEmptyRow', 'scCountPill');
    bindDirectoryFilter('staffSearchInput', 'staffStatusFilter', 'staffTable', 'staffEmptyRow', 'staffCountPill');
    bindDirectoryFilter('airSearchInput', 'airStatusFilter', 'airlinesTable', 'airEmptyRow', 'airCountPill');

    document.querySelectorAll('.td-sort-order-input').forEach(function (inp) {
        inp.addEventListener('change', function () {
            const table = inp.getAttribute('data-table') || '';
            const id = inp.getAttribute('data-id') || '0';
            const rawVal = parseInt(inp.value, 10);
            const sortOrder = (!isNaN(rawVal) && rawVal > 0) ? rawVal : 0;
            inp.value = sortOrder > 0 ? String(sortOrder) : '';
            const tr = inp.closest('tr');
            if (tr) tr.setAttribute('data-sort-order', String(sortOrder));

            const fd = new FormData();
            fd.append('csrf_token', <?= json_encode($csrf_token) ?>);
            fd.append('client_id', <?= json_encode((string) $selected_client_id) ?>);
            fd.append('save_sort_order', '1');
            fd.append('table', table);
            fd.append('id', id);
            fd.append('sort_order', String(sortOrder));

            inp.style.borderColor = '#94a3b8';
            fetch(window.location.href, { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res && res.ok) {
                        inp.style.borderColor = '#10b981';
                        setTimeout(function () { inp.style.borderColor = ''; }, 900);
                        const tbody = tr ? tr.closest('tbody') : null;
                        if (tbody) {
                            const rows = Array.from(tbody.querySelectorAll('tr[data-sort-name]'));
                            rows.sort(function (a, b) {
                                const oa = parseInt(a.getAttribute('data-sort-order') || '0', 10);
                                const ob = parseInt(b.getAttribute('data-sort-order') || '0', 10);
                                const ga = oa > 0 ? 0 : 1;
                                const gb = ob > 0 ? 0 : 1;
                                if (ga !== gb) return ga - gb;
                                if (oa !== ob) return oa - ob;
                                const na = a.getAttribute('data-sort-name') || '';
                                const nb = b.getAttribute('data-sort-name') || '';
                                return na.localeCompare(nb);
                            });
                            rows.forEach(function (r) { tbody.appendChild(r); });
                        }
                    } else {
                        inp.style.borderColor = '#ef4444';
                    }
                })
                .catch(function () {
                    inp.style.borderColor = '#ef4444';
                });
        });
    });

    const clientsSearchEl = document.getElementById('clientsSearchInput');
    if (clientsSearchEl) {
        clientsSearchEl.addEventListener('input', function () {
            const q = clientsSearchEl.value.trim().toLowerCase();
            const cards = Array.from(document.querySelectorAll('#clientsGrid [data-client-search]'));
            let vis = 0;
            cards.forEach(function (card) {
                const hay = card.getAttribute('data-client-search') || '';
                const ok = q === '' || hay.includes(q);
                card.style.display = ok ? '' : 'none';
                if (ok) vis++;
            });
            const pill = document.getElementById('clientsCountPill');
            const emptyMsg = document.getElementById('clientsEmptyMsg');
            if (pill) pill.textContent = String(vis);
            if (emptyMsg) emptyMsg.style.display = vis === 0 ? '' : 'none';
        });
    }
});
</script>
</body>
</html>
