<?php
require_once(__DIR__ . "/../../includes/db.php");
require_once(__DIR__ . "/../../includes/auth.php");
check_auth();

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$message = "";
$message_type = "";
$is_admin = ($_SESSION['user_role'] ?? '') === 'admin';
$current_user_name = mysqli_real_escape_string($db, (string) ($_SESSION['user_name'] ?? ''));
$booking_owner_sql = $is_admin
    ? ''
    : " AND created_by = '$current_user_name'";

// Authorize the booking before allowing view, upload, attachment deletion, or
// booking deletion. Admins can access every booking; users can access only
// bookings created by them.
$query = "SELECT * FROM bookings WHERE id = $id$booking_owner_sql LIMIT 1";
$result = mysqli_query($db, $query);
$booking = $result ? mysqli_fetch_assoc($result) : null;

if (!$booking) {
    http_response_code(404);
    echo "<div style='padding: 40px; text-align: center; font-family: sans-serif;'><h2>Sale not found.</h2><a href='list.php'>Back to list</a></div>";
    exit;
}

// Handle Delete Booking Request (Admin only)
if (isset($_POST['delete'])) {
    if (!$is_admin) {
        http_response_code(403);
        $message = "Only administrators can delete sales.";
        $message_type = "error";
    } else {
        $delete_query = "DELETE FROM bookings WHERE id = $id$booking_owner_sql";
        if (mysqli_query($db, $delete_query)) {
            header("Location: list.php");
            exit;
        } else {
            $message = "Error deleting sale: " . mysqli_error($db);
            $message_type = "error";
        }
    }
}

// Fetch attachments
$attachments_query = mysqli_query($db, "SELECT * FROM booking_attachments WHERE booking_id = $id ORDER BY id DESC");



$selling_cost = floatval($booking['selling_cost']);
$booking_status = $booking['status'] ?: 'Booked';
$booking_status_class = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $booking_status), '-'));
$booking_date_display = !empty($booking['booking_date']) ? date('d M Y', strtotime($booking['booking_date'])) : 'Not set';
$booking_document_type = strtolower(trim((string) ($booking['document_type'] ?? '')));
$route_display = trim(($booking['from_city'] ?: '') . ((!empty($booking['from_city']) || !empty($booking['to_city'])) ? ' to ' : '') . ($booking['to_city'] ?: ''));
$route_display = $route_display ?: trim(($booking['other_from'] ?: '') . ((!empty($booking['other_from']) || !empty($booking['other_to'])) ? ' to ' : '') . ($booking['other_to'] ?: ''));
$route_display = $route_display ?: ($booking['hotel_city'] ?: $booking['package_destinations'] ?: '');
$route_display = $route_display ?: ($booking['customer_name'] ?: 'Not set');
$booking_reference_display = $booking['pnr'] ?: $booking['booking_ref'] ?: $booking['hotel_confirmation_no']
    ?: $booking['package_voucher_no'] ?: $booking['visa_app_no'] ?: $booking['insurance_policy_no']
    ?: $booking['other_reference_no'] ?: 'Not set';
