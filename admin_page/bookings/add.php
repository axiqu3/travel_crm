<?php
require_once(__DIR__ . "/../../includes/db.php");
require_once(__DIR__ . "/../../includes/auth.php");
check_auth('admin');
require_once(__DIR__ . "/../../includes/booking_ocr_helper.php");

$max_serial_res = mysqli_query($db, "SELECT MAX(CAST(serial_no AS UNSIGNED)) AS max_serial FROM bookings WHERE serial_no REGEXP '^[0-9]+$'");
$max_serial_row = mysqli_fetch_assoc($max_serial_res);
$max_serial_val = intval($max_serial_row['max_serial'] ?? 0);

$max_id_res = mysqli_query($db, "SELECT MAX(id) AS max_id FROM bookings");
$max_id_row = mysqli_fetch_assoc($max_id_res);
$max_id_val = intval($max_id_row['max_id'] ?? 0);

$default_serial = max($max_serial_val, $max_id_val) + 1;

$text = "";
$message = "";
$message_type = "";
$ticket_path = "";
$document_type = "";
$verification_success = false;

function ocr_command_exists($command) {
    if (file_exists($command) && !is_dir($command)) {
        return true;
    }
    $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
    if (in_array('exec', $disabled, true)) {
        return false;
    }
    $check = stripos(PHP_OS, 'WIN') === 0 ? 'where ' : 'command -v ';
    $output = [];
    $code = 1;
    @exec($check . escapeshellarg($command), $output, $code);
    return $code === 0;
}

function find_ocr_command($commands) {
    foreach ($commands as $command) {
        if (ocr_command_exists($command)) {
            return $command;
        }
    }
    return null;
}

function run_ocr_command($command) {
    $output = [];
    $code = 0;
    @exec($command . " 2>&1", $output, $code);
    return [$code, implode("\n", $output)];
}

function normalize_ticket_text($text) {
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace('/[ \t]+/', ' ', $text);
    $text = preg_replace('/\n{3,}/', "\n\n", $text);
    return trim($text);
}

function extract_ticket_text($target, $upload_real, &$error = "", &$secondary_text = "") {
    return extract_booking_ticket_text($target, $upload_real, $error, $secondary_text);
}

// Reset state if requested
if (isset($_GET['reset']) || (empty($_POST) && !isset($_GET['enquiry_id']) && !isset($_GET['customer_name']) && !isset($_GET['success']))) {
    unset($_SESSION['verified_booking']);
    $ticket_path = "";
    $document_type = "";
    $verification_success = false;
}

// Handle File OCR Extraction
if (isset($_POST["extract_ticket"])) {
    unset($_SESSION['verified_booking']);
    $ticket_path = "";
    $document_type = "";
    $verification_success = false;

    if (isset($_FILES["ticket"])) {
        $file = $_FILES["ticket"];
        
        if ($file["error"] !== UPLOAD_ERR_OK) {
            $message = "File upload failed with error code: " . $file["error"];
            $message_type = "error";
        } elseif ($file["size"] > 10 * 1024 * 1024) {
            $message = "File is too large. Maximum size allowed is 10MB.";
            $message_type = "error";
        } else {
            $allowed_exts = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
            $extension = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
            if (!in_array($extension, $allowed_exts)) {
                $message = "Invalid file extension. Only PDF, JPG, JPEG, PNG, and WEBP files are allowed.";
                $message_type = "error";
            } else {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime_type = finfo_file($finfo, $file["tmp_name"]);
                finfo_close($finfo);
                
                $allowed_mimes = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
                if (!in_array($mime_type, $allowed_mimes)) {
                    $message = "Invalid file type. Only PDF, JPG, JPEG, PNG, and WEBP files are allowed.";
                    $message_type = "error";
                } elseif (!is_uploaded_file($file["tmp_name"])) {
                    $message = "Invalid file upload attempt.";
                    $message_type = "error";
                } else {
                    $upload_dir = __DIR__ . "/../../uploads/tickets/";
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    
                    $safe_name = time() . "_" . bin2hex(random_bytes(8)) . "." . $extension;
                    $target = $upload_dir . $safe_name;
                    
                    if (move_uploaded_file($file["tmp_name"], $target)) {
                        $upload_real = realpath($upload_dir);
                        $ocr_error = "";
                        $secondary_text = "";
                        $text = extract_ticket_text($target, $upload_real, $ocr_error, $secondary_text);
                        
                        if (!empty($text)) {
                            $detected = detect_booking_document_type($text);
                            if ($detected === 'flight_ticket' || $detected === 'hotel_voucher' || $detected === 'visa') {
                                $document_type = $detected;
                                $ticket_path = "uploads/tickets/" . $safe_name;
                                $verification_success = true;
                                
                                if ($document_type === 'flight_ticket') {
                                    $ocr_details = extract_flight_ocr_details($text, $secondary_text);
                                } elseif ($document_type === 'hotel_voucher') {
                                    $ocr_details = extract_hotel_ocr_details($text);
                                } else {
                                    $ocr_details = extract_visa_ocr_details($text);
                                }
                                $ocr_details['serial_no'] = $default_serial;
                                
                                $_SESSION['verified_booking'] = [
                                    'ticket_path' => $ticket_path,
                                    'document_type' => $document_type,
                                    'ocr_details' => $ocr_details,
                                    'text' => $text
                                ];
                                
                                $verified_messages = [
                                    'flight_ticket' => 'Flight Ticket verified successfully. Please review the extracted details.',
                                    'hotel_voucher' => 'Hotel Voucher verified successfully. Please review the extracted details.',
                                    'visa' => 'Visa document verified successfully. Please review the extracted details.'
                                ];
                                $message = $verified_messages[$document_type];
                                $message_type = "success";
                            } else {
                                @unlink($target);
                                $message = "This document could not be verified as a Flight Ticket, Hotel Voucher, or Visa. Please upload a valid supported document.";
                                $message_type = "error";
                                $document_type = "unknown";
                            }
                        } else {
                            @unlink($target);
                            $message = "This document could not be verified as a Flight Ticket, Hotel Voucher, or Visa. Please upload a valid supported document.";
                            $message_type = "error";
                            $document_type = "unknown";
                        }
                    } else {
                        $message = "Failed to store the uploaded file.";
                        $message_type = "error";
                    }
                }
            }
        }
    } else {
        $message = "No file was selected.";
        $message_type = "error";
    }
}

function ensure_booking_remarks_column($db) {
    $result = mysqli_query($db, "SHOW COLUMNS FROM bookings LIKE 'remarks'");
    if ($result && mysqli_num_rows($result) == 0) {
        mysqli_query($db, "ALTER TABLE bookings ADD COLUMN remarks TEXT NULL");
    }
}

// Restore session state if exists
if (isset($_SESSION['verified_booking']) && !empty($_SESSION['verified_booking']['ticket_path'])) {
    $ticket_path = $_SESSION['verified_booking']['ticket_path'];
    $document_type = $_SESSION['verified_booking']['document_type'];
    $single_ocr = $_SESSION['verified_booking']['ocr_details'];
    $verification_success = true;
} else {
    $single_ocr = [
        'serial_no' => $default_serial,
        'booking_date' => date('Y-m-d'),
        'customer_type' => $_GET['customer_type'] ?? '',
        'assigned_user' => $_SESSION['user_name'] ?? ''
    ];
}

