<?php
require_once(__DIR__ . '/../includes/booking_ocr_helper.php');

function assert_ocr_test($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
}

function assert_ocr_equals($expected, $actual, $message) {
    if ($expected !== $actual) {
        throw new RuntimeException("$message (expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ")");
    }
    echo "PASS: $message\n";
}

function normalize_like_add_page($text) {
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace('/[ \t]+/', ' ', $text);
    $text = preg_replace('/\n{3,}/', "\n\n", $text);
    return trim($text);
}

$airarabia_page1_layout = <<<TXT
AirArabia                                        Online Check-in    Manage your booking
Confirmed Reservation                                               Reservation Number
Booking Date 18 Dec 2026                                                 6VPWUZ
Hello Hamza Tahir,
Thank you for choosing Air Arabia. Please find below the details of your itinerary   PIN 063226333136
Travel Itinerary
Doha - Hamad Int to Islamabad                                                   Basic Fare
                   1h 05m
G9082    DOH  o------------------------o    SHJ
Economy  Doha - Hamad Int                   Sharjah
         19 Dec 2026 04:55                  19 Dec 2026 07:00
                   2h 15m • Transit in SHJ
                   2h 55m
9P741    SHJ  o------------------------o    ISB
Economy  Sharjah      Operated by Fly Jinnah Islamabad
         19 Dec 2026 09:15                  19 Dec 2026 13:10
Passengers
Mr Hamza Tahir
We look forward to welcoming you onboard.
TXT;

$airarabia_page3_layout = <<<TXT
AirArabia           CONFIRMED RESERVATION                    Scan this barcode at self check-in
Mr Hamza Tahir                                                      Reservation Number
E-ticket number  5142391236065                                           6VPWUZ
Booking Date     18 Dec 2026
                                                                    PIN 063226333136
Contact Information for this Reservation
First Name       Hamza
Last Name        Tahir
Contact Email    b2b.doh@toptraveltrip.com
Contact Mobile   974-7109-2737
Travel Itinerary
Doha - Hamad Int to Islamabad                                                   Basic Fare
                   1h 05m
G9082    DOH  o------------------------o    SHJ
Economy  Doha - Hamad Int                   Sharjah
         19 Dec 2026 04:55                  19 Dec 2026 07:00
                   2h 15m • Transit in SHJ
                   2h 55m
9P741    SHJ  o------------------------o    ISB
Economy  Sharjah      Operated by Fly Jinnah Islamabad
         19 Dec 2026 09:15                  19 Dec 2026 13:10
Extras
Sector           DOH/SHJ                             SHJ/ISB
Hand Baggage     7 Kg + 1 Personal Item (max 3 Kg)   7 Kg + 1 Personal Item (max 3 Kg)
Checked Baggage  No Bag                              \$b.getCheckedBaggage()
Important Information
Terms and Conditions Refer to the other attachment
TXT;

$airarabia_tc = <<<TXT
1. Visa, Travel Documents & Check In:
a) Airport Check-in counters open three hours prior to scheduled departure time of the flight and closes 1 hour prior to scheduled departure time.
7. Ok to board Message:
Passengers travelling from India, Pakistan, Bangladesh to UAE on tourist visa require an Ok to Board comment in their PNR. Please check with Air Arabia Sales centres for further information.
TXT;

// 1. Full 8-page PDF normalized exactly like admin_page/bookings/add.php
$full_pdf_normalized = normalize_like_add_page($airarabia_page1_layout . "\n\n" . $airarabia_page3_layout . "\n\n" . $airarabia_tc);
assert_ocr_equals('flight_ticket', detect_booking_document_type($full_pdf_normalized), 'Full AirArabia PDF detected as flight_ticket');
$full_details = extract_flight_ocr_details($full_pdf_normalized);
assert_ocr_equals('Hamza Tahir', $full_details['passenger_name'], 'Full PDF passenger_name');
assert_ocr_equals('6VPWUZ', $full_details['pnr'], 'Full PDF pnr');
assert_ocr_equals('5142391236065', $full_details['ticket_number'], 'Full PDF ticket_number');
assert_ocr_equals('G9082 / 9P741', $full_details['flight_number'], 'Full PDF flight_number');
assert_ocr_equals('Air Arabia', $full_details['airline_name'], 'Full PDF airline_name');
assert_ocr_equals('DOH', $full_details['from_city'], 'Full PDF from_city');
assert_ocr_equals('ISB', $full_details['to_city'], 'Full PDF to_city');
assert_ocr_equals('DOH-ISB', $full_details['sector'], 'Full PDF sector');
assert_ocr_equals('2026-12-18', $full_details['booking_date'], 'Full PDF booking_date');
assert_ocr_equals('2026-12-19', $full_details['departure_date'], 'Full PDF departure_date');
assert_ocr_equals('04:55', $full_details['departure_time'], 'Full PDF departure_time');
assert_ocr_equals('2026-12-19', $full_details['arrival_date'], 'Full PDF arrival_date');
assert_ocr_equals('13:10', $full_details['arrival_time'], 'Full PDF arrival_time');
assert_ocr_equals('Economy', $full_details['flight_class'], 'Full PDF flight_class');

