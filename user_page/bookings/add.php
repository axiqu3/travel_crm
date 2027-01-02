<?php
require_once(__DIR__ . "/../../includes/db.php");
require_once(__DIR__ . "/../../includes/auth.php");
check_auth();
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
$booking_service_types = [
    'ticket' => 'Flights',
    'hotel' => 'Hotels',
    'visa' => 'Visa',
    'insurance' => 'Insurance',
];
if (function_exists('td_is_aziziya_user') && td_is_aziziya_user()) {
    $booking_service_types['hayya'] = 'HAYYA';
}
$booking_service_types['other'] = 'Other';
$booking_return_to_dashboard = ($_GET['return_to'] ?? $_POST['return_to'] ?? '') === 'dashboard';
$booking_csrf_token = function_exists('enquiry_csrf_token')
    ? enquiry_csrf_token()
    : ($_SESSION['csrf_token'] ??= bin2hex(random_bytes(32)));
$booking_enquiry_id = (int) ($_POST['enquiry_id'] ?? $_GET['enquiry_id'] ?? 0);
$booking_enquiry = null;
$booking_enquiry_prefill = [];
if ($booking_enquiry_id > 0) {
    $booking_enquiry = enquiry_fetch($db, $booking_enquiry_id, true);
    if (!$booking_enquiry) {
        http_response_code(404);
        exit('Enquiry not found or access denied.');
    }
    if (!enquiry_can_convert($booking_enquiry['status'], $booking_enquiry['booking_id'] ?? null)) {
        http_response_code(409);
        exit('Only a Confirmed, unconverted enquiry can be converted to a booking.');
    }
    $booking_enquiry_prefill = [
        'customer_name' => $booking_enquiry['customer_name'] ?? '',
        'mobile' => $booking_enquiry['mobile'] ?? '',
        'email' => $booking_enquiry['email'] ?? '',
        'service_type' => $booking_enquiry['service_type'] ?? 'Other',
        'from_location' => $booking_enquiry['from_location'] ?? '',
        'to_location' => $booking_enquiry['to_location'] ?? '',
        'service_date' => $booking_enquiry['final_service_date'] ?: ($booking_enquiry['travel_date'] ?? ''),
        'passenger_count' => (int) ($booking_enquiry['passenger_count'] ?? 1),
        'remarks' => enquiry_clean_description($booking_enquiry['description'] ?? ''),
        'confirmation_note' => trim((string) ($booking_enquiry['confirmation_note'] ?? '')),
        'selling_cost' => $booking_enquiry['final_selling_amount'] ?? '',
        'assigned_user' => $booking_enquiry['assigned_user'] ?? '',
    ];
    $enquiry_document_types = [
        'Flight' => 'ticket',
        'Flights' => 'ticket',
        'Hotel' => 'hotel',
        'Hotels' => 'hotel',
        'Visa' => 'visa',
        'Insurance' => 'insurance',
        'Other' => 'other',
    ];
    $document_type = $enquiry_document_types[$booking_enquiry_prefill['service_type']] ?? '';
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $_GET['customer_name'] = $booking_enquiry_prefill['customer_name'];
        $_GET['mobile'] = $booking_enquiry_prefill['mobile'];
        $_GET['email'] = $booking_enquiry_prefill['email'];
    }
}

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
    $redir = stripos(PHP_OS, 'WIN') === 0 ? ' 2>NUL' : ' 2>/dev/null';
    @exec($check . escapeshellarg($command) . $redir, $output, $code);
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

function normalize_ticket_text($text, $preserve_layout = false) {
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = str_replace(["\xC2\xAD", "\xE2\x80\x93", "\xE2\x80\x94"], '-', $text);
    $text = str_replace(["\xC2\xA0"], ' ', $text);
    if (function_exists('mb_convert_encoding')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
    }
    if (!$preserve_layout) {
        $text = preg_replace('/[ \t]+/', ' ', $text);
    } else {
        $lines = explode("\n", $text);
        foreach ($lines as &$line) {
            $line = rtrim($line);
        }
        $text = implode("\n", $lines);
    }
    $text = preg_replace('/\n{3,}/', "\n\n", $text);
    return trim($text);
}

function extract_layout_fields($text) {
    $lines = explode("\n", $text);
    $fields = [];
    $active_labels = [];
    
    $known_labels = [
        'passenger name', 'passenger', 'pax', 'traveller name',
        'pnr', 'pnr code', 'airline pnr', 'booking reference', 'reservation number', 'reservation no', 'record locator', 'rloc',
        'ticket number', 'ticket no', 'e-ticket number',
        'airline name', 'airline',
        'flight number', 'flight no',
        'rez. class', 'rez class', 'booking class', 'cabin class', 'travel class', 'cabin', 'class',
        'from', 'from (origin)', 'origin', 'departure airport',
        'to', 'to (destination)', 'to', 'destination', 'arrival airport',
        'departure date', 'departure time', 'arrival date', 'arrival time',
        // Passport labels
        'passport number', 'passport no', 'passport no.', 'passport details', 'passport type', 'type', 'issuing country',
        'country of issue', 'issuing state', 'country code', 'full name', 'name', 'surname', 'surname / nom',
        'given names', 'given name', 'given names / prÃ©noms', 'nationality', 'nationalitÃ©', 'sex', 'gender', 'sexe',
        'date of birth', 'dob', 'date de naissance', 'place of birth', 'lieu de naissance', 'date of issue',
        'issue date', 'date de dÃ©livrance', 'date of expiry', 'expiry date', 'date d\'expiration', 'place of issue',
        'authority', 'autoritÃ©',
        // Visa labels
        'visa category', 'visa type', 'entry type', 'duration', 'days', 'valid until', 'valid to', 'uid no', 'uid no.',
        'visa app no', 'visa application number', 'visa number', 'visa no', 'country', 'submission date',
        'delivery date', 'profession',
        // Hotel labels
        'guest names', 'guest name', 'confirmation no', 'confirmation number', 'hotel name', 'check-in', 'check-out',
        'check in', 'check out', 'nights', 'rooms', 'meal plan', 'meal', 'adults', 'children',
        // Insurance labels
        'insured name', 'policy number', 'policy no', 'policy no.', 'provider', 'destination', 'start date', 'end date', 'sum insured',
        'civil id/passport no', 'civil id / passport no', 'area of cover', 'policy limit', 'member id',
        // Package labels
        'voucher no', 'voucher number', 'package name', 'destinations'
    ];
    
    for ($i = 0; $i < count($lines); $i++) {
        $line = $lines[$i];
        if (trim($line) === '') continue;
        
        preg_match_all('/[^\s]+(?:\s[^\s]+)*/', $line, $matches, PREG_OFFSET_CAPTURE);
        $cols = [];
        foreach ($matches[0] as $match) {
            $cols[] = [
                'text' => trim($match[0]),
                'start' => $match[1],
                'end' => $match[1] + strlen($match[0])
            ];
        }
        
        foreach ($cols as $col) {
            $norm = strtolower(trim(preg_replace('/[:#\-]+/', ' ', $col['text'])));
            $norm = preg_replace('/\s+/', ' ', $norm);
            if (in_array($norm, $known_labels, true)) {
                $active_labels[] = [
                    'label' => $norm,
                    'start' => $col['start'],
                    'end' => $col['end'],
                    'line_idx' => $i
                ];
            }
        }
        
        foreach ($cols as $col) {
            $norm = strtolower(trim(preg_replace('/[:#\-]+/', ' ', $col['text'])));
            $norm = preg_replace('/\s+/', ' ', $norm);
            if (in_array($norm, $known_labels, true)) {
                continue;
            }
            
            $best_label = null;
            $min_vdist = 9999;
            foreach ($active_labels as $al) {
                $vdist = $i - $al['line_idx'];
                if ($vdist <= 0 || $vdist > 6) continue;
                
                $overlaps = (max($col['start'], $al['start']) < min($col['end'], $al['end']));
                $close_start = (abs($col['start'] - $al['start']) <= 10);
                
                if ($overlaps || $close_start) {
                    if ($vdist < $min_vdist) {
                        $min_vdist = $vdist;
                        $best_label = $al['label'];
                    }
                }
            }
            
            if ($best_label !== null) {
                if (!isset($fields[$best_label])) {
                    $fields[$best_label] = $col['text'];
                }
            }
        }
        
        // Split-based count matching rule (distinguish horizontal "Label   Value" rows from stacked table headers)
        $trimmed = trim($line);
        $line_cols = preg_split('/\s{2,}/', $trimmed);
        $normalize_lbl = function ($s) {
            $n = strtolower(trim(preg_replace('/[:#\-]+/', ' ', (string) $s)));
            return preg_replace('/\s+/', ' ', $n);
        };

        if (count($line_cols) === 2) {
            $n0 = $normalize_lbl($line_cols[0]);
            $n1 = $normalize_lbl($line_cols[1]);
            if (in_array($n0, $known_labels, true) && !in_array($n1, $known_labels, true)) {
                $cand_val = trim($line_cols[1]);
                $is_valid_pair = true;
                if (in_array($n0, ['passenger name', 'passenger', 'pax', 'traveller name'], true) && !td_is_valid_passenger_name($cand_val)) {
                    $is_valid_pair = false;
                } elseif (in_array($n0, ['ticket number', 'ticket no', 'e-ticket number'], true) && !td_is_valid_ticket_number($cand_val)) {
                    $is_valid_pair = false;
                }
                if ($is_valid_pair && !isset($fields[$n0])) {
                    $fields[$n0] = $cand_val;
                }
                continue;
            }
        }
        
        $is_label_row = false;
        foreach ($line_cols as $c) {
            if (in_array($normalize_lbl($c), $known_labels, true)) {
                $is_label_row = true;
                break;
            }
        }
        
        if ($is_label_row) {
            $next_val_line = '';
            for ($j = $i + 1; $j < count($lines); $j++) {
                if (trim($lines[$j]) !== '') {
                    $next_val_line = trim($lines[$j]);
                    break;
                }
            }
            
            if ($next_val_line !== '') {
                $val_cols = preg_split('/\s{2,}/', $next_val_line);
                if (count($line_cols) === count($val_cols) && !in_array($normalize_lbl($val_cols[0]), $known_labels, true)) {
                    for ($k = 0; $k < count($line_cols); $k++) {
                        $lbl_norm = $normalize_lbl($line_cols[$k]);
                        if (in_array($lbl_norm, $known_labels, true)) {
                            if (!isset($fields[$lbl_norm])) {
                                $fields[$lbl_norm] = trim($val_cols[$k]);
                            }
                        }
                    }
                }
            }
        }
    }
    
    return $fields;
}

function clean_ocr_value($value) {
    $value = preg_replace('/[ \t]+/', ' ', trim($value));
    $value = preg_replace('/\s*(?:\||,|;)\s*$/', '', $value);
    return trim($value);
}

function document_value($text, $patterns) {
    if (empty($text)) return "";
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $text, $matches)) {
            return clean_ocr_value($matches[1] ?? "");
        }
    }
    return "";
}

function document_group($text, $pattern, $group = 1) {
    if (empty($text)) return "";
    return preg_match($pattern, $text, $matches) ? clean_ocr_value($matches[$group] ?? "") : "";
}

function document_sum($text, $pattern) {
    if (!preg_match_all($pattern, $text, $matches)) return 0;
    return array_sum(array_map('intval', $matches[1]));
}

function document_count($text, $pattern) {
    return preg_match_all($pattern, $text, $matches) ?: 0;
}

function normalize_ocr_date_string($value) {
    $value = clean_ocr_value((string) $value);
    // Repair common Tesseract 1->4 misread on days like "42 December 2026" -> "12 December 2026"
    if (preg_match('/^4([0-9])\b(.*)$/', $value, $dm)) {
        $candidate_day = intval('1' . $dm[1]);
        if ($candidate_day >= 10 && $candidate_day <= 19) {
            $value = $candidate_day . $dm[2];
        }
    }
    return $value;
}

function document_date($value) {
    if (empty($value)) return "";
    $value = normalize_ocr_date_string(str_replace('.', '-', trim($value)));
    if ($value !== '' && preg_match('/^\d{1,2}\/[A-Za-z]{3,9}\/\d{2,4}$/', $value)) {
        $value = str_replace('/', '-', $value);
    }
    $date = DateTime::createFromFormat('d-m-Y', $value)
        ?: DateTime::createFromFormat('d/m/Y', $value)
        ?: DateTime::createFromFormat('Y/m/d', $value)
        ?: DateTime::createFromFormat('Y-m-d', $value);
    if (!$date) {
        $timestamp = strtotime($value);
        return $timestamp ? date('Y-m-d', $timestamp) : "";
    }
    return $date->format('Y-m-d');
}

function extract_hotel_document_fields($text) {
    $fields = [
        'confirmation_no' => '', 'name' => '', 'country' => '', 'city' => '',
        'address' => '', 'check_in' => '', 'check_out' => '', 'nights' => 0,
        'rooms' => 0, 'room_type' => '', 'meal_plan' => '', 'nationality' => '',
        'adults' => 0, 'children' => 0, 'infants' => 0, 'guest_names' => '', 'booking_details' => ''
    ];
    if (trim((string) $text) === '') return $fields;

    $fields['confirmation_no'] = document_value($text, [
        '/TBOH\s*Confirmation\s*(?:No\.?|Number)?\s*[:#-]?\s*(?=[A-Z0-9-]*\d)([A-Z0-9-]{4,30})/i',
        '/Confirmation\s*(?:No\.?|Number|Id)\s*[:#-]?\s*(?:\r?\n\s*)?(?=[A-Z0-9-]*\d)([A-Z0-9-]{4,30})/i',
        '/Booking\s*(?:ID|No\.?)\s*[:#-]?\s*(?:\r?\n\s*)?(?=[A-Z0-9-]*\d)([A-Z0-9-]{4,30})/i',
        '/\bBooking\s+ID\b[^\r\n]*(?:\r?\n\s*price\b)?\r?\n\s*(?=[A-Z0-9]*\d)([A-Z0-9]{5,12})\b/i',
        '/\bBooking\s+(?=[A-Z0-9]*\d)([A-Z0-9]{5,12})\s+OK\b/i',
        '/External\s*reference\s*[:#-]\s*(?=[A-Z0-9~\/-]*\d)([A-Z0-9~\/-]{4,25})/i',
        '/Voucher\s*(?:Number|No\.?)\s*[:#-]?\s*(?:\r?\n\s*)?(?=[A-Z0-9-]*\d)([A-Z0-9-]{4,30})/i'
    ]);
    $fields['address'] = document_value($text, ['/(?<!Branch\s)(?<!Bank\s)\bAddress\s*[:#-]\s*([^\n]+)/i']);

    if ($fields['name'] === '' && preg_match('/^\s*([A-Z0-9][A-Z0-9 &\'.,\-]{4,70}?\b(?:Crowne|Hilton|Marriott|Hyatt|Sheraton|Radisson|Holiday|InterContinental|Novotel|Mercure|Ibis|Movenpick|Pullman|Sofitel|Fairmont|Ritz|Four\s+Seasons|Kempinski|Rotana|Millennium|Copthorne|Premier|Ramada|Wyndham|Best\s+Western|Hotel|Resort|Palace|Suites|Plaza)\b[A-Z0-9 &\'.,\-]{0,30})(?:[^\r\n]*)\r?\n(?:[^\r\n]*\r?\n){0,3}\s*Arrival\s*date\s*:/imu', $text, $b2b_h)) {
        $cand_h = clean_ocr_value(preg_replace('/(?:\s+(?:[*★☆•·xk4]|\x{2605}|\x{2606}|\x{E000}-\x{F8FF}))+\s*$/u', '', $b2b_h[1]));
        if ($cand_h !== '' && !preg_match('/^(?:HOTEL|BOOKING|VOUCHER|ROOMS|SUPPLEMENTS)$/i', $cand_h)) {
            $fields['name'] = $cand_h;
        }
    }

    $lines = preg_split('/\r?\n/', $text);
    $address_index = -1;
    if ($fields['name'] === '') {
        foreach ($lines as $index => $line) {
            if (preg_match('/^\s*(?:Hotel\s*)?Address\s*[:#-]/i', $line)) {
                $address_index = $index;
                break;
            }
        }
    }
    if ($address_index >= 0) {
        $location_index = -1;
        for ($i = $address_index - 1; $i >= 0; $i--) {
            $line = trim($lines[$i]);
            if ($line === '') continue;
            if (preg_match('/^([^,\n]{2,50})\s*,\s*([^,\n]{2,50})$/', $line, $match)) {
                $fields['city'] = clean_ocr_value($match[1]);
                $fields['country'] = clean_ocr_value($match[2]);
                $location_index = $i;
                break;
            }
        }
        if ($location_index >= 0) {
            for ($i = $location_index - 1; $i >= 0; $i--) {
                $line = trim($lines[$i]);
                if ($line === '' || !preg_match('/[A-Za-z0-9]/', $line)) continue;
                if (preg_match('/^(?:[kKâ˜…*]\s*){2,}$/u', $line)) continue;
                $fields['name'] = clean_ocr_value(preg_replace('/[\s\x{2605}\x{2606}\x{2729}-\x{2730}*]+$/u', '', $line));
                break;
            }
        } else {
            for ($i = $address_index - 1; $i >= 0; $i--) {
                $line = trim($lines[$i]);
                if ($line === '' || !preg_match('/[A-Za-z0-9]/', $line)) continue;
                if (preg_match('/^(?:[kK\x{2605}\x{2606}*]\s*){2,}$/u', $line)) continue;
                if (preg_match('/\b(?:Arrival\s*date|Departure\s*date|Check[\s-]*in|Check[\s-]*out|Nights?)\b\s*[:\-]/i', $line)) continue;
                if (preg_match('/\b(?:Adult|Baby|Child|Room)\s+\d+\s*:|\bBoard\s*type\b|\bView\s+location\s+on\s+map\b/i', $line)) continue;
                if (strpos($line, ':') !== false) continue;
                $cleaned_h = clean_ocr_value(preg_replace('/[\s\x{2605}\x{2606}\x{2729}-\x{2730}\x{E000}-\x{F8FF}»•*]+$/u', '', preg_replace('/^[\s»•\x{E000}-\x{F8FF}]+/u', '', $line)));
                if (preg_match('/^(?:HOTEL|BOOKING|VOUCHER|ROOMS|SUPPLEMENTS|OTHERS|CONTACT|PAYMENT\s*INFO|BOOKING\s*HOLDER)$/i', $cleaned_h)) continue;
                if (!preg_match('/[A-Z]/', $cleaned_h)) continue;
                if ($cleaned_h !== '') {
                    $fields['name'] = $cleaned_h;
                    break;
                }
            }
        }
    }
    if ($fields['name'] !== '') {
        $fields['name'] = clean_ocr_value(preg_replace('/[\s\x{2605}\x{2606}\x{2729}-\x{2730}\x{E000}-\x{F8FF}*]+$/u', '', $fields['name']));
    }

    // Parse tabular hotel row: Hotel Name | Room Name | Guest Name | Rooms | Nights | Rate ...
    for ($idx = 0; $idx < count($lines) - 1; $idx++) {
        $hdr_window = implode(' ', array_slice($lines, $idx, 6));
        if (preg_match('/Hotel\s*Name/i', $lines[$idx]) && preg_match('/Hotel\s*Name[\s\S]*Room\s*(?:Name|Type)[\s\S]*Guest\s*Name/i', $hdr_window)) {
            $pre_row_lines = [];
            for ($j = $idx + 1; $j < min(count($lines), $idx + 24); $j++) {
                $row_line = trim($lines[$j]);
                if ($row_line === '') continue;
                if (preg_match('/^(?:City|Check\s*[- ]?In|Check\s*[- ]?Out|Remarks|Agent\s*Remarks|Billed\s*by)\b/i', $row_line)) {
                    break;
                }
                if (preg_match('/^[:\s]+(?:Fees\s*:|Nights\s*:|Rate\s*:)?$/i', $row_line)
                    || preg_match('/^(?:Hotel\s*Name|Room\s*(?:Name|Type)|Guest\s*Name|Fees|O\/C|Rate|Nights|Rooms)\s*:?$/i', $row_line)
                    || preg_match('/^Rate\s*:\s*Other\s*Taxes/i', $row_line)
                    || preg_match('/^Other\s*Taxes\s*&?(?:\s*Fees\s*:?)?$/i', $row_line)) {
                    continue;
                }
                if (preg_match('/^(.+?)\s+(\d{1,2})\s+(\d{1,3})\s+\d[\d,.]*(?:\s+\d[\d,.]*)*\s*$/', $row_line, $rm)) {
                    $left = trim($rm[1]);
                    if (!$fields['rooms']) $fields['rooms'] = (int) $rm[2];
                    if (!$fields['nights']) $fields['nights'] = (int) $rm[3];

                    $parts = preg_split('/\s{2,}/', $left);
                    if (count($parts) >= 3) {
                        if ($fields['name'] === '') $fields['name'] = clean_ocr_value($parts[0]);
                        if ($fields['room_type'] === '') $fields['room_type'] = clean_ocr_value($parts[1]);
                        if ($fields['guest_names'] === '') $fields['guest_names'] = clean_ocr_value($parts[2]);
                    } else {
                        $before_guest = $left;
                        if (preg_match('/^(.*?)\s+((?:(?i:mr|mrs|ms|miss|mstr|dr)\.?\s+)?[A-Z]{2,}(?:\s+[A-Z]{2,}){1,8})$/', $left, $gm)) {
                            $before_guest = trim($gm[1]);
                            if ($fields['guest_names'] === '') $fields['guest_names'] = clean_ocr_value($gm[2]);
                        }
                        if ($before_guest !== '' && !empty($pre_row_lines)) {
                            if ($fields['name'] === '') $fields['name'] = clean_ocr_value(implode(' ', $pre_row_lines));
                            if ($fields['room_type'] === '') $fields['room_type'] = clean_ocr_value($before_guest);
                        } elseif ($fields['city'] !== '' && preg_match('/^(.+?,\s*' . preg_quote($fields['city'], '/') . ')\s+(.+)$/i', $before_guest, $hm)) {
                            if ($fields['name'] === '') $fields['name'] = clean_ocr_value($hm[1]);
                            if ($fields['room_type'] === '') $fields['room_type'] = clean_ocr_value($hm[2]);
                        } elseif (preg_match('/^(.+?)\s+((?:\d+\s+)?(?:Executive|Deluxe|Standard|Superior|Junior|Premier|Privilege|Classic|Family|Single|Double|Twin|Triple|Quad|King|Queen|Studio|Club|Royal|Presidential)\b.*)$/i', $before_guest, $hm)) {
                            if ($fields['name'] === '') $fields['name'] = clean_ocr_value($hm[1]);
                            if ($fields['room_type'] === '') $fields['room_type'] = clean_ocr_value($hm[2]);
                        }
                        if ($fields['name'] !== '' && preg_match('/^(.+?)\s+(Room\s*,.*|(?:\d+\s+)?(?:Executive|Deluxe|Standard|Superior|Junior|Premier|Privilege|Classic|Family|Single|Double|Twin|Triple|Quad|King|Queen|Studio|Club|Presidential)\b.*)$/i', $fields['name'], $split_hr)) {
                            $fields['name'] = clean_ocr_value($split_hr[1]);
                            if ($fields['room_type'] === '' || preg_match('/^King\s+Bed$/i', $fields['room_type'])) {
                                $fields['room_type'] = clean_ocr_value($split_hr[2]);
                            }
                        }
                        if ($fields['name'] !== '') {
                            $fields['name'] = clean_ocr_value(preg_replace('/^(?:\d[\d,.]*\s+)+/', '', $fields['name']));
                        }
                    }

                    // Append wrapped hotel name continuation line (e.g. "Madinah By IHG")
                    if ($fields['name'] !== '' && empty($pre_row_lines)) {
                        for ($k = $j + 1; $k < min(count($lines), $j + 4); $k++) {
                            $cont = trim($lines[$k]);
                            if ($cont === '') continue;
                            if (strpos($cont, ':') === false && !preg_match('/^(?:Remarks|Billed|Issued|Invoice|Bank)/i', $cont) && strlen($cont) <= 60) {
                                $fields['name'] = clean_ocr_value($fields['name'] . ' ' . $cont);
                            }
                            break;
                        }
                    }
                    break;
                }
                if (strpos($row_line, ':') === false && strlen($row_line) <= 80 && !preg_match('/^[\d.,\s]+$/', $row_line)) {
                    $pre_row_lines[] = $row_line;
                }
            }
            // Fallback when PDF parser outputs each table cell on its own line
            if ($fields['name'] === '' && !empty($pre_row_lines)) {
                $cells = $pre_row_lines;
                while (!empty($cells) && preg_match('/^\d[\d,.]*$/', end($cells))) {
                    array_pop($cells);
                }
                if (!empty($cells) && (preg_match('/^(?:Mr|Mrs|Ms|Miss|Mstr|Dr)\.?\s+[A-Z]/i', end($cells)) || ($fields['guest_names'] !== '' && strcasecmp(end($cells), $fields['guest_names']) === 0))) {
                    $g_cell = array_pop($cells);
                    if ($fields['guest_names'] === '') $fields['guest_names'] = clean_ocr_value($g_cell);
                }
                if (count($cells) >= 2 && preg_match('/(?:Room|Standard|Deluxe|Superior|Suite|Executive|Junior|Premier|Classic|Family|Single|Double|Twin|Triple|Quad|King|Queen|Studio|Club|_)/i', end($cells))) {
                    $r_cell = array_pop($cells);
                    if ($fields['room_type'] === '') $fields['room_type'] = clean_ocr_value($r_cell);
                }
                if (!empty($cells)) {
                    $fields['name'] = clean_ocr_value(implode(' ', $cells));
                }
            }
            break;
        }
    }

    // B2B bookings invoice: Room type ("1 X Standard Room Queen or Twin bed - Bed&Breakfast") and Passengers/Details
    if ($fields['room_type'] === '' && preg_match('/^\s*\d+\s*[xX]\s+([^\r\n]+?(?:\r?\n(?![ \t]*Room\b)[^\r\n]+)?)(?=\r?\n\s*Room\b|\s+Room\s+\d)/im', $text, $b2b_rt)) {
        $fields['room_type'] = clean_ocr_value(preg_replace('/\s*\r?\n\s*/', ' ', $b2b_rt[1]));
    }
    if ($fields['name'] === '' && preg_match('/([^\r\n]+)\r?\n[^\r\n]*\(([A-Za-z ]{3,30})\)\s*\r?\n[^\r\n]*\(\d{1,2}\/\d{1,2}\/\d{4}\s*-\s*\d{1,2}\/\d{1,2}\/\d{4}\)/', $text, $b2b_inv)) {
        $cand_b2b_name = clean_ocr_value($b2b_inv[1]);
        if (preg_match('/^([a-z][a-z .\'-]{3,35}?)\s+((?:Crowne|Hilton|Marriott|Hyatt|Sheraton|Radisson|Holiday|InterContinental|Novotel|Mercure|Ibis|Movenpick|Pullman|Sofitel|Fairmont|Ritz|Four\s+Seasons|Kempinski|Rotana|Millennium|Copthorne|Premier|Ramada|Wyndham|Best\s+Western|Grand|Hotel|Resort|Palace|Suites|Plaza)\b.+)$/i', $cand_b2b_name, $pm_split)) {
            if ($fields['guest_names'] === '') $fields['guest_names'] = clean_ocr_value($pm_split[1]);
            $cand_b2b_name = clean_ocr_value($pm_split[2]);
        }
        $fields['name'] = $cand_b2b_name;
        if ($fields['city'] === '') {
            $fields['city'] = clean_ocr_value($b2b_inv[2]);
        }
    }
    if ($fields['name'] === '' && preg_match('/^\s*([A-Z0-9][A-Z0-9 &\'.,\-]{4,70}?\b(?:Crowne|Hilton|Marriott|Hyatt|Sheraton|Radisson|Holiday|InterContinental|Novotel|Mercure|Ibis|Movenpick|Pullman|Sofitel|Fairmont|Ritz|Four\s+Seasons|Kempinski|Rotana|Millennium|Copthorne|Premier|Ramada|Wyndham|Best\s+Western|Hotel|Resort|Palace|Suites|Plaza)\b[A-Z0-9 &\'.,\-]{0,30})(?:[^\r\n]*)\r?\n(?:[^\r\n]*\r?\n){0,3}\s*Arrival\s*date\s*:/imu', $text, $b2b_h)) {
        $cand_h = clean_ocr_value(preg_replace('/(?:\s+(?:[*★☆•·xk4]|\x{2605}|\x{2606}|\x{E000}-\x{F8FF}))+\s*$/u', '', $b2b_h[1]));
        if ($cand_h !== '' && !preg_match('/^(?:HOTEL|BOOKING|VOUCHER|ROOMS|SUPPLEMENTS)$/i', $cand_h)) {
            $fields['name'] = $cand_h;
        }
    }
    if ($fields['name'] === '') {
        if (preg_match('/^\s*HOTEL\s*NAME\s*[:#-]?\s*\r?\n\s*([^\r\n]+)/im', $text, $hnm)) {
            $cand_h = clean_ocr_value($hnm[1]);
            if ($cand_h !== '' && !preg_match('/\b(?:Room\s*(?:Name|Type)|Guest\s*Name|Booking\s*ID)\b/i', $cand_h)) {
                $fields['name'] = $cand_h;
            }
        }
    }
    if ($fields['name'] === '') {
        $cand_name = document_value($text, ['/Hotel\s*(?:Name)?\s*[:#-]\s*([^\n]+)/i']);
        if ($cand_name !== '' && !preg_match('/\b(?:Room\s*(?:Name|Type)|Guest\s*Name|Rooms|Nights|Rate|Other\s*Taxes)\b\s*:/i', $cand_name)) {
            $fields['name'] = $cand_name;
        }
    }
    if ($fields['city'] === '' && preg_match('/^\s*CITY\s*\/\s*COUNTRY\s*[:#-]?\s*\r?\n\s*([^,\r\n]{2,50}?)\s*,\s*([^\r\n]{2,50})/im', $text, $ccm)) {
        $fields['city'] = clean_ocr_value($ccm[1]);
        if ($fields['country'] === '') {
            $fields['country'] = clean_ocr_value($ccm[2]);
        }
    }
    $hotel_loc_text = preg_replace('/\b(?:Booking\s+Holder|Payment\s+info|Contact)\b[\s\S]*$/i', '', (string) $text);
    if (trim($hotel_loc_text) === '') {
        $hotel_loc_text = (string) $text;
    }
    if ($fields['city'] === '') {
        $fields['city'] = document_value($hotel_loc_text, [
            '/\bZone\s*[:#-]\s*([A-Za-z][A-Za-z \-]{1,35}?)(?=\s*(?:[{(\[|.]|\bContact\b|$))/im',
            '/\bCity\s*[:#-]\s*([^\n]+?)(?=\s+(?:Check\s*[- ]?In|Check\s*[- ]?Out|Country|Date)\b|\r?$)/im'
        ]);
    }
    if ($fields['city'] === '') {
        $fields['city'] = document_value($text, ['/\bZone\s*[:#-]\s*([A-Za-z][A-Za-z \-]{1,35}?)(?=\s*(?:[{(\[|.]|\bContact\b|$))/im']);
    }
    if ($fields['city'] === '' && $fields['name'] !== '') {
        foreach (array_keys(td_city_country_map()) as $known_city) {
            if (strlen($known_city) >= 4 && preg_match('/\b' . preg_quote($known_city, '/') . '\b/i', $fields['name'])) {
                $fields['city'] = ucwords($known_city);
                break;
            }
        }
    }
    if ($fields['country'] === '') $fields['country'] = document_value($hotel_loc_text, ['/Country\s*[:#-]\s*([^\n]+)/i']);
    if ($fields['country'] === '' && $fields['city'] !== '') {
        $fields['country'] = td_infer_country_from_city($fields['city']);
    }

    $date_pattern = '\d{1,2}[\s\/.-]*[A-Za-z]{3,9}[\s\/.-]*\d{2,4}|\d{1,2}[\/.-]\d{1,2}[\/.-]\d{2,4}|\d{4}[\/.-]\d{1,2}[\/.-]\d{1,2}';
    $fields['check_in'] = document_date(document_value($text, [
        '/Check\s*[- ]?in(?:\s*Date)?\s*[:#-]?\s*(' . $date_pattern . ')/i',
        '/Arrival\s*date\s*[:#-]?\s*(' . $date_pattern . ')/i'
    ]));
    $fields['check_out'] = document_date(document_value($text, [
        '/Check\s*[- ]?out(?:\s*Date)?\s*[:#-]?\s*(' . $date_pattern . ')/i',
        '/Departure\s*date\s*[:#-]?\s*(' . $date_pattern . ')/i'
    ]));
    if (($fields['check_in'] === '' || $fields['check_out'] === '') && preg_match('/\((\d{1,2}\/\d{1,2}\/\d{4})\s*-\s*(\d{1,2}\/\d{1,2}\/\d{4})\)/', $text, $prm)) {
        if ($fields['check_in'] === '') $fields['check_in'] = document_date($prm[1]);
        if ($fields['check_out'] === '') $fields['check_out'] = document_date($prm[2]);
    }
    if (($fields['check_in'] === '' || $fields['check_out'] === '')
        && preg_match('/Check\s*[- ]?in(?:\s*Date)?[\s\S]{0,300}/i', $text, $window)
        && preg_match_all('/\b(' . $date_pattern . ')\b/i', $window[0], $dates)) {
        if ($fields['check_in'] === '') $fields['check_in'] = document_date($dates[1][0] ?? '');
        if ($fields['check_out'] === '') $fields['check_out'] = document_date($dates[1][1] ?? '');
    }

    $fields['nights'] = (int) document_value($text, ['/No\.?[ \t]*Of[ \t]*Nights[ \t]*[:#-]?[ \t]*(\d+)/i']);
    if (!$fields['nights'] && preg_match('/No\.?[ \t]*Of[ \t]*Nights[^\n]*\n[^\n]*?\b(\d+)\s*$/im', $text, $match)) {
        $fields['nights'] = (int) $match[1];
    }
    if (!$fields['nights'] && $fields['check_in'] && $fields['check_out']) {
        $fields['nights'] = max(0, (int) ((strtotime($fields['check_out']) - strtotime($fields['check_in'])) / 86400));
    }

    $hotel_body = preg_replace('/\b(?:Check-in\/Check-out\s+Timings|Nationality\s*&\s*Domicile|Important\s+Notes\s*&\s*Conditions|Booking\s+Notes)\b[\s\S]*$/i', '', (string) $text);
    if (trim($hotel_body) === '') {
        $hotel_body = (string) $text;
    }

    $fields['rooms'] = document_count($hotel_body, '/^\s*Room\s+\d+\b/mi');
    if (!$fields['rooms']) $fields['rooms'] = (int) document_value($hotel_body, ['/No\.?\s*of\s*Rooms\s*[:#-]?\s*(\d+)/i', '/ROOM\(S\)\s*\/\s*NIGHT\(S\)\s*\r?\n\s*(\d+)\s*\//i']);
    if (!$fields['nights'] && preg_match('/ROOM\(S\)\s*\/\s*NIGHT\(S\)\s*\r?\n\s*\d+\s*\/\s*(\d+)/i', $hotel_body, $rnm)) {
        $fields['nights'] = (int) $rnm[1];
    }
    $fields['nationality'] = document_value($hotel_body, ['/Nationality\s*:\s*([A-Za-z ]+?)(?=\s+\d+\s*Adults?\b|\r?$)/im']);
    $fields['adults'] = document_sum($hotel_body, '/\b(\d+)\s*Adults?\b/i');
    if (!$fields['adults']) {
        $fields['adults'] = document_count($hotel_body, '/^\s*Adult\s+\d+\s*:/mi');
    }
    if (!$fields['adults'] && preg_match('/Adult\(s\)\s+Children[\s\S]{0,200}?\r?\n\s*(\d+)\s+(?:NA|\d+)\b/i', $hotel_body, $adm)) {
        $fields['adults'] = (int) $adm[1];
    }
    $fields['children'] = document_sum($hotel_body, '/\b(\d+)\s*Child(?:ren)?\b/i');
    $fields['infants'] = document_sum($hotel_body, '/\b(\d+)\s*Infants?\b/i');
    if (!$fields['infants']) {
        $fields['infants'] = document_count($hotel_body, '/^\s*Baby\s+\d+\s*:/mi');
    }
    $fields['meal_plan'] = document_value($hotel_body, [
        '/Meal\s*Plan\s*[:#-]?\s*([^\n]+)/i',
        '/Board\s*type\s*[:#-]\s*([^\r\n]+)/i',
        '/\((Room Only|Breakfast|Half Board|Full Board|All Inclusive)\)/i'
    ]);

    // Tabular hotel row already parsed above; keep fallbacks below for non-tabular layouts.

    if ($fields['room_type'] === '' && preg_match('/^\s*Room\s+\d+\s*:\s*([^\r\n-]+?)(?:\s*-\s*Board\s*type|\r?$)/im', $hotel_body, $rt_b2b)) {
        $fields['room_type'] = clean_ocr_value($rt_b2b[1]);
    }

    if ($fields['room_type'] === '' && preg_match('/Room\s*No\s+Room\s*Type\s*\/\s*Board\s*Basis[^\r\n]*\r?\n\s*\d+\s+([^\r\n]+(?:\r?\n(?![ \t]*(?:Mr|Mrs|Ms|Miss|Mstr)\.?\b|\()[^\r\n]+)*)/i', $hotel_body, $rtm)) {
        $rt_clean = preg_replace('/\r?\n\s*/', ' ', trim($rtm[1]));
        $rt_clean = preg_replace('/\bLon\s+ger\b/i', 'Longer', $rt_clean);
        $rt_clean = preg_replace('/\bRoom\s+Only\s*\(Room\s+Only\)\s*$/i', 'Room Only', $rt_clean);
        $fields['room_type'] = clean_ocr_value($rt_clean);
    }
    if ($fields['room_type'] === '') {
        foreach ($lines as $line) {
            $candidate = clean_ocr_value($line);
            if (preg_match('/\b(?:single|double|twin|triple|quad|suite|studio|villa|apartment)\b.*\broom\b|\broom\b.*\b(?:single|double|twin|triple|quad|executive|deluxe|standard|superior)\b/i', $candidate)) {
                if (preg_match('/^Room\s+\d+\b/i', $candidate) || preg_match('/^\(?Room Only\)?$/i', $candidate) || preg_match('/\bBoard\s*Basis\b/i', $candidate)) continue;
                $fields['room_type'] = trim(preg_replace('/\s+(?:\d+\s+Adult\s*\(?s?\)?.*|Adults?\s+Name.*)$/i', '', $candidate));
                $fields['room_type'] = trim(preg_replace('/\s*\(\d+\s*[xX].*$/', '', $fields['room_type']));
                break;
            }
        }
    }
    if ($fields['room_type'] === '') {
        $rt_cand = document_value($hotel_body, ['/Room\s*Type\s*[:#-]\s*([^\n]+)/i']);
        if ($rt_cand !== '' && !preg_match('/\bBoard\s*Basis\b/i', $rt_cand)) {
            $fields['room_type'] = $rt_cand;
        }
    }

    if ($fields['guest_names'] === '' && preg_match('/\bPassengers\s+Details\b\s*\r?\n([\s\S]{1,350}?)(?=' . ($fields['name'] !== '' ? preg_quote($fields['name'], '/') : 'Room\s+type') . ')/i', $hotel_body, $pgm)) {
        $g_lines = array_filter(array_map('clean_ocr_value', preg_split('/\r?\n/', $pgm[1])), function ($v) {
            return $v !== '' && !preg_match('/[:\d]/', $v) && !preg_match('/^(?:tba[a-z]*\s+tba)$/i', $v) && strlen($v) <= 45;
        });
        if (!empty($g_lines)) {
            $fields['guest_names'] = implode(', ', array_values(array_unique($g_lines)));
            if (!$fields['adults']) {
                $fields['adults'] = count($g_lines);
            }
        }
    }
    if ($fields['guest_names'] === '' && preg_match_all('/^[\s»•\-\*\x{E000}-\x{F8FF}]*Adult\s+\d+\s*:\s*([A-Za-z][A-Za-z .\'-]{2,60})/imu', $hotel_body, $agm)) {
        $guests = [];
        foreach ($agm[1] as $g) {
            $cg = clean_ocr_value($g);
            if ($cg !== '' && !preg_match('/^(?:tba[a-z]*|th[ae][a-z]*)\s+tba$/i', $cg) && !preg_match('/\btba\b/i', $cg)) $guests[] = $cg;
        }
        $fields['guest_names'] = implode(', ', array_values(array_unique($guests)));
    }
    if ($fields['guest_names'] === '' && preg_match('/Guest\s*Details\s*[:#-]\s*\r?\n\s*([^\r\n]+)/i', $text, $gm)) {
        $cand_guests = clean_ocr_value($gm[1]);
        if ($cand_guests !== '' && preg_match('/[A-Za-z]{2,}/', $cand_guests)) {
            $fields['guest_names'] = $cand_guests;
        }
    }
    if ($fields['guest_names'] === '') {
        $guests = [];
        foreach ($lines as $line) {
            $candidate = clean_ocr_value($line);
            if (preg_match('/^(?:Mrs|Mr|Ms|Miss|Mstr)\.?\s+[A-Za-z][A-Za-z .,\'-]{2,220}$/i', $candidate)) {
                if (preg_match('/\b(?:tba[a-z]*|tbd)\b/i', $candidate)) continue;
                $guests[] = $candidate;
            }
        }
        $fields['guest_names'] = implode(', ', array_values(array_unique($guests)));
    }
    if ($fields['guest_names'] === '') {
        $cand_guest = document_value($text, ['/Guest\s*Names?\s*[:#-]?\s*([^\n]+)/i']);
        if ($cand_guest !== '' && !preg_match('/\b(?:Rooms|Nights|Rate|Other\s*Taxes|Check\s*[- ]?In|O\/C)\b\s*:/i', $cand_guest)) {
            $fields['guest_names'] = $cand_guest;
        }
    }
    $detail_parts = [];
    if ($fields['nationality'] !== '') $detail_parts[] = 'Nationality: ' . $fields['nationality'];
    if (preg_match('/\bOffer\s*:\s*([^\r\n]+)/i', $text, $match)) {
        $detail_parts[] = 'Offer: ' . clean_ocr_value($match[1]);
    }
    $fields['booking_details'] = implode('; ', $detail_parts);

    return $fields;
}