// Handle Saving Booking to DB
if (isset($_POST["save_booking"])) {
    ensure_booking_remarks_column($db);

    $created_by = mysqli_real_escape_string($db, $_SESSION['user_name'] ?? 'System');
    $post_ticket_path = $_POST["ticket_path"] ?? "";
    $post_document_type = $_POST["document_type"] ?? "";

    if (!isset($_SESSION['verified_booking']) || 
        $_SESSION['verified_booking']['ticket_path'] !== $post_ticket_path ||
        $_SESSION['verified_booking']['document_type'] !== $post_document_type) {
        
        $message = "Session verification mismatch. Please verify the document again.";
        $message_type = "error";
    } else {
        $ticket_path = mysqli_real_escape_string($db, $post_ticket_path);
        $document_type = $post_document_type;
        $service_type = $document_type;
        
        $attachment_type_map = [
            'flight_ticket' => 'Ticket',
            'hotel_voucher' => 'Voucher',
            'visa' => 'Visa'
        ];
        $attachment_type = $attachment_type_map[$document_type] ?? 'Other';

        // Helper functions for formatting values
        function escape_date($db, $val) {
            if (empty($val) || $val === '0000-00-00') {
                return "NULL";
            }
            return "'" . mysqli_real_escape_string($db, $val) . "'";
        }

        function escape_int($val) {
            if ($val === "" || $val === null) {
                return "NULL";
            }
            return intval($val);
        }

        function escape_decimal($val) {
            if ($val === "" || $val === null) {
                return "NULL";
            }
            return floatval($val);
        }

        // Server-side validation rules
        $errors = [];
        if ($document_type !== 'flight_ticket' && $document_type !== 'hotel_voucher' && $document_type !== 'visa') {
            $errors[] = "Invalid Document Type.";
        }
        if (empty($_POST["customer_type"])) $errors[] = "Customer Type is required.";
        if (empty($_POST["customer_name"])) $errors[] = "Customer / Agency Name is required.";
        if (empty($_POST["supplier_name"])) $errors[] = "Supplier is required.";
        if (!isset($_POST["buying_cost"]) || $_POST["buying_cost"] === "") $errors[] = "Buying Cost is required.";
        if (!isset($_POST["selling_cost"]) || $_POST["selling_cost"] === "") $errors[] = "Selling Cost is required.";
        if (isset($_POST["buying_cost"]) && $_POST["buying_cost"] !== "" && !is_numeric($_POST["buying_cost"])) $errors[] = "Buying Cost must be a valid number.";
        if (isset($_POST["selling_cost"]) && $_POST["selling_cost"] !== "" && !is_numeric($_POST["selling_cost"])) $errors[] = "Selling Cost must be a valid number.";

        if ($document_type === 'flight_ticket') {
            $required_flight_fields = [
                'passenger_name' => 'Passenger Name',
                'pnr' => 'PNR Code',
                'flight_number' => 'Flight Number',
                'airline_name' => 'Airline Name',
                'from_city' => 'Origin',
                'to_city' => 'Destination',
                'departure_date' => 'Departure Date',
                'departure_time' => 'Departure Time',
                'arrival_date' => 'Arrival Date',
                'arrival_time' => 'Arrival Time'
            ];
            foreach ($required_flight_fields as $field => $label) {
                if (empty($_POST[$field])) $errors[] = "$label is required.";
            }
        } elseif ($document_type === 'hotel_voucher') {
            if (empty($_POST["country"])) $errors[] = "Country is required.";
            if (empty($_POST["city"])) $errors[] = "City is required.";
            if (empty($_POST["hotel"])) $errors[] = "Hotel is required.";
            if (empty($_POST["region"])) $errors[] = "Region is required.";
            if (empty($_POST["origin_country"])) $errors[] = "Origin Country is required.";
            if (empty($_POST["issuing_staff"])) $errors[] = "Issuing Staff is required.";
            if (empty($_POST["booking_staff"])) $errors[] = "Booking Staff is required.";
            if (empty($_POST["issue_date"])) $errors[] = "Issue Date is required.";
            if (empty($_POST["guests"])) $errors[] = "Guests is required.";
            if (empty($_POST["check_in"])) $errors[] = "Check In Date is required.";
            if (empty($_POST["check_out"])) $errors[] = "Check Out Date is required.";
            if (empty($_POST["room_type"])) $errors[] = "Room Type is required.";
            if (empty($_POST["meals_plan"])) $errors[] = "Meals Plan is required.";
            if (!isset($_POST["no_of_adults"]) || $_POST["no_of_adults"] === "") $errors[] = "Number of Adults is required.";
            if (!isset($_POST["no_of_children"]) || $_POST["no_of_children"] === "") $errors[] = "Number of Children is required.";
            if (!isset($_POST["no_of_rooms"]) || $_POST["no_of_rooms"] === "") $errors[] = "Number of Rooms is required.";
            if (!isset($_POST["no_of_nights"]) || $_POST["no_of_nights"] === "") $errors[] = "Number of Nights is required.";
            if (empty($_POST["branch"])) $errors[] = "Branch is required.";
            
            if (!empty($_POST["check_in"]) && !empty($_POST["check_out"])) {
                if (strtotime($_POST["check_out"]) < strtotime($_POST["check_in"])) {
                    $errors[] = "Check Out date cannot be earlier than Check In date.";
                }
            }
        } elseif ($document_type === 'visa') {
            if (empty($_POST["passenger_name"])) $errors[] = "Full Name is required.";
            if (empty($_POST["visa_app_no"])) $errors[] = "Entry Permit / App No is required.";
            if (empty($_POST["visa_type"])) $errors[] = "Visa Type is required.";
            if (empty($_POST["visa_country"])) $errors[] = "Country is required.";
            if (empty($_POST["visa_valid_from"])) $errors[] = "Issue / Valid From Date is required.";
            if (empty($_POST["visa_valid_to"])) $errors[] = "Valid Until Date is required.";
        }

        if (!empty($errors)) {
            $error_msg = implode("<br>", $errors);
            if (isset($_POST['ajax']) && $_POST['ajax'] == '1') {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => $error_msg]);
                exit;
            }
            $message = $error_msg;
            $message_type = "error";
        } else {
            $serial_no = mysqli_real_escape_string($db, $_POST["serial_no"] ?? "");
            $booking_date = escape_date($db, $_POST["booking_date"] ?? "");
            $passenger_name = mysqli_real_escape_string($db, $_POST["passenger_name"] ?? "");
            $customer_name = mysqli_real_escape_string($db, $_POST["customer_name"] ?? "");
            $customer_type = mysqli_real_escape_string($db, $_POST["customer_type"] ?? "Walk-in Customer");
            $customer_mobile = isset($_POST["customer_mobile"]) ? mysqli_real_escape_string($db, $_POST["customer_mobile"]) : "";
            $customer_email = isset($_POST["customer_email"]) ? mysqli_real_escape_string($db, $_POST["customer_email"]) : "";
            $supplier_name = mysqli_real_escape_string($db, $_POST["supplier_name"] ?? "");
            $buying_cost = floatval($_POST["buying_cost"] ?? 0);
            $selling_cost = floatval($_POST["selling_cost"] ?? 0);
            
            $profit = $selling_cost - $buying_cost;
            
            $payment_method = mysqli_real_escape_string($db, $_POST["payment_method"] ?? "");
            // Assigned-user and audit ownership always come from the authenticated session.
            $assigned_user = mysqli_real_escape_string($db, $_SESSION['user_name'] ?? 'System');
            $remarks = mysqli_real_escape_string($db, $_POST["remarks"] ?? "");
            $status = "Booked";
            $customer_master_id = isset($_POST["customer_master_id"]) ? intval($_POST["customer_master_id"]) : 0;

            $pax_type = "NULL";
            $ticket_type = "NULL";
            $issue_date = "NULL";
            $refund_eligibility_end_date = "NULL";
            $traveler_id = "NULL";
            $original_issue = "NULL";
            $departure_date = "NULL";
            $arrival_date = "NULL";
            $travel_rbd = "NULL";
            $flight_class = "NULL";
            $return_rbd = "NULL";
            $return_class = "NULL";
            $sector = "NULL";
            $gds = "NULL";
            $booking_staff = "NULL";
            $ticketing_staff = "NULL";
            $last_conj = "NULL";
            $tour_code = "NULL";
            $region = "NULL";
            $branch = "NULL";
            $file_number = "NULL";
            $additional_ref = "NULL";
            $coupon_remark = "NULL";
            $customer_emp_no = "NULL";
            $pos_approval_code = "NULL";

            $voucher_number = "NULL";
            $country = "NULL";
            $city = "NULL";
            $hotel = "NULL";
            $origin_country = "NULL";
            $issuing_staff = "NULL";
            $supplier_conf_no = "NULL";
            $hotel_conf_no = "NULL";
            $guests = "NULL";
            $check_in = "NULL";
            $check_out = "NULL";
            $room_type = "NULL";
            $meals_plan = "NULL";
            $no_of_adults = "NULL";
            $no_of_children = "NULL";
            $no_of_infants = "NULL";
            $no_of_rooms = "NULL";
            $no_of_nights = "NULL";
            $booking_details = "NULL";
            $rate_per_night = "NULL";
            $terms_and_conditions = 0;
            $pick_up = 0;
            $drop_off = 0;

            $other_service_type = "NULL";
            $ref_no = "NULL";
            $from_date = "NULL";
            $to_date = "NULL";

            $visa_type = "NULL";
            $visa_country = "NULL";
            $visa_app_no = "NULL";
            $visa_submission_date = "NULL";
            $visa_delivery_date = "NULL";
            $visa_valid_from = "NULL";
            $visa_valid_to = "NULL";
            $visa_entry_type = "NULL";
            $visa_duration_days = "NULL";
            $visa_issue_place = "NULL";
            $visa_uid_no = "NULL";
            $visa_full_name = "NULL";
            $visa_nationality = "NULL";
            $visa_place_of_birth = "NULL";
            $visa_date_of_birth = "NULL";
            $visa_passport_type = "NULL";
            $visa_passport_no = "NULL";
            $visa_profession = "NULL";

            if ($document_type === 'flight_ticket') {
                $departure_date = escape_date($db, $_POST["departure_date"] ?? "");
                $arrival_date = escape_date($db, $_POST["arrival_date"] ?? "");
                $ticket_number = mysqli_real_escape_string($db, $_POST["ticket_number"] ?? "");
                $pnr = mysqli_real_escape_string($db, $_POST["pnr"] ?? "");
                $airline_name = mysqli_real_escape_string($db, $_POST["airline_name"] ?? "");
                $flight_number = mysqli_real_escape_string($db, $_POST["flight_number"] ?? "");
                $departure_time = mysqli_real_escape_string($db, $_POST["departure_time"] ?? "");
                $arrival_time = mysqli_real_escape_string($db, $_POST["arrival_time"] ?? "");
                $from_city = mysqli_real_escape_string($db, $_POST["from_city"] ?? "");
                $to_city = mysqli_real_escape_string($db, $_POST["to_city"] ?? "");
            } elseif ($document_type === 'hotel_voucher') {
                $voucher_number = !empty($_POST["voucher_number"]) ? "'" . mysqli_real_escape_string($db, $_POST["voucher_number"]) . "'" : "NULL";
                $country = !empty($_POST["country"]) ? "'" . mysqli_real_escape_string($db, $_POST["country"]) . "'" : "NULL";
                $city = !empty($_POST["city"]) ? "'" . mysqli_real_escape_string($db, $_POST["city"]) . "'" : "NULL";
                $hotel = !empty($_POST["hotel"]) ? "'" . mysqli_real_escape_string($db, $_POST["hotel"]) . "'" : "NULL";
                $region = !empty($_POST["region"]) ? "'" . mysqli_real_escape_string($db, $_POST["region"]) . "'" : "NULL";
                $pnr = mysqli_real_escape_string($db, $_POST["pnr"] ?? "");
                $origin_country = !empty($_POST["origin_country"]) ? "'" . mysqli_real_escape_string($db, $_POST["origin_country"]) . "'" : "NULL";
                $gds = !empty($_POST["gds"]) ? "'" . mysqli_real_escape_string($db, $_POST["gds"]) . "'" : "NULL";
                $issuing_staff = !empty($_POST["issuing_staff"]) ? "'" . mysqli_real_escape_string($db, $_POST["issuing_staff"]) . "'" : "NULL";
                $booking_staff = !empty($_POST["booking_staff"]) ? "'" . mysqli_real_escape_string($db, $_POST["booking_staff"]) . "'" : "NULL";
                $issue_date = escape_date($db, $_POST["issue_date"] ?? "");
                $refund_eligibility_end_date = escape_date($db, $_POST["refund_eligibility_end_date"] ?? "");
                $supplier_conf_no = !empty($_POST["supplier_conf_no"]) ? "'" . mysqli_real_escape_string($db, $_POST["supplier_conf_no"]) . "'" : "NULL";
                $hotel_conf_no = !empty($_POST["hotel_conf_no"]) ? "'" . mysqli_real_escape_string($db, $_POST["hotel_conf_no"]) . "'" : "NULL";
                $guests = !empty($_POST["guests"]) ? "'" . mysqli_real_escape_string($db, $_POST["guests"]) . "'" : "NULL";
                $check_in = escape_date($db, $_POST["check_in"] ?? "");
                $check_out = escape_date($db, $_POST["check_out"] ?? "");
                $room_type = !empty($_POST["room_type"]) ? "'" . mysqli_real_escape_string($db, $_POST["room_type"]) . "'" : "NULL";
                $meals_plan = !empty($_POST["meals_plan"]) ? "'" . mysqli_real_escape_string($db, $_POST["meals_plan"]) . "'" : "NULL";
                $no_of_adults = escape_int($_POST["no_of_adults"] ?? "");
                $no_of_children = escape_int($_POST["no_of_children"] ?? "");
                $no_of_infants = escape_int($_POST["no_of_infants"] ?? "");
                $no_of_rooms = escape_int($_POST["no_of_rooms"] ?? "");
                $no_of_nights = escape_int($_POST["no_of_nights"] ?? "");
                $booking_details = !empty($_POST["booking_details"]) ? "'" . mysqli_real_escape_string($db, $_POST["booking_details"]) . "'" : "NULL";
                $branch = !empty($_POST["branch"]) ? "'" . mysqli_real_escape_string($db, $_POST["branch"]) . "'" : "NULL";
                $rate_per_night = escape_decimal($_POST["rate_per_night"] ?? "");
                $file_number = !empty($_POST["file_number"]) ? "'" . mysqli_real_escape_string($db, $_POST["file_number"]) . "'" : "NULL";
                $additional_ref = !empty($_POST["additional_ref"]) ? "'" . mysqli_real_escape_string($db, $_POST["additional_ref"]) . "'" : "NULL";
                $coupon_remark = !empty($_POST["coupon_remark"]) ? "'" . mysqli_real_escape_string($db, $_POST["coupon_remark"]) . "'" : "NULL";
                $customer_emp_no = !empty($_POST["customer_emp_no"]) ? "'" . mysqli_real_escape_string($db, $_POST["customer_emp_no"]) . "'" : "NULL";
                $pos_approval_code = !empty($_POST["pos_approval_code"]) ? "'" . mysqli_real_escape_string($db, $_POST["pos_approval_code"]) . "'" : "NULL";
                $terms_and_conditions = isset($_POST["terms_and_conditions"]) ? 1 : 0;
                $pick_up = isset($_POST["pick_up"]) ? 1 : 0;
                $drop_off = isset($_POST["drop_off"]) ? 1 : 0;

                $ticket_number = "";
                $airline_name = "";
                $flight_number = "";
                $departure_time = "";
                $arrival_time = "";
                $from_city = "";
                $to_city = mysqli_real_escape_string($db, $_POST["city"] ?? "");
                $departure_date = escape_date($db, $_POST["check_in"] ?? "");
                $arrival_date = escape_date($db, $_POST["check_out"] ?? "");
            } elseif ($document_type === 'visa') {
                $visa_type = !empty($_POST["visa_type"]) ? "'" . mysqli_real_escape_string($db, $_POST["visa_type"]) . "'" : "NULL";
                $visa_country = !empty($_POST["visa_country"]) ? "'" . mysqli_real_escape_string($db, $_POST["visa_country"]) . "'" : "NULL";
                $visa_app_no = !empty($_POST["visa_app_no"]) ? "'" . mysqli_real_escape_string($db, $_POST["visa_app_no"]) . "'" : "NULL";
                $visa_submission_date = escape_date($db, $_POST["visa_valid_from"] ?? "");
                $visa_delivery_date = escape_date($db, $_POST["visa_valid_from"] ?? "");
                $visa_valid_from = escape_date($db, $_POST["visa_valid_from"] ?? "");
                $visa_valid_to = escape_date($db, $_POST["visa_valid_to"] ?? "");
                $visa_entry_type = !empty($_POST["visa_entry_type"]) ? "'" . mysqli_real_escape_string($db, $_POST["visa_entry_type"]) . "'" : "NULL";
                $visa_duration_days = escape_int($_POST["visa_duration_days"] ?? "");
                $visa_issue_place = !empty($_POST["visa_issue_place"]) ? "'" . mysqli_real_escape_string($db, $_POST["visa_issue_place"]) . "'" : "NULL";
                $visa_uid_no = !empty($_POST["visa_uid_no"]) ? "'" . mysqli_real_escape_string($db, $_POST["visa_uid_no"]) . "'" : "NULL";
                $visa_full_name = $passenger_name !== "" ? "'$passenger_name'" : "NULL";
                $visa_nationality = !empty($_POST["visa_nationality"]) ? "'" . mysqli_real_escape_string($db, $_POST["visa_nationality"]) . "'" : "NULL";
                $visa_place_of_birth = !empty($_POST["visa_place_of_birth"]) ? "'" . mysqli_real_escape_string($db, $_POST["visa_place_of_birth"]) . "'" : "NULL";
                $visa_date_of_birth = escape_date($db, $_POST["visa_date_of_birth"] ?? "");
                $visa_passport_type = !empty($_POST["visa_passport_type"]) ? "'" . mysqli_real_escape_string($db, $_POST["visa_passport_type"]) . "'" : "NULL";
                $visa_passport_no = !empty($_POST["visa_passport_no"]) ? "'" . mysqli_real_escape_string($db, $_POST["visa_passport_no"]) . "'" : "NULL";
                $visa_profession = !empty($_POST["visa_profession"]) ? "'" . mysqli_real_escape_string($db, $_POST["visa_profession"]) . "'" : "NULL";
                $issue_date = escape_date($db, $_POST["visa_valid_from"] ?? "");
                $from_date = $visa_valid_from;
                $to_date = $visa_valid_to;
                $ref_no = $visa_app_no;

                $ticket_number = "";
                $pnr = "";
                $airline_name = "";
                $flight_number = "";
                $departure_time = "";
                $arrival_time = "";
                $from_city = mysqli_real_escape_string($db, $_POST["visa_nationality"] ?? "");
                $to_city = mysqli_real_escape_string($db, $_POST["visa_issue_place"] ?? ($_POST["visa_country"] ?? ""));
                $departure_date = $visa_valid_from;
                $arrival_date = $visa_valid_to;
            }

            if ($customer_master_id === 0 && $customer_name !== '') {
                $escaped_mobile = mysqli_real_escape_string($db, $customer_mobile);
                $escaped_email = mysqli_real_escape_string($db, $customer_email);
                $check_q = null;
                $duplicate_conditions = [];
                if ($customer_mobile !== '') $duplicate_conditions[] = "mobile = '$escaped_mobile'";
                if ($customer_email !== '') $duplicate_conditions[] = "email = '$escaped_email'";
                if ($duplicate_conditions) {
                    $check_q = mysqli_query($db, "SELECT id FROM customer_master WHERE " . implode(' OR ', $duplicate_conditions) . " LIMIT 1");
                }
                
                if ($check_q && mysqli_num_rows($check_q) > 0) {
                    $check_row = mysqli_fetch_assoc($check_q);
                    $customer_master_id = intval($check_row['id']);
                } else {
                    $type = ($customer_type && $customer_type !== '') ? $customer_type : 'Walk-in Customer';
                    $insert_cust_sql = "INSERT INTO customer_master (customer_type, name, mobile, email, created_by) 
                                        VALUES ('$type', '$customer_name', '$customer_mobile', '$customer_email', '$created_by')";
                    if (mysqli_query($db, $insert_cust_sql)) {
                        $customer_master_id = mysqli_insert_id($db);
                        
                        $log_user = $_SESSION['user_name'] ?? 'System';
                        mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) 
                                           VALUES ('$log_user', 'Created Customer #$customer_master_id ($customer_name) via Booking Form', 'Customer Master', NOW())");

                        $escaped_name = mysqli_real_escape_string($db, $customer_name);
                        $escaped_remarks = mysqli_real_escape_string($db, $remarks ?? '');
                        mysqli_query($db, "INSERT INTO customers (name, mobile, email, notes) VALUES ('$escaped_name', '$escaped_mobile', '$escaped_email', '$escaped_remarks')");
                    }
                }
            }

            $query = "INSERT INTO bookings (
                serial_no, booking_date, passenger_name, customer_name, customer_type, 
                pax_type, ticket_type, issue_date, refund_eligibility_end_date, traveler_id,
                original_issue, departure_date, arrival_date, travel_rbd, flight_class,
                return_rbd, return_class, sector, gds, booking_staff,
                issuing_staff, ticketing_staff, last_conj, tour_code, region,
                branch, file_number, additional_ref, coupon_remark, customer_emp_no,
                pos_approval_code, voucher_number, country, city, hotel,
                origin_country, supplier_conf_no, hotel_conf_no, guests, check_in,
                check_out, room_type, meals_plan, no_of_adults, no_of_children,
                no_of_infants, no_of_rooms, no_of_nights, booking_details, rate_per_night,
                terms_and_conditions, pick_up, drop_off, other_service_type, ref_no,
                from_date, to_date, service_type, supplier_name, buying_cost,
                selling_cost, profit, payment_method, assigned_user, status,
                remarks, ticket_path, created_by, customer_master_id,
                ticket_number, pnr, airline_name, flight_number, departure_time,
                arrival_time, from_city, to_city,
                visa_type, visa_country, visa_app_no, visa_submission_date, visa_delivery_date,
                visa_valid_from, visa_valid_to, visa_entry_type, visa_duration_days, visa_issue_place,
                visa_uid_no, visa_full_name, visa_nationality, visa_place_of_birth, visa_date_of_birth,
                visa_passport_type, visa_passport_no, visa_profession
            ) VALUES (
                '$serial_no', $booking_date, '$passenger_name', '$customer_name', '$customer_type',
                $pax_type, $ticket_type, $issue_date, $refund_eligibility_end_date, $traveler_id,
                $original_issue, " . ($document_type === 'flight_ticket' ? $departure_date : ($document_type === 'hotel_voucher' ? $check_in : $visa_valid_from)) . ",
                " . ($document_type === 'flight_ticket' ? $arrival_date : ($document_type === 'hotel_voucher' ? $check_out : $visa_valid_to)) . ",
                $travel_rbd, $flight_class,
                $return_rbd, $return_class, $sector, $gds, $booking_staff,
                $issuing_staff, $ticketing_staff, $last_conj, $tour_code, $region,
                $branch, $file_number, $additional_ref, $coupon_remark, $customer_emp_no,
                $pos_approval_code, $voucher_number, $country, $city, $hotel,
                $origin_country, $supplier_conf_no, $hotel_conf_no, $guests, $check_in,
                $check_out, $room_type, $meals_plan, $no_of_adults, $no_of_children,
                $no_of_infants, $no_of_rooms, $no_of_nights, $booking_details, $rate_per_night,
                $terms_and_conditions, $pick_up, $drop_off, $other_service_type, $ref_no,
                $from_date, $to_date, '$service_type', '$supplier_name', $buying_cost,
                $selling_cost, $profit, '$payment_method', '$assigned_user', '$status',
                '$remarks', " . ($ticket_path ? "'$ticket_path'" : "NULL") . ", '$created_by', " . ($customer_master_id > 0 ? $customer_master_id : "NULL") . ",
                '$ticket_number', '$pnr', '$airline_name', '$flight_number', '$departure_time',
                '$arrival_time', '$from_city', '$to_city',
                $visa_type, $visa_country, $visa_app_no, $visa_submission_date, $visa_delivery_date,
                $visa_valid_from, $visa_valid_to, $visa_entry_type, $visa_duration_days, $visa_issue_place,
                $visa_uid_no, $visa_full_name, $visa_nationality, $visa_place_of_birth, $visa_date_of_birth,
                $visa_passport_type, $visa_passport_no, $visa_profession
            )";

            if (mysqli_query($db, $query)) {
                $booking_id = mysqli_insert_id($db);
                $raw_booking_date = trim((string) $booking_date, "'");
                if ($raw_booking_date === 'NULL') {
                    $raw_booking_date = date('Y-m-d');
                }
                td_record_sale_cash_entry($db, $booking_id, $raw_booking_date, $selling_cost, $payment_method, $assigned_user, $customer_name, $created_by);

                if ($customer_master_id > 0 && ($customer_mobile !== '' || $customer_email !== '')) {
                    $update_parts = [];
                    if ($customer_mobile !== '') $update_parts[] = "mobile = '$customer_mobile'";
                    if ($customer_email !== '') $update_parts[] = "email = '$customer_email'";
                    mysqli_query($db, "UPDATE customer_master SET " . implode(", ", $update_parts) . " WHERE id = $customer_master_id");
                }

                if (!empty($ticket_path)) {
                    $att_name = "Uploaded " . $attachment_type . " (" . basename($ticket_path) . ")";
                    $db_ticket_path = mysqli_real_escape_string($db, $ticket_path);
                    mysqli_query($db, "INSERT INTO booking_attachments (booking_id, file_path, file_name, file_type) VALUES ($booking_id, '$db_ticket_path', '$att_name', '$attachment_type')");
                }

                $user_for_log = $_SESSION['user_name'] ?? 'System';
                $log_query = "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$user_for_log', 'Created Booking #$booking_id (Passenger: $passenger_name)', 'Booking', NOW())";
                mysqli_query($db, $log_query);

                unset($_SESSION['verified_booking']); // clear session after successful save

                $enquiry_id = isset($_POST['enquiry_id']) ? intval($_POST['enquiry_id']) : 0;

                if ($enquiry_id > 0) {
                    mysqli_query($db, "UPDATE enquiries SET status = 'Booked' WHERE id = $enquiry_id");
                }

                if (isset($_POST['ajax']) && $_POST['ajax'] == '1') {
                    header('Content-Type: application/json');
                    echo json_encode(['status' => 'success', 'booking_id' => $booking_id, 'enquiry_id' => $enquiry_id]);
                    exit;
                }

                if ($enquiry_id > 0) {
                    if (isset($_GET['iframe'])) {
                        echo "<script>window.parent.location.href = 'chat.php?id=" . $enquiry_id . "&booking_added=1';</script>";
                    } else {
                        header("Location: ../enquiry/chat.php?id=" . $enquiry_id . "&booking_added=1");
                    }
                } else {
                    if (isset($_GET['iframe'])) {
                        echo "<script>window.parent.location.href = '../bookings/list.php?success=1';</script>";
                    } else {
                        header("Location: list.php?success=1");
                    }
                }
                exit;
            } else {
                if (isset($_POST['ajax']) && $_POST['ajax'] == '1') {
                    header('Content-Type: application/json');
                    echo json_encode(['status' => 'error', 'message' => mysqli_error($db)]);
                    exit;
                }
                $message = "Database Error: " . mysqli_error($db);
                $message_type = "error";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>New sale | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <link rel="stylesheet" href="../../assets/css/premium-booking-form.css">
    <script>if(localStorage.getItem("sidebar-locked")==="true")document.documentElement.classList.add("sidebar-pref-locked");</script>
    <script src="../../assets/js/sidebar.js" defer></script>
    <style>
        /* CSS State Toggles and Drop Zone Styling */
        .ticket-drop-zone {
            border: 2px dashed #cbd5e1;
            border-radius: 12px;
            padding: 30px 20px;
            text-align: center;
            cursor: pointer;
            background: #f8fafc;
            transition: all 0.2s ease;
        }
        .ticket-drop-zone.drag-over, .ticket-drop-zone:focus {
            border-color: #3b82f6;
            background: rgba(59, 130, 246, 0.05);
        }
        .ticket-drop-zone.has-file {
            border-style: solid;
            background: #fff;
        }
        .ticket-drop-icon {
            font-size: 32px;
            line-height: 1;
            margin-bottom: 8px;
        }
        .uploaded-ticket-summary {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 20px;
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 8px;
            margin-top: 10px;
        }
        .uploaded-ticket-summary strong {
            color: #166534;
        }
        .grid-12 {
            display: grid;
            grid-template-columns: repeat(12, 1fr);
            gap: 16px;
        }
        .span-12 { grid-column: span 12; }
        .span-6 { grid-column: span 6; }
        .span-5 { grid-column: span 5; }
        .span-4 { grid-column: span 4; }
        .span-3 { grid-column: span 3; }
        .span-2 { grid-column: span 2; }
        
        .booking-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 24px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        .booking-card h2 {
            font-size: 16px;
            font-weight: 700;
            margin-top: 0;
            margin-bottom: 16px;
            color: #0d283f;
            display: flex;
            align-items: center;
        }
        .form-group {
            margin-bottom: 16px;
            display: flex;
            flex-direction: column;
        }
        .form-group label {
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 6px;
            color: #475569;
        }
        .form-group input, .form-group select, .form-group textarea {
            padding: 8px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 13px;
            outline: none;
            transition: border-color 0.15s ease;
        }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            border-color: #3b82f6;
        }
        .required-asterisk {
            color: #ef4444;
            margin-left: 2px;
        }
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-top: 26px;
        }
        .checkbox-group label {
            font-size: 13px;
            font-weight: 600;
            color: #475569;
            cursor: pointer;
        }
        .checkbox-group input {
            cursor: pointer;
            width: 16px;
            height: 16px;
        }

        /* Iframe overrides */
        <?php if (isset($_GET['iframe'])): ?>
        .sidebar {
            display: none !important;
        }
        .main {
            margin: 0 !important;
            padding: 10px 16px !important;
            width: 100vw !important;
            height: 100vh !important;
            box-sizing: border-box !important;
        }
        .booking-header {
            margin-bottom: 6px !important;
        }
        .booking-header h1 {
            font-size: 16px !important;
        }
        .booking-header p {
            display: none !important;
        }
        <?php endif; ?>
    </style>