// 2. Page 1 only (normalized)
$page1_normalized = normalize_like_add_page($airarabia_page1_layout);
assert_ocr_equals('flight_ticket', detect_booking_document_type($page1_normalized), 'Page 1 only detected as flight_ticket');
$page1_details = extract_flight_ocr_details($page1_normalized);
assert_ocr_equals('Hamza Tahir', $page1_details['passenger_name'], 'Page 1 passenger_name');
assert_ocr_equals('6VPWUZ', $page1_details['pnr'], 'Page 1 pnr');
assert_ocr_equals('G9082 / 9P741', $page1_details['flight_number'], 'Page 1 flight_number');
assert_ocr_equals('Air Arabia', $page1_details['airline_name'], 'Page 1 airline_name');
assert_ocr_equals('DOH', $page1_details['from_city'], 'Page 1 from_city');
assert_ocr_equals('ISB', $page1_details['to_city'], 'Page 1 to_city');
assert_ocr_equals('2026-12-18', $page1_details['booking_date'], 'Page 1 booking_date');
assert_ocr_equals('2026-12-19', $page1_details['departure_date'], 'Page 1 departure_date');
assert_ocr_equals('04:55', $page1_details['departure_time'], 'Page 1 departure_time');
assert_ocr_equals('2026-12-19', $page1_details['arrival_date'], 'Page 1 arrival_date');
assert_ocr_equals('13:10', $page1_details['arrival_time'], 'Page 1 arrival_time');

// 3. Page 3 only (normalized)
$page3_normalized = normalize_like_add_page($airarabia_page3_layout);
assert_ocr_equals('flight_ticket', detect_booking_document_type($page3_normalized), 'Page 3 only detected as flight_ticket');
$page3_details = extract_flight_ocr_details($page3_normalized);
assert_ocr_equals('Hamza Tahir', $page3_details['passenger_name'], 'Page 3 passenger_name');
assert_ocr_equals('6VPWUZ', $page3_details['pnr'], 'Page 3 pnr');
assert_ocr_equals('5142391236065', $page3_details['ticket_number'], 'Page 3 ticket_number');
assert_ocr_equals('G9082 / 9P741', $page3_details['flight_number'], 'Page 3 flight_number');
assert_ocr_equals('DOH', $page3_details['from_city'], 'Page 3 from_city');
assert_ocr_equals('ISB', $page3_details['to_city'], 'Page 3 to_city');

// 4. Stream-ordered OCR text (matching prompt's PDF OCR ordering)
$page3_stream_ocr = <<<TXT
Basic Fare
Mr Hamza Tahir
E-ticket number 5142391236065
Booking Date 18 Dec 2026
Reservation Number
6VPWUZ
PIN 063226333136 Contact Information for this Reservation
First Name Hamza
Last Name Tahir
Contact Email b2b.doh@toptraveltrip.com
Contact Mobile 974-7109-2737
Travel Itinerary
Doha - Hamad Int to Islamabad
G9082
Economy
DOH SHJ
Doha - Hamad Int
19 Dec 2026 04:55
Sharjah
19 Dec 2026 07:00
2h 15m • Transit in SHJ
9P741
Economy
SHJ ISB
Sharjah
19 Dec 2026 09:15
Operated by Fly Jinnah
Islamabad
19 Dec 2026 13:10
Extras
Sector DOH/SHJ SHJ/ISB
Hand Baggage 7 Kg + 1 Personal Item (max 3 Kg) 7 Kg + 1 Personal Item (max 3 Kg)
Checked Baggage No Bag \$b.getCheckedBaggage()
TXT;
assert_ocr_equals('flight_ticket', detect_booking_document_type($page3_stream_ocr), 'Stream OCR detected as flight_ticket');
$stream_details = extract_flight_ocr_details($page3_stream_ocr);
assert_ocr_equals('Hamza Tahir', $stream_details['passenger_name'], 'Stream OCR passenger_name');
assert_ocr_equals('6VPWUZ', $stream_details['pnr'], 'Stream OCR pnr');
assert_ocr_equals('5142391236065', $stream_details['ticket_number'], 'Stream OCR ticket_number');
assert_ocr_equals('G9082 / 9P741', $stream_details['flight_number'], 'Stream OCR flight_number');
assert_ocr_equals('Air Arabia', $stream_details['airline_name'], 'Stream OCR airline_name');
assert_ocr_equals('DOH', $stream_details['from_city'], 'Stream OCR from_city');
assert_ocr_equals('ISB', $stream_details['to_city'], 'Stream OCR to_city');
assert_ocr_equals('2026-12-19', $stream_details['departure_date'], 'Stream OCR departure_date');
assert_ocr_equals('04:55', $stream_details['departure_time'], 'Stream OCR departure_time');
assert_ocr_equals('2026-12-19', $stream_details['arrival_date'], 'Stream OCR arrival_date');
assert_ocr_equals('13:10', $stream_details['arrival_time'], 'Stream OCR arrival_time');