function extract_passport_document_fields($text) {
    $layout = extract_layout_fields($text);
    $value = function($patterns, $layout_keys) use ($text, $layout) {
        foreach ($layout_keys as $lk) {
            if (isset($layout[$lk]) && $layout[$lk] !== '') {
                return $layout[$lk];
            }
        }
        return document_value($text, $patterns);
    };

    $fields = [
        'number' => $value(['/Passport\s*(?:No\.?|Number)\s*[:#-]?\s*([A-Z0-9<]{5,20})/i'], ['Passport Number', 'Passport No', 'Passport No.']),
        'type' => $value(['/Passport\s*Type\s*[:#-]?\s*([^\n]+)/i', '/Type\s*[:#-]?\s*([A-Z]{1,3})\b/i'], ['Passport Type', 'Type']),
        'issuing_country' => $value(['/Issuing\s*Country\s*[:#-]?\s*([^\n]+)/i', '/Country\s*of\s*Issue\s*[:#-]?\s*([^\n]+)/i'], ['Issuing Country', 'Country of Issue', 'Issuing State']),
        'country_code' => $value(['/Country\s*Code\s*[:#-]?\s*([A-Z]{3})\b/i'], ['Country Code', 'Country Code / Code de l\'Ã©tat']),
        'full_name' => $value(['/Full\s*Name\s*[:#-]?\s*([^\n]+)/i'], ['Full Name', 'Name']),
        'surname' => $value(['/Surname\s*[:#-]?\s*([^\n]+)/i'], ['Surname', 'Surname / Nom']),
        'given_names' => $value(['/Given\s*Names?\s*[:#-]?\s*([^\n]+)/i'], ['Given Names', 'Given Name', 'Given Names / PrÃ©noms']),
        'nationality' => $value(['/Nationality\s*[:#-]?\s*([^\n]+)/i'], ['Nationality', 'NationalitÃ©']),
        'gender' => $value(['/(?:Sex|Gender)\s*[:#-]?\s*(Male|Female|M|F|X)\b/i'], ['Sex', 'Gender', 'Sexe']),
        'date_of_birth' => document_date($value(['/(?:Date\s*of\s*Birth|DOB)\s*[:#-]?\s*([^\n]+)/i'], ['Date of Birth', 'DOB', 'Date de naissance'])),
        'place_of_birth' => $value(['/Place\s*of\s*Birth\s*[:#-]?\s*([^\n]+)/i'], ['Place of Birth', 'Lieu de naissance']),
        'date_of_issue' => document_date($value(['/Date\s*of\s*Issue\s*[:#-]?\s*([^\n]+)/i', '/Issue\s*Date\s*[:#-]?\s*([^\n]+)/i'], ['Date of Issue', 'Issue Date', 'Date de dÃ©livrance'])),
        'date_of_expiry' => document_date($value(['/(?:Date\s*of\s*Expiry|Expiry\s*Date|Expiration\s*Date)\s*[:#-]?\s*([^\n]+)/i'], ['Date of Expiry', 'Expiry Date', 'Date d\'expiration'])),
        'place_of_issue' => $value(['/Place\s*of\s*Issue\s*[:#-]?\s*([^\n]+)/i'], ['Place of Issue']),
        'authority' => $value(['/Authority\s*[:#-]?\s*([^\n]+)/i'], ['Authority', 'AutoritÃ©']),
        'mrz_line1' => '', 'mrz_line2' => ''
    ];
    if (preg_match_all('/^\s*([A-Z0-9<]{30,50})\s*$/m', strtoupper($text), $mrz)) {
        $fields['mrz_line1'] = $mrz[1][0] ?? '';
        $fields['mrz_line2'] = $mrz[1][1] ?? '';
    }
    if ($fields['full_name'] === '') $fields['full_name'] = trim($fields['given_names'] . ' ' . $fields['surname']);
    return $fields;
}

function extract_visa_document_fields($text) {
    $fields = [
        'full_name' => '',
        'app_no' => '',
        'passport_no' => '',
        'visa_type' => '',
        'country' => '',
        'issue_date' => '',
        'valid_until' => '',
    ];
    if (trim((string) $text) === '') return $fields;

    // 0. Bahrain eVisa / NPRA payment receipt row (tolerates OCR table pipes/noise, numeric-only passports, and wrapped Given Names)
    $clean_receipt_text = preg_replace('/[|\[\]{}]+/', ' ', $text);
    if (preg_match('/\b(\d{6,10})\s+[A-Za-z]{3,25}\s+([A-Z]{1,3}\d{5,10}|\d{6,12})\s+([A-Za-z][A-Za-z.\'-]{1,25}(?:\s+[A-Za-z][A-Za-z.\'-]{1,25}){1,5})(?=\s+(?:BD|BHD|QAR|SAR|AED|USD|\d|\r?\n|$))/i', $clean_receipt_text, $bhm)) {
        if ($fields['app_no'] === '') $fields['app_no'] = clean_ocr_value($bhm[1]);
        if ($fields['passport_no'] === '') $fields['passport_no'] = clean_ocr_value($bhm[2]);
        if ($fields['full_name'] === '') $fields['full_name'] = clean_ocr_value($bhm[3]);
    }
    if (preg_match('/(?:Application\s+for\s+Visa\s+for\s+Bahrain|Please\s+print\s+your\s+Visa)/i', $text)) {
        if ($fields['app_no'] === '' && preg_match('/Reference\s*(?:Number|No\.?)\b[\s\S]{0,180}?\b(\d{6,10})\b/i', $clean_receipt_text, $rm)) {
            $fields['app_no'] = clean_ocr_value($rm[1]);
        }
        if ($fields['passport_no'] === '' && preg_match('/Passport\s*(?:Number|No\.?)\b[\s\S]{0,180}?\b([A-Z]{1,3}\d{5,10}|\d{6,12})\b/', $clean_receipt_text, $pm)) {
            $fields['passport_no'] = clean_ocr_value($pm[1]);
        }
        if ($fields['full_name'] === '' && $fields['passport_no'] !== '' && preg_match('/' . preg_quote($fields['passport_no'], '/') . '\s+([A-Za-z][A-Za-z.\'-]{1,25}(?:\s+[A-Za-z][A-Za-z.\'-]{1,25}){0,2})\s+([A-Za-z][A-Za-z.\'-]{1,25}(?:\s+[A-Za-z][A-Za-z.\'-]{1,25}){0,5})(?=\s+(?:BD|BHD|QAR|SAR|AED|USD|\d|Print|Exit|Note|$))/is', $clean_receipt_text, $nm_r)) {
            $family = clean_ocr_value($nm_r[1]);
            $given = clean_ocr_value(preg_replace('/\s*\r?\n\s*/', ' ', $nm_r[2]));
            $fields['full_name'] = clean_ocr_value(trim($given . ' ' . $family));
        }
        if ($fields['visa_type'] === '') {
            $fields['visa_type'] = 'Visit Visa';
        }
    }

    // 0b. VFS Global Appointment Confirmation
    if (preg_match('/VFS\.?GLOBAL|Appointment\s+Confirmation/i', $text)) {
        if ($fields['app_no'] === '' && preg_match('/Group\s+URN\s*[-:#]?\s*([A-Z]{2,5}\d{6,16}(?:\/\d+)?)/i', $text, $vm)) {
            $fields['app_no'] = strtoupper(trim($vm[1]));
        }
        if ($fields['app_no'] === '' && preg_match('/\b([A-Z]{2,5}\d{8,16}(?:\/\d+)?)\b/', $text, $vm2)) {
            $fields['app_no'] = strtoupper(trim($vm2[1]));
        }
        if ($fields['full_name'] === '' && preg_match('/Appointment\s+Details[\s\S]{0,240}?\r?\n([A-Z][A-Z .\'-]{2,55}?)\s+(?:[A-Z0-9xX*]{6,15})\s+\d{1,2}:\d{2}\s*(?:am|pm)?\s+([A-Za-z][A-Za-z \-\/]{3,45}?)(?=\s{2,}|\r?\n|$)/i', $text, $vam)) {
            $fields['full_name'] = clean_ocr_value($vam[1]);
            if ($fields['visa_type'] === '' && trim($vam[2]) !== '') {
                $fields['visa_type'] = clean_ocr_value($vam[2]);
            }
        }
        if ($fields['issue_date'] === '' && preg_match('/Appointment\s+Date\s*[:#-]?\s*(?:\r?\n\s*)?([0-9]{1,2}[\/.\-][0-9]{1,2}[\/.\-][0-9]{2,4})/i', $text, $vdm)) {
            $fields['issue_date'] = document_date($vdm[1]);
        }
        if ($fields['visa_type'] === '' && preg_match('/Visa\s+Category\s*[:#-]?\s*(?:\r?\n\s*)?([A-Za-z][A-Za-z \-\/]{3,45}(?:\r?\n\s*Visa)?)/i', $text, $vtm)) {
            $fields['visa_type'] = clean_ocr_value(preg_replace('/\s+/', ' ', $vtm[1]));
        }
    }

    // 1. Passenger / Applicant full name
    if ($fields['full_name'] === '' && preg_match('/(?:Allowed\s+to\s+enter(?:\s+U\.?A\.?E\.?)?\s+to\s*[:\-]?[\s\S]{0,200}?)?(?:English|Full)\s*Name\s*[:#-]?([\s\S]{1,600}?)(?=(?:\r?\n|\s)\s*(?:Arabic\s+Name|Nationality|Place\s+of\s+Birth|Date\s+of\s+Birth|Birth\s+Date|Passport\s*(?:No|Number|Type)|Profession|Sponsor|Company|U\.?\s*I\.?\s*D\.?|Valid\s*Until|Date\s+of\s+Issue|Entry\s+Permit|Note)\b|\z)/iu', $text, $m)) {
        $block = $m[0];
        $block = preg_replace('/Allowed\s+to\s+enter(?:\s+U\.?A\.?E\.?)?\s+to\s*[:\-]?/i', "\n", $block);
        $block = preg_replace('/(?:English|Full)\s*Name\s*[:#-]?/i', "\n", $block);
        $name_parts = [];
        foreach (preg_split('/\r?\n/', $block) as $line) {
            $latin = preg_replace('/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]+/u', ' ', (string) $line);
            $latin = preg_replace('/\s*[:\-]+\s*$/', '', trim($latin));
            $latin = preg_replace('/^\s*[:\-]+\s*/', '', $latin);
            $latin = clean_ocr_value($latin);
            if ($latin !== '' && preg_match('/[A-Za-z]{2,}/', $latin)) {
                $name_parts[] = $latin;
            }
        }
        $cand = preg_replace('/^(?:Mstr|Mr|Ms|Mrs|Miss|Mses)\.?\s+/i', '', trim(implode(' ', $name_parts)));
        $cand = clean_ocr_value($cand);
        if ($cand !== '' && !preg_match('/[*0-9]/', $cand) && !preg_match('/\b(?:Information|Host|Sponsor|Created|Nationality|Phone|Email|Passport|File|Visa\s*type|Issue\s*date|Valid\s*until|Permit\s*no|Supplier|Selling\s*price|Service\s*fee|Arabic\s*Name|Sponsor\s*Name|Visa\s*Number)\b/i', $cand)) {
            $fields['full_name'] = $cand;
        }
    }
    if ($fields['full_name'] === '' && preg_match('/Applicant[ \t]+Information[\s\S]{0,220}?\bName\b[ \t]*[:;#|>\-]*[ \t]*([A-Z][A-Z \t.\'-]{3,90}?)(?=[ \t]*(?:[:|\x{0600}-\x{06FF}\r\n]|$))/iu', $text, $m)) {
        $cand = clean_ocr_value($m[1]);
        if ($cand !== '' && !preg_match('/^(?:Information|Host|Sponsor|Created|Nationality|Phone|Email|Passport|File)\b/i', $cand)) {
            $fields['full_name'] = $cand;
        }
    }
    if ($fields['full_name'] === '' && preg_match('/(?:English|Full)[ \t]*Name[ \t]*[:#-]?[ \t]*(?:\r?\n[ \t]*)?(?:Mr|Mrs|Ms|Miss|Mstr)\.?\s+([A-Z]{2,}(?:[ \t]+[A-Z]{2,}){1,6})/u', $text, $m)) {
        $fields['full_name'] = clean_ocr_value($m[1]);
    }
    if ($fields['full_name'] === '' && preg_match('/\b(?:Mr|Mrs|Ms|Miss|Mstr)\.?\s+([A-Z]{2,}(?:[ \t]+[A-Z]{2,}){1,6})(?=[ \t]*(?:[\x{0600}-\x{06FF}:|\r\n]|$))/u', $text, $m)) {
        if (!preg_match('/\b(?:UAE|DUBAI|SHARJAH|MAXIMUM|STAY|DAYS)\b/i', $m[1])) {
            $fields['full_name'] = clean_ocr_value($m[1]);
        }
    }
    if ($fields['full_name'] === '') {
        $fields['full_name'] = document_value($text, [
            '/\n\s*((?:Mr|Mrs|Ms|Miss|Mstr)\.?\s+[A-Za-z][A-Za-z .\'-]+?)[ \t]*(?=\r?\n\s*Full\s*Name:|[\x{0600}-\x{06FF}])/iu',
            '/(?:English|Full)[ \t]*Name[ \t]*[:#-]?[ \t]*((?:(?:Mr|Mrs|Ms|Miss|Mstr)\.?\s+)?[A-Za-z][A-Za-z .\'-]{1,79}?)(?=[ \t]*(?:[\x{0600}-\x{06FF}:|\r\n]|$))/iu',
        ]);
        if ($fields['full_name'] !== '' && preg_match('/^(?:Arabic|English|Full|Sponsor|Applicant|Passenger|Host|Father|Mother|Middle|Given|Family|Last|First)\s+Name$/i', trim($fields['full_name']))) {
            $fields['full_name'] = '';
        }
    }
    if ($fields['full_name'] === '' && preg_match_all('/(?:^|[^\p{L}])([A-Z][A-Za-z .\'-]{2,60}?)[ \t]+Name[ \t]*$/imu', $text, $nm_all)) {
        foreach ($nm_all[1] as $raw_cand) {
            $cand = clean_ocr_value($raw_cand);
            if ($cand !== '' && !preg_match('/^(?:Sponsor|Arabic|English|Full|First|Last|Middle|Given|Applicant|Passenger|Host|Charge|Company|User|File|Hotel|Room|Guest|Bank|Account)\b/i', $cand)) {
                $fields['full_name'] = $cand;
                break;
            }
        }
    }
    if ($fields['full_name'] === '' && preg_match('/(?:^|\n)[ \t]*(?:Applicant[ \t]+)?(?:Name|Na[mn]e|Narne|Nave)[ \t]*[:;#|>.\-]*[ \t]*([A-Z]{2,}(?:[ \t]+[A-Z]{2,}){1,9})(?=[ \t]+(?:[a-z0-9\x{0600}-\x{06FF}:;|*\[\]]|[^\x20-\x7E])|[ \t]*[:;|\r\n]|$)/mu', $text, $m)) {
        $cand = clean_ocr_value($m[1]);
        if ($cand !== '' && !preg_match('/^(?:Information|Host|Sponsor|Created|Charge|Total|Unit|Quantity)\b/i', $cand)) {
            $fields['full_name'] = $cand;
        }
    }
    if ($fields['full_name'] === '' && preg_match('/(?:^|\n)[ \t]*(?:(?:Name|Na[mn]e|Narne|Nave)[ \t]*[:;#|>.\-]*[ \t]*)?([A-Z]{2,}(?:[ \t]+[A-Z]{2,}){1,9})(?=[ \t]+[^A-Z\r\n]|[ \t]*\r?\n)[^\r\n]*\r?\n[^\r\n]{0,12}\bNationality\b/mu', $text, $m)) {
        $cand = clean_ocr_value($m[1]);
        if ($cand !== '' && !preg_match('/^(?:Applicant\s+Information|Information|Host|Sponsor|Created)\b/i', $cand)) {
            $fields['full_name'] = $cand;
        }
    }
    if ($fields['full_name'] === '' && preg_match_all('/\b(?:Name|Na[mn]e|Narne|Nave)[ \t]*[:;#|>.\-\s]+[ \t]*([A-Z]{2,}(?:[ \t]+[A-Z]{2,}){1,12})/mu', $text, $nm_loose)) {
        foreach ($nm_loose[1] as $raw_cand) {
            $cand = clean_ocr_value($raw_cand);
            if ($cand !== '' && !preg_match('/^(?:Information|Host|Sponsor|Created|Charge|Total|Unit|Quantity|Transaction|Application|Payment|IBAN|Nationality|Phone|Email|Passport|File|Issuance)\b/i', $cand)) {
                $fields['full_name'] = $cand;
                break;
            }
        }
    }
    if ($fields['full_name'] === '' && preg_match('/(?:Name|N[ae][mn][eo]|Narne)?[ \t]*[:;#|>.\-]*[ \t]*([A-Z]{2,}(?:[ \t]+[A-Z]{2,}){1,9})[^\r\n]*\r?\n[ \t]*(?:Nationality\s*[:;#|>.\-]?\s*)?(?:YEMEN|INDIA|PAKISTAN|BANGLADESH|EGYPT|PHILIPPINES|NEPAL|SUDAN|SYRIA|JORDAN|MOROCCO|TUNISIA|ALGERIA|TURKEY|INDONESIA|ETHIOPIA|KENYA|UGANDA|NIGERIA|SRI\s+LANKA|UNITED\s+ARAB\s+EMIRATES|SAUDI\s+ARAB\s+EMIRATES|SAUDI\s+ARABIA|QATAR|OMAN|BAHRAIN|KUWAIT)\b/mu', $text, $m)) {
        $cand = clean_ocr_value($m[1]);
        if ($cand !== '' && !preg_match('/\b(?:FEDERAL|AUTHORITY|GENERAL|DIRECTORATE|MINISTRY|INTERIOR|KINGDOM|GDRFA|RECEIPT|INVOICE|APPLICATION|APPLICANT|INFORMATION|HOST|CHARGE|ISSUANCE|TOTAL|ENTRY|PERMIT|VISA|NATIONALITY|PASSPORT)\b/i', $cand)) {
            $fields['full_name'] = $cand;
        }
    }
    if ($fields['full_name'] === '' && preg_match('/^[ \t]*Name[ \t]*[:;#|>.\-]?[ \t]*\r?\n[ \t]*([A-Z][A-Z .\'-]{2,79}?)(?=[ \t]*(?:[\x{0600}-\x{06FF}\r\n]|$))/mu', $text, $m)) {
        $cand = clean_ocr_value($m[1]);
        if ($cand !== '' && !preg_match('/\b(?:Information|Host|Sponsor|Created|Nationality|Phone|Email|Passport|File)\b/i', $cand)) {
            $fields['full_name'] = $cand;
        }
    }
    if ($fields['full_name'] === '' && preg_match('/(?:^|\n)[ \t]*([^\r\n]+?)[ \t]*\r?\n[ \t]*Nationality[ \t]*[:;#|>.\-]?[ \t]*[A-Za-z]/iu', $text, $m)) {
        $latin = preg_replace('/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]+/u', ' ', $m[1]);
        $cand = clean_ocr_value($latin);
        if ($cand !== '' && preg_match('/^[A-Za-z][A-Za-z .\'-]{1,79}$/', $cand) && !preg_match('/\b(?:FEDERAL|AUTHORITY|GENERAL|DIRECTORATE|MINISTRY|INTERIOR|KINGDOM|GDRFA|RECEIPT|INVOICE|APPLICATION|APPLICANT|INFORMATION|HOST|CHARGE|ISSUANCE|TOTAL|ENTRY|PERMIT|VISA|NATIONALITY|PASSPORT|DETAILS|SCAN|VALIDATE|HAYYA|DOORWAY)\b/i', $cand)) {
            $fields['full_name'] = $cand;
        }
    }
    if ($fields['full_name'] === '' && preg_match_all('/^[ \t]*([A-Z]{2,}(?:[ \t]+[A-Z]{2,}){2,11})[ \t]*$/mu', $text, $nm_caps)) {
        foreach ($nm_caps[1] as $raw_cand) {
            $cand = clean_ocr_value($raw_cand);
            if ($cand !== '' && !preg_match('/\b(?:FEDERAL|AUTHORITY|GENERAL|DIRECTORATE|MINISTRY|INTERIOR|KINGDOM|BAHRAIN|UNITED|ARAB|EMIRATES|GDRFA|RECEIPT|INVOICE|APPLICATION|APPLICANT|INFORMATION|HOST|CHARGE|ISSUANCE|TOTAL|ENTRY|PERMIT|VISA|NATIONALITY|PASSPORT|VALID|ONLY|SCAN|STATUS|TAX|DUBAI)\b/i', $cand)) {
                $fields['full_name'] = $cand;
                break;
            }
        }
    }
    if ($fields['full_name'] === '' && preg_match('/^English[ \t]*Name[ \t]*$/mi', $text)
        && preg_match_all('/^([A-Z]{2,}(?:[ \t]+[A-Z]{2,}){1,6})[ \t]*$/m', $text, $nm)) {
        foreach ($nm[1] as $cand) {
            if (!preg_match('/\b(?:KINGDOM|BAHRAIN|MINISTRY|INTERIOR|NATIONALITY|PASSPORTS|RESIDENCE|AFFAIRS|TRANSFERABLE|WORK|VISA|ENTRY|DATE|ONLY|VALID)\b/i', $cand)) {
                $fields['full_name'] = clean_ocr_value($cand);
                break;
            }
        }
    }
    if ($fields['full_name'] === '' && preg_match('/^[0-9A-Z]<[A-Z]{3}([A-Z<]{4,40})<*$/m', strtoupper($text), $mrzm)) {
        $mrz_parts = explode('<<', $mrzm[1], 2);
        $surname = trim(str_replace('<', ' ', $mrz_parts[0] ?? ''));
        $given = trim(str_replace('<', ' ', $mrz_parts[1] ?? ''));
        $mrz_name = trim($given . ' ' . $surname);
        if ($mrz_name !== '') {
            $fields['full_name'] = $mrz_name;
        }
    }
    if ($fields['full_name'] !== '') {
        $fields['full_name'] = clean_ocr_value(preg_replace('/^(?:Mstr|Mr|Mrs|Ms|Miss)\.?\s+/i', '', $fields['full_name']));
    }

    // 2. Entry permit / Visa / Application no.
    if ($fields['app_no'] === '') {
        $fields['app_no'] = document_value($text, [
            '/Entry[ \t]*Permit[ \t]*No\.?[ \t]*[:#-]?[ \t]*(?:\r?\n[ \t]*)?(?=[A-Z0-9\/.-]*\d)([A-Z0-9][A-Z0-9\/.-]{3,35})/i',
            '/Visa[ \t]*(?:Number|No\.?)[ \t]*[:#-]?[ \t]*(?:\r?\n[ \t]*)?(?=[A-Z0-9\/.-]*\d)([A-Z0-9][A-Z0-9\/.-]{3,35})/i',
            '/\b(?=[A-Z0-9\/-]*\d)([A-Z0-9][A-Z0-9\/-]{5,24})[ \t]+Visa[ \t]*(?:Number|No\.?)\b/i',
        ]);
    }
    if ($fields['app_no'] === '' && preg_match('/\b(\d{2,4}\/\d{4}\/\d{6,10})\b/', $text, $m)) {
        $fields['app_no'] = clean_ocr_value($m[1]);
    }
    if ($fields['app_no'] === '' && preg_match('/(?:Application|App[il1]icat[io]n|Aep[il]icaton)[ \t]*(?:Num[bh]er|No\.?)[ \t]*[:\]|#>-]*[ \t]*(?:\r?\n[ \t]*)?(?=[Â£â‚¬A-Z0-9 ]*\d{6})([Â£â‚¬]?[A-Z]?[ \t]*\d{6,18})\b/iu', $text, $m)) {
        $fields['app_no'] = clean_ocr_value(preg_replace('/\s+/', '', str_replace(['Â£', 'â‚¬'], 'E', $m[1])));
    }
    if ($fields['app_no'] === '' && preg_match('/(?:^|\s)(?=[Â£â‚¬A-Z0-9]*\d{6})([Â£â‚¬]?[A-Z]?\d{6,18})[ \t]*(?:\r?\n[ \t]*)?(?:Application|App[il1]icat[io]n)[ \t]*(?:Num[bh]er|No\.?)\b/imu', $text, $m)) {
        $fields['app_no'] = clean_ocr_value(str_replace(['Â£', 'â‚¬'], 'E', $m[1]));
    }
    if ($fields['app_no'] === '' && preg_match('/(?:KSA|Entry\s*Visa|VIS[A\/y]*|Application\s*Num[bh]er)\b[\s\S]{0,220}?(?<![A-Z0-9])([Â£â‚¬EFB]?\s*\d{8,12})(?![A-Z0-9])/iu', $text, $m)) {
        $norm_app = preg_replace('/\s+/', '', $m[1]);
        $fields['app_no'] = clean_ocr_value(preg_match('/^[Â£â‚¬]?\d+$/u', $norm_app) ? ('E' . ltrim($norm_app, 'Â£â‚¬')) : $norm_app);
    }
    if ($fields['app_no'] === '' && preg_match('/(?:KSA|Saudi|Entry\s*Visa)/i', $text) && preg_match('/(?<![A-Z0-9])([Â£â‚¬A-Z]?\s*\d{8,12})(?![A-Z0-9])/iu', $text, $m)) {
        $norm_app = strtoupper(preg_replace('/\s+/', '', str_replace(['Â£', 'â‚¬'], 'E', $m[1])));
        $fields['app_no'] = preg_match('/^\d+$/', $norm_app) ? ('E' . $norm_app) : $norm_app;
    }
    if ($fields['app_no'] === '' && preg_match('/(?:gov\.ae|g[eÃ©]r[tf]ad|2040)\D+(\d{12,16})\b/iu', $text, $m)) {
        $fields['app_no'] = clean_ocr_value($m[1]);
    }
    if ($fields['app_no'] === '' && preg_match('/(?:e-?Receipt|Entry[ \t]*Permit|GDRFA|Dubai)/i', $text) && preg_match('/\b(2(?:\s?\d){12,15})\b/', $text, $m)) {
        $fields['app_no'] = preg_replace('/\s+/', '', $m[1]);
    }

    // 3. Passport no.
    if ($fields['passport_no'] === '') {
        $fields['passport_no'] = document_value($text, [
            '/Passport[ \t]*(?:No\.?|Number)[ \t]*:[ \t]*[A-Za-z]+[ \t]*\/[ \t]*([A-Z0-9-]+)/i',
            '/\b([A-Z]{1,3}\d{5,10})[ \t]*,?[ \t]+Passport[ \t]*(?:No\.?|Number)\b/i',
            '/\b(?:Passport|Passp[o0]rt|Pa[cs]+p[o0a]rt|Pancot|P[ae]ssport)(?:[ \t]*(?:No\.?|Number))?[ \t]*[:;#|>.\-]*[ \t]*(?:\r?\n[ \t]*)?([A-Z0-9-]{6,12})\b/i',
        ]);
    }
    if ($fields['passport_no'] === '' && preg_match('/^([A-Z]{1,3}\d{6,9})[0-9<][A-Z]{3}\d{6}/m', strtoupper($text), $mrzp)) {
        $fields['passport_no'] = $mrzp[1];
    }
    if ($fields['passport_no'] !== '' && !preg_match('/\d{4,}/', $fields['passport_no'])) {
        $fields['passport_no'] = '';
    }
    if ($fields['passport_no'] === '' && preg_match('/^\s*(?:Passport|Passp[o0]rt|Pa[cs]+p[o0a]rt|Pancot|P[ae]ssport)\b[^\r\n]*$/mi', $text, $pl)
        && preg_match_all('/\b([A-Z0-9]{6,12})\b/', strtoupper($pl[0]), $pm)) {
        foreach ($pm[1] as $tok) {
            if (preg_match('/\d{5,}/', $tok)) {
                $fields['passport_no'] = $tok;
                break;
            }
        }
    }
    if ($fields['passport_no'] === '' && preg_match('/(?:e-?Receipt|Entry[ \t]*Permit|GDRFA|gdrfad|2040)/i', $text)) {
        if (preg_match('/(?<![A-Z0-9])([A-Z]{1,3}\s*\d{6,9})(?![A-Z0-9])/', $text, $pm_uae)) {
            $fields['passport_no'] = preg_replace('/\s+/', '', $pm_uae[1]);
        } elseif (preg_match('/\bEmail\b[\s\S]{0,180}?\b([A-Z0-9]{7,10})\b[\s\S]{0,80}?\bFile\s*No/i', $text, $pm_win) && preg_match('/\d{4,}/', $pm_win[1])) {
            $fields['passport_no'] = strtoupper($pm_win[1]);
        }
    }
    if ($fields['passport_no'] === '' && preg_match('/\bKSA\b|Saudi/i', $text) && preg_match('/(?<![A-Z0-9])([A-Z]{1,3}\d{6,8})(?![A-Z0-9])/', $text, $pm_ksa)) {
        if ($pm_ksa[1] !== $fields['app_no']) {
            $fields['passport_no'] = $pm_ksa[1];
        }
    }
    // Stacked PDF column fallback (e.g., Bahrain Visit Visa without -layout horizontal alignment)
    if ($fields['full_name'] !== '' && ($fields['passport_no'] === '' || $fields['app_no'] === '')) {
        if (preg_match('/' . preg_quote($fields['full_name'], '/') . '\s*(?:\r?\n\s*([^\r\n]+)){1,6}/', $text, $blk)
            && preg_match_all('/^\s*([A-Z]{1,3}\d{5,10}|\d{6,10})\s*$/m', $blk[0], $nums)) {
            $nlist = $nums[1];
            if ($fields['passport_no'] === '' && isset($nlist[0])) $fields['passport_no'] = $nlist[0];
            if ($fields['app_no'] === '' && count($nlist) >= 3) $fields['app_no'] = $nlist[2];
            elseif ($fields['app_no'] === '' && count($nlist) >= 2) $fields['app_no'] = $nlist[1];
        }
    }

    // 4. Visa type
    if (preg_match('/^([A-Za-z][A-Za-z \t\/-]{2,50}?)[ \t]+Visa[ \t]*Type[ \t]*$/mi', $text, $m)) {
        $fields['visa_type'] = clean_ocr_value($m[1]);
    }
    if ($fields['visa_type'] === '' && preg_match('/([A-Za-z][A-Za-z ]{1,35}?)\s*[-â€“\x{2010}-\x{2015}]\s*(?:[\x{0600}-\x{06FF}\s]+)?\bType[ \t]+Of[ \t]+Visa\b/iu', $text, $m)) {
        $cand = clean_ocr_value($m[1]);
        if (!preg_match('/^(?:Pakistan|India|Bangladesh|Nepal|Egypt|Indonesia|Philippines|Sudan|Yemen|Syria|Jordan|Morocco|Tunisia|Algeria|Turkey|Turkmenistan)$/i', $cand)) {
            $fields['visa_type'] = $cand;
        }
    }
    if ($fields['visa_type'] === '' && preg_match('/\bType[ \t]+Of[ \t]+Visa\b([\s\S]{0,220})/i', $text, $tvw)
        && preg_match('/\b(Umrah|Hajj|Tourism|Tourist|Visit|Family[ \t]*Visit|Business|Work|Employment|Transit|Residence|Personal[ \t]*Visit)\s*[-â€“]/i', $tvw[1], $m)) {
        $fields['visa_type'] = clean_ocr_value($m[1]);
    }
    if ($fields['visa_type'] === '' && preg_match('/\b(Tourism\s*[-–—~.]\s*(?:Single|Multiple|Multi)\s*[-–—~.]\s*\d+\s*Days?)\b/i', $text, $m)) {
        $fields['visa_type'] = clean_ocr_value(preg_replace('/\s*[-–—~.]\s*/', ' - ', $m[1]));
    }
    if ($fields['visa_type'] === '') {
        $fields['visa_type'] = document_value($text, [
            '/Visa[ \t]*(?:Category|Type)[ \t]*[:#-][ \t]*([^\r\n\x{0600}-\x{06FF}]+)/iu',
            '/Type[ \t]*of[ \t]*Visa[ \t]*[:#-][ \t]*([^\r\n\x{0600}-\x{06FF}]+)/iu',
            '/(Tourism[ \t]*-[ \t]*(?:Single|Multi)[^\r\n\x{0600}-\x{06FF}]*)/iu',
            '/\b((?:New[ \t]+)?(?:GCC[ \t]+)?Entry[ \t]+Permit(?![ \t]*No\b)(?:[ \t]*-[ \t]*(?:Resident|Tourist|Visit|[A-Za-z]+))?)/i',
            '/\b((?:Tourist|Visit|Business|Transit|Work|Residence|Family)[ \t]+Visa(?:[ \t]*\([^)\r\n]+\)(?:[ \t]*-[ \t]*[^\r\n]+)?)?)\b/i',
            '/^Category[ \t]*:[ \t]*([^\r\n\x{0600}-\x{06FF}]+)/imu',
        ]);
    }
    if ($fields['visa_type'] === '' && preg_match('/\b(Tourism\s+Visit|Family\s+Visit|Personal\s+Visit|Business\s+Visit)\b/i', $text, $tvm)) {
        $fields['visa_type'] = clean_ocr_value($tvm[1]);
    }
    if ($fields['visa_type'] === '' && preg_match('/\bMinistry\s+of\s+Hajj\s+and\s+Umrah\b/i', $text)) {
        $fields['visa_type'] = 'Umrah';
    }
    if ($fields['visa_type'] === '' && preg_match('/زيارة\s*سياحة/u', $text)) {
        $fields['visa_type'] = 'Tourism Visit';
    }
    if ($fields['visa_type'] === '' && preg_match('/\bKSA\b/i', $text) && preg_match('/(?<![A-Z0-9])E\d{8,10}(?![A-Z0-9])/i', $text)) {
        $fields['visa_type'] = 'Entry Visa';
    }

    // 5. Destination country
    if (preg_match('/\b(?:KSA|Saudi\s*Mission|Saudi\s*Digital\s*Embassy|Saudi\s*Embassy|Kingdom\s*of\s*Saudi\s*Arabia|Saudi\s*Arabia)\b|Place\s*of\s*issue[\s\S]{0,60}?Saudi|Application\s*No\.?[\s\S]{0,60}?\bE8\d{7,9}\b|Ø§Ù„Ø³Ø¹ÙˆØ¯ÙŠØ©/iu', $text)) {
        $fields['country'] = 'Saudi Arabia';
    } elseif (preg_match('/(?:Kingdom\s*of\s*)?Bahrain|B\s*a\s*h\s*r\s*a\s*i\s*n|\bBD\.?\s*\d+(?:\.\d+)?\b|Ø§Ù„Ø¨Ø­Ø±ÙŠÙ†/iu', $text)) {
        $fields['country'] = 'Bahrain';
    } elseif (preg_match('/\b(?:U\.?\s*A\.?\s*E\.?|United\s*Arab\s*Emirates|GDRFA|GOR\s*FA|gdrfad|g[eÃ©]r[tf]ad|Dubai|Abu\s*Dhabi|Sharjah|DXB|Smart\s*Gates|alameen|8005111)\b|20\d\/\d{4}\/\d+/iu', $text)) {
        $fields['country'] = 'United Arab Emirates';
    } elseif (preg_match('/\b(?:Qatar|Hayya(?:\s+E-Visa)?|hayya\.qa)\b|قطر/iu', $text)) {
        $fields['country'] = 'Qatar';
    } else {
        $fields['country'] = document_value($text, ['/\b(?:Destination\s*)?Country\s*[:#-]\s*([A-Za-z ]{2,40})/i']);
    }

    // 6. Issue date / Application date / Payment date
    $issue_raw = document_value($text, [
        '/Visa[ \t]*Issue[ \t]*Date[ \t]*[:#-]?[ \t]*(?:\r?\n[ \t]*)?([0-9.\/-]+)/i',
        '/(?:Date[ \t]+of[ \t]+Issue|Issue[ \t]*Date)[ \t]*[:#-]?[ \t]*(?:\r?\n[ \t]*)?([0-9.\/-]+)/i',
        '/\b(\d{1,2}[\/.-]\d{1,2}[\/.-]\d{4}|\d{4}[\/.-]\d{1,2}[\/.-]\d{1,2})[ \t]+Date[ \t]+of[ \t]+Issue\b/i',
        '/Date[ \t]*&[ \t]*Place[ \t]*Of[ \t]*Issue[ \t]*:[ \t]*([0-9.\/-]+)/i',
        '/(?:Application|Applicat[io]n)[ \t]*Date[ \t]*[:#-]?[ \t]*(?:\r?\n[ \t]*)?(\d{4}[\/.-]\d{1,2}[\/.-]\d{1,2}|\d{1,2}[\/.-]\d{1,2}[\/.-]\d{4})/i',
        '/(?:Receipt|Payment)[ \t]*(?:Date|[DOQ][au]te?)[ \t]*[:;#|>.\-(]*[ \t]*(\d{1,2}[\s.-]*[A-Za-z]{3,9}[\s.-]*\d{2,4}|\d{1,2}[\/.-]\d{1,2}[\/.-]\d{2,4}|\d{4}[\/.-]\d{1,2}[\/.-]\d{1,2})/i',
    ]);
    if ($issue_raw === '' && preg_match('/\bKSA\b|Saudi/i', $text) && preg_match('/\b(20\d{2}\/\d{1,2}\/\d{1,2})\b/', $text, $km)) {
        $issue_raw = $km[1];
    }
    if ($issue_raw !== '') {
        $issue_raw = preg_replace('/\s*-\s*/', '-', $issue_raw);
        $fields['issue_date'] = document_date($issue_raw);
    }

    // 7. Valid until (explicit visa validity / expiry, excluding passport expiry lines)
    $valid_raw = document_value($text, [
        '/Valid[ \t]*(?:Until|To)[ \t]*[:#-]?[ \t]*(?:\r?\n[ \t]*)?([0-9.\/-]+)/i',
        '/\b(\d{1,2}[\/.-]\d{1,2}[\/.-]\d{4}|\d{4}[\/.-]\d{1,2}[\/.-]\d{1,2})[ \t]+Valid[ \t]+(?:Until|To)\b/i',
        '/(\d{1,2}[-\/.]\d{1,2}[-\/.]\d{4})[ \t]*:[ \t]*Until[ \t]+Valid/i',
        '/Last[ \t]+(?:Entry[ \t]+Date|Date[ \t]+of[ \t]+Entry)[ \t]*[:#-]?[ \t]*([0-9.\/-]+)/i',
        '/Enter[ \t]+Before[ \t]*[:#-]?[ \t]*([0-9.\/-]+)/i',
        '/Visa[ \t]*Expiry[ \t]*(?:Date)?[ \t]*[:#-]?[ \t]*([0-9.\/-]+)/i',
    ]);
    if ($valid_raw === '' && !preg_match('/\bPassport\s*(?:Number|No\.?|Type|Expiry)\b/i', $text)) {
        $valid_raw = document_value($text, ['/(?:Date\s*of\s*)?Expiry\s*(?:Date)?\s*[:#-]?\s*([0-9.\/-]+)/i']);
    }
    if ($valid_raw === '' && preg_match('/^Visa[ \t]*Expiry[ \t]*Date[ \t]*$/mi', $text)
        && preg_match_all('/\b(\d{1,2}\/\d{1,2}\/\d{4})\b/', $text, $dm)) {
        foreach ($dm[1] as $dstr) {
            $iso = document_date($dstr);
            if ($iso !== '' && ($fields['issue_date'] === '' || $iso > $fields['issue_date'])) {
                $valid_raw = $dstr;
                break;
            }
        }
    }
    if ($valid_raw !== '') {
        $fields['valid_until'] = document_date($valid_raw);
    }
    if ($fields['valid_until'] === '' && $fields['issue_date'] !== '') {
        if (preg_match('/\b(?:Multiple|Single)\s*[-–]\s*(\d{1,3})\s*Days?\b/i', $text, $dm_days)
            || preg_match('/\b(\d{1,3})\s*Days?\b[^\r\n]{0,40}?\bNumber\s+of\s+Entries\b/i', $text, $dm_days)
            || preg_match('/\bDuration\s+of\s+Stay\s*[:#-]\s*(\d{1,3})\s*Days?\b/i', $text, $dm_days)) {
            $days = (int) $dm_days[1];
            if ($days >= 1 && $days <= 730) {
                $ts = strtotime($fields['issue_date'] . ' +' . $days . ' days');
                if ($ts) {
                    $fields['valid_until'] = date('Y-m-d', $ts);
                }
            }
        }
    }

    return $fields;
}