</head>
<body class="booking-add-screen booking-add-page<?php echo $verification_success ? ' is-verified' : ''; ?>">

<?php include(__DIR__ . "/../../includes/sidebar.php"); ?>

<?php
function render_details_cards($suffix, $ocr) {
    global $document_type;
    $get_val = function($field, $default = "") use ($ocr) {
        if (isset($_POST[$field])) {
            return htmlspecialchars($_POST[$field]);
        }
        return htmlspecialchars($ocr[$field] ?? $default);
    };

    $get_check = function($field) {
        return isset($_POST[$field]) ? "checked" : "";
    };
    ?>
    <!-- SINGLE SERVICE DETAILS CARD -->
    <div class="booking-card" id="service_card_<?php echo $suffix; ?>">
        <h2 id="service_card_title_<?php echo $suffix; ?>">
            <?php if ($document_type === 'flight_ticket'): ?>
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="#10b981" style="width: 18px; height: 18px; display: inline-block; vertical-align: middle; margin-right: 4px;"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                Ticket Details
                <span style="background: #dcfce7; color: #166534; font-size: 11px; margin-left: 8px; padding: 2px 8px; border-radius: 4px; font-weight: 600; vertical-align: middle; border: 1px solid #bbf7d0;">Verified Flight Ticket</span>
            <?php elseif ($document_type === 'visa'): ?>
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="#10b981" style="width: 18px; height: 18px; display: inline-block; vertical-align: middle; margin-right: 4px;"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                Visa Details
                <span style="background: #dcfce7; color: #166534; font-size: 11px; margin-left: 8px; padding: 2px 8px; border-radius: 4px; font-weight: 600; vertical-align: middle; border: 1px solid #bbf7d0;">Verified Visa</span>
            <?php else: ?>
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="#10b981" style="width: 18px; height: 18px; display: inline-block; vertical-align: middle; margin-right: 4px;"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                Hotel Details
                <span style="background: #dcfce7; color: #166534; font-size: 11px; margin-left: 8px; padding: 2px 8px; border-radius: 4px; font-weight: 600; vertical-align: middle; border: 1px solid #bbf7d0;">Verified Hotel Voucher</span>
            <?php endif; ?>
        </h2>

        <!-- Common basic details: customer fields live in the customer card below. -->
        <div class="booking-basics-grid">
            <div class="form-group span-2">
                <label for="serial_no_<?php echo $suffix; ?>">Serial No</label>
                <input type="text" id="serial_no_<?php echo $suffix; ?>" name="serial_no" value="<?php echo $get_val('serial_no'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="booking_date_<?php echo $suffix; ?>">Booking Date</label>
                <input type="date" id="booking_date_<?php echo $suffix; ?>" name="booking_date" value="<?php echo $get_val('booking_date', date('Y-m-d')); ?>">
            </div>
        </div>

        <!-- 1. FLIGHT DETAILS SUB-GRID -->
        <div class="service-fields-flight flight-fields-grid" id="card_flight_<?php echo $suffix; ?>" style="display: <?php echo ($document_type === 'flight_ticket') ? 'grid' : 'none'; ?>;">
            <div class="form-group passenger-field">
                <label for="passenger_name_<?php echo $suffix; ?>">Passenger Name<span class="required-asterisk">*</span></label>
                <input type="text" id="passenger_name_<?php echo $suffix; ?>" name="passenger_name" class="validate-flight" placeholder="Passenger Name(s)" value="<?php echo $get_val('passenger_name'); ?>">
            </div>
            <div class="form-group">
                <label for="pnr_<?php echo $suffix; ?>">PNR Code<span class="required-asterisk">*</span></label>
                <input type="text" id="pnr_<?php echo $suffix; ?>" name="pnr" class="validate-flight" placeholder="PNR" value="<?php echo $get_val('pnr'); ?>">
            </div>
            <div class="form-group">
                <label for="ticket_number_<?php echo $suffix; ?>">Ticket Number</label>
                <input type="text" id="ticket_number_<?php echo $suffix; ?>" name="ticket_number" placeholder="Ticket Number(s)" value="<?php echo $get_val('ticket_number'); ?>">
            </div>
            <div class="form-group">
                <label for="flight_number_<?php echo $suffix; ?>">Flight Number<span class="required-asterisk">*</span></label>
                <input type="text" id="flight_number_<?php echo $suffix; ?>" name="flight_number" class="validate-flight" placeholder="Flight Number" value="<?php echo $get_val('flight_number'); ?>">
            </div>
            <div class="form-group">
                <label for="airline_name_<?php echo $suffix; ?>">Airline Name<span class="required-asterisk">*</span></label>
                <input type="text" id="airline_name_<?php echo $suffix; ?>" name="airline_name" class="validate-flight" placeholder="Airline Name" value="<?php echo $get_val('airline_name'); ?>">
            </div>
            <div class="form-group">
                <label for="from_city_<?php echo $suffix; ?>">From (Origin)<span class="required-asterisk">*</span></label>
                <input type="text" id="from_city_<?php echo $suffix; ?>" name="from_city" class="validate-flight ocr-routing-from" placeholder="Origin City" value="<?php echo $get_val('from_city'); ?>">
            </div>
            <div class="form-group">
                <label for="to_city_<?php echo $suffix; ?>">To (Destination)<span class="required-asterisk">*</span></label>
                <input type="text" id="to_city_<?php echo $suffix; ?>" name="to_city" class="validate-flight ocr-routing-to" placeholder="Destination City" value="<?php echo $get_val('to_city'); ?>">
            </div>
            <div class="form-group">
                <label for="departure_date_<?php echo $suffix; ?>">Departure Date<span class="required-asterisk">*</span></label>
                <input type="date" id="departure_date_<?php echo $suffix; ?>" name="departure_date" class="validate-flight" value="<?php echo $get_val('departure_date'); ?>">
            </div>
            <div class="form-group">
                <label for="departure_time_<?php echo $suffix; ?>">Departure Time<span class="required-asterisk">*</span></label>
                <input type="time" id="departure_time_<?php echo $suffix; ?>" name="departure_time" class="validate-flight" value="<?php echo $get_val('departure_time'); ?>">
            </div>
            <div class="form-group">
                <label for="arrival_date_<?php echo $suffix; ?>">Arrival Date<span class="required-asterisk">*</span></label>
                <input type="date" id="arrival_date_<?php echo $suffix; ?>" name="arrival_date" class="validate-flight" value="<?php echo $get_val('arrival_date'); ?>">
            </div>
            <div class="form-group">
                <label for="arrival_time_<?php echo $suffix; ?>">Arrival Time<span class="required-asterisk">*</span></label>
                <input type="time" id="arrival_time_<?php echo $suffix; ?>" name="arrival_time" class="validate-flight" value="<?php echo $get_val('arrival_time'); ?>">
            </div>
        </div>

        <?php if (false): // Legacy flight inputs retained in source only for historical schema reference. ?>
        <div>
            <!-- Row 1 -->
            <div class="form-group span-3">
                <label for="ticket_number_<?php echo $suffix; ?>">Ticket Number<span class="required-asterisk">*</span></label>
                <input type="text" id="ticket_number_<?php echo $suffix; ?>" name="ticket_number" class="validate-flight" value="<?php echo $get_val('ticket_number'); ?>">
            </div>
            <div class="form-group span-2">
                <label for="pnr_<?php echo $suffix; ?>">PNR</label>
                <input type="text" id="pnr_<?php echo $suffix; ?>" name="pnr" value="<?php echo $get_val('pnr'); ?>">
            </div>
            <div class="form-group span-5">
                <label for="passenger_name_<?php echo $suffix; ?>">PAX / Passenger Name<span class="required-asterisk">*</span></label>
                <input type="text" id="passenger_name_<?php echo $suffix; ?>" name="passenger_name" class="validate-flight" value="<?php echo $get_val('passenger_name'); ?>">
            </div>
            <div class="form-group span-2">
                <label for="pax_type_<?php echo $suffix; ?>">Pax Type<span class="required-asterisk">*</span></label>
                <select id="pax_type_<?php echo $suffix; ?>" name="pax_type" class="validate-flight">
                    <option value="">-- Select --</option>
                    <option value="Adult" <?php echo $get_val('pax_type') === 'Adult' ? 'selected' : ''; ?>>Adult</option>
                    <option value="Child" <?php echo $get_val('pax_type') === 'Child' ? 'selected' : ''; ?>>Child</option>
                    <option value="Infant" <?php echo $get_val('pax_type') === 'Infant' ? 'selected' : ''; ?>>Infant</option>
                </select>
            </div>

            <!-- Row 2 -->
            <div class="form-group span-3">
                <label for="airline_name_<?php echo $suffix; ?>">Airline<span class="required-asterisk">*</span></label>
                <input type="text" id="airline_name_<?php echo $suffix; ?>" name="airline_name" class="validate-flight" value="<?php echo $get_val('airline_name'); ?>">
            </div>
            <div class="form-group span-2">
                <label for="ticket_type_<?php echo $suffix; ?>">Ticket Type<span class="required-asterisk">*</span></label>
                <select id="ticket_type_<?php echo $suffix; ?>" name="ticket_type" class="validate-flight">
                    <option value="">-- Select --</option>
                    <option value="ET" <?php echo $get_val('ticket_type') === 'ET' ? 'selected' : ''; ?>>ET</option>
                    <option value="Paper Ticket" <?php echo $get_val('ticket_type') === 'Paper Ticket' ? 'selected' : ''; ?>>Paper Ticket</option>
                    <option value="Other" <?php echo $get_val('ticket_type') === 'Other' ? 'selected' : ''; ?>>Other</option>
                </select>
            </div>
            <div class="form-group span-2">
                <label for="issue_date_flight_<?php echo $suffix; ?>">Issue Date<span class="required-asterisk">*</span></label>
                <input type="date" id="issue_date_flight_<?php echo $suffix; ?>" name="issue_date" class="validate-flight" value="<?php echo $get_val('issue_date', date('Y-m-d')); ?>">
            </div>
            <div class="form-group span-3">
                <label for="refund_end_flight_<?php echo $suffix; ?>">Refund Eligibility End Date</label>
                <input type="date" id="refund_end_flight_<?php echo $suffix; ?>" name="refund_eligibility_end_date" value="<?php echo $get_val('refund_eligibility_end_date'); ?>">
            </div>

            <!-- Row 3 -->
            <div class="form-group span-2">
                <label for="traveler_id_<?php echo $suffix; ?>">Traveler ID</label>
                <input type="text" id="traveler_id_<?php echo $suffix; ?>" name="traveler_id" value="<?php echo $get_val('traveler_id'); ?>">
            </div>
            <div class="form-group span-2">
                <label for="original_issue_<?php echo $suffix; ?>">Original Issue</label>
                <input type="text" id="original_issue_<?php echo $suffix; ?>" name="original_issue" value="<?php echo $get_val('original_issue'); ?>">
            </div>
            <div class="form-group span-2">
                <label for="departure_date_<?php echo $suffix; ?>">Travel Date (Dep)<span class="required-asterisk">*</span></label>
                <input type="date" id="departure_date_<?php echo $suffix; ?>" name="departure_date" class="validate-flight" value="<?php echo $get_val('departure_date'); ?>">
            </div>
            <div class="form-group span-2">
                <label for="arrival_date_<?php echo $suffix; ?>">Return Date (Arr)</label>
                <input type="date" id="arrival_date_<?php echo $suffix; ?>" name="arrival_date" value="<?php echo $get_val('arrival_date'); ?>">
            </div>

            <!-- Row 4 -->
            <div class="form-group span-2">
                <label for="travel_rbd_<?php echo $suffix; ?>">Travel RBD<span class="required-asterisk">*</span></label>
                <input type="text" id="travel_rbd_<?php echo $suffix; ?>" name="travel_rbd" class="validate-flight" value="<?php echo $get_val('travel_rbd'); ?>">
            </div>
            <div class="form-group span-2">
                <label for="flight_class_<?php echo $suffix; ?>">Travel Class<span class="required-asterisk">*</span></label>
                <input type="text" id="flight_class_<?php echo $suffix; ?>" name="flight_class" class="validate-flight" value="<?php echo $get_val('flight_class'); ?>">
            </div>
            <div class="form-group span-2">
                <label for="return_rbd_<?php echo $suffix; ?>">Return RBD</label>
                <input type="text" id="return_rbd_<?php echo $suffix; ?>" name="return_rbd" value="<?php echo $get_val('return_rbd'); ?>">
            </div>
            <div class="form-group span-4">
                <label for="return_class_<?php echo $suffix; ?>">Return Class</label>
                <input type="text" id="return_class_<?php echo $suffix; ?>" name="return_class" value="<?php echo $get_val('return_class'); ?>">
            </div>

            <!-- Row 5 -->
            <div class="form-group span-2">
                <label for="sector_<?php echo $suffix; ?>">Sector<span class="required-asterisk">*</span></label>
                <input type="text" id="sector_<?php echo $suffix; ?>" name="sector" class="validate-flight" value="<?php echo $get_val('sector'); ?>">
            </div>
            <div class="form-group span-4">
                <label for="gds_<?php echo $suffix; ?>">GDS<span class="required-asterisk">*</span></label>
                <input type="text" id="gds_<?php echo $suffix; ?>" name="gds" class="validate-flight" value="<?php echo $get_val('gds'); ?>">
            </div>
            <div class="form-group span-4">
                <label for="booking_staff_flight_<?php echo $suffix; ?>">Booking Staff<span class="required-asterisk">*</span></label>
                <input type="text" id="booking_staff_flight_<?php echo $suffix; ?>" name="booking_staff" class="validate-flight" value="<?php echo $get_val('booking_staff', $_SESSION['user_name'] ?? ''); ?>">
            </div>
            <div class="form-group span-3">
                <label for="ticketing_staff_<?php echo $suffix; ?>">Ticketing Staff<span class="required-asterisk">*</span></label>
                <input type="text" id="ticketing_staff_<?php echo $suffix; ?>" name="ticketing_staff" class="validate-flight" value="<?php echo $get_val('ticketing_staff', $_SESSION['user_name'] ?? ''); ?>">
            </div>

            <!-- Row 6 -->
            <div class="form-group span-3">
                <label for="last_conj_<?php echo $suffix; ?>">Last Conj. Ticket</label>
                <input type="text" id="last_conj_<?php echo $suffix; ?>" name="last_conj" value="<?php echo $get_val('last_conj'); ?>">
            </div>
            <div class="form-group span-2">
                <label for="tour_code_<?php echo $suffix; ?>">Tour Code</label>
                <input type="text" id="tour_code_<?php echo $suffix; ?>" name="tour_code" value="<?php echo $get_val('tour_code'); ?>">
            </div>
            <div class="form-group span-2">
                <label for="region_flight_<?php echo $suffix; ?>">Region</label>
                <select id="region_flight_<?php echo $suffix; ?>" name="region">
                    <option value="">-- Select --</option>
                    <option value="Domestic" <?php echo $get_val('region') === 'Domestic' ? 'selected' : ''; ?>>Domestic</option>
                    <option value="International" <?php echo $get_val('region') === 'International' ? 'selected' : ''; ?>>International</option>
                    <option value="GCC" <?php echo $get_val('region') === 'GCC' ? 'selected' : ''; ?>>GCC</option>
                    <option value="Other" <?php echo $get_val('region') === 'Other' ? 'selected' : ''; ?>>Other</option>
                </select>
            </div>
            <div class="form-group span-2">
                <label for="branch_flight_<?php echo $suffix; ?>">Branch<span class="required-asterisk">*</span></label>
                <input type="text" id="branch_flight_<?php echo $suffix; ?>" name="branch" class="validate-flight" value="<?php echo $get_val('branch'); ?>">
            </div>

            <!-- Row 7 -->
            <div class="form-group span-4">
                <label for="file_number_flight_<?php echo $suffix; ?>">File Number</label>
                <input type="text" id="file_number_flight_<?php echo $suffix; ?>" name="file_number" value="<?php echo $get_val('file_number'); ?>">
            </div>
            <div class="form-group span-2">
                <label for="additional_ref_flight_<?php echo $suffix; ?>">Add’l Ref.</label>
                <input type="text" id="additional_ref_flight_<?php echo $suffix; ?>" name="additional_ref" value="<?php echo $get_val('additional_ref'); ?>">
            </div>
            <div class="form-group span-2">
                <label for="coupon_remark_flight_<?php echo $suffix; ?>">Coupon Remark</label>
                <textarea id="coupon_remark_flight_<?php echo $suffix; ?>" name="coupon_remark" rows="1"><?php echo $get_val('coupon_remark'); ?></textarea>
            </div>
            <div class="form-group span-3">
                <label for="customer_emp_no_flight_<?php echo $suffix; ?>">Cust. Emp. No.</label>
                <input type="text" id="customer_emp_no_flight_<?php echo $suffix; ?>" name="customer_emp_no" value="<?php echo $get_val('customer_emp_no'); ?>">
            </div>

            <!-- Row 8 -->
            <div class="form-group span-3">
                <label for="pos_approval_code_flight_<?php echo $suffix; ?>">POS Approval Code</label>
                <input type="text" id="pos_approval_code_flight_<?php echo $suffix; ?>" name="pos_approval_code" value="<?php echo $get_val('pos_approval_code'); ?>">
            </div>

            <!-- Optional Schedule Fields to preserve OCR values -->
            <div class="col-span-4 grid-section-header span-12 flight-routing-heading" style="margin-top: 16px;">Flight Routing & Schedule (OCR Info)</div>
            <div class="form-group span-2">
                <label for="flight_number_<?php echo $suffix; ?>">Flight Number</label>
                <input type="text" id="flight_number_<?php echo $suffix; ?>" name="flight_number" value="<?php echo $get_val('flight_number'); ?>">
            </div>
            <div class="form-group span-2">
                <label for="departure_time_<?php echo $suffix; ?>">Departure Time</label>
                <input type="text" id="departure_time_<?php echo $suffix; ?>" name="departure_time" value="<?php echo $get_val('departure_time'); ?>">
            </div>
            <div class="form-group span-2">
                <label for="arrival_time_<?php echo $suffix; ?>">Arrival Time</label>
                <input type="text" id="arrival_time_<?php echo $suffix; ?>" name="arrival_time" value="<?php echo $get_val('arrival_time'); ?>">
            </div>
            <div class="form-group span-2">
                <label for="from_city_<?php echo $suffix; ?>">From City</label>
                <input type="text" id="from_city_<?php echo $suffix; ?>" name="from_city" class="ocr-routing-from" value="<?php echo $get_val('from_city'); ?>">
            </div>
            <div class="form-group span-2">
                <label for="to_city_<?php echo $suffix; ?>">To City</label>
                <input type="text" id="to_city_<?php echo $suffix; ?>" name="to_city" class="ocr-routing-to" value="<?php echo $get_val('to_city'); ?>">
            </div>
        </div>

        <?php endif; ?>

        <!-- 2. HOTEL DETAILS SUB-GRID -->
        <div class="service-fields-hotel grid-12" id="card_hotel_<?php echo $suffix; ?>" style="display: <?php echo ($document_type === 'hotel_voucher') ? 'grid' : 'none'; ?>;">
            <!-- Row 1 -->
            <div class="form-group span-3">
                <label for="voucher_number_hotel_<?php echo $suffix; ?>">Voucher Number</label>
                <input type="text" id="voucher_number_hotel_<?php echo $suffix; ?>" name="voucher_number" value="<?php echo $get_val('voucher_number'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="country_hotel_<?php echo $suffix; ?>">Country<span class="required-asterisk">*</span></label>
                <input type="text" id="country_hotel_<?php echo $suffix; ?>" name="country" class="validate-hotel" value="<?php echo $get_val('country'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="city_hotel_<?php echo $suffix; ?>">City<span class="required-asterisk">*</span></label>
                <input type="text" id="city_hotel_<?php echo $suffix; ?>" name="city" class="validate-hotel" value="<?php echo $get_val('city'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="hotel_name_<?php echo $suffix; ?>">Hotel<span class="required-asterisk">*</span></label>
                <input type="text" id="hotel_name_<?php echo $suffix; ?>" name="hotel" class="validate-hotel" value="<?php echo $get_val('hotel'); ?>">
            </div>

            <!-- Row 2 -->
            <div class="form-group span-3">
                <label for="region_hotel_<?php echo $suffix; ?>">Region<span class="required-asterisk">*</span></label>
                <input type="text" id="region_hotel_<?php echo $suffix; ?>" name="region" class="validate-hotel" value="<?php echo $get_val('region'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="pnr_hotel_<?php echo $suffix; ?>">PNR</label>
                <input type="text" id="pnr_hotel_<?php echo $suffix; ?>" name="pnr" value="<?php echo $get_val('pnr'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="origin_country_hotel_<?php echo $suffix; ?>">Origin Country<span class="required-asterisk">*</span></label>
                <input type="text" id="origin_country_hotel_<?php echo $suffix; ?>" name="origin_country" class="validate-hotel" value="<?php echo $get_val('origin_country'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="gds_hotel_<?php echo $suffix; ?>">GDS</label>
                <input type="text" id="gds_hotel_<?php echo $suffix; ?>" name="gds" value="<?php echo $get_val('gds'); ?>">
            </div>

            <!-- Row 3 -->
            <div class="form-group span-3">
                <label for="issuing_staff_hotel_<?php echo $suffix; ?>">Issuing Staff<span class="required-asterisk">*</span></label>
                <input type="text" id="issuing_staff_hotel_<?php echo $suffix; ?>" name="issuing_staff" class="validate-hotel" value="<?php echo $get_val('issuing_staff'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="booking_staff_hotel_<?php echo $suffix; ?>">Booking Staff<span class="required-asterisk">*</span></label>
                <input type="text" id="booking_staff_hotel_<?php echo $suffix; ?>" name="booking_staff" class="validate-hotel" value="<?php echo $get_val('booking_staff', $_SESSION['user_name'] ?? ''); ?>">
            </div>
            <div class="form-group span-3">
                <label for="issue_date_hotel_<?php echo $suffix; ?>">Issue Date<span class="required-asterisk">*</span></label>
                <input type="date" id="issue_date_hotel_<?php echo $suffix; ?>" name="issue_date" class="validate-hotel" value="<?php echo $get_val('issue_date', date('Y-m-d')); ?>">
            </div>
            <div class="form-group span-3">
                <label for="refund_end_hotel_<?php echo $suffix; ?>">Refund Eligibility End Date</label>
                <input type="date" id="refund_end_hotel_<?php echo $suffix; ?>" name="refund_eligibility_end_date" value="<?php echo $get_val('refund_eligibility_end_date'); ?>">
            </div>

            <!-- Row 4 -->
            <div class="form-group span-3">
                <label for="supplier_conf_no_<?php echo $suffix; ?>">Supplier Conf. No.</label>
                <input type="text" id="supplier_conf_no_<?php echo $suffix; ?>" name="supplier_conf_no" value="<?php echo $get_val('supplier_conf_no'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="hotel_conf_no_<?php echo $suffix; ?>">Hotel Conf. No.</label>
                <input type="text" id="hotel_conf_no_<?php echo $suffix; ?>" name="hotel_conf_no" value="<?php echo $get_val('hotel_conf_no'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="guests_<?php echo $suffix; ?>">Guests (PAX Names)<span class="required-asterisk">*</span></label>
                <textarea id="guests_<?php echo $suffix; ?>" name="guests" class="validate-hotel" rows="1"><?php echo $get_val('guests'); ?></textarea>
            </div>
            <div class="form-group span-3">
                <label for="check_in_<?php echo $suffix; ?>">Check In<span class="required-asterisk">*</span></label>
                <input type="date" id="check_in_<?php echo $suffix; ?>" name="check_in" class="validate-hotel check-in-date-field" value="<?php echo $get_val('check_in'); ?>">
            </div>

            <!-- Row 5 -->
            <div class="form-group span-3">
                <label for="check_out_<?php echo $suffix; ?>">Check Out<span class="required-asterisk">*</span></label>
                <input type="date" id="check_out_<?php echo $suffix; ?>" name="check_out" class="validate-hotel check-out-date-field" value="<?php echo $get_val('check_out'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="room_type_<?php echo $suffix; ?>">Room Type<span class="required-asterisk">*</span></label>
                <input type="text" id="room_type_<?php echo $suffix; ?>" name="room_type" class="validate-hotel" value="<?php echo $get_val('room_type'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="meals_plan_<?php echo $suffix; ?>">Meals Plan<span class="required-asterisk">*</span></label>
                <input type="text" id="meals_plan_<?php echo $suffix; ?>" name="meals_plan" class="validate-hotel" value="<?php echo $get_val('meals_plan'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="no_of_adults_<?php echo $suffix; ?>">No. of Adults<span class="required-asterisk">*</span></label>
                <input type="number" id="no_of_adults_<?php echo $suffix; ?>" name="no_of_adults" min="1" class="validate-hotel" value="<?php echo $get_val('no_of_adults'); ?>">
            </div>

            <!-- Row 6 -->
            <div class="form-group span-3">
                <label for="no_of_children_<?php echo $suffix; ?>">No. of Children<span class="required-asterisk">*</span></label>
                <input type="number" id="no_of_children_<?php echo $suffix; ?>" name="no_of_children" min="0" class="validate-hotel" value="<?php echo $get_val('no_of_children'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="no_of_infants_<?php echo $suffix; ?>">No. of Infants</label>
                <input type="number" id="no_of_infants_<?php echo $suffix; ?>" name="no_of_infants" min="0" value="<?php echo $get_val('no_of_infants'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="no_of_rooms_<?php echo $suffix; ?>">No. of Rooms<span class="required-asterisk">*</span></label>
                <input type="number" id="no_of_rooms_<?php echo $suffix; ?>" name="no_of_rooms" min="1" class="validate-hotel" value="<?php echo $get_val('no_of_rooms'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="no_of_nights_<?php echo $suffix; ?>">No. of Nights<span class="required-asterisk">*</span></label>
                <input type="number" id="no_of_nights_<?php echo $suffix; ?>" name="no_of_nights" min="1" class="validate-hotel no-of-nights-field" value="<?php echo $get_val('no_of_nights'); ?>">
            </div>

            <!-- Row 7 -->
            <div class="form-group span-3">
                <label for="booking_details_hotel_<?php echo $suffix; ?>">Booking Details</label>
                <textarea id="booking_details_hotel_<?php echo $suffix; ?>" name="booking_details" rows="1"><?php echo $get_val('booking_details'); ?></textarea>
            </div>
            <div class="form-group span-3">
                <label for="branch_hotel_<?php echo $suffix; ?>">Branch<span class="required-asterisk">*</span></label>
                <input type="text" id="branch_hotel_<?php echo $suffix; ?>" name="branch" class="validate-hotel" value="<?php echo $get_val('branch'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="rate_per_night_<?php echo $suffix; ?>">Rate per Night</label>
                <input type="number" id="rate_per_night_<?php echo $suffix; ?>" name="rate_per_night" step="0.01" min="0" value="<?php echo $get_val('rate_per_night'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="file_number_hotel_<?php echo $suffix; ?>">File Number</label>
                <input type="text" id="file_number_hotel_<?php echo $suffix; ?>" name="file_number" value="<?php echo $get_val('file_number'); ?>">
            </div>

            <!-- Row 8 -->
            <div class="form-group span-3">
                <label for="additional_ref_hotel_<?php echo $suffix; ?>">Add’l Ref.</label>
                <input type="text" id="additional_ref_hotel_<?php echo $suffix; ?>" name="additional_ref" value="<?php echo $get_val('additional_ref'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="coupon_remark_hotel_<?php echo $suffix; ?>">Coupon Remark</label>
                <textarea id="coupon_remark_hotel_<?php echo $suffix; ?>" name="coupon_remark" rows="1"><?php echo $get_val('coupon_remark'); ?></textarea>
            </div>
            <div class="form-group span-3">
                <label for="customer_emp_no_hotel_<?php echo $suffix; ?>">Cust. Emp. No.</label>
                <input type="text" id="customer_emp_no_hotel_<?php echo $suffix; ?>" name="customer_emp_no" value="<?php echo $get_val('customer_emp_no'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="pos_approval_code_hotel_<?php echo $suffix; ?>">POS Approval Code</label>
                <input type="text" id="pos_approval_code_hotel_<?php echo $suffix; ?>" name="pos_approval_code" value="<?php echo $get_val('pos_approval_code'); ?>">
            </div>

            <!-- Row 9 -->
            <div class="checkbox-group span-3">
                <input type="checkbox" id="terms_and_conditions_hotel_<?php echo $suffix; ?>" name="terms_and_conditions" <?php echo $get_check('terms_and_conditions'); ?>>
                <label for="terms_and_conditions_hotel_<?php echo $suffix; ?>">Terms & Conditions</label>
            </div>
            <div class="checkbox-group span-3">
                <input type="checkbox" id="pick_up_<?php echo $suffix; ?>" name="pick_up" <?php echo $get_check('pick_up'); ?>>
                <label for="pick_up_<?php echo $suffix; ?>">Pick Up</label>
            </div>
            <div class="checkbox-group span-3">
                <input type="checkbox" id="drop_off_<?php echo $suffix; ?>" name="drop_off" <?php echo $get_check('drop_off'); ?>>
                <label for="drop_off_<?php echo $suffix; ?>">Drop Off</label>
            </div>
        </div>
        <?php render_visa_service_fields($suffix, $ocr, $document_type); ?>
    </div>
    <?php
}
?>