// 5. Flattened single-line PDF.js text (for bulk import)
$flattened = preg_replace('/\s+/', ' ', $page3_stream_ocr);
$flat_details = extract_flight_ocr_details($flattened);
assert_ocr_equals('Hamza Tahir', $flat_details['passenger_name'], 'Flattened pdf.js passenger_name');
assert_ocr_equals('6VPWUZ', $flat_details['pnr'], 'Flattened pdf.js pnr');
assert_ocr_equals('5142391236065', $flat_details['ticket_number'], 'Flattened pdf.js ticket_number');
assert_ocr_equals('G9082 / 9P741', $flat_details['flight_number'], 'Flattened pdf.js flight_number');
assert_ocr_equals('DOH', $flat_details['from_city'], 'Flattened pdf.js from_city');
assert_ocr_equals('ISB', $flat_details['to_city'], 'Flattened pdf.js to_city');
assert_ocr_equals('2026-12-19', $flat_details['departure_date'], 'Flattened pdf.js departure_date');
assert_ocr_equals('04:55', $flat_details['departure_time'], 'Flattened pdf.js departure_time');

// 6. Existing Air India Express sample regression check (both raw and normalized)
$sample_flight = file_get_contents(__DIR__ . '/../scratch/flight_text.txt');
assert_ocr_equals('flight_ticket', detect_booking_document_type($sample_flight), 'Existing Air India Express sample detected as flight_ticket');
$sample_flight_norm = normalize_like_add_page($sample_flight);
$ix_details = extract_flight_ocr_details($sample_flight_norm);
assert_ocr_equals('nidev', $ix_details['passenger_name'], 'Existing IX passenger_name');
assert_ocr_equals('T32W2V', $ix_details['pnr'], 'Existing IX pnr');
assert_ocr_equals('220-2834579620', $ix_details['ticket_number'], 'Existing IX ticket_number');
assert_ocr_equals('IX 343', $ix_details['flight_number'], 'Existing IX flight_number');
assert_ocr_equals('Air India Express', $ix_details['airline_name'], 'Existing IX airline_name');
assert_ocr_equals('CCJ', $ix_details['from_city'], 'Existing IX from_city');
assert_ocr_equals('DXB', $ix_details['to_city'], 'Existing IX to_city');
assert_ocr_equals('2026-07-02', $ix_details['departure_date'], 'Existing IX departure_date');
assert_ocr_equals('14:20', $ix_details['departure_time'], 'Existing IX departure_time');
assert_ocr_equals('2026-07-02', $ix_details['arrival_date'], 'Existing IX arrival_date');
assert_ocr_equals('17:05', $ix_details['arrival_time'], 'Existing IX arrival_time');

// 7. Existing Hotel Voucher sample regression check
$sample_hotel = file_get_contents(__DIR__ . '/../scratch/hotel_text.txt');
assert_ocr_equals('hotel_voucher', detect_booking_document_type($sample_hotel), 'Existing Hotel Voucher sample detected as hotel_voucher');
$hotel_details = extract_hotel_ocr_details($sample_hotel);
assert_ocr_equals('BEUEA26HTBK003898', $hotel_details['voucher_number'], 'Existing Hotel voucher_number');
assert_ocr_equals('2026-08-13', $hotel_details['check_in'], 'Existing Hotel check_in');
assert_ocr_equals('2026-08-19', $hotel_details['check_out'], 'Existing Hotel check_out');