function extract_insurance_document_fields($text) {
    $text = str_replace(["\xc2\xa0", "\xc2\xad"], [' ', '-'], (string) $text);
    $layout = extract_layout_fields($text);
    $value = function($patterns) use ($text) { return document_value($text, $patterns); };
    $start = document_date($value([
        '/Coverage\s*(?:Start|From)\s*(?:Date)?\s*[:#-]?\s*([^\n]+)/i',
        '/Policy\s*Start\s*[:#-]?\s*([^\n]+)/i',
        '/Travel\s*Date\s*[:#-]?\s*([^\r\n]+)/i',
        '/Inception\s*Date\s*[:#-]?\s*([0-9]{1,2}[\/.\-][0-9]{1,2}[\/.\-][0-9]{2,4}|[0-9]{4}[\/.\-][0-9]{1,2}[\/.\-][0-9]{1,2})/i',
    ]));
    $end = document_date($value([
        '/Coverage\s*(?:End|To)\s*(?:Date)?\s*[:#-]?\s*([^\n]+)/i',
        '/Policy\s*End\s*[:#-]?\s*([^\n]+)/i',
        '/Expiry\s*Date\s*[:#-]?\s*([0-9]{1,2}[\/.\-][0-9]{1,2}[\/.\-][0-9]{2,4}|[0-9]{4}[\/.\-][0-9]{1,2}[\/.\-][0-9]{1,2})/i',
    ]));
    if (($start === '' || $end === '') && preg_match('/\bFrom\s+([0-9]{1,2}[\/.\-][A-Za-z0-9]{2,9}[\/.\-][0-9]{2,4})[^\r\n]*\r?\n\s*To\s+([0-9]{1,2}[\/.\-][A-Za-z0-9]{2,9}[\/.\-][0-9]{2,4})\b/i', $text, $ftm2)) {
        if ($start === '') $start = document_date($ftm2[1]);
        if ($end === '') $end = document_date($ftm2[2]);
    }
    if (($start === '' || $end === '') && preg_match('/Cover\s*Dates?\s*[:#-]\s*([0-9]{1,2}[\/.\-][0-9]{1,2}[\/.\-][0-9]{2,4})\s*-\s*([0-9]{1,2}[\/.\-][0-9]{1,2}[\/.\-][0-9]{2,4})/i', $text, $cdm)) {
        if ($start === '') $start = document_date($cdm[1]);
        if ($end === '') $end = document_date($cdm[2]);
    }
    if (($start === '' || $end === '') && preg_match('/\bFROM\b[\s\S]{0,200}?\b([0-9]{1,2}[\/.\-][0-9]{1,2}[\/.\-][0-9]{4})\s*[|]?\s*([0-9]{1,2}[\/.\-][0-9]{1,2}[\/.\-][0-9]{4})\b/i', $text, $ftm)) {
        if ($start === '') $start = document_date($ftm[1]);
        if ($end === '') $end = document_date($ftm[2]);
    }
    if ($start === '' && !empty($layout['from'])) $start = document_date($layout['from']);
    if ($end === '' && !empty($layout['to'])) $end = document_date($layout['to']);

    $issue_date = document_date($value([
        '/(?:Policy\s*|Issuing\s*)?Issu(?:e|ing)\s*Date\s*[:#-.]?\s*([0-9]{1,2}[\/.\-][0-9]{1,2}[\/.\-][0-9]{2,4}|[0-9]{4}[\/.\-][0-9]{1,2}[\/.\-][0-9]{1,2}|[0-9]{1,2}\s+[A-Za-z]{3,9}\s+[0-9]{2,4})/i',
        '/(?:Policy\s*|Issuing\s*)?Issu(?:e|ing)\s*Date[^\r\n]*\r?\n\s*([0-9]{1,2}[\/.\-][0-9]{1,2}[\/.\-][0-9]{2,4}|[0-9]{4}[\/.\-][0-9]{1,2}[\/.\-][0-9]{1,2})/i',
        '/(?:sue\s*D[ao]te|Issue\s*D[ao]te)[.:\s]*\r?\n\s*([0-9]{1,2}[\/.\-][0-9]{1,2}[\/.\-][0-9]{2,4})/i',
        '/\bDate\s*:\s*([0-9]{1,2}[\/.\-][0-9]{1,2}[\/.\-][0-9]{2,4})/i'
    ]));

    if ($start === '' && $issue_date !== '' && preg_match('/\b(?:ONE\s+MONTH|1\s+MONTH|DAYS|YEAR)\b/i', $text)) {
        $start = $issue_date;
    }
    if ($end === '' && $start !== '') {
        if (preg_match('/\b(?:ONE\s+MONTH|1\s+MONTH)\b/i', $text)) {
            $end = date('Y-m-d', strtotime($start . ' +1 month'));
        } elseif (preg_match('/\b(?:ONE\s+YEAR|1\s+YEAR|12\s+MONTHS)\b/i', $text)) {
            $end = date('Y-m-d', strtotime($start . ' +1 year'));
        } elseif (preg_match('/Duration\s*[:#-]?\s*\r?\n?\s*(\d+)\s*Days?/i', $text, $durm)) {
            $end = date('Y-m-d', strtotime($start . ' +' . intval($durm[1]) . ' days'));
        }
    }

    $days = (int) $value(['/Number\s*of\s*Days\s*[:#-]?\s*(\d+)/i', '/Duration\s*[:#-]?\s*(\d+)\s*Days/i']);
    if (!$days && $start && $end) $days = max(0, (int) ((strtotime($end) - strtotime($start)) / 86400) + 1);

    $insured_name = $value([
        '/Insured\s+Person(?:\s+Name)?\s*[:#-]?\s*([^\r\n]+)/i',
        '/Insured\s+Name\s*[:#-]?\s*([^\r\n]+)/i',
        '/Name\s*of\s*Insured\s*[:#-]?\s*([^\r\n]+)/i',
        '/Insured\s*[:#-]\s*([^\r\n]+?)(?=\s+(?:Policy|Issue|Date|Cover|Email|Mobile)\b|\s{2,}|$)/i',
        '/Policy\s*holder(?:\s*Name)?\s*[:#-]\s*([^\r\n]+)/i',
        '/Full\s*Name\s*[:#-]\s*([^\r\n]+)/i'
    ]);
    if ($insured_name === '' && preg_match('/Traveler\s+Details[\s\S]{0,120}?\b1\.?\s+([A-Z][A-Z .\'-]{2,50}?)(?=\s+(?:Adult|Child|Infant)\b|\r?\n|$)/i', $text, $tdm)) {
        $insured_name = clean_ocr_value($tdm[1]);
    }
    if ($insured_name === '' && preg_match('/(?:INSURED\s+MEMBER\s*(?:&|AND)\s*DEPENDENTS|POLICYHOLDER\s+INFORMATION)[^\r\n]*\r?\n\s*([A-Z]{2,}(?:[ \t\r\n]+[A-Z]{2,}){1,7})(?=\s*\r?\n\s*Civil\s*ID)/i', $text, $qic_nm)) {
        $insured_name = clean_ocr_value(preg_replace('/\s+/', ' ', $qic_nm[1]));
    }
    if ($insured_name === '' && preg_match('/Agent[^\r\n]*Policy\s*Holder[^\r\n]*\r?\n([^\r\n]+)/i', $text, $ph_row)) {
        if (preg_match('/\b([A-Z]{2,}(?:[ \t]+[A-Z]{2,}){1,4})\s*$/', trim($ph_row[1]), $ph_caps)) {
            $insured_name = clean_ocr_value($ph_caps[1]);
        }
    }
    if ($insured_name === '' && preg_match('/Policy\s*Holder(?:\s*Name)?\s*[:#-]?\s*\r?\n\s*([A-Za-z][A-Za-z .\'-]{2,50}?)(?=\s{2,}|\r?\n|$)/i', $text, $ph_nl)) {
        $cand = clean_ocr_value($ph_nl[1]);
        if ($cand !== '' && !preg_match('/^(?:Email|With|Country|Certificate|Telephone|Office|Agent|Plan)\b/i', $cand)) {
            $insured_name = $cand;
        }
    }
    if ($insured_name === '' && preg_match('/\b((?:Mrs|Mr|Ms|Miss|Mstr)\.?\s+[A-Z]{2,}(?:[ \t]+[A-Z]{2,}){1,5})\b/', $text, $phm)) {
        $candidate = clean_ocr_value(preg_replace('/^(?:Mrs|Mr|Ms|Miss|Mstr)\.?\s+/i', '', $phm[1]));
        if ($candidate !== '' && !preg_match('/\b(?:INFORMATION|DEPENDENTS|MEMBER|CIVIL|PASSPORT|POLICY|SCHEDULE)\b/i', $candidate)) {
            $insured_name = $candidate;
        }
    }
    if ($insured_name === '' && !empty($layout['full name'])) {
        $insured_name = $layout['full name'];
    }
    if ($insured_name === '' && preg_match('/\bP[0-9]{8,14}\s+([A-Z][A-Z .\-]{4,45})(?:\r?\n|$)/', $text, $qnm)) {
        $insured_name = clean_ocr_value($qnm[1]);
    }
    if ($insured_name === '' && preg_match('/FULL\s+NAME[^\r\n]*\r?\n(?:\s*\r?\n)?\s*(?:[|\[\]]\s*)?([A-Z][A-Za-z .\-]{2,50}?)(?=\s*[|\[\]]|\s{2,}|\s+\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{2,4}|\r?$)/im', $text, $nm)) {
        $insured_name = clean_ocr_value($nm[1]);
    }

    $passport_no = $value(['/(?:Civil\s*[I1]D\s*\/\s*)?Passport\s*(?:Number|No\.?)\s*[:#-]\s*([A-Z0-9-]{5,20})/i']);
    if ($passport_no !== '' && !preg_match('/\d{4,}/', $passport_no)) {
        $passport_no = '';
    }
    if ($passport_no === '') {
        foreach (['passport number', 'passport no', 'passport no.', 'civil id/passport no', 'civil id / passport no'] as $pk) {
            if (!empty($layout[$pk]) && preg_match('/\d{4,}/', (string) $layout[$pk])) {
                $passport_no = $layout[$pk];
                break;
            }
        }
    }
    if ($passport_no === '' && preg_match('/(?:Civil\s*[I1]D\s*\/\s*)?PASSPORT\s+(?:NUMBER|NO\.?)[\s\S]{0,140}?\b([A-Z]{1,3}[0-9]{5,12}[A-Z]?)\b/i', $text, $pm)) {
        $passport_no = clean_ocr_value($pm[1]);
    }

    $policy_no = $value([
        '/Policy\s*(?:Number|No\.?|N[ox])[:#.\s]*\r?\n?\s*(?=[A-Z0-9\/-]*\d)([A-Z0-9\/-]{5,25})\b/i',
        '/\bPolicy\s*:\s*(?=[A-Z0-9\/-]*\d)([A-Z0-9\/-]{5,25})\b/i',
        '/Reference(?:\s*(?:No\.?|Number))?\s*[:#-]?\s*(?=[A-Z0-9\-\/]*\d)([A-Z0-9][A-Z0-9\-\/]{3,30})\b/i',
        '/Reference(?:\s*(?:No\.?|Number))?[^\r\n]*\r?\n\s*(?=[A-Z0-9\-\/]*\d)([A-Z0-9][A-Z0-9\-\/]{3,30})\b/i',
        '/Certificate\s*(?:Number|No\.?)\s*[:#-]?\s*(?=[A-Z0-9\/-]*\d)([A-Z0-9\/-]{3,})/i',
        '/\b([A-Z]{2,5}-\d{2}-\d{5,10})\b/',
        '/\b(P[0-9]{9,14})\b/'
    ]);

    $provider = $value([
        '/Insurance\s*Provider\s*[:#-]?\s*([^\r\n]+)/i',
        '/Insurer\s*[:#-]?\s*([^\r\n]+)/i',
        '/For\s+([A-Z][A-Za-z0-9 &.\-]{2,50}Insurance(?:\s+Company)?(?:\s+Q\.?P\.?S\.?C\.?)?)/i',
        '/\b([A-Z][A-Za-z ]{2,40}Takaful\s+Insurance)\b/i',
        '/\b(Qatar\s+Insurance\s+Company(?:\s+Q\.?P\.?S\.?C\.?)?)\b/i'
    ]);
    if ($provider === '' && (preg_match('/\bQ\.?P\.?S\.?C\.?\b/i', $text) || preg_match('/\bQIC\b/', $text)) && stripos($text, 'Qatar') !== false) {
        $provider = 'Qatar Insurance Company (QIC)';
    }

    $coverage_type = $value([
        '/Plan\s*Name\s*[:#-]?\s*([^\r\n]+?)(?=\s+\d+\.\d{2}\b|\s{2,}|\r?\n|$)/i',
        '/(?:Insurance\s*Type(?:\s*\/\s*Plan)?|Coverage\s*Type|Cover\s*Level)\s*[:#-]?\s*([^\r\n]+?)(?=\s+(?:AGENT|ISSUING|ISSUE|REFERENCE|POLICY|DATE|Cover)\b|\s{2,}|$)/i',
        '/Reference(?:\s*(?:No\.?|Number))?[^\r\n]*\bPlan\b[^\r\n]*\r?\n\s*[A-Z0-9\-\/]+\s+([A-Za-z][A-Za-z0-9 \-\/]{2,40}?)(?=\s{2,}|\r?\n|$)/i',
        '/\bPlan\s*[:#-]\s*([A-Za-z][A-Za-z0-9 \-\/]{2,40}?)(?=\s+(?:AGENT|ISSUING|ISSUE|REFERENCE|POLICY|DATE)\b|\s{2,}|\r?\n|$)/i',
        '/\bPlan\s*\r?\n\s*([A-Za-z][A-Za-z0-9 \-\/]{2,40}?)(?=\s+(?:AGENT|ISSUING|ISSUE|REFERENCE|POLICY|DATE)\b|\s{2,}|\r?\n|$)/i',
        '/\b((?:Silver|Gold|Platinum|Bronze|Basic|Standard|Schengen)\s+[A-Za-z0-9 \-\/]{2,25})\b/i'
    ]);
    if (strcasecmp($coverage_type, 'IN EMERGENCY') === 0 || preg_match('/^From\s+\d/i', $coverage_type)) {
        $coverage_type = '';
    }
    if ($coverage_type === '' && preg_match('/\b(Visitor(?:\s+Insurance)?)\b/i', $text) && preg_match('/EMERGENCY\s+ONLY/i', $text)) {
        $coverage_type = 'Visitor - Emergency Only';
    } elseif ($coverage_type === '' && preg_match('/\bVisitor\s+Insurance\b/i', $text)) {
        $coverage_type = 'Visitor Insurance';
    }

    $destination = $value(['/Destination\s*(?:Country)?\s*[:#-]\s*([^\r\n]+)/i', '/Area\s*of\s*Cover\s*[:#-]?\s*\r?\n?\s*([^\r\n]+)/i']);
    if ($destination === '' && !empty($layout['destination'])) {
        $destination = $layout['destination'];
    }
    if ($destination === '' && preg_match('/DESTINATION[^\r\n]*\r?\n\s*([A-Za-z][A-Za-z ]{2,35}?)(?=\s{2,}|\s+\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{2,4}|\r?$)/im', $text, $destm)) {
        $destination = clean_ocr_value($destm[1]);
    }

    return [
        'policy_no' => $policy_no,
        'provider' => $provider,
        'insured_name' => $insured_name,
        'coverage_type' => $coverage_type,
        'passport_no' => $passport_no,
        'destination' => $destination,
        'issue_date' => $issue_date,
        'start_date' => $start, 'end_date' => $end, 'days' => $days,
        'sum_insured' => $value(['/(?:Sum\s*Insured|Policy\s*Limit)\s*[:#-]?\s*\r?\n?\s*(?:[A-Z]{3}|[$â‚¹â‚¬Â£])?\s*([0-9,.]+)/iu']),
        'premium' => $value(['/Premium(?:\s*Amount)?\s*[:#-]?\s*(?:[A-Z]{3}|[$â‚¹â‚¬Â£])?\s*([0-9,.]+)/iu']),
        'emergency_no' => $value(['/Emergency\s*Assistance(?:\s*(?:Number|No\.))?\s*[:#-]?\s*([^\n]+)/i']),
        'certificate_no' => $value(['/Certificate\s*(?:Number|No\.)\s*[:#-]?\s*([A-Z0-9\/-]+)/i']),
        'coverage_details' => $value(['/Coverage\s*Details\s*[:#-]?\s*([^\n]+)/i']),
        'remarks' => $value(['/Remarks?\s*[:#-]?\s*([^\n]+)/i'])
    ];
}

function extract_package_document_fields($text) {
    $value = function($patterns) use ($text) { return document_value($text, $patterns); };
    $start = document_date($value(['/(?:Travel|Tour|Package)\s*Start\s*(?:Date)?\s*[:#-]?\s*([^\n]+)/i', '/From\s*Date\s*[:#-]?\s*([^\n]+)/i']));
    $end = document_date($value(['/(?:Travel|Tour|Package)\s*End\s*(?:Date)?\s*[:#-]?\s*([^\n]+)/i', '/To\s*Date\s*[:#-]?\s*([^\n]+)/i']));
    $days = (int) $value(['/Number\s*of\s*Days\s*[:#-]?\s*(\d+)/i', '/\b(\d+)\s*Days\b/i']);
    $nights = (int) $value(['/Number\s*of\s*Nights\s*[:#-]?\s*(\d+)/i', '/\b(\d+)\s*Nights\b/i']);
    if ($start && $end) {
        $difference = max(0, (int) ((strtotime($end) - strtotime($start)) / 86400));
        if (!$nights) $nights = $difference;
        if (!$days) $days = $difference + 1;
    }
    return [
        'voucher_no' => $value(['/(?:Package|Tour)\s*(?:Voucher|Reference|Booking)\s*(?:Number|No\.)?\s*[:#-]?\s*([A-Z0-9\/-]+)/i']),
        'name' => $value(['/Package\s*Name\s*[:#-]?\s*([^\n]+)/i', '/(?:Tour|Holiday)\s*Package\s*[:#-]\s*([^\n]+)/i']),
        'destination' => $value(['/Destinations?\s*[:#-]?\s*([^\n]+)/i']),
        'country' => $value(['/Country\s*[:#-]?\s*([^\n]+)/i']),
        'guest_names' => $value(['/(?:Passenger|Guest)\s*Names?\s*[:#-]?\s*([^\n]+)/i']),
        'start_date' => $start, 'end_date' => $end, 'days' => $days, 'nights' => $nights,
        'adults' => (int) $value(['/Adults?\s*[:#-]?\s*(\d+)/i', '/\b(\d+)\s*Adults?\b/i']),
        'children' => (int) $value(['/Children\s*[:#-]?\s*(\d+)/i', '/\b(\d+)\s*Children\b/i']),
        'infants' => (int) $value(['/Infants?\s*[:#-]?\s*(\d+)/i', '/\b(\d+)\s*Infants?\b/i']),
        'accommodation' => $value(['/(?:Hotel|Accommodation)\s*[:#-]?\s*([^\n]+)/i']),
        'room_type' => $value(['/Room\s*Type\s*[:#-]?\s*([^\n]+)/i']),
        'meal_plan' => $value(['/(?:Meal\s*Plan|Meals)\s*[:#-]?\s*([^\n]+)/i']),
        'transportation' => $value(['/Transportation\s*[:#-]?\s*([^\n]+)/i']),
        'pickup' => $value(['/Pick\s*[- ]?up\s*(?:Details)?\s*[:#-]?\s*([^\n]+)/i']),
        'dropoff' => $value(['/Drop\s*[- ]?off\s*(?:Details)?\s*[:#-]?\s*([^\n]+)/i']),
        'confirmation_no' => $value(['/Confirmation\s*(?:Number|No\.)\s*[:#-]?\s*([A-Z0-9\/-]+)/i']),
        'itinerary' => $value(['/Itinerary\s*[:#-]?\s*([^\n]+)/i']),
        'inclusions' => $value(['/Inclusions?\s*[:#-]?\s*([^\n]+)/i']),
        'exclusions' => $value(['/Exclusions?\s*[:#-]?\s*([^\n]+)/i']),
        'details' => $value(['/Package\s*Details\s*[:#-]?\s*([^\n]+)/i']),
        'terms' => $value(['/Terms\s*(?:and|&)\s*Conditions\s*[:#-]?\s*([^\n]+)/i'])
    ];
}

function post_text($db, $key, $default = '') {
    return mysqli_real_escape_string($db, trim((string) ($_POST[$key] ?? $default)));
}

function post_date($db, $key) {
    $value = trim((string) ($_POST[$key] ?? ''));
    if ($value === '') return '';
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return ($date && $date->format('Y-m-d') === $value) ? mysqli_real_escape_string($db, $value) : '';
}

function prepare_ocr_image_for_tesseract($target_real, $output_base) {
    $img_info = @getimagesize($target_real);
    if (!$img_info || empty($img_info[0]) || empty($img_info[1])) {
        return $target_real;
    }
    if (stripos(PHP_OS, 'WIN') !== 0) {
        return $target_real;
    }
    $scale = $img_info[0] < 900 ? 3 : ($img_info[0] < 1600 ? 2 : 1);
    $scaled_path = $output_base . '_scaled.png';
    $ps = 'Add-Type -AssemblyName System.Drawing; '
        . '$img = [System.Drawing.Image]::FromFile(' . json_encode($target_real) . '); '
        . '$srcBmp = New-Object System.Drawing.Bitmap($img); '
        . '$total = 0.0; $cnt = 0; '
        . '$sx = [Math]::Max(1, [int]($srcBmp.Width / 12)); $sy = [Math]::Max(1, [int]($srcBmp.Height / 12)); '
        . 'for ($x = 0; $x -lt $srcBmp.Width; $x += $sx) { for ($y = 0; $y -lt $srcBmp.Height; $y += $sy) { $c = $srcBmp.GetPixel($x, $y); $total += ($c.R + $c.G + $c.B) / 3.0; $cnt++; } } '
        . '$isDark = ($cnt -gt 0) -and (($total / $cnt) -lt 120); '
        . 'if ($scale -eq 1 -and -not $isDark) { $srcBmp.Dispose(); $img.Dispose(); exit 2; } '
        . '$bmp = New-Object System.Drawing.Bitmap ($img.Width * ' . $scale . '), ($img.Height * ' . $scale . '); '
        . '$g = [System.Drawing.Graphics]::FromImage($bmp); '
        . '$g.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic; '
        . 'if ($isDark) { '
        . '  $cm = New-Object System.Drawing.Imaging.ColorMatrix; '
        . '  $cm.Matrix00 = -1; $cm.Matrix11 = -1; $cm.Matrix22 = -1; '
        . '  $cm.Matrix40 = 1; $cm.Matrix41 = 1; $cm.Matrix42 = 1; '
        . '  $ia = New-Object System.Drawing.Imaging.ImageAttributes; '
        . '  $ia.SetColorMatrix($cm); '
        . '  $rect = New-Object System.Drawing.Rectangle(0, 0, $bmp.Width, $bmp.Height); '
        . '  $g.DrawImage($img, $rect, 0, 0, $img.Width, $img.Height, [System.Drawing.GraphicsUnit]::Pixel, $ia); '
        . '  $ia.Dispose(); '
        . '} else { '
        . '  $g.DrawImage($img, 0, 0, $bmp.Width, $bmp.Height); '
        . '} '
        . '$bmp.Save(' . json_encode($scaled_path) . ', [System.Drawing.Imaging.ImageFormat]::Png); '
        . '$g.Dispose(); $bmp.Dispose(); $srcBmp.Dispose(); $img.Dispose();';
    $encoded = base64_encode(mb_convert_encoding($ps, 'UTF-16LE', 'UTF-8'));
    $cmd = 'powershell -NoProfile -NonInteractive -EncodedCommand ' . $encoded;
    [$code] = run_ocr_command($cmd);
    if ($code === 0 && file_exists($scaled_path) && filesize($scaled_path) > 0) {
        return $scaled_path;
    }
    @unlink($scaled_path);
    return $target_real;
}

function extract_ticket_text($target, $upload_real, &$error = "") {
    $target_real = realpath($target);
    if (!$target_real) {
        $error = "Uploaded file could not be read.";
        return "";
    }

    $extension = strtolower(pathinfo($target_real, PATHINFO_EXTENSION));
    $output_base = $upload_real . DIRECTORY_SEPARATOR . "ocr_" . time() . "_" . uniqid();
    $tesseract = find_ocr_command([
        'C:\\Program Files\\Tesseract-OCR\\tesseract.exe\\tesseract.exe',
        'C:\\Program Files\\Tesseract-OCR\\tesseract.exe',
        'C:\\Program Files (x86)\\Tesseract-OCR\\tesseract.exe',
        'tesseract'
    ]);

    if ($extension === 'pdf') {
        $pdftotext = find_ocr_command([
            'C:\\Program Files\\Git\\mingw64\\bin\\pdftotext.exe',
            'C:\\Program Files\\poppler\\Library\\bin\\pdftotext.exe',
            'C:\\Program Files\\poppler\\bin\\pdftotext.exe',
            'pdftotext'
        ]);

        if ($pdftotext) {
            $text_file = $output_base . ".txt";
            [$code] = run_ocr_command('"' . $pdftotext . '" -layout "' . $target_real . '" "' . $text_file . '"');
            if ($code === 0 && file_exists($text_file)) {
                $text = file_get_contents($text_file);
                unlink($text_file);
                if (preg_replace('/[\s\f]+/', '', $text) !== '') {
                    return normalize_ticket_text($text, true);
                }
            }
        }

        if (function_exists('extract_pdf_text_pure_php')) {
            $pure_pdf_text = extract_pdf_text_pure_php($target_real);
            if (preg_replace('/[\s\f]+/', '', $pure_pdf_text) !== '') {
                return normalize_ticket_text($pure_pdf_text, true);
            }
        }
    }

    if (!$tesseract) {
        $error = "Tesseract OCR is not installed or not found. Upload saved, but OCR could not run.";
        return "";
    }

    if ($extension === 'pdf') {
        $rendered_pages = [];
        $pdftoppm = find_ocr_command([
            'C:\\Program Files\\poppler\\Library\\bin\\pdftoppm.exe',
            'C:\\Program Files\\poppler\\bin\\pdftoppm.exe',
            'pdftoppm'
        ]);
        if ($pdftoppm) {
            run_ocr_command('"' . $pdftoppm . '" -png -r 250 -f 1 -l 3 "' . $target_real . '" "' . $output_base . '_page"');
            $rendered_pages = glob($output_base . '_page*.png') ?: [];
        }
        if (empty($rendered_pages)) {
            $python = find_ocr_command([
                'C:\\Users\\hp\\AppData\\Local\\Python\\bin\\python.exe',
                'python',
                'python3'
            ]);
            if ($python) {
                $py_script = "import pymupdf\n"
                    . "doc = pymupdf.open(" . json_encode($target_real) . ")\n"
                    . "for i in range(min(3, len(doc))):\n"
                    . "    doc[i].get_pixmap(dpi=250).save(" . json_encode($output_base . '_page_') . " + str(i + 1) + '.png')\n";
                $py_b64 = base64_encode($py_script);
                run_ocr_command('"' . $python . '" -c "import base64; exec(base64.b64decode(\'' . $py_b64 . '\').decode())"');
                $rendered_pages = glob($output_base . '_page_*.png') ?: [];
            }
        }
        if (!empty($rendered_pages)) {
            sort($rendered_pages, SORT_NATURAL);
            $page_texts = [];
            foreach ($rendered_pages as $p_idx => $page_img) {
                $page_out = $output_base . '_p' . $p_idx;
                [$p_code] = run_ocr_command('"' . $tesseract . '" "' . $page_img . '" "' . $page_out . '" -l eng --psm 6');
                @unlink($page_img);
                $page_txt_file = $page_out . '.txt';
                if ($p_code === 0 && file_exists($page_txt_file)) {
                    $pt = normalize_ticket_text(file_get_contents($page_txt_file));
                    @unlink($page_txt_file);
                    if ($pt !== '') {
                        $page_texts[] = $pt;
                    }
                }
            }
            if (!empty($page_texts)) {
                return implode("\n\n", $page_texts);
            }
        }
    }

    [$code, $cmd_output] = run_ocr_command('"' . $tesseract . '" "' . $target_real . '" "' . $output_base . '" -l eng --psm 6');
    $text_file = $output_base . ".txt";
    $primary_text = "";
    if ($code === 0 && file_exists($text_file)) {
        $primary_text = normalize_ticket_text(file_get_contents($text_file));
        unlink($text_file);
    }

    // Retry with upscaling/dark-background inversion when an image yields sparse text, unrecognized type, '@' digit artifacts, dense hotel/visa forms, or a ticket missing its PNR/Passenger.
    $alnum_len = strlen(preg_replace('/[^A-Za-z0-9]/', '', $primary_text));
    $primary_type = detect_document_type($primary_text, '');
    $has_at_artifacts = (bool) preg_match('/[0-9]@|@[0-9]/', $primary_text);
    $ticket_missing_pnr = ($primary_type === 'ticket' && val($primary_text, 'PNR') === '');
    $ticket_missing_pax = ($primary_type === 'ticket' && val($primary_text, 'Passenger') === '');
    if ($extension !== 'pdf' && ($primary_text === '' || $alnum_len < 300 || $primary_type === '' || $has_at_artifacts || $ticket_missing_pnr || $ticket_missing_pax || $primary_type === 'hotel' || $primary_type === 'visa')) {
        $ocr_input = prepare_ocr_image_for_tesseract($target_real, $output_base);
        $psm = ($ticket_missing_pnr || $ticket_missing_pax) ? '3' : '6';
        if ($ocr_input !== $target_real || $ticket_missing_pnr || $ticket_missing_pax) {
            [$sc_code] = run_ocr_command('"' . $tesseract . '" "' . $ocr_input . '" "' . $output_base . '" -l eng --psm ' . $psm);
            $scaled_text = '';
            if ($sc_code === 0 && file_exists($text_file)) {
                $scaled_text = normalize_ticket_text(file_get_contents($text_file));
                unlink($text_file);
            }
            if ($scaled_text !== '' && detect_document_type($scaled_text, '') === 'ticket') {
                if (val($scaled_text, 'PNR') === '') {
                    [$p3_code] = run_ocr_command('"' . $tesseract . '" "' . $ocr_input . '" "' . $output_base . '" -l eng --psm 3');
                    if ($p3_code === 0 && file_exists($text_file)) {
                        $p3_text = normalize_ticket_text(file_get_contents($text_file));
                        unlink($text_file);
                        if ($p3_text !== '') {
                            $scaled_text = trim($scaled_text . "\n" . $p3_text);
                        }
                    }
                }
                if (val($scaled_text, 'Passenger') === '' || !preg_match('/\b(?:Mr|Mrs|Ms|Miss|Mstr)\.?\s+[A-Za-z]{2,}/i', $scaled_text)) {
                    [$p11_code] = run_ocr_command('"' . $tesseract . '" "' . $ocr_input . '" "' . $output_base . '" -l eng --psm 11');
                    if ($p11_code === 0 && file_exists($text_file)) {
                        $p11_text = normalize_ticket_text(file_get_contents($text_file));
                        unlink($text_file);
                        if ($p11_text !== '') {
                            $scaled_text = trim($p11_text . "\n" . $scaled_text);
                        }
                    }
                }
            }
            if ($ocr_input !== $target_real) {
                @unlink($ocr_input);
            }
            if ($scaled_text !== '') {
                $scaled_alnum_len = strlen(preg_replace('/[^A-Za-z0-9]/', '', $scaled_text));
                $scaled_at_count = substr_count($scaled_text, '@');
                $primary_at_count = substr_count($primary_text, '@');
                if (($ticket_missing_pnr && val($scaled_text, 'PNR') !== '') || ($ticket_missing_pax && val($scaled_text, 'Passenger') !== '')) {
                    return $primary_text . "\n" . $scaled_text;
                }
                if (detect_document_type($scaled_text, '') === 'ticket' && val($scaled_text, 'Passenger') !== '') {
                    return $scaled_text;
                }
                if ($has_at_artifacts && $scaled_at_count < $primary_at_count && $scaled_alnum_len >= (int) ($alnum_len * 0.7)) {
                    return $scaled_text;
                }
                if (in_array($primary_type, ['hotel', 'visa'], true) && detect_document_type($scaled_text, '') === $primary_type && $scaled_alnum_len >= (int) ($alnum_len * 0.9)) {
                    return $scaled_text;
                }
                if ($scaled_alnum_len > $alnum_len) {
                    return $scaled_text;
                }
            }
        }
    }

    if ($primary_text !== '') {
        return $primary_text;
    }

    $error = $extension === 'pdf'
        ? "PDF text/OCR failed. Try uploading the document page as an image, or install Poppler for PDF extraction."
        : "OCR processing failed. " . trim($cmd_output);
    return "";
}