$generic_view_labels = [
    'transfer' => [
        'Service Name / Type' => 'Transfer Type', 'Reference Number' => 'Booking / Voucher Reference',
        'Passenger / Customer Name' => 'Passenger Name', 'Country / City' => 'Destination / Service City',
        'From' => 'Pickup Location', 'To' => 'Drop-off Location', 'Service Date' => 'Pickup Date',
        'End Date' => 'Drop-off / Return Date', 'Service Details' => 'Vehicle, Flight & Contact Details',
    ],
    'cruise' => [
        'Service Name / Type' => 'Cruise Line / Ship', 'Reference Number' => 'Cruise Booking Reference',
        'Passenger / Customer Name' => 'Guest Name(s)', 'Country / City' => 'Cruise Region / Departure City',
        'From' => 'Embarkation Port', 'To' => 'Disembarkation Port', 'Service Date' => 'Sailing Date',
        'End Date' => 'Return Date', 'Service Details' => 'Cabin, Deck, Itinerary & Guest Details',
    ],
    'car_rental' => [
        'Service Name / Type' => 'Vehicle / Car Type', 'Reference Number' => 'Rental Reservation Number',
        'Passenger / Customer Name' => 'Driver Name', 'Country / City' => 'Rental Country / City',
        'From' => 'Pickup Location', 'To' => 'Drop-off Location', 'Service Date' => 'Pickup Date',
        'End Date' => 'Return Date', 'Service Details' => 'Rental Company, Vehicle & Inclusion Details',
    ],
    'api_xml' => [
        'Service Name / Type' => 'Provider / Integration Name', 'Reference Number' => 'Contract / Integration Reference',
        'Passenger / Customer Name' => 'Account / Contact Name', 'Country / City' => 'Market / Office',
        'From' => 'API Endpoint / Product', 'To' => 'Environment / Channel', 'Service Date' => 'Activation Date',
        'End Date' => 'Renewal / End Date', 'Service Details' => 'API/XML Technical & Commercial Details',
    ],
    'white_label' => [
        'Service Name / Type' => 'Brand / Partner Name', 'Reference Number' => 'Agreement Reference',
        'Passenger / Customer Name' => 'Account Manager / Contact', 'Country / City' => 'Market / City',
        'From' => 'Domain / Portal', 'To' => 'Platform / Product', 'Service Date' => 'Launch Date',
        'End Date' => 'Contract Expiry Date', 'Service Details' => 'Branding, Configuration & Commercial Details',
    ],
    'corporate_travel' => [
        'Service Name / Type' => 'Company / Account Name', 'Reference Number' => 'Trip / Account Reference',
        'Passenger / Customer Name' => 'Traveller / Contact Name', 'Country / City' => 'Destination',
        'From' => 'From', 'To' => 'To', 'Service Date' => 'Travel Start Date',
        'End Date' => 'Travel End Date', 'Service Details' => 'Travel Policy, Itinerary & Billing Details',
    ],
];
$generic_labels = $generic_view_labels[$booking_document_type] ?? [
    'Service Name / Type' => 'Service Name / Type', 'Reference Number' => 'Reference Number',
    'Passenger / Customer Name' => 'Passenger / Customer Name', 'Country / City' => 'Country / City',
    'From' => 'From', 'To' => 'To', 'Service Date' => 'Service Date',
    'End Date' => 'End Date', 'Service Details' => 'Service Details',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales Info | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <script>if(localStorage.getItem("sidebar-locked")==="true")document.documentElement.classList.add("sidebar-pref-locked");</script>
    <script src="../../assets/js/sidebar.js" defer></script>
    <style>
        .view-header-card {
            background: var(--bg-card);
            border: 1px solid var(--border-dark);
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 24px;
        }
        .attachment-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px;
            border: 1px solid var(--border-dark);
            border-radius: 8px;
            margin-bottom: 10px;
            background: var(--bg-card);
        }
        .attachment-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .attachment-icon {
            font-size: 20px;
        }
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }
        .info-card-item {
            padding: 12px;
            border-bottom: 1px solid var(--border-dark);
        }
        .info-card-item h4 {
            font-size: 11px;
            color: var(--text-secondary);
            text-transform: uppercase;
            margin-bottom: 4px;
            font-weight: 600;
        }
        .info-card-item p {
            font-size: 15px;
            font-weight: 600;
            color: var(--text-main);
            margin: 0;
        }
    </style>
</head>
<body>

<?php include(__DIR__ . "/../../includes/sidebar.php"); ?>