// 8. T&C page alone does not extract false PNR ("Please")
$tc_details = extract_flight_ocr_details($airarabia_tc);
assert_ocr_equals('', $tc_details['pnr'], 'T&C page does not extract false PNR');
assert_ocr_equals('', $tc_details['passenger_name'], 'T&C page does not extract false passenger');

// 9. UAE Dubai eVisa (pdftotext -layout style)
$uae_visa_layout = normalize_like_add_page(<<<TXT
                                    MAXIMUM STAY 30 DAYS
FEDERAL AUTHORITY FOR IDENTITY, CITIZENSHIP, CUSTOMS & PORT SECURITY
GENERAL DIRECTORATE OF RESIDENCY AND FOREIGNERS AFFAIRS - DUBAI
United Arab Emirates
إذن دخول الكتروني - eVisa
2 2 6 2 0 1 2 9 4 6 6 5 7 1 / 1
* 0 7 0 2 0 6 8 7 2 6 8 6 7 6 6 2 *
Tourism - Single - 30 Days
ENTRY PERMIT NO:                       206/2026/87867662                       :إذن دخول رقم
Date & Place Of Issue: 07-12-2026 Dubai       دبي 2026-12-07           :تاريخ ومحل الاصدار
Valid Until: 04-02-2027                           2027-02-04           :تاريخ صلاحية الدخول
U.I.D. No:                               260160546                            :الرقم الموحد
Allowed to enter U.A.E to:                            :أجيز بدخول دولة الامارات العربية المتحدة الى
Full Name: Ms. BAHAR SAHATOVA                    بهار ساهاتوفا                 :الاسم الكامل
Nationality: TURKMENISTAN                         تركمانستان                      :الجنسية
Place of Birth: TKM                                  تكم                       :مكان الميلاد
Date of Birth: 21/03/2002                         2002/03/21                   :تاريخ الميلاد
Passport No: Normal / A3379778                    A3379778 / عادي              :رقم الجواز
Profession:                                      مندوب مبيعات                     :المهنة
Host المستضيف
Address: TEL: 042695033 P.O.BOX: 91952 , 2/1/271069                           :العنوان
TXT
);
assert_ocr_equals('visa', detect_booking_document_type($uae_visa_layout), 'UAE eVisa layout detected as visa');
$visa_details = extract_visa_ocr_details($uae_visa_layout);
assert_ocr_equals('BAHAR SAHATOVA', $visa_details['passenger_name'], 'UAE eVisa passenger_name');
assert_ocr_equals('BAHAR SAHATOVA', $visa_details['visa_full_name'], 'UAE eVisa visa_full_name');
assert_ocr_equals('206/2026/87867662', $visa_details['visa_app_no'], 'UAE eVisa visa_app_no');
assert_ocr_equals('260160546', $visa_details['visa_uid_no'], 'UAE eVisa visa_uid_no');
assert_ocr_equals('Tourism - Single - 30 Days', $visa_details['visa_type'], 'UAE eVisa visa_type');
assert_ocr_equals('Single', $visa_details['visa_entry_type'], 'UAE eVisa visa_entry_type');
assert_ocr_equals('30', $visa_details['visa_duration_days'], 'UAE eVisa visa_duration_days');
assert_ocr_equals('United Arab Emirates', $visa_details['visa_country'], 'UAE eVisa visa_country');
assert_ocr_equals('Dubai', $visa_details['visa_issue_place'], 'UAE eVisa visa_issue_place');
assert_ocr_equals('2026-12-07', $visa_details['booking_date'], 'UAE eVisa booking_date');
assert_ocr_equals('2026-12-07', $visa_details['visa_valid_from'], 'UAE eVisa visa_valid_from');
assert_ocr_equals('2027-02-04', $visa_details['visa_valid_to'], 'UAE eVisa visa_valid_to');
assert_ocr_equals('TURKMENISTAN', $visa_details['visa_nationality'], 'UAE eVisa visa_nationality');
assert_ocr_equals('TKM', $visa_details['visa_place_of_birth'], 'UAE eVisa visa_place_of_birth');
assert_ocr_equals('2002-03-21', $visa_details['visa_date_of_birth'], 'UAE eVisa visa_date_of_birth');
assert_ocr_equals('Normal', $visa_details['visa_passport_type'], 'UAE eVisa visa_passport_type');
assert_ocr_equals('A3379778', $visa_details['visa_passport_no'], 'UAE eVisa visa_passport_no');
assert_ocr_equals('', $visa_details['visa_profession'], 'UAE eVisa empty English profession does not capture Arabic');