<div class="main">
    <!-- Page Header and Actions -->
    <div class="booking-header">
        <h1>New sale</h1>
        <div class="header-actions">
            <?php if ($verification_success): ?>
                <button type="submit" name="save_booking" form="single-booking-form" class="btn btn-primary top-save-btn">Confirm &amp; Save Booking</button>
            <?php endif; ?>
            <a href="add.php?reset=1" class="btn btn-outline">New</a>
            <a href="list.php" class="btn btn-secondary">Close</a>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="booking-alert" style="padding: 12px 20px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; 
            background: <?php echo $message_type == 'success' ? '#dcfce7' : '#fee2e2'; ?>; 
            color: <?php echo $message_type == 'success' ? '#166534' : '#991b1b'; ?>;
            border: 1px solid <?php echo $message_type == 'success' ? '#bbf7d0' : '#fecaca'; ?>;">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <!-- Top Card: Upload & OCR -->
    <form method="POST" enctype="multipart/form-data" autocomplete="off">
        <input type="hidden" name="ticket_path" value="<?php echo htmlspecialchars($ticket_path); ?>">

        <div class="booking-card<?php echo $verification_success ? ' verified-document-card' : ''; ?>">
            <?php if (!$verification_success): ?>
                <h2>Upload Ticket</h2>
                <p style="color: var(--text-secondary, #64748b); margin-bottom: 16px; font-size: 13px;">
                    Upload your ticket image or PDF. Booking details will appear after the file is processed.
                </p>
                <div class="upload-card-content">
                    <div class="form-group" style="flex: 1; margin-bottom: 0;">
                        <label for="ticket">Upload Ticket File</label>
                        <div id="ticket-drop-zone" class="ticket-drop-zone" tabindex="0">
                            <input type="file" id="ticket" name="ticket" accept="image/*,.pdf" hidden>
                            <div class="ticket-drop-icon">📄</div>
                            <p style="margin: 4px 0; font-weight: 600; font-size: 13px;">Drag & drop ticket here</p>
                            <p style="margin: 0; font-size: 11px; color: var(--text-secondary, #64748b);">
                                or click to browse • paste image with Ctrl+V
                            </p>
                            <div id="ticket-preview" style="margin-top: 8px; font-size: 12px;"></div>
                        </div>
                        <p id="ticket-upload-error" style="color: #ef4444; font-size: 11px; margin-top: 6px; margin-bottom: 0;"></p>
                    </div>
                    <div style="display: flex; gap: 8px; align-self: flex-end;">
                        <button type="submit" name="extract_ticket" id="extract-btn" formnovalidate class="btn btn-primary">Verify & Extract</button>
                        <button type="button" onclick="window.location.href='add.php?reset=1'" class="btn btn-secondary">Clear</button>
                    </div>
                </div>
            <?php else: ?>
                <div class="uploaded-ticket-summary" role="status">
                    <div class="verified-document-info">
                        <span class="verified-document-check" aria-hidden="true">&#10003;</span>
                        <strong><?php echo htmlspecialchars(basename($ticket_path)); ?></strong>
                        <span class="verified-document-badge"><?php echo $document_type === 'flight_ticket' ? 'Verified Flight Ticket' : ($document_type === 'visa' ? 'Verified Visa' : 'Verified Hotel Voucher'); ?></span>
                    </div>
                    <a href="add.php?reset=1" class="btn btn-outline replace-document-btn">Replace Document</a>
                </div>
            <?php endif; ?>
        </div>
    </form>

    <?php if ($verification_success): ?>
        <div id="booking-details-form">
            <form method="POST" class="booking-form" id="single-booking-form" autocomplete="off">
                <input type="hidden" name="ticket_path" value="<?php echo htmlspecialchars($ticket_path); ?>">
                <input type="hidden" name="document_type" id="document_type" class="document-type-hidden-input" value="<?php echo htmlspecialchars($document_type); ?>">
                <input type="hidden" name="enquiry_id" value="<?php echo htmlspecialchars($_GET['enquiry_id'] ?? $_POST['enquiry_id'] ?? ''); ?>">
                <input type="hidden" name="customer_master_id" value="<?php echo htmlspecialchars($_POST['customer_master_id'] ?? ''); ?>">
                <input type="hidden" name="service_type" class="service-type-input" value="<?php echo htmlspecialchars($document_type); ?>">
                <input type="hidden" name="assigned_user" value="<?php echo htmlspecialchars($_SESSION['user_name'] ?? ''); ?>">

                <!-- Dynamic Details Cards -->
                <?php
                render_details_cards('single', $single_ocr);
                ?>

                <!-- Supplier & Selling Cost details -->
                <div class="bottom-split-custom">
                    <!-- Supplier Details Card -->
                    <div class="booking-card">
                        <h2>Supplier Details</h2>
                        <div class="grid-12">
                             <div class="form-group field-group-always span-5">
                                 <label for="supplier_name">Supplier<span class="required-asterisk">*</span></label>
                                 <input type="text" id="supplier_name" name="supplier_name" placeholder="Supplier Name" value="<?php echo htmlspecialchars($_POST['supplier_name'] ?? ''); ?>" required>
                             </div>
                             <div class="form-group field-group-always span-4">
                                 <label for="buying_cost">Buying Cost (₹)<span class="required-asterisk">*</span></label>
                                 <input type="text" id="buying_cost" name="buying_cost" placeholder="0.00" value="<?php echo htmlspecialchars($_POST['buying_cost'] ?? ''); ?>" oninput="calculateProfit()" required>
                             </div>
                             <div class="form-group field-group-always span-3">
                                 <label for="payment_method">Payment Mode</label>
                                 <select id="payment_method" name="payment_method">
                                     <option value="Cash" <?php echo (isset($_POST['payment_method']) && $_POST['payment_method'] === 'Cash') ? 'selected' : ''; ?>>Cash</option>
                                     <option value="Credit" <?php echo (isset($_POST['payment_method']) && $_POST['payment_method'] === 'Credit') ? 'selected' : ''; ?>>Credit</option>
                                     <option value="UPI" <?php echo (isset($_POST['payment_method']) && $_POST['payment_method'] === 'UPI') ? 'selected' : ''; ?>>UPI</option>
                                     <option value="Bank Transfer" <?php echo (isset($_POST['payment_method']) && $_POST['payment_method'] === 'Bank Transfer') ? 'selected' : ''; ?>>Bank Transfer</option>
                                 </select>
                             </div>
                        </div>
                    </div>

                    <!-- Customer & Selling Details Card -->
                    <div class="booking-card">
                        <h2>Customer & Selling Details</h2>
                        <div class="grid-12 customer-selling-grid">
                             <!-- Row 1: Customer Details -->
                             <?php $selected_customer_type = $_POST['customer_type'] ?? ($single_ocr['customer_type'] ?? ($_GET['customer_type'] ?? '')); ?>
                             <div class="form-group field-group-always customer-type-field">
                                 <label for="customer_type_single">Customer Type<span class="required-asterisk">*</span></label>
                                 <select id="customer_type_single" name="customer_type" class="customer-type-select" required>
                                     <option value="">Select Customer Type</option>
                                     <option value="Walk-in Customer" <?php echo $selected_customer_type === 'Walk-in Customer' ? 'selected' : ''; ?>>Walk-in Customer</option>
                                     <option value="B2B" <?php echo $selected_customer_type === 'B2B' ? 'selected' : ''; ?>>B2B</option>
                                     <option value="Corporate" <?php echo $selected_customer_type === 'Corporate' ? 'selected' : ''; ?>>Corporate</option>
                                     <option value="User" <?php echo $selected_customer_type === 'User' ? 'selected' : ''; ?>>User</option>
                                     <option value="Other" <?php echo $selected_customer_type === 'Other' ? 'selected' : ''; ?>>Other</option>
                                 </select>
                             </div>
                             <div class="form-group field-group-always customer-name-field">
                                 <label for="customer_name">Customer / Agency<span class="required-asterisk">*</span></label>
                                 <input type="text" id="customer_name" name="customer_name" class="customer-name-input" list="customer_suggestions" placeholder="<?php echo $selected_customer_type ? 'Search customer or agency' : 'Select customer type first'; ?>" value="<?php echo htmlspecialchars($_POST['customer_name'] ?? ($_GET['customer_name'] ?? '')); ?>" required <?php echo $selected_customer_type ? '' : 'disabled'; ?>>
                                 <datalist id="customer_suggestions"></datalist>
                             </div>
                             <div class="form-group field-group-always customer-phone-field">
                                 <label for="customer_mobile">Customer Phone / Mobile</label>
                                 <input type="text" id="customer_mobile" name="customer_mobile" placeholder="Phone Number" value="<?php echo htmlspecialchars($_POST['customer_mobile'] ?? ($_GET['mobile'] ?? '')); ?>">
                             </div>
                             <div class="form-group field-group-always customer-email-field">
                                 <label for="customer_email">Customer Email</label>
                                 <input type="email" id="customer_email" name="customer_email" placeholder="Email Address" value="<?php echo htmlspecialchars($_POST['customer_email'] ?? ($_GET['email'] ?? '')); ?>">
                             </div>

                             <!-- Row 2: Selling Cost & Profit -->
                             <div class="form-group field-group-always selling-cost-field">
                                 <label for="selling_cost">Selling Cost (₹)<span class="required-asterisk">*</span></label>
                                 <input type="text" id="selling_cost" name="selling_cost" placeholder="0.00" value="<?php echo htmlspecialchars($_POST['selling_cost'] ?? ''); ?>" oninput="calculateProfit()" required>
                             </div>
                             <div class="form-group field-group-always profit-field">
                                 <label for="profit">Profit Margin (₹)</label>
                                 <input type="text" id="profit" name="profit" class="profit-readonly" placeholder="0.00" value="<?php echo htmlspecialchars($_POST['profit'] ?? ''); ?>" readonly>
                             </div>

                             <!-- Row 3: Remarks -->
                             <div class="form-group field-group-always remarks-field">
                                 <label for="remarks">Remarks</label>
                                 <textarea id="remarks" name="remarks" rows="2" placeholder="Remarks"><?php echo htmlspecialchars($_POST['remarks'] ?? ''); ?></textarea>
                             </div>
                        </div>
                    </div>
                </div>

            </form>
        </div>
    <?php endif; ?>