<main class="main booking-view-page booking-compact-view">
    <?php $is_refund_view = strcasecmp((string) ($booking['transaction_type'] ?? 'Sale'), 'Refund') === 0 || strcasecmp($booking_status, 'Refund') === 0; ?>
    <header class="booking-page-topbar">
        <div>
            <p class="booking-page-eyebrow"><?php echo $is_refund_view ? 'Refund workspace' : 'Sales workspace'; ?></p>
            <h1><?php echo $is_refund_view ? 'Refund details' : 'Sales details'; ?></h1>
            <p class="booking-page-subtitle">Review the service, documents, payment and account history in one place.</p>
        </div>
        <div class="booking-page-actions">
            <?php if ($is_refund_view && !empty($booking['refund_of_booking_id'])): ?>
                <a href="view.php?id=<?php echo (int) $booking['refund_of_booking_id']; ?>" class="booking-btn">Original sale</a>
            <?php endif; ?>
            <a href="list.php" class="booking-btn">Back to sales</a>
        </div>
    </header>

    <?php if (!empty($message)): ?>
        <div class="booking-alert <?php echo $message_type === 'success' ? 'is-success' : 'is-error'; ?>" role="alert">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <!-- Top Card: Header Details -->
    <section class="view-header-card booking-hero">
        <div class="booking-hero-main">
            <div class="booking-hero-labels">
                <span class="booking-reference"><?php echo $is_refund_view ? 'Refund' : 'Sale'; ?> #<?php echo htmlspecialchars($booking['serial_no'] ?: $booking['id']); ?></span>
                <span class="booking-status status-<?php echo htmlspecialchars($booking_status_class); ?>"><?php echo htmlspecialchars($booking_status); ?></span>
            </div>
            <h2><?php echo htmlspecialchars($booking['passenger_name'] ?: $booking['customer_name'] ?: 'Unnamed traveller'); ?></h2>
            <p class="booking-hero-customer">Customer: <?php echo htmlspecialchars($booking['customer_name'] ?: 'Not specified'); ?></p>
        </div>
        <div class="booking-hero-meta" aria-label="Sale summary">
            <div><span>Service</span><strong><?php echo htmlspecialchars($booking['service_type'] ?: 'Travel'); ?></strong></div>
            <div><span>PNR / Reference</span><strong><?php echo htmlspecialchars($booking_reference_display); ?></strong></div>
            <div><span>Route / Customer</span><strong><?php echo htmlspecialchars($route_display); ?></strong></div>
            <div><span>Sale date</span><strong><?php echo htmlspecialchars($booking_date_display); ?></strong></div>
        </div>
    </section>

    <!-- Main Content Grid -->
    <div class="bottom-grid booking-content-grid">
        
        <!-- Left: Flight & Ticket & Attachments -->
        <div class="booking-main-column">
            
            <!-- Booking Details Card -->
            <div class="card booking-section">
                <?php if ($booking_document_type === 'ticket' || in_array($booking['service_type'], ['Flight', 'Flights'], true)): ?>
                    <h2>Flight details</h2>
                    <hr style="margin: 16px 0;">
                    <div class="info-grid">
                        <div class="info-card-item">
                            <h4>Passenger Name(s)</h4>
                            <p><?php echo htmlspecialchars($booking["passenger_name"]); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>PNR Code</h4>
                            <p style="font-family: monospace; color: var(--accent-color); font-size: 16px;"><?php echo htmlspecialchars($booking["pnr"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Ticket Number(s)</h4>
                            <p style="font-family: monospace;"><?php echo htmlspecialchars($booking["ticket_number"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Flight Number</h4>
                            <p style="font-family: monospace;"><?php echo htmlspecialchars($booking["flight_number"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Airline Name</h4>
                            <p><?php echo htmlspecialchars($booking["airline_name"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>From (Origin)</h4>
                            <p><?php echo htmlspecialchars($booking["from_city"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>To (Destination)</h4>
                            <p><?php echo htmlspecialchars($booking["to_city"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Departure Details</h4>
                            <p>
                                <?php echo htmlspecialchars($booking["departure_date"] ?: '-'); ?>
                                <?php if ($booking["departure_time"]): ?> @ <?php echo htmlspecialchars($booking["departure_time"]); ?><?php endif; ?>
                            </p>
                        </div>
                        <div class="info-card-item">
                            <h4>Arrival Details</h4>
                            <p>
                                <?php echo htmlspecialchars($booking["arrival_date"] ?: '-'); ?>
                                <?php if ($booking["arrival_time"]): ?> @ <?php echo htmlspecialchars($booking["arrival_time"]); ?><?php endif; ?>
                            </p>
                        </div>
                        <div class="info-card-item">
                            <h4>Class</h4>
                            <p><?php echo htmlspecialchars($booking["flight_class"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Customer</h4>
                            <p><?php echo htmlspecialchars($booking["customer_name"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Supplier</h4>
                            <p><?php echo htmlspecialchars($booking["supplier_name"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item" style="border-bottom: none;">
                            <h4>Service Type</h4>
                            <p><?php echo htmlspecialchars($booking["service_type"]); ?></p>
                        </div>
                    </div>
                <?php elseif ($booking_document_type === 'hotel' || in_array($booking['service_type'], ['Hotel', 'Hotels'], true)): ?>
                    <h2>Hotel details</h2>
                    <hr style="margin: 16px 0;">
                    <div class="info-grid">
                        <div class="info-card-item">
                            <h4>Passenger Name(s)</h4>
                            <p><?php echo htmlspecialchars($booking["passenger_name"]); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Hotel Name</h4>
                            <p><?php echo htmlspecialchars($booking["hotel_name"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Location / City</h4>
                            <p><?php echo htmlspecialchars(trim(($booking["hotel_city"] ?: '') . ' ' . ($booking["hotel_country"] ?: '')) ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Check-in Date</h4>
                            <p><?php echo htmlspecialchars($booking["hotel_check_in"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Check-out Date</h4>
                            <p><?php echo htmlspecialchars($booking["hotel_check_out"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Room Type</h4>
                            <p><?php echo htmlspecialchars($booking["hotel_room_type"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Number of Rooms</h4>
                            <p><?php echo $booking["hotel_rooms_count"] !== null ? htmlspecialchars($booking["hotel_rooms_count"]) : '-'; ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Adults / Child / Infant</h4>
                            <p><?php echo (int) ($booking["hotel_adults_count"] ?? 0) . ' Adults, ' . (int) ($booking["hotel_children_count"] ?? 0) . ' Child, ' . (int) ($booking["hotel_infants_count"] ?? 0) . ' Infant'; ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Confirmation Number</h4>
                            <p style="font-family: monospace;"><?php echo htmlspecialchars($booking["hotel_confirmation_no"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Customer</h4>
                            <p><?php echo htmlspecialchars($booking["customer_name"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Supplier</h4>
                            <p><?php echo htmlspecialchars($booking["supplier_name"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item" style="border-bottom: none;">
                            <h4>Service Type</h4>
                            <p><?php echo htmlspecialchars($booking["service_type"]); ?></p>
                        </div>
                    </div>
                <?php elseif ($booking_document_type === 'visa' || $booking['service_type'] === 'Visa'): ?>
                    <h2>Visa details</h2>
                    <hr style="margin: 16px 0;">
                    <div class="info-grid">
                        <div class="info-card-item">
                            <h4>Passenger Name(s)</h4>
                            <p><?php echo htmlspecialchars($booking["passenger_name"]); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Visa Type</h4>
                            <p><?php echo htmlspecialchars($booking["visa_type"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Destination Country</h4>
                            <p><?php echo htmlspecialchars($booking["visa_country"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Application Number</h4>
                            <p style="font-family: monospace;"><?php echo htmlspecialchars($booking["visa_app_no"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Submission Date</h4>
                            <p><?php echo htmlspecialchars($booking["visa_submission_date"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Expected Delivery Date</h4>
                            <p><?php echo htmlspecialchars($booking["visa_delivery_date"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Validity From</h4>
                            <p><?php echo htmlspecialchars($booking["visa_valid_from"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Validity To</h4>
                            <p><?php echo htmlspecialchars($booking["visa_valid_to"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Customer</h4>
                            <p><?php echo htmlspecialchars($booking["customer_name"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Supplier</h4>
                            <p><?php echo htmlspecialchars($booking["supplier_name"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item" style="border-bottom: none;">
                            <h4>Service Type</h4>
                            <p><?php echo htmlspecialchars($booking["service_type"]); ?></p>
                        </div>
                    </div>
                <?php elseif ($booking_document_type === 'passport' || $booking['service_type'] === 'Passport'): ?>
                    <h2>Passport details</h2>
                    <hr style="margin: 16px 0;">
                    <div class="info-grid">
                        <?php
                        $passport_view_fields = [
                            'Passport Number' => 'passport_number', 'Passport Type' => 'passport_type',
                            'Issuing Country' => 'passport_issuing_country', 'Country Code' => 'passport_country_code',
                            'Full Name' => 'passport_full_name', 'Surname' => 'passport_surname',
                            'Given Names' => 'passport_given_names', 'Nationality' => 'passport_nationality',
                            'Gender' => 'passport_gender', 'Date of Birth' => 'passport_date_of_birth',
                            'Place of Birth' => 'passport_place_of_birth', 'Date of Issue' => 'passport_date_of_issue',
                            'Date of Expiry' => 'passport_date_of_expiry', 'Place of Issue' => 'passport_place_of_issue',
                            'Authority' => 'passport_authority', 'MRZ Line 1' => 'passport_mrz_line1', 'MRZ Line 2' => 'passport_mrz_line2'
                        ];
                        foreach ($passport_view_fields as $label => $field): ?>
                            <div class="info-card-item"><h4><?php echo htmlspecialchars($label); ?></h4><p><?php echo htmlspecialchars($booking[$field] ?: '-'); ?></p></div>
                        <?php endforeach; ?>
                    </div>
                <?php elseif ($booking_document_type === 'insurance' || in_array($booking['service_type'], ['Insurance', 'Travel Insurance'], true)): ?>
                    <h2>Travel insurance details</h2>
                    <hr style="margin: 16px 0;">
                    <div class="info-grid">
                        <div class="info-card-item">
                            <h4>Passenger Name(s)</h4>
                            <p><?php echo htmlspecialchars($booking["passenger_name"]); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Insurance Provider</h4>
                            <p><?php echo htmlspecialchars($booking["insurance_provider"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Policy Number</h4>
                            <p style="font-family: monospace;"><?php echo htmlspecialchars($booking["insurance_policy_no"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Coverage Type</h4>
                            <p><?php echo htmlspecialchars($booking["insurance_coverage_type"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Destination</h4>
                            <p><?php echo htmlspecialchars($booking["insurance_destination"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Coverage Start Date</h4>
                            <p><?php echo htmlspecialchars($booking["insurance_start_date"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Coverage End Date</h4>
                            <p><?php echo htmlspecialchars($booking["insurance_end_date"] ?: '-'); ?></p>
                        </div>
                        <?php
                        $insurance_extra_fields = [
                            'Insured Person Name' => 'insurance_insured_name',
                            'Passport Number' => 'insurance_passport_no',
                            'Policy Issue Date' => 'insurance_issue_date',
                            'Number of Days' => 'insurance_days',
                            'Premium Amount' => 'insurance_premium_amount',
                            'Emergency Assistance Number' => 'insurance_emergency_no',
                            'Certificate Number' => 'insurance_certificate_no',
                            'Coverage Details' => 'insurance_coverage_details',
                            'Remarks' => 'insurance_remarks'
                        ];
                        foreach ($insurance_extra_fields as $label => $field): ?>
                            <div class="info-card-item"><h4><?php echo htmlspecialchars($label); ?></h4><p><?php echo htmlspecialchars((string) ($booking[$field] ?? '-')); ?></p></div>
                        <?php endforeach; ?>
                        <div class="info-card-item">
                            <h4>Sum Insured</h4>
                            <p><?php echo $booking["insurance_sum_insured"] !== null ? '₹' . number_format($booking["insurance_sum_insured"], 2) : '-'; ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Customer</h4>
                            <p><?php echo htmlspecialchars($booking["customer_name"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Supplier</h4>
                            <p><?php echo htmlspecialchars($booking["supplier_name"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item" style="border-bottom: none;">
                            <h4>Service Type</h4>
                            <p><?php echo htmlspecialchars($booking["service_type"]); ?></p>
                        </div>
                    </div>
                <?php elseif (in_array($booking_document_type, ['package', 'tour'], true) || in_array($booking['service_type'], ['Tour Package', 'Holiday Package', 'Holidays', 'Tours'], true)): ?>
                    <h2><?php echo htmlspecialchars(in_array($booking_document_type, ['tour'], true) || $booking['service_type'] === 'Tours' ? 'Tour details' : 'Holiday details'); ?></h2>
                    <hr style="margin: 16px 0;">
                    <div class="info-grid">
                        <div class="info-card-item">
                            <h4>Passenger Name(s)</h4>
                            <p><?php echo htmlspecialchars($booking["passenger_name"]); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Package Name</h4>
                            <p><?php echo htmlspecialchars($booking["package_name"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Destination(s)</h4>
                            <p><?php echo htmlspecialchars($booking["package_destinations"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Service Type</h4>
                            <p><?php echo htmlspecialchars($booking["service_type"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Start Date</h4>
                            <p><?php echo htmlspecialchars($booking["package_start_date"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>End Date</h4>
                            <p><?php echo htmlspecialchars($booking["package_end_date"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Number of Adults</h4>
                            <p><?php echo $booking["package_adults_count"] !== null ? htmlspecialchars($booking["package_adults_count"]) : '-'; ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Number of Children</h4>
                            <p><?php echo $booking["package_children_count"] !== null ? htmlspecialchars($booking["package_children_count"]) : '-'; ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Accommodation</h4>
                            <p><?php echo htmlspecialchars($booking["package_accommodation"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Meals</h4>
                            <p><?php echo htmlspecialchars($booking["package_meals"] ?: '-'); ?></p>
                        </div>
                        <?php
                        $package_extra_fields = [
                            'Package / Voucher Number' => 'package_voucher_no',
                            'Country' => 'package_country',
                            'Passenger / Guest Names' => 'package_guest_names',
                            'Number of Days' => 'package_days_count',
                            'Number of Nights' => 'package_nights_count',
                            'Infants' => 'package_infants_count',
                            'Room Type' => 'package_room_type',
                            'Transportation' => 'package_transportation',
                            'Pickup Details' => 'package_pickup_details',
                            'Drop-off Details' => 'package_dropoff_details',
                            'Confirmation Number' => 'package_confirmation_no',
                            'Inclusions' => 'package_inclusions',
                            'Exclusions' => 'package_exclusions',
                            'Package Details' => 'package_details',
                            'Terms and Conditions' => 'package_terms'
                        ];
                        foreach ($package_extra_fields as $label => $field): ?>
                            <div class="info-card-item"><h4><?php echo htmlspecialchars($label); ?></h4><p><?php echo htmlspecialchars((string) ($booking[$field] ?? '-')); ?></p></div>
                        <?php endforeach; ?>
                        <div class="info-card-item">
                            <h4>Customer</h4>
                            <p><?php echo htmlspecialchars($booking["customer_name"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item">
                            <h4>Supplier</h4>
                            <p><?php echo htmlspecialchars($booking["supplier_name"] ?: '-'); ?></p>
                        </div>
                        <div class="info-card-item" style="border-bottom: none;">
                            <h4>Service Type</h4>
                            <p><?php echo htmlspecialchars($booking["service_type"]); ?></p>
                        </div>
                    </div>
                    <?php if (!empty($booking["package_itinerary"])): ?>
                        <div style="margin-top: 16px; padding: 12px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-dark); border-radius: 8px;">
                            <h4 style="font-size: 11px; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 4px; font-weight: 600;">Package Itinerary / Notes</h4>
                            <p style="font-size: 13px; margin: 0; color: var(--text-main); white-space: pre-wrap;"><?php echo htmlspecialchars($booking["package_itinerary"]); ?></p>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <h2><?php echo htmlspecialchars(($booking['service_type'] ?: 'Travel') . ' details'); ?></h2>
                    <hr style="margin: 16px 0;">
                    <div class="info-grid">
                        <div class="info-card-item"><h4><?php echo htmlspecialchars($generic_labels['Service Name / Type']); ?></h4><p><?php echo htmlspecialchars($booking['other_service_name'] ?: $booking['service_type'] ?: '-'); ?></p></div>
                        <div class="info-card-item"><h4><?php echo htmlspecialchars($generic_labels['Reference Number']); ?></h4><p><?php echo htmlspecialchars($booking['other_reference_no'] ?: '-'); ?></p></div>
                        <div class="info-card-item"><h4><?php echo htmlspecialchars($generic_labels['Passenger / Customer Name']); ?></h4><p><?php echo htmlspecialchars($booking['passenger_name'] ?: '-'); ?></p></div>
                        <div class="info-card-item"><h4><?php echo htmlspecialchars($generic_labels['Country / City']); ?></h4><p><?php echo htmlspecialchars(trim(($booking['other_country'] ?: '') . ' ' . ($booking['other_city'] ?: '')) ?: '-'); ?></p></div>
                        <div class="info-card-item"><h4><?php echo htmlspecialchars($generic_labels['From']); ?></h4><p><?php echo htmlspecialchars($booking['other_from'] ?: '-'); ?></p></div>
                        <div class="info-card-item"><h4><?php echo htmlspecialchars($generic_labels['To']); ?></h4><p><?php echo htmlspecialchars($booking['other_to'] ?: '-'); ?></p></div>
                        <div class="info-card-item"><h4><?php echo htmlspecialchars($generic_labels['Service Date']); ?></h4><p><?php echo htmlspecialchars($booking['other_service_date'] ?: '-'); ?></p></div>
                        <div class="info-card-item"><h4><?php echo htmlspecialchars($generic_labels['End Date']); ?></h4><p><?php echo htmlspecialchars($booking['other_end_date'] ?: '-'); ?></p></div>
                    </div>
                    <?php if (!empty($booking['other_details'])): ?>
                        <div style="margin-top: 16px;">
                            <h4><?php echo htmlspecialchars($generic_labels['Service Details']); ?></h4>
                            <p style="white-space: pre-wrap;"><?php echo htmlspecialchars($booking['other_details']); ?></p>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if (!empty($booking["remarks"])): ?>
                    <div style="margin-top: 24px; padding: 16px; background: rgba(255,255,255,0.03); border: 1px solid var(--border-dark); border-radius: 8px;">
                        <h4 style="font-size: 11px; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 6px; font-weight: 600;">Remarks / Special Notes</h4>
                        <p style="font-size: 14px; margin: 0; color: var(--text-main); white-space: pre-wrap;"><?php echo htmlspecialchars($booking["remarks"]); ?></p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Attachments Card -->
            <div class="card booking-section booking-attachments-card">
                <h2>Documents and attachments</h2>
                <hr style="margin: 16px 0;">

                <div style="display: grid; grid-template-columns: 1fr; gap: 24px;">
                    <div>
                        <h4 style="font-size: 11px; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 12px; font-weight: 600;">Active Attachments</h4>
                        
                        <?php if (mysqli_num_rows($attachments_query) > 0): ?>
                            <?php while ($att = mysqli_fetch_assoc($attachments_query)): ?>
                                <div class="attachment-item">
                                    <div class="attachment-info">
                                        <span class="attachment-icon">
                                            <?php 
                                                switch (strtolower($att['file_type'])) {
                                                    case 'visa': echo '🛂'; break;
                                                    case 'voucher': echo '🎫'; break;
                                                    case 'ticket': echo '✈️'; break;
                                                    case 'passport': echo '📕'; break;
                                                    default: echo '📄';
                                                }
                                            ?>
                                        </span>
                                        <div>
                                            <strong style="font-size: 14px; color: var(--text-primary);"><?php echo htmlspecialchars($att['file_name']); ?></strong>
                                            <div style="font-size: 11px; color: var(--text-secondary); margin-top: 2px;">
                                                Type: <span style="text-transform: uppercase; font-weight:600;"><?php echo htmlspecialchars($att['file_type']); ?></span> 
                                                &nbsp;•&nbsp; Uploaded: <?php $uploaded_at = $att['uploaded_at'] ?? $att['created_at'] ?? null; echo $uploaded_at ? date('M d, Y', strtotime($uploaded_at)) : 'Unknown'; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <a href="../../<?php echo htmlspecialchars($att['file_path']); ?>" target="_blank" class="btn btn-secondary" style="padding: 6px 12px; font-size: 12px;">Download</a>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div style="text-align: center; padding: 30px 0; color: var(--text-secondary); border: 1px dashed var(--border-dark); border-radius: 8px;">
                                <p style="font-size: 13px; margin: 0;">No documents uploaded.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Column: Financial Card & Log Details -->
        <div class="booking-side-column">
            
            <!-- Financial Card -->
            <div class="card booking-finance-card">
                <h2 style="color: white; font-size: 18px; margin-bottom: 20px;">Payment summary</h2>
                
                <div style="margin-bottom: 16px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 12px;">
                    <p style="font-size: 11px; color: #cbd5e1; text-transform: uppercase; margin: 0 0 4px 0;"><?php echo $is_refund_view ? 'Customer Refund' : 'Selling Price'; ?></p>
                    <h3 style="font-size: 20px; font-weight: 700; color: #f1f5f9; margin: 0;"><?php echo number_format($selling_cost, 2); ?> QAR</h3>
                </div>

                <?php if ($is_refund_view): ?>
                <div style="margin-bottom: 16px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 12px;">
                    <p style="font-size: 11px; color: #cbd5e1; text-transform: uppercase; margin: 0 0 4px 0;">Supplier Refund</p>
                    <h3 style="font-size: 18px; font-weight: 700; color: #f1f5f9; margin: 0;"><?php echo number_format((float) $booking['buying_cost'], 2); ?> QAR</h3>
                </div>
                <?php endif; ?>

                <div style="margin-bottom: 20px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 12px;">
                    <p style="font-size: 11px; color: #cbd5e1; text-transform: uppercase; margin: 0 0 4px 0;"><?php echo $is_refund_view ? 'Agent Fee' : 'Service Fee'; ?></p>
                    <h2 style="font-size: 28px; font-weight: 800; color: #34d399; margin: 0;"><?php echo number_format((float) $booking["profit"], 2); ?> QAR</h2>
                </div>

                <?php
                $cust_pay_type = trim((string) ($booking["customer_payment_type"] ?? ''));
                $cust_pay_display = $cust_pay_type !== '' ? $cust_pay_type : '-';
                if ($cust_pay_type === 'Bank' && !empty($booking['bank_payment_mode'])) {
                    $cust_pay_display .= ' (' . $booking['bank_payment_mode'] . ')';
                }
                ?>
                <div style="margin-bottom: 12px; font-size: 13px;">
                    <span style="color: #cbd5e1;"><?php echo $is_refund_view ? 'Refund Payment:' : 'Customer Payment:'; ?></span>
                    <strong style="float: right;"><?php echo htmlspecialchars($cust_pay_display); ?></strong>
                </div>

                <?php
                $lpo_to_no_val = trim((string) ($booking['lpo_to_no'] ?? ''));
                if ($lpo_to_no_val !== '' || (function_exists('td_is_aziziya_user') && td_is_aziziya_user())):
                ?>
                <div style="margin-bottom: 12px; font-size: 13px;">
                    <span style="color: #cbd5e1;">LPO/TO No.:</span>
                    <strong style="float: right;"><?php echo htmlspecialchars($lpo_to_no_val !== '' ? $lpo_to_no_val : '-'); ?></strong>
                </div>
                <?php endif; ?>

                <?php if ($cust_pay_type === 'Bank'): ?>
                    <?php if (!empty($booking['bank_type'])): ?>
                    <div style="margin-bottom: 12px; font-size: 13px;">
                        <span style="color: #cbd5e1;">Bank Type:</span>
                        <strong style="float: right;"><?php echo htmlspecialchars($booking['bank_type']); ?></strong>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($booking['bank_reference_no'])): ?>
                    <div style="margin-bottom: 12px; font-size: 13px;">
                        <span style="color: #cbd5e1;">Transfer / Cheque No.:</span>
                        <strong style="float: right;"><?php echo htmlspecialchars($booking['bank_reference_no']); ?></strong>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($cust_pay_type === 'POS'): ?>
                    <?php if (!empty($booking['pos_type'])): ?>
                    <div style="margin-bottom: 12px; font-size: 13px;">
                        <span style="color: #cbd5e1;">POS Type:</span>
                        <strong style="float: right;"><?php echo htmlspecialchars($booking['pos_type']); ?></strong>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($booking['pos_approval_code'])): ?>
                    <div style="margin-bottom: 12px; font-size: 13px;">
                        <span style="color: #cbd5e1;">Auth Code:</span>
                        <strong style="float: right;"><?php echo htmlspecialchars($booking['pos_approval_code']); ?></strong>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($booking['pos_cc_number'])): ?>
                    <div style="margin-bottom: 12px; font-size: 13px;">
                        <span style="color: #cbd5e1;">CC Number:</span>
                        <strong style="float: right;"><?php echo htmlspecialchars($booking['pos_cc_number']); ?></strong>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($booking['pos_card_type'])): ?>
                    <div style="margin-bottom: 12px; font-size: 13px;">
                        <span style="color: #cbd5e1;">Card Type:</span>
                        <strong style="float: right;"><?php echo htmlspecialchars($booking['pos_card_type']); ?></strong>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($booking['pos_reference_no'])): ?>
                    <div style="margin-bottom: 12px; font-size: 13px;">
                        <span style="color: #cbd5e1;">POS / Batch Ref:</span>
                        <strong style="float: right;"><?php echo htmlspecialchars($booking['pos_reference_no']); ?></strong>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if (!empty($booking["payment_method"])): ?>
                <div style="margin-bottom: 12px; font-size: 13px;">
                    <span style="color: #cbd5e1;">Company Card:</span>
                    <strong style="float: right;"><?php echo htmlspecialchars($booking["payment_method"]); ?></strong>
                </div>
                <?php endif; ?>

                <div style="font-size: 13px;">
                    <span style="color: #cbd5e1;">Assigned Agent:</span>
                    <strong style="float: right;"><?php echo htmlspecialchars($booking["assigned_user"] ?: '-'); ?></strong>
                </div>
            </div>

            <!-- Activity Log Card -->
            <div class="card booking-log-card">
                <h2>Activity history</h2>
                <hr style="margin: 16px 0;">

                <div style="font-size: 13px; display: flex; flex-direction: column; gap: 16px;">
                    <div>
                        <span style="color: var(--text-secondary); display: block; font-size: 11px; text-transform: uppercase;">Created By</span>
                        <strong style="color: var(--text-main);"><?php echo htmlspecialchars($booking["created_by"] ?: 'System / Bulk Import'); ?></strong>
                        <span style="color: var(--text-secondary); display: block; font-size: 11px; margin-top: 2px;"><?php echo htmlspecialchars($booking["created_at"]); ?></span>
                    </div>

                    <?php if (!empty($booking["updated_by"])): ?>
                    <div style="border-top: 1px solid var(--border-dark); padding-top: 12px;">
                        <span style="color: var(--text-secondary); display: block; font-size: 11px; text-transform: uppercase;">Last Updated By</span>
                        <strong style="color: var(--text-main);"><?php echo htmlspecialchars($booking["updated_by"]); ?></strong>
                        <span style="color: var(--text-secondary); display: block; font-size: 11px; margin-top: 2px;"><?php echo htmlspecialchars($booking["updated_at"]); ?></span>
                    </div>
                    <?php endif; ?>

                    <?php if ($is_admin): ?>
                    <form method="POST" onsubmit="return confirm('Are you sure you want to delete this sale record permanently?');" style="margin-top: 8px;">
                        <button type="submit" name="delete" class="btn btn-danger booking-delete-button">
                            Delete sale
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
            
        </div>

    </div>

</main>

</body>
</html>