// 10. UAE Dubai eVisa RTL-scrambled OCR text (matching prompt's OCR output)
$uae_visa_rtl_ocr = <<<TXT
MAXIMUM STAY 30 DAYS
إذن دخول ينورتكلا - eVisa
2 2 6 2 0 1 2 9 4 6 6 5 7 1 / 1
* 0 7 0 2 0 6 8 7 2 6 8 6 7 6 6 2 *
Tourism - Single - 30 Days
ENTRY PERMIT NO: 206/2026/87867662 :مقر دخول إذن
Date & Place Of Issue: 07-12-2026 Dubai يبد 2026-12-07 :الاصدار لحمو خيرات
خيرات ةيحالص الدخول: 2027-02-04 04-02-2027 :Until Valid
U.I.D. No: 260160546 :دحوملا مقرلا
Allowed to enter U.A.E to: :ىلا المتحدة ةيبرعلا الامارات ةلود بدخول زيجأ
Full Name: Ms. BAHAR SAHATOVA ساهاتوفا راهب :لماكلا مسالا
Nationality: TURKMENISTAN ناتسنمكرت :ةيسنجلا
Place of Birth: TKM تكم :الميلاد مکان
Date of Birth: 21/03/2002 2002/03/21 :الميلاد خيرات
Passport No: Normal / A3379778 A3379778 / يداع :الجواز مقر
ةنهملا: بودنم تاعيبم :Profession
TXT;
assert_ocr_equals('visa', detect_booking_document_type($uae_visa_rtl_ocr), 'UAE eVisa RTL OCR detected as visa');
$visa_rtl = extract_visa_ocr_details($uae_visa_rtl_ocr);
assert_ocr_equals('BAHAR SAHATOVA', $visa_rtl['passenger_name'], 'UAE eVisa RTL OCR passenger_name');
assert_ocr_equals('206/2026/87867662', $visa_rtl['visa_app_no'], 'UAE eVisa RTL OCR visa_app_no');
assert_ocr_equals('2026-12-07', $visa_rtl['visa_valid_from'], 'UAE eVisa RTL OCR visa_valid_from');
assert_ocr_equals('2027-02-04', $visa_rtl['visa_valid_to'], 'UAE eVisa RTL OCR visa_valid_to');
assert_ocr_equals('2002-03-21', $visa_rtl['visa_date_of_birth'], 'UAE eVisa RTL OCR visa_date_of_birth');
assert_ocr_equals('A3379778', $visa_rtl['visa_passport_no'], 'UAE eVisa RTL OCR visa_passport_no');
assert_ocr_equals('', $visa_rtl['visa_profession'], 'UAE eVisa RTL OCR profession ignores reversed Arabic');

// 11. Visa form rendering check
ob_start();
render_visa_service_fields('single', $visa_details, 'visa');
$rendered_html = ob_get_clean();
assert_ocr_test(strpos($rendered_html, 'value="BAHAR SAHATOVA"') !== false, 'Rendered Visa card contains applicant full name');
assert_ocr_test(strpos($rendered_html, 'value="206/2026/87867662"') !== false, 'Rendered Visa card contains entry permit number');
assert_ocr_test(strpos($rendered_html, 'value="2027-02-04"') !== false, 'Rendered Visa card contains valid until date');