</div>

<script>
(function () {
    const zone = document.getElementById('ticket-drop-zone');
    const input = document.getElementById('ticket');
    const preview = document.getElementById('ticket-preview');
    const errorEl = document.getElementById('ticket-upload-error');
    if (!zone || !input) return;

    const allowedTypes = ['image/', 'application/pdf'];
    const maxSize = 10 * 1024 * 1024; // 10MB

    function showError(msg) {
        if (errorEl) errorEl.textContent = msg || '';
    }

    function isAllowed(file) {
        if (file.type === 'application/pdf') return true;
        return allowedTypes.some(t => file.type.startsWith(t));
    }

    function setFile(file) {
        if (!file) return;

        if (!isAllowed(file)) {
            showError('Only images and PDF files are allowed.');
            return;
        }
        if (file.size > maxSize) {
            showError('File is too large. Max size is 10MB.');
            return;
        }

        showError('');
        const dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;

        zone.classList.add('has-file');
        preview.innerHTML =
            '<strong>' + file.name + '</strong> (' + (file.size / 1024).toFixed(1) + ' KB)';

        if (file.type.startsWith('image/')) {
            const img = document.createElement('img');
            img.src = URL.createObjectURL(file);
            img.style.maxWidth = '120px';
            img.style.maxHeight = '80px';
            img.style.marginTop = '8px';
            img.style.borderRadius = '6px';
            preview.appendChild(img);
        }
    }

    zone.addEventListener('click', () => input.click());

    input.addEventListener('change', () => {
        if (input.files[0]) setFile(input.files[0]);
    });

    zone.addEventListener('dragover', (e) => {
        e.preventDefault();
        zone.classList.add('drag-over');
    });

    zone.addEventListener('dragleave', () => {
        zone.classList.remove('drag-over');
    });

    zone.addEventListener('drop', (e) => {
        e.preventDefault();
        zone.classList.remove('drag-over');
        if (e.dataTransfer.files[0]) setFile(e.dataTransfer.files[0]);
    });

    zone.addEventListener('paste', (e) => {
        const items = e.clipboardData ? e.clipboardData.items : [];
        for (const item of items) {
            if (item.kind === 'file') {
                const file = item.getAsFile();
                if (file) {
                    e.preventDefault();
                    setFile(file);
                    break;
                }
            }
        }
    });
})();
</script>

