<?php
/**
 * Booking OCR Helper Functions
 */

if (!function_exists('normalize_booking_text')) {
    function normalize_booking_text($text) {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        // Normalize whitespace (multiple spaces/tabs to a single space)
        $text = preg_replace('/[ \t]+/', ' ', $text);
        // Remove repeated empty lines (more than two consecutive newlines)
        $text = preg_replace('/\n{3,}/', "\n\n", $text);
        return trim($text);
    }
}

if (!function_exists('detect_booking_document_type')) {
    function detect_booking_document_type($text) {
        if (empty($text)) {
            return 'unknown';
        }

        $normalized = strtolower(normalize_booking_text($text));

        $flight_score = 0;
        $hotel_score = 0;
        $visa_score = 0;

        $flight_indicators_matched = 0;
        $hotel_indicators_matched = 0;
        $visa_indicators_matched = 0;

        // --- FLIGHT INDICATORS ---
        // Very strong titles (+5)
        $flight_titles = [
            'electronic flight ticket',
            'e-ticket',
            'flight ticket',
            'electronic ticket',
            'airarabia',
            'air arabia',
            'flydubai',
            'fludubai',
            'fly dubai',
            'flydubai booking reference'
        ];
        foreach ($flight_titles as $title) {
            if (strpos($normalized, $title) !== false) {
                $flight_score += 5;
                $flight_indicators_matched++;
            }
        }

        // Strong service-specific phrases (+3)
        $flight_phrases = [
            'airline pnr',
            'flight number',
            'flight no',
            'ticket number',
            'ticket number(s)',
            'passenger information',
            'passenger details',
            'boarding pass',
            'baggage allowance',
            'travel itinerary',
            'online check-in',
            'manage your booking',
            'reservation number',
            'confirmed reservation',
            'booking reference',
            'hand baggage',
            'checked baggage',
            'seat unassigned',
            'in-flight entertainment',
            'dietary preferences',
            'transit in',
            'iata no',
            'operated by'
        ];
        foreach ($flight_phrases as $phrase) {
            if (strpos($normalized, $phrase) !== false) {
                $flight_score += 3;
                $flight_indicators_matched++;
            }
        }

        // Sector/route pattern like CCJ - DXB or DOH/SHJ (+1)
        if (preg_match('/\b[a-z]{3}\s*(?:\-|to|>|\/|✈)\s*[a-z]{3}\b/i', $normalized)) {
            $flight_score += 1;
            $flight_indicators_matched++;
        }
        // Flight number pattern like IX 343, G9082, 9P741 (+1)
        if (preg_match('/\b(?:[a-z]{2,3}|[a-z]\d|\d[a-z])\s*\d{3,4}\b/i', $normalized)) {
            $flight_score += 1;
            $flight_indicators_matched++;
        }
        // Ticket number pattern like 220-2834579620 (+1)
        if (preg_match('/\b\d{3}-\d{10}\b/i', $normalized) || preg_match('/\b\d{10,14}\b/i', $normalized)) {
            $flight_score += 1;
            $flight_indicators_matched++;
        }


        // --- HOTEL INDICATORS ---
        // Very strong titles (+5)
        $hotel_titles = [
            'hotel booking',
            'hotel booking - confirmed',
            'hotel voucher',
            'hotel confirmation',
            'booking confirmation'
        ];
        foreach ($hotel_titles as $title) {
            if (strpos($normalized, $title) !== false) {
                $hotel_score += 5;
                $hotel_indicators_matched++;
            }
        }

        // Strong service-specific phrases (+3)
        $hotel_phrases = [
            'check-in date',
            'check-out date',
            'check-in:',
            'check-out:',
            'no. of nights',
            'no.of nights',
            'room type',
            'room only',
            'room details',
            'guest details',
            'adults name',
            'child name & age',
            'hotel address',
            'room occupancy',
            'city tax',
            'resort fee'
        ];
        foreach ($hotel_phrases as $phrase) {
            if (strpos($normalized, $phrase) !== false) {
                $hotel_score += 3;
                $hotel_indicators_matched++;
            }
        }

        // Address indicator (+1)
        if (strpos($normalized, 'address:') !== false && (strpos($normalized, 'hotel') !== false || strpos($normalized, 'room') !== false)) {
            $hotel_score += 1;
            $hotel_indicators_matched++;
        }
        // Room listing patterns like Room 1, Room 2 (+1)
        if (preg_match('/room\s*\d+/i', $normalized)) {
            $hotel_score += 1;
            $hotel_indicators_matched++;
        }
        // Guest counts (+1)
        if (preg_match('/\b\d+\s*adult/i', $normalized) || preg_match('/\b\d+\s*child/i', $normalized)) {
            $hotel_score += 1;
            $hotel_indicators_matched++;
        }

        // --- VISA INDICATORS ---
        // Very strong titles (+5)
        $visa_titles = [
            'evisa',
            'e-visa',
            'ksa visa',
            'type of visa',
            'electronic visa',
            'entry permit',
            'entry permit no',
            'visa grant notice',
            'general directorate of residency and foreigners affairs',
            'federal authority for identity',
            'saudi digital embassy'
        ];
        foreach ($visa_titles as $title) {
            if (strpos($normalized, $title) !== false) {
                $visa_score += 5;
                $visa_indicators_matched++;
            }
        }

        // Strong service-specific phrases (+3)
        $visa_phrases = [
            'u.i.d. no',
            'u.i.d no',
            'uid no',
            'allowed to enter',
            'place of birth',
            'date of birth',
            'birth date',
            'passport no',
            'maximum stay',
            'duration of stay',
            'valid until',
            'date & place of issue',
            'date and place of issue',
            'date of issue',
            'place of issue',
            'visa number',
            'visa no',
            'permit no',
            'application no',
            'tourism - single',
            'tourism - multiple',
            'visit visa',
            'umrah operator'
        ];
        foreach ($visa_phrases as $phrase) {
            if (strpos($normalized, $phrase) !== false) {
                $visa_score += 3;
                $visa_indicators_matched++;
            }
        }

        // --- CONTRADICTION ADJUSTMENTS ---
        if ($flight_score > 0 && $hotel_score > 0) {
            // Reduce scores based on cross-talk
            if ($flight_score > $hotel_score) {
                $hotel_score -= 2;
            } else {
                $flight_score -= 2;
            }
        }

        // --- SAFETY VALIDATIONS ---
        $min_score = 6;
        $min_diff = 3;

        if ($visa_score >= $min_score && $visa_indicators_matched >= 2 && ($visa_score - max($flight_score, $hotel_score)) >= $min_diff) {
            return 'visa';
        }

        if ($flight_score >= $min_score && $flight_indicators_matched >= 2 && ($flight_score - max($hotel_score, $visa_score)) >= $min_diff) {
            return 'flight_ticket';
        }

        if ($hotel_score >= $min_score && $hotel_indicators_matched >= 2 && ($hotel_score - max($flight_score, $visa_score)) >= $min_diff) {
            return 'hotel_voucher';
        }

        return 'unknown';
    }
}

if (!function_exists('clean_ocr_extracted_value')) {
    function clean_ocr_extracted_value($value) {
        $value = preg_replace('/[ \t]+/', ' ', trim($value));
        $value = preg_replace('/\s*(?:\||,|;)\s*$/', '', $value);
        return trim($value);
    }
}

if (!function_exists('normalize_flight_ocr_date')) {
    function normalize_flight_ocr_date($value) {
        $timestamp = strtotime(clean_ocr_extracted_value($value));
        return $timestamp ? date('Y-m-d', $timestamp) : '';
    }
}

if (!function_exists('normalize_flight_ocr_time')) {
    function normalize_flight_ocr_time($value) {
        $value = strtoupper(clean_ocr_extracted_value($value));
        $timestamp = strtotime($value);
        return $timestamp ? date('H:i', $timestamp) : '';
    }
}

if (!function_exists('normalize_flight_airline_name')) {
    function normalize_flight_airline_name($name) {
        $name = clean_ocr_extracted_value($name);
        $compact = strtolower(preg_replace('/\s+/', '', $name));
        $canonical = [
            'airarabia' => 'Air Arabia',
            'flyjinnah' => 'Fly Jinnah',
            'flydubai' => 'Flydubai',
            'fludubai' => 'Flydubai',
            'airindiaexpress' => 'Air India Express',
            'airindia' => 'Air India',
            'indigo' => 'IndiGo',
            'etihadairways' => 'Etihad Airways',
            'etihad' => 'Etihad',
            'qatarairways' => 'Qatar Airways',
            'omanair' => 'Oman Air',
            'akasaair' => 'Akasa Air',
            'spicejet' => 'SpiceJet',
            'vistara' => 'Vistara',
            'emirates' => 'Emirates',
            'saudia' => 'Saudia',
            'flynas' => 'Flynas',
            'salamair' => 'SalamAir',
            'jazeeraairways' => 'Jazeera Airways',
            'gulfair' => 'Gulf Air',
            'kuwaitairways' => 'Kuwait Airways',
            'turkishairlines' => 'Turkish Airlines',
            'airasia' => 'AirAsia',
        ];
        return $canonical[$compact] ?? $name;
    }
}

