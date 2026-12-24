<?php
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

if (preg_match_all('/^([a-zA-Z]+)[ \t]*[‘’\'´`•-][ \t]*([a-zA-Z ]+?)(?:\s+(?:Cabin|Seat|Economy|Class)|$)/imu', $text, $matches, PREG_SET_ORDER)) {
    foreach ($matches as $idx => $m) {
        echo "Match $idx:\n";
        echo "  Full match: " . $m[0] . "\n";
        echo "  Group 1 (From): " . $m[1] . "\n";
        echo "  Group 2 (To): " . $m[2] . "\n";
    }
} else {
    echo "No matches found for first regex.\n";
}