// Handle OCR extraction
if (isset($_POST["extract_ticket"])) {
    $upload_extension = strtolower(pathinfo((string) ($_FILES['ticket']['name'] ?? ''), PATHINFO_EXTENSION));
    $allowed_document_extensions = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'tif', 'tiff'];
    if (isset($_FILES["ticket"]) && $_FILES["ticket"]["error"] == UPLOAD_ERR_OK && in_array($upload_extension, $allowed_document_extensions, true)) {
        $upload = __DIR__ . "/../../uploads/tickets/";
        if (!file_exists($upload)) {
            mkdir($upload, 0777, true);
        }
        
        $name = time() . "_" . basename($_FILES["ticket"]["name"]);
        $target = $upload . $name;
        
        if (move_uploaded_file($_FILES["ticket"]["tmp_name"], $target)) {
            $upload_real = realpath($upload);
            $ocr_error = "";
            $text = extract_ticket_text($target, $upload_real, $ocr_error);
            $ticket_path = "uploads/tickets/" . $name;
            $document_type = detect_document_type($text, $_FILES["ticket"]["name"] ?? '');
            if (!array_key_exists($document_type, $booking_service_types)) {
                $document_type = '';
            }
            $_SESSION['verified_booking_document'] = ['ticket_path' => $ticket_path];

            if (!empty($text)) {
                $message = "Document extracted successfully. Extracted fields are populated below.";
                $message_type = "success";
            } else {
                $message = ($ocr_error ?: "OCR did not find readable text.") . " Please fill the booking details below.";
                $message_type = "error";
            }
        } else {
            $message = "Failed to upload ticket image.";
            $message_type = "error";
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

function normalize_airport_code($raw) {
    $raw = trim((string) $raw);
    if ($raw === '') return '';
    if (preg_match('/[\[(]([A-Z]{3})[\])]/', strtoupper($raw), $m)) {
        return $m[1];
    }
    if (preg_match('/^[A-Z]{3}$/', strtoupper($raw))) {
        return strtoupper($raw);
    }
    $map = [
        '/\bdoha\b|\bdoh\b|\b[0o]{2}h\b|h\s*a?mad\s*int|he\s*nad\s*int/i' => 'DOH',
        '/\bsharjah\b|\bshj\b|sha[qr][ji]?ah/i' => 'SHJ',
        '/\bdubai\b|\bdxb\b/i' => 'DXB',
        '/\babu\s*dhabi\b|\bauh\b/i' => 'AUH',
        '/\bmum?bai\b|\bmurnbai\b|\bbom\b|chhatrapati/i' => 'BOM',
        '/\bdelhi\b|\bdel\b|indira\s*gandhi/i' => 'DEL',
        '/\bbengaluru\b|\bbangalore\b|\bblr\b|kempegowda/i' => 'BLR',
        '/\bkochi\b|\bcochin\b|\bcok\b/i' => 'COK',
        '/\bkabul\b|\bkbl\b/i' => 'KBL',
        '/\bcairo\b|\bcai\b/i' => 'CAI',
        '/\briyadh\b|\bruh\b/i' => 'RUH',
        '/\bjeddah\b|\bjed\b/i' => 'JED',
        '/\bdammam\b|\bdmm\b/i' => 'DMM',
        '/\bbahrain\b|\bmanama\b|\bbah\b/i' => 'BAH',
        '/\bmuscat\b|\bmct\b/i' => 'MCT',
        '/\bkuwait\b|\bkwi\b/i' => 'KWI',
        '/\bbangkok\b|\bbkk\b/i' => 'BKK',
        '/\bistanbul\b|\bist\b/i' => 'IST',
        '/\blondon\b|\blhr\b/i' => 'LHR',
    ];
    foreach ($map as $regex => $code) {
        if (preg_match($regex, $raw)) {
            return $code;
        }
    }
    return $raw;
}

function val($text, $key) {
    if (empty($text)) return "";
    
    // 1. First use the structured layout-field map.
    static $layout_cache = [];
    $text_hash = md5($text);
    if (!isset($layout_cache[$text_hash])) {
        $layout_cache[$text_hash] = extract_layout_fields($text);
    }
    $layout_fields = $layout_cache[$text_hash];
    
    $aliases = [];
    switch ($key) {
        case 'Passenger':
            $aliases = ['passenger name', 'passenger', 'pax', 'traveller name'];
            break;
        case 'PNR':
            $aliases = ['pnr/booking ref.', 'pnr/booking ref', 'pnr / booking ref', 'booking ref.', 'booking ref', 'pnr code', 'airline pnr', 'pnr', 'booking reference', 'reservation number', 'reservation no', 'record locator'];
            break;
        case 'Ticket':
            $aliases = ['ticket number', 'ticket no', 'e-ticket number'];
            break;
        case 'Airline':
            $aliases = ['airline name', 'airline'];
            break;
        case 'Flight Number':
            $aliases = ['flight number', 'flight no'];
            break;
        case 'From':
            $aliases = ['from (origin)', 'from', 'origin', 'departure airport'];
            break;
        case 'To':
            $aliases = ['to (destination)', 'to', 'destination', 'arrival airport'];
            break;
        case 'Departure Date':
            $aliases = ['departure date'];
            break;
        case 'Departure Time':
            $aliases = ['departure time'];
            break;
        case 'Arrival Date':
            $aliases = ['arrival date'];
            break;
        case 'Arrival Time':
            $aliases = ['arrival time'];
            break;
        case 'Class':
            return td_extract_flight_class($text, $layout_fields);
    }
    
    foreach ($aliases as $alias) {
        if (isset($layout_fields[$alias]) && trim($layout_fields[$alias]) !== '') {
            $val = trim($layout_fields[$alias]);
            
            if ($key === 'Passenger' && !td_is_valid_passenger_name($val)) {
                continue;
            }
            if ($key === 'Ticket' && !td_is_valid_ticket_number($val)) {
                continue;
            }
            if ($key === 'Airline') {
                if (in_array(strtoupper(trim($val)), ['REF', 'CODE', 'PNR', 'NO', 'NUMBER', 'INFO', 'DETAILS', 'STATUS', 'NAME'], true)) {
                    continue;
                }
                if (function_exists('td_resolve_airline_name')) {
                    $val = td_resolve_airline_name($val);
                }
            }
            if ($key === 'PNR') {
                $pnr_sw = ['SEARCH', 'NUMBER', 'STATUS', 'BOOKING', 'DETAILS', 'HISTORY', 'WINDOW', 'CONFIRM', 'CONFIRMED', 'RESERVATION', 'CANCEL', 'ISSUED', 'TICKET', 'TOOLS', 'THANK', 'YOUR', 'PLEASE', 'CLICK', 'FLIGHT', 'ECONOMY', 'BASIC', 'AIRARABIA', 'CHECK', 'CHECKIN', 'REFERENCE', 'AGENCY', 'TRAVEL', 'LOYALTY', 'PROGRAM', 'ELECTRONIC'];
                if (preg_match('/\b((?=[A-Z0-9]*[A-Z])(?=[A-Z0-9]*\d)[A-Z0-9]{5,8})\b/i', $val, $m) && !in_array(strtoupper($m[1]), $pnr_sw, true)) {
                    return strtoupper($m[1]);
                }
                if (preg_match('/^[A-Z]{5,6}$/i', $val) && !in_array(strtoupper($val), $pnr_sw, true)) {
                    return strtoupper($val);
                }
                continue;
            }
            if ($key === 'Departure Date' || $key === 'Arrival Date') {
                $val = document_date($val);
            }
            if ($key === 'Departure Time' || $key === 'Arrival Time') {
                $val = normalize_time_value($val);
            }
            if ($key === 'From' || $key === 'To') {
                $val = normalize_airport_code($val);
            }
            if ($val !== "") {
                return $val;
            }
        }
    }

    if ($key === 'Passenger' || $key === 'Ticket' || $key === 'PNR') {
        $stacked = td_extract_stacked_ticket_header($text);
        $stacked_map = ['Passenger' => 'passenger', 'Ticket' => 'ticket', 'PNR' => 'pnr'];
        $skey = $stacked_map[$key];
        if (!empty($stacked[$skey])) {
            return $stacked[$skey];
        }
        if ($key === 'PNR' && preg_match('/(?:Airline\s*PNR|PNR\s*Code|PNR\s*\/\s*Booking\s*Ref\.?|Booking\s*Ref\.?|Booking\s*Reference|(?<![A-Za-z])PNR)\s*[:.\-#]*\s*((?=[A-Z0-9]*[A-Z])(?=[A-Z0-9]*\d)[A-Z0-9]{5,8})\b/i', $text, $pm)) {
            $cand_pnr = strtoupper($pm[1]);
            if (!in_array($cand_pnr, ['SEARCH', 'NUMBER', 'STATUS', 'BOOKING', 'DETAILS', 'HISTORY', 'WINDOW', 'CONFIRM', 'CANCEL', 'ISSUED', 'TICKET', 'TOOLS', 'THANK', 'YOUR', 'PLEASE', 'CLICK', 'FLIGHT', 'CHECK', 'CHECKIN', 'REFERENCE', 'AGENCY', 'TRAVEL', 'LOYALTY', 'PROGRAM', 'ELECTRONIC'], true)) {
                return $cand_pnr;
            }
        }
        if ($key === 'PNR' && preg_match('/Booking[ \t]+reference\s*:[^\r\n]*\r?\n[ \t]*([A-Z0-9]{5,8})\b/i', $text, $pm)) {
            $cand_pnr = strtoupper($pm[1]);
            if (!in_array($cand_pnr, ['SEARCH', 'NUMBER', 'STATUS', 'BOOKING', 'DETAILS', 'HISTORY', 'WINDOW', 'CONFIRM', 'CANCEL', 'ISSUED', 'TICKET', 'TOOLS', 'THANK', 'YOUR', 'PLEASE', 'CLICK', 'FLIGHT', 'CHECK', 'CHECKIN', 'REFERENCE', 'AGENCY', 'TRAVEL'], true)) {
                return $cand_pnr;
            }
        }
        if ($key === 'PNR' && preg_match('/\b((?=[A-Z0-9]*[A-Z])(?=[A-Z0-9]*[0-9])[A-Z0-9]{5,8})\b[ \t]*(?:\r?\n[ \t]*)+(?:[A-Za-z]+[ \t]+)?booking[ \t]+reference\b/i', $text, $pm)) {
            return strtoupper($pm[1]);
        }
        if ($key === 'PNR' && preg_match('/\b(?:BOOKING|RESERVATION|FLIGHT|PASSENGER|TICKET|PNR|ITINERARY)\b/i', $text)) {
            $hdr_no_issued = preg_replace('/\bISSUED\s+BY\b[^\r\n]*/i', '', implode("\n", array_slice(preg_split('/\r?\n/', (string) $text), 0, 20)));
            if (preg_match('/^\s*((?=[A-Z0-9]*[A-Z])(?=[A-Z0-9]*\d)[A-Z0-9]{5,7})\s*$/m', $hdr_no_issued, $pm)) {
                return strtoupper($pm[1]);
            }
        }
    }
    
    // Pre-scan explicit 3-letter IATA airport pairs (e.g., "DOH DXB", "DOH - DXB", "DOH/DXB")
    if ($key === 'From' || $key === 'To') {
        $iata_stopwords = [
            'THE','AND','FOR','NOT','YOU','ARE','ALL','ANY','ONE','TWO','SIX','TEN',
            'MAY','JUN','JUL','AUG','SEP','OCT','NOV','DEC','SAT','SUN','MON','TUE',
            'WED','THU','FRI','JAN','FEB','MAR','APR','NET','BUY','NOW','GET','CAN',
            'USE','OUT','OFF','VIA','PER','PAX','AIR','FLY','YES','NON','DAY','HRS',
            'MIN','AED','QAR','USD','INR','EUR','GBP','SAR','OMR','BHD','KWD','NEW',
            'OLD','SEE','PAY','FEE','TAX','REF','PNR','TKT','FLT','DEP','ARR','GOO',
            'MR','MRS','LOCAL','BOOK','STP','BOX','STN','POB','AVE','BLD',
            'STR','TEL','FAX','INT','TTL','TWO','CRS','REF','PIN','VAT','UTC','GMT','IST','GST','AST','EST','PST','SSR'
        ];
        if (preg_match('/DEPARTURE\s*\n\s*([A-Z]{3})\b/', $text, $dm) && $key === 'From') {
            return $dm[1];
        }
        if (preg_match('/ARRIVAL\s*\n\s*([A-Z]{3})\b/', $text, $am) && $key === 'To') {
            return $am[1];
        }
        // Parenthesized IATA codes like "Doha (DOH) to Kabul (KBL)"
        if (preg_match('/\(([A-Z]{3})\)\s*(?:to|->|-|>|\/)\s*[^(\r\n]*\(([A-Z]{3})\)/i', $text, $pm)
            && !in_array($pm[1], $iata_stopwords, true) && !in_array($pm[2], $iata_stopwords, true)) {
            return $key === 'From' ? $pm[1] : $pm[2];
        }
        if (preg_match_all('/\(([A-Z]{3})\)/', $text, $pm) && count($pm[1]) >= 2) {
            $valid_codes = array_values(array_filter($pm[1], function ($c) use ($iata_stopwords) {
                return !in_array($c, $iata_stopwords, true);
            }));
            if (count($valid_codes) >= 2) {
                return $key === 'From' ? $valid_codes[0] : $valid_codes[1];
            }
        }
        // Route header lines like "ONWARD Doha -> Mumbai" or "Sharjah to Doha - Hamad Int"
        if (preg_match('/^\s*ONWARD\s+([A-Za-z][A-Za-z .\-]{2,25}?)\s*(?:->|â†’|=>|>|â€”|-|\bto\b|\s{2,})\s*([A-Za-z][A-Za-z .\-]{2,25}?)(?=\s+(?:Airline|CRS|Flight|\d)|$)/im', $text, $hm)) {
            return normalize_airport_code(trim($key === 'From' ? $hm[1] : $hm[2]));
        }
        if (preg_match('/^\s*:?\s*([A-Za-z][A-Za-z \-]{2,22}?)\s+to\s+([A-Za-z][A-Za-z .\-]{2,25}?)(?=\s+(?:Basic|Economy|Flex|Value|Business|\d)|$)/im', $text, $tm)) {
            $c1 = trim($tm[1]);
            $c2 = trim($tm[2]);
            if (stripos($c1, 'Refer') === false && stripos($c1, 'You') === false && stripos($c1, 'Welcome') === false
                && stripos($c1, 'forward') === false && stripos($c2, 'welcoming') === false && stripos($c2, 'onboard') === false) {
                $n1 = normalize_airport_code($c1);
                $n2 = normalize_airport_code($c2);
                if (preg_match('/^[A-Z]{3}$/', $n1) && preg_match('/^[A-Z]{3}$/', $n2)) {
                    return $key === 'From' ? $n1 : $n2;
                }
            }
        }
        // Bracketed or half-bracketed IATA codes like "Doha [DOH] ... Mumbai [BOM]"
        if (preg_match_all('/[\[({]([A-Z0-9]{3})[\])}]/', strtoupper($text), $bm) && count($bm[1]) >= 2) {
            $b_codes = [];
            foreach ($bm[1] as $raw_code) {
                $norm_c = normalize_airport_code($raw_code);
                if (preg_match('/^[A-Z]{3}$/', $norm_c) && !in_array($norm_c, $iata_stopwords, true)) {
                    $b_codes[] = $norm_c;
                }
            }
            if (count($b_codes) >= 2) {
                $is_connecting = count($b_codes) >= 4 && $b_codes[0] !== end($b_codes) && preg_match('/\b(?:Layover|Transit|Stops?)\b/i', $text);
                return $key === 'From' ? $b_codes[0] : ($is_connecting ? end($b_codes) : $b_codes[1]);
            }
        }
        if (preg_match('/\b([A-Z]{3})\s*,\s*[A-Za-z ]{2,25}\s+([A-Z]{3})\s*,\s*[A-Za-z ]{2,25}\b/', $text, $cm)) {
            if (!in_array($cm[1], $iata_stopwords, true) && !in_array($cm[2], $iata_stopwords, true)) {
                return $key === 'From' ? $cm[1] : $cm[2];
            }
        }
        // GDS concatenated board/off airport pair (e.g. "29NOV CAIDOH 1935" or "22DEC DOHPEW HK1 2015")
        if (preg_match_all('/\b[0-9]{1,2}[A-Z]{3}\s+([A-Z]{3})([A-Z]{3})\s+(?:[A-Z0-9]{2,3}\s+)?[0-9@]{4}\b/', $text, $gm_all, PREG_SET_ORDER)) {
            foreach ($gm_all as $gm) {
                if (!in_array($gm[1], $iata_stopwords, true) && !in_array($gm[2], $iata_stopwords, true)) {
                    return $key === 'From' ? $gm[1] : $gm[2];
                }
            }
        }
        // Explicit "Sector DOH/SHJ" table
        if (preg_match('/\bSector\b[ \t:]*([A-Z]{3})\/([A-Z]{3})\b/', $text, $scm)) {
            if (!in_array($scm[1], $iata_stopwords, true) && !in_array($scm[2], $iata_stopwords, true)) {
                return $key === 'From' ? $scm[1] : $scm[2];
            }
        }
        if (preg_match('/^\s*([A-Z]{3})\s+[A-Z0-9]{2}\s+([A-Z]{3})\b/m', $text, $fcm)) {
            if (!in_array($fcm[1], $iata_stopwords, true) && !in_array($fcm[2], $iata_stopwords, true)) {
                return $key === 'From' ? $fcm[1] : $fcm[2];
            }
        }
        if (preg_match_all('/^[^\r\n]*$/m', $text, $all_lines)) {
            foreach ($all_lines[0] as $line_str) {
                if (preg_match('/\b(?:Address|Tariq|Street|Road|P\.?\s*Box|Travel\s*&\s*Tours)\b/i', $line_str)) {
                    continue;
                }
                if (preg_match_all('/(?:^|\s)([A-Z]{3})\s*(?:-|to|>|\/|\s+)\s*([A-Z]{3})(?=\s|\||$)/', $line_str, $rm, PREG_SET_ORDER)) {
                    foreach ($rm as $pair) {
                        if (!in_array($pair[1], $iata_stopwords, true) && !in_array($pair[2], $iata_stopwords, true)) {
                            return $key === 'From' ? $pair[1] : $pair[2];
                        }
                    }
                }
            }
        }
    }

    // Pre-scan itinerary date pairs like "12 December 2026, Saturday 13 December 2026, Sunday"
    if ($key === 'Departure Date' || $key === 'Arrival Date') {
        $dep_text_clean = preg_replace('/(?:Date\s+of\s+(?:Booking|Issue)|Booking\s+Date|Payment\s+Date|Booked(?:\s+on)?|Updated(?:\s+on)?|Itinerary\s+generated\s+on|Issued\s+Date|Issue\s+Date)\s*[:\-]?\s*[^\r\n]+/i', '', $text);
        if ($key === 'Departure Date' && preg_match('/\bDeparts?\s*:[^\r\n]{0,100}?\b([0-9]{1,2}[\/.\- ](?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*[\/.\- ][0-9]{2,4})\b/i', $dep_text_clean, $dm_dep)) {
            $dd = document_date($dm_dep[1]);
            if ($dd !== '') return $dd;
        }
        if (preg_match_all('/\b(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun),?\s+([0-9]{1,2}[ \t\/\-]+(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*[ \t\/\-]+[0-9]{2,4}|(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*[ \t]+[0-9]{1,2},?[ \t]+[0-9]{2,4})\b/i', $dep_text_clean, $wdm)) {
            $d_first = document_date($wdm[1][0]);
            $d_last = document_date($wdm[1][count($wdm[1]) - 1]);
            if ($key === 'Departure Date' && $d_first !== '') return $d_first;
            if ($key === 'Arrival Date' && count($wdm[1]) >= 2 && $d_last !== '' && $d_last !== $d_first) return $d_last;
        }
        $long_date = '[0-9]{1,2}[ \t\/.\-]*(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*[ \t\/.\-]*[0-9]{2,4}';
        if (preg_match_all('/(' . $long_date . ')[^\r\n]{0,80}?(' . $long_date . ')/i', $dep_text_clean, $dms, PREG_SET_ORDER)) {
            $d1 = document_date($dms[0][1]);
            $d2 = document_date($dms[0][2]);
            if ($d1 !== '' && $d2 !== '' && $d1 > $d2) {
                // Single flight segment cannot arrive weeks before departing (e.g. OCR 31 vs 11)
                $d1 = $d2;
            }
            if ($key === 'Departure Date' && $d1 !== '') return $d1;
            if ($key === 'Arrival Date') {
                if (count($dms) >= 2) {
                    $ret = document_date($dms[1][1]);
                    if ($ret !== '') return $ret;
                }
                if ($d2 !== '') return $d2;
            }
        }
        $mdy_or_dmy = '(?:(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*[ \t]+[0-9]{1,2},?[ \t]+[0-9]{4}|[0-9]{1,2}[ \t]+(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*[ \t]+[0-9]{4})';
        if ($key === 'Departure Date' && preg_match('/(?:Onward|(?:[A-Z0-9]{2}\s*\d{2,4}))[^\r\n]{0,25}?(' . $mdy_or_dmy . ')/i', $text, $fdm)) {
            $fd = document_date($fdm[1]);
            if ($fd !== '') return $fd;
        }
        if ($key === 'Arrival Date' && preg_match('/(?:Return)[^\r\n]{0,25}?(' . $mdy_or_dmy . ')/i', $text, $rdm)) {
            $rd = document_date($rdm[1]);
            if ($rd !== '') return $rd;
        }
        // GDS segment dates without year (e.g. "QR 600 Q 29DEC DOHPEW" and return "QR 601 N 19JUN PEWDOH")
        if (preg_match_all('/\b([0-9O]{1,2}\s*(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC))\s+([A-Z0]{3})\s*([A-Z0]{3})\b/im', $text, $gdm_all, PREG_SET_ORDER)) {
            $base_year = (int) date('Y');
            $issue_date_ts = false;
            if (preg_match('/\bISSUED\s*:\s*([0-9]{1,2}[A-Z]{3}[0-9]{2,4})\b/i', $text, $ym)) {
                $issue_date_ts = strtotime($ym[1]);
                if ($issue_date_ts) {
                    $base_year = (int) date('Y', $issue_date_ts);
                }
            }
            $seg_dates = [];
            $prev_ts = null;
            foreach ($gdm_all as $idx => $gdm) {
                $day_mon = preg_replace('/\s+/', '', preg_replace('/^O(?=\d)/i', '0', strtoupper($gdm[1])));
                $yr = $base_year;
                $ts = strtotime($day_mon . $yr);
                if ($ts) {
                    if ($idx === 0 && $issue_date_ts && $ts < ($issue_date_ts - 86400 * 30)) {
                        $yr++;
                        $ts = strtotime($day_mon . $yr);
                    } elseif ($prev_ts !== null && $ts < $prev_ts) {
                        $yr++;
                        $ts = strtotime($day_mon . $yr);
                    }
                    $prev_ts = $ts;
                    $seg_dates[] = ['date' => date('Y-m-d', $ts), 'pair' => strtoupper(str_replace('0', 'O', $gdm[2] . $gdm[3]))];
                }
            }
            if (!empty($seg_dates)) {
                if ($key === 'Departure Date') {
                    return $seg_dates[0]['date'];
                }
                if ($key === 'Arrival Date') {
                    if (count($seg_dates) >= 2) {
                        $last_seg = end($seg_dates);
                        if ($last_seg['date'] !== $seg_dates[0]['date']) {
                            return $last_seg['date'];
                        }
                    }
                    // Fallback: second GDS flight line date even if airport pair was garbled
                    if (preg_match_all('/^[ \t]*\d+[ \t]*\.?[ \t]*[A-Z0-9]{2}[ \t]+\d{2,4}\b[^\r\n]*?\b([0-9O]{1,2}\s*(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC))\b/im', $text, $fl_dates) && count($fl_dates[1]) >= 2) {
                        $ret_dm = preg_replace('/\s+/', '', preg_replace('/^O(?=\d)/i', '0', strtoupper(end($fl_dates[1]))));
                        $yr = $base_year;
                        $rts = strtotime($ret_dm . $yr);
                        if ($rts) {
                            if ($rts < strtotime($seg_dates[0]['date'])) {
                                $rts = strtotime($ret_dm . ($yr + 1));
                            }
                            if ($rts && date('Y-m-d', $rts) !== $seg_dates[0]['date']) {
                                return date('Y-m-d', $rts);
                            }
                        }
                    }
                }
            }
        }
    }

    if ($key === 'Passenger' && function_exists('td_extract_galileo_ticket_list_pairs')) {
        $gds_pairs = td_extract_galileo_ticket_list_pairs($text);
        if (!empty($gds_pairs)) {
            return implode(', ', array_map(static function ($p) { return $p['name']; }, $gds_pairs));
        }
    }

    // Collect all GDS numbered passenger lines (e.g. "1.1KUNNUMEL KRISHNAN/JAYAPRAKASH MR", "2.1JAYAPRAKASH/SUMANA MRS")
    if ($key === 'Passenger') {
        $gds_names = [];
        $normalize_gds_pax = function ($raw) {
            $s = clean_ocr_value(str_replace('|', '/', (string) $raw));
            $s = preg_replace('/\s*\/\s*/', '/', $s);
            $s = preg_replace('/[ \t]+(?:MR|MRS|MS|MISS|MSTR)\b\.?$/i', '', $s);
            // Repair common 1->I or 0->O inside uppercase passenger names
            $s = preg_replace('/(?<=[A-Z])1(?=[A-Z])/', 'I', $s);
            $s = preg_replace('/(?<=[A-Z])0(?=[A-Z])/', 'O', $s);
            return trim($s);
        };
        if (preg_match_all('/\bNAME[ \t]*[:#-]?[ \t]*([A-Z][A-Z01 \t.\-\']{2,}[ \t]*[\/|][ \t]*[A-Z][A-Z01 \t.\-\']{2,})(?:[ \t]+(?:MR|MRS|MS|MISS|MSTR))?\b/i', $text, $gds_nm)) {
            foreach ($gds_nm[1] as $raw_pax) {
                $cand = $normalize_gds_pax($raw_pax);
                if ($cand !== '' && !preg_match('/^[A-Z]{2,3}\/[A-Z]{2,3}$/i', $cand) && td_is_valid_passenger_name($cand)) {
                    $gds_names[] = $cand;
                }
            }
        }
        if (preg_match_all('/^[ \t]*([A-Z][A-Z01 \t.\-\']{2,}[ \t]*[\/|][ \t]*[A-Z][A-Z01 \t.\-\']{2,}?)[ \t]*-?[\/|][0-9]{10,16}[\/|]/m', $text, $gds_tin)) {
            foreach ($gds_tin[1] as $raw_pax) {
                $cand = $normalize_gds_pax($raw_pax);
                if ($cand !== '' && !preg_match('/^[A-Z]{2,3}\/[A-Z]{2,3}$/i', $cand) && td_is_valid_passenger_name($cand)) {
                    $gds_names[] = $cand;
                }
            }
        }
        $gds_clean_text = preg_replace('/^[ \t]*(?!\d+\s*(?:PC|KG|LB)\b)(?:\d+\.\d+|\d+\.|[IilL|][.,:\s]*\d)[ \t]*/mi', '', $text);
        if (preg_match_all('/^[ \t]*([A-Z][A-Z01 \t.\-\']{2,}[ \t]*[\/|][ \t]*[A-Z][A-Z01 \t.\-\']{2,})(?:[ \t]+(?:MR|MRS|MS|MISS|MSTR))?[.,;\s\-]*$/m', $gds_clean_text, $gds_pm)) {
            foreach ($gds_pm[1] as $raw_pax) {
                $cand = $normalize_gds_pax($raw_pax);
                if ($cand === '' || preg_match('/^(?:PC|KG|LB)\b/i', $cand) || preg_match('/^[A-Z]{2,3}\/[A-Z]{2,3}$/i', $cand)) {
                    continue;
                }
                if (td_is_valid_passenger_name($cand)) {
                    $gds_names[] = $cand;
                }
            }
        }
        if (preg_match_all('/\b([A-Z]{2,}(?:[ \t]+[A-Z]{2,})*[ \t]*\/[ \t]*[A-Z]{2,}(?:[ \t]+[A-Z]{2,})*)[ \t]+(?:MR|MRS|MS|MISS|MSTR)\b/i', $text, $gds_slash_m)) {
            foreach ($gds_slash_m[1] as $raw_pax) {
                $cand = $normalize_gds_pax($raw_pax);
                $cand = preg_replace('/^(?:PC|KG|LB)\s+/i', '', $cand);
                if ($cand !== '' && !preg_match('/^[A-Z]{2,3}\/[A-Z]{2,3}$/i', $cand) && td_is_valid_passenger_name($cand)) {
                    $gds_names[] = $cand;
                }
            }
        }
        if (preg_match_all('/^[ \t]*(?:[A-Z]?[\d|!ilI][.,:\s]{0,2}[\d|!ilI]?)[ \t]*([A-Z][A-Z01 \t.\-\']{4,})[ \t]+(?:MR|MRS|MS|MISS|MSTR)\b[.,;\s\-]*$/im', $text, $gds_pm2)) {
            foreach ($gds_pm2[1] as $raw_pax) {
                $cand = $normalize_gds_pax($raw_pax);
                if ($cand !== '' && td_is_valid_passenger_name($cand)) {
                    $gds_names[] = $cand;
                }
            }
        }
        $gds_names = array_values(array_unique($gds_names));
        if (!empty($gds_names)) {
            return implode(', ', $gds_names);
        }
    }

    // Collect numbered passenger list (e.g. "1. mohammad abdul aziz   2. IBRAHIM RAZA DIN")
    if ($key === 'Passenger' && preg_match('/(?:^|\n)[ \t]*1\.[ \t]*([A-Za-z][A-Za-z .\'-]{2,45}?)[ \t|]+2\.[ \t]*([A-Za-z][A-Za-z .\'-]{2,45}?)\b/m', $text, $p12)) {
        $found_pax = [];
        foreach ([$p12[1], $p12[2]] as $raw_p) {
            $cand = clean_ocr_value($raw_p);
            if ($cand !== '' && td_is_valid_passenger_name($cand)) {
                $found_pax[] = $cand;
            }
        }
        if (!empty($found_pax)) {
            return implode(', ', array_values(array_unique($found_pax)));
        }
    }
    if ($key === 'Passenger' && preg_match('/\bPassengers\b[^\r\n]*\r?\n([^\r\n]+(?:\r?\n\s*\d+\.\s*[^\r\n]+)*)/i', $text, $pax_blk)) {
        if (preg_match_all('/\b\d+\.\s*([A-Za-z][A-Za-z .\'-]{2,45}?)(?=\s+\d+\.|\s{2,}|\r?\n|$)/', $pax_blk[1], $pax_list)) {
            $found_pax = [];
            foreach ($pax_list[1] as $raw_p) {
                $cand = clean_ocr_value($raw_p);
                if ($cand !== '' && td_is_valid_passenger_name($cand)) {
                    $found_pax[] = $cand;
                }
            }
            $found_pax = array_values(array_unique($found_pax));
            if (!empty($found_pax)) {
                return implode(', ', $found_pax);
            }
        }
    }

    // 2. If the field is missing, use a field-specific regex fallback.
    $line = '[a-zA-Z0-9 \t\/\-.,()]';
    $date = '(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*[ \t.]+[0-9]{1,2},?[ \t.]+[0-9]{2,4}|[0-9]{1,2}[ \t.\-]*[a-zA-Z]{3,9},?[ \t.\-]*[0-9]{2,4}|[0-9]{1,2}[\/\-][0-9]{1,2}[\/\-][0-9]{2,4}|[0-9]{4}[\/\-][0-9]{1,2}[\/\-][0-9]{1,2}';
    $time = '[0-9]{1,2}:[0-9]{2}(?:[ \t]*[aApPmM]*)?';
    $months = 'Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec';
    
    $patterns = [
        'Passenger' => [
            '/^[ \t]*\d+\.\d+[ \t]*([A-Z][A-Z \t.\-]+\/[A-Z][A-Z \t.\-]+?)(?:[ \t]+(?:MR|MRS|MS|MISS|MSTR))?[ \t]*$/im',
            '/(?:PASSENGER[ \t]*NAME|PAX[ \t]*NAME|CLIENT[ \t]*NAME)[ \t]*[:\-][ \t]*([a-zA-Z][a-zA-Z \t\/.\-]{2,})/i',
            '/\bNAME[ \t]*:[ \t]*([A-Z][A-Z \t\/.\-]{2,}?)(?=\r?\n|$)/i',
            '/^[ \t]*([A-Z][A-Z \t.\-]+\/[A-Z][A-Z \t.\-]+?)-?\/[0-9]{10,16}\//m',
            '/\b(?:Mstr|Mr|Ms|Mrs|Miss|Mses)\.?[ \t]+([a-zA-Z][a-zA-Z \t.\-]{1,30}?)(?=[ \t]+(?:[A-Z]{3}[ \t]*(?:\?|\-|to|>|\/|âœˆ)[ \t]*[A-Z]{3}|\b[A-Z]{2}\d{2,5}\b|Cabin|Seat|Economy|Class|CONFIRMED|\-\s*(?:Adult|Child|Infant)\b))/i',
            '/\b(?:Mstr|Mr|Ms|Mrs|Miss|Mses)[.,:;\s]+([a-zA-Z][a-zA-Z \t.\-]{3,})/i',
            '/Traveler\(s\)\s*Information[\s\S]{0,250}?\bName\b[\s\S]{0,120}?\b(?:Mr|Mrs|Ms|Miss|Mstr)\.?\s+([A-Z]{2,}(?:[ \t]+[A-Z]{2,}){1,5})(?=[ \t]*(?:\r?\n|$))/i',
            '/Traveler\(s\)\s*Information[\s\S]{0,250}?\b(?:Mr|Mrs|Ms|Miss|Mstr)\.?[ \t]+([A-Z]{2,}(?:[ \t]+[A-Z]{2,}){1,5})/i',
            '/(?:PASSENGER[ \t]*NAME|PAX[ \t]*NAME)[ \t]*[:\-]?[ \t]*([a-zA-Z][a-zA-Z \t\/.\-]{2,})/i',
            '/(?:Passenger|Pax|Traveller|Traveler)(?:[ \t]*Name)?[ \t]*[:\-]?[ \t]*([a-zA-Z][a-zA-Z \t\/.\-]{2,})/i',
            '/(?<!Agent\s)(?<!Agency\s)(?<!User\s)(?<!Staff\s)\bName[ \t]*[:\-][ \t]*([a-zA-Z][a-zA-Z \t\/.\-]{2,})/i',
            '/^[ \t]*(?:Mstr|Mr|Ms|Mrs|Miss|Mses)\.?[ \t]+([a-zA-Z \t\/.\-]+)/im'
        ],
        'PNR' => [
            '/^[ \t]*([A-Z0-9]{5,7})\/[A-Z]{2}[ \t]+[A-Z0-9]{4,6}[ \t]+[A-Z0-9]{5,7}\b/m',
            '/\bRLOC[ \t]+(?:1[A-Z][ \t]+)?([A-Z0-9]{5,8})\b/i',
            '/(?:Airline\s*PNR|PNR\s*Code|(?<![A-Za-z])PNR)[ \t]*[:;.#\-]*[ \t]*(\b[A-Z0-9]{5,8}\b)/i',
            '/(?:Airline\s*Ref(?:erence)?|CRS\s*Ref(?:erence)?|Booking\s*(?:Ref|Reference)|Reservation\s*(?:Number|No\.?|Code))(?:\s*Code)?[ \t]*[:\-#]?[ \t]*(\b(?=[A-Z0-9]*[A-Z])(?=[A-Z0-9]*\d)[A-Z0-9]{5,8}\b)/i',
            '/(?:Booking\s*Reference(?:\s*\/\s*PNR)?|Reservation\s*(?:Number|No\.?|Code))[^\r\n]*\r?\n(?:\s*\r?\n)?(?:[^\r\n]{0,120}?\s)?((?=[A-Z0-9]*[A-Z])(?=[A-Z0-9]*[0-9])[A-Z0-9]{5,8})\b/i',
            '/(?:Your\s*booking\s*(?:is)?\s*confirmed|Booking\s*confirmed)\s*[:\-#]?\s*\b([A-Z0-9]{5,8})\b/i',
            '/\b((?=[A-Z0-9]*[A-Z])(?=[A-Z0-9]*[0-9])[A-Z0-9]{5,8})\b(?=\s*\r?\n[^\n]*(?:booking\s*reference|flydubai\s*booking|PIN\s+\d{8,16}))/i',
            '/(?:booking|confirmed|reference)[^\r\n]{0,30}\b((?=[A-Z0-9]*[A-Z])(?=[A-Z0-9]*[0-9])[A-Z0-9]{6})\b/i'
        ],
        'Ticket' => [
            '/(?:Ticket|TKT|Tk[t;]?|E-?Ticket)(?:\s*(?:Number|No\.?|#|Number\(s\)|number\s*\(s\)))?\s*[:;.#\-\r\n\s]*\s*([0-9]{3}[\- ]?[0-9]{4,5}[\- ]?[0-9]{5,7}|[0-9]{3}[\- ]?[0-9]{6,13}|[0-9]{10,16})/i',
            '/\b([0-9]{3}[\- ]?[0-9]{4}[\- ]?[0-9]{6})\b/',
            '/\b([0-9]{3}[\- ]?[0-9]{10})\b/'
        ],
        'From' => [
            '/DEPARTURE\s*\n\s*([A-Z]{3})/i',
            '/(?:\d{1,2}\s*[a-zA-Z]{3}\s*\d{0,4})?\s+([a-zA-Z ]+)\s*(?:\([^)]+\))?\s+\d{2}:\d{2}\s+\d{2}:\d{2}\s+[a-zA-Z ]+\s+\d{2}:\d{2}/i',
            '/([a-zA-Z ]+)\s+\d+h\s+\d+m\s+(?:\+\s+)?(?:Non\s*Stop|Stop|Direct)\s+[a-zA-Z\s]+/i',
            '/Departure\s+from\s+([a-zA-Z ]{2,25}?)(?=\s*\(|\s*\r?\n|$)/i',
            '/(?:From|Origin)\s*[:\-]\s*(' . $line . '+)/i',
            '/\b([A-Z]{3})\s*(?:-|to|>|\/)\s*[A-Z]{3}\b/'
        ],
        'To' => [
            '/ARRIVAL\s*\n\s*([A-Z]{3})/i',
            '/(?:\d{1,2}\s*[a-zA-Z]{3}\s*\d{0,4})?\s+[a-zA-Z ]+\s*(?:\([^)]+\))?\s+\d{2}:\d{2}\s+\d{2}:\d{2}\s+([a-zA-Z ]+)\s+\d{2}:\d{2}/i',
            '/[a-zA-Z\s]+\s+\d+h\s+\d+m\s+(?:\+\s+)?(?:Non\s*Stop|Stop|Direct)\s+([a-zA-Z ]+)/i',
            '/(?:To|Destination)\s*[:\-]\s*(' . $line . '+)/i',
            '/\b[A-Z]{3}\s*(?:-|to|>|\/)\s*([A-Z]{3})\b/'
        ],
        'Departure Date' => [
            '/DEPARTURE\s*\n\s*[A-Z]{3}\s*\n\s*[A-Z\s]+\s*\n\s*\d{2}:\d{2}\s*\n\s*(' . $date . ')/i',
            '/DEP\.?\s*TIME[\s\S]{0,260}?\b([0-9]{1,2}[\/\-][0-9]{1,2}[\/\-][0-9]{4})\b/i',
            '/([0-9]{1,2}[ \t]*[a-zA-Z]{3,9}[ \t]*[0-9]{2,4})\s+[a-zA-Z ]+\s*(?:\([^)]+\))?\s+\d{2}:\d{2}/i',
            '/\b(20\d{2}\s*[\/\-]\s*\d{1,2}\s*[\/\-]\s*\d{1,2})\b/',
            '/\b((?:' . $months . ')[a-z]*\s+\d{1,2})\s+\b(?:' . $months . ')[a-z]*\s+\d{1,2}\b/i',
            '/(?:Dep|Departure|Depart|Date)\s*(?:Date)?\s*[:\-]?\s*(' . $date . ')/i',
            '/\b(' . $date . ')\b/i'
        ],
        'Departure Time' => [
            '/DEPARTURE\s*\n\s*[A-Z]{3}\s*\n\s*[A-Z\s]+\s*\n\s*(' . $time . ')/i',
            '/[a-zA-Z ]+\s*(?:\([^)]+\))?\s+(\d{2}:\d{2})\s+\d{2}:\d{2}/i',
            '/(\d{2}:\d{2})\s+\d{2}:\d{2}/',
            '/(?:Dep|Departs|Departure|Depart)(?:\s*Time)?\s*[:\-]?\s*(?:' . $date . ')?\s*(' . $time . ')/i',
            '/\b(' . $time . ')\b/'
        ],
        'Arrival Date' => [
            '/ARRIVAL\s*\n\s*[A-Z]{3}\s*\n\s*[A-Z\s]+\s*\n\s*\d{2}:\d{2}\s*\n\s*(' . $date . ')/i',
            '/ARR\.?\s*TIME[\s\S]{0,260}?\b[0-9]{1,2}[\/\-][0-9]{1,2}[\/\-][0-9]{4}[ \t]+([0-9]{1,2}[\/\-][0-9]{1,2}[\/\-][0-9]{4})\b/i',
            '/ARR\.?\s*TIME[\s\S]{0,120}?\b([0-9]{1,2}[\/\-][0-9]{1,2}[\/\-][0-9]{4})\b/i',
            '/\b(?:' . $months . ')[a-z]*\s+\d{1,2}\s+\b((?:' . $months . ')[a-z]*\s+\d{1,2})\b/i',
            '/Arr(?:ival)?\s*(?:Date)?\s*[:\-]?\s*(' . $date . ')/i',
            '/\b20\d{2}-\d{2}-\d{2}\b[\s\S]{1,300}?\b(20\d{2}-\d{2}-\d{2})\b/'
        ],
        'Arrival Time' => [
            '/ARRIVAL\s*\n\s*[A-Z]{3}\s*\n\s*[A-Z\s]+\s*\n\s*(' . $time . ')/i',
            '/\b(?:Arr|Arrival|To|Destination)\b[a-zA-Z ]*\s+(\d{2}:\d{2})\s*$/mi',
            '/\d{2}:\d{2}\s+(\d{2}:\d{2})/',
            '/Arr(?:ival)?(?:\s*Time)?\s*[:\-]?\s*(?:' . $date . ')?\s*(' . $time . ')/i'
        ],
        'Flight Number' => [
            '/(?:Flight|Flt)(?:\s*(?:Number|No))?\s*[:\-#]?\s*([A-Z0-9]{2}\s*[0-9]{2,5}[A-Z]?)/i',
            '/\b(6E\s*[0-9]{3,5})\b/i',
            '/\b([A-Z]{2,3}\s*[0-9]{3,5})\b/i',
            '/\b((?=[A-Z0-9]*[A-Z])[A-Z0-9]{2}\s*[0-9]{2,5}[A-Z]?)\b/'
        ],
        'Airline' => [
            '/\b(Air India Express)\b/i',
            '/\b(Air India|[il1]nd[il1]g[o0]|Emirates|Etihad Airways|Etihad|Qatar Airways|Vistara|SpiceJet|Akasa Air|Oman Air|Saudia|Flydubai|Air\s*Arabia|Airarabia|A[il]r\s*Arab[il]a|Ar\s*Arabia|Gulf Air|Kuwait Airways|Jazeer[aeo]\s*Air(?:ways|lines?)?|Kam Air)\b/i',
            '/\bOperated\s*by\s*[:\-]?\s*([A-Za-z0-9][A-Za-z0-9 \t.&-]{2,35})/i',
            '/^(?!Flight|Flt|No|Booking|Ticket|Passenger|Ref|Address|Street|Road|Box|Note|Travel|Date)([a-zA-Z ]{3,40})\s+\b[A-Z]{2}\d{2,5}\b/im',
            '/\bAirline(?:[ \t]+Name)?[ \t]*:[ \t]*([a-zA-Z][a-zA-Z \t.&-]+)/i'
        ],
    ];
    
    $pList = isset($patterns[$key]) ? $patterns[$key] : ["/$key" . "[: ]*(.*)/i"];
    $search_text = ($key === 'Departure Date' || $key === 'Arrival Date')
        ? preg_replace([
            '/(?:Date\s+of\s+Booking|Booking\s+Date|Payment\s+Date|Booked(?:\s+on)?|Updated(?:\s+on)?|Itinerary\s+generated\s+on|Issued\s+(?:Date|By)|Issue\s+Date)\s*[:\-]?\s*[^\r\n]+/i',
            '/\b(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun),\s*\d{1,2}\s+[A-Za-z]{3}\s+\d{2,4},\s*\d{1,2}:\d{2}\s*(?:AM|PM)\b/i',
        ], '', $text)
        : $text;
    
    foreach ($pList as $pattern) {
        if (preg_match($pattern, $search_text, $m)) {
            $val = clean_ocr_value($m[1]);
            if ($val !== "") {
                if ($key === 'Passenger' && !td_is_valid_passenger_name($val)) {
                    continue;
                }
                if ($key === 'Ticket') {
                    if (!td_is_valid_ticket_number($val)) {
                        continue;
                    }
                    $val = preg_replace('/^(\d{3})1(\d{4})\s+(\d{6})$/', '$1 $2 $3', $val);
                }
                if ($key === 'PNR') {
                    $pnr_stopwords = ['SEARCH', 'NUMBER', 'STATUS', 'BOOKING', 'DETAILS', 'HISTORY', 'WINDOW', 'CONFIRM', 'CONFIRMED', 'RESERVATION', 'CANCEL', 'ISSUED', 'TICKET', 'TOOLS', 'THANK', 'YOUR', 'PLEASE', 'CLICK', 'FLIGHT', 'ECONOMY', 'BASIC', 'AIRARABIA', 'CHECK', 'CHECKIN', 'REFERENCE', 'AGENCY', 'TRAVEL', 'LOYALTY', 'PROGRAM', 'ELECTRONIC'];
                    if (preg_match('/\b((?=[A-Z0-9]*[A-Z])(?=[A-Z0-9]*\d)[A-Z0-9]{5,8})\b/i', $val, $pm) && !in_array(strtoupper($pm[1]), $pnr_stopwords, true)) {
                        return strtoupper($pm[1]);
                    }
                    if (preg_match('/^[A-Z]{5,6}$/i', $val) && !in_array(strtoupper($val), $pnr_stopwords, true)) {
                        return strtoupper($val);
                    }
                    continue;
                }
                if ($key === 'Airline') {
                    if (in_array(strtoupper(trim($val)), ['REF', 'CODE', 'PNR', 'NO', 'NUMBER', 'INFO', 'DETAILS', 'STATUS', 'NAME'], true)) {
                        continue;
                    }
                    if (preg_match('/^jazeera\b/i', $val)) $val = 'Jazeera Airways';
                    elseif (strcasecmp($val, 'flydubai') === 0) $val = 'Flydubai';
                    elseif (strcasecmp($val, 'air india express') === 0) $val = 'Air India Express';
                    elseif (preg_match('/^[il1]nd[il1]g[o0]$/i', $val)) $val = 'IndiGo';
                    elseif (preg_match('/^a[il]?r\s*arab[il]a$/i', $val)) $val = 'Air Arabia';
                    if (function_exists('td_resolve_airline_name')) {
                        $val = td_resolve_airline_name($val);
                    }
                    return $val;
                }
                if ($key === 'From' || $key === 'To') {
                    $val = normalize_airport_code($val);
                }
                if ($key === 'Departure Date' || $key === 'Arrival Date') {
                    $val = document_date($val);
                }
                if ($key === 'Departure Time' || $key === 'Arrival Time') {
                    $val = normalize_time_value($val);
                }
                if ($val !== "") {
                    return $val;
                }
            }
        }
    }
    
    if ($key === 'Airline') {
        $tables = td_airline_lookup_tables();
        $mappings = $tables['chr'];
        $tkt = val($text, 'Ticket');
        $flight = val($text, 'Flight Number');
        $from_tkt = td_infer_airline_from_code($tkt, '');
        if ($from_tkt !== '') {
            return $from_tkt;
        }
        if (!empty($flight)) {
            $prefix = strtoupper(substr(preg_replace('/[^A-Z0-9]/', '', $flight), 0, 2));
            if (isset($mappings[$prefix])) {
                return $mappings[$prefix];
            }
        }
        if (preg_match('/\bCARRIER\s*CODE\s*[:#-]?\s*(?:\r?\n\s*)?([A-Z0-9]{2})\b/i', $text, $ccm)) {
            $cc = strtoupper($ccm[1]);
            if (isset($mappings[$cc])) return $mappings[$cc];
        }
        if (preg_match('/\bISSUED\s*BY\s*[:#-]?\s*([A-Z0-9]{2})\b/i', $text, $ibm)) {
            $ic = strtoupper($ibm[1]);
            if (isset($mappings[$ic])) return $mappings[$ic];
        }
        if (preg_match('/\b([A-Z0-9]{2})\s+\d{2,4}\s+[A-Z]\s+\d{1,2}[.\s\/\-]+[A-Za-z]{3}/i', $text, $flm)) {
            $fc = strtoupper($flm[1]);
            if (isset($mappings[$fc])) return $mappings[$fc];
        }
        foreach (($tables['list'] ?? []) as $al_name) {
            if (strlen($al_name) >= 5 && preg_match('/\b' . preg_quote($al_name, '/') . '\b/i', $text)) {
                return $al_name;
            }
        }
        if (preg_match('/\b(?:G9|69)\s*13\d\b|\b(?:G9|69)\s*\d{3,4}\b(?=[^\r\n]*\r?\n\s*[EF]?conomy)/i', $text)) {
            return function_exists('td_resolve_airline_name') ? td_resolve_airline_name('Air Arabia', $tkt, $flight) : 'Air Arabia';
        }
        if (preg_match('/\b(?:Sharjah|SHJ)\b/i', $text) && preg_match('/\b(?:Basic\s*Fare|Reservation\s*Number|Online\s*Check-in|PIN\s*06)\b/i', $text)) {
            return function_exists('td_resolve_airline_name') ? td_resolve_airline_name('Air Arabia', $tkt, $flight) : 'Air Arabia';
        }
    }
    
    return "";
}

function detect_document_type($text, $filename = '') {
    $text = str_replace(["\xc2\xa0", "\xc2\xad"], [' ', '-'], (string) $text);
    $detect_text = preg_replace('/\b(?:[il]?mportant\s+Note|Terms\s*(?:&|and)\s*Conditions|Ok\s+to\s+board\s+Message)\b[\s\S]*$/i', '', $text);
    if (trim($detect_text) === '') {
        $detect_text = (string) $text;
    }
    $combined = strtolower($detect_text . ' ' . $filename);
    if (function_exists('td_is_aziziya_user') && td_is_aziziya_user()) {
        if (preg_match('/\bhayya\s*(?:number|no\.?|e-?visa|portal|entry)\b/i', $combined)
            || (preg_match('/\bhayya\b/i', $combined) && preg_match('/\b(?:visa\s*no|last\s*entry\s*date|duration\s*of\s*stay|gcc\s*resident\s*visa)\b/i', $combined))) {
            return 'hayya';
        }
    }
    $signals = [
        'ticket' => [
            'electronic flight ticket' => 4, 'electronic ticket' => 4, 'e-ticket' => 4, 'eticket' => 4, 'flight itinerary' => 4, 'travel itinerary' => 3, 'flight ticket' => 4, 'boarding pass' => 4,
            'airline pnr' => 3, 'airline ref' => 4, 'crs ref' => 4, 'traveler(s) information' => 4, 'check-in baggage' => 3, 'cabin baggage' => 3, 'rloc' => 3, 'plating carrier' => 3, 'brdoff' => 3, 'reservation number' => 2, 'booking reference' => 2, 'carrier code' => 3, 'fare basis' => 3, 'online check-in' => 2, 'basic fare' => 2,
            'filed fare data' => 4, 'vendor locator data' => 4, 'electronic data exists' => 4, 'tins remarks' => 3, 'current tin data' => 4, 'no history tin data' => 3, 'keep pnr live' => 3, 'pseudo:' => 2, 'fop:' => 2,
            'ticket number' => 2, 'ticket no' => 2, 'flight number' => 2, 'flight no' => 2, 'baggage allowance' => 2,
            'airways' => 2, 'airlines' => 2, 'airport' => 2, 'non stop' => 2, 'non-stop' => 2,
            'airbus' => 2, 'boeing' => 2, 'terminal' => 1, 'departure' => 1, 'arrival' => 1, 'sector' => 1, 'cabin' => 1, 'economy' => 1, 'itinerary' => 1,
            'pnr' => 2, 'etihad' => 2, 'emirates' => 2, 'qatar airways' => 2, 'indigo' => 2,
            'air india' => 2, 'spicejet' => 2, 'vistara' => 2, 'akasa' => 2, 'oman air' => 2,
            'saudia' => 2, 'flydubai' => 2, 'air arabia' => 2, 'gulf air' => 2, 'kuwait airways' => 2,
            'flynas' => 2, 'jazeera' => 2, 'salamair' => 2, 'lufthansa' => 2, 'british airways' => 2,
            'singapore airlines' => 2, 'malaysia airlines' => 2, 'turkish airlines' => 2, 'kam air' => 3,
        ],
        'hotel' => [
            'hotel voucher' => 5, 'hotel booking' => 5, 'hotel confirmation' => 5, 'accommodation voucher' => 5,
            'tboh confirmation' => 5, 'tboholidays' => 4, 'tbo holidays' => 4, 'hotel name' => 4,
            'b2b bookings' => 4, 'bed&breakfast' => 3, 'bed & breakfast' => 3, 'room only' => 3, 'queen or twin' => 3,
            'room name' => 3, 'room type' => 3, 'guest name' => 3, 'guest names' => 3,
            'check out' => 3, 'check-out' => 3, 'checkout' => 3, 'check in' => 2,
            'no. of nights' => 3, 'no of nights' => 3, 'no. of rooms' => 3, 'meal plan' => 3,
            'supplements' => 2, 'twin bed' => 2, 'rooms' => 1, 'nights' => 1, 'hotel' => 2, 'resort' => 2,
        ],
        'visa' => [
            'evisa' => 5, 'e-visa' => 5, 'entry visa application' => 5, 'entry visa' => 4,
            'gcc entry permit' => 5, 'entry permit no' => 4, 'entry permit' => 4,
            'ksa' => 4, 'saudi mission' => 4, 'gdrfa' => 4, 'gor fa' => 3, 'gdrfad' => 4, 'kingdom of bahrain' => 3, 'bahrain' => 2,
            'طلب تأشيرة' => 5, 'تأشيرة دخول' => 5, 'تأشيرة السعودية' => 5, 'زيارة سياحة' => 4, 'تأشيرة' => 4,
            'visa type' => 4, 'type of visa' => 4, 'visa category' => 4, 'visa number' => 4, 'visa no' => 3, 'visa issue date' => 4, 'visa expiry date' => 4, 'visa status' => 3, 'period of stay' => 3,
            'tourist visa' => 4, 'tourism visit' => 3, 'visit visa' => 4, 'business visa' => 4, 'transit visa' => 4, 'residence visa' => 4, 'employment visa' => 4,
            'schengen' => 4, 'valid until' => 2, 'valid from' => 2, 'uid no' => 2,
            'application number' => 2, 'application no' => 2,
            'number of entries' => 3, 'duration of stay' => 3, 'embassy' => 2, 'consulate' => 2,
            'immigration' => 2, 'sponsor' => 2, 'ministry of foreign affairs' => 3, 'general directorate of residency' => 3,
            'visa' => 2,
        ],
        'insurance' => [
            'travel insurance' => 6, 'insurance certificate' => 6, 'certificate of insurance' => 8,
            'outbound travel' => 4, 'policy details' => 4, 'cover dates' => 4, 'cover level' => 4, 'qatar insurance company' => 5,
            'travel assistance certificate' => 5, 'assistance certificate' => 4, 'takaful insurance' => 4,
            'policy schedule' => 4, 'travel protection' => 4, 'medical coverage' => 3, 'letter of confirmation' => 3,
            'travel assurance' => 6, 'certificate no' => 4, 'plan name' => 3,
            'policy number' => 3, 'policy no' => 3, 'insured person' => 3, 'insured name' => 3,
            'policyholder' => 3, 'policy holder' => 3, 'insurance provider' => 2, 'insurer' => 3,
            'coverage period' => 2, 'coverage start' => 2, 'coverage end' => 2, 'sum insured' => 2,
            'hospitalization' => 2, 'medical expenses' => 2, 'personal liability' => 2,
            'premium' => 1, 'emergency assistance' => 2, 'repatriation' => 3, 'trip cancellation' => 2,
            'baggage loss' => 2, 'excess' => 1, 'benefits' => 1, 'insurance' => 2,
        ],
    ];
    $scores = array_fill_keys(array_keys($signals), 0);
    $matches = array_fill_keys(array_keys($signals), 0);
    foreach ($signals as $type => $keywords) {
        foreach ($keywords as $keyword => $weight) {
            if (strpos($combined, $keyword) !== false) {
                $scores[$type] += $weight;
                $matches[$type]++;
            }
        }
    }

    if (preg_match('/\b(?:QIC|Qatar\s+Insurance|Certificate\s+of\s+[Il1]nsurance|Outbound\s+Travel|Cover\s+Dates|Cover\s+Level|Medical\s+Assistance|Sum\s+Insured|Policy\s+Details)\b/i', $text)) {
        $scores['insurance'] += 10;
        $matches['insurance'] += 2;
    }
    if (preg_match('/\bKSA\b/i', $text) && preg_match('/(?<![A-Z0-9])E\d{8,12}(?![A-Z0-9])/i', $text)) {
        $scores['visa'] += 6;
        $matches['visa']++;
    }
    if (preg_match('/\b(?!(?:NO|ID|PO|TO|AT|IN|ON|OF|OR|BY|IS|IT|AS|IF|PM|AM|HR|SR|JR|MR|MS|DR|ST|RD|ND|TH)\b)(?:[A-Z]{2}|[A-Z]\d|\d[A-Z])\s?\d{2,4}\b/', $text)) {
        $scores['ticket'] += 2;
        $matches['ticket']++;
    }
    if (preg_match('/\b\d+h\s*\d+m\b/i', $text) || preg_match('/\b\d{2}:\d{2}\s+\d{2}:\d{2}\b/', $text)) {
        $scores['ticket'] += 2;
        $matches['ticket']++;
    }
    if (preg_match('/\b[A-Z]{3}\s*(?:-|to|>|\/)\s*[A-Z]{3}\b/', $text)) {
        $scores['ticket'] += 1;
        $matches['ticket']++;
    }
    if (preg_match('/^\s*[A-Z0-9]{5,7}\/[A-Z]{2}\s+[A-Z0-9]{4,6}\b/m', $text)) {
        $scores['ticket'] += 3;
        $matches['ticket']++;
    }
    if (preg_match('/^\s*\d+\.\d+[A-Z][A-Z\s]+\/[A-Z]/m', $text)) {
        $scores['ticket'] += 4;
        $matches['ticket']++;
    }
    if (preg_match('/\b[A-Z0-9]{2}\s+[0-9@]{2,4}\s+[A-Z0-9|\\\\]\s+[0-9]{1,2}[A-Z0-9]{3}\s+[A-Z]{6}\b/', $text)) {
        $scores['ticket'] += 4;
        $matches['ticket']++;
    }
    if (preg_match('/\/[0-9]{10,16}\/-[A-Z]{3}\/[0-9]+/', $text)) {
        $scores['ticket'] += 4;
        $matches['ticket']++;
    }

    if ($matches['visa'] >= 2 && $scores['visa'] > $scores['ticket'] && !preg_match('/\b(?:flight\s*number|airline\s*ref|crs\s*ref|traveler\(s\)\s*information)\b/i', $combined) && preg_match('/\b(?:e-?visa|entry\s*(?:permit|visa)|visa\s*(?:type|category|no|number)|tourist\s*visa|tourism\s*visit|visit\s*visa|business\s*visa|schengen|saudi\s*mission|gdrfa|gor\s*fa|gdrfad)\b/i', $combined)) return 'visa';
    if ($matches['insurance'] >= 2 && $scores['insurance'] > $scores['ticket'] && preg_match('/\b(?:travel\s*insurance|insurance\s*certificate|certificate\s*of\s*insurance|travel\s*assistance\s*certificate|takaful\s*insurance|policy\s*(?:no|number|schedule)|insured\s*(?:person|name))\b/i', $combined)) return 'insurance';
    if ($matches['hotel'] >= 3 && $scores['hotel'] > $scores['ticket'] && preg_match('/\b(?:hotel\s*(?:name|voucher|booking|confirmation)|tboh\s*confirmation|check[\s-]?out\b|\broom\s*(?:name|type)\b)\b/i', $combined)) return 'hotel';

    foreach (['visa', 'insurance', 'hotel', 'ticket'] as $type) {
        $minimum = in_array($type, ['visa', 'insurance', 'hotel'], true) ? 5 : 4;
        if ($scores[$type] >= $minimum && $matches[$type] >= 2) {
            $higher = true;
            foreach ($scores as $other => $score) {
                if ($other !== $type && $score > $scores[$type] + 2) $higher = false;
            }
            if ($higher) return $type;
        }
    }

    // Fallback to strong filename hints if OCR text is sparse or unavailable.
    $fname = strtolower((string) $filename);
    if ($fname !== '') {
        if (strpos($fname, 'visa') !== false || strpos($fname, 'evisa') !== false) return 'visa';
        if (strpos($fname, 'insurance') !== false || strpos($fname, 'policy') !== false) return 'insurance';
        if (strpos($fname, 'hotel') !== false || strpos($fname, 'voucher') !== false || strpos($fname, 'stay') !== false || strpos($fname, 'tbo') !== false) return 'hotel';
        if (strpos($fname, 'ticket') !== false || strpos($fname, 'flight') !== false || strpos($fname, 'boarding') !== false || strpos($fname, 'pnr') !== false) return 'ticket';
    }

    return '';
}

function split_ocr_text_into_tickets($text) {
    if (empty($text)) return [];
    
    $text = str_replace("\r", "", $text);
    $lines = explode("\n", $text);
    $split_indices = [];
    
    for ($i = 0; $i < count($lines); $i++) {
        $line = trim($lines[$i]);
        if (empty($line)) continue;
        
        $is_ticket_line = false;
        if (stripos($line, 'ticket') !== false && preg_match('/\b\d{10,16}\b/', $line)) {
            $is_ticket_line = true;
        } elseif (preg_match('/^\s*\d{10,16}\s*$/', $line)) {
            $is_ticket_line = true;
        }
        
        if ($is_ticket_line) {
            for ($j = $i - 1; $j >= 0; $j--) {
                $prev_line = trim($lines[$j]);
                if (empty($prev_line)) continue;
                
                if (stripos($prev_line, 'ticket') !== false || preg_match('/\b\d{10,16}\b/', $prev_line)) {
                    break;
                }
                
                if (strlen($prev_line) >= 3 && strlen($prev_line) <= 45 && !preg_match('/[:=]/', $prev_line) && !preg_match('/\b(?:overview|details|summary|booking|pnr|airline|flight|date|from|to|class|seat|cabin|economy|baggage|pax|passenger)\b/i', $prev_line)) {
                    $split_indices[] = $j;
                    break;
                }
                break;
            }
        }
    }
    
    for ($i = 0; $i < count($lines); $i++) {
        $line = trim($lines[$i]);
        if (preg_match('/^(?:Name of Passenger|Passenger Name|Passenger:|pax name|\b(?:Mr|Mrs|Ms|Miss|Mstr)\b\.?\s+[a-zA-Z])/i', $line)) {
            // Skip table header lines containing typical table keywords
            if (preg_match('/\b(?:segment|flight|baggage|status|check\s*in|check-in|hand|gate|pax|passenger)\b/i', $line)) {
                continue;
            }
            if (!in_array($i, $split_indices, true)) {
                $split_indices[] = $i;
            }
        }
    }
    
    sort($split_indices);
    $split_indices = array_unique($split_indices);
    
    $tickets = [];
    if (count($split_indices) <= 1) {
        $tickets[] = $text;
    } else {
        $current_segment = [];
        $first_split_seen = false;
        for ($i = 0; $i < count($lines); $i++) {
            if (in_array($i, $split_indices, true)) {
                if (!$first_split_seen) {
                    $first_split_seen = true;
                } else {
                    $tickets[] = implode("\n", $current_segment);
                    $current_segment = [];
                }
            }
            $current_segment[] = $lines[$i];
        }
        if (!empty($current_segment)) {
            $tickets[] = implode("\n", $current_segment);
        }
    }
    
    $cleaned_tickets = [];
    foreach ($tickets as $ticket) {
        $ticket = trim($ticket);
        if (strlen($ticket) > 40) {
            $cleaned_tickets[] = $ticket;
        }
    }
    
    if (count($cleaned_tickets) > 1) {
        $distinct_pnrs = [];
        $distinct_passengers = [];
        $distinct_tickets = [];
        foreach ($cleaned_tickets as $chunk) {
            $chunk_pnr = strtoupper(trim((string) val($chunk, 'PNR')));
            if ($chunk_pnr !== '') {
                $distinct_pnrs[$chunk_pnr] = true;
            }
            $chunk_pax = strtolower(preg_replace('/^(?:mr|mrs|ms|miss|mstr)\.?\s+/i', '', trim((string) val($chunk, 'Passenger'))));
            $chunk_pax = preg_replace('/\s+/', ' ', $chunk_pax);
            if ($chunk_pax !== '' && td_is_valid_passenger_name($chunk_pax)) {
                $distinct_passengers[$chunk_pax] = true;
            }
            $chunk_tkt = preg_replace('/\D/', '', (string) val($chunk, 'Ticket'));
            if ($chunk_tkt !== '' && !preg_match('/\bPIN\s*[:#-]?\s*' . preg_quote($chunk_tkt, '/') . '\b/i', $chunk)) {
                $distinct_tickets[$chunk_tkt] = true;
            }
        }
        $same_pnr = count($distinct_pnrs) === 1;
        $same_pax = count($distinct_passengers) === 1;
        if (($same_pnr || $same_pax) && count($distinct_tickets) <= 1) {
            return [$text];
        }
    }

    return empty($cleaned_tickets) ? [$text] : $cleaned_tickets;
}

function extract_flight_sector($text, $ocr_from, $ocr_to) {
    $iata_stopwords = [
        'THE','AND','FOR','NOT','YOU','ARE','ALL','ANY','ONE','TWO','SIX','TEN',
        'MAY','JUN','JUL','AUG','SEP','OCT','NOV','DEC','SAT','SUN','MON','TUE',
        'WED','THU','FRI','JAN','FEB','MAR','APR','NET','BUY','NOW','GET','CAN',
        'USE','OUT','OFF','VIA','PER','PAX','AIR','FLY','YES','NON','DAY','HRS',
        'MIN','AED','QAR','USD','INR','EUR','GBP','SAR','OMR','BHD','KWD','NEW',
        'OLD','SEE','PAY','FEE','TAX','REF','PNR','TKT','FLT','DEP','ARR','GOO',
        'MRS','LOCAL','BOOK','STP','BOX','STN','POB','AVE','BLD','STR','TEL',
        'FAX','INT','TTL','CRS','PIN','VAT','SSR','MAX','KG','UTC','GMT','IST','ATR','ILP','CMS','KGS'
    ];
    $itinerary_text = preg_replace('/\b(?:Important\s+Note|Terms\s*(?:&|and)\s*Conditions|Important\s+Information|Flyer\s+exclusive\s+rates)\b[\s\S]*$/i', '', (string) $text);
    if (trim($itinerary_text) === '') {
        $itinerary_text = (string) $text;
    }

    // 1. Explicit XXX/YYY pairs on a line or across table cells (e.g. "Sector DOH/SHJ SHJ/ISB" or "DOH/SHJ ... SHJ/ISB")
    $norm_slash_text = preg_replace('/\b([A-Z0-9]{3})\/([A-Z0-9]{3})\b/', '$1/$2', strtoupper((string) $text));
    if (preg_match('/\b([A-Z0-9]{3}\/[A-Z0-9]{3}(?:[\s|]+[A-Z0-9]{3}\/[A-Z0-9]{3})+)\b/', $norm_slash_text, $sm)) {
        if (preg_match_all('/\b([A-Z0-9]{3})\/([A-Z0-9]{3})\b/', $sm[1], $pairs, PREG_SET_ORDER)) {
            $route = [];
            foreach ($pairs as $p) {
                $c1 = str_replace('0', 'O', $p[1]);
                $c2 = str_replace('0', 'O', $p[2]);
                if (!preg_match('/^[A-Z]{3}$/', $c1) || !preg_match('/^[A-Z]{3}$/', $c2)) continue;
                if (in_array($c1, $iata_stopwords, true) || in_array($c2, $iata_stopwords, true)) continue;
                if (empty($route) || end($route) !== $c1) $route[] = $c1;
                if (end($route) !== $c2) $route[] = $c2;
            }
            if (count($route) >= 3 && count($route) <= 5) {
                return implode('/', $route);
            }
        }
    }
    if (preg_match_all('/\b([A-Z0-9]{3})\/([A-Z0-9]{3})\b/', strtoupper((string) $itinerary_text), $all_sl, PREG_SET_ORDER) && count($all_sl) >= 2) {
        $route = [];
        foreach ($all_sl as $p) {
            $c1 = str_replace('0', 'O', $p[1]);
            $c2 = str_replace('0', 'O', $p[2]);
            if (!preg_match('/^[A-Z]{3}$/', $c1) || !preg_match('/^[A-Z]{3}$/', $c2) || $c1 === $c2) continue;
            if (in_array($c1, $iata_stopwords, true) || in_array($c2, $iata_stopwords, true)) continue;
            if (empty($route)) {
                $route = [$c1, $c2];
            } elseif (end($route) === $c1) {
                $route[] = $c2;
            }
        }
        if (count($route) >= 3 && count($route) <= 5) {
            return implode('/', $route);
        }
    }

    // 1b. Explicit "City (XXX) to City (YYY)" or "(XXX - YYY)" on a line (e.g. "QP 506 (DOH - COK)" or "FLIGHT 1 - Kabul (KBL) to Doha (DOH)")
    if (preg_match('/\(([A-Z]{3})\s*[-–\/]\s*([A-Z]{3})\)/', strtoupper((string) $itinerary_text), $pm_pair)) {
        if ($pm_pair[1] !== $pm_pair[2] && !in_array($pm_pair[1], $iata_stopwords, true) && !in_array($pm_pair[2], $iata_stopwords, true)) {
            return $pm_pair[1] . '/' . $pm_pair[2];
        }
    }
    if (preg_match('/\(([A-Z]{3})\)\s*(?:to|-|>|\/)\s*[^(\r\n]{1,45}\(([A-Z]{3})\)/i', (string) $itinerary_text, $ctm)) {
        $c1 = strtoupper($ctm[1]);
        $c2 = strtoupper($ctm[2]);
        if ($c1 !== $c2 && !in_array($c1, $iata_stopwords, true) && !in_array($c2, $iata_stopwords, true)) {
            return $c1 . '/' . $c2;
        }
    }

    // 2. Bracketed or parenthesized IATA codes across legs (e.g. Kabul (KBL) ... Doha (DOH), or Doha [DOH] -> Sharjah [SHJ] -> Faisalabad [LYP])
    if (preg_match_all('/[\[({]([A-Z0-9]{3})[\])}]/', strtoupper($itinerary_text), $bm) && count($bm[1]) >= 2) {
        $route = [];
        foreach ($bm[1] as $raw_code) {
            $code = ($raw_code === '00H' || $raw_code === 'D0H' || $raw_code === 'DO0') ? 'DOH' : $raw_code;
            if (!preg_match('/^[A-Z]{3}$/', $code) || in_array($code, $iata_stopwords, true)) continue;
            if (!empty($route) && $code === $route[0] && count($route) >= 3) break;
            if (empty($route) || end($route) !== $code) {
                if (count($route) >= 3 && $code === $route[1] && !preg_match('/\bReturn\b/i', $itinerary_text)) {
                    continue;
                }
                $route[] = $code;
            }
        }
        if (count($route) >= 2 && count($route) <= 5 && $route[0] !== end($route)) {
            return implode('/', $route);
        }
    }

    // 3. Line-start airport pairs across connecting legs (e.g. "DOH DXB" then "DXB KBL")
    if (preg_match_all('/^\s*([A-Z]{3})\s+([A-Z]{3})\b/m', $itinerary_text, $lp, PREG_SET_ORDER) && count($lp) >= 2) {
        $route = [];
        foreach ($lp as $p) {
            if (in_array($p[1], $iata_stopwords, true) || in_array($p[2], $iata_stopwords, true)) continue;
            if (!empty($route) && $p[1] === $route[0] && count($route) >= 3) break;
            if (empty($route) || end($route) !== $p[1]) $route[] = $p[1];
            if (end($route) !== $p[2]) $route[] = $p[2];
        }
        if (count($route) >= 3 && count($route) <= 5 && $route[0] !== end($route)) {
            return implode('/', $route);
        }
    }

    // 3b. Standalone XXX - YYY leg pairs across lines/pages (e.g. "PAT - BLR" then "BLR - DOH")
    if (preg_match_all('/^[ \t]*([A-Z]{3})[ \t]*-[ \t]*([A-Z]{3})[ \t]*$/m', (string) $itinerary_text, $sp_pairs, PREG_SET_ORDER) && count($sp_pairs) >= 2) {
        $route = [];
        foreach ($sp_pairs as $p) {
            if (in_array($p[1], $iata_stopwords, true) || in_array($p[2], $iata_stopwords, true)) continue;
            if (count($route) >= 2 && $p[1] === $route[count($route) - 2] && $p[2] === $route[count($route) - 1]) continue;
            if (empty($route) || end($route) !== $p[1]) $route[] = $p[1];
            if (end($route) !== $p[2]) $route[] = $p[2];
        }
        if (count($route) >= 3 && count($route) <= 6) {
            return implode('/', $route);
        }
    }

    // 4. GDS concatenated 6-letter airport pairs across segments (e.g. "05JAN CCJDOH HK2 0355" then "03FEB DOHCCJ HK2 1950")
    if (preg_match_all('/\b[0-9O]{1,2}\s*(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)\s+([A-Z0]{3})\s*([A-Z0]{3})\b/i', strtoupper($itinerary_text), $gm_all, PREG_SET_ORDER)) {
        $route = [];
        foreach ($gm_all as $gm) {
            $c1 = str_replace('0', 'O', $gm[1]);
            $c2 = str_replace('0', 'O', $gm[2]);
            if (!preg_match('/^[A-Z]{3}$/', $c1) || !preg_match('/^[A-Z]{3}$/', $c2)) continue;
            if (in_array($c1, $iata_stopwords, true) || in_array($c2, $iata_stopwords, true)) continue;
            if (empty($route) || end($route) !== $c1) $route[] = $c1;
            if (end($route) !== $c2) $route[] = $c2;
        }
        if (count($route) === 4 && $route[1] === $route[3] && $route[0] !== $route[2]) {
            $route = [$route[0], $route[2], $route[1]];
        }
        if (count($route) >= 2 && count($route) <= 6) {
            return implode('/', $route);
        }
    }

    // 5d. City-pair text (e.g. "Doha - Kochi" or "QP-506 Doha Kochi")
    $city_iata_map = [
        'doha' => 'DOH', 'kuwait' => 'KWI', 'dubai' => 'DXB', 'sharjah' => 'SHJ', 'abu dhabi' => 'AUH',
        'ras al khaimah' => 'RKT', 'riyadh' => 'RUH', 'jeddah' => 'JED', 'dammam' => 'DMM', 'madinah' => 'MED',
        'bahrain' => 'BAH', 'muscat' => 'MCT', 'salalah' => 'SLL', 'cairo' => 'CAI', 'alexandria' => 'HBE',
        'kabul' => 'KBL', 'islamabad' => 'ISB', 'lahore' => 'LHE', 'karachi' => 'KHI', 'peshawar' => 'PEW',
        'faisalabad' => 'LYP', 'sialkot' => 'SKT', 'multan' => 'MUX', 'mumbai' => 'BOM', 'delhi' => 'DEL',
        'kochi' => 'COK', 'kozhikode' => 'CCJ', 'calicut' => 'CCJ', 'trivandrum' => 'TRV', 'chennai' => 'MAA',
        'hyderabad' => 'HYD', 'bengaluru' => 'BLR', 'bangalore' => 'BLR', 'dhaka' => 'DAC', 'chittagong' => 'CGP',
        'kathmandu' => 'KTM', 'colombo' => 'CMB', 'manila' => 'MNL', 'bangkok' => 'BKK', 'baku' => 'GYD',
        'istanbul' => 'IST', 'london' => 'LHR', 'amman' => 'AMM', 'beirut' => 'BEY', 'khartoum' => 'KRT',
        'rajahmundry' => 'RJA', 'vijayawada' => 'VGA', 'visakhapatnam' => 'VTZ', 'vizag' => 'VTZ',
        'tirupati' => 'TIR', 'goa' => 'GOI', 'pune' => 'PNQ', 'ahmedabad' => 'AMD', 'lucknow' => 'LKO',
        'jaipur' => 'JAI', 'kannur' => 'CNN', 'mangalore' => 'IXE', 'mangaluru' => 'IXE', 'coimbatore' => 'CJB',
        'madurai' => 'IXM', 'tiruchirappalli' => 'TRZ', 'trichy' => 'TRZ', 'nagpur' => 'NAG', 'patna' => 'PAT',
        'guwahati' => 'GAU', 'kolkata' => 'CCU', 'bhubaneswar' => 'BBI', 'indore' => 'IDR', 'varanasi' => 'VNS',
        'amritsar' => 'ATQ', 'chandigarh' => 'IXC', 'srinagar' => 'SXR',
        'hamad international airport' => 'DOH', 'tribhuvan international airport' => 'KTM',
    ];
    $city_alt = implode('|', array_map(static function ($k) {
        return preg_quote($k, '/');
    }, array_keys($city_iata_map)));
    if (preg_match_all('/\b(' . $city_alt . ')(?:[^\r\n]{0,30}?\bto\b|[ \t]*(?:->|→|>|~|=|\+|to|-|–|—|[^A-Za-z0-9\r\n]{1,4})?)[ \t]+(' . $city_alt . ')\b/iu', $itinerary_text, $cm_all, PREG_SET_ORDER)) {
        $route = [];
        foreach ($cm_all as $cm) {
            $c1 = $city_iata_map[strtolower($cm[1])] ?? '';
            $c2 = $city_iata_map[strtolower($cm[2])] ?? '';
            if ($c1 === '' || $c2 === '' || $c1 === $c2) continue;
            if (count($route) >= 2 && $c1 === $route[count($route) - 2] && $c2 === $route[count($route) - 1]) continue;
            if (empty($route) || end($route) !== $c1) $route[] = $c1;
            if (end($route) !== $c2) $route[] = $c2;
        }
        if (count($route) === 4 && $route[1] === $route[3] && $route[0] !== $route[2]) {
            $route = [$route[0], $route[2], $route[1]];
        }
        if (count($route) >= 2 && count($route) <= 6) {
            return implode('/', $route);
        }
    }
    if (preg_match('/\b[A-Z0-9]{2}-?\d{2,4}\s+(' . $city_alt . ')\s+(' . $city_alt . ')\b/i', $itinerary_text, $cm2)) {
        $c1 = $city_iata_map[strtolower($cm2[1])] ?? '';
        $c2 = $city_iata_map[strtolower($cm2[2])] ?? '';
        if ($c1 !== '' && $c2 !== '' && $c1 !== $c2) {
            return $c1 . '/' . $c2;
        }
    }
    if (preg_match_all('/\b(' . $city_alt . ')\b[\s\S]{1,120}?\b(' . $city_alt . ')\b/i', $itinerary_text, $cm3_all, PREG_SET_ORDER)) {
        $route = [];
        foreach ($cm3_all as $cm3) {
            $c1 = $city_iata_map[strtolower($cm3[1])] ?? '';
            $c2 = $city_iata_map[strtolower($cm3[2])] ?? '';
            if ($c1 === '' || $c2 === '' || $c1 === $c2) continue;
            if (count($route) >= 2 && $c1 === $route[count($route) - 2] && $c2 === $route[count($route) - 1]) continue;
            if (empty($route) || end($route) !== $c1) $route[] = $c1;
            if (end($route) !== $c2) $route[] = $c2;
        }
        if (count($route) >= 2 && count($route) <= 6) {
            return implode('/', $route);
        }
    }

    // 5. Time + IATA airport code sequence (e.g. Qatar Airways web confirmation: "03:30 DOH ... 14:10 BKK ... 19:05 BKK ... 22:00 DOH")
    if (preg_match_all('/\b\d{1,2}:\d{2}\s*(?:HRS|AM|PM)?\s+([A-Z]{3})\b/', strtoupper($itinerary_text), $tm) && count($tm[1]) >= 2) {
        $route = [];
        foreach ($tm[1] as $code) {
            if (in_array($code, $iata_stopwords, true)) continue;
            if (empty($route) || end($route) !== $code) {
                if (count($route) >= 3 && $code === $route[1] && !preg_match('/\bReturn\b/i', $itinerary_text)) {
                    continue;
                }
                $route[] = $code;
            }
        }
        if (count($route) === 4 && $route[1] === $route[3] && $route[0] !== $route[2]) {
            $route = [$route[0], $route[2], $route[1]];
        }
        if (count($route) >= 2 && count($route) <= 6) {
            return implode('/', $route);
        }
    }

    // 5d. City-pair text (e.g. "Doha - Kochi" or "QP-506 Doha Kochi")
    $city_iata_map = [
        'doha' => 'DOH', 'kuwait' => 'KWI', 'dubai' => 'DXB', 'sharjah' => 'SHJ', 'abu dhabi' => 'AUH',
        'ras al khaimah' => 'RKT', 'riyadh' => 'RUH', 'jeddah' => 'JED', 'dammam' => 'DMM', 'madinah' => 'MED',
        'bahrain' => 'BAH', 'muscat' => 'MCT', 'salalah' => 'SLL', 'cairo' => 'CAI', 'alexandria' => 'HBE',
        'kabul' => 'KBL', 'islamabad' => 'ISB', 'lahore' => 'LHE', 'karachi' => 'KHI', 'peshawar' => 'PEW',
        'faisalabad' => 'LYP', 'sialkot' => 'SKT', 'multan' => 'MUX', 'mumbai' => 'BOM', 'delhi' => 'DEL',
        'kochi' => 'COK', 'kozhikode' => 'CCJ', 'calicut' => 'CCJ', 'trivandrum' => 'TRV', 'chennai' => 'MAA',
        'hyderabad' => 'HYD', 'bengaluru' => 'BLR', 'bangalore' => 'BLR', 'dhaka' => 'DAC', 'chittagong' => 'CGP',
        'kathmandu' => 'KTM', 'colombo' => 'CMB', 'manila' => 'MNL', 'bangkok' => 'BKK', 'baku' => 'GYD',
        'istanbul' => 'IST', 'london' => 'LHR', 'amman' => 'AMM', 'beirut' => 'BEY', 'khartoum' => 'KRT',
        'rajahmundry' => 'RJA', 'vijayawada' => 'VGA', 'visakhapatnam' => 'VTZ', 'vizag' => 'VTZ',
        'tirupati' => 'TIR', 'goa' => 'GOI', 'pune' => 'PNQ', 'ahmedabad' => 'AMD', 'lucknow' => 'LKO',
        'jaipur' => 'JAI', 'kannur' => 'CNN', 'mangalore' => 'IXE', 'mangaluru' => 'IXE', 'coimbatore' => 'CJB',
        'madurai' => 'IXM', 'tiruchirappalli' => 'TRZ', 'trichy' => 'TRZ', 'nagpur' => 'NAG', 'patna' => 'PAT',
        'guwahati' => 'GAU', 'kolkata' => 'CCU', 'bhubaneswar' => 'BBI', 'indore' => 'IDR', 'varanasi' => 'VNS',
        'amritsar' => 'ATQ', 'chandigarh' => 'IXC', 'srinagar' => 'SXR',
        'hamad international airport' => 'DOH', 'tribhuvan international airport' => 'KTM',
    ];
    $city_alt = implode('|', array_map(static function ($k) {
        return preg_quote($k, '/');
    }, array_keys($city_iata_map)));
    if (preg_match_all('/\b(' . $city_alt . ')(?:[^\r\n]{0,30}?\bto\b|[ \t]*(?:->|→|>|~|=|\+|to|-|–|—|[^A-Za-z0-9\r\n]{1,4})?)[ \t]+(' . $city_alt . ')\b/iu', $itinerary_text, $cm_all, PREG_SET_ORDER)) {
        $route = [];
        foreach ($cm_all as $cm) {
            $c1 = $city_iata_map[strtolower($cm[1])] ?? '';
            $c2 = $city_iata_map[strtolower($cm[2])] ?? '';
            if ($c1 === '' || $c2 === '' || $c1 === $c2) continue;
            if (count($route) >= 2 && $c1 === $route[count($route) - 2] && $c2 === $route[count($route) - 1]) continue;
            if (empty($route) || end($route) !== $c1) $route[] = $c1;
            if (end($route) !== $c2) $route[] = $c2;
        }
        if (count($route) === 4 && $route[1] === $route[3] && $route[0] !== $route[2]) {
            $route = [$route[0], $route[2], $route[1]];
        }
        if (count($route) >= 2 && count($route) <= 6) {
            return implode('/', $route);
        }
    }
    if (preg_match('/\b[A-Z0-9]{2}-?\d{2,4}\s+(' . $city_alt . ')\s+(' . $city_alt . ')\b/i', $itinerary_text, $cm2)) {
        $c1 = $city_iata_map[strtolower($cm2[1])] ?? '';
        $c2 = $city_iata_map[strtolower($cm2[2])] ?? '';
        if ($c1 !== '' && $c2 !== '' && $c1 !== $c2) {
            return $c1 . '/' . $c2;
        }
    }
    if (preg_match_all('/\b(' . $city_alt . ')\b[\s\S]{1,120}?\b(' . $city_alt . ')\b/i', $itinerary_text, $cm3_all, PREG_SET_ORDER)) {
        $route = [];
        foreach ($cm3_all as $cm3) {
            $c1 = $city_iata_map[strtolower($cm3[1])] ?? '';
            $c2 = $city_iata_map[strtolower($cm3[2])] ?? '';
            if ($c1 === '' || $c2 === '' || $c1 === $c2) continue;
            if (count($route) >= 2 && $c1 === $route[count($route) - 2] && $c2 === $route[count($route) - 1]) continue;
            if (empty($route) || end($route) !== $c1) $route[] = $c1;
            if (end($route) !== $c2) $route[] = $c2;
        }
        if (count($route) >= 2 && count($route) <= 6) {
            return implode('/', $route);
        }
    }

    // 5b. IATA code followed by city and YYYY-MM-DD, or flight-number leg blocks (e.g. Air Arabia "G9-082 DOH ... GYD", "G9-306 GYD ... DOH")
    if (preg_match_all('/\b([A-Z]{3})\b(?=\s*\r?\n\s*[A-Za-z][A-Za-z ]{1,25}\s*\r?\n\s*20\d{2}-\d{2}-\d{2}\b)/', strtoupper($itinerary_text), $ym) && count($ym[1]) >= 2) {
        $route = [];
        foreach ($ym[1] as $code) {
            if (in_array($code, $iata_stopwords, true)) continue;
            if (empty($route) || end($route) !== $code) {
                if (count($route) >= 3 && $code === $route[1] && !preg_match('/\bReturn\b/i', $itinerary_text)) {
                    continue;
                }
                $route[] = $code;
            }
        }
        if (count($route) === 4 && $route[1] === $route[3] && $route[0] !== $route[2]) {
            $route = [$route[0], $route[2], $route[1]];
        }
        if (count($route) >= 2 && count($route) <= 6) {
            return implode('/', $route);
        }
    }

    // 5d. City-pair text (e.g. "Doha - Kochi" or "QP-506 Doha Kochi")
    $city_iata_map = [
        'doha' => 'DOH', 'kuwait' => 'KWI', 'dubai' => 'DXB', 'sharjah' => 'SHJ', 'abu dhabi' => 'AUH',
        'ras al khaimah' => 'RKT', 'riyadh' => 'RUH', 'jeddah' => 'JED', 'dammam' => 'DMM', 'madinah' => 'MED',
        'bahrain' => 'BAH', 'muscat' => 'MCT', 'salalah' => 'SLL', 'cairo' => 'CAI', 'alexandria' => 'HBE',
        'kabul' => 'KBL', 'islamabad' => 'ISB', 'lahore' => 'LHE', 'karachi' => 'KHI', 'peshawar' => 'PEW',
        'faisalabad' => 'LYP', 'sialkot' => 'SKT', 'multan' => 'MUX', 'mumbai' => 'BOM', 'delhi' => 'DEL',
        'kochi' => 'COK', 'kozhikode' => 'CCJ', 'calicut' => 'CCJ', 'trivandrum' => 'TRV', 'chennai' => 'MAA',
        'hyderabad' => 'HYD', 'bengaluru' => 'BLR', 'bangalore' => 'BLR', 'dhaka' => 'DAC', 'chittagong' => 'CGP',
        'kathmandu' => 'KTM', 'colombo' => 'CMB', 'manila' => 'MNL', 'bangkok' => 'BKK', 'baku' => 'GYD',
        'istanbul' => 'IST', 'london' => 'LHR', 'amman' => 'AMM', 'beirut' => 'BEY', 'khartoum' => 'KRT',
        'rajahmundry' => 'RJA', 'vijayawada' => 'VGA', 'visakhapatnam' => 'VTZ', 'vizag' => 'VTZ',
        'tirupati' => 'TIR', 'goa' => 'GOI', 'pune' => 'PNQ', 'ahmedabad' => 'AMD', 'lucknow' => 'LKO',
        'jaipur' => 'JAI', 'kannur' => 'CNN', 'mangalore' => 'IXE', 'mangaluru' => 'IXE', 'coimbatore' => 'CJB',
        'madurai' => 'IXM', 'tiruchirappalli' => 'TRZ', 'trichy' => 'TRZ', 'nagpur' => 'NAG', 'patna' => 'PAT',
        'guwahati' => 'GAU', 'kolkata' => 'CCU', 'bhubaneswar' => 'BBI', 'indore' => 'IDR', 'varanasi' => 'VNS',
        'amritsar' => 'ATQ', 'chandigarh' => 'IXC', 'srinagar' => 'SXR',
        'hamad international airport' => 'DOH', 'tribhuvan international airport' => 'KTM',
    ];
    $city_alt = implode('|', array_map(static function ($k) {
        return preg_quote($k, '/');
    }, array_keys($city_iata_map)));
    if (preg_match_all('/\b(' . $city_alt . ')(?:[^\r\n]{0,30}?\bto\b|[ \t]*(?:->|→|>|~|=|\+|to|-|–|—|[^A-Za-z0-9\r\n]{1,4})?)[ \t]+(' . $city_alt . ')\b/iu', $itinerary_text, $cm_all, PREG_SET_ORDER)) {
        $route = [];
        foreach ($cm_all as $cm) {
            $c1 = $city_iata_map[strtolower($cm[1])] ?? '';
            $c2 = $city_iata_map[strtolower($cm[2])] ?? '';
            if ($c1 === '' || $c2 === '' || $c1 === $c2) continue;
            if (count($route) >= 2 && $c1 === $route[count($route) - 2] && $c2 === $route[count($route) - 1]) continue;
            if (empty($route) || end($route) !== $c1) $route[] = $c1;
            if (end($route) !== $c2) $route[] = $c2;
        }
        if (count($route) === 4 && $route[1] === $route[3] && $route[0] !== $route[2]) {
            $route = [$route[0], $route[2], $route[1]];
        }
        if (count($route) >= 2 && count($route) <= 6) {
            return implode('/', $route);
        }
    }
    if (preg_match('/\b[A-Z0-9]{2}-?\d{2,4}\s+(' . $city_alt . ')\s+(' . $city_alt . ')\b/i', $itinerary_text, $cm2)) {
        $c1 = $city_iata_map[strtolower($cm2[1])] ?? '';
        $c2 = $city_iata_map[strtolower($cm2[2])] ?? '';
        if ($c1 !== '' && $c2 !== '' && $c1 !== $c2) {
            return $c1 . '/' . $c2;
        }
    }
    if (preg_match_all('/\b(' . $city_alt . ')\b[\s\S]{1,120}?\b(' . $city_alt . ')\b/i', $itinerary_text, $cm3_all, PREG_SET_ORDER)) {
        $route = [];
        foreach ($cm3_all as $cm3) {
            $c1 = $city_iata_map[strtolower($cm3[1])] ?? '';
            $c2 = $city_iata_map[strtolower($cm3[2])] ?? '';
            if ($c1 === '' || $c2 === '' || $c1 === $c2) continue;
            if (count($route) >= 2 && $c1 === $route[count($route) - 2] && $c2 === $route[count($route) - 1]) continue;
            if (empty($route) || end($route) !== $c1) $route[] = $c1;
            if (end($route) !== $c2) $route[] = $c2;
        }
        if (count($route) >= 2 && count($route) <= 6) {
            return implode('/', $route);
        }
    }
    if (preg_match_all('/\b[A-Z0-9]{2}-\d{2,4}\b[\s\S]{0,120}?\b([A-Z]{3})\b[\s\S]{0,80}?\b([A-Z]{3})\b/', strtoupper($itinerary_text), $fn_legs, PREG_SET_ORDER) && count($fn_legs) >= 1) {
        $route = [];
        foreach ($fn_legs as $lg) {
            if (in_array($lg[1], $iata_stopwords, true) || in_array($lg[2], $iata_stopwords, true) || $lg[1] === $lg[2]) continue;
            if (empty($route) || end($route) !== $lg[1]) $route[] = $lg[1];
            if (end($route) !== $lg[2]) $route[] = $lg[2];
        }
        if (count($route) === 4 && $route[1] === $route[3] && $route[0] !== $route[2]) {
            $route = [$route[0], $route[2], $route[1]];
        }
        if (count($route) >= 2 && count($route) <= 6) {
            return implode('/', $route);
        }
    }

    // 5d. City-pair text (e.g. "Doha - Kochi" or "QP-506 Doha Kochi")
    $city_iata_map = [
        'doha' => 'DOH', 'kuwait' => 'KWI', 'dubai' => 'DXB', 'sharjah' => 'SHJ', 'abu dhabi' => 'AUH',
        'ras al khaimah' => 'RKT', 'riyadh' => 'RUH', 'jeddah' => 'JED', 'dammam' => 'DMM', 'madinah' => 'MED',
        'bahrain' => 'BAH', 'muscat' => 'MCT', 'salalah' => 'SLL', 'cairo' => 'CAI', 'alexandria' => 'HBE',
        'kabul' => 'KBL', 'islamabad' => 'ISB', 'lahore' => 'LHE', 'karachi' => 'KHI', 'peshawar' => 'PEW',
        'faisalabad' => 'LYP', 'sialkot' => 'SKT', 'multan' => 'MUX', 'mumbai' => 'BOM', 'delhi' => 'DEL',
        'kochi' => 'COK', 'kozhikode' => 'CCJ', 'calicut' => 'CCJ', 'trivandrum' => 'TRV', 'chennai' => 'MAA',
        'hyderabad' => 'HYD', 'bengaluru' => 'BLR', 'bangalore' => 'BLR', 'dhaka' => 'DAC', 'chittagong' => 'CGP',
        'kathmandu' => 'KTM', 'colombo' => 'CMB', 'manila' => 'MNL', 'bangkok' => 'BKK', 'baku' => 'GYD',
        'istanbul' => 'IST', 'london' => 'LHR', 'amman' => 'AMM', 'beirut' => 'BEY', 'khartoum' => 'KRT',
        'rajahmundry' => 'RJA', 'vijayawada' => 'VGA', 'visakhapatnam' => 'VTZ', 'vizag' => 'VTZ',
        'tirupati' => 'TIR', 'goa' => 'GOI', 'pune' => 'PNQ', 'ahmedabad' => 'AMD', 'lucknow' => 'LKO',
        'jaipur' => 'JAI', 'kannur' => 'CNN', 'mangalore' => 'IXE', 'mangaluru' => 'IXE', 'coimbatore' => 'CJB',
        'madurai' => 'IXM', 'tiruchirappalli' => 'TRZ', 'trichy' => 'TRZ', 'nagpur' => 'NAG', 'patna' => 'PAT',
        'guwahati' => 'GAU', 'kolkata' => 'CCU', 'bhubaneswar' => 'BBI', 'indore' => 'IDR', 'varanasi' => 'VNS',
        'amritsar' => 'ATQ', 'chandigarh' => 'IXC', 'srinagar' => 'SXR',
        'hamad international airport' => 'DOH', 'tribhuvan international airport' => 'KTM',
    ];
    $city_alt = implode('|', array_map(static function ($k) {
        return preg_quote($k, '/');
    }, array_keys($city_iata_map)));
    if (preg_match_all('/\b(' . $city_alt . ')(?:[^\r\n]{0,30}?\bto\b|[ \t]*(?:->|→|>|~|=|\+|to|-|–|—|[^A-Za-z0-9\r\n]{1,4})?)[ \t]+(' . $city_alt . ')\b/iu', $itinerary_text, $cm_all, PREG_SET_ORDER)) {
        $route = [];
        foreach ($cm_all as $cm) {
            $c1 = $city_iata_map[strtolower($cm[1])] ?? '';
            $c2 = $city_iata_map[strtolower($cm[2])] ?? '';
            if ($c1 === '' || $c2 === '' || $c1 === $c2) continue;
            if (count($route) >= 2 && $c1 === $route[count($route) - 2] && $c2 === $route[count($route) - 1]) continue;
            if (empty($route) || end($route) !== $c1) $route[] = $c1;
            if (end($route) !== $c2) $route[] = $c2;
        }
        if (count($route) === 4 && $route[1] === $route[3] && $route[0] !== $route[2]) {
            $route = [$route[0], $route[2], $route[1]];
        }
        if (count($route) >= 2 && count($route) <= 6) {
            return implode('/', $route);
        }
    }
    if (preg_match('/\b[A-Z0-9]{2}-?\d{2,4}\s+(' . $city_alt . ')\s+(' . $city_alt . ')\b/i', $itinerary_text, $cm2)) {
        $c1 = $city_iata_map[strtolower($cm2[1])] ?? '';
        $c2 = $city_iata_map[strtolower($cm2[2])] ?? '';
        if ($c1 !== '' && $c2 !== '' && $c1 !== $c2) {
            return $c1 . '/' . $c2;
        }
    }
    if (preg_match_all('/\b(' . $city_alt . ')\b[\s\S]{1,120}?\b(' . $city_alt . ')\b/i', $itinerary_text, $cm3_all, PREG_SET_ORDER)) {
        $route = [];
        foreach ($cm3_all as $cm3) {
            $c1 = $city_iata_map[strtolower($cm3[1])] ?? '';
            $c2 = $city_iata_map[strtolower($cm3[2])] ?? '';
            if ($c1 === '' || $c2 === '' || $c1 === $c2) continue;
            if (count($route) >= 2 && $c1 === $route[count($route) - 2] && $c2 === $route[count($route) - 1]) continue;
            if (empty($route) || end($route) !== $c1) $route[] = $c1;
            if (end($route) !== $c2) $route[] = $c2;
        }
        if (count($route) >= 2 && count($route) <= 6) {
            return implode('/', $route);
        }
    }

    // 5c. ONWARD / RETURN city-pair headers (e.g. "ONWARD Doha -> Kuwait" / "RETURN Kuwait -> Doha")
    if (preg_match_all('/\b(?:ONWARD|RETURN)\s+([A-Za-z ]{3,25}?)\s*(?:->|→|to|-|>)\s*([A-Za-z ]{3,25}?)(?=\s*\r?\n|$)/im', $itinerary_text, $or_m, PREG_SET_ORDER)) {
        $city_iata = [
            'doha' => 'DOH', 'kuwait' => 'KWI', 'dubai' => 'DXB', 'sharjah' => 'SHJ', 'abu dhabi' => 'AUH',
            'ras al khaimah' => 'RKT', 'riyadh' => 'RUH', 'jeddah' => 'JED', 'dammam' => 'DMM', 'madinah' => 'MED',
            'bahrain' => 'BAH', 'muscat' => 'MCT', 'salalah' => 'SLL', 'cairo' => 'CAI', 'alexandria' => 'HBE',
            'kabul' => 'KBL', 'islamabad' => 'ISB', 'lahore' => 'LHE', 'karachi' => 'KHI', 'peshawar' => 'PEW',
            'faisalabad' => 'LYP', 'sialkot' => 'SKT', 'multan' => 'MUX', 'mumbai' => 'BOM', 'delhi' => 'DEL',
            'kochi' => 'COK', 'kozhikode' => 'CCJ', 'calicut' => 'CCJ', 'trivandrum' => 'TRV', 'chennai' => 'MAA',
            'hyderabad' => 'HYD', 'bengaluru' => 'BLR', 'bangalore' => 'BLR', 'dhaka' => 'DAC', 'chittagong' => 'CGP',
            'kathmandu' => 'KTM', 'colombo' => 'CMB', 'manila' => 'MNL', 'bangkok' => 'BKK', 'baku' => 'GYD',
            'istanbul' => 'IST', 'london' => 'LHR', 'amman' => 'AMM', 'beirut' => 'BEY', 'khartoum' => 'KRT',
        ];
        $route = [];
        foreach ($or_m as $om) {
            $k1 = strtolower(trim($om[1]));
            $k2 = strtolower(trim($om[2]));
            $c1 = $city_iata[$k1] ?? '';
            $c2 = $city_iata[$k2] ?? '';
            if ($c1 === '' || $c2 === '' || $c1 === $c2) continue;
            if (count($route) >= 2 && $c1 === $route[count($route) - 2] && $c2 === $route[count($route) - 1]) continue;
            if (empty($route) || end($route) !== $c1) $route[] = $c1;
            if (end($route) !== $c2) $route[] = $c2;
        }
        if (count($route) === 4 && $route[1] === $route[3] && $route[0] !== $route[2]) {
            $route = [$route[0], $route[2], $route[1]];
        }
        if (count($route) >= 2 && count($route) <= 6) {
            return implode('/', $route);
        }
    }

    // 5d. City-pair text (e.g. "Doha - Kochi" or "QP-506 Doha Kochi")
    $city_iata_map = [
        'doha' => 'DOH', 'kuwait' => 'KWI', 'dubai' => 'DXB', 'sharjah' => 'SHJ', 'abu dhabi' => 'AUH',
        'ras al khaimah' => 'RKT', 'riyadh' => 'RUH', 'jeddah' => 'JED', 'dammam' => 'DMM', 'madinah' => 'MED',
        'bahrain' => 'BAH', 'muscat' => 'MCT', 'salalah' => 'SLL', 'cairo' => 'CAI', 'alexandria' => 'HBE',
        'kabul' => 'KBL', 'islamabad' => 'ISB', 'lahore' => 'LHE', 'karachi' => 'KHI', 'peshawar' => 'PEW',
        'faisalabad' => 'LYP', 'sialkot' => 'SKT', 'multan' => 'MUX', 'mumbai' => 'BOM', 'delhi' => 'DEL',
        'kochi' => 'COK', 'kozhikode' => 'CCJ', 'calicut' => 'CCJ', 'trivandrum' => 'TRV', 'chennai' => 'MAA',
        'hyderabad' => 'HYD', 'bengaluru' => 'BLR', 'bangalore' => 'BLR', 'dhaka' => 'DAC', 'chittagong' => 'CGP',
        'kathmandu' => 'KTM', 'colombo' => 'CMB', 'manila' => 'MNL', 'bangkok' => 'BKK', 'baku' => 'GYD',
        'istanbul' => 'IST', 'london' => 'LHR', 'amman' => 'AMM', 'beirut' => 'BEY', 'khartoum' => 'KRT',
        'rajahmundry' => 'RJA', 'vijayawada' => 'VGA', 'visakhapatnam' => 'VTZ', 'vizag' => 'VTZ',
        'tirupati' => 'TIR', 'goa' => 'GOI', 'pune' => 'PNQ', 'ahmedabad' => 'AMD', 'lucknow' => 'LKO',
        'jaipur' => 'JAI', 'kannur' => 'CNN', 'mangalore' => 'IXE', 'mangaluru' => 'IXE', 'coimbatore' => 'CJB',
        'madurai' => 'IXM', 'tiruchirappalli' => 'TRZ', 'trichy' => 'TRZ', 'nagpur' => 'NAG', 'patna' => 'PAT',
        'guwahati' => 'GAU', 'kolkata' => 'CCU', 'bhubaneswar' => 'BBI', 'indore' => 'IDR', 'varanasi' => 'VNS',
        'amritsar' => 'ATQ', 'chandigarh' => 'IXC', 'srinagar' => 'SXR',
        'hamad international airport' => 'DOH', 'tribhuvan international airport' => 'KTM',
    ];
    $city_alt = implode('|', array_map(static function ($k) {
        return preg_quote($k, '/');
    }, array_keys($city_iata_map)));
    if (preg_match_all('/\b(' . $city_alt . ')(?:[^\r\n]{0,30}?\bto\b|[ \t]*(?:->|→|>|~|=|\+|to|-|–|—|[^A-Za-z0-9\r\n]{1,4})?)[ \t]+(' . $city_alt . ')\b/iu', $itinerary_text, $cm_all, PREG_SET_ORDER)) {
        $route = [];
        foreach ($cm_all as $cm) {
            $c1 = $city_iata_map[strtolower($cm[1])] ?? '';
            $c2 = $city_iata_map[strtolower($cm[2])] ?? '';
            if ($c1 === '' || $c2 === '' || $c1 === $c2) continue;
            if (count($route) >= 2 && $c1 === $route[count($route) - 2] && $c2 === $route[count($route) - 1]) continue;
            if (empty($route) || end($route) !== $c1) $route[] = $c1;
            if (end($route) !== $c2) $route[] = $c2;
        }
        if (count($route) === 4 && $route[1] === $route[3] && $route[0] !== $route[2]) {
            $route = [$route[0], $route[2], $route[1]];
        }
        if (count($route) >= 2 && count($route) <= 6) {
            return implode('/', $route);
        }
    }
    if (preg_match('/\b[A-Z0-9]{2}-?\d{2,4}\s+(' . $city_alt . ')\s+(' . $city_alt . ')\b/i', $itinerary_text, $cm2)) {
        $c1 = $city_iata_map[strtolower($cm2[1])] ?? '';
        $c2 = $city_iata_map[strtolower($cm2[2])] ?? '';
        if ($c1 !== '' && $c2 !== '' && $c1 !== $c2) {
            return $c1 . '/' . $c2;
        }
    }
    if (preg_match_all('/\b(' . $city_alt . ')\b[\s\S]{1,120}?\b(' . $city_alt . ')\b/i', $itinerary_text, $cm3_all, PREG_SET_ORDER)) {
        $route = [];
        foreach ($cm3_all as $cm3) {
            $c1 = $city_iata_map[strtolower($cm3[1])] ?? '';
            $c2 = $city_iata_map[strtolower($cm3[2])] ?? '';
            if ($c1 === '' || $c2 === '' || $c1 === $c2) continue;
            if (count($route) >= 2 && $c1 === $route[count($route) - 2] && $c2 === $route[count($route) - 1]) continue;
            if (empty($route) || end($route) !== $c1) $route[] = $c1;
            if (end($route) !== $c2) $route[] = $c2;
        }
        if (count($route) >= 2 && count($route) <= 6) {
            return implode('/', $route);
        }
    }

    // 5e. Full airport name sequence (e.g. "Hamad International Airport ... Kuwait International Airport ... Islamabad International Airport")
    $airport_names = [
        'hamad international' => 'DOH', 'kuwait international' => 'KWI', 'islamabad international' => 'ISB',
        'dubai international' => 'DXB', 'sharjah international' => 'SHJ', 'abu dhabi international' => 'AUH',
        'zayed international' => 'AUH', 'king khalid' => 'RUH', 'king abdulaziz' => 'JED', 'king fahd' => 'DMM',
        'bahrain international' => 'BAH', 'muscat international' => 'MCT', 'jinnah international' => 'KHI',
        'allama iqbal' => 'LHE', 'bacha khan' => 'PEW', 'faisalabad international' => 'LYP',
        'cochin international' => 'COK', 'chhatrapati shivaji' => 'BOM', 'indira gandhi' => 'DEL',
        'addis ababa' => 'ADD', 'suvarnabhumi' => 'BKK', 'heydar aliyev' => 'GYD',
    ];
    $ap_alt = implode('|', array_map(static function ($k) { return preg_quote($k, '/'); }, array_keys($airport_names)));
    if (preg_match_all('/\b(' . $ap_alt . ')\b/i', $itinerary_text, $ap_m)) {
        $route = [];
        foreach ($ap_m[1] as $ap_raw) {
            $code = $airport_names[strtolower($ap_raw)] ?? '';
            if ($code === '') continue;
            if (empty($route) || end($route) !== $code) {
                if (count($route) >= 3 && $code === $route[1] && !preg_match('/\bReturn\b/i', $itinerary_text)) {
                    continue;
                }
                $route[] = $code;
            }
        }
        if (count($route) === 4 && $route[1] === $route[3] && $route[0] !== $route[2]) {
            $route = [$route[0], $route[2], $route[1]];
        }
        if (count($route) >= 2 && count($route) <= 6) {
            return implode('/', $route);
        }
    }

    $ocr_from = strtoupper(trim((string) $ocr_from));
    $ocr_to = strtoupper(trim((string) $ocr_to));
    if (in_array($ocr_from, $iata_stopwords, true)) $ocr_from = '';
    if (in_array($ocr_to, $iata_stopwords, true)) $ocr_to = '';

    return ($ocr_from !== '' && $ocr_to !== '' && $ocr_from !== $ocr_to) ? ($ocr_from . '/' . $ocr_to) : ($ocr_from ?: $ocr_to);
}

function build_ocr_item_payload($text, $detected_type = '') {
    $p_passenger = val($text, 'Passenger');
    if (!empty($p_passenger)) {
        $p_passenger = trim(preg_replace('/\s+\bPASSENGER(?:\s+NAME?)?\b.*$/i', '', (string) $p_passenger));
    }
    if (empty($p_passenger) && !empty($text)) {
        if (preg_match('/\bFirst\s*Name\s*[:;#|>\-]?\s*([A-Za-z][A-Za-z .\'-]{1,35})/i', $text, $fnm)
            && preg_match('/\bLast\s*Name\s*[:;#|>\-]?\s*([A-Za-z][A-Za-z .\'-]{1,35})/i', $text, $lnm)) {
            $cand_fl = clean_ocr_value($fnm[1] . ' ' . $lnm[1]);
            if ($cand_fl !== '' && !preg_match('/^Great\s+Wall$/i', $cand_fl) && td_is_valid_passenger_name($cand_fl)) {
                $p_passenger = $cand_fl;
            }
        }
    }
    if (empty($p_passenger) && !empty($text)) {
        if (preg_match('/\b(?:Mr|Mrs|Ms|Miss|Mstr)\.?[ \t]+([a-zA-Z][a-zA-Z \t.\-]{3,})/i', $text, $m)) {
            $cand = clean_ocr_value($m[1]);
            if (td_is_valid_passenger_name($cand)) {
                $p_passenger = $cand;
            }
        }
    }
    if (empty($p_passenger) && !empty($text)) {
        $first_line = trim(explode("\n", $text)[0]);
        if (strlen($first_line) >= 3 && strlen($first_line) <= 45 && !preg_match('/[:=0-9]/', $first_line) && !preg_match('/\b(?:overview|details|summary|booking|pnr|airline|flight|date|from|to|class|seat|cabin|economy|baggage|pax|passenger)\b/i', $first_line)) {
            $cand_first = clean_ocr_value($first_line);
            if (td_is_valid_passenger_name($cand_first)) {
                $p_passenger = $cand_first;
            }
        }
    }
    $ticket_no = val($text, 'Ticket');
    if (empty($ticket_no)) {
        $text_no_pin = preg_replace([
            '/\bPIN\s*[:#-]?\s*[0-9]{8,16}\b/i',
            '/\+\d{1,4}[-\s]*\d{6,14}\b/',
            '/\b(?:Phone|Tel|Mobile|Contact|Call|Chat|WhatsApp|Fax)\b[^\r\n]{0,45}/i',
        ], '', $text);
        if (preg_match('/\b([0-9]{13})\b/', $text_no_pin, $tm) || preg_match('/\b([0-9]{10,16})\b/', $text_no_pin, $tm)) {
            $ticket_no = $tm[1];
        }
    }
    $ocr_from = val($text, 'From');
    $ocr_to = val($text, 'To');
    $ocr_sector = extract_flight_sector($text, $ocr_from, $ocr_to);
    $dep_date_raw = val($text, 'Departure Date');
    $dep_date_val = ($dep_date_raw && ($t = strtotime($dep_date_raw))) ? date('Y-m-d', $t) : '';
    $arr_date_raw = val($text, 'Arrival Date');
    $arr_date_val = ($arr_date_raw && ($t = strtotime($arr_date_raw))) ? date('Y-m-d', $t) : '';
    if ($arr_date_val !== '' && !preg_match('/\b(?:Return\s+flight|Inbound|Round\s*trip)\b/i', $text)) {
        $sector_parts = array_values(array_filter(explode('/', (string) $ocr_sector)));
        $is_one_way_sector = count($sector_parts) >= 2 && strtoupper($sector_parts[0]) !== strtoupper(end($sector_parts));
        if ($is_one_way_sector || preg_match('/\b(?:Transit\s+in|Layover)\b/i', $text) || ($arr_date_val === $dep_date_val && substr_count((string) $ocr_sector, '/') === 1)) {
            $arr_date_val = '';
        }
    }
    $hotel_ocr = extract_hotel_document_fields($text);
    $visa_ocr = extract_visa_document_fields($text);
    $insurance_ocr = extract_insurance_document_fields($text);

    $traveler_pairs = function_exists('td_extract_traveler_table_rows')
        ? td_extract_traveler_table_rows($text)
        : [];
    $passenger_pairs = function_exists('td_extract_galileo_ticket_list_pairs')
        ? td_extract_galileo_ticket_list_pairs($text)
        : [];
    if (empty($passenger_pairs) && !empty($traveler_pairs)) {
        $passenger_pairs = $traveler_pairs;
    }
    $passenger_options = [];
    if (count($passenger_pairs) >= 2) {
        $passenger_options = array_map(static function ($p) { return $p['name']; }, $passenger_pairs);
        $p_passenger = implode(', ', $passenger_options);
    } elseif (count($passenger_pairs) === 1) {
        $p_passenger = $passenger_pairs[0]['name'];
        if (!empty($passenger_pairs[0]['ticket'])) {
            $ticket_no = $passenger_pairs[0]['ticket'];
        }
    } elseif ($p_passenger !== '' && strpos($p_passenger, ',') !== false) {
        $passenger_options = array_values(array_filter(array_map('trim', explode(',', $p_passenger)), function ($v) {
            return $v !== '';
        }));
    }

    return [
        'service_type' => $detected_type,
        'passenger_options' => $passenger_options,
        'passenger_pairs' => $passenger_pairs,
        'fields' => [
            'passenger_name' => $p_passenger,
            'ticket_number' => $ticket_no,
            'pnr' => val($text, 'PNR'),
            'airline_name' => function_exists('td_resolve_airline_name') ? td_resolve_airline_name(val($text, 'Airline'), $ticket_no, val($text, 'Flight Number')) : val($text, 'Airline'),
            'sector' => $ocr_sector,
            'departure_date' => $dep_date_val,
            'arrival_date' => $arr_date_val,
            'flight_class' => val($text, 'Class') ?: 'Economy',
            'hotel_guest_names' => $hotel_ocr['guest_names'] ?? '',
            'hotel_confirmation_no' => $hotel_ocr['confirmation_no'] ?? '',
            'hotel_name' => $hotel_ocr['name'] ?? '',
            'hotel_room_type' => $hotel_ocr['room_type'] ?? '',
            'hotel_city' => $hotel_ocr['city'] ?? '',
            'hotel_country' => $hotel_ocr['country'] ?? '',
            'hotel_check_in' => $hotel_ocr['check_in'] ?? '',
            'hotel_check_out' => $hotel_ocr['check_out'] ?? '',
            'hotel_nights_count' => !empty($hotel_ocr['nights']) ? (int) $hotel_ocr['nights'] : '',
            'hotel_adults_count' => !empty($hotel_ocr['adults']) ? (int) $hotel_ocr['adults'] : '',
            'hotel_children_count' => !empty($hotel_ocr['children']) ? (int) $hotel_ocr['children'] : '',
            'hotel_infants_count' => !empty($hotel_ocr['infants']) ? (int) $hotel_ocr['infants'] : '',
            'visa_full_name' => $visa_ocr['full_name'] ?? '',
            'visa_app_no' => $visa_ocr['app_no'] ?? '',
            'visa_passport_no' => $visa_ocr['passport_no'] ?? '',
            'visa_type' => $visa_ocr['visa_type'] ?? '',
            'visa_country' => $visa_ocr['country'] ?? '',
            'visa_submission_date' => $visa_ocr['issue_date'] ?? '',
            'visa_delivery_date' => $visa_ocr['valid_until'] ?? '',
            'insurance_insured_name' => $insurance_ocr['insured_name'] ?? '',
            'insurance_policy_no' => $insurance_ocr['policy_no'] ?? '',
            'insurance_passport_no' => $insurance_ocr['passport_no'] ?? '',
            'insurance_coverage_type' => $insurance_ocr['coverage_type'] ?? '',
            'insurance_start_date' => $insurance_ocr['start_date'] ?? '',
            'insurance_end_date' => $insurance_ocr['end_date'] ?? '',
        ],
    ];
}

// Handle AJAX Existing Sale Search for Refund Mode
if (isset($_GET['ajax_search_sales'])) {
    td_ensure_schema($db);
    header('Content-Type: application/json; charset=utf-8');
    $q = trim((string) ($_GET['q'] ?? ''));
    $staff_scope = td_get_scope_context($db, false);
    echo json_encode(['status' => 'success', 'sales' => td_search_refundable_sales($db, $q, $staff_scope)]);
    exit;
}

// Handle Per-Item AJAX OCR Extraction
if (isset($_POST['ajax_extract_item'])) {
    @ini_set('display_errors', '0');
    ob_start();
    header('Content-Type: application/json; charset=utf-8');
    $client_ocr_text = trim((string) ($_POST['client_ocr_text'] ?? ''));
    $existing_ticket_path = trim((string) ($_POST['existing_ticket_path'] ?? ''));

    if ($client_ocr_text !== '' && $existing_ticket_path !== '' && !empty($_SESSION['verified_booking_documents'][$existing_ticket_path])) {
        $is_pdf_doc = strtolower(pathinfo($existing_ticket_path, PATHINFO_EXTENSION)) === 'pdf';
        $item_text = normalize_ticket_text($client_ocr_text, $is_pdf_doc);
        if (!$is_pdf_doc || strlen(preg_replace('/[^A-Za-z0-9]/', '', $item_text)) < 30) {
            $upload_real = realpath(__DIR__ . '/../../uploads/tickets');
            $existing_full = realpath(__DIR__ . '/../../' . ltrim($existing_ticket_path, '/'));
            if ($upload_real && $existing_full && strpos($existing_full, $upload_real) === 0 && is_file($existing_full)) {
                $srv_err = '';
                $srv_text = extract_ticket_text($existing_full, $upload_real, $srv_err);
                if (trim((string) $srv_text) !== '') {
                    $item_text .= "\n" . $srv_text;
                }
            }
        }
        $item_ticket_path = $existing_ticket_path;
        $orig_filename = basename((string) ($_POST['filename'] ?? $existing_ticket_path));
        $ocr_error = '';
    } elseif ($client_ocr_text !== '' && empty($_FILES['ticket']['name'])) {
        $item_text = normalize_ticket_text($client_ocr_text, false);
        $item_ticket_path = '';
        $orig_filename = 'Pasted text';
        $ocr_error = '';
    } else {
        $upload_extension = strtolower(pathinfo((string) ($_FILES['ticket']['name'] ?? ''), PATHINFO_EXTENSION));
        $allowed_document_extensions = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'tif', 'tiff'];
        if (!isset($_FILES['ticket']) || $_FILES['ticket']['error'] !== UPLOAD_ERR_OK || !in_array($upload_extension, $allowed_document_extensions, true)) {
            echo json_encode(['status' => 'error', 'message' => 'Please select a valid PDF or image file.']);
            exit;
        }
        if ((int) ($_FILES['ticket']['size'] ?? 0) > 10 * 1024 * 1024) {
            echo json_encode(['status' => 'error', 'message' => 'File is too large (max 10MB).']);
            exit;
        }

        $upload = __DIR__ . "/../../uploads/tickets/";
        if (!file_exists($upload)) {
            mkdir($upload, 0777, true);
        }
        $safe_orig = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string) $_FILES['ticket']['name']));
        $name = time() . "_" . uniqid() . "_" . $safe_orig;
        $target = $upload . $name;

        if (!move_uploaded_file($_FILES['ticket']['tmp_name'], $target)) {
            echo json_encode(['status' => 'error', 'message' => 'Failed to save uploaded file.']);
            exit;
        }

        $upload_real = realpath($upload);
        $ocr_error = "";
        $item_text = extract_ticket_text($target, $upload_real, $ocr_error);
        $item_ticket_path = "uploads/tickets/" . $name;
        $orig_filename = basename((string) $_FILES['ticket']['name']);
    }

    $detected = detect_document_type($item_text, $orig_filename);
    if (!array_key_exists($detected, $booking_service_types)) {
        $detected = '';
    }

    if (!isset($_SESSION['verified_booking_documents']) || !is_array($_SESSION['verified_booking_documents'])) {
        $_SESSION['verified_booking_documents'] = [];
    }
    if ($item_ticket_path !== '') {
        $_SESSION['verified_booking_documents'][$item_ticket_path] = true;
    }

    $sections = ($detected === 'ticket' && $item_text !== '') ? split_ocr_text_into_tickets($item_text) : [$item_text];
    $primary = build_ocr_item_payload($sections[0] ?? '', $detected);
    $extra_items = [];
    for ($s = 1; $s < count($sections); $s++) {
        $extra_items[] = build_ocr_item_payload($sections[$s], $detected);
    }

    $ocr_ok = trim($item_text) !== '';
    $pf = (!empty($primary['fields']) && is_array($primary['fields'])) ? $primary['fields'] : [];
    $has_extracted_fields = false;
    foreach ($pf as $fv) {
        if (trim((string) $fv) !== '') {
            $has_extracted_fields = true;
            break;
        }
    }
    $fields_incomplete = !$has_extracted_fields || ($detected === '');
    if (in_array($detected, ['visa', 'hayya'], true) && (trim((string) ($pf['visa_full_name'] ?? '')) === '' || (trim((string) ($pf['visa_app_no'] ?? '')) === '' && trim((string) ($pf['visa_passport_no'] ?? '')) === ''))) {
        $fields_incomplete = true;
    } elseif ($detected === 'ticket' && (trim((string) ($pf['passenger_name'] ?? '')) === '' || (trim((string) ($pf['pnr'] ?? '')) === '' && trim((string) ($pf['ticket_number'] ?? '')) === ''))) {
        $fields_incomplete = true;
    } elseif ($detected === 'hotel' && (trim((string) ($pf['hotel_name'] ?? '')) === '' || (trim((string) ($pf['hotel_guest_names'] ?? '')) === '' && trim((string) ($pf['hotel_confirmation_no'] ?? '')) === ''))) {
        $fields_incomplete = true;
    } elseif ($detected === 'insurance' && trim((string) ($pf['insurance_insured_name'] ?? '')) === '' && trim((string) ($pf['insurance_policy_no'] ?? '')) === '') {
        $fields_incomplete = true;
    }
    $server_lacks_tools = (stripos($ocr_error, 'Tesseract') !== false)
        || ($fields_incomplete && trim((string) ($_POST['client_ocr_text'] ?? '')) === '');
    $payload_json = json_encode([
        'status' => 'success',
        'ocr_ok' => $ocr_ok,
        'needs_client_ocr' => $server_lacks_tools,
        'message' => $ocr_ok ? 'Document extracted.' : ($ocr_error ?: 'OCR did not find readable text.'),
        'ticket_path' => $item_ticket_path,
        'filename' => $orig_filename,
        'primary' => $primary,
        'extra_items' => $extra_items,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    echo $payload_json !== false ? $payload_json : json_encode(['status' => 'error', 'message' => 'Failed to encode OCR response.']);
    exit;
}

// Handle Saving Booking to DB
if (isset($_POST["save_booking"])) {
    ensure_booking_remarks_column($db);

    $save_res = td_save_sale_bookings($db, $_POST, $booking_service_types, $booking_enquiry_id, $booking_enquiry);
    if (empty($save_res['ok'])) {
        if (!empty($save_res['enquiry_redirect']) && !(isset($_POST['ajax']) && $_POST['ajax'] == '1')) {
            header('Location: ../enquiry/view.php?id=' . (int) $save_res['enquiry_id'] . '&error=' . rawurlencode($save_res['message']));
            exit;
        }
        if (isset($_POST['ajax']) && $_POST['ajax'] == '1') {
            header('Content-Type: application/json');
            echo json_encode([
                'status' => !empty($save_res['duplicate']) ? 'duplicate' : 'error',
                'message' => $save_res['message'],
                'duplicate_info' => $save_res['duplicate_info'] ?? null,
            ]);
            exit;
        }
        $message = $save_res['message'];
        $message_type = "error";
    } else {
        $booking_id = (int) $save_res['booking_id'];
        $enquiry_id = (int) $save_res['enquiry_id'];
        if (isset($_POST['ajax']) && $_POST['ajax'] == '1') {
            header('Content-Type: application/json');
            echo json_encode([
                'status' => 'success',
                'booking_id' => $booking_id,
                'booking_ids' => $save_res['booking_ids'],
                'count' => $save_res['count'],
                'enquiry_id' => $enquiry_id,
            ]);
            exit;
        }
        if ($enquiry_id > 0) {
            header("Location: ../enquiry/view.php?id=" . $enquiry_id . "&success=converted");
        } else {
            $gs_param = ($save_res['gsheets_status'] ?? '') === 'synced' ? '&gsheets=synced' : (($save_res['gsheets_status'] ?? '') === 'failed' ? '&gsheets=failed' : '');
            header("Location: list.php?success=1" . $gs_param);
        }
        exit;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>New sale | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css?v=td20">
    <link rel="stylesheet" href="../../assets/css/premium-booking-form.css">
    <script>if(localStorage.getItem("sidebar-locked")==="true")document.documentElement.classList.add("sidebar-pref-locked");</script>
    <script src="../../assets/js/sidebar.js" defer></script>
    <script>
        function calculateProfit() {
            var buying = parseFloat(document.getElementById('buying_cost').value) || 0;
            var selling = parseFloat(document.getElementById('selling_cost').value) || 0;
            
            var profit = selling - buying;
            document.getElementById('profit').value = profit.toFixed(2);
        }
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const customerInputs = document.querySelectorAll('input[name="customer_name"]');
            
            customerInputs.forEach(input => {
                const parent = input.parentElement;
                parent.style.position = 'relative';
                
                const dropdown = document.createElement('div');
                dropdown.className = 'autocomplete-dropdown';
                parent.appendChild(dropdown);
                
                const form = parent.closest('form');
                const mobileInput = form ? (form.querySelector('input[name="customer_mobile"]') || form.querySelector('input#customer_mobile')) : null;
                const emailInput = form ? (form.querySelector('input[name="customer_email"]') || form.querySelector('input#customer_email')) : null;
                const idInput = form ? form.querySelector('input[name="customer_master_id"]') : null;
                
                input.setAttribute('autocomplete', 'new-password');

                function loadCustomerDropdown() {
                    const query = input.value.trim();
                    fetch(`../customers/search_customer.php?q=${encodeURIComponent(query)}`)
                        .then(response => response.json())
                        .then(data => {
                            if (!Array.isArray(data) || data.length === 0) {
                                dropdown.style.display = 'none';
                                return;
                            }
                            
                            dropdown.innerHTML = '';
                            data.slice(0, 25).forEach(cust => {
                                const item = document.createElement('div');
                                item.className = 'autocomplete-item';
                                
                                const companyText = cust.company_name ? ` (${cust.company_name})` : '';
                                const subText = [cust.code, cust.mobile].filter(Boolean).join(' ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â‚¬Å¾Ã‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â¦ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â· ');
                                const mobileHtml = subText
                                    ? `<span class="autocomplete-mobile">${escapeHtml(subText)}</span>`
                                    : '';
                                
                                item.innerHTML = `
                                    <div class="autocomplete-info">
                                        <span class="autocomplete-name">${escapeHtml(cust.name)}${escapeHtml(companyText)}</span>
                                        ${mobileHtml}
                                    </div>
                                `;
                                
                                item.addEventListener('click', function() {
                                    input.value = cust.name;
                                    if (idInput) idInput.value = cust.id;
                                    if (mobileInput) mobileInput.value = cust.mobile || '';
                                    if (emailInput) emailInput.value = cust.email || '';
                                    dropdown.style.display = 'none';
                                });
                                
                                dropdown.appendChild(item);
                            });
                            
                            dropdown.style.display = 'block';
                        })
                        .catch(err => {
                            console.error('Error fetching customers:', err);
                        });
                }

                input.addEventListener('focus', loadCustomerDropdown);
                input.addEventListener('input', function() {
                    if (idInput) {
                        idInput.value = "";
                    }
                    loadCustomerDropdown();
                });
                
                input.addEventListener('focus', function() {
                    if (input.value.trim().length > 0) {
                        input.dispatchEvent(new Event('input'));
                    }
                });
                
                document.addEventListener('click', function(e) {
                    if (!parent.contains(e.target)) {
                        dropdown.style.display = 'none';
                    }
                });
            });
            
            // Supplier & Company card autocomplete (opens immediately on focus/tap and filters on input)
            function closeAllSupplierDropdowns() {
                document.querySelectorAll('.td-supplier-autocomplete-dropdown').forEach(dd => dd.style.display = 'none');
            }
            function closeAllCardDropdowns() {
                document.querySelectorAll('.td-card-autocomplete-dropdown').forEach(dd => dd.style.display = 'none');
            }
            function closeAllStaffDropdowns() {
                document.querySelectorAll('.td-staff-autocomplete-dropdown').forEach(dd => dd.style.display = 'none');
            }
            function closeAllAirlineDropdowns() {
                document.querySelectorAll('.td-airline-autocomplete-dropdown').forEach(dd => dd.style.display = 'none');
            }
            function showSupplierDropdown(input) {
                const parent = input.parentElement;
                parent.style.position = 'relative';
                let dropdown = parent.querySelector('.td-supplier-autocomplete-dropdown');
                if (!dropdown) {
                    dropdown = document.createElement('div');
                    dropdown.className = 'autocomplete-dropdown td-supplier-autocomplete-dropdown';
                    parent.appendChild(dropdown);
                }
                const query = input.value.trim();
                fetch(`../customers/search_supplier.php?q=${encodeURIComponent(query)}`)
                    .then(r => r.json())
                    .then(data => {
                        if (!Array.isArray(data) || data.length === 0) {
                            dropdown.style.display = 'none';
                            return;
                        }
                        dropdown.innerHTML = '';
                        data.slice(0, 25).forEach(sup => {
                            const item = document.createElement('div');
                            item.className = 'autocomplete-item';
                            const sub = [sup.code, sup.mobile, sup.location].filter(Boolean).join(' ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â‚¬Å¾Ã‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â¦ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â· ');
                            item.innerHTML = `<div class="autocomplete-info"><span class="autocomplete-name">${escapeHtml(sup.name)}</span>${sub ? `<span class="autocomplete-mobile">${escapeHtml(sub)}</span>` : ''}</div>`;
                            item.addEventListener('click', function() {
                                input.value = sup.name;
                                dropdown.style.display = 'none';
                            });
                            dropdown.appendChild(item);
                        });
                        dropdown.style.display = 'block';
                    })
                    .catch(() => {});
            }
            function showCardDropdown(input) {
                const cards = Array.isArray(window.TD_COMPANY_CARDS) ? window.TD_COMPANY_CARDS : [];
                const parent = input.parentElement;
                parent.style.position = 'relative';
                let dropdown = parent.querySelector('.td-card-autocomplete-dropdown');
                if (!dropdown) {
                    dropdown = document.createElement('div');
                    dropdown.className = 'autocomplete-dropdown td-card-autocomplete-dropdown';
                    parent.appendChild(dropdown);
                }
                const q = input.value.trim().toLowerCase();
                const matches = q === ''
                    ? cards
                    : cards.filter(c => (c.name || '').toLowerCase().includes(q) || (c.code || '').toLowerCase().includes(q));
                if (matches.length === 0) {
                    dropdown.style.display = 'none';
                    return;
                }
                dropdown.innerHTML = '';
                matches.slice(0, 25).forEach(card => {
                    const item = document.createElement('div');
                    item.className = 'autocomplete-item';
                    item.innerHTML = `<div class="autocomplete-info"><span class="autocomplete-name">${escapeHtml(card.name)}</span>${card.code ? `<span class="autocomplete-mobile">${escapeHtml(card.code)}</span>` : ''}</div>`;
                    item.addEventListener('click', function() {
                        input.value = card.name;
                        dropdown.style.display = 'none';
                    });
                    dropdown.appendChild(item);
                });
                dropdown.style.display = 'block';
            }
            function showStaffDropdown(input) {
                const staffList = Array.isArray(window.TD_CLIENT_STAFF) ? window.TD_CLIENT_STAFF : [];
                const parent = input.parentElement;
                parent.style.position = 'relative';
                let dropdown = parent.querySelector('.td-staff-autocomplete-dropdown');
                if (!dropdown) {
                    dropdown = document.createElement('div');
                    dropdown.className = 'autocomplete-dropdown td-staff-autocomplete-dropdown';
                    parent.appendChild(dropdown);
                }
                const q = input.value.trim().toLowerCase();
                const matches = q === ''
                    ? staffList
                    : staffList.filter(s => (s.name || '').toLowerCase().includes(q) || (s.code || '').toLowerCase().includes(q));
                if (matches.length === 0) {
                    dropdown.style.display = 'none';
                    return;
                }
                dropdown.innerHTML = '';
                matches.slice(0, 25).forEach(st => {
                    const item = document.createElement('div');
                    item.className = 'autocomplete-item';
                    item.innerHTML = `<div class="autocomplete-info"><span class="autocomplete-name">${escapeHtml(st.name)}</span>${st.code ? `<span class="autocomplete-mobile">${escapeHtml(st.code)}</span>` : ''}</div>`;
                    item.addEventListener('click', function() {
                        input.value = st.name;
                        dropdown.style.display = 'none';
                    });
                    dropdown.appendChild(item);
                });
                dropdown.style.display = 'block';
            }
            function showAirlineDropdown(input) {
                const airlines = Array.isArray(window.TD_AIRLINES) ? window.TD_AIRLINES : [];
                const parent = input.parentElement;
                parent.style.position = 'relative';
                let dropdown = parent.querySelector('.td-airline-autocomplete-dropdown');
                if (!dropdown) {
                    dropdown = document.createElement('div');
                    dropdown.className = 'autocomplete-dropdown td-airline-autocomplete-dropdown';
                    parent.appendChild(dropdown);
                }
                const q = input.value.trim().toLowerCase();
                const matches = q === ''
                    ? airlines
                    : airlines.filter(a => (a.name || '').toLowerCase().includes(q) || (a.code || '').toLowerCase().includes(q));
                if (matches.length === 0) {
                    dropdown.style.display = 'none';
                    return;
                }
                dropdown.innerHTML = '';
                matches.slice(0, 25).forEach(al => {
                    const item = document.createElement('div');
                    item.className = 'autocomplete-item';
                    item.innerHTML = `<div class="autocomplete-info"><span class="autocomplete-name">${escapeHtml(al.name)}</span>${al.code ? `<span class="autocomplete-mobile">${escapeHtml(al.code)}</span>` : ''}</div>`;
                    item.addEventListener('click', function() {
                        input.value = al.name;
                        dropdown.style.display = 'none';
                    });
                    dropdown.appendChild(item);
                });
                dropdown.style.display = 'block';
            }
            document.addEventListener('focusin', function(e) {
                const input = e.target;
                if (!input) return;
                if (input.matches('input[data-field="supplier_name"]')) {
                    closeAllCardDropdowns();
                    closeAllStaffDropdowns();
                    closeAllAirlineDropdowns();
                    showSupplierDropdown(input);
                } else if (input.matches('input[data-field="payment_method"]')) {
                    closeAllSupplierDropdowns();
                    closeAllStaffDropdowns();
                    closeAllAirlineDropdowns();
                    showCardDropdown(input);
                } else if (input.matches('input[data-field="staff_name"]')) {
                    closeAllSupplierDropdowns();
                    closeAllCardDropdowns();
                    closeAllAirlineDropdowns();
                    showStaffDropdown(input);
                } else if (input.matches('input[data-field="airline_name"]')) {
                    closeAllSupplierDropdowns();
                    closeAllCardDropdowns();
                    closeAllStaffDropdowns();
                    showAirlineDropdown(input);
                }
            });
            document.addEventListener('input', function(e) {
                const input = e.target;
                if (!input) return;
                if (input.matches('input[data-field="supplier_name"]')) {
                    showSupplierDropdown(input);
                } else if (input.matches('input[data-field="payment_method"]')) {
                    showCardDropdown(input);
                } else if (input.matches('input[data-field="staff_name"]')) {
                    showStaffDropdown(input);
                } else if (input.matches('input[data-field="airline_name"]')) {
                    showAirlineDropdown(input);
                }
            });
            document.addEventListener('click', function(e) {
                if (!e.target || !e.target.closest('.autocomplete-dropdown, input[data-field="supplier_name"], input[data-field="payment_method"], input[data-field="staff_name"], input[data-field="airline_name"]')) {
                    closeAllSupplierDropdowns();
                    closeAllCardDropdowns();
                    closeAllStaffDropdowns();
                    closeAllAirlineDropdowns();
                }
            });

            function escapeHtml(text) {
                if (!text) return '';
                return text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
            }
        });
    </script>
    <style>
.ticket-drop-zone {
    border: 2px dashed var(--border-dark);
    border-radius: 12px;
    padding: 28px 20px;
    text-align: center;
    cursor: pointer;
    background: #f8fafc;
    transition: border-color 0.2s, background 0.2s;
}
.ticket-drop-zone:hover,
.ticket-drop-zone.drag-over,
.ticket-drop-zone:focus {
    border-color: var(--accent-color);
    background: rgba(59, 130, 246, 0.06);
}
.ticket-drop-zone.has-file {
    border-style: solid;
    background: #fff;
}
.ticket-drop-icon {
    font-size: 32px;
    line-height: 1;
}
.booking-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px 20px;
    margin-top: 0;
}
.compact-booking-card {
    padding: 20px 22px;
    border-radius: 12px;
    border: 1px solid #cbd5e1;
}
.compact-booking-card .form-group label {
    font-size: 13px;
    font-weight: 500;
    color: #475569;
    text-transform: none;
    letter-spacing: normal;
    margin-bottom: 6px;
}
.compact-booking-card .form-group input[type="text"],
.compact-booking-card .form-group input[type="email"],
.compact-booking-card .form-group input[type="date"],
.compact-booking-card .form-group input[type="number"],
.compact-booking-card .form-group select {
    height: 40px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    padding: 8px 12px;
    font-size: 14px;
    color: #0f172a;
    background-color: #ffffff;
}
.compact-booking-card .form-group input[readonly] {
    background-color: #ffffff;
    color: #0f172a;
    cursor: default;
}
@media (max-width: 992px) {
    .booking-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 576px) {
    .booking-grid {
        grid-template-columns: 1fr;
    }
}
.booking-grid .form-group {
    margin-bottom: 0;
}
.booking-grid .span-2 {
    grid-column: span 2;
}
.booking-grid .span-3 {
    grid-column: span 3;
}
.booking-grid .span-4 {
    grid-column: span 4;
}
.uploaded-ticket-summary {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 16px 18px;
    border: 1px solid #bbf7d0;
    border-radius: 12px;
    background: #f0fdf4;
    color: #166534;
}
.uploaded-ticket-summary strong {
    display: block;
    margin-bottom: 3px;
}
.uploaded-ticket-summary span {
    font-size: 13px;
    word-break: break-word;
}
.uploaded-ticket-summary a {
    flex: 0 0 auto;
    padding: 9px 13px;
    border: 1px solid #86efac;
    border-radius: 8px;
    color: #166534;
    background: #ffffff;
    font-size: 13px;
    font-weight: 700;
    text-decoration: none;
}