// 12. Saudi KSA eVisa (Umrah / Saudi Digital Embassy - OCR & layout)
$ksa_visa_ocr = normalize_like_add_page(<<<TXT
* بسح ميوقت أم القرى
التأشيرة مقر 6180263778 Visa No.
نم اعتبارا ةحلاص 16/12/2026 Date of Issue
ةياغل ةحلاص 15/12/2027 Valid Until
ةماقإلا مدة 90 Days - يوم ٩٠ Duration of Stay
رفسلا جواز مقر EP3124661 Passport No.
التأشيرة مصدر Saudi Digital Embassy - ةيمقرلا ةيدوعسلا السفارة Place of issue
مسالا Sadaf Bibi Name
الميلاد خيرات 01/05/2003 Birth Date
ةيسنجلا Pakistan - باكستان Nationality
التأشيرة نوع Umrah - عمرة Type Of Visa
Operator Umrah ةكرش المطاف لخدمات نيرمتعملا بتكم العمرة
Agent External رحب نور رفسلل ةحايسلاو ةصاخلا المحدودة ليكولا يجراخلا
مقر التأشيرة
6180263778
Visa No.
مقر بلطلا
E831922992
Application No.
دعب الدخول الأول بلطتي الحصول ىلع حيرصت عمرة قبسم ةقابو عمرة مؤكدة نم وزارة جحلا والعمرة
After the first entry, it is required to obtain a prior Umrah permit and a confirmed Umrah package from the Ministry of Hajj and Umrah
ريغ مصرح جحلاب او الدخول ىلا ةكلمملا ةيبرعلا ةيدوعسلا أو البقاء اهيف خلال المدة ) نم 01 ذي القعدة ىلإ 14 ذي ةجحلا(
( Not permitted for Hajj or to enter or stay in the Kingdom of Saudi Arabia during the period ( from 01 Dhu al-Qi’dah to 14 Dhu al-Hijjah
1<PAKBIBI<<SADAF<<<<<<<<<<<<<<<<<<<<<<<<<<<<
EP31246614PAK0105200332301020338<<<<<<<<<<02
TXT
);
assert_ocr_equals('visa', detect_booking_document_type($ksa_visa_ocr), 'Saudi KSA eVisa detected as visa');
$ksa_details = extract_visa_ocr_details($ksa_visa_ocr);
assert_ocr_equals('Sadaf Bibi', $ksa_details['passenger_name'], 'KSA eVisa passenger_name');
assert_ocr_equals('Sadaf Bibi', $ksa_details['visa_full_name'], 'KSA eVisa visa_full_name');
assert_ocr_equals('E831922992', $ksa_details['visa_app_no'], 'KSA eVisa visa_app_no');
assert_ocr_equals('6180263778', $ksa_details['visa_uid_no'], 'KSA eVisa visa_uid_no');
assert_ocr_equals('Umrah', $ksa_details['visa_type'], 'KSA eVisa visa_type');
assert_ocr_equals('90', $ksa_details['visa_duration_days'], 'KSA eVisa visa_duration_days');
assert_ocr_equals('Saudi Arabia', $ksa_details['visa_country'], 'KSA eVisa visa_country');
assert_ocr_equals('Saudi Digital Embassy', $ksa_details['visa_issue_place'], 'KSA eVisa visa_issue_place');
assert_ocr_equals('2026-12-16', $ksa_details['booking_date'], 'KSA eVisa booking_date');
assert_ocr_equals('2026-12-16', $ksa_details['visa_valid_from'], 'KSA eVisa visa_valid_from');
assert_ocr_equals('2027-12-15', $ksa_details['visa_valid_to'], 'KSA eVisa visa_valid_to');
assert_ocr_equals('2003-05-01', $ksa_details['visa_date_of_birth'], 'KSA eVisa visa_date_of_birth');
assert_ocr_equals('Pakistan', $ksa_details['visa_nationality'], 'KSA eVisa visa_nationality');
assert_ocr_equals('EP3124661', $ksa_details['visa_passport_no'], 'KSA eVisa visa_passport_no');

// 13. Flydubai multi-leg transit confirmation (PDF layout + flattened pdf.js + dual-pass OCR)
$flydubai_pdf_layout = normalize_like_add_page(<<<TXT
flydubai
Your booking is confirmed                                           Z33JD3
Thank you for booking with us.                                      flydubai booking reference
Passenger details
Mr. Mohammad Ghani Farhad
Primary Adult
                                                                    All times are local
Departure from Doha (Flight FZ 020/FZ 301)
22 December 2026, Tuesday        23 December 2026, Wednesday
                                                               +1 day
22:40   -------- 01h 10min --------                             00:50   Economy Lite
DOH                                                               DXB   7 kg hand baggage (included)
Hamad International Airport      Dubai International Airport            30 kg checked baggage
Terminal 1                       Terminal 2                             FZ 020 Seat unassigned
                                                                        FZ 301 Seat unassigned
Transit in Dubai (DXB) | 03h 35min
23 December 2026, Wednesday      23 December 2026, Wednesday
                                                                        FZ 020 No dietary preferences (included)
04:25   -------- 03h 10min --------                             08:05   FZ 301 No dietary preferences (included)
DXB                                                               KBL   FZ 020 In-flight entertainment (included)
Dubai International Airport      Kabul Airport
Terminal 2                       International Terminal
Payment reference 97638837
Booked on 15 December 2026
Invoice: SATGURU TRAVEL AND TOURS
Paresh Parmar 15 December 2026
C RING ROAD P.O. Box16109 DOH QA
Paid via travel agent IATA No. 06520067
TXT
);
assert_ocr_equals('flight_ticket', detect_booking_document_type($flydubai_pdf_layout), 'Flydubai PDF layout detected as flight_ticket');
$fd_pdf = extract_flight_ocr_details($flydubai_pdf_layout);
assert_ocr_equals('Mohammad Ghani Farhad', $fd_pdf['passenger_name'], 'Flydubai PDF passenger_name');
assert_ocr_equals('Z33JD3', $fd_pdf['pnr'], 'Flydubai PDF pnr');
assert_ocr_equals('FZ 020 / FZ 301', $fd_pdf['flight_number'], 'Flydubai PDF flight_number');
assert_ocr_equals('Flydubai', $fd_pdf['airline_name'], 'Flydubai PDF airline_name');
assert_ocr_equals('DOH', $fd_pdf['from_city'], 'Flydubai PDF from_city');
assert_ocr_equals('KBL', $fd_pdf['to_city'], 'Flydubai PDF to_city');
assert_ocr_equals('DOH-KBL', $fd_pdf['sector'], 'Flydubai PDF sector');
assert_ocr_equals('2026-12-15', $fd_pdf['booking_date'], 'Flydubai PDF booking_date');
assert_ocr_equals('2026-12-22', $fd_pdf['departure_date'], 'Flydubai PDF departure_date');
assert_ocr_equals('22:40', $fd_pdf['departure_time'], 'Flydubai PDF departure_time');
assert_ocr_equals('2026-12-23', $fd_pdf['arrival_date'], 'Flydubai PDF arrival_date');
assert_ocr_equals('08:05', $fd_pdf['arrival_time'], 'Flydubai PDF arrival_time');
assert_ocr_equals('Economy', $fd_pdf['flight_class'], 'Flydubai PDF flight_class');

$flydubai_flat = preg_replace('/\s+/', ' ', $flydubai_pdf_layout);
assert_ocr_equals('flight_ticket', detect_booking_document_type($flydubai_flat), 'Flydubai flattened text detected as flight_ticket');
$fd_flat = extract_flight_ocr_details($flydubai_flat);
assert_ocr_equals('Mohammad Ghani Farhad', $fd_flat['passenger_name'], 'Flydubai flattened passenger_name');
assert_ocr_equals('Z33JD3', $fd_flat['pnr'], 'Flydubai flattened pnr');
assert_ocr_equals('FZ 020 / FZ 301', $fd_flat['flight_number'], 'Flydubai flattened flight_number');
assert_ocr_equals('DOH', $fd_flat['from_city'], 'Flydubai flattened from_city');
assert_ocr_equals('KBL', $fd_flat['to_city'], 'Flydubai flattened to_city');
assert_ocr_equals('2026-12-22', $fd_flat['departure_date'], 'Flydubai flattened departure_date');
assert_ocr_equals('22:40', $fd_flat['departure_time'], 'Flydubai flattened departure_time');
assert_ocr_equals('2026-12-23', $fd_flat['arrival_date'], 'Flydubai flattened arrival_date');
assert_ocr_equals('08:05', $fd_flat['arrival_time'], 'Flydubai flattened arrival_time');

$flydubai_ocr_psm3 = normalize_like_add_page(<<<TXT
® Your booking is confirmed
Z33JD3
Thank you for booking with us. flydubai booking reference
Passenger details
Mr. Mohammad Ghani Farhad
Primary Adult
= Departure from Doha (Flight Fz 020/Fz 301)
22 December 2026, Tuesday 23 December 2026, Wednesday
+1 day
22:40 00:50
DOH DXB
Transit in Dubai (DXB) | 03h 35min
23 December 2026, Wednesday 23 December 2026, Wednesday
04:25 08:05
DXB yal
Booked on 15 December 2026
TXT
);
$flydubai_ocr_psm6 = normalize_like_add_page(<<<TXT
fludubai
Mr. Mohammad Ghani Farhad
Departure from Doha (Flight FZ 020/FZ 301)
22 December 2026, Tuesday 23 December 2026, Wednesday
22:40 00:50
DOH DXB
Transit in Dubai (DXB) | 03h 35min
23 December 2026, Wednesday 23 December 2026, Wednesday
04:25 OS: 5mm
DXB KBL
TXT
);
assert_ocr_equals('flight_ticket', detect_booking_document_type($flydubai_ocr_psm3), 'Flydubai OCR PSM3 detected as flight_ticket');
$fd_dual = extract_flight_ocr_details($flydubai_ocr_psm3, $flydubai_ocr_psm6);
assert_ocr_equals('Mohammad Ghani Farhad', $fd_dual['passenger_name'], 'Flydubai dual-pass OCR passenger_name');
assert_ocr_equals('Z33JD3', $fd_dual['pnr'], 'Flydubai dual-pass OCR pnr');
assert_ocr_equals('FZ 020 / FZ 301', $fd_dual['flight_number'], 'Flydubai dual-pass OCR flight_number');
assert_ocr_equals('Flydubai', $fd_dual['airline_name'], 'Flydubai dual-pass OCR airline_name');
assert_ocr_equals('DOH', $fd_dual['from_city'], 'Flydubai dual-pass OCR from_city');
assert_ocr_equals('KBL', $fd_dual['to_city'], 'Flydubai dual-pass OCR to_city');
assert_ocr_equals('DOH-KBL', $fd_dual['sector'], 'Flydubai dual-pass OCR sector');
assert_ocr_equals('2026-12-15', $fd_dual['booking_date'], 'Flydubai dual-pass OCR booking_date');
assert_ocr_equals('2026-12-22', $fd_dual['departure_date'], 'Flydubai dual-pass OCR departure_date');
assert_ocr_equals('22:40', $fd_dual['departure_time'], 'Flydubai dual-pass OCR departure_time');
assert_ocr_equals('2026-12-23', $fd_dual['arrival_date'], 'Flydubai dual-pass OCR arrival_date');
assert_ocr_equals('08:05', $fd_dual['arrival_time'], 'Flydubai dual-pass OCR arrival_time');

// 14. Air India Express "Onward" confirmation with (UTC) header timestamps & wrapped surname
$ix_onward_ocr = normalize_like_add_page(<<<TXT
@ Dear NAVEED AHMED, AIR INDIA
Your booking is confirmed!
@ PNR: I3R2MF
Itinerary generated on Sun, Dec 13 2026, 15:15 (UTC) Booked on Sun, Dec 13 2026, 14:40 (UTC)
A You will need to provide this PNR and your passport/photo I.D. and valid visas (where applicable) at check-in to receive your
boarding pass
© 1X 918 Sun, Dec 20 2026 Onward
Operated by Air India Express
01:45 © 4h 15m 08:30
Sun, Dec 20 2026 Sun, Dec 20 2026
DOH, Doha BLR, Bengaluru
Hamad Intl Airport Kempegowda International Airport Bengaluru,T2
Name Seat Add Ons
Mr NAVEED AHMED © 7 kg Cabin Baggage + 30 kg
POGLEKAR Check-in Baggage
DOH - BLR
TXT
);
assert_ocr_equals('flight_ticket', detect_booking_document_type($ix_onward_ocr), 'Air India Express Onward OCR detected as flight_ticket');
$ix_onward = extract_flight_ocr_details($ix_onward_ocr);
assert_ocr_equals('NAVEED AHMED POGLEKAR', $ix_onward['passenger_name'], 'Air India Express Onward passenger_name');
assert_ocr_equals('I3R2MF', $ix_onward['pnr'], 'Air India Express Onward pnr');
assert_ocr_equals('IX 918', $ix_onward['flight_number'], 'Air India Express Onward flight_number');
assert_ocr_equals('Air India Express', $ix_onward['airline_name'], 'Air India Express Onward airline_name');
assert_ocr_equals('DOH', $ix_onward['from_city'], 'Air India Express Onward from_city');
assert_ocr_equals('BLR', $ix_onward['to_city'], 'Air India Express Onward to_city');
assert_ocr_equals('DOH-BLR', $ix_onward['sector'], 'Air India Express Onward sector');
assert_ocr_equals('2026-12-13', $ix_onward['booking_date'], 'Air India Express Onward booking_date');
assert_ocr_equals('2026-12-20', $ix_onward['departure_date'], 'Air India Express Onward departure_date');
assert_ocr_equals('01:45', $ix_onward['departure_time'], 'Air India Express Onward departure_time');
assert_ocr_equals('2026-12-20', $ix_onward['arrival_date'], 'Air India Express Onward arrival_date');
assert_ocr_equals('08:30', $ix_onward['arrival_time'], 'Air India Express Onward arrival_time');

echo "All booking OCR helper tests passed.\n";
