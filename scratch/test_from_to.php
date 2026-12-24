<?php
// Test script to debug From/To regex matches

$text = <<<LITERAL
OFFICIAL AIR TRAVEL DOCUMENT & ITINERARY
ELECTRONIC FLIGHT TICKET
Booking ID: #BK-00031
 Air India Express AIRLINE PNR T32W2V
DEPARTURE
CCJ
KOZHIKODE
14:20
02 Jul 2026
2H 45M
NO REFUND • NO DATE
CHANGE
ARRIVAL
DXB
DUBAI
17:05
02 Jul 2026
FLIGHT NUMBER
IX 343
TICKET NUMBER(S)
220-2834579620
BAGGAGE ALLOWANCE
Cabin: 7 | Check-in: 30
PASSENGER INFORMATION
PASSENGER NAME SEGMENT FLIGHT NO
HAND
BAGGAGE
CHECK IN
STATUS
Mr nidev CCJ ? DXB IX 343 7 30 CONFIRMED
LITERAL;

function clean_ocr_value($value) {
    $value = preg_replace('/[ \t]+/', ' ', trim($value));
    $value = preg_replace('/\s*(?:\||,|;)\s*$/', '', $value);
    return trim($value);
}

$line = '[a-zA-Z0-9 \t\/\-.,]';

$from_patterns = [
    '/DEPARTURE\s*\n\s*([A-Z]{3})/i',
    '/(?:\d{1,2}\s*[a-zA-Z]{3}\s*\d{0,4})?\s+([a-zA-Z ]+)\s*(?:\([^)]+\))?\s+\d{2}:\d{2}\s+\d{2}:\d{2}\s+[a-zA-Z ]+\s+\d{2}:\d{2}/i',
    '/([a-zA-Z ]+)\s+\d+h\s+\d+m\s+(?:\+\s+)?(?:Non\s*Stop|Stop|Direct)\s+[a-zA-Z\s]+/i',
    '/(?:From|Origin|Departure)\s*[:\-]?\s*(' . $line . '+)/i',
    '/\b([a-zA-Z]{3,15})\s*(?:‘|’|\'|‘|’|\-|to|>|\/|\?|✈)\s*[a-zA-Z ]{3,15}\b/i',
    '/\b([A-Z]{3})\s*(?:-|to|>)\s*[A-Z]{3}\b/i'
];

$to_patterns = [
    '/ARRIVAL\s*\n\s*([A-Z]{3})/i',
    '/(?:\d{1,2}\s*[a-zA-Z]{3}\s*\d{0,4})?\s+[a-zA-Z ]+\s*(?:\([^)]+\))?\s+\d{2}:\d{2}\s+\d{2}:\d{2}\s+([a-zA-Z ]+)\s+\d{2}:\d{2}/i',
    '/[a-zA-Z\s]+\s+\d+h\s+\d+m\s+(?:\+\s+)?(?:Non\s*Stop|Stop|Direct)\s+([a-zA-Z ]+)/i',
    '/(?:To|Destination|Arrival)\s*[:\-]?\s*(' . $line . '+)/i',
    '/\b[a-zA-Z]{3,15}\s*(?:‘|’|\'|‘|’|\-|to|>|\/|\?|✈)\s*([a-zA-Z ]{3,15})\b/i',
    '/\b[A-Z]{3}\s*(?:-|to|>)\s*([A-Z]{3})\b/i'
];

echo "--- testing FROM patterns ---\n";
foreach ($from_patterns as $idx => $pattern) {
    if (preg_match($pattern, $text, $m)) {
        echo "Pattern #$idx ($pattern) matched: " . clean_ocr_value($m[1]) . "\n";
    } else {
        echo "Pattern #$idx ($pattern) did not match.\n";
    }
}

echo "\n--- testing TO patterns ---\n";
foreach ($to_patterns as $idx => $pattern) {
    if (preg_match($pattern, $text, $m)) {
        echo "Pattern #$idx ($pattern) matched: " . clean_ocr_value($m[1]) . "\n";
    } else {
        echo "Pattern #$idx ($pattern) did not match.\n";
    }
}