/* Autocomplete CSS */
.autocomplete-dropdown {
    display: none;
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    max-height: 250px;
    overflow-y: auto;
    z-index: 9999;
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
}
.autocomplete-item {
    padding: 10px 14px;
    cursor: pointer;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    transition: background 0.15s;
    text-align: left;
}
.autocomplete-item:last-child {
    border-bottom: none;
}
.autocomplete-item:hover {
    background: #f8fafc;
}
.autocomplete-info {
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.autocomplete-name {
    font-weight: 600;
    color: #1e293b;
    font-size: 13px;
}
.autocomplete-mobile {
    font-size: 11px;
    color: #64748b;
}

@media (max-width: 900px) {
    .booking-add-screen .main,
    .booking-add-screen .main.sidebar-locked,
    html.sidebar-pref-locked .booking-add-screen .main {
        margin-left: 0 !important;
    }

    .uploaded-ticket-summary {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>
</head>
<body class="booking-add-screen booking-add-page<?php echo $verification_success ? ' is-verified' : ''; ?>">

<?php include(__DIR__ . "/../../includes/sidebar.php"); ?>

<?php
$ticket_sections = $document_type === 'ticket' ? split_ocr_text_into_tickets($text) : [$text];
$ticket_count = count($ticket_sections);
$active_service_type = $document_type !== '' ? $document_type : ((empty($ticket_path) && !$booking_enquiry) ? 'ticket' : '');
?>

<div class="main">
    <!-- Page Header and Actions -->
    <div class="booking-header">
        <h1>New sale</h1>
        <div class="header-actions">
            <a href="add.php<?php echo $booking_return_to_dashboard ? '?return_to=dashboard' : ''; ?>" class="btn btn-outline">Clear</a>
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

        <div class="booking-card td-upload-card">
            <?php if ($booking_enquiry): ?>
                <div class="uploaded-ticket-summary" role="status">
                    <div>
                        <strong>Enquiry #<?php echo (int) $booking_enquiry_id; ?> ready for conversion</strong>
                        <span>Available customer and service details are filled below.</span>
                    </div>
                    <a href="../enquiry/view.php?id=<?php echo (int) $booking_enquiry_id; ?>">Back to Enquiry</a>
                </div>
            <?php elseif (empty($ticket_path)): ?>
                <div class="upload-card-content td-upload-full" id="booking-upload-area">
                    <div id="ticket-drop-zone" class="ticket-drop-zone td-drop-compact" tabindex="0">
                        <input type="file" id="ticket" name="ticket" accept="image/*,.pdf" hidden>
                        <div class="td-drop-main">
                            <div class="td-drop-left">
                                <span class="td-drop-badge" aria-hidden="true">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" width="18" height="18"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m6.75 12l-3-3m0 0l-3 3m3-3v6m-1.5-15H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" /></svg>
                                </span>
                                <div>
                                    <p id="booking-entry-title" class="td-drop-title">Upload ticket or voucher (optional)</p>
                                    <p class="td-drop-hint">PDF ticket, hotel voucher, visa, or screenshot</p>
                                    <div id="ticket-preview" style="margin-top: 4px; font-size: 12px;"></div>
                                </div>
                            </div>
                            <span class="btn btn-outline td-drop-browse-btn" style="height:34px;padding:0 14px;font-size:12.5px;pointer-events:none;">Browse file</span>
                        </div>
                        <div class="td-drop-guide">
                            <p id="booking-entry-description" class="td-drop-guide-title">Drop PDF/image, click to browse, or press Ctrl+V to auto-fill</p>
                            <div class="td-drop-steps">
                                <span class="td-drop-step"><strong>Drag &amp; Drop</strong> PDF / image</span>
                                <span class="td-drop-step"><kbd>Ctrl+V</kbd> Paste screenshot</span>
                                <span class="td-drop-step td-drop-step-accent">Auto-fills fields below</span>
                            </div>
                        </div>
                    </div>
                    <p id="ticket-upload-error" style="color: #ef4444; font-size: 11px; margin-top: 6px; margin-bottom: 0;"></p>
                    <button type="submit" name="extract_ticket" id="extract-btn" formnovalidate class="btn btn-primary" style="display: none;" aria-hidden="true" tabindex="-1">Extract Document</button>
                </div>
            <?php else: ?>
                <div class="uploaded-ticket-summary" role="status">
                    <div>
                        <strong>File processed: <?php echo htmlspecialchars(basename($ticket_path)); ?></strong>
                        <span>Service type and extracted fields are pre-filled below.</span>
                    </div>
                    <a href="add.php<?php echo $booking_return_to_dashboard ? '?return_to=dashboard' : ''; ?>">Replace file</a>
                </div>
            <?php endif; ?>
        </div>
    </form>
    <div id="booking-details-form">
        <?php if ($ticket_count > 1): 
            $global_pnr = val($text, 'PNR');
            $global_flight = val($text, 'Flight Number');
            $global_airline = val($text, 'Airline');
            $global_from = val($text, 'From');
            $global_to = val($text, 'To');
            $global_dep_date = val($text, 'Departure Date');
            $global_dep_time = val($text, 'Departure Time');
            $global_arr_date = val($text, 'Arrival Date');
            $global_arr_time = val($text, 'Arrival Time');
        ?>
            <!-- Render Multi-Ticket Sections -->
            <?php for ($i = 0; $i < $ticket_count; $i++): 
                $part = $ticket_sections[$i];
                $p_serial = $default_serial + $i;
                
                $p_passenger = val($part, 'Passenger');
                if (empty($p_passenger)) {
                    if (preg_match('/\b(?:Mr|Mrs|Ms|Miss|Mstr)\b\.?\s+([a-zA-Z][a-zA-Z \t.\-]{3,})/i', $part, $m)) {
                        $p_passenger = clean_ocr_value($m[1]);
                    }
                }
                if (empty($p_passenger)) {
                    $first_line = trim(explode("\n", $part)[0]);
                    if (strlen($first_line) >= 3 && strlen($first_line) <= 45 && !preg_match('/[:=0-9]/', $first_line) && !preg_match('/\b(?:overview|details|summary|booking|pnr|airline|flight|date|from|to|class|seat|cabin|economy|baggage|pax|passenger)\b/i', $first_line)) {
                        $p_passenger = clean_ocr_value($first_line);
                    }
                }
                $p_pnr = val($part, 'PNR') ?: $global_pnr;
                $p_ticket = val($part, 'Ticket');
                if (empty($p_ticket)) {
                    if (preg_match('/\b([0-9]{10,16})\b/', $part, $m)) {
                        $p_ticket = $m[1];
                    }
                }
                $p_flight = val($part, 'Flight Number') ?: $global_flight;
                $p_airline = val($part, 'Airline') ?: $global_airline;
                $p_from = val($part, 'From') ?: $global_from;
                $p_to = val($part, 'To') ?: $global_to;
                $p_dep_date = val($part, 'Departure Date') ?: $global_dep_date;
                $p_dep_time = val($part, 'Departure Time') ?: $global_dep_time;
                $p_arr_date = val($part, 'Arrival Date') ?: $global_arr_date;
                $p_arr_time = val($part, 'Arrival Time') ?: $global_arr_time;
            ?>
            <form method="POST" autocomplete="off">
                <input type="hidden" name="ticket_path" value="<?php echo htmlspecialchars($ticket_path); ?>">
                <input type="hidden" name="document_type" id="document_type" class="document-type-hidden-input" value="<?php echo htmlspecialchars($document_type); ?>">
                <input type="hidden" name="enquiry_id" value="<?php echo htmlspecialchars($_GET['enquiry_id'] ?? $_POST['enquiry_id'] ?? ''); ?>">
                <input type="hidden" name="customer_master_id" value="<?php echo htmlspecialchars($_POST['customer_master_id'] ?? ''); ?>">
                <input type="hidden" name="service_type" class="service-type-input" value="<?php echo htmlspecialchars($document_type); ?>">

                <div class="booking-card" style="border-left: 4px solid var(--accent-color, #0d283f);">
                    <h2 class="underlined" style="color: var(--accent-color, #0d283f);">
                        Ticket #<?php echo ($i + 1); ?>: <?php echo htmlspecialchars($p_passenger ?: 'Passenger Details'); ?>
                    </h2>
                    
                    <div class="booking-grid">
                        <div class="col-span-4 grid-section-header">Basic Details</div>
                        <div class="form-group field-group-always">
                            <label>Serial No</label>
                            <input type="text" name="serial_no" value="<?php echo htmlspecialchars($p_serial); ?>">
                        </div>
                        <div class="form-group field-group-always">
                            <label>Booking Date</label>
                            <input type="date" name="booking_date" value="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <?php td_render_customer_payment_selector('multi_' . $i); ?>
                        <div class="form-group field-group-always">
                            <label>Customer<span class="required-asterisk">*</span></label>
                            <input type="text" name="customer_name" value="<?php echo htmlspecialchars($_GET['customer_name'] ?? ''); ?>" required>
                        </div>

                        <div class="col-span-4 grid-section-header">Customer Details</div>
                        <div class="form-group field-group-always col-span-2">
                            <label>Customer Phone / Mobile</label>
                            <input type="text" name="customer_mobile" value="<?php echo htmlspecialchars($_GET['mobile'] ?? ''); ?>">
                        </div>
                        <div class="form-group field-group-always col-span-2">
                            <label>Customer Email</label>
                            <input type="email" name="customer_email" value="<?php echo htmlspecialchars($_GET['email'] ?? ''); ?>">
                        </div>

                        <div class="col-span-4 grid-section-header">Passenger & Document Details</div>
                        
                        <div class="form-group field-group col-span-2" data-types="ticket,visa,holiday,voucher,passport">
                            <label>Passenger Name</label>
                            <input type="text" name="passenger_name" value="<?php echo htmlspecialchars($p_passenger); ?>">
                        </div>
                        <div class="form-group field-group" data-types="ticket">
                            <label>PNR Code</label>
                            <input type="text" name="pnr" value="<?php echo htmlspecialchars($p_pnr); ?>">
                        </div>
                        <div class="form-group field-group" data-types="ticket">
                            <label>Ticket Number</label>
                            <input type="text" name="ticket_number" value="<?php echo htmlspecialchars($p_ticket); ?>">
                        </div>

                        <div class="form-group field-group" data-types="ticket">
                            <label>Flight Number</label>
                            <input type="text" name="flight_number" value="<?php echo htmlspecialchars($p_flight); ?>">
                        </div>
                        <div class="form-group field-group" data-types="ticket">
                            <label>Airline Name</label>
                            <input type="text" name="airline_name" value="<?php echo htmlspecialchars($p_airline); ?>">
                        </div>
                        <div class="form-group field-group" data-types="ticket">
                            <label>From (Origin)</label>
                            <input type="text" name="from_city" value="<?php echo htmlspecialchars($p_from); ?>">
                        </div>
                        <div class="form-group field-group" data-types="ticket,holiday,voucher">
                            <label>To (Destination)</label>
                            <input type="text" name="to_city" value="<?php echo htmlspecialchars($p_to); ?>">
                        </div>

                        <div class="form-group field-group" data-types="ticket,holiday,voucher">
                            <label>Departure Date</label>
                            <input type="date" name="departure_date" 
                                   value="<?php 
                                        if ($p_dep_date) {
                                            $parsed_time = strtotime($p_dep_date);
                                            if ($parsed_time) echo date('Y-m-d', $parsed_time);
                                        }
                                   ?>">
                        </div>
                        <div class="form-group field-group" data-types="ticket,holiday">
                            <label>Departure Time</label>
                            <input type="text" name="departure_time" value="<?php echo htmlspecialchars($p_dep_time); ?>">
                        </div>
                        <div class="form-group field-group" data-types="ticket,holiday">
                            <label>Arrival Date</label>
                            <input type="date" name="arrival_date" 
                                   value="<?php 
                                        if ($p_arr_date) {
                                            $parsed_time = strtotime($p_arr_date);
                                            if ($parsed_time) echo date('Y-m-d', $parsed_time);
                                        }
                                   ?>">
                        </div>
                        <div class="form-group field-group" data-types="ticket">
                            <label>Arrival Time</label>
                            <input type="text" name="arrival_time" value="<?php echo htmlspecialchars($p_arr_time); ?>">
                        </div>
                        
                        <input type="hidden" name="assigned_user" value="<?php echo htmlspecialchars($_SESSION['user_name'] ?? ''); ?>">
                    </div>

                    <!-- Bottom Cost details for Multi-Passenger Ticket Card -->
                    <div class="bottom-split-layout">
                        <!-- Supplier Details Card -->
                        <div class="booking-card" style="margin-bottom: 0; box-shadow: none; border-color: #cbd5e1; background: #fafbfc; padding: 16px;">
                            <h2 style="font-size: 13px; margin-bottom: 12px; border-bottom: 1px solid #cbd5e1; padding-bottom: 6px;">Supplier Details</h2>
                            <div style="display: flex; flex-direction: column; gap: 12px;">
                                <div class="form-group field-group-always">
                                    <label>Supplier<span class="required-asterisk">*</span></label>
                                    <input type="text" name="supplier_name" required>
                                </div>
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                                    <div class="form-group field-group-always">
                                        <label>Buying Cost (ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â‚¬Å¾Ã‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€šÃ‚Â¦ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¹)<span class="required-asterisk">*</span></label>
                                        <input type="text" id="buying_cost_<?php echo $i; ?>" name="buying_cost" placeholder="0.00" oninput="calculateTicketProfit(<?php echo $i; ?>)" required>
                                    </div>
                                    <div class="form-group field-group-always">
                                        <label>Payment Mode</label>
                                        <select name="payment_method">
                                            <option value="Cash">Cash</option>
                                            <option value="Credit">Credit</option>
                                            <option value="UPI">UPI</option>
                                            <option value="Bank Transfer">Bank Transfer</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Customer & Selling Details Card -->
                        <div class="booking-card" style="margin-bottom: 0; box-shadow: none; border-color: #cbd5e1; background: #fafbfc; padding: 16px;">
                            <h2 style="font-size: 13px; margin-bottom: 12px; border-bottom: 1px solid #cbd5e1; padding-bottom: 6px;">Customer & Selling Details</h2>
                            <div style="display: flex; flex-direction: column; gap: 12px;">
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                                    <div class="form-group field-group-always">
                                        <label>Selling Cost (ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â‚¬Å¾Ã‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€šÃ‚Â¦ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¹)<span class="required-asterisk">*</span></label>
                                        <input type="text" id="selling_cost_<?php echo $i; ?>" name="selling_cost" placeholder="0.00" oninput="calculateTicketProfit(<?php echo $i; ?>)" required>
                                    </div>
                                    <div class="form-group field-group-always">
                                        <label>Profit Margin (ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â‚¬Å¾Ã‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€šÃ‚Â¦ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¹)</label>
                                        <input type="text" id="profit_<?php echo $i; ?>" name="profit" placeholder="0.00" readonly style="background: #f1f5f9; font-weight: 700; color: #10b981;">
                                    </div>
                                </div>
                                <div class="form-group field-group-always">
                                    <label>Remarks</label>
                                    <textarea name="remarks" rows="2" placeholder="Remarks" style="min-height: 36px;"></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <input type="hidden" name="service_type" value="<?php echo ($document_type === 'visa') ? 'Visa' : (($document_type === 'holiday') ? 'Holiday Package' : (($document_type === 'voucher') ? 'Voucher' : (($document_type === 'passport') ? 'Passport' : 'Flight'))); ?>">

                    <button type="submit" name="save_booking" class="btn btn-primary" style="width: 100%; margin-top: 20px; height: 40px; font-size: 14px;">Confirm & Save Ticket #<?php echo ($i + 1); ?></button>
                </div>
            </form>
            <?php endfor; ?>

        <?php else: ?>
            <!-- Compact 15-box single booking layout -->
            <form method="POST" id="single-booking-form" autocomplete="off">
                <input type="hidden" name="booking_mode" value="<?php echo !empty($ticket_path) ? 'document' : 'manual'; ?>">
                <input type="hidden" name="ticket_path" value="<?php echo htmlspecialchars($ticket_path); ?>">
                <input type="hidden" name="enquiry_id" value="<?php echo htmlspecialchars($_GET['enquiry_id'] ?? $_POST['enquiry_id'] ?? ''); ?>">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($booking_csrf_token); ?>">
                <input type="hidden" name="customer_master_id" value="">
                <input type="hidden" name="customer_email" value="<?php echo htmlspecialchars($_GET['email'] ?? ''); ?>">
                <input type="hidden" name="serial_no" value="<?php echo htmlspecialchars($default_serial); ?>">
                <input type="hidden" name="booking_date" value="<?php echo date('Y-m-d'); ?>">
                <input type="hidden" name="assigned_user" value="<?php echo htmlspecialchars($_SESSION['user_name'] ?? ''); ?>">
                <input type="hidden" id="service_type" name="service_type" value="<?php echo htmlspecialchars($booking_service_types[$active_service_type] ?? 'Flights'); ?>">

                <?php
                $p_passenger = val($text, 'Passenger');
                if (empty($p_passenger) && !empty($text)) {
                    $first_line = trim(explode("\n", $text)[0]);
                    if (strlen($first_line) >= 3 && strlen($first_line) <= 45 && !preg_match('/[:=0-9]/', $first_line) && !preg_match('/\b(?:overview|details|summary|booking|pnr|airline|flight|date|from|to|class|seat|cabin|economy|baggage|pax|passenger)\b/i', $first_line)) {
                        $p_passenger = clean_ocr_value($first_line);
                    }
                }
                $ocr_from = val($text, 'From');
                $ocr_to = val($text, 'To');
                $ocr_sector = ($ocr_from !== '' && $ocr_to !== '') ? strtoupper($ocr_from . '/' . $ocr_to) : ($ocr_from ?: $ocr_to);
                $dep_date_raw = val($text, 'Departure Date');
                $dep_date_val = ($dep_date_raw && ($t = strtotime($dep_date_raw))) ? date('Y-m-d', $t) : '';
                $arr_date_raw = val($text, 'Arrival Date');
                $arr_date_val = ($arr_date_raw && ($t = strtotime($arr_date_raw))) ? date('Y-m-d', $t) : '';
                $hotel_ocr = extract_hotel_document_fields($text);
                $visa_ocr = extract_visa_document_fields($text);
                $insurance_ocr = extract_insurance_document_fields($text);
                ?>

                <?php
                $company_card_options = td_get_client_dropdown_options($db, 'supplier_cards', $_SESSION['user_id'] ?? 0, $_SESSION['user_role'] ?? '');
                $client_staff_options = td_is_staff_role() ? [] : td_get_client_dropdown_options($db, 'client_staff', $_SESSION['user_id'] ?? 0, $_SESSION['user_role'] ?? '');
                $airline_lookup = td_airline_lookup_tables();
                $airline_options = $airline_lookup['options'] ?? [];
                ?>
                <script>
                    window.TD_COMPANY_CARDS = <?= json_encode($company_card_options, JSON_UNESCAPED_UNICODE) ?>;
                    window.TD_CLIENT_STAFF = <?= json_encode($client_staff_options, JSON_UNESCAPED_UNICODE) ?>;
                    window.TD_AIRLINES = <?= json_encode($airline_options, JSON_UNESCAPED_UNICODE) ?>;
                </script>

                <div class="booking-card compact-booking-card">
                    <input type="hidden" name="refund_of_booking_id" id="refund_of_booking_id" value="0">
                    <div class="td-tx-type-bar">
                        <div id="td-refund-lookup-box" class="td-refund-lookup-box" style="display: none;">
                            <label for="td-refund-sale-search" class="td-tick-group-label" style="margin-bottom: 5px; display: block;">Select existing sale to refund (optional)</label>
                            <div class="td-refund-search-wrap">
                                <input type="text" id="td-refund-sale-search" placeholder="Search by passport no., ticket no., PNR, passenger, or customer..." autocomplete="off">
                                <div id="td-refund-sale-results" class="td-refund-results" style="display: none;"></div>
                            </div>
                            <div id="td-refund-linked-bar" class="td-refund-linked-bar" style="display: none;">
                                <span id="td-refund-linked-text"></span>
                                <button type="button" id="td-clear-refund-link" class="td-link-btn">Clear</button>
                            </div>
                        </div>

                        <div class="td-tx-type-selector">
                            <span class="td-tx-type-caption">Entry type</span>
                            <div class="td-tx-pill-row" role="radiogroup" aria-label="Entry type">
                                <label class="td-tick-option td-tx-pill is-selected" for="tx_type_sale">
                                    <input type="radio" id="tx_type_sale" name="transaction_type" value="Sale" class="td-tick-radio" checked>
                                    <span class="td-tick-box" aria-hidden="true">
                                        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3.5 8.5L6.5 11.5L12.5 4.5" /></svg>
                                    </span>
                                    <span class="td-tick-text">Sale</span>
                                </label>
                                <label class="td-tick-option td-tx-pill" for="tx_type_refund">
                                    <input type="radio" id="tx_type_refund" name="transaction_type" value="Refund" class="td-tick-radio">
                                    <span class="td-tick-box" aria-hidden="true">
                                        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3.5 8.5L6.5 11.5L12.5 4.5" /></svg>
                                    </span>
                                    <span class="td-tick-text">Refund</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div id="sale-items-container" class="td-sale-items-list">
                        <?php
                        td_render_sale_item_block(0, $booking_service_types, $active_service_type, [
                            'passenger' => $p_passenger,
                            'ticket_number' => val($text, 'Ticket'),
                            'pnr' => val($text, 'PNR'),
                            'airline' => val($text, 'Airline'),
                            'sector' => $ocr_sector,
                            'departure_date' => $dep_date_val,
                            'arrival_date' => $arr_date_val,
                            'flight_class' => val($text, 'Class') ?: 'Economy',
                            'hotel' => $hotel_ocr,
                            'visa' => $visa_ocr,
                            'insurance' => $insurance_ocr,
                        ], true, $_GET['customer_name'] ?? '', $_GET['mobile'] ?? '');
                        ?>
                    </div>

                    <template id="td-extra-item-template">
                        <?php td_render_sale_item_block(1, $booking_service_types, $active_service_type, [], false); ?>
                    </template>

                    <?php td_render_shared_customer_section($_GET['customer_name'] ?? '', $_GET['mobile'] ?? ''); ?>

                    <div class="td-add-item-bar" style="margin-top: 18px; margin-bottom: 0;">
                        <button type="button" id="add-sale-item-btn" class="td-add-item-btn">+ Add</button>
                    </div>

                    <div id="td-added-items-wrap" class="td-added-items-wrap" style="display: none;">
                        <div id="td-added-items-header" class="td-added-items-header">
                            <span>Service</span>
                            <span>Passenger</span>
                            <span>Ticket / Ref</span>
                            <span>Details</span>
                            <span>Supplier</span>
                            <span class="num" data-sale-label="Selling (QAR)" data-refund-label="Refund (QAR)">Selling (QAR)</span>
                            <span class="td-col-action">Action</span>
                        </div>
                        <div id="td-added-items-list" class="td-sale-items-list has-collapsed"></div>
                        <div id="td-sale-totals" class="td-sale-totals" style="margin-top: 12px;" aria-live="polite">
                            <span>Entries: <strong id="td-total-items-count">1</strong></span>
                            <div class="td-sale-totals-values">
                                <span><span data-sale-label="Total Cost:" data-refund-label="Total Supplier Refund:">Total Cost:</span> <strong id="td-total-cost">0.00 QAR</strong></span>
                                <span><span data-sale-label="Total Selling:" data-refund-label="Total Customer Refund:">Total Selling:</span> <strong id="td-total-selling">0.00 QAR</strong></span>
                                <span><span data-sale-label="Total Service Fee:" data-refund-label="Total Agent Fee:">Total Service Fee:</span> <strong id="td-total-fee">0.00 QAR</strong></span>
                            </div>
                        </div>
                    </div>

                    <div class="td-sale-footer">
                        <button type="submit" name="save_booking" id="header-save-booking" class="btn btn-primary">Save sale</button>
                        <a href="add.php<?php echo $booking_return_to_dashboard ? '?return_to=dashboard' : ''; ?>" class="btn btn-outline">Reset</a>
                    </div>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>

<?php if (isset($_POST['extract_ticket']) && !empty($ticket_path)): ?>
<script>
window.addEventListener('load', function () {
    const details = document.getElementById('booking-details-form');
    const header = document.querySelector('.booking-header');
    if (!details) return;

    window.setTimeout(function () {
        const headerHeight = header ? header.offsetHeight : 0;
        const targetTop = details.getBoundingClientRect().top + window.scrollY - headerHeight - 12;
        window.scrollTo({
            top: Math.max(0, targetTop),
            behavior: 'smooth'
        });
    }, 100);
});
</script>
<?php endif; ?>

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
        if (allowedTypes.some(t => file.type && file.type.startsWith(t))) return true;
        return /\.(pdf|jpe?g|png|webp|tiff?)$/i.test(file.name || '');
    }

    function normalizeUploadFile(file) {
        if (!file) return null;
        if (/\.(pdf|jpe?g|png|webp|tiff?)$/i.test(file.name || '')) {
            return file;
        }
        const mime = (file.type || '').toLowerCase();
        const extMap = {
            'image/png': 'png',
            'image/jpeg': 'jpg',
            'image/jpg': 'jpg',
            'image/webp': 'webp',
            'image/tiff': 'tiff',
            'application/pdf': 'pdf',
        };
        const ext = extMap[mime] || 'png';
        return new File([file], 'pasted_document_' + Date.now() + '.' + ext, {
            type: mime || 'image/png',
            lastModified: file.lastModified || Date.now(),
        });
    }

    function loadExternalScript(src) {
        window.__tdLoadedScripts = window.__tdLoadedScripts || {};
        if (window.__tdLoadedScripts[src]) return window.__tdLoadedScripts[src];
        window.__tdLoadedScripts[src] = new Promise((resolve, reject) => {
            const s = document.createElement('script');
            s.src = src;
            s.onload = resolve;
            s.onerror = reject;
            document.head.appendChild(s);
        });
        return window.__tdLoadedScripts[src];
    }

    async function runBrowserOcrFallback(file) {
        if (file.type === 'application/pdf' || /\.pdf$/i.test(file.name)) {
            await loadExternalScript('https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.min.js');
            window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.worker.min.js';
            const buf = await file.arrayBuffer();
            const pdf = await window.pdfjsLib.getDocument({ data: buf, disableWorker: true }).promise;
            const maxPages = Math.min(3, pdf.numPages);

            let pdfText = '';
            for (let p = 1; p <= maxPages; p++) {
                const page = await pdf.getPage(p);
                const tc = await page.getTextContent();
                let lastY = null;
                let line = '';
                const lines = [];
                for (const item of (tc.items || [])) {
                    const str = item.str || '';
                    const y = item.transform ? Math.round(item.transform[5]) : null;
                    if (lastY !== null && y !== null && Math.abs(y - lastY) > 3) {
                        if (line.trim()) lines.push(line.trim());
                        line = str;
                    } else {
                        line += (line && str && !line.endsWith(' ') && !str.startsWith(' ') ? ' ' : '') + str;
                    }
                    if (y !== null) lastY = y;
                }
                if (line.trim()) lines.push(line.trim());
                if (lines.length) pdfText += (pdfText ? '\n' : '') + lines.join('\n');
            }
            const cleanPdf = pdfText.replace(/\s+/g, ' ').trim();
            const wordMatches = cleanPdf.match(/\b[A-Za-z]{3,}\b/g) || [];
            const hasGibberish = /[\\$^~{}\x00-\x08\x0B\x0C\x0E-\x1F]/.test(pdfText);
            if (cleanPdf.length >= 30 && wordMatches.length >= 5 && !hasGibberish) {
                return pdfText.trim();
            }

            await loadExternalScript('https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js');
            if (!window.Tesseract) throw new Error('Tesseract.js unavailable');
            let combined = '';
            for (let p = 1; p <= Math.min(2, pdf.numPages); p++) {
                const page = await pdf.getPage(p);
                const viewport = page.getViewport({ scale: 2.5 });
                const canvas = document.createElement('canvas');
                canvas.width = viewport.width;
                canvas.height = viewport.height;
                const ctx = canvas.getContext('2d');
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                await page.render({ canvasContext: ctx, viewport }).promise;
                const res = await window.Tesseract.recognize(canvas, 'eng');
                if (res && res.data && res.data.text) combined += '\n' + res.data.text;
            }
            return combined.trim();
        }

        await loadExternalScript('https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js');
        if (!window.Tesseract) throw new Error('Tesseract.js unavailable');
        let ocrSource = file;
        try {
            const imgUrl = URL.createObjectURL(file);
            const img = await new Promise((resolve, reject) => {
                const el = new Image();
                el.onload = () => resolve(el);
                el.onerror = reject;
                el.src = imgUrl;
            });
            URL.revokeObjectURL(imgUrl);
            const minWidth = 2200;
            const scale = img.naturalWidth > 0 && img.naturalWidth < minWidth
                ? Math.min(5, minWidth / img.naturalWidth)
                : 1;
            const pad = 24;
            const drawW = Math.round((img.naturalWidth || 1200) * scale);
            const drawH = Math.round((img.naturalHeight || 1600) * scale);
            const canvas = document.createElement('canvas');
            canvas.width = drawW + pad * 2;
            canvas.height = drawH + pad * 2;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.imageSmoothingEnabled = true;
            ctx.imageSmoothingQuality = 'high';
            ctx.filter = 'grayscale(1)';
            ctx.drawImage(img, pad, pad, drawW, drawH);
            try {
                const imgData = ctx.getImageData(pad, pad, drawW, drawH);
                const px = imgData.data;
                let sum = 0;
                let samples = 0;
                for (let i = 0; i < px.length; i += 40) {
                    sum += (px[i] + px[i + 1] + px[i + 2]) / 3;
                    samples++;
                }
                const isDark = samples > 0 && (sum / samples) < 120;
                for (let i = 0; i < px.length; i += 4) {
                    let g = isDark ? (255 - px[i]) : px[i];
                    if (g >= 235) {
                        g = 255;
                    } else {
                        g = Math.max(0, Math.min(255, Math.round(Math.pow(g / 235, 1.5) * 235)));
                    }
                    px[i] = px[i + 1] = px[i + 2] = g;
                }
                ctx.putImageData(imgData, pad, pad);
            } catch (pxErr) { /* ignore pixel inspection errors */ }
            ocrSource = canvas;
        } catch (imgErr) {
            ocrSource = file;
        }
        const res = await window.Tesseract.recognize(ocrSource, 'eng');
        return (res && res.data && res.data.text) ? res.data.text.trim() : '';
    }
    window.tdRunBrowserOcrFallback = runBrowserOcrFallback;

    function startAutomaticExtraction(file) {
        if (typeof window.tdApplyTopOcrResult === 'function' && document.getElementById('sale-items-container') && file) {
            zone.setAttribute('aria-busy', 'true');
            const status = document.createElement('div');
            status.style.marginTop = '6px';
            status.style.color = '#2563eb';
            status.style.fontWeight = '700';
            status.textContent = 'Extracting document automatically...';
            preview.appendChild(status);

            const fd = new FormData();
            fd.append('ajax_extract_item', '1');
            fd.append('ticket', file);

            fetch(window.location.href, {
                method: 'POST',
                body: fd
            })
            .then(async res => {
                const rawText = await res.text();
                try {
                    return JSON.parse(rawText);
                } catch (e) {
                    throw new Error('Server returned invalid response (HTTP ' + res.status + ').');
                }
            })
            .then(async data => {
                if (data && data.status === 'success' && data.needs_client_ocr) {
                    window.tdApplyTopOcrResult(data);
                    status.style.color = '#2563eb';
                    status.textContent = 'Running browser OCR...';
                    try {
                        const ocrText = await runBrowserOcrFallback(file);
                        if (ocrText) {
                            const fd2 = new FormData();
                            fd2.append('ajax_extract_item', '1');
                            fd2.append('existing_ticket_path', data.ticket_path || '');
                            fd2.append('filename', data.filename || file.name);
                            fd2.append('client_ocr_text', ocrText);
                            const res2 = await fetch(window.location.href, { method: 'POST', body: fd2 });
                            const raw2 = await res2.text();
                            const data2 = JSON.parse(raw2);
                            if (data2 && data2.status === 'success') {
                                data = data2;
                            }
                        }
                    } catch (ocrErr) {
                        console.warn('Browser OCR fallback failed:', ocrErr);
                        data.message = 'Browser OCR failed: ' + (ocrErr && ocrErr.message ? ocrErr.message : String(ocrErr));
                    }
                }
                zone.removeAttribute('aria-busy');
                input.value = '';
                if (data && data.status === 'success') {
                    window.tdApplyTopOcrResult(data);
                    status.style.color = data.ocr_ok ? '#15803d' : '#b45309';
                    status.textContent = data.ocr_ok
                        ? (String.fromCharCode(10003) + ' ' + (data.filename || file.name) + ' auto-filled')
                        : (data.message || 'Could not auto-read text; please fill fields.');
                    const details = document.getElementById('booking-details-form');
                    if (details) {
                        details.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }
                } else {
                    status.remove();
                    showError((data && data.message) ? data.message : 'Upload failed.');
                }
            })
            .catch((err) => {
                console.error('Document extraction error:', err);
                zone.removeAttribute('aria-busy');
                input.value = '';
                status.remove();
                showError((err && err.message) ? err.message : 'Could not extract document.');
            });
            return;
        }

        if (extractionStarted || !uploadForm) return;
        extractionStarted = true;
        zone.setAttribute('aria-busy', 'true');

        const status = document.createElement('div');
        status.style.marginTop = '8px';
        status.style.color = '#2563eb';
        status.style.fontWeight = '700';
        status.textContent = 'Extracting document automatically...';
        preview.appendChild(status);

        if (extractButton && typeof uploadForm.requestSubmit === 'function') {
            uploadForm.requestSubmit(extractButton);
            return;
        }

        const extractionFlag = document.createElement('input');
        extractionFlag.type = 'hidden';
        extractionFlag.name = 'extract_ticket';
        extractionFlag.value = '1';
        uploadForm.appendChild(extractionFlag);
        uploadForm.submit();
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

        const detected = detectTypeFromFilename(file.name);
        if (detected && typeof applyDocumentType === 'function') {
            applyDocumentType(detected);
        }

        startAutomaticExtraction(file);
    }

    function detectTypeFromFilename(filename) {
        const name = filename.toLowerCase();
        if (name.includes('visa') || name.includes('evisa')) return 'visa';
        if (name.includes('insurance') || name.includes('policy')) return 'insurance';
        if (name.includes('hotel') || name.includes('voucher') || name.includes('stay') || name.includes('tbo')) return 'hotel';
        if (name.includes('ticket') || name.includes('flight') || name.includes('pnr') || name.includes('boarding')) return 'ticket';
        return '';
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

    function parseExcelExportRows(text) {
        const lines = String(text || '').split(/\r?\n/).filter(line => line.trim() !== '' && line.includes('\t'));
        const rows = [];
        for (const line of lines) {
            const cols = line.split('\t').map(c => c.trim());
            if (cols.length < 7) continue;
            const c0 = (cols[0] || '').toLowerCase();
            const c1 = (cols[1] || '').toLowerCase();
            if (c0 === 's.no.' || c0 === 's.no' || c1 === 'supplier') continue;
            const hasRouteOrAmount = /[A-Za-z]{3}\/[A-Za-z]{3}/.test(cols[4] || '') || /^\d+(\.\d+)?$/.test((cols[6] || '').replace(/,/g, ''));
            if (!hasRouteOrAmount) continue;
            rows.push(cols);
        }
        return rows;
    }

    function setSelectByTextOrValue(selectEl, rawVal) {
        if (!selectEl || !rawVal) return false;
        const target = String(rawVal).trim().toLowerCase();
        for (const opt of Array.from(selectEl.options || [])) {
            const v = (opt.value || '').trim().toLowerCase();
            const t = (opt.textContent || '').trim().toLowerCase();
            if (v === target || t === target) {
                selectEl.value = opt.value;
                selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                return true;
            }
        }
        return false;
    }

    function fillItemFromExcelCols(itemEl, cols) {
        if (!itemEl) return;
        const supplier = (cols[1] || '').trim();
        const serviceNo = (cols[2] || '').trim();
        const passenger = (cols[3] || '').trim();
        const routeRaw = (cols[4] || '').trim();
        const route = routeRaw.toUpperCase().replace(/\s+/g, '');
        const travelClass = (cols[5] || '').trim();
        const classUpper = travelClass.toUpperCase();
        const routeUpper = routeRaw.toUpperCase();

        let targetDocType = 'ticket';
        if (classUpper.includes('VISA') || routeUpper.includes('VISA')) {
            targetDocType = 'visa';
        } else if (classUpper.includes('HOTEL') || routeUpper.includes('HOTEL')) {
            targetDocType = 'hotel';
        } else if (classUpper.includes('INSURANCE') || routeUpper.includes('INSURANCE')) {
            targetDocType = 'insurance';
        }

        const docTypeEl = itemEl.querySelector('.td-item-service-select, [data-field="document_type"]');
        if (docTypeEl && docTypeEl.value !== targetDocType) {
            docTypeEl.value = targetDocType;
            docTypeEl.dispatchEvent(new Event('change', { bubbles: true }));
        }
        const setField = (field, val) => {
            if (val === undefined || val === null || String(val).trim() === '') return;
            const el = itemEl.querySelector('[data-field="' + field + '"]');
            if (!el) return;
            el.value = String(val).trim();
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
        };

        const nett = (cols[6] || '').replace(/,/g, '').trim();
        const selling = (cols[15] || '').replace(/,/g, '').trim();
        const income = (cols[16] || '').replace(/,/g, '').trim();
        const remarkText = (cols[19] || '').trim();
        const invRef = (cols[20] || '').trim();

        setField('supplier_name', supplier);

        if (targetDocType === 'visa') {
            setField('visa_full_name', passenger);
            setField('visa_app_no', serviceNo);
            setField('visa_type', routeRaw || travelClass);
        } else if (targetDocType === 'hotel') {
            setField('hotel_guest_names', passenger);
            setField('hotel_confirmation_no', serviceNo);
            setField('hotel_name', routeRaw);
        } else if (targetDocType === 'insurance') {
            setField('insurance_insured_name', passenger);
            setField('insurance_policy_no', serviceNo);
            setField('insurance_coverage_type', routeRaw || travelClass);
        } else {
            setField('passenger_name', passenger);
            setField('sector', route);

            const tktEl = itemEl.querySelector('[data-field="ticket_number"]');
            const pnrEl = itemEl.querySelector('[data-field="pnr"]');
            if (serviceNo !== '') {
                const digitsOnly = serviceNo.replace(/\D/g, '');
                const isTicket = /^\d{3}[-\s]?\d{10}$/.test(serviceNo) || digitsOnly.length >= 10;
                if (isTicket) {
                    if (tktEl) { tktEl.value = serviceNo; tktEl.dispatchEvent(new Event('input', { bubbles: true })); }
                    if (pnrEl) { pnrEl.value = ''; pnrEl.dispatchEvent(new Event('input', { bubbles: true })); }
                } else {
                    if (pnrEl) { pnrEl.value = serviceNo.toUpperCase(); pnrEl.dispatchEvent(new Event('input', { bubbles: true })); }
                    if (tktEl) { tktEl.value = ''; tktEl.dispatchEvent(new Event('input', { bubbles: true })); }
                }
            }

            const classEl = itemEl.querySelector('[data-field="flight_class"]');
            if (classEl && travelClass) {
                setSelectByTextOrValue(classEl, travelClass);
            }
        }

        if (nett !== '' && !isNaN(parseFloat(nett))) {
            setField('buying_cost', parseFloat(nett).toFixed(2));
        }
        if (selling !== '' && !isNaN(parseFloat(selling))) {
            setField('selling_cost', parseFloat(selling).toFixed(2));
        }
        if (income !== '' && !isNaN(parseFloat(income))) {
            setField('profit', parseFloat(income).toFixed(2));
        }
        if (typeof window.calculateItemProfit === 'function') {
            window.calculateItemProfit(itemEl);
        }

        const combinedRemark = [remarkText, invRef].filter(Boolean).join(' | ');
        if (combinedRemark !== '') {
            setField('remarks', combinedRemark);
            const globalRemarks = document.querySelector('input[name="remarks"], textarea[name="remarks"]');
            if (globalRemarks) {
                globalRemarks.value = combinedRemark;
                globalRemarks.dispatchEvent(new Event('input', { bubbles: true }));
                globalRemarks.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }
    }

    function applyExcelExportRows(rows) {
        if (!rows || !rows.length) return;
        const container = document.getElementById('sale-items-container');
        const addBtn = document.getElementById('add-sale-item-btn');
        const getActiveOrFirstItem = () => {
            if (!container) return null;
            return container.querySelector('.td-sale-item:not(.is-collapsed)') || container.querySelector('.td-sale-item');
        };

        rows.forEach((cols, idx) => {
            let itemEl = idx === 0 ? getActiveOrFirstItem() : null;
            if (idx > 0 && addBtn && container) {
                addBtn.click();
                const allItems = container.querySelectorAll('.td-sale-item');
                itemEl = allItems[allItems.length - 1] || null;
            }
            if (itemEl) {
                fillItemFromExcelCols(itemEl, cols);
                itemEl.dataset.draftUntouched = '0';
            }
        });

        const firstCols = rows[0];
        let payType = '';
        if ((firstCols[7] || '').trim() !== '') payType = 'Cash';
        else if ((firstCols[8] || '').trim() !== '') payType = 'POS';
        else if ((firstCols[11] || '').trim() !== '' || (firstCols[12] || '').trim() !== '' || (firstCols[14] || '').trim() !== '') payType = 'Bank';
        else if ((firstCols[9] || '').trim() !== '' || (firstCols[10] || '').trim() !== '' || (firstCols[13] || '').trim() !== '') payType = 'Credit';

        if (payType !== '') {
            const radio = document.querySelector('input[name="customer_payment_type"][value="' + payType + '"]');
            if (radio) {
                radio.checked = true;
                radio.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        const customerName = (firstCols[17] || '').trim();
        if (customerName !== '') {
            const custEl = document.querySelector('input[name="customer_name"]');
            if (custEl) {
                custEl.value = customerName;
                custEl.dispatchEvent(new Event('input', { bubbles: true }));
                custEl.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        const statusEl = document.getElementById('ocr-status-msg');
        if (statusEl) {
            statusEl.style.display = 'block';
            statusEl.style.color = '#065f46';
            statusEl.textContent = '✓ Auto-filled ' + rows.length + ' row' + (rows.length > 1 ? 's' : '') + ' from copied table data.';
        }
    }

    function handlePaste(e) {
        if (e.defaultPrevented || window.__tdActivePasteItem) return;
        const clipboard = e.clipboardData || window.clipboardData;
        if (!clipboard) return;
        const plainText = clipboard.getData ? String(clipboard.getData('text/plain') || '') : '';
        const isHayaPasteEnabled = <?php echo (function_exists('td_is_haya_user') && td_is_haya_user()) ? 'true' : 'false'; ?>;
        if (isHayaPasteEnabled && plainText && plainText.includes('\t')) {
            const parsedRows = parseExcelExportRows(plainText);
            if (parsedRows.length > 0) {
                e.preventDefault();
                e.stopPropagation();
                if (typeof e.stopImmediatePropagation === 'function') {
                    e.stopImmediatePropagation();
                }
                applyExcelExportRows(parsedRows);
                return;
            }
        }
        const activeEl = e.target || document.activeElement;
        const isTextInput = activeEl && (activeEl.tagName === 'INPUT' || activeEl.tagName === 'TEXTAREA' || activeEl.isContentEditable);
        if (isTextInput && plainText !== '') {
            return;
        }

        let pastedFile = null;
        const files = clipboard.files || [];
        for (const f of files) {
            if (isAllowed(f)) {
                pastedFile = normalizeUploadFile(f);
                break;
            }
        }
        if (!pastedFile && clipboard.items) {
            for (const item of clipboard.items) {
                if (item.kind === 'file') {
                    const f = item.getAsFile();
                    if (f && isAllowed(f)) {
                        pastedFile = normalizeUploadFile(f);
                        break;
                    }
                }
            }
        }
        if (!pastedFile) return;

        e.preventDefault();
        setFile(pastedFile);
    }

    document.addEventListener('paste', handlePaste, true);
})();
</script>

<script>
function calculateTicketProfit(i) {
    const buy = parseFloat(document.getElementById('buying_cost_' + i).value) || 0;
    const sell = parseFloat(document.getElementById('selling_cost_' + i).value) || 0;
    const profitInput = document.getElementById('profit_' + i);
    if (profitInput) {
        profitInput.value = (sell - buy).toFixed(2);
    }
}

function calculateProfit() {
    var buying = parseFloat(document.getElementById('buying_cost').value) || 0;
    var selling = parseFloat(document.getElementById('selling_cost').value) || 0;
    
    var profit = selling - buying;
    var profitInput = document.getElementById('profit');
    if (profitInput) {
        profitInput.value = profit.toFixed(2);
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('single-booking-form') || document.querySelector('#booking-details-form form');

    function clearFormAlert(targetForm) {
        if (!targetForm) return;
        const existing = targetForm.querySelectorAll('.td-ajax-form-alert');
        existing.forEach(el => el.remove());
    }

    function showFormAlert(targetForm, html) {
        if (!targetForm) return;
        clearFormAlert(targetForm);
        const div = document.createElement('div');
        div.className = 'td-ajax-form-alert';
        div.style.cssText = 'padding:12px 16px;border-radius:8px;margin-top:12px;font-size:13.5px;background:#fee2e2;color:#991b1b;border:1px solid #fecaca;';
        div.innerHTML = html;
        const footer = targetForm.querySelector('.td-sale-footer') || targetForm;
        footer.parentNode.insertBefore(div, footer);
    }

    if (form) {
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
        function submitBookingForm(confirmDuplicate) {
            const submitBtn = document.getElementById('header-save-booking') || document.querySelector('.top-save-btn') || form.querySelector('button[type="submit"]');
            const originalBtnText = submitBtn ? (submitBtn.dataset.origText || submitBtn.textContent) : 'Save sale';
            if (submitBtn) {
                submitBtn.dataset.origText = originalBtnText;
                submitBtn.disabled = true;
                submitBtn.textContent = 'Saving...';
            }
            
            clearFormAlert(form);
            
            const formData = new FormData(form);
            formData.append('ajax', '1');
            formData.append('save_booking', '1');
            if (confirmDuplicate) {
                formData.append('confirm_duplicate', '1');
            }
            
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
                    const savedLabel = (data.count && data.count > 1) ? (data.count + ' Sales') : 'Sale';
                    alertDiv.textContent = '✓ ' + savedLabel + ' Saved Successfully!';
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
                } else if (data.status === 'duplicate') {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.textContent = originalBtnText;
                    }
                    if (typeof window.tdShowDuplicateConfirmModal === 'function') {
                        window.tdShowDuplicateConfirmModal(data, function() {
                            submitBookingForm(true);
                        });
                    } else if (window.confirm((data.message || 'This entry already exists.') + '\n\nSave again with -1, -2?')) {
                        submitBookingForm(true);
                    }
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
        }

        form.addEventListener('submit', function(e) {
            e.preventDefault();
            submitBookingForm(false);
        });
    }
});
</script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const prefill = <?php echo json_encode($booking_enquiry_prefill, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    if (!prefill || !Object.keys(prefill).length) return;
    const setAll = (name, value, force = false) => {
        if (value === null || value === undefined || value === '') return;
        document.querySelectorAll('[name="' + name + '"], [data-field="' + name + '"]').forEach(el => {
            if (force || !el.value) el.value = value;
        });
    };
    const typeMap = {
        Flight:'ticket', Flights:'ticket', Hotel:'hotel', Hotels:'hotel', Visa:'visa', Insurance:'insurance', Other:'other',
        'Holiday Package':'package', Holidays:'package', 'Tour Package':'tour', Tours:'tour',
        Transfers:'transfer', Cruises:'cruise', 'Car Rental':'car_rental', 'API/XML':'api_xml',
        'White Label':'white_label', 'Corporate Travel':'corporate_travel'
    };
    const type = typeMap[prefill.service_type] || '';
    if (type) {
        document.querySelectorAll('[name="document_type"], [data-field="document_type"]').forEach(el => {
            if (el.tagName === 'SELECT') { el.value = type; el.dispatchEvent(new Event('change', {bubbles:true})); }
        });
    }
    const apply = () => {
        setAll('customer_name', prefill.customer_name); setAll('customer_mobile', prefill.mobile); setAll('customer_email', prefill.email);
        setAll('passenger_name', prefill.customer_name);
        setAll('from_city', prefill.from_location); setAll('to_city', prefill.to_location); setAll('departure_date', prefill.service_date);
        setAll('sector', (prefill.from_location && prefill.to_location) ? (prefill.from_location + '/' + prefill.to_location) : (prefill.from_location || prefill.to_location || ''));
        setAll('other_from', prefill.from_location); setAll('other_to', prefill.to_location); setAll('other_service_date', prefill.service_date);
        setAll('other_service_name', prefill.service_type);
        setAll('hotel_city', prefill.to_location || prefill.from_location); setAll('hotel_check_in', prefill.service_date); setAll('hotel_guest_names', prefill.customer_name);
        setAll('visa_country', prefill.to_location); setAll('visa_submission_date', prefill.service_date); setAll('visa_full_name', prefill.customer_name);
        setAll('passport_full_name', prefill.customer_name);
        setAll('insurance_destination', prefill.to_location); setAll('insurance_start_date', prefill.service_date); setAll('insurance_insured_name', prefill.customer_name);
        setAll('package_destinations', prefill.to_location); setAll('package_start_date', prefill.service_date); setAll('package_guest_names', prefill.customer_name);
        setAll('package_adults_count', prefill.passenger_count, true); setAll('hotel_adults_count', prefill.passenger_count, true); setAll('no_of_adults', prefill.passenger_count, true);
        setAll('selling_cost', prefill.selling_cost); setAll('assigned_user', prefill.assigned_user);
        const notes = [prefill.remarks || '', prefill.confirmation_note || '', prefill.passenger_count ? 'Passenger count: ' + prefill.passenger_count : ''].filter(Boolean).join('\n');
        setAll('remarks', notes.trim()); setAll('other_details', notes.trim());
    };
    apply(); setTimeout(apply, 150);
});
</script>
<?php td_render_sale_multi_item_script($active_service_type, !empty($ticket_path), (bool) $booking_enquiry); ?>
<?php td_render_customer_payment_script(); ?>
<?php td_render_duplicate_confirm_modal(); ?>
</body>
</html>