<script>
function calculateProfit() {
    var buyingInput = document.getElementById('buying_cost');
    var sellingInput = document.getElementById('selling_cost');
    var buying = buyingInput && buyingInput.value.trim() !== '' ? Number(buyingInput.value) : 0;
    var selling = sellingInput && sellingInput.value.trim() !== '' ? Number(sellingInput.value) : 0;
    buying = Number.isFinite(buying) ? buying : 0;
    selling = Number.isFinite(selling) ? selling : 0;
    var profit = selling - buying;
    var profitInput = document.getElementById('profit');
    if (profitInput) {
        profitInput.value = profit.toFixed(2);
    }
}

function showFormAlert(form, message) {
    let alertDiv = form.querySelector('.form-validation-alert');
    if (!alertDiv) {
        alertDiv = document.createElement('div');
        alertDiv.className = 'form-validation-alert';
        alertDiv.style.padding = '12px 20px';
        alertDiv.style.borderRadius = '8px';
        alertDiv.style.marginBottom = '20px';
        alertDiv.style.fontWeight = '600';
        alertDiv.style.background = '#fee2e2';
        alertDiv.style.color = '#991b1b';
        alertDiv.style.border = '1px solid #fecaca';
        form.insertBefore(alertDiv, form.firstChild);
    }
    alertDiv.innerHTML = message;
    alertDiv.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function clearFormAlert(form) {
    const alertDiv = form.querySelector('.form-validation-alert');
    if (alertDiv) {
        alertDiv.remove();
    }
}

function setServiceCategory(serviceName, form) {
    if (!form) return;

    const docTypeHidden = form.querySelector('.document-type-hidden-input');
    if (docTypeHidden) {
        docTypeHidden.value = serviceName;
    }
    const serviceTypeInput = form.querySelector('.service-type-input');
    if (serviceTypeInput) {
        serviceTypeInput.value = serviceName;
    }

    const flightCard = form.querySelector('.service-fields-flight');
    const hotelCard = form.querySelector('.service-fields-hotel');
    const visaCard = form.querySelector('.service-fields-visa');

    if (flightCard) flightCard.style.display = (serviceName === 'flight_ticket') ? '' : 'none';
    if (hotelCard) hotelCard.style.display = (serviceName === 'hotel_voucher') ? '' : 'none';
    if (visaCard) visaCard.style.display = (serviceName === 'visa') ? '' : 'none';

    function toggleCardFields(card, isActive, validateClass) {
        if (!card) return;
        const inputs = card.querySelectorAll('input, select, textarea');
        inputs.forEach(input => {
            if (isActive) {
                input.removeAttribute('disabled');
                if (input.classList.contains(validateClass)) {
                    input.setAttribute('required', 'required');
                }
            } else {
                input.setAttribute('disabled', 'disabled');
                input.removeAttribute('required');
            }
        });
    }

    toggleCardFields(flightCard, serviceName === 'flight_ticket', 'validate-flight');
    toggleCardFields(hotelCard, serviceName === 'hotel_voucher', 'validate-hotel');
    toggleCardFields(visaCard, serviceName === 'visa', 'validate-visa');
}

document.addEventListener('DOMContentLoaded', function() {
    const docType = document.getElementById('document_type');
    const form = document.getElementById('single-booking-form');

    if (docType && form) {
        setServiceCategory(docType.value, form);
    }

    if (form) {
        const customerType = form.querySelector('.customer-type-select');
        const customerName = form.querySelector('.customer-name-input');
        const customerMobile = form.querySelector('#customer_mobile');
        const customerEmail = form.querySelector('#customer_email');
        const customerId = form.querySelector('input[name="customer_master_id"]');
        const customerSuggestions = form.querySelector('#customer_suggestions');
        let customerMatches = [];
        let customerSearchTimer = null;
        let previousCustomerType = customerType ? customerType.value : '';

        function setCustomerSearchState() {
            const hasType = Boolean(customerType && customerType.value);
            if (customerName) {
                customerName.disabled = !hasType;
                customerName.placeholder = hasType ? 'Search customer or agency' : 'Select customer type first';
            }
        }

        function selectCustomerMatch() {
            if (!customerName) return;
            const match = customerMatches.find(item => item.name === customerName.value);
            if (!match) {
                if (customerId) customerId.value = '';
                return;
            }
            if (customerId) customerId.value = String(match.id || '');
            if (customerMobile) customerMobile.value = match.mobile || '';
            if (customerEmail) customerEmail.value = match.email || '';
        }

        function searchCustomers() {
            if (!customerType || !customerName || !customerSuggestions) return;
            const query = customerName.value.trim();
            if (!customerType.value || query.length < 2) {
                customerMatches = [];
                customerSuggestions.textContent = '';
                return;
            }
            const params = new URLSearchParams({q: query, customer_type: customerType.value});
            fetch('../master/search_customer.php?' + params.toString(), {
                credentials: 'same-origin',
                headers: {'Accept': 'application/json'}
            })
                .then(response => response.ok ? response.json() : [])
                .then(results => {
                    customerMatches = Array.isArray(results) ? results : [];
                    customerSuggestions.textContent = '';
                    customerMatches.forEach(item => {
                        const option = document.createElement('option');
                        option.value = item.name || item.company_name || '';
                        option.label = [item.company_name, item.mobile].filter(Boolean).join(' • ');
                        customerSuggestions.appendChild(option);
                    });
                    selectCustomerMatch();
                })
                .catch(() => {
                    customerMatches = [];
                    customerSuggestions.textContent = '';
                });
        }

        setCustomerSearchState();
        if (customerType) {
            customerType.addEventListener('change', function () {
                // Preserve enquiry-prefilled values on the initial type selection.
                if (previousCustomerType) {
                    if (customerName) customerName.value = '';
                    if (customerMobile) customerMobile.value = '';
                    if (customerEmail) customerEmail.value = '';
                }
                if (customerId) customerId.value = '';
                customerMatches = [];
                if (customerSuggestions) customerSuggestions.textContent = '';
                setCustomerSearchState();
                previousCustomerType = customerType.value;
                if (customerName && !customerName.disabled) customerName.focus();
            });
        }
        if (customerName) {
            customerName.addEventListener('input', function () {
                if (customerId) customerId.value = '';
                clearTimeout(customerSearchTimer);
                customerSearchTimer = setTimeout(searchCustomers, 180);
            });
            customerName.addEventListener('change', selectCustomerMatch);
        }

        const checkIn = form.querySelector('.check-in-date-field');
        const checkOut = form.querySelector('.check-out-date-field');
        const nights = form.querySelector('.no-of-nights-field');

        function calculateNights() {
            if (checkIn && checkOut && nights) {
                const inVal = checkIn.value;
                const outVal = checkOut.value;
                if (inVal && outVal) {
                    const dateIn = new Date(inVal);
                    const dateOut = new Date(outVal);
                    if (dateOut >= dateIn) {
                        const diffTime = Math.abs(dateOut - dateIn);
                        const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
                        nights.value = diffDays;
                    } else {
                        nights.value = 0;
                    }
                }
            }
        }

        if (checkIn) checkIn.addEventListener('change', calculateNights);
        if (checkOut) checkOut.addEventListener('change', calculateNights);

        const fromInput = form.querySelector('.ocr-routing-from');
        const toInput = form.querySelector('.ocr-routing-to');
        const sectorInput = form.querySelector('input[name="sector"]');

        function updateSector() {
            if (fromInput && toInput && sectorInput) {
                const fromVal = fromInput.value.trim().toUpperCase();
                const toVal = toInput.value.trim().toUpperCase();
                if (fromVal && toVal) {
                    sectorInput.value = fromVal + '-' + toVal;
                }
            }
        }

        if (fromInput) fromInput.addEventListener('input', updateSector);
        if (toInput) toInput.addEventListener('input', updateSector);
    }

    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const submitBtn = document.querySelector('.top-save-btn');
            const originalBtnText = submitBtn ? submitBtn.textContent : 'Confirm & Save';
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Saving...';
            }
            
            clearFormAlert(form);
            
            const formData = new FormData(form);
            formData.append('ajax', '1');
            formData.append('save_booking', '1');
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    const card = form.querySelector('.booking-card') || form.querySelector('.card') || form;
                    card.style.transition = 'all 0.5s ease';
                    card.style.borderColor = '#10b981';
                    card.style.background = '#ecfdf5';
                    
                    const alertDiv = document.createElement('div');
                    alertDiv.style.padding = '12px';
                    alertDiv.style.background = '#dcfce7';
                    alertDiv.style.color = '#166534';
                    alertDiv.style.borderRadius = '8px';
                    alertDiv.style.marginTop = '12px';
                    alertDiv.style.fontWeight = '600';
                    alertDiv.style.textAlign = 'center';
                    alertDiv.textContent = '✓ Booking Saved Successfully!';
                    form.appendChild(alertDiv);
                    
                    if (submitBtn) submitBtn.style.display = 'none';
                    
                    setTimeout(() => {
                        card.style.opacity = '0';
                        card.style.transform = 'translateY(-20px)';
                        setTimeout(() => {
                            if (data.enquiry_id > 0) {
                                window.parent.location.href = 'chat.php?id=' + data.enquiry_id + '&booking_added=1';
                            } else {
                                const redirectUrl = window.location.pathname.includes('add_booking.php') ? '../bookings/list.php?success=1' : 'list.php?success=1';
                                window.location.href = redirectUrl;
                            }
                        }, 500);
                    }, 1000);
                } else {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.textContent = originalBtnText;
                    }
                    showFormAlert(form, '<strong>Error saving booking:</strong><br>' + (data.message || 'Unknown error'));
                }
            })
            .catch(error => {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalBtnText;
                }
                console.error('Error:', error);
                showFormAlert(form, '<strong>An error occurred while saving the booking.</strong>');
            });
        });
    }
});
</script>
</body>
</html>