if (!function_exists('extract_flight_itinerary_section')) {
    function extract_flight_itinerary_section($text) {
        if (preg_match('/Travel\s+Itinerary\b([\s\S]*?)(?=\s+(?:Passengers|Extras|We look forward|Important Information|Terms\s*(?:&|and)\s*Conditions|1\.\s*Visa)\b|$)/i', $text, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/Departure\s+from\s+[A-Za-z][A-Za-z\s.\-]*\([\s\S]*?(?=\s+(?:Payment\s+reference|Booked\s+on|Invoice\s*:|Need\s+help|All\s+rights\s+reserved|Terms\s*(?:&|and)\s*Conditions)\b|$)/i', $text, $m)) {
            return trim($m[0]);
        }
        // Air India Express / "Onward" confirmation layout: skip top "Itinerary generated on / Booked on (UTC)" header and stop before passenger/add-on table.
        if (preg_match('/(?:boarding\s+pass|Booked\s+on[^\n]*\(UTC\))([\s\S]*?)(?=\s+(?:Name\s+Seat\b|Selected\s+Fare\b|Terms\s*(?:&|and)\s*Conditions|1\.\s*Visa)\b|$)/i', $text, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/([\s\S]*?)(?=\s+(?:Terms\s*(?:&|and)\s*Conditions|1\.\s*Visa,\s*Travel\s*Documents)\b|$)/i', $text, $m)) {
            return trim($m[1]);
        }
        return $text;
    }
}

if (!function_exists('extract_flight_pnr_value')) {
    function extract_flight_pnr_value($text) {
        $reserved_words = [
            'CONFIRMED', 'NUMBER', 'BASIC', 'ONLINE', 'BOOKING', 'TICKET',
            'RESERVATION', 'ITINERARY', 'ECONOMY', 'BUSINESS', 'PASSENGER',
            'PASSENGERS', 'PLEASE', 'CHECK', 'STATUS', 'FLYDUBAI', 'FLUDUBAI',
            'REFERENCE', 'PRIMARY', 'ADULT', 'THANK', 'LOCAL', 'FLIGHT',
            'TIMES', 'TOTAL', 'HAND', 'DIETARY', 'SEAT', 'UNASSIGNED', 'BAGGAGE'
        ];
        $is_valid_pnr = function($candidate) use ($reserved_words) {
            $candidate = strtoupper(trim($candidate));
            if ($candidate === '' || !preg_match('/^[A-Z0-9]{5,8}$/', $candidate)) {
                return false;
            }
            if (in_array($candidate, $reserved_words, true)) {
                return false;
            }
            // Pure-alpha strings of length >= 7 are usually English words unless mixed with digits.
            if (ctype_alpha($candidate) && strlen($candidate) >= 7) {
                return false;
            }
            return true;
        };

        if (preg_match('/(?:Airline\s*PNR|Booking\s*(?:Ref|Reference)|PNR)\s*[:\-#]?\s*((?-i:[A-Z0-9]{5,8}))\b/i', $text, $m)) {
            if ($is_valid_pnr($m[1])) {
                return strtoupper(clean_ocr_extracted_value($m[1]));
            }
        }

        if (preg_match('/(?:^|\s)((?-i:[A-Z0-9]{5,8}))\s+(?:flydubai\s+|fludubai\s+|airline\s+)?booking\s*(?:ref|reference)\b/i', $text, $m)) {
            if ($is_valid_pnr($m[1])) {
                return strtoupper(clean_ocr_extracted_value($m[1]));
            }
        }

        if (preg_match('/((?:[^\n]{0,80}?))\s+(?:flydubai\s+|fludubai\s+)?booking\s*(?:ref|reference)\b/i', $text, $m)) {
            if (preg_match_all('/(?:^|\s)((?-i:[A-Z0-9]{5,8}))(?=\s|$)/', $m[1], $cands)) {
                foreach (array_reverse($cands[1]) as $cand) {
                    if ($is_valid_pnr($cand)) {
                        return strtoupper(clean_ocr_extracted_value($cand));
                    }
                }
            }
        }

        if (preg_match('/(?:Reservation\s*(?:Number|No)|Record\s*Locator|Confirmation\s*(?:Number|No))\s*[:\-#]?\s*(?:\r?\n)?\s*((?-i:[A-Z0-9]{5,8}))\b/i', $text, $m)) {
            if ($is_valid_pnr($m[1])) {
                return strtoupper(clean_ocr_extracted_value($m[1]));
            }
        }

        // Two-column header layouts place "Reservation Number" or "flydubai booking reference" near the PNR on adjacent lines.
        $lines = explode("\n", str_replace("\r", "", $text));
        $line_count = count($lines);
        for ($i = 0; $i < $line_count; $i++) {
            if (preg_match('/(?:Reservation\s*(?:Number|No)|(?:flydubai\s+|fludubai\s+)?Booking\s*(?:Ref|Reference)|Record\s*Locator)\b/i', $lines[$i])) {
                // Check lines above first (flydubai places PNR above "flydubai booking reference")
                for ($offset = 1; $offset <= 2; $offset++) {
                    if (!isset($lines[$i - $offset])) break;
                    $prev_line = trim($lines[$i - $offset]);
                    if ($prev_line === '') continue;
                    if (preg_match('/(?:^|\s)((?-i:[A-Z0-9]{5,8}))\s*$/', $prev_line, $m)) {
                        if ($is_valid_pnr($m[1])) {
                            return strtoupper(clean_ocr_extracted_value($m[1]));
                        }
                    }
                    break;
                }
                for ($offset = 1; $offset <= 2; $offset++) {
                    if (!isset($lines[$i + $offset])) break;
                    $next_line = trim($lines[$i + $offset]);
                    if ($next_line === '') continue;
                    if (preg_match('/(?:^|\s)((?-i:[A-Z0-9]{5,8}))\s*$/', $next_line, $m)) {
                        if ($is_valid_pnr($m[1])) {
                            return strtoupper(clean_ocr_extracted_value($m[1]));
                        }
                    }
                    break;
                }
            }
        }

        return '';
    }
}

if (!function_exists('extract_flight_itinerary_segments')) {
    function extract_flight_itinerary_segments($text) {
        $section = extract_flight_itinerary_section($text);
        if ($section === '') {
            return [];
        }

        $non_airport_codes = [
            'JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC',
            'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN',
            'UTC', 'GMT', 'IST', 'GST', 'AST', 'EST', 'PST', 'ONS',
            'PIN', 'PNR', 'TAX', 'FEE', 'AED', 'USD', 'QAR', 'PKR', 'INR', 'SAR', 'EUR', 'GBP',
            'MAX', 'BAG', 'THE', 'AND', 'FOR', 'REF', 'ETA', 'ETD', 'HRS', 'MIN', 'FLT', 'PAX',
            'ALL', 'ARE', 'NOT', 'YOU', 'OUR', 'VIA', 'PER', 'DAY', 'BOX', 'GET', 'CAN', 'BUY',
            'NOW', 'LOW', 'KGS', 'QTY', 'ADD', 'ONE', 'TWO', 'NEW', 'OLD', 'END', 'OUT', 'OFF',
            'SET', 'YES', 'ANY', 'USE'
        ];
        $non_carrier_prefixes = ['NO', 'ID', 'TO', 'IN', 'ON', 'AT', 'BY', 'OR', 'OF', 'AM', 'PM', 'KG', 'PO', 'HE', 'WE', 'IS', 'IT', 'AS', 'IF', 'SO', 'DO', 'GO', 'UP', 'AN', 'MY', 'US'];

        $flight_numbers = [];
        $flight_offsets = [];
        if (preg_match_all('/(?<![A-Za-z0-9])((?-i:[A-Z]{2}|[A-Z]\d|\d[A-Z])\s*\d{3,4}[A-Z]?)(?![A-Za-z0-9])/', $section, $fm, PREG_OFFSET_CAPTURE)) {
            foreach ($fm[1] as $match) {
                $fn = preg_replace('/\s+/', ' ', strtoupper(trim($match[0])));
                $prefix = substr(preg_replace('/\s+/', '', $fn), 0, 2);
                if (in_array($prefix, $non_carrier_prefixes, true)) {
                    continue;
                }
                if (!in_array($fn, $flight_numbers, true)) {
                    $flight_numbers[] = $fn;
                }
                $flight_offsets[] = $match[1];
            }
        }
        // Also capture OCR-mixed-case flight numbers explicitly following "Flight" (e.g. "Flight Fz 020/Fz 301")
        if (preg_match('/\b(?:Flight|Flt)\s+([A-Za-z]{2}\s*\d{2,5}[A-Za-z]?(?:\s*\/\s*[A-Za-z]{2}\s*\d{2,5}[A-Za-z]?)*)/i', $section, $flm)) {
            $parts = preg_split('/\s*\/\s*/', trim($flm[1]));
            foreach ($parts as $part) {
                $fn = preg_replace('/\s+/', ' ', strtoupper(trim($part)));
                $prefix = substr(preg_replace('/\s+/', '', $fn), 0, 2);
                if ($fn !== '' && !in_array($prefix, $non_carrier_prefixes, true) && !in_array($fn, $flight_numbers, true)) {
                    $flight_numbers[] = $fn;
                }
            }
        }

        $legs = [];
        $is_flydubai_layout = (bool) preg_match('/\bDeparture\s+from\b/i', $section) || (bool) preg_match('/\b(?:flydubai|fludubai)\b/i', $text);
        if (!$is_flydubai_layout) {
            for ($i = 0; $i < count($flight_offsets); $i++) {
                $start = $flight_offsets[$i];
                $end = isset($flight_offsets[$i + 1]) ? $flight_offsets[$i + 1] : strlen($section);
                $slice = substr($section, $start, $end - $start);
                $codes = [];
                if (preg_match_all('/(?-i:\b[A-Z]{3}\b)/', $slice, $cm)) {
                    foreach ($cm[0] as $code) {
                        if (!in_array($code, $non_airport_codes, true) && !in_array($code, $codes, true)) {
                            $codes[] = $code;
                        }
                        if (count($codes) >= 2) {
                            break;
                        }
                    }
                }
                if (count($codes) >= 2) {
                    $legs[] = [$codes[0], $codes[1]];
                }
            }
        }

        // Flydubai / card-based layout: scan airport codes in order after stripping "Transit in City (CODE)" parentheticals.
        $transit_code = '';
        if (preg_match('/\bTransit\s+in\s+[^\r\n]*\(\s*([A-Z0-9]{3})\s*\)/i', $section, $trm)) {
            $transit_code = strtoupper($trm[1]);
        }
        if (empty($legs)) {
            $clean_section = preg_replace('/\bTransit\s+in\s+[A-Za-z\s.\-]*\(\s*[A-Z0-9]{3}\s*\)(?:\s*\|\s*[0-9hmin\s]+)?/i', '', $section);
            $ordered_codes = [];
            if (preg_match_all('/(?-i:\b[A-Z]{3}\b)/', $clean_section, $cm)) {
                foreach ($cm[0] as $code) {
                    if (!in_array($code, $non_airport_codes, true)) {
                        $ordered_codes[] = $code;
                    }
                }
            }
            if (count($ordered_codes) >= 2) {
                $first_code = $ordered_codes[0];
                $last_code = $ordered_codes[count($ordered_codes) - 1];
                // If the last captured code equals the transit hub (e.g. final destination code was garbled by OCR),
                // leave destination empty so fallback OCR pass or airport-name mapping can supply it.
                if ($transit_code !== '' && $last_code === $transit_code) {
                    $last_code = '';
                }
                $legs[] = [$first_code, $last_code];
            } elseif (count($ordered_codes) === 1) {
                $legs[] = [$ordered_codes[0], ''];
            }
        }

        // Supplement or populate legs from an Extras Sector table (e.g. "Sector DOH/SHJ SHJ/ISB").
        if (empty($legs) && preg_match('/\bSector\b([\s\S]{0,120})/i', $text, $sm)) {
            if (preg_match_all('/(?-i:\b([A-Z]{3})\/([A-Z]{3})\b)/', $sm[1], $pairs, PREG_SET_ORDER)) {
                foreach ($pairs as $pair) {
                    $legs[] = [$pair[1], $pair[2]];
                }
            }
        }

        $month_regex = '(?:January|February|March|April|May|June|July|August|September|October|November|December|Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Sept|Oct|Nov|Dec)';
        $date_times = [];
        if (preg_match_all('/\b([0-9]{1,2}\s+[A-Za-z]{3,9}\s+[0-9]{4}|' . $month_regex . '\s+[0-9]{1,2},?\s+[0-9]{4}|[0-9]{1,2}[\/\-][0-9]{1,2}[\/\-][0-9]{2,4}|[0-9]{4}[\/\-][0-9]{1,2}[\/\-][0-9]{1,2})\s+([0-9]{1,2}:[0-9]{2}(?:\s*[AaPp][Mm])?)\b/i', $section, $dtm, PREG_SET_ORDER)) {
            foreach ($dtm as $dt) {
                $d = normalize_flight_ocr_date($dt[1]);
                $t = normalize_flight_ocr_time($dt[2]);
                if ($d !== '' && $t !== '') {
                    $date_times[] = ['date' => $d, 'time' => $t];
                }
            }
        }

        // Separate dates and times (e.g. flydubai puts "22 December 2026, Tuesday" on a line above "22:40";
        // Air India Express puts "01:45 ... 08:30" above "Sun, Dec 20 2026   Sun, Dec 20 2026").
        $separate_dates = [];
        $separate_times = [];
        if (empty($date_times)) {
            if (preg_match_all('/\b([0-9]{1,2}\s+' . $month_regex . '\s+[0-9]{4}|' . $month_regex . '\s+[0-9]{1,2},?\s+[0-9]{4}|[0-9]{1,2}[\/\-][0-9]{1,2}[\/\-][0-9]{4}|[0-9]{4}[\/\-][0-9]{1,2}[\/\-][0-9]{1,2})\b/i', $section, $dm)) {
                foreach ($dm[1] as $raw_date) {
                    $d = normalize_flight_ocr_date($raw_date);
                    if ($d !== '') {
                        $separate_dates[] = $d;
                    }
                }
            }
            if (preg_match_all('/\b((?:[01]?\d|2[0-3]):[0-5]\d(?:\s*[AaPp][Mm])?)\b(?!\s*\(?(?:UTC|GMT)\b)/i', $section, $tm)) {
                foreach ($tm[1] as $raw_time) {
                    $t = normalize_flight_ocr_time($raw_time);
                    if ($t !== '') {
                        $separate_times[] = $t;
                    }
                }
            }
        }

        if (empty($flight_numbers) && empty($legs) && empty($date_times) && empty($separate_dates) && empty($separate_times)) {
            return [];
        }

        $result = [
            'flight_number' => '',
            'from_city' => '',
            'to_city' => '',
            'departure_date' => '',
            'departure_time' => '',
            'arrival_date' => '',
            'arrival_time' => ''
        ];

        $is_round_trip = count($legs) > 1 && $legs[0][0] === $legs[count($legs) - 1][1] && stripos($section, 'Transit in') === false;

        if (!empty($flight_numbers)) {
            $result['flight_number'] = $is_round_trip ? $flight_numbers[0] : implode(' / ', $flight_numbers);
        }

        if (!empty($legs)) {
            if ($is_round_trip) {
                $result['from_city'] = $legs[0][0];
                $result['to_city'] = $legs[0][1];
            } else {
                $result['from_city'] = $legs[0][0];
                $result['to_city'] = $legs[count($legs) - 1][1];
            }
        }

        if (count($date_times) >= 2) {
            $result['departure_date'] = $date_times[0]['date'];
            $result['departure_time'] = $date_times[0]['time'];
            $arrival_idx = $is_round_trip ? 1 : (count($date_times) - 1);
            $result['arrival_date'] = $date_times[$arrival_idx]['date'];
            $result['arrival_time'] = $date_times[$arrival_idx]['time'];
        } elseif (count($date_times) === 1) {
            $result['departure_date'] = $date_times[0]['date'];
            $result['departure_time'] = $date_times[0]['time'];
        } else {
            if (count($separate_dates) >= 2) {
                $result['departure_date'] = $separate_dates[0];
                $result['arrival_date'] = $separate_dates[count($separate_dates) - 1];
            } elseif (count($separate_dates) === 1) {
                $result['departure_date'] = $separate_dates[0];
            }
            if (count($separate_times) >= 2) {
                $result['departure_time'] = $separate_times[0];
                $result['arrival_time'] = $separate_times[count($separate_times) - 1];
            } elseif (count($separate_times) === 1) {
                $result['departure_time'] = $separate_times[0];
            }
        }

        return $result;
    }
}

if (!function_exists('extract_flight_ocr_details')) {
    function extract_flight_ocr_details($text, $fallback_text = '') {
        $data = [
            'booking_date' => date('Y-m-d'),
            'passenger_name' => '',
            'pnr' => '',
            'ticket_number' => '',
            'flight_number' => '',
            'airline_name' => '',
            'from_city' => '',
            'to_city' => '',
            'departure_date' => '',
            'departure_time' => '',
            'arrival_date' => '',
            'arrival_time' => '',
            'sector' => '',
            'pax_type' => 'Adult',
            'ticket_type' => 'ET',
            'issue_date' => date('Y-m-d'),
            'travel_rbd' => 'Y',
            'flight_class' => 'Economy',
            'gds' => 'GDS',
            'branch' => 'Main Branch'
        ];

        if (empty($text)) {
            return $fallback_text !== '' ? extract_flight_ocr_details($fallback_text) : $data;
        }

        $has_explicit_booking_date = false;

        // Booking / Issue Date
        $booking_date_pat = '(?:(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun)[a-z]*,?[ \t]+)?([0-9]{1,2}[ \t]+[A-Za-z]{3,9}[ \t]+[0-9]{2,4}|[A-Za-z]{3,9}[ \t]+[0-9]{1,2},?[ \t]+[0-9]{4}|[0-9]{1,2}[\/\-][0-9]{1,2}[\/\-][0-9]{2,4}|[0-9]{4}[\/\-][0-9]{1,2}[\/\-][0-9]{1,2})';
        if (preg_match('/(?:Booking|Issue|Issued)\s*Date\s*[:\-]?\s*' . $booking_date_pat . '/i', $text, $m)
            || preg_match('/\bBooked\s+on\s*[:\-]?\s*' . $booking_date_pat . '/i', $text, $m)) {
            $parsed_booking_date = normalize_flight_ocr_date($m[1]);
            if ($parsed_booking_date !== '') {
                $data['booking_date'] = $parsed_booking_date;
                $data['issue_date'] = $parsed_booking_date;
                $has_explicit_booking_date = true;
            }
        }

        // Passenger matches (retain multiple names when a ticket contains several PAX rows).
        $passenger_names = [];
        if (preg_match('/\b(?:Mstr|Mr|Ms|Mrs|Miss|Mses)\.?\s+([A-Za-z][A-Za-z .\-]{1,40}?)(?=[ \t]+(?:[^A-Za-z0-9\s]|[0-9]+\s*kg\b|Seat\b|Cabin\b))[^\n]*\r?\n[ \t]*([A-Z]{2,20})\s+(?:Check-in\b|Baggage\b)/m', $text, $pm)) {
            $passenger_names[] = clean_ocr_extracted_value($pm[1] . ' ' . $pm[2]);
        }
        if (empty($passenger_names) && preg_match_all('/\b(?:Mstr|Mr|Ms|Mrs|Miss|Mses)\.?\s+([a-zA-Z][a-zA-Z .\-]{1,40}?)(?=[ \t]+(?:(?-i:[A-Z]{3})\b|(?-i:[A-Z0-9]{2}\s*\d{3,5})\b|CONFIRMED\b|Reservation\s+Number\b|Booking\s+(?:Ref|Reference|Date)\b|E-?ticket\b|Ticket\b|Cabin\b|Seat\b|Economy\b|Business\b|Class\b|Primary\s+Adult\b|Adult\b|Child\b|Infant\b|[0-9]+\s*kg\b|[^A-Za-z0-9\s])|[ \t]*$)/im', $text, $matches)) {
            foreach ($matches[1] as $name) {
                $name = clean_ocr_extracted_value($name);
                if ($name !== '') $passenger_names[] = $name;
            }
        }
        if ($passenger_names) {
            $data['passenger_name'] = implode(', ', array_values(array_unique($passenger_names)));
        }

        if (preg_match('/([a-zA-Z][a-zA-Z \t.\-]{2,})\r?\nTicket\s*(?:number|No)/i', $text, $m)) {
            if (empty($data['passenger_name'])) $data['passenger_name'] = clean_ocr_extracted_value($m[1]);
        }
        if (empty($data['passenger_name'])) {
            if (preg_match('/\b(?:Mstr|Mr|Ms|Mrs|Miss|Mses)\.?\s+([a-zA-Z][a-zA-Z \t.\-]{1,30}?)(?:\s+(?:(?-i:[A-Z]{3})\b|\b(?-i:[A-Z0-9]{2}\d{2,5})\b|Cabin|Seat|Economy|Business|Class|CONFIRMED|Reservation|Primary\s+Adult|Adult))/i', $text, $m)) {
                $data['passenger_name'] = clean_ocr_extracted_value($m[1]);
            }
        }
        if (empty($data['passenger_name'])) {
            if (preg_match('/First\s*Name\s*[:\-]?\s*([A-Za-z][A-Za-z .\-]{1,30})\s*\n\s*Last\s*Name\s*[:\-]?\s*([A-Za-z][A-Za-z .\-]{1,30})/i', $text, $m)) {
                $data['passenger_name'] = clean_ocr_extracted_value($m[1] . ' ' . $m[2]);
            }
        }
        if (empty($data['passenger_name'])) {
            if (preg_match('/(?:Passenger|Pax|Traveller|Traveler)(?:\s*Name)?\s*[:\-]\s*([a-zA-Z][a-zA-Z \t\/.\-]{2,})/i', $text, $m)) {
                $data['passenger_name'] = clean_ocr_extracted_value($m[1]);
            }
        }
        if (empty($data['passenger_name'])) {
            if (preg_match('/\b(?:Hello|Dear)\s+([A-Za-z][A-Za-z .\-]{1,40}?)\s*,/m', $text, $m)) {
                $data['passenger_name'] = clean_ocr_extracted_value($m[1]);
            }
        }

        // PNR
        $data['pnr'] = extract_flight_pnr_value($text);

        // Ticket
        if (preg_match('/(?:Ticket|TKT|E-?Ticket)(?:\s*(?:Number|No|#|Number\(s\)|number\s*\(s\)))?\s*[:\-#\r\n\s]*\s*([0-9]{3}[\- ]?[0-9]{6,13}|[0-9]{10,16})/i', $text, $m)) {
            $data['ticket_number'] = clean_ocr_extracted_value($m[1]);
        } elseif (preg_match('/\b([0-9]{3}[\- ]?[0-9]{10})\b/', $text, $m)) {
            $data['ticket_number'] = clean_ocr_extracted_value($m[1]);
        }

        // Flight Number (explicit label first, including slash-separated multi-leg like "Flight FZ 020/FZ 301")
        if (preg_match('/(?:Flight|Flt)(?:\s*(?:Number|No))?\s*[:\-#]?\s*([A-Za-z][A-Za-z0-9]\s*[0-9]{2,5}[A-Za-z]?(?:\s*\/\s*[A-Za-z][A-Za-z0-9]\s*[0-9]{2,5}[A-Za-z]?)*)/i', $text, $m)) {
            $parts = preg_split('/\s*\/\s*/', trim($m[1]));
            $valid_parts = [];
            foreach ($parts as $part) {
                $fn = preg_replace('/\s+/', ' ', strtoupper(clean_ocr_extracted_value($part)));
                if (preg_match('/^(?:[A-Z]{2}|[A-Z]\d|\d[A-Z])\s*\d{2,5}[A-Z]?$/', $fn)) {
                    $valid_parts[] = $fn;
                }
            }
            if (!empty($valid_parts)) {
                $data['flight_number'] = implode(' / ', array_values(array_unique($valid_parts)));
            }
        }

        // From/To (explicit DEPARTURE/ARRIVAL block first)
        if (preg_match('/DEPARTURE\s*\n\s*(?-i:[A-Z]{3})\b/', $text)) {
            if (preg_match('/DEPARTURE\s*\n\s*((?-i:[A-Z]{3}))/', $text, $m)) {
                $data['from_city'] = clean_ocr_extracted_value($m[1]);
            }
        }
        if (preg_match('/ARRIVAL\s*\n\s*(?-i:[A-Z]{3})\b/', $text)) {
            if (preg_match('/ARRIVAL\s*\n\s*((?-i:[A-Z]{3}))/', $text, $m)) {
                $data['to_city'] = clean_ocr_extracted_value($m[1]);
            }
        }
        if (empty($data['from_city']) || empty($data['to_city'])) {
            if (preg_match('/DEPARTURE[^\n]*ARRIVAL[\s\S]{0,300}?^\s*((?-i:[A-Z]{3}))\b[^\n]*\b((?-i:[A-Z]{3}))\s*$/m', $text, $m)) {
                $data['from_city'] = clean_ocr_extracted_value($m[1]);
                $data['to_city'] = clean_ocr_extracted_value($m[2]);
            }
        }

        // Dates & Times (explicit DEPARTURE/ARRIVAL blocks)
        $date_pattern = '([0-9]{1,2}[ \t]*[a-zA-Z]{3,9}[ \t]*[0-9]{2,4}|[a-zA-Z]{3,9}[ \t]+[0-9]{1,2},?[ \t]+[0-9]{4}|[0-9]{1,2}[\/\-][0-9]{1,2}[\/\-][0-9]{2,4}|[0-9]{4}[\/\-][0-9]{1,2}[\/\-][0-9]{1,2})';
        $time_pattern = '([0-9]{1,2}:[0-9]{2}(?:\s*[aApPmM]*)?)';

        if (preg_match('/DEPARTURE\s*\n\s*[A-Z]{3}\s*\n\s*[A-Z\s]+\s*\n\s*\d{2}:\d{2}\s*\n\s*' . $date_pattern . '/i', $text, $m)) {
            $data['departure_date'] = normalize_flight_ocr_date($m[1]);
        } elseif (preg_match('/(?:Dep|Departure|Depart)\s*(?:Date)?\s*[:\-]?\s*' . $date_pattern . '/i', $text, $m)) {
            $data['departure_date'] = normalize_flight_ocr_date($m[1]);
        }

        if (preg_match('/DEPARTURE\s*\n\s*[A-Z]{3}\s*\n\s*[A-Z\s]+\s*\n\s*' . $time_pattern . '/i', $text, $m)) {
            $data['departure_time'] = normalize_flight_ocr_time($m[1]);
        }

        if (preg_match('/ARRIVAL\s*\n\s*[A-Z]{3}\s*\n\s*[A-Z\s]+\s*\n\s*\d{2}:\d{2}\s*\n\s*' . $date_pattern . '/i', $text, $m)) {
            $data['arrival_date'] = normalize_flight_ocr_date($m[1]);
        } elseif (preg_match('/Arr(?:ival)?\s*(?:Date)?\s*[:\-]?\s*' . $date_pattern . '/i', $text, $m)) {
            $data['arrival_date'] = normalize_flight_ocr_date($m[1]);
        }

        if (preg_match('/ARRIVAL\s*\n\s*[A-Z]{3}\s*\n\s*[A-Z\s]+\s*\n\s*' . $time_pattern . '/i', $text, $m)) {
            $data['arrival_time'] = normalize_flight_ocr_time($m[1]);
        }

        // Structured Travel Itinerary segment parsing (handles Air Arabia, Fly Jinnah, Flydubai, and multi-leg transit itineraries).
        $has_travel_itinerary = stripos($text, 'Travel Itinerary') !== false
            || preg_match('/\b(?:Air\s*Arabia|AirArabia|Fly\s*Jinnah|Flydubai|Fludubai|Departure\s+from|Transit\s+in)\b/i', $text);
        if ($has_travel_itinerary || empty($data['from_city']) || empty($data['to_city']) || empty($data['departure_date']) || empty($data['arrival_date']) || empty($data['departure_time']) || empty($data['arrival_time']) || empty($data['flight_number'])) {
            $itinerary = extract_flight_itinerary_segments($text);
            if (!empty($itinerary)) {
                foreach (['flight_number', 'from_city', 'to_city', 'departure_date', 'departure_time', 'arrival_date', 'arrival_time'] as $field) {
                    if (empty($data[$field]) && !empty($itinerary[$field])) {
                        $data[$field] = $itinerary[$field];
                    }
                }
            }
        }

        if (empty($data['from_city']) || empty($data['to_city'])) {
            if (preg_match('/\b((?-i:[A-Z]{3}))\s*(?:-|\bto\b|>|\/)\s*((?-i:[A-Z]{3}))\b/i', $text, $m)) {
                if (empty($data['from_city'])) $data['from_city'] = clean_ocr_extracted_value($m[1]);
                if (empty($data['to_city'])) $data['to_city'] = clean_ocr_extracted_value($m[2]);
            }
        }

        // Side-by-side itinerary layouts commonly place departure/arrival values on one line.
        if ((empty($data['departure_time']) || empty($data['arrival_time']))
            && preg_match('/^\s*' . $time_pattern . '\s+' . $time_pattern . '\s*$/im', $text, $m)) {
            if (empty($data['departure_time'])) $data['departure_time'] = normalize_flight_ocr_time($m[1]);
            if (empty($data['arrival_time'])) $data['arrival_time'] = normalize_flight_ocr_time($m[2]);
        }
        if ((empty($data['departure_date']) || empty($data['arrival_date']))
            && preg_match('/^\s*' . $date_pattern . '\s+' . $date_pattern . '\s*$/im', $text, $m)) {
            if (empty($data['departure_date'])) $data['departure_date'] = normalize_flight_ocr_date($m[1]);
            if (empty($data['arrival_date'])) $data['arrival_date'] = normalize_flight_ocr_date($m[2]);
        }

        // Flight Class
        $itinerary_section = extract_flight_itinerary_section($text);
        if (preg_match('/\b(Business|First\s*Class|Premium\s*Economy|Economy)\b/i', $itinerary_section, $m)) {
            $data['flight_class'] = ucwords(strtolower(clean_ocr_extracted_value($m[1])));
        }

        // Airline (prefer explicit airline mentions outside "Operated by ...", then flight carrier code, then operated-by)
        $text_without_operated_by = preg_replace('/\bOperated\s+by\s+[A-Za-z ]+/i', '', $text);
        $airline_regex = '/\b(Air\s*Arabia|AirArabia|Fly\s*Jinnah|FlyJinnah|Air India Express|Air India|IndiGo|Emirates|Etihad Airways|Etihad|Qatar Airways|Vistara|SpiceJet|Akasa Air|Oman Air|Saudia|Flydubai|Fludubai|Fly\s*dubai|Flynas|SalamAir|Jazeera Airways|Gulf Air|Kuwait Airways|Turkish Airlines|AirAsia)\b/i';
        $carrier_map = [
            'G9' => 'Air Arabia',
            '9P' => 'Fly Jinnah',
            '3O' => 'Air Arabia Maroc',
            'E5' => 'Air Arabia Egypt',
            '6E' => 'IndiGo',
            'EY' => 'Etihad Airways',
            'EK' => 'Emirates',
            'AI' => 'Air India',
            'IX' => 'Air India Express',
            'SG' => 'SpiceJet',
            'QP' => 'Akasa Air',
            'WY' => 'Oman Air',
            'SV' => 'Saudia',
            'FZ' => 'Flydubai',
            'QR' => 'Qatar Airways',
            'UK' => 'Vistara',
            'XY' => 'Flynas',
            'OV' => 'SalamAir',
            'J9' => 'Jazeera Airways',
            'GF' => 'Gulf Air',
            'KU' => 'Kuwait Airways',
            'TK' => 'Turkish Airlines',
            'AK' => 'AirAsia',
        ];
        if (preg_match($airline_regex, $text_without_operated_by, $m)) {
            $data['airline_name'] = normalize_flight_airline_name($m[1]);
        } elseif (!empty($data['flight_number'])) {
            $prefix = strtoupper(substr(preg_replace('/[^A-Z0-9]/', '', $data['flight_number']), 0, 2));
            $data['airline_name'] = $carrier_map[$prefix] ?? '';
        }
        if (empty($data['airline_name']) && preg_match($airline_regex, $text, $m)) {
            $data['airline_name'] = normalize_flight_airline_name($m[1]);
        }
        // When stylized "express" logo text is missed by OCR while "Operated by Air India Express" is present, upgrade "Air India" -> "Air India Express".
        if (preg_match('/\bAir\s*India\s*Express\b/i', $text) && ($data['airline_name'] === '' || $data['airline_name'] === 'Air India')) {
            $data['airline_name'] = 'Air India Express';
        }
        // Normalize OCR "1X 918" -> "IX 918" for Air India Express flights.
        if ($data['airline_name'] === 'Air India Express' && !empty($data['flight_number']) && preg_match('/^1X\s*(\d{2,5}[A-Z]?)$/i', $data['flight_number'], $fm)) {
            $data['flight_number'] = 'IX ' . strtoupper($fm[1]);
        }

        if ($fallback_text !== '') {
            $fallback_data = extract_flight_ocr_details($fallback_text);
            foreach (['passenger_name', 'pnr', 'ticket_number', 'flight_number', 'airline_name', 'from_city', 'to_city', 'departure_date', 'departure_time', 'arrival_date', 'arrival_time'] as $field) {
                if (empty($data[$field]) && !empty($fallback_data[$field])) {
                    $data[$field] = $fallback_data[$field];
                }
            }
            if (!$has_explicit_booking_date
                && (preg_match('/(?:Booking|Issue|Issued)\s*Date\s*[:\-]?|\bBooked\s+on\b/i', $fallback_text))) {
                $data['booking_date'] = $fallback_data['booking_date'];
                $data['issue_date'] = $fallback_data['issue_date'];
            }
        }

        if (!empty($data['from_city']) && !empty($data['to_city'])) {
            $data['sector'] = strtoupper($data['from_city'] . '-' . $data['to_city']);
        }

        return $data;
    }
}

if (!function_exists('extract_hotel_ocr_details')) {
    function extract_hotel_ocr_details($text) {
        $data = [
            'voucher_number' => '',
            'country' => 'Italy', // Default from sample
            'city' => 'Rome',     // Default from sample
            'hotel' => '',
            'region' => 'Lazio',
            'pnr' => '',
            'origin_country' => 'Saudi Arabia', // Default from sample nationality
            'gds' => 'None',
            'issuing_staff' => '',
            'booking_staff' => '',
            'issue_date' => date('Y-m-d'),
            'refund_eligibility_end_date' => '',
            'supplier_conf_no' => '',
            'hotel_conf_no' => '',
            'guests' => '',
            'check_in' => '',
            'check_out' => '',
            'room_type' => '',
            'meals_plan' => '',
            'no_of_adults' => 0,
            'no_of_children' => 0,
            'no_of_infants' => 0,
            'no_of_rooms' => 0,
            'no_of_nights' => 0,
            'booking_details' => '',
            'branch' => 'Main Branch',
            'rate_per_night' => '',
            'file_number' => '',
            'additional_ref' => '',
            'coupon_remark' => '',
            'customer_emp_no' => '',
            'pos_approval_code' => '',
            'terms_and_conditions' => 0,
            'pick_up' => 0,
            'drop_off' => 0,
            'booking_date' => date('Y-m-d')
        ];

        if (empty($text)) return $data;

        // Parse Booking Date
        if (preg_match('/Booking Date:\s*([0-9\-]{8,10})/i', $text, $m)) {
            $date_val = clean_ocr_extracted_value($m[1]);
            $parsed_time = strtotime($date_val);
            if ($parsed_time) {
                $data['booking_date'] = date('Y-m-d', $parsed_time);
                $data['issue_date'] = date('Y-m-d', $parsed_time);
            }
        }

        // Parse Booking ID (Voucher Number)
        if (preg_match('/Booking ID:\s*([A-Za-z0-9\-]+)/i', $text, $m)) {
            $data['voucher_number'] = clean_ocr_extracted_value($m[1]);
            $data['pnr'] = $data['voucher_number'];
        }

        // Parse Hotel Address, Name, City, Country
        $lines = explode("\n", $text);
        $address_line_idx = -1;
        for ($i = 0; $i < count($lines); $i++) {
            if (stripos($lines[$i], 'Address:') !== false) {
                $address_line_idx = $i;
                break;
            }
        }

        if ($address_line_idx !== -1) {
            // Trace backward to find non-empty lines
            $found_lines = [];
            for ($j = $address_line_idx - 1; $j >= 0; $j--) {
                $line = trim($lines[$j]);
                if ($line !== '') {
                    $found_lines[] = $line;
                }
                if (count($found_lines) >= 2) {
                    break;
                }
            }

            if (count($found_lines) >= 2) {
                // $found_lines[0] should be City/Country line
                // $found_lines[1] should be Hotel Name line
                $city_country = $found_lines[0];
                $data['hotel'] = clean_ocr_extracted_value($found_lines[1]);

                if (preg_match('/([^,]+)\s*,\s*([^,]+)/', $city_country, $m)) {
                    $data['city'] = clean_ocr_extracted_value($m[1]);
                    $data['country'] = clean_ocr_extracted_value($m[2]);
                    $data['region'] = $data['city'];
                }
            }
        }

        // Parse Dates (Check-in Date & Check-Out Date)
        // Find line containing 'Check-in Date' and look at lines below it
        $check_in_idx = -1;
        for ($i = 0; $i < count($lines); $i++) {
            if (stripos($lines[$i], 'Check-in Date') !== false) {
                $check_in_idx = $i;
                break;
            }
        }

        if ($check_in_idx !== -1) {
            // Search next 3 lines for dates
            $date_matches = [];
            $date_pattern = '\b\d{1,2}\s+[A-Za-z]{3,9}\s+\d{4}\b';
            for ($k = $check_in_idx + 1; $k <= $check_in_idx + 3; $k++) {
                if (isset($lines[$k])) {
                    if (preg_match_all('/' . $date_pattern . '/', $lines[$k], $m)) {
                        foreach ($m[0] as $d) {
                            $date_matches[] = $d;
                        }
                    }
                }
            }

            if (count($date_matches) >= 2) {
                $data['check_in'] = date('Y-m-d', strtotime($date_matches[0]));
                $data['check_out'] = date('Y-m-d', strtotime($date_matches[1]));
            }
        }

        // Parse Nights
        if (preg_match('/No\.Of Nights\s*\n\s*PAX & DETAILS\s+(\d+)/i', $text, $m)) {
            $data['no_of_nights'] = intval($m[1]);
        } elseif (preg_match('/No\.Of Nights.*\n.*\n\s*(\d+)/i', $text, $m)) {
            $data['no_of_nights'] = intval($m[1]);
        } elseif (!empty($data['check_in']) && !empty($data['check_out'])) {
            $diff = strtotime($data['check_out']) - strtotime($data['check_in']);
            $data['no_of_nights'] = max(1, ceil($diff / (60 * 60 * 24)));
        }

        // Parse Room details, Adults, Children, and Guests
        // Split by "Room "
        $room_parts = preg_split('/Room\s+\d+/i', $text);
        if (count($room_parts) > 1) {
            $total_rooms = count($room_parts) - 1;
            $data['no_of_rooms'] = $total_rooms;

            $total_adults = 0;
            $total_children = 0;
            $guest_names = [];
            $room_types = [];
            $meal_plans = [];

            // Ignore the first segment (which is before Room 1)
            for ($p = 1; $p < count($room_parts); $p++) {
                $part = $room_parts[$p];

                // Nationality & Guest count
                if (preg_match('/Nationality:\s*([A-Za-z ]+)\s+(\d+)\s*Adult/i', $part, $m)) {
                    $data['origin_country'] = clean_ocr_extracted_value($m[1]);
                    $total_adults += intval($m[2]);
                }
                if (preg_match('/(\d+)\s*Children/i', $part, $m)) {
                    $total_children += intval($m[1]);
                }

                // Room Type & Meal Plan
                if (preg_match('/([A-Za-z0-9 ]+)\s+Adults Name/i', $part, $m)) {
                    $room_types[] = clean_ocr_extracted_value($m[1]);
                }
                if (preg_match('/\((Room Only|Breakfast|Half Board|Full Board|All Inclusive|[^)]+)\)/i', $part, $m)) {
                    $meal_plans[] = clean_ocr_extracted_value($m[1]);
                }

                // Guest Names
                // Match lines starting with Mr, Mrs, Ms, Miss, Mstr inside this room segment
                $part_lines = explode("\n", $part);
                foreach ($part_lines as $pl) {
                    $pl_trimmed = trim($pl);
                    if (preg_match('/^(?:Mrs|Mr|Ms|Miss|Mstr)\b\.?\s+([a-zA-Z][a-zA-Z \t.\-]{3,})/i', $pl_trimmed)) {
                        $guest_names[] = clean_ocr_extracted_value($pl_trimmed);
                    }
                }
            }

            $data['no_of_adults'] = $total_adults;
            $data['no_of_children'] = $total_children;
            $data['guests'] = implode(", ", array_unique($guest_names));

            if (!empty($room_types)) {
                $data['room_type'] = implode(" + ", array_unique($room_types));
            }
            if (!empty($meal_plans)) {
                $data['meals_plan'] = implode(" + ", array_unique($meal_plans));
            }
        }

        // Terms and Conditions check
        if (stripos($text, 'Terms and Conditions') !== false || stripos($text, 'Terms & Conditions') !== false) {
            $data['terms_and_conditions'] = 1;
        }

        return $data;
    }
}

if (!function_exists('normalize_visa_ocr_date')) {
    function normalize_visa_ocr_date($value) {
        $value = clean_ocr_extracted_value($value);
        if ($value === '') {
            return '';
        }

        if (preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})$/', $value, $m)) {
            $dt = DateTime::createFromFormat('!Y-n-j', $m[1] . '-' . $m[2] . '-' . $m[3]);
            return $dt ? $dt->format('Y-m-d') : '';
        }

        if (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/', $value, $m)) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
            // UAE & most international visas use DD-MM-YYYY / DD/MM/YYYY.
            if ($month <= 12 && $day <= 31) {
                $dt = DateTime::createFromFormat('!j-n-Y', $day . '-' . $month . '-' . $year);
                if ($dt) {
                    return $dt->format('Y-m-d');
                }
            }
            if ($day <= 12 && $month <= 31) {
                $dt = DateTime::createFromFormat('!n-j-Y', $day . '-' . $month . '-' . $year);
                if ($dt) {
                    return $dt->format('Y-m-d');
                }
            }
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('Y-m-d', $timestamp) : '';
    }
}

if (!function_exists('clean_visa_latin_value')) {
    function clean_visa_latin_value($value) {
        // Drop trailing RTL/Arabic text when bilingual columns appear on the same line.
        $value = preg_replace('/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]+.*$/u', '', (string) $value);
        $value = preg_replace('/\s*:\s*$/', '', $value);
        return clean_ocr_extracted_value($value);
    }
}

if (!function_exists('extract_visa_ocr_details')) {
    function extract_visa_ocr_details($text) {
        $data = [
            'booking_date' => date('Y-m-d'),
            'issue_date' => date('Y-m-d'),
            'passenger_name' => '',
            'visa_full_name' => '',
            'visa_app_no' => '',
            'visa_type' => '',
            'visa_entry_type' => '',
            'visa_duration_days' => '',
            'visa_country' => '',
            'visa_issue_place' => '',
            'visa_uid_no' => '',
            'visa_nationality' => '',
            'visa_place_of_birth' => '',
            'visa_date_of_birth' => '',
            'visa_passport_type' => '',
            'visa_passport_no' => '',
            'visa_profession' => '',
            'visa_valid_from' => '',
            'visa_valid_to' => '',
            'visa_submission_date' => '',
            'visa_delivery_date' => '',
            'branch' => 'Main Branch'
        ];

        if (empty($text)) {
            return $data;
        }

        // Entry Permit / Application Number / Visa Number
        if (preg_match('/(?:ENTRY\s*PERMIT\s*NO|PERMIT\s*NO|APPLICATION\s*(?:NUMBER|NO))\s*[:\-]\s*(?=[A-Z0-9\/\-]*\d)([A-Z0-9][A-Z0-9\/\-]{4,40})/i', $text, $m)) {
            $data['visa_app_no'] = clean_visa_latin_value($m[1]);
        } elseif (preg_match('/(?:^|\s)(?=[A-Z0-9\/\-]*\d)((?-i:[A-Z0-9][A-Z0-9\/\-]{4,40}))\s*(?:\r?\n)?\s*Application\s*(?:No|Number)\.?\b/im', $text, $m)) {
            $data['visa_app_no'] = clean_visa_latin_value($m[1]);
        } elseif (preg_match('/ENTRY\s*PERMIT\s*NO\s*[:\-]?\s*(?=[A-Z0-9\/\-]*\d)([A-Z0-9][A-Z0-9\/\-]{4,40})/i', $text, $m)) {
            $data['visa_app_no'] = clean_visa_latin_value($m[1]);
        }

        // U.I.D. No or Visa No
        if (preg_match('/U\.?\s*I\.?\s*D\.?\s*(?:No|Number)?\s*[:\-]?\s*([0-9]{5,20})/i', $text, $m)) {
            $data['visa_uid_no'] = clean_ocr_extracted_value($m[1]);
        } elseif (preg_match('/Visa\s*(?:No|Number)\.?\s*[:\-]\s*(?=[A-Z0-9\/\-]*\d)([A-Z0-9\/\-]{5,25})/i', $text, $m)) {
            $data['visa_uid_no'] = clean_visa_latin_value($m[1]);
        } elseif (preg_match('/(?:^|\s)(?=[A-Z0-9\/\-]*\d)((?-i:[A-Z0-9]{5,20}))\s*(?:\r?\n)?\s*Visa\s*(?:No|Number)\.?\b/im', $text, $m)) {
            $data['visa_uid_no'] = clean_visa_latin_value($m[1]);
        }
        if (empty($data['visa_app_no']) && !empty($data['visa_uid_no'])) {
            $data['visa_app_no'] = $data['visa_uid_no'];
        }

        // Visa Type / Entry Type / Duration Days (e.g. "Tourism - Single - 30 Days" or "Umrah - عمرة Type Of Visa")
        if (preg_match('/\b(Tourism|Tourist|Visit|Transit|Business|Employment|Residence|Student|Mission)\s*[-–]\s*(Single|Multiple)\s*[-–]\s*(\d{1,3})\s*Days?\b/i', $text, $m)) {
            $type = ucfirst(strtolower($m[1]));
            $entry = ucfirst(strtolower($m[2]));
            $days = intval($m[3]);
            $data['visa_type'] = $type . ' - ' . $entry . ' - ' . $days . ' Days';
            $data['visa_entry_type'] = $entry;
            $data['visa_duration_days'] = (string) $days;
        } else {
            if (preg_match('/([A-Za-z][A-Za-z ]{1,35}?)(?:\s*[-–]\s*[\x{0600}-\x{06FF}\s]+)?\s*\bType\s+Of\s+Visa\b/iu', $text, $m)) {
                $data['visa_type'] = clean_ocr_extracted_value($m[1]);
            } elseif (preg_match('/Type\s+Of\s+Visa\s*[:\-]\s*([^\r\n]+)/i', $text, $m)) {
                $data['visa_type'] = clean_visa_latin_value($m[1]);
            } elseif (preg_match('/\b(Tourism|Tourist|Visit|Transit|Business|Employment|Residence|Umrah|Hajj)\s*(?:Visa|Entry\s*Permit)?\b/i', $text, $m)) {
                $data['visa_type'] = ucfirst(strtolower($m[1]));
            }

            if (preg_match('/\b(\d{1,3})\s*Days?\b[^\r\n]{0,40}?\bDuration\s+of\s+Stay\b/iu', $text, $m)) {
                $data['visa_duration_days'] = (string) intval($m[1]);
            } elseif (preg_match('/Duration\s+of\s+Stay\s*[:\-]?\s*(\d{1,3})\s*Days?\b/i', $text, $m)) {
                $data['visa_duration_days'] = (string) intval($m[1]);
            } elseif (preg_match('/\bMAXIMUM\s+STAY\s+(\d{1,3})\s+DAYS?\b/i', $text, $m)) {
                $data['visa_duration_days'] = (string) intval($m[1]);
            }
        }

        // Country
        if (preg_match('/\b(?:United\s+Arab\s+Emirates|U\.?\s*A\.?\s*E\.?|GDRFA\s*-\s*DUBAI|FOREIGNERS\s+AFFAIRS\s*-\s*DUBAI)\b/i', $text)) {
            $data['visa_country'] = 'United Arab Emirates';
        } elseif (preg_match('/\b(?:Kingdom\s+of\s+Saudi\s+Arabia|Saudi\s+Arabia|Saudi\s+Digital\s+Embassy|KSA\s+VISA)\b/i', $text)) {
            $data['visa_country'] = 'Saudi Arabia';
        } elseif (preg_match('/(?:Country|Destination)\s*[:\-]?\s*([A-Za-z][A-Za-z ]{2,40})/i', $text, $m)) {
            $data['visa_country'] = clean_visa_latin_value($m[1]);
        }

        // Date & Place Of Issue
        if (preg_match('/Date\s*(?:&|and)\s*Place\s*Of\s*Issue\s*[:\-]?\s*([0-9]{1,4}[-\/][0-9]{1,2}[-\/][0-9]{2,4})(?:[ \t]+([A-Za-z][A-Za-z .-]{1,35}?))?(?=\s+[\x{0600}-\x{06FF}]|\s+\d{4}-\d{2}-\d{2}|\s*:|\r?\n|$)/iu', $text, $m)) {
            $issue_date = normalize_visa_ocr_date($m[1]);
            if ($issue_date !== '') {
                $data['booking_date'] = $issue_date;
                $data['issue_date'] = $issue_date;
                $data['visa_valid_from'] = $issue_date;
                $data['visa_submission_date'] = $issue_date;
                $data['visa_delivery_date'] = $issue_date;
            }
            if (!empty($m[2])) {
                $data['visa_issue_place'] = clean_visa_latin_value($m[2]);
            }
        } else {
            if (preg_match('/Date\s+of\s+Issue\s*[:\-]\s*([0-9]{1,4}[-\/][0-9]{1,2}[-\/][0-9]{2,4})/i', $text, $m)
                || preg_match('/([0-9]{1,4}[-\/][0-9]{1,2}[-\/][0-9]{2,4})\s+Date\s+of\s+Issue\b/i', $text, $m)) {
                $issue_date = normalize_visa_ocr_date($m[1]);
                if ($issue_date !== '') {
                    $data['booking_date'] = $issue_date;
                    $data['issue_date'] = $issue_date;
                    $data['visa_valid_from'] = $issue_date;
                    $data['visa_submission_date'] = $issue_date;
                    $data['visa_delivery_date'] = $issue_date;
                }
            }
            if (preg_match('/Place\s+of\s+issue\s*[:\-]\s*([^\r\n]+)/i', $text, $m)) {
                $data['visa_issue_place'] = clean_visa_latin_value($m[1]);
            } elseif (preg_match('/([A-Za-z][A-Za-z .,&\-]{2,60}?)(?:\s*[-–]\s*[\x{0600}-\x{06FF}\s]+)?\s*\bPlace\s+of\s+issue\b/iu', $text, $m)) {
                $data['visa_issue_place'] = clean_ocr_extracted_value($m[1]);
            }
        }

        // Valid Until (handles "Valid Until: 04-02-2027", "15/12/2027 Valid Until", "Last Entry Date 31/03/2027", and RTL-reversed ":Until Valid")
        if (preg_match('/Valid\s*Until\s*[:\-]?\s*([0-9]{1,4}[-\/][0-9]{1,2}[-\/][0-9]{2,4})/i', $text, $m)) {
            $data['visa_valid_to'] = normalize_visa_ocr_date($m[1]);
        } elseif (preg_match('/([0-9]{1,4}[-\/][0-9]{1,2}[-\/][0-9]{2,4})\s+Valid\s*Until\b/i', $text, $m)) {
            $data['visa_valid_to'] = normalize_visa_ocr_date($m[1]);
        } elseif (preg_match('/([0-9]{1,4}[-\/][0-9]{1,2}[-\/][0-9]{2,4})\s*:?\s*Until\s+Valid\b/i', $text, $m)) {
            $data['visa_valid_to'] = normalize_visa_ocr_date($m[1]);
        } elseif (preg_match('/Last\s+(?:Entry\s+Date|Date\s+of\s+Entry)\s*[:\-]?\s*([0-9]{1,4}[-\/][0-9]{1,2}[-\/][0-9]{2,4})/i', $text, $m)) {
            $data['visa_valid_to'] = normalize_visa_ocr_date($m[1]);
        }

        // Full Name (handles single-line, multi-line UAE eVisa names, and bilingual/Arabic-adjacent lines)
        $raw_name = '';
        if (preg_match('/(?:Allowed\s+to\s+enter(?:\s+U\.?A\.?E\.?)?\s+to\s*[:\-]?[\s\S]{0,200}?)?Full\s*Name\s*[:\-]?([\s\S]{1,600}?)(?=(?:\r?\n|\s)\s*(?:Nationality|Place\s+of\s+Birth|Date\s+of\s+Birth|Birth\s+Date|Passport\s*(?:No|Number|Type)|Profession|Sponsor|Company|U\.?\s*I\.?\s*D\.?|Valid\s*Until|Date\s+of\s+Issue|Entry\s+Permit|Note)\b|\z)/iu', $text, $m)) {
            $block = $m[0];
            $block = preg_replace('/Allowed\s+to\s+enter(?:\s+U\.?A\.?E\.?)?\s+to\s*[:\-]?/i', "\n", $block);
            $block = preg_replace('/Full\s*Name\s*[:\-]?/i', "\n", $block);
            $name_parts = [];
            foreach (preg_split('/\r?\n/', $block) as $line) {
                $latin = preg_replace('/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]+/u', ' ', (string) $line);
                $latin = preg_replace('/\s*[:\-]+\s*$/', '', trim($latin));
                $latin = preg_replace('/^\s*[:\-]+\s*/', '', $latin);
                $latin = clean_ocr_extracted_value($latin);
                if ($latin !== '' && preg_match('/[A-Za-z]{2,}/', $latin)) {
                    $name_parts[] = $latin;
                }
            }
            $raw_name = trim(implode(' ', $name_parts));
        } elseif (preg_match('/^[^\r\n]*?([A-Za-z][A-Za-z .\-]{1,60}?)\s+\bName\b\s*$/im', $text, $m)) {
            $raw_name = clean_ocr_extracted_value($m[1]);
        } elseif (preg_match('/(?:^|\n)[ \t]*([^\r\n]+?)[ \t]*\r?\n[ \t]*Nationality[ \t]*[:;#|>.\-]?[ \t]*[A-Za-z]/iu', $text, $m)) {
            $latin = preg_replace('/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]+/u', ' ', $m[1]);
            $cand = clean_ocr_extracted_value($latin);
            if ($cand !== '' && preg_match('/^[A-Za-z][A-Za-z .\'-]{1,79}$/', $cand) && !preg_match('/\b(?:DETAILS|SCAN|VALIDATE|HAYYA|DOORWAY|INFORMATION|APPLICANT|SPONSOR|HOST)\b/i', $cand)) {
                $raw_name = $cand;
            }
        }
        if ($raw_name !== '') {
            $raw_name = preg_replace('/^(?:Mstr|Mr|Ms|Mrs|Miss|Mses)\.?\s+/i', '', $raw_name);
            $raw_name = clean_ocr_extracted_value($raw_name);
            if ($raw_name !== '' && !preg_match('/[*0-9]/', $raw_name) && !preg_match('/\b(?:Visa\s*type|Issue\s*date|Valid\s*until|Permit\s*no|Supplier|Selling\s*price|Service\s*fee)\b/i', $raw_name)) {
                $data['visa_full_name'] = $raw_name;
                $data['passenger_name'] = $raw_name;
            }
        }

        // Nationality
        if (preg_match('/Nationality\s*[:\-]\s*([^\r\n]+)/i', $text, $m)) {
            $nat = clean_visa_latin_value($m[1]);
            if ($nat !== '') {
                $data['visa_nationality'] = $nat;
            }
        } elseif (preg_match('/([A-Za-z][A-Za-z .\-]{1,40}?)(?:\s*[-–]\s*[\x{0600}-\x{06FF}\s]+)?\s*\bNationality\b/iu', $text, $m)) {
            $nat = clean_ocr_extracted_value($m[1]);
            if ($nat !== '') {
                $data['visa_nationality'] = $nat;
            }
        }

        // Place of Birth
        if (preg_match('/Place\s*of\s*Birth\s*[:\-]?\s*([^\r\n]+)/i', $text, $m)) {
            $pob = clean_visa_latin_value($m[1]);
            if ($pob !== '') {
                $data['visa_place_of_birth'] = $pob;
            }
        }

        // Date of Birth
        if (preg_match('/(?:Date\s*of\s*Birth|Birth\s*Date)\s*[:\-]\s*([0-9]{1,4}[-\/][0-9]{1,2}[-\/][0-9]{2,4})/i', $text, $m)
            || preg_match('/([0-9]{1,4}[-\/][0-9]{1,2}[-\/][0-9]{2,4})\s+(?:Date\s*of\s*Birth|Birth\s*Date)\b/i', $text, $m)) {
            $data['visa_date_of_birth'] = normalize_visa_ocr_date($m[1]);
        }

        // Passport Type & No (e.g. "Passport No: Normal / A3379778" or "EP3124661 Passport No.")
        if (preg_match('/Passport\s*No\.?\s*[:\-]\s*([^\r\n]+)/i', $text, $m)) {
            $passport_line = clean_visa_latin_value($m[1]);
            if (preg_match('/^([A-Za-z]+)\s*\/\s*([A-Z0-9]{5,20})\b/i', $passport_line, $pm)) {
                $data['visa_passport_type'] = ucfirst(strtolower($pm[1]));
                $data['visa_passport_no'] = strtoupper($pm[2]);
            } elseif (preg_match('/\b([A-Z0-9]{5,20})\b/i', $passport_line, $pm)) {
                $data['visa_passport_no'] = strtoupper($pm[1]);
            }
        } elseif (preg_match('/\b([A-Z0-9]{5,20})\s+Passport\s*No\.?\b/i', $text, $m)) {
            $data['visa_passport_no'] = strtoupper(clean_ocr_extracted_value($m[1]));
        }

        // Profession (only capture non-empty Latin value on the Profession line)
        if (preg_match('/(?:^|\n)\s*Profession\s*[:\-]\s*([^\r\n]+)/i', $text, $m)) {
            $prof = clean_visa_latin_value($m[1]);
            if ($prof !== '' && stripos($prof, 'Profession') === false) {
                $data['visa_profession'] = $prof;
            }
        }

        return $data;
    }
}

if (!function_exists('booking_ocr_command_exists')) {
    function booking_ocr_command_exists($command) {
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
}

if (!function_exists('booking_find_ocr_command')) {
    function booking_find_ocr_command($commands) {
        foreach ($commands as $command) {
            if (booking_ocr_command_exists($command)) {
                return $command;
            }
        }
        return null;
    }
}

if (!function_exists('booking_run_ocr_command')) {
    function booking_run_ocr_command($command) {
        $output = [];
        $code = 0;
        @exec($command . " 2>&1", $output, $code);
        return [$code, implode("\n", $output)];
    }
}

if (!function_exists('booking_upscale_image_for_ocr')) {
    function booking_upscale_image_for_ocr($source_path, $temp_dir, $min_width = 1800) {
        $info = @getimagesize($source_path);
        if (!$info || empty($info[0]) || empty($info[1]) || $info[0] >= $min_width) {
            return '';
        }

        $src_w = (int) $info[0];
        $src_h = (int) $info[1];
        $dst_w = $src_w * 2;
        $dst_h = $src_h * 2;
        $temp_png = rtrim($temp_dir, "\\/") . DIRECTORY_SEPARATOR . 'ocr_up_' . time() . '_' . uniqid() . '.png';

        if (extension_loaded('gd')) {
            $mime = $info['mime'] ?? '';
            $src_img = null;
            if ($mime === 'image/jpeg') $src_img = @imagecreatefromjpeg($source_path);
            elseif ($mime === 'image/png') $src_img = @imagecreatefrompng($source_path);
            elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) $src_img = @imagecreatefromwebp($source_path);

            if ($src_img) {
                $dst_img = imagecreatetruecolor($dst_w, $dst_h);
                if ($dst_img) {
                    imagecopyresampled($dst_img, $src_img, 0, 0, 0, 0, $dst_w, $dst_h, $src_w, $src_h);
                    $saved = @imagepng($dst_img, $temp_png);
                    imagedestroy($dst_img);
                    imagedestroy($src_img);
                    if ($saved && file_exists($temp_png)) {
                        return $temp_png;
                    }
                } else {
                    imagedestroy($src_img);
                }
            }
        }

        if (stripos(PHP_OS, 'WIN') === 0) {
            $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
            if (!in_array('exec', $disabled, true)) {
                $ps_src = str_replace("'", "''", $source_path);
                $ps_dst = str_replace("'", "''", $temp_png);
                $ps_script = "Add-Type -AssemblyName System.Drawing; "
                    . "\$i=[System.Drawing.Bitmap]::FromFile('$ps_src'); "
                    . "\$b=New-Object System.Drawing.Bitmap((\$i.Width*2),(\$i.Height*2)); "
                    . "\$g=[System.Drawing.Graphics]::FromImage(\$b); "
                    . "\$g.InterpolationMode=[System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic; "
                    . "\$g.DrawImage(\$i,0,0,\$b.Width,\$b.Height); "
                    . "\$g.Dispose(); \$i.Dispose(); "
                    . "\$b.Save('$ps_dst',[System.Drawing.Imaging.ImageFormat]::Png); \$b.Dispose()";
                booking_run_ocr_command('powershell -NoProfile -NonInteractive -Command "' . str_replace('"', '\\"', $ps_script) . '"');
                if (file_exists($temp_png) && filesize($temp_png) > 0) {
                    return $temp_png;
                }
            }
        }

        if (file_exists($temp_png)) {
            @unlink($temp_png);
        }
        return '';
    }
}

if (!function_exists('booking_run_tesseract_psm')) {
    function booking_run_tesseract_psm($tesseract, $image_path, $output_base, $psm, &$cmd_output = '') {
        [$code, $cmd_output] = booking_run_ocr_command('"' . $tesseract . '" "' . $image_path . '" "' . $output_base . '" -l eng --psm ' . intval($psm));
        $text_file = $output_base . ".txt";
        if ($code === 0 && file_exists($text_file)) {
            $text = file_get_contents($text_file);
            @unlink($text_file);
            return normalize_booking_text($text);
        }
        return '';
    }
}

if (!function_exists('extract_booking_ticket_text')) {
    function extract_booking_ticket_text($target, $upload_real, &$error = "", &$secondary_text = "") {
        $secondary_text = "";
        $target_real = realpath($target);
        if (!$target_real) {
            $error = "Uploaded file could not be read.";
            return "";
        }

        $extension = strtolower(pathinfo($target_real, PATHINFO_EXTENSION));
        $output_base = $upload_real . DIRECTORY_SEPARATOR . "ocr_" . time() . "_" . uniqid();

        if ($extension === 'txt') {
            $text = file_get_contents($target_real);
            return normalize_booking_text((string) $text);
        }

        if ($extension === 'pdf') {
            $pdftotext = booking_find_ocr_command([
                'C:\\Program Files\\Git\\mingw64\\bin\\pdftotext.exe',
                'C:\\Program Files\\poppler\\Library\\bin\\pdftotext.exe',
                'C:\\Program Files\\poppler\\bin\\pdftotext.exe',
                'pdftotext'
            ]);

            if ($pdftotext) {
                $text_file = $output_base . ".txt";
                [$code] = booking_run_ocr_command('"' . $pdftotext . '" -layout "' . $target_real . '" "' . $text_file . '"');
                if ($code === 0 && file_exists($text_file)) {
                    $text = file_get_contents($text_file);
                    @unlink($text_file);
                    if (trim($text) !== "") {
                        return normalize_booking_text($text);
                    }
                }
            }

            $pure_pdf_text = extract_pdf_text_pure_php($target_real);
            if (trim($pure_pdf_text) !== "") {
                return normalize_booking_text($pure_pdf_text);
            }
        }

        $tesseract = booking_find_ocr_command([
            'C:\\Program Files\\Tesseract-OCR\\tesseract.exe\\tesseract.exe',
            'C:\\Program Files\\Tesseract-OCR\\tesseract.exe',
            'C:\\Program Files (x86)\\Tesseract-OCR\\tesseract.exe',
            'tesseract'
        ]);

        if (!$tesseract) {
            $error = "Tesseract OCR is not installed or not found. Upload saved, but OCR could not run.";
            return "";
        }

        $cmd_output = '';
        $text_psm6 = booking_run_tesseract_psm($tesseract, $target_real, $output_base . '_p6', 6, $cmd_output);

        if ($extension !== 'pdf') {
            $detected6 = $text_psm6 !== '' ? detect_booking_document_type($text_psm6) : 'unknown';
            $needs_second_pass = ($text_psm6 === '' || $detected6 === 'unknown');
            if (!$needs_second_pass && $detected6 === 'flight_ticket') {
                $details6 = extract_flight_ocr_details($text_psm6);
                foreach (['passenger_name', 'pnr', 'flight_number', 'from_city', 'to_city', 'departure_date', 'departure_time', 'arrival_date', 'arrival_time'] as $req) {
                    if (empty($details6[$req])) {
                        $needs_second_pass = true;
                        break;
                    }
                }
            }

            if ($needs_second_pass) {
                $upscaled_path = booking_upscale_image_for_ocr($target_real, $upload_real);
                $scan_path = $upscaled_path !== '' ? $upscaled_path : $target_real;
                $text_psm3 = booking_run_tesseract_psm($tesseract, $scan_path, $output_base . '_p3', 3);
                if ($upscaled_path !== '' && file_exists($upscaled_path)) {
                    @unlink($upscaled_path);
                }

                if ($text_psm3 !== '') {
                    $detected3 = detect_booking_document_type($text_psm3);
                    if ($detected6 === 'unknown' && $detected3 !== 'unknown') {
                        $secondary_text = $text_psm6;
                        return $text_psm3;
                    }
                    if ($detected3 === 'flight_ticket') {
                        $details3 = extract_flight_ocr_details($text_psm3);
                        // Prefer PSM 3 when it recovered PNR (often lost in PSM 6 on multi-column cards)
                        if (!empty($details3['pnr']) && ($detected6 !== 'flight_ticket' || empty($details6['pnr']))) {
                            $secondary_text = $text_psm6;
                            return $text_psm3;
                        }
                    }
                    $secondary_text = $text_psm3;
                }
            }
        }

        if ($text_psm6 !== '') {
            return $text_psm6;
        }

        $error = $extension === 'pdf'
            ? "PDF text/OCR failed. Try uploading the ticket page as an image, or install Poppler for PDF extraction."
            : "OCR processing failed. " . trim($cmd_output);
        return "";
    }
}

if (!function_exists('render_visa_service_fields')) {
    function render_visa_service_fields($suffix, $ocr, $document_type) {
        $get_val = function($field, $default = '') use ($ocr) {
            if (isset($_POST[$field])) {
                return htmlspecialchars((string) $_POST[$field]);
            }
            return htmlspecialchars((string) ($ocr[$field] ?? $default));
        };
        $display = ($document_type === 'visa') ? 'grid' : 'none';
        ?>
        <!-- 3. VISA DETAILS SUB-GRID -->
        <div class="service-fields-visa grid-12 flight-fields-grid" id="card_visa_<?php echo htmlspecialchars($suffix); ?>" style="display: <?php echo $display; ?>;">
            <div class="form-group passenger-field span-6">
                <label for="visa_full_name_<?php echo htmlspecialchars($suffix); ?>">Full Name<span class="required-asterisk">*</span></label>
                <input type="text" id="visa_full_name_<?php echo htmlspecialchars($suffix); ?>" name="passenger_name" class="validate-visa" placeholder="Applicant Full Name" value="<?php echo $get_val('passenger_name', $ocr['visa_full_name'] ?? ''); ?>">
            </div>
            <div class="form-group span-3">
                <label for="visa_app_no_<?php echo htmlspecialchars($suffix); ?>">Entry Permit / App No<span class="required-asterisk">*</span></label>
                <input type="text" id="visa_app_no_<?php echo htmlspecialchars($suffix); ?>" name="visa_app_no" class="validate-visa" placeholder="e.g. 206/2026/87867662" value="<?php echo $get_val('visa_app_no'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="visa_uid_no_<?php echo htmlspecialchars($suffix); ?>">U.I.D. / Visa No</label>
                <input type="text" id="visa_uid_no_<?php echo htmlspecialchars($suffix); ?>" name="visa_uid_no" placeholder="UID / Visa Number" value="<?php echo $get_val('visa_uid_no'); ?>">
            </div>

            <div class="form-group span-3">
                <label for="visa_type_<?php echo htmlspecialchars($suffix); ?>">Visa Type<span class="required-asterisk">*</span></label>
                <input type="text" id="visa_type_<?php echo htmlspecialchars($suffix); ?>" name="visa_type" class="validate-visa" placeholder="e.g. Tourism - Single - 30 Days" value="<?php echo $get_val('visa_type'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="visa_entry_type_<?php echo htmlspecialchars($suffix); ?>">Entry Type</label>
                <input type="text" id="visa_entry_type_<?php echo htmlspecialchars($suffix); ?>" name="visa_entry_type" placeholder="Single / Multiple" value="<?php echo $get_val('visa_entry_type'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="visa_duration_days_<?php echo htmlspecialchars($suffix); ?>">Max Stay (Days)</label>
                <input type="number" id="visa_duration_days_<?php echo htmlspecialchars($suffix); ?>" name="visa_duration_days" min="1" placeholder="30" value="<?php echo $get_val('visa_duration_days'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="visa_country_<?php echo htmlspecialchars($suffix); ?>">Country<span class="required-asterisk">*</span></label>
                <input type="text" id="visa_country_<?php echo htmlspecialchars($suffix); ?>" name="visa_country" class="validate-visa" placeholder="Destination Country" value="<?php echo $get_val('visa_country'); ?>">
            </div>

            <div class="form-group span-3">
                <label for="visa_issue_place_<?php echo htmlspecialchars($suffix); ?>">Place of Issue</label>
                <input type="text" id="visa_issue_place_<?php echo htmlspecialchars($suffix); ?>" name="visa_issue_place" placeholder="Place of Issue" value="<?php echo $get_val('visa_issue_place'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="visa_passport_no_<?php echo htmlspecialchars($suffix); ?>">Passport No</label>
                <input type="text" id="visa_passport_no_<?php echo htmlspecialchars($suffix); ?>" name="visa_passport_no" placeholder="Passport Number" value="<?php echo $get_val('visa_passport_no'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="visa_passport_type_<?php echo htmlspecialchars($suffix); ?>">Passport Type</label>
                <input type="text" id="visa_passport_type_<?php echo htmlspecialchars($suffix); ?>" name="visa_passport_type" placeholder="Normal" value="<?php echo $get_val('visa_passport_type'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="visa_nationality_<?php echo htmlspecialchars($suffix); ?>">Nationality</label>
                <input type="text" id="visa_nationality_<?php echo htmlspecialchars($suffix); ?>" name="visa_nationality" placeholder="Nationality" value="<?php echo $get_val('visa_nationality'); ?>">
            </div>

            <div class="form-group span-3">
                <label for="visa_place_of_birth_<?php echo htmlspecialchars($suffix); ?>">Place of Birth</label>
                <input type="text" id="visa_place_of_birth_<?php echo htmlspecialchars($suffix); ?>" name="visa_place_of_birth" placeholder="Place of Birth" value="<?php echo $get_val('visa_place_of_birth'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="visa_date_of_birth_<?php echo htmlspecialchars($suffix); ?>">Date of Birth</label>
                <input type="date" id="visa_date_of_birth_<?php echo htmlspecialchars($suffix); ?>" name="visa_date_of_birth" value="<?php echo $get_val('visa_date_of_birth'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="visa_valid_from_<?php echo htmlspecialchars($suffix); ?>">Issue / Valid From<span class="required-asterisk">*</span></label>
                <input type="date" id="visa_valid_from_<?php echo htmlspecialchars($suffix); ?>" name="visa_valid_from" class="validate-visa" value="<?php echo $get_val('visa_valid_from'); ?>">
            </div>
            <div class="form-group span-3">
                <label for="visa_valid_to_<?php echo htmlspecialchars($suffix); ?>">Valid Until<span class="required-asterisk">*</span></label>
                <input type="date" id="visa_valid_to_<?php echo htmlspecialchars($suffix); ?>" name="visa_valid_to" class="validate-visa" value="<?php echo $get_val('visa_valid_to'); ?>">
            </div>

            <div class="form-group span-3">
                <label for="visa_profession_<?php echo htmlspecialchars($suffix); ?>">Profession</label>
                <input type="text" id="visa_profession_<?php echo htmlspecialchars($suffix); ?>" name="visa_profession" placeholder="Profession" value="<?php echo $get_val('visa_profession'); ?>">
            </div>
        </div>
        <?php
    }
}

if (!function_exists('extract_pdf_text_pure_php')) {
    /**
     * Pure-PHP fallback PDF text extractor for environments without pdftotext/tesseract.
     */
    function extract_pdf_text_pure_php($pdf_path) {
        $raw = @file_get_contents($pdf_path);
        if ($raw === false || $raw === '') {
            return '';
        }

        if (!preg_match_all('/stream\r?\n(.*?)\r?\n?endstream/s', $raw, $stream_matches)) {
            return '';
        }

        $decode_pdf_literal = static function ($str) {
            $str = str_replace(["\\\r\n", "\\\n", "\\\r"], '', $str);
            $out = '';
            $len = strlen($str);
            for ($i = 0; $i < $len; $i++) {
                $ch = $str[$i];
                if ($ch !== '\\') {
                    $out .= $ch;
                    continue;
                }
                if ($i + 1 >= $len) {
                    break;
                }
                $next = $str[++$i];
                switch ($next) {
                    case 'n': $out .= "\n"; break;
                    case 'r': $out .= "\r"; break;
                    case 't': $out .= "\t"; break;
                    case 'b': $out .= "\x08"; break;
                    case 'f': $out .= "\f"; break;
                    case '(': $out .= '('; break;
                    case ')': $out .= ')'; break;
                    case '\\': $out .= '\\'; break;
                    default:
                        if ($next >= '0' && $next <= '7') {
                            $oct = $next;
                            for ($k = 0; $k < 2 && $i + 1 < $len && $str[$i + 1] >= '0' && $str[$i + 1] <= '7'; $k++) {
                                $oct .= $str[++$i];
                            }
                            $out .= chr(octdec($oct));
                        } else {
                            $out .= $next;
                        }
                        break;
                }
            }
            return $out;
        };

        $decode_pdf_hex = static function ($hex) {
            $hex = preg_replace('/\s+/', '', $hex);
            if ($hex === '') {
                return '';
            }
            if (strlen($hex) % 2 !== 0) {
                $hex .= '0';
            }
            $bin = @hex2bin($hex);
            if ($bin === false) {
                return '';
            }
            if (strlen($bin) >= 2 && $bin[0] === "\xFE" && $bin[1] === "\xFF") {
                return @mb_convert_encoding(substr($bin, 2), 'UTF-8', 'UTF-16BE') ?: '';
            }
            if (strpos($bin, "\x00") !== false) {
                $ascii = str_replace("\x00", '', $bin);
                if (preg_match('/^[\x20-\x7E\r\n\t]+$/', $ascii)) {
                    return $ascii;
                }
            }
            return $bin;
        };

        $chunks = [];
        foreach ($stream_matches[1] as $stream_data) {
            $decoded = @gzuncompress($stream_data);
            if ($decoded === false) {
                $decoded = @gzinflate($stream_data);
            }
            if ($decoded === false) {
                $decoded = $stream_data;
            }
            if (strpos($decoded, 'BT') === false || (strpos($decoded, 'Tj') === false && strpos($decoded, 'TJ') === false)) {
                continue;
            }

            if (!preg_match_all('/BT\b(.*?)\bET/s', $decoded, $bt_matches)) {
                continue;
            }

            foreach ($bt_matches[1] as $bt) {
                $line_buf = '';
                $tokens = [];
                $pattern = '/\((?:\\\\.|[^\\\\()])*\)\s*Tj|\[(?:[^\[\]]*)\]\s*TJ|<[0-9a-fA-F\s]+>\s*Tj|\b(?:T\*|Td|TD|Tm)\b/s';
                if (!preg_match_all($pattern, $bt, $ops)) {
                    continue;
                }
                foreach ($ops[0] as $op) {
                    if (preg_match('/^(T\*|Td|TD|Tm)$/', $op)) {
                        if ($line_buf !== '') {
                            $tokens[] = trim($line_buf);
                            $line_buf = '';
                        }
                        continue;
                    }
                    if (substr($op, -2) === 'TJ') {
                        if (preg_match_all('/\((?:\\\\.|[^\\\\()])*\)|<[0-9a-fA-F\s]+>/', $op, $arr_items)) {
                            foreach ($arr_items[0] as $item) {
                                if ($item[0] === '(') {
                                    $line_buf .= $decode_pdf_literal(substr($item, 1, -1));
                                } else {
                                    $line_buf .= $decode_pdf_hex(substr($item, 1, -1));
                                }
                            }
                        }
                    } elseif ($op[0] === '(') {
                        $end = strrpos($op, ')');
                        if ($end !== false) {
                            $line_buf .= $decode_pdf_literal(substr($op, 1, $end - 1));
                        }
                    } elseif ($op[0] === '<') {
                        $end = strrpos($op, '>');
                        if ($end !== false) {
                            $line_buf .= $decode_pdf_hex(substr($op, 1, $end - 1));
                        }
                    }
                }
                if ($line_buf !== '') {
                    $tokens[] = trim($line_buf);
                }
                $joined = trim(implode("\n", array_filter($tokens, static function ($v) {
                    return $v !== '';
                })));
                if ($joined !== '') {
                    $chunks[] = $joined;
                }
            }
        }

        $text = trim(implode("\n", $chunks));
        $text = str_replace(["\xC2\xAD", "\xE2\x80\x93", "\xE2\x80\x94"], '-', $text);
        $text = str_replace(["\xC2\xA0"], ' ', $text);
        if (function_exists('mb_convert_encoding')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }
        if (function_exists('mb_convert_encoding')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }
        $printable = preg_replace('/[^\P{C}\n\r\t]/u', '', $text);
        return is_string($printable) ? trim($printable) : trim($text);
    }
}
