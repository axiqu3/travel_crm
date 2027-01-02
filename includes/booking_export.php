<?php

require_once __DIR__ . '/travel_desk_helper.php';

/**
 * Shared Booking List export helpers.
 *
 * The project intentionally has no spreadsheet dependency. These helpers write
 * the small subset of XLSX/SpreadsheetML needed by the booking export and use
 * stored ZIP entries, so they also work when PHP's optional zip extension is
 * unavailable.
 */

function booking_export_service_case_sql($alias = 'b')
{
    $document = "LOWER(TRIM(COALESCE($alias.document_type, '')))";
    $service = "LOWER(TRIM(COALESCE($alias.service_type, '')))";

    return "CASE
        WHEN $service IN ('hotel', 'hotels', 'hotel voucher') THEN 'hotel'
        WHEN $service IN ('flight', 'flights', 'flight ticket') THEN 'flight'
        WHEN $service IN ('holiday', 'holidays', 'holiday package') THEN 'package'
        WHEN $service IN ('tour', 'tours', 'tour package') THEN 'tour'
        WHEN $service = 'visa' THEN 'visa'
        WHEN $service IN ('insurance', 'travel insurance') THEN 'insurance'
        WHEN $service = 'transfers' THEN 'transfer'
        WHEN $service = 'cruises' THEN 'cruise'
        WHEN $service = 'car rental' THEN 'car_rental'
        WHEN $service = 'api/xml' THEN 'api_xml'
        WHEN $service = 'white label' THEN 'white_label'
        WHEN $service = 'corporate travel' THEN 'corporate_travel'
        WHEN $document = 'hotel' THEN 'hotel'
        WHEN $document IN ('ticket', 'flight', 'flight ticket') THEN 'flight'
        WHEN $document = 'package' THEN 'package'
        WHEN $document = 'tour' THEN 'tour'
        WHEN $document = 'visa' THEN 'visa'
        WHEN $document = 'insurance' THEN 'insurance'
        WHEN $document IN ('transfer', 'cruise', 'car_rental', 'api_xml', 'white_label', 'corporate_travel') THEN $document
        ELSE 'unknown'
    END";
}

function booking_export_service_label(array $booking)
{
    $document = strtolower(trim((string) ($booking['document_type'] ?? '')));
    $service = strtolower(trim((string) ($booking['service_type'] ?? '')));

    $requestedLabels = [
        'hotels' => 'Hotels', 'flights' => 'Flights', 'holidays' => 'Holidays', 'tours' => 'Tours',
        'visa' => 'Visa', 'insurance' => 'Insurance', 'transfers' => 'Transfers', 'cruises' => 'Cruises',
        'car rental' => 'Car Rental', 'api/xml' => 'API/XML', 'white label' => 'White Label',
        'corporate travel' => 'Corporate Travel',
    ];
    if (isset($requestedLabels[$service])) return $requestedLabels[$service];
    if ($service === 'tour package') return 'Tours';
    if ($service === 'holiday package') return 'Holidays';

    if ($document === 'hotel') return 'Hotels';
    if (in_array($document, ['ticket', 'flight', 'flight ticket'], true)) return 'Flights';
    if ($document === 'package') return 'Holidays';
    if ($document === 'tour') return 'Tours';
    if ($document === 'visa') return 'Visa';
    if ($document === 'hayya' || $service === 'hayya') return 'HAYYA';
    if ($document === 'insurance') return 'Insurance';
    if (in_array($service, ['hotel', 'hotel voucher'], true)) return 'Hotels';
    if ($service === 'visa') return 'Visa';
    if (in_array($service, ['insurance', 'travel insurance'], true)) return 'Insurance';
    if (in_array($service, ['package', 'holiday package'], true)) return 'Holidays';
    if ($service === 'tour package') return 'Tours';
    if (in_array($service, ['ticket', 'flight', 'flight ticket'], true)) return 'Flights';

    return trim((string) ($booking['service_type'] ?? '')) ?: 'Travel';
}

function booking_export_columns($service)
{
    if ($service === 'entries') {
        return [
            'imp_ticket_number' => 'Ticket Number',
            'imp_invoice_type' => 'Invoice Type (Invoice/Void/Refund)',
            'imp_issue_date' => 'Issue Date / Refund Date',
            'imp_reporting_date' => 'Reporting Date',
            'imp_ticket_type' => 'Ticket Type',
            'imp_airline' => 'Airline',
            'imp_supplier_code' => 'Supplier Code',
            'imp_supplier_name' => 'Supplier Name',
            'imp_sector' => 'Sector',
            'imp_staff_name' => 'Staff Name',
            'imp_cost_centre' => 'Cost Centre',
            'imp_department' => 'Department',
            'imp_class' => 'Class',
            'imp_gds' => 'GDS',
            'imp_travel_date' => 'Travel Date',
            'imp_return_date' => 'Return Date',
            'imp_pax_name' => 'Pax Name',
            'imp_published_fare' => 'Published Fare',
            'imp_market_fare' => 'Market Fare',
            'imp_service_fee' => 'Service Fee',
            'imp_discount' => 'Discount',
            'imp_tax' => 'Tax',
            'imp_std_commission' => 'Standard Commission',
            'imp_pnr_number' => 'PNR Number',
            'imp_customer_code' => 'Customer Code',
            'imp_customer_name' => 'Customer Name',
            'imp_blank_27' => '',
            'imp_blank_28' => '',
            'imp_extra_earnings' => 'Extra Earnings',
            'imp_cc_charge' => 'Credit Card Charge',
            'imp_lpo_number' => 'LPO Number',
            'imp_tax_details' => 'Tax Details',
            'imp_agency_charge' => 'Agency Charge',
            'imp_airline_charge' => 'Airline Charge',
            'imp_market_fare_card' => 'Market Fare Card',
            'imp_tax_card' => 'Tax Card',
            'imp_airline_charge_card' => 'Airline Charge Card',
            'imp_cust_emp_no' => 'Customer Employee No',
            'imp_cust_ref_no' => 'Customer Ref No',
            'imp_corp_cc' => 'Corp CC',
            'imp_tour_code' => 'Tour Code',
            'imp_remarks' => 'Remarks',
            'imp_no_of_pax' => 'No.of Pax',
            'imp_original_issue' => 'Original Issue',
            'imp_supplier_roe' => 'Supplier ROE',
            'imp_customer_roe' => 'Customer ROE',
            'imp_sub_customer_code' => 'Sub Customer Code',
            'imp_iata_insurance' => 'IATA Insurance Payable',
            'imp_traveler_id' => 'Traveler ID',
            'imp_file_no' => 'File No',
            'imp_auto_invoice' => 'Auto Invoice',
            'imp_payback_code' => 'Payback Account Code',
            'imp_payback_name' => 'Payback Account Name',
            'imp_payback_amount' => 'Payback Amount',
            'imp_supplier_fee' => 'Supplier Fee',
        ];
    }

    if ($service === 'ticket_format_v2') {
        return [
            'tkt2_ticket_no' => 'Ticket No',
            'tkt2_transaction_type' => 'Transaction Type',
            'tkt2_ticket_status' => 'Ticket Status',
            'tkt2_pnr_number' => 'Pnr Number',
            'tkt2_pax' => 'Pax',
            'tkt2_pax_type' => 'Pax Type',
            'tkt2_airline_numeric_code' => 'Airline Numeric Code',
            'tkt2_ticket_type' => 'Tickettype',
            'tkt2_issue_date' => 'Issue Date',
            'tkt2_traveler_id' => 'Traveler Id',
            'tkt2_original_issue' => 'Original Issue',
            'tkt2_travel_date' => 'Travel Date',
            'tkt2_return_date' => 'Return Date',
            'tkt2_travel_rbd' => 'Travel Rbd',
            'tkt2_travel_class' => 'Travel Class',
            'tkt2_return_rbd' => 'Return Rbd',
            'tkt2_return_class' => 'Return Class',
            'tkt2_sector' => 'Sector',
            'tkt2_gds' => 'Gds',
            'tkt2_booking_staff' => 'Booking Staff',
            'tkt2_ticketing_staff' => 'Ticketing Staff',
            'tkt2_last_conjunction' => 'Last Conjunction',
            'tkt2_tour_code' => 'Tour Code',
            'tkt2_region' => 'Region',
            'tkt2_branch' => 'Branch',
            'tkt2_supplier' => 'Supplier',
            'tkt2_supplier_currency' => 'Supplier Currency',
            'tkt2_corporate_card' => 'Corporate Card',
            'tkt2_roe_supplier_currency' => 'Roe Supplier Currency',
            'tkt2_pf' => 'Pf',
            'tkt2_mf' => 'Mf',
            'tkt2_market_fare_paid_by_card' => 'Market Fare Paid By Card',
            'tkt2_vat' => 'Vat',
            'tkt2_tax' => 'Tax',
            'tkt2_tax_paid_by_card' => 'Tax Paid By Card',
            'tkt2_tax_details' => 'Tax Details',
            'tkt2_airline_charge' => 'Airline Charge',
            'tkt2_iata_ins_collected' => 'Iata Ins Collected',
            'tkt2_iata_ins_payable' => 'Iata Ins Payable',
            'tkt2_input_tax' => 'Input Tax',
            'tkt2_agency_charge' => 'Agency Charge',
            'tkt2_supplier_fee' => 'Supplier Fee',
            'tkt2_standard_commission' => 'Standard Commission',
            'tkt2_plb_commission' => 'Plb Commission',
            'tkt2_customer_account' => 'Customer Account',
            'tkt2_customer_currency' => 'Customer Currency',
            'tkt2_lpo' => 'Lpo',
            'tkt2_lpo_date' => 'Lpo Date',
            'tkt2_roe_customer_currency' => 'Roe Customer Currency',
            'tkt2_printing_fare_customer_currency' => 'Printing Fare Customer Currency',
            'tkt2_market_fare_customer_currency' => 'Market Fare Customer Currency',
            'tkt2_tax_customer_currency' => 'Tax Customer Currency',
            'tkt2_service_fee_customer_currency' => 'Service Fee Customer Currency',
            'tkt2_extra_earning_customer_currency' => 'Extra Earning Customer Currency',
            'tkt2_additional_income_customer_currency' => 'Additional Income Customer Currency',
            'tkt2_discount_customer_currency' => 'Discount Customer Currency',
            'tkt2_additional_discount_customer_currency' => 'Additional Discount Customer Currency',
            'tkt2_plb_discount_customer_currency' => 'Plb Discount Customer Currency',
            'tkt2_payback_account1' => 'Payback Account1',
            'tkt2_payback_account1_currency' => 'Payback Account1 Currency',
            'tkt2_payback_amount' => 'Payback Amount',
            'tkt2_payback_account2' => 'Payback Account2',
            'tkt2_payback_account2_currency' => 'Payback Account2 Currency',
            'tkt2_payback_amount2' => 'Payback Amount2',
            'tkt2_payback_account3' => 'Payback Account3',
            'tkt2_payback_account3_currency' => 'Payback Account3 Currency',
            'tkt2_payback_amount3' => 'Payback Amount3',
            'tkt2_total_before_billing_tax' => 'Total Before Billing Tax',
            'tkt2_customer_output_tax' => 'Customer Output Tax',
            'tkt2_expense_output_tax' => 'Expense Output Tax',
            'tkt2_rounding_error' => 'Rounding Error',
            'tkt2_selling_price' => 'Selling Price',
            'tkt2_emd_remarks' => 'EMD Remarks',
            'tkt2_coupon_remarks' => 'Coupon Remarks',
            'tkt2_supplier_debit_amount' => 'Supplier Debit Amount',
            'tkt2_supplier_credit_amount' => 'Supplier Credit Amount',
            'tkt2_tour_file_no' => 'Tour File No',
        ];
    }

    if ($service === 'hotel_voucher_v2') {
        return [
            'hv2_voucher_no' => 'Voucher No',
            'hv2_voucher_status' => 'Voucher Status',
            'hv2_transaction_type' => 'Transaction Type',
            'hv2_issue_date' => 'Issue Date',
            'hv2_hotel' => 'Hotel',
            'hv2_hotel_country' => 'Hotel Country',
            'hv2_city' => 'City',
            'hv2_pnr_number' => 'Pnr Number',
            'hv2_origin_country' => 'Origin Country',
            'hv2_gds' => 'Gds',
            'hv2_issuing_staff' => 'Issuing Staff',
            'hv2_booking_staff' => 'Booking Staff',
            'hv2_supplier_conf_no' => 'Supplier Confirmation No',
            'hv2_hotel_conf_no' => 'Hotel Confirmation No',
            'hv2_room_type' => 'Room Type',
            'hv2_check_in' => 'Check In',
            'hv2_check_out' => 'Check Out',
            'hv2_branch' => 'Branch',
            'hv2_rate_per_night' => 'Rate Per Night(in Supplier Currency)',
            'hv2_meals_plan' => 'Meals Plan',
            'hv2_no_of_adults' => 'No Of Adults',
            'hv2_no_of_children' => 'No Of Children',
            'hv2_no_of_rooms' => 'No Of Rooms',
            'hv2_no_of_nights' => 'No Of Nights',
            'hv2_guests' => 'Guests',
            'hv2_booking_details' => 'Booking Details',
            'hv2_additional_reference' => 'Additional Reference',
            'hv2_terms_and_conditions' => 'Terms And Conditions',
            'hv2_pick_up_terminal' => 'Pick Up Terminal',
            'hv2_pick_up_flight_no' => 'Pick Up Flight No',
            'hv2_pick_up_airline' => 'Pick Up Airline',
            'hv2_pick_up_date' => 'Pick Up Date',
            'hv2_drop_off_terminal' => 'Drop Off Terminal',
            'hv2_drop_off_flight_no' => 'Drop Off Flight No',
            'hv2_drop_off_airline' => 'Drop Off Airline',
            'hv2_drop_off_date' => 'Drop Off Date',
            'hv2_supplier' => 'Supplier',
            'hv2_supplier_currency' => 'Supplier Currency',
            'hv2_roe_supplier_currency' => 'Roe Supplier Currency',
            'hv2_corporate_card' => 'Corporate Card',
            'hv2_pf' => 'Pf',
            'hv2_mf' => 'Mf',
            'hv2_market_fare_paid_by_card' => 'Market Fare Paid By Card',
            'hv2_vat' => 'Vat',
            'hv2_tax' => 'Tax',
            'hv2_tax_paid_by_card' => 'Tax Paid By Card',
            'hv2_tax_details' => 'Tax Details',
            'hv2_input_tax' => 'Input Tax',
            'hv2_supplier_fee' => 'Supplier Fee',
            'hv2_standard_commission' => 'Standard Commission',
            'hv2_supplier_charge' => 'Supplier Charge',
            'hv2_supplier_charge_card_amount' => 'Supplier Charge Card Amount',
            'hv2_plb_commission' => 'Plb Commission',
            'hv2_customer_account' => 'Customer Account',
            'hv2_lpo_number' => 'Lpo Number',
            'hv2_lpo_date' => 'Lpo Date',
            'hv2_customer_currency' => 'Customer Currency',
            'hv2_roe_customer_currency' => 'Roe Customer Currency',
            'hv2_service_fee_customer_currency' => 'Service Fee Customer Currency',
            'hv2_extra_earning_customer_currency' => 'Extra Earning Customer Currency',
            'hv2_additional_income_customer_currency' => 'Additional Income Customer Currency',
            'hv2_discount_customer_currency' => 'Discount Customer Currency',
            'hv2_plb_discount_customer_currency' => 'Plb Discount Customer Currency',
            'hv2_additional_discount_customer_currency' => 'Additional Discount Customer Currency',
            'hv2_payback_account1' => 'Payback Account1',
            'hv2_payback_amount1' => 'Payback Amount1',
            'hv2_payback_account2' => 'Payback Account2',
            'hv2_payback_amount2' => 'Payback Amount2',
            'hv2_payback_account3' => 'Payback Account3',
            'hv2_payback_amount3' => 'Payback Amount3',
            'hv2_agency_charge' => 'Agency Charge',
            'hv2_expense_output_tax' => 'Expense Output Tax',
            'hv2_customer_output_tax' => 'Customer Output Tax',
            'hv2_selling_price' => 'Selling Price',
            'hv2_coupon_remarks' => 'Coupon Remarks',
            'hv2_supplier_debit_amount' => 'Supplier Debit Amount',
            'hv2_supplier_credit_amount' => 'Supplier Credit Amount',
            'hv2_tour_file_no' => 'Tour File No',
        ];
    }

    if ($service === 'hotel_voucher') {
        return [
            'hv_issue_date' => 'Issue Date',
            'hv_file_no' => 'File No',
            'hv_cost_centre' => 'Cost Centre',
            'hv_department' => 'Department',
            'hv_hotel' => 'Hotel',
            'hv_city' => 'City',
            'hv_check_in' => 'Check In Date',
            'hv_check_out' => 'Check Out Date',
            'hv_supplier_code' => 'Supplier Code',
            'hv_supplier_name' => 'Supplier Name',
            'hv_corp_cc_code' => 'Corp.cc Code',
            'hv_corp_cc_name' => 'Corp.cc Name',
            'hv_staff_name' => 'Staff Name',
            'hv_booking_staff_name' => 'Booking Staff Name',
            'hv_guest_name' => 'Guest Name',
            'hv_pax_mobile' => 'Pax Mobile No.',
            'hv_no_of_nights' => 'No of Nights',
            'hv_no_of_rooms' => 'No of Rooms',
            'hv_meals_plan' => 'Meals Plan',
            'hv_room_type' => 'Room Type',
            'hv_additional_guest' => 'Additional Guest',
            'hv_origin_country' => 'Orgin Country',
            'hv_remarks' => 'Remarks',
            'hv_booking_details' => 'Booking Detaills',
            'hv_supplier_conf_no' => 'Supplier Confirmation No.',
            'hv_hotel_conf_no' => 'Hotel Confirmation No.',
            'hv_pnr' => 'PNR',
            'hv_travelers_id' => 'Travelers Id',
            'hv_issue_refund' => 'Issue/Refund',
            'hv_pick_up' => 'Pick Up',
            'hv_drop_off' => 'Drop Off',
            'hv_with_payback' => 'With Payback Commison',
            'hv_customer' => 'Customer',
            'hv_sub_customer' => 'Sub Customer',
            'hv_no_of_adults' => 'No.of Adults',
            'hv_no_of_children' => 'No.of Children',
            'hv_no_of_infants' => 'No.of Infants',
            'hv_fare' => 'Fare',
            'hv_fare_card' => 'Fare Card',
            'hv_total_tax' => 'Total Tax',
            'hv_total_tax_card' => 'Total Tax Card',
            'hv_commission' => 'Commission',
            'hv_supplier_amount' => 'Supplier Amount',
            'hv_input_vat' => 'Input VAT',
            'hv_service_fee' => 'Service Fee',
            'hv_extra_earning' => 'Extra Earning',
            'hv_payback_amt' => 'Payback Amt',
            'hv_payback_acc_code' => 'Payback Acc Code',
            'hv_cc_charges' => 'CC Charges',
            'hv_discount' => 'Discount',
            'hv_output_vat' => 'Output VAT',
            'hv_selling_price' => 'Selling Price without VAT',
            'hv_supplier_fee' => 'Supplier Fee',
            'hv_supplier_inv_no' => 'Supplier Inv No',
            'hv_supplier_inv_date' => 'Supplier Inv Date',
            'hv_supplier_vat_no' => 'Supplier VAT No',
            'hv_supplier_billing_name' => 'Supplier Name (BILLING INFO)',
            'hv_total_inv_amt' => 'Total Inv Amt',
            'hv_total_vat' => 'Total VAT',
            'hv_extra_free_beds' => 'Extra Free Beds',
            'hv_free_rooms' => 'Free Rooms',
            'hv_supplier_roe' => 'Supplier ROE',
            'hv_customer_roe' => 'Customer ROE',
            'hv_voucher_no' => 'Voucher No',
            'hv_auto_invoice' => 'Auto Invoice',
        ];
    }

    if ($service === 'other_service') {
        return [
            'os_issue_date' => 'Issue Date',
            'os_file_no' => 'File No',
            'os_cost_centre' => 'Cost Centre',
            'os_department' => 'Department',
            'os_service' => 'Service',
            'os_city' => 'City',
            'os_from_date' => 'From Date',
            'os_to_date' => 'To Date',
            'os_supplier_code' => 'Supplier Code',
            'os_supplier_name' => 'Supplier Name',
            'os_corp_cc_code' => 'Corp.cc Code',
            'os_corp_cc_name' => 'Corp.cc Name',
            'os_service_provider_code' => 'Service Provider Code',
            'os_service_provider_name' => 'Service Provider Name',
            'os_staff_name' => 'Staff Name',
            'os_pax_name' => 'Pax Name',
            'os_additional_pax' => 'Additional Pax',
            'os_no_of_days' => 'No of Days',
            'os_adult' => 'Adult',
            'os_child' => 'Child',
            'os_supplier_conf_no' => 'Supplier Conf No',
            'os_customer' => 'Customer',
            'os_sub_customer' => 'Sub customer',
            'os_traveler_id' => 'Traveler ID',
            'os_remarks' => 'Remarks',
            'os_particulars' => 'Particulars',
            'os_issue_refund' => 'Issue/Refund',
            'os_fare' => 'Fare',
            'os_fare_card' => 'Fare Card',
            'os_total_tax' => 'Total Tax',
            'os_total_tax_card' => 'Total Tax Card',
            'os_commission' => 'Commission',
            'os_supplier_amount' => 'Supplier Amount',
            'os_input_vat' => 'Input VAT',
            'os_service_fee' => 'Service Fee',
            'os_extra_earning' => 'Extra Earning',
            'os_payback_amt' => 'Payback Amt',
            'os_payback_acc_code' => 'Payback Acc Code',
            'os_cc_charges' => 'CC Charges',
            'os_discount' => 'Discount',
            'os_output_vat' => 'Output VAT',
            'os_selling_price' => 'Selling Price without VAT',
            'os_supplier_fee' => 'Supplier Fee',
            'os_supplier_inv_no' => 'Supplier Inv No',
            'os_supplier_inv_date' => 'Supplier Inv Date',
            'os_supplier_vat_no' => 'Supplier VAT No',
            'os_supplier_billing_name' => 'Supplier Name',
            'os_total_inv_amt' => 'Total Inv Amt',
            'os_total_vat' => 'Total VAT',
            'os_lpo_no' => 'LPO/TO Number',
            'os_voucher_no' => 'Voucher no',
            'os_country' => 'Country',
            'os_supplier_roe' => 'Supplier ROE',
            'os_customer_roe' => 'Customer ROE',
            'os_auto_invoice' => 'Auto Invoice',
        ];
    }

    $common = [
        'serial_no' => 'Serial No.',
        'booking_date' => 'Booking Date',
        'export_service_label' => 'Document/Service Type',
        'customer_type' => 'Customer Type',
        'customer_name' => 'Customer/Agency',
        'customer_phone' => 'Customer Phone',
        'customer_email' => 'Customer Email',
        'supplier_name' => 'Supplier',
        'buying_cost' => 'Buying Cost',
        'selling_cost' => 'Selling Cost',
        'profit' => 'Profit',
        'payment_method' => 'Payment Method',
        'assigned_user' => 'Assigned Agent',
        'remarks' => 'Remarks',
    ];

    $specific = [
        'flight' => [
            'passenger_name' => 'Passenger Name',
            'pnr' => 'PNR',
            'ticket_number' => 'Ticket Number',
            'flight_number' => 'Flight Number',
            'airline_name' => 'Airline',
            'from_city' => 'Origin',
            'to_city' => 'Destination',
            'departure_date' => 'Departure Date',
            'departure_time' => 'Departure Time',
            'arrival_date' => 'Arrival Date',
            'arrival_time' => 'Arrival Time',
        ],
        'hotel' => [
            'hotel_confirmation_no' => 'Booking/Voucher ID',
            'hotel_name' => 'Hotel Name',
            'hotel_country' => 'Country',
            'hotel_city' => 'City',
            'hotel_address' => 'Address',
            'hotel_check_in' => 'Check In',
            'hotel_check_out' => 'Check Out',
            'hotel_nights_count' => 'Nights',
            'hotel_rooms_count' => 'Rooms',
            'hotel_room_type' => 'Room Type',
            'hotel_meal_plan' => 'Meal Plan',
            'hotel_adults_count' => 'Adults',
            'hotel_children_count' => 'Children',
            'hotel_infants_count' => 'Infants',
            'hotel_guest_names' => 'Guest Names',
            'hotel_booking_details' => 'Booking Details',
        ],
        'visa' => [
            'visa_app_no' => 'Entry Permit Number',
            'visa_type' => 'Visa Type',
            'visa_country' => 'Destination Country',
            'visa_entry_type' => 'Entry Type',
            'visa_duration_days' => 'Duration',
            'visa_submission_date' => 'Issue Date',
            'visa_issue_place' => 'Issue Place',
            'visa_delivery_date' => 'Valid Until',
            'visa_uid_no' => 'UID Number',
            'visa_full_name' => 'Full Name',
            'visa_nationality' => 'Nationality',
            'visa_place_of_birth' => 'Place of Birth',
            'visa_date_of_birth' => 'Date of Birth',
            'visa_passport_type' => 'Passport Type',
            'visa_passport_no' => 'Passport Number',
            'visa_profession' => 'Profession',
            'adult_count' => 'Adult',
        ],
        'passport' => [
            'passport_number' => 'Passport Number', 'passport_type' => 'Passport Type',
            'passport_issuing_country' => 'Issuing Country', 'passport_country_code' => 'Country Code',
            'passport_full_name' => 'Full Name', 'passport_surname' => 'Surname',
            'passport_given_names' => 'Given Names', 'passport_nationality' => 'Nationality',
            'passport_gender' => 'Gender', 'passport_date_of_birth' => 'Date of Birth',
            'passport_place_of_birth' => 'Place of Birth', 'passport_date_of_issue' => 'Date of Issue',
            'passport_date_of_expiry' => 'Date of Expiry', 'passport_place_of_issue' => 'Place of Issue',
            'passport_authority' => 'Authority', 'passport_mrz_line1' => 'MRZ Line 1', 'passport_mrz_line2' => 'MRZ Line 2',
        ],
        'insurance' => [
            'insurance_policy_no' => 'Policy Number', 'insurance_provider' => 'Insurance Provider',
            'insurance_insured_name' => 'Insured Person', 'insurance_coverage_type' => 'Insurance Type/Plan',
            'insurance_passport_no' => 'Passport Number', 'insurance_destination' => 'Destination',
            'insurance_issue_date' => 'Policy Issue Date', 'insurance_start_date' => 'Coverage Start',
            'insurance_end_date' => 'Coverage End', 'insurance_days' => 'Number of Days',
            'insurance_sum_insured' => 'Sum Insured', 'insurance_premium_amount' => 'Premium Amount',
            'insurance_emergency_no' => 'Emergency Assistance', 'insurance_certificate_no' => 'Certificate Number',
            'insurance_coverage_details' => 'Coverage Details', 'insurance_remarks' => 'Insurance Remarks',
            'adult_count' => 'Adult',
        ],
        'package' => [
            'package_voucher_no' => 'Holiday/Voucher Number', 'package_name' => 'Holiday Name',
            'package_destinations' => 'Destination', 'package_country' => 'Country',
            'package_guest_names' => 'Passenger/Guest Names', 'package_start_date' => 'Travel Start',
            'package_end_date' => 'Travel End', 'package_days_count' => 'Days', 'package_nights_count' => 'Nights',
            'package_adults_count' => 'Adults', 'package_children_count' => 'Children', 'package_infants_count' => 'Infants',
            'package_accommodation' => 'Hotel/Accommodation', 'package_room_type' => 'Room Type',
            'package_meals' => 'Meal Plan', 'package_transportation' => 'Transportation',
            'package_pickup_details' => 'Pickup Details', 'package_dropoff_details' => 'Drop-off Details',
            'package_confirmation_no' => 'Confirmation Number', 'package_itinerary' => 'Itinerary',
            'package_inclusions' => 'Inclusions', 'package_exclusions' => 'Exclusions',
            'package_details' => 'Holiday Details', 'package_terms' => 'Terms and Conditions',
        ],
        'other' => [
            'other_service_name' => 'Service Name/Type',
            'other_reference_no' => 'Reference Number',
            'passenger_name' => 'Passenger/Customer Name',
            'other_country' => 'Country',
            'adult_count' => 'Adult',
            'other_city' => 'City',
            'other_from' => 'From',
            'other_to' => 'To',
            'other_service_date' => 'Service Date',
            'other_end_date' => 'End Date',
            'other_details' => 'Service Details',
        ],
    ];
    $specific['tour'] = $specific['package'];
    $specific['tour']['package_voucher_no'] = 'Tour Booking Reference';
    $specific['tour']['package_name'] = 'Tour Name';
    $specific['tour']['package_details'] = 'Tour Details';
    foreach (['transfer', 'cruise', 'car_rental', 'api_xml', 'white_label', 'corporate_travel'] as $genericService) {
        $specific[$genericService] = $specific['other'];
    }

    if ($service === 'all') {
        return array_merge($common, $specific['flight'], $specific['hotel'], $specific['visa'], $specific['passport'], $specific['insurance'], $specific['package'], $specific['other']);
    }

    return array_merge($common, $specific[$service]);
}

function booking_export_safe_text($value)
{
    $value = (string) ($value ?? '');
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);

    // Excel treats these prefixes as formulas even in data imported as text.
    if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
        $value = "'" . $value;
    }

    return $value;
}

function booking_export_column_name($number)
{
    $name = '';
    while ($number > 0) {
        $number--;
        $name = chr(65 + ($number % 26)) . $name;
        $number = intdiv($number, 26);
    }
    return $name;
}

function booking_export_xml_text($value)
{
    return htmlspecialchars(booking_export_safe_text($value), ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function booking_export_normalize_sector(array $booking)
{
    $raw = trim((string) ($booking['sector'] ?? ''));
    if ($raw === '') {
        $from = trim((string) ($booking['from_city'] ?? ''));
        $to = trim((string) ($booking['to_city'] ?? ''));
        if ($from !== '' && $to !== '') {
            $raw = $from . '/' . $to;
        } elseif ($from !== '' || $to !== '') {
            $raw = $from ?: $to;
        } else {
            $o_from = trim((string) ($booking['other_from'] ?? ''));
            $o_to = trim((string) ($booking['other_to'] ?? ''));
            if ($o_from !== '' && $o_to !== '') {
                $raw = $o_from . '/' . $o_to;
            } elseif (($booking['hotel_city'] ?? '') !== '') {
                $raw = trim((string) $booking['hotel_city']);
            } elseif (($booking['visa_country'] ?? '') !== '') {
                $raw = trim((string) $booking['visa_country']);
            }
        }
    }
    if ($raw === '') {
        return '';
    }
    $clean = preg_replace('/\s*(?:\bto\b|->|=>|[-–—>|,])\s*/i', '/', $raw);
    $clean = preg_replace('/\s+/', '/', trim((string) $clean));
    $clean = preg_replace('#/+#', '/', (string) $clean);
    return strtoupper(trim((string) $clean, '/'));
}

function booking_export_short_date($date_str)
{
    $v = trim((string) $date_str);
    if ($v === '' || $v === '0000-00-00') {
        return '';
    }
    $ts = strtotime($v);
    return $ts ? date('d-m-y', $ts) : '';
}

function booking_export_resolve_airline(array $booking)
{
    $raw = trim((string) ($booking['airline_name'] ?? ''));
    $ticket = trim((string) ($booking['ticket_number'] ?? ''));
    $flight = trim((string) ($booking['flight_number'] ?? ''));
    if ($raw !== '' && function_exists('td_normalize_saved_airline_name')) {
        $normalized = td_normalize_saved_airline_name($raw);
        if ($normalized !== '') {
            return $normalized;
        }
    }
    if (function_exists('td_infer_airline_from_code')) {
        if ($raw !== '') {
            $resolved = td_infer_airline_from_code($raw);
            if ($resolved !== '') {
                return $resolved;
            }
            return $raw;
        }
        $inferred = td_infer_airline_from_code($ticket, $flight);
        if ($inferred !== '') {
            return $inferred;
        }
    }
    return $raw;
}

function booking_export_resolve_class(array $booking)
{
    $c = trim((string) ($booking['flight_class'] ?? ''));
    if ($c === '') {
        return 'E';
    }
    if (preg_match('/^[A-Z]$/i', $c)) {
        return strtoupper($c);
    }
    if (stripos($c, 'business') !== false) return 'B';
    if (stripos($c, 'first') !== false) return 'F';
    if (stripos($c, 'premium') !== false) return 'W';
    return 'E';
}

function booking_export_prepare_bookings(array $bookings)
{
    $seen_counts = [];
    foreach ($bookings as $idx => $booking) {
        $raw_tkt = trim((string) ($booking['ticket_number'] ?? ''));
        $digits = preg_replace('/\D+/', '', $raw_tkt);
        if (strlen($digits) >= 10) {
            $base_tkt = substr($digits, -10);
        } elseif ($raw_tkt !== '') {
            $base_tkt = strtoupper(preg_replace('/\s+/', '', $raw_tkt));
        } else {
            $raw_pnr = trim((string) ($booking['pnr'] ?? ''));
            if ($raw_pnr !== '') {
                $base_tkt = strtoupper(preg_replace('/\s+/', '', $raw_pnr));
            } else {
                $base_tkt = function_exists('td_booking_reference') ? strtoupper(preg_replace('/\s+/', '', td_booking_reference($booking))) : '';
            }
        }

        if ($base_tkt !== '') {
            $key = strtoupper($base_tkt);
            if (!isset($seen_counts[$key])) {
                $seen_counts[$key] = 0;
                $final_tkt = $base_tkt;
            } else {
                $seen_counts[$key]++;
                $final_tkt = $base_tkt . '-' . $seen_counts[$key];
            }
        } else {
            $final_tkt = '';
        }

        $bookings[$idx]['_imp_ticket_number'] = $final_tkt;
    }
    return $bookings;
}

function booking_export_resolve_party_code($table, $name, $record_id = 0)
{
    static $cache = [];
    global $db;
    if (!isset($db) || !$db) {
        return '';
    }
    $cleanName = trim((string) $name);
    $rid = (int) $record_id;
    $role = strtolower(trim((string) ($_SESSION['user_role'] ?? '')));
    $uid = $role === 'staff' ? (int) ($_SESSION['client_user_id'] ?? 0) : (int) ($_SESSION['user_id'] ?? 0);
    $userFilter = ($role !== 'admin' && $uid > 0) ? " AND user_id = $uid " : '';

    $cacheKey = $table . '|' . $uid . '|' . $rid . '|' . strtolower($cleanName);
    if (array_key_exists($cacheKey, $cache)) {
        return $cache[$cacheKey];
    }

    $code = '';
    if ($table === 'customer_master' && $rid > 0) {
        $q = mysqli_prepare($db, "SELECT code FROM customer_master WHERE id = ? LIMIT 1");
        if ($q) {
            mysqli_stmt_bind_param($q, 'i', $rid);
            if (mysqli_stmt_execute($q)) {
                $res = mysqli_stmt_get_result($q);
                $row = $res ? mysqli_fetch_assoc($res) : null;
                $code = trim((string) ($row['code'] ?? ''));
            }
            mysqli_stmt_close($q);
        }
    }

    if ($code === '' && $cleanName !== '' && in_array($table, ['suppliers', 'customer_master', 'supplier_cards', 'banks', 'pos_accounts'], true)) {
        $q = mysqli_prepare($db, "SELECT code FROM `$table` WHERE LOWER(TRIM(name)) = LOWER(?) $userFilter ORDER BY id DESC LIMIT 1");
        if ($q) {
            mysqli_stmt_bind_param($q, 's', $cleanName);
            if (mysqli_stmt_execute($q)) {
                $res = mysqli_stmt_get_result($q);
                $row = $res ? mysqli_fetch_assoc($res) : null;
                $code = trim((string) ($row['code'] ?? ''));
            }
            mysqli_stmt_close($q);
        }
        // Fallback without user_id filter if admin exported a client's booking
        if ($code === '' && $userFilter !== '') {
            $q2 = mysqli_prepare($db, "SELECT code FROM `$table` WHERE LOWER(TRIM(name)) = LOWER(?) ORDER BY id DESC LIMIT 1");
            if ($q2) {
                mysqli_stmt_bind_param($q2, 's', $cleanName);
                if (mysqli_stmt_execute($q2)) {
                    $res = mysqli_stmt_get_result($q2);
                    $row = $res ? mysqli_fetch_assoc($res) : null;
                    $code = trim((string) ($row['code'] ?? ''));
                }
                mysqli_stmt_close($q2);
            }
        }
    }

    $cache[$cacheKey] = $code;
    return $code;
}

function booking_export_is_adnan(array $booking)
{
    $assignedUser = strtoupper(trim((string) ($booking['assigned_user'] ?? '')));
    $createdBy = strtoupper(trim((string) ($booking['created_by'] ?? '')));
    return ($assignedUser === 'ADNAN' || $createdBy === 'ADNAN');
}

function booking_export_is_aziziya(array $booking)
{
    $assignedUser = strtoupper(trim((string) ($booking['assigned_user'] ?? '')));
    $createdBy = strtoupper(trim((string) ($booking['created_by'] ?? '')));
    return ($assignedUser === 'AZIZIYA' || $createdBy === 'AZIZIYA');
}

function booking_export_resolve_gds(array $booking)
{
    if (booking_export_is_aziziya($booking)) {
        $supName = preg_replace('/\s+/', ' ', trim((string) ($booking['supplier_name'] ?? '')));
        if ($supName !== '' && preg_match('/^mannai\s+travels?$/i', $supName)) {
            return 'Galileo';
        }
    }
    return trim((string) ($booking['gds'] ?? '')) ?: 'Online';
}

function booking_export_resolve_customer(array $booking)
{
    $cust = trim((string) ($booking['customer_name'] ?? ''));
    $masterId = (int) ($booking['customer_master_id'] ?? 0);
    $isAdnanBooking = booking_export_is_adnan($booking);
    $isAziziyaBooking = booking_export_is_aziziya($booking);

    if ($isAdnanBooking) {
        $cpt = strtolower(trim((string) ($booking['customer_payment_type'] ?? '')));
        if ($cpt === 'cash') {
            return [
                'name' => '',
                'code' => '',
            ];
        }
        if ($cpt === 'pos' || $cpt === 'bank') {
            $advName = 'ADVANCE FROM CUSTOMERS';
            return [
                'name' => $advName,
                'code' => booking_export_resolve_party_code('customer_master', $advName, 0),
            ];
        }
    }

    if ($isAziziyaBooking) {
        $cpt = strtolower(trim((string) ($booking['customer_payment_type'] ?? '')));
        if ($cpt !== 'credit') {
            return [
                'name' => '',
                'code' => '',
            ];
        }
    }

    return [
        'name' => $cust,
        'code' => booking_export_resolve_party_code('customer_master', $cust, $masterId),
    ];
}

function booking_export_field_value(array $booking, $field)
{
    if (strpos($field, 'imp_') === 0) {
        $first_val = static function (array $row, array $keys) {
            foreach ($keys as $k) {
                if (!empty($row[$k]) && $row[$k] !== '0000-00-00') {
                    return (string) $row[$k];
                }
            }
            return '';
        };
        $issue_date = booking_export_short_date($first_val($booking, ['booking_date', 'created_at']));
        $travel_date = booking_export_short_date($first_val($booking, ['departure_date', 'hotel_check_in', 'insurance_start_date', 'other_service_date']));
        $return_date = booking_export_short_date($first_val($booking, ['arrival_date', 'hotel_check_out', 'insurance_end_date', 'other_end_date']));
        $buy = round((float) ($booking['buying_cost'] ?? 0), 2);
        $sell = round((float) ($booking['selling_cost'] ?? 0), 2);
        $is_refund = strcasecmp((string) ($booking['transaction_type'] ?? ''), 'Refund') === 0 || strcasecmp((string) ($booking['status'] ?? ''), 'Refund') === 0;
        $fee = round((float) ($booking['profit'] ?? ($is_refund ? ($buy - $sell) : ($sell - $buy))), 2);
        $pax = trim($first_val($booking, ['passenger_name', 'hotel_guest_names', 'visa_full_name', 'insurance_insured_name', 'customer_name']));
        $staff = trim($first_val($booking, ['assigned_user', 'created_by']));
        $resolvedCust = booking_export_resolve_customer($booking);
        $cust = $resolvedCust['name'];
        $custCode = $resolvedCust['code'];

        switch ($field) {
            case 'imp_ticket_number':
                return (string) ($booking['_imp_ticket_number'] ?? '');
            case 'imp_invoice_type':
                if (strcasecmp((string) ($booking['status'] ?? ''), 'Cancelled') === 0) return 'Void';
                if ($is_refund) return 'Refund';
                return 'Invoice';
            case 'imp_issue_date':
            case 'imp_reporting_date':
                return $issue_date;
            case 'imp_ticket_type':
                return 'ET';
            case 'imp_airline':
                return booking_export_resolve_airline($booking);
            case 'imp_supplier_code':
                return booking_export_resolve_party_code('suppliers', $booking['supplier_name'] ?? '');
            case 'imp_supplier_name':
                return trim((string) ($booking['supplier_name'] ?? ''));
            case 'imp_sector':
                return booking_export_normalize_sector($booking);
            case 'imp_staff_name':
                return $staff;
            case 'imp_cost_centre':
                return booking_export_is_adnan($booking) ? 'Default' : 'MAIN OFFICE';
            case 'imp_department':
                return 'Default';
            case 'imp_class':
                return booking_export_resolve_class($booking);
            case 'imp_gds':
                return booking_export_resolve_gds($booking);
            case 'imp_travel_date':
                return $travel_date;
            case 'imp_return_date':
                return $return_date;
            case 'imp_pax_name':
                return $pax;
            case 'imp_published_fare':
            case 'imp_market_fare':
                return $buy;
            case 'imp_service_fee':
                return $fee;
            case 'imp_tax':
                return 0;
            case 'imp_pnr_number':
                return strtoupper(trim((string) ($booking['pnr'] ?? '')));
            case 'imp_customer_code':
                return $custCode;
            case 'imp_customer_name':
                return $cust;
            case 'imp_corp_cc':
                $pm = trim((string) ($booking['payment_method'] ?? ''));
                if ($pm === '') return '';
                $scCode = booking_export_resolve_party_code('supplier_cards', $pm);
                return $scCode !== '' ? $scCode : $pm;
            case 'imp_lpo_number':
                return trim((string) ($booking['lpo_to_no'] ?? ''));
            case 'imp_remarks':
                return trim((string) ($booking['remarks'] ?? ''));
            default:
                return '';
        }
    }

    if (strpos($field, 'tkt2_') === 0 || strpos($field, 'hv2_') === 0 || strpos($field, 'hv_') === 0 || strpos($field, 'os_') === 0) {
        $first_val = static function (array $row, array $keys) {
            foreach ($keys as $k) {
                if (!empty($row[$k]) && $row[$k] !== '0000-00-00') {
                    return (string) $row[$k];
                }
            }
            return '';
        };
        $issue_date = booking_export_short_date($first_val($booking, ['booking_date', 'created_at']));
        $buy = round((float) ($booking['buying_cost'] ?? 0), 2);
        $sell = round((float) ($booking['selling_cost'] ?? 0), 2);
        $is_refund = strcasecmp((string) ($booking['transaction_type'] ?? ''), 'Refund') === 0 || strcasecmp((string) ($booking['status'] ?? ''), 'Refund') === 0;
        $is_void = strcasecmp((string) ($booking['status'] ?? ''), 'Cancelled') === 0;
        $fee = round((float) ($booking['profit'] ?? ($is_refund ? ($buy - $sell) : ($sell - $buy))), 2);
        $staff = trim($first_val($booking, ['assigned_user', 'created_by']));
        $cust = booking_export_resolve_customer($booking)['name'];
        $supName = trim((string) ($booking['supplier_name'] ?? ''));
        $supCode = booking_export_resolve_party_code('suppliers', $supName);
        $pm = trim((string) ($booking['payment_method'] ?? ''));
        $ccCode = $pm !== '' ? booking_export_resolve_party_code('supplier_cards', $pm) : '';
        $issueRefundLabel = $is_void ? 'Void' : ($is_refund ? 'Refund' : 'Issue');

        if (strpos($field, 'tkt2_') === 0) {
            $rawTkt = trim((string) ($booking['ticket_number'] ?? ''));
            $airlineNumCode = '';
            if (preg_match('/^(\d{3})[-\s]?\d{10}$/', $rawTkt, $am)) {
                $airlineNumCode = $am[1];
            }
            switch ($field) {
                case 'tkt2_ticket_no': return (string) ($booking['_imp_ticket_number'] ?? $rawTkt);
                case 'tkt2_transaction_type': return $issueRefundLabel;
                case 'tkt2_ticket_status': return trim((string) ($booking['status'] ?? '')) ?: 'Booked';
                case 'tkt2_pnr_number': return strtoupper(trim((string) ($booking['pnr'] ?? '')));
                case 'tkt2_pax': return trim($first_val($booking, ['passenger_name', 'customer_name']));
                case 'tkt2_pax_type': return trim((string) ($booking['pax_type'] ?? '')) ?: 'ADT';
                case 'tkt2_airline_numeric_code': return $airlineNumCode;
                case 'tkt2_ticket_type': return trim((string) ($booking['ticket_type'] ?? '')) ?: 'ET';
                case 'tkt2_issue_date': return booking_export_short_date($first_val($booking, ['issue_date', 'booking_date', 'created_at']));
                case 'tkt2_traveler_id': return trim((string) ($booking['traveler_id'] ?? ''));
                case 'tkt2_original_issue': return trim((string) ($booking['original_issue'] ?? ''));
                case 'tkt2_travel_date': return booking_export_short_date($first_val($booking, ['departure_date', 'travel_date']));
                case 'tkt2_return_date': return booking_export_short_date($first_val($booking, ['arrival_date', 'return_date']));
                case 'tkt2_travel_rbd': return trim((string) ($booking['travel_rbd'] ?? ''));
                case 'tkt2_travel_class': return booking_export_resolve_class($booking);
                case 'tkt2_return_rbd': return trim((string) ($booking['return_rbd'] ?? ''));
                case 'tkt2_return_class': return trim((string) ($booking['return_class'] ?? ''));
                case 'tkt2_sector': return booking_export_normalize_sector($booking);
                case 'tkt2_gds': return booking_export_resolve_gds($booking);
                case 'tkt2_booking_staff': return trim($first_val($booking, ['booking_staff', 'assigned_user', 'created_by']));
                case 'tkt2_ticketing_staff': return trim($first_val($booking, ['ticketing_staff', 'issuing_staff', 'assigned_user', 'created_by']));
                case 'tkt2_last_conjunction': return trim((string) ($booking['last_conj'] ?? ''));
                case 'tkt2_tour_code': return trim((string) ($booking['tour_code'] ?? ''));
                case 'tkt2_region': return trim((string) ($booking['region'] ?? ''));
                case 'tkt2_branch': return trim((string) ($booking['branch'] ?? '')) ?: (booking_export_is_adnan($booking) ? 'Default' : 'MAIN OFFICE');
                case 'tkt2_supplier': return $supName;
                case 'tkt2_corporate_card': return $ccCode !== '' ? $ccCode : $pm;
                case 'tkt2_pf':
                case 'tkt2_mf': return $buy;
                case 'tkt2_vat':
                case 'tkt2_tax': return 0;
                case 'tkt2_customer_account': return $cust;
                case 'tkt2_lpo': return trim((string) ($booking['lpo_to_no'] ?? ''));
                case 'tkt2_service_fee_customer_currency': return $fee;
                case 'tkt2_selling_price': return $sell;
                case 'tkt2_coupon_remarks': return trim($first_val($booking, ['coupon_remark', 'remarks']));
                case 'tkt2_supplier_debit_amount': return $is_refund ? $buy : '';
                case 'tkt2_supplier_credit_amount': return !$is_refund ? $buy : '';
                case 'tkt2_tour_file_no': return trim((string) ($booking['file_number'] ?? ''));
                default: return '';
            }
        }

        if (strpos($field, 'hv2_') === 0) {
            $checkInRaw = $first_val($booking, ['hotel_check_in', 'check_in']);
            $checkOutRaw = $first_val($booking, ['hotel_check_out', 'check_out']);
            $nights = (int) $first_val($booking, ['hotel_nights_count', 'no_of_nights']);
            if ($nights <= 0 && $checkInRaw !== '' && $checkOutRaw !== '') {
                $t1 = strtotime($checkInRaw);
                $t2 = strtotime($checkOutRaw);
                if ($t1 && $t2 && $t2 > $t1) {
                    $nights = max(1, (int) round(($t2 - $t1) / 86400));
                }
            }
            $rooms = (int) $first_val($booking, ['hotel_rooms_count', 'no_of_rooms']);
            $ratePerNight = (float) ($booking['rate_per_night'] ?? 0);
            if ($ratePerNight <= 0 && $buy > 0 && $nights > 0) {
                $ratePerNight = round($buy / ($nights * max(1, $rooms)), 2);
            } elseif ($ratePerNight > 0) {
                $ratePerNight = round($ratePerNight, 2);
            }

            switch ($field) {
                case 'hv2_voucher_no': return trim($first_val($booking, ['voucher_number', 'hotel_confirmation_no', 'hotel_conf_no', 'booking_ref', 'serial_no']));
                case 'hv2_voucher_status': return trim((string) ($booking['status'] ?? '')) ?: 'Booked';
                case 'hv2_transaction_type': return $issueRefundLabel;
                case 'hv2_issue_date': return booking_export_short_date($first_val($booking, ['issue_date', 'booking_date', 'created_at']));
                case 'hv2_hotel': return trim($first_val($booking, ['hotel_name', 'hotel']));
                case 'hv2_hotel_country': return trim($first_val($booking, ['hotel_country', 'country']));
                case 'hv2_city': return trim($first_val($booking, ['hotel_city', 'hotel_location', 'city']));
                case 'hv2_pnr_number': return strtoupper(trim((string) ($booking['pnr'] ?? '')));
                case 'hv2_origin_country': return trim($first_val($booking, ['origin_country', 'hotel_country', 'country']));
                case 'hv2_gds': return booking_export_resolve_gds($booking);
                case 'hv2_issuing_staff': return trim($first_val($booking, ['issuing_staff', 'assigned_user', 'created_by']));
                case 'hv2_booking_staff': return trim($first_val($booking, ['booking_staff', 'assigned_user', 'created_by']));
                case 'hv2_supplier_conf_no': return trim($first_val($booking, ['supplier_conf_no', 'hotel_confirmation_no', 'hotel_conf_no', 'booking_ref']));
                case 'hv2_hotel_conf_no': return trim($first_val($booking, ['hotel_confirmation_no', 'hotel_conf_no', 'voucher_number', 'booking_ref']));
                case 'hv2_room_type': return trim($first_val($booking, ['hotel_room_type', 'room_type']));
                case 'hv2_check_in': return booking_export_short_date($checkInRaw);
                case 'hv2_check_out': return booking_export_short_date($checkOutRaw);
                case 'hv2_branch': return trim((string) ($booking['branch'] ?? '')) ?: (booking_export_is_adnan($booking) ? 'Default' : 'MAIN OFFICE');
                case 'hv2_rate_per_night': return $ratePerNight > 0 ? $ratePerNight : '';
                case 'hv2_meals_plan': return trim($first_val($booking, ['hotel_meal_plan', 'meals_plan']));
                case 'hv2_no_of_adults': return (int) $first_val($booking, ['hotel_adults_count', 'no_of_adults', 'adult_count']) ?: '';
                case 'hv2_no_of_children': return (int) $first_val($booking, ['hotel_children_count', 'no_of_children']) ?: '';
                case 'hv2_no_of_rooms': return $rooms > 0 ? $rooms : '';
                case 'hv2_no_of_nights': return $nights > 0 ? $nights : '';
                case 'hv2_guests': return trim($first_val($booking, ['hotel_guest_names', 'guests', 'passenger_name', 'customer_name']));
                case 'hv2_booking_details': return trim($first_val($booking, ['hotel_booking_details', 'booking_details']));
                case 'hv2_additional_reference': return trim($first_val($booking, ['additional_ref', 'booking_ref']));
                case 'hv2_supplier': return $supName;
                case 'hv2_corporate_card': return $ccCode !== '' ? $ccCode : $pm;
                case 'hv2_pf':
                case 'hv2_mf': return $buy;
                case 'hv2_vat':
                case 'hv2_tax': return 0;
                case 'hv2_customer_account': return $cust;
                case 'hv2_lpo_number': return trim((string) ($booking['lpo_to_no'] ?? ''));
                case 'hv2_service_fee_customer_currency': return $fee;
                case 'hv2_selling_price': return $sell;
                case 'hv2_coupon_remarks': return trim($first_val($booking, ['coupon_remark', 'remarks']));
                case 'hv2_supplier_debit_amount': return $is_refund ? $buy : '';
                case 'hv2_supplier_credit_amount': return !$is_refund ? $buy : '';
                case 'hv2_tour_file_no': return trim((string) ($booking['file_number'] ?? ''));
                default: return '';
            }
        }

        if (strpos($field, 'hv_') === 0) {
            switch ($field) {
                case 'hv_issue_date': return $issue_date;
                case 'hv_cost_centre': return booking_export_is_adnan($booking) ? 'Default' : 'MAIN OFFICE';
                case 'hv_department': return 'Default';
                case 'hv_hotel': return trim((string) ($booking['hotel_name'] ?? ''));
                case 'hv_city': return trim($first_val($booking, ['hotel_city', 'hotel_location', 'city']));
                case 'hv_check_in': return booking_export_short_date($first_val($booking, ['hotel_check_in', 'check_in']));
                case 'hv_check_out': return booking_export_short_date($first_val($booking, ['hotel_check_out', 'check_out']));
                case 'hv_supplier_code': return $supCode;
                case 'hv_supplier_name': return $supName;
                case 'hv_corp_cc_code': return $ccCode;
                case 'hv_corp_cc_name': return $pm;
                case 'hv_staff_name':
                case 'hv_booking_staff_name': return $staff;
                case 'hv_guest_name': return trim($first_val($booking, ['hotel_guest_names', 'passenger_name', 'customer_name']));
                case 'hv_pax_mobile': return trim($first_val($booking, ['customer_phone', 'customer_mobile']));
                case 'hv_no_of_nights': return (int) ($booking['hotel_nights_count'] ?? 0) ?: '';
                case 'hv_no_of_rooms': return (int) ($booking['hotel_rooms_count'] ?? 0) ?: '';
                case 'hv_meals_plan': return trim((string) ($booking['hotel_meal_plan'] ?? ''));
                case 'hv_room_type': return trim((string) ($booking['hotel_room_type'] ?? ''));
                case 'hv_origin_country': return trim((string) ($booking['hotel_country'] ?? ''));
                case 'hv_remarks': return trim((string) ($booking['remarks'] ?? ''));
                case 'hv_booking_details': return trim((string) ($booking['hotel_booking_details'] ?? ''));
                case 'hv_supplier_conf_no':
                case 'hv_hotel_conf_no':
                case 'hv_voucher_no': return trim($first_val($booking, ['hotel_confirmation_no', 'voucher_number', 'booking_ref']));
                case 'hv_pnr': return strtoupper(trim((string) ($booking['pnr'] ?? '')));
                case 'hv_issue_refund': return $issueRefundLabel;
                case 'hv_customer': return $cust;
                case 'hv_no_of_adults': return (int) ($booking['hotel_adults_count'] ?? 0) ?: '';
                case 'hv_no_of_children': return (int) ($booking['hotel_children_count'] ?? 0) ?: '';
                case 'hv_no_of_infants': return (int) ($booking['hotel_infants_count'] ?? 0) ?: '';
                case 'hv_fare':
                case 'hv_supplier_amount': return $buy;
                case 'hv_total_tax': return 0;
                case 'hv_service_fee': return $fee;
                case 'hv_selling_price':
                case 'hv_total_inv_amt': return $sell;
                default: return '';
            }
        }

        switch ($field) {
            case 'os_issue_date': return $issue_date;
            case 'os_cost_centre': return booking_export_is_adnan($booking) ? 'Default' : 'MAIN OFFICE';
            case 'os_department': return 'Default';
            case 'os_service':
                $osName = trim((string) ($booking['other_service_name'] ?? ''));
                if ($osName !== '') return $osName;
                if (strcasecmp((string) ($booking['service_type'] ?? ''), 'Insurance') === 0
                    || strcasecmp((string) ($booking['document_type'] ?? ''), 'insurance') === 0
                    || booking_export_service_label($booking) === 'Insurance') {
                    return 'TRAVEL INSURANCE';
                }
                if (strcasecmp((string) ($booking['service_type'] ?? ''), 'Visa') === 0
                    || strcasecmp((string) ($booking['document_type'] ?? ''), 'visa') === 0
                    || booking_export_service_label($booking) === 'Visa') {
                    return 'VISA SERVICE';
                }
                return function_exists('td_booking_service_label')
                    ? td_booking_service_label($booking['service_type'] ?? '')
                    : booking_export_service_label($booking);
            case 'os_city': return trim($first_val($booking, ['other_city', 'hotel_city', 'city']));
            case 'os_from_date': return booking_export_short_date($first_val($booking, ['visa_submission_date', 'insurance_start_date', 'other_service_date', 'departure_date']));
            case 'os_to_date': return booking_export_short_date($first_val($booking, ['visa_delivery_date', 'insurance_end_date', 'other_end_date', 'arrival_date']));
            case 'os_supplier_code': return $supCode;
            case 'os_supplier_name': return $supName;
            case 'os_corp_cc_code': return $ccCode;
            case 'os_corp_cc_name': return $pm;
            case 'os_staff_name': return $staff;
            case 'os_pax_name': return trim($first_val($booking, ['passenger_name', 'visa_full_name', 'insurance_insured_name', 'customer_name']));
            case 'os_no_of_days': return (int) ($first_val($booking, ['insurance_days', 'visa_duration_days'])) ?: '';
            case 'os_adult':
                $ad = (int) ($booking['adult_count'] ?? 0);
                if ($ad <= 0) $ad = (int) ($first_val($booking, ['hotel_adults_count', 'package_adults_count']));
                return $ad > 0 ? $ad : '';
            case 'os_supplier_conf_no':
            case 'os_voucher_no': return trim($first_val($booking, ['visa_app_no', 'insurance_policy_no', 'other_reference_no', 'booking_ref', 'voucher_number']));
            case 'os_customer': return $cust;
            case 'os_lpo_no': return trim((string) ($booking['lpo_to_no'] ?? ''));
            case 'os_remarks': return trim((string) ($booking['remarks'] ?? ''));
            case 'os_particulars': return trim($first_val($booking, ['other_details', 'visa_type', 'insurance_coverage_type', 'insurance_coverage_details', 'remarks']));
            case 'os_issue_refund': return $issueRefundLabel;
            case 'os_fare':
            case 'os_supplier_amount': return $buy;
            case 'os_total_tax': return 0;
            case 'os_service_fee': return $fee;
            case 'os_selling_price':
            case 'os_total_inv_amt': return $sell;
            case 'os_country': return trim($first_val($booking, ['visa_country', 'insurance_destination', 'other_country']));
            default: return '';
        }
    }

    if ($field === 'td_service') {
        return function_exists('td_booking_service_label')
            ? td_booking_service_label($booking['service_type'] ?? '')
            : booking_export_service_label($booking);
    }
    if ($field === 'td_passenger') {
        $v = trim((string) ($booking['passenger_name'] ?? ''));
        return $v !== '' ? $v : '-';
    }
    if ($field === 'td_reference') {
        return function_exists('td_booking_reference') ? td_booking_reference($booking) : '';
    }
    if ($field === 'td_customer') {
        $v = booking_export_resolve_customer($booking)['name'];
        return $v !== '' ? $v : 'Walk-in';
    }
    if ($field === 'customer_name') {
        return booking_export_resolve_customer($booking)['name'];
    }
    if ($field === 'td_supplier') {
        $v = trim((string) ($booking['supplier_name'] ?? ''));
        return $v !== '' ? $v : '-';
    }
    if ($field === 'td_staff') {
        $v = trim((string) ($booking['assigned_user'] ?? ''));
        if ($v !== '') return $v;
        $c = trim((string) ($booking['created_by'] ?? ''));
        return $c !== '' ? $c : '-';
    }
    if ($field === 'td_status') {
        $v = trim((string) ($booking['status'] ?? ''));
        return $v !== '' ? $v : 'Pending';
    }

    $fallbacks = [
        'hotel_confirmation_no' => ['hotel_confirmation_no', 'hotel_conf_no', 'voucher_number', 'booking_ref'],
        'hotel_name' => ['hotel_name', 'hotel'],
        'hotel_country' => ['hotel_country', 'country'],
        'hotel_city' => ['hotel_city', 'hotel_location', 'city'],
        'hotel_check_in' => ['hotel_check_in', 'check_in'],
        'hotel_check_out' => ['hotel_check_out', 'check_out'],
        'hotel_nights_count' => ['hotel_nights_count', 'no_of_nights'],
        'hotel_rooms_count' => ['hotel_rooms_count', 'no_of_rooms'],
        'hotel_room_type' => ['hotel_room_type', 'room_type'],
        'hotel_meal_plan' => ['hotel_meal_plan', 'meals_plan'],
        'hotel_adults_count' => ['hotel_adults_count', 'no_of_adults'],
        'hotel_children_count' => ['hotel_children_count', 'no_of_children'],
        'hotel_infants_count' => ['hotel_infants_count', 'no_of_infants'],
        'hotel_guest_names' => ['hotel_guest_names', 'guests', 'passenger_name'],
        'hotel_booking_details' => ['hotel_booking_details', 'booking_details'],
        'visa_submission_date' => ['visa_submission_date', 'visa_valid_from'],
        'visa_delivery_date' => ['visa_delivery_date', 'visa_valid_to'],
        'visa_full_name' => ['visa_full_name', 'passenger_name'],
        'other_service_name' => ['other_service_name', 'other_service_type', 'service_type'],
        'other_reference_no' => ['other_reference_no', 'ref_no', 'booking_ref'],
        'other_service_date' => ['other_service_date', 'from_date'],
        'other_details' => ['other_details', 'remarks'],
    ];

    foreach ($fallbacks[$field] ?? [$field] as $candidate) {
        if (isset($booking[$candidate]) && $booking[$candidate] !== '') {
            return $booking[$candidate];
        }
    }
    return '';
}

function booking_export_build_sheet(array $columns, array $bookings)
{
    $bookings = booking_export_prepare_bookings($bookings);
    $numeric_fields = [
        'buying_cost', 'selling_cost', 'profit', 'insurance_days', 'insurance_sum_insured',
        'insurance_premium_amount', 'package_days_count', 'package_nights_count',
        'package_adults_count', 'package_children_count', 'package_infants_count',
        'imp_published_fare', 'imp_market_fare', 'imp_service_fee', 'imp_tax',
        'hv_fare', 'hv_supplier_amount', 'hv_total_tax', 'hv_service_fee', 'hv_selling_price', 'hv_total_inv_amt',
        'hv_no_of_nights', 'hv_no_of_rooms', 'hv_no_of_adults', 'hv_no_of_children', 'hv_no_of_infants',
        'hv2_rate_per_night', 'hv2_no_of_adults', 'hv2_no_of_children', 'hv2_no_of_rooms', 'hv2_no_of_nights',
        'hv2_pf', 'hv2_mf', 'hv2_vat', 'hv2_tax', 'hv2_service_fee_customer_currency', 'hv2_selling_price',
        'hv2_supplier_debit_amount', 'hv2_supplier_credit_amount',
        'tkt2_pf', 'tkt2_mf', 'tkt2_vat', 'tkt2_tax', 'tkt2_service_fee_customer_currency', 'tkt2_selling_price',
        'tkt2_supplier_debit_amount', 'tkt2_supplier_credit_amount',
        'hotel_adults_count', 'hotel_children_count', 'hotel_infants_count',
        'os_fare', 'os_supplier_amount', 'os_total_tax', 'os_service_fee', 'os_selling_price', 'os_total_inv_amt', 'os_no_of_days', 'os_adult', 'adult_count'
    ];
    $is_hv2 = isset($columns['hv2_voucher_no']) || isset($columns['tkt2_ticket_no']);
    $is_plain_import = isset($columns['imp_ticket_number']) || isset($columns['hv_issue_date']) || isset($columns['os_issue_date']) || $is_hv2;
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
    if ($is_plain_import) {
        $xml .= '<sheetViews><sheetView workbookViewId="0"/></sheetViews>';
    } else {
        $xml .= '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
    }
    $xml .= '<sheetFormatPr defaultRowHeight="15"/>';
    $xml .= '<cols>';
    foreach ($columns as $field => $heading) {
        $maxLength = mb_strlen($heading, 'UTF-8');
        foreach ($bookings as $booking) {
            $value = $field === 'export_service_label'
                ? booking_export_service_label($booking)
                : booking_export_field_value($booking, $field);
            $maxLength = max($maxLength, mb_strlen((string) $value, 'UTF-8'));
        }
        $width = max(12, min(40, $maxLength + 2));
        $index = array_search($field, array_keys($columns), true);
        $columnNumber = $index + 1;
        $xml .= '<col min="' . $columnNumber . '" max="' . $columnNumber . '" width="' . $width . '" customWidth="1"/>';
    }
    $xml .= '</cols><sheetData>';

    $xml .= $is_plain_import ? '<row r="1">' : '<row r="1" ht="24" customHeight="1">';
    $columnNumber = 1;
    foreach ($columns as $heading) {
        $cell = booking_export_column_name($columnNumber++) . '1';
        $styleAttr = $is_hv2 ? ' s="3"' : ($is_plain_import ? '' : ' s="1"');
        $xml .= '<c r="' . $cell . '" t="inlineStr"' . $styleAttr . '><is><t>' . booking_export_xml_text($heading) . '</t></is></c>';
    }
    $xml .= '</row>';

    $rowNumber = 2;
    foreach ($bookings as $booking) {
        $booking['export_service_label'] = booking_export_service_label($booking);
        $xml .= '<row r="' . $rowNumber . '">';
        $columnNumber = 1;
        foreach ($columns as $field => $heading) {
            $cell = booking_export_column_name($columnNumber++) . $rowNumber;
            $value = booking_export_field_value($booking, $field);
            if (in_array($field, $numeric_fields, true) && $value !== '' && $value !== null && is_numeric($value)) {
                $is_plain_cell = (strpos($field, 'imp_') === 0 || strpos($field, 'hv_') === 0 || strpos($field, 'hv2_') === 0 || strpos($field, 'tkt2_') === 0 || strpos($field, 'os_') === 0);
                $styleAttr = $is_plain_cell ? '' : ' s="2"';
                $xml .= '<c r="' . $cell . '"' . $styleAttr . '><v>' . (float) $value . '</v></c>';
            } else {
                $xml .= '<c r="' . $cell . '" t="inlineStr"><is><t xml:space="preserve">' . booking_export_xml_text($value) . '</t></is></c>';
            }
        }
        $xml .= '</row>';
        $rowNumber++;
    }

    $lastColumn = booking_export_column_name(count($columns));
    $lastRow = max(1, $rowNumber - 1);
    $xml .= $is_plain_import
        ? '</sheetData>'
        : '</sheetData><autoFilter ref="A1:' . $lastColumn . $lastRow . '"/>';
    $xml .= '</worksheet>';
    return $xml;
}

function booking_export_zip(array $files)
{
    $output = '';
    $central = '';
    $offset = 0;
    $count = 0;

    foreach ($files as $name => $contents) {
        $name = str_replace('\\', '/', $name);
        $crc = crc32($contents);
        $size = strlen($contents);
        $nameLength = strlen($name);
        $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 0, $crc, $size, $size, $nameLength, 0);
        $output .= $local . $name . $contents;

        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 0, $crc, $size, $size, $nameLength, 0, 0, 0, 0, 0, $offset) . $name;
        $offset += strlen($local) + $nameLength + $size;
        $count++;
    }

    $centralOffset = strlen($output);
    $output .= $central;
    $output .= pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), $centralOffset, 0);
    return $output;
}

function booking_export_xlsx(array $columns, array $bookings)
{
    $created = gmdate('Y-m-d\TH:i:s\Z');
    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/><Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>',
        'docProps/core.xml' => '<?xml version="1.0" encoding="UTF-8"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:creator>Travel CRM</dc:creator><cp:lastModifiedBy>Travel CRM</cp:lastModifiedBy><dcterms:created xsi:type="dcterms:W3CDTF">' . $created . '</dcterms:created></cp:coreProperties>',
        'docProps/app.xml' => '<?xml version="1.0" encoding="UTF-8"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>Travel CRM</Application></Properties>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Bookings" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0F2747"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FF4976D3"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="0" fontId="1" fillId="3" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs></styleSheet>',
        'xl/worksheets/sheet1.xml' => booking_export_build_sheet($columns, $bookings),
    ];

    return booking_export_zip($files);
}

function booking_export_csv(array $columns, array $bookings)
{
    $bookings = booking_export_prepare_bookings($bookings);
    $handle = fopen('php://temp', 'r+');
    fwrite($handle, "\xEF\xBB\xBF");

    $headers = [];
    foreach ($columns as $heading) {
        $headers[] = booking_export_safe_text($heading);
    }
    fputcsv($handle, $headers);

    foreach ($bookings as $booking) {
        $booking['export_service_label'] = booking_export_service_label($booking);
        $row = [];
        foreach ($columns as $field => $heading) {
            $value = booking_export_field_value($booking, $field);
            if ($value === null) {
                $value = '';
            }
            $row[] = is_numeric($value) ? $value : booking_export_safe_text($value);
        }
        fputcsv($handle, $row);
    }

    rewind($handle);
    $csv = stream_get_contents($handle);
    fclose($handle);
    return $csv !== false ? $csv : '';
}

function booking_export_xlsx_sheets(array $sheets)
{
    $created = gmdate('Y-m-d\TH:i:s\Z');
    $contentTypesOverrides = '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
        . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>';
    $wbSheetsXml = '';
    $wbRelsXml = '';
    $files = [
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>',
        'docProps/core.xml' => '<?xml version="1.0" encoding="UTF-8"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:creator>Travel CRM</dc:creator><cp:lastModifiedBy>Travel CRM</cp:lastModifiedBy><dcterms:created xsi:type="dcterms:W3CDTF">' . $created . '</dcterms:created></cp:coreProperties>',
        'docProps/app.xml' => '<?xml version="1.0" encoding="UTF-8"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>Travel CRM</Application></Properties>',
        'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0F2747"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FF4976D3"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="0" fontId="1" fillId="3" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs></styleSheet>',
    ];

    $idx = 0;
    foreach ($sheets as $sheetDef) {
        $idx++;
        $sheetName = substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', (string) ($sheetDef['name'] ?? ('Sheet' . $idx))), 0, 31);
        $rid = 'rId' . $idx;
        $sheetFile = 'xl/worksheets/sheet' . $idx . '.xml';
        $contentTypesOverrides .= '<Override PartName="/' . $sheetFile . '" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $wbSheetsXml .= '<sheet name="' . booking_export_xml_text($sheetName) . '" sheetId="' . $idx . '" r:id="' . $rid . '"/>';
        $wbRelsXml .= '<Relationship Id="' . $rid . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $idx . '.xml"/>';
        $files[$sheetFile] = booking_export_build_sheet($sheetDef['columns'], $sheetDef['bookings']);
    }

    $stylesRid = 'rId' . ($idx + 1);
    $wbRelsXml .= '<Relationship Id="' . $stylesRid . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
    $files['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>' . $contentTypesOverrides . '</Types>';
    $files['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $wbSheetsXml . '</sheets></workbook>';
    $files['xl/_rels/workbook.xml.rels'] = '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $wbRelsXml . '</Relationships>';

    return booking_export_zip($files);
}

function booking_export_classify_entry_format(array $booking)
{
    $svc = strtolower(trim((string) ($booking['service_type'] ?? '')));
    $doc = strtolower(trim((string) ($booking['document_type'] ?? '')));
    if (in_array($svc, ['hotel', 'hotels', 'hotel voucher'], true) || $doc === 'hotel') {
        return 'hotel_voucher';
    }
    if (in_array($svc, ['flight', 'flights', 'flight ticket', 'ticket'], true) || in_array($doc, ['ticket', 'flight', 'flight ticket'], true) || ($svc === '' && $doc === '')) {
        return 'entries';
    }
    return 'other_service';
}

function booking_export_send_entries_grouped(array $bookings, $baseFilename, $format = 'xlsx', array $groupColumnOverrides = [])
{
    $groups = [
        'entries' => ['name' => 'Ticket Format', 'file' => 'ticket_format', 'bookings' => []],
        'hotel_voucher' => ['name' => 'Hotel Voucher', 'file' => 'hotel_voucher', 'bookings' => []],
        'other_service' => ['name' => 'Other Service', 'file' => 'other_service', 'bookings' => []],
    ];
    foreach ($bookings as $b) {
        $key = booking_export_classify_entry_format($b);
        $groups[$key]['bookings'][] = $b;
    }

    $nonEmpty = [];
    foreach ($groups as $key => $g) {
        if (!empty($g['bookings'])) {
            $columnKey = $groupColumnOverrides[$key] ?? $key;
            $nonEmpty[$key] = [
                'key' => $key,
                'name' => $g['name'],
                'file' => $g['file'],
                'columns' => booking_export_columns($columnKey),
                'bookings' => $g['bookings'],
            ];
        }
    }
    if (empty($nonEmpty)) {
        $nonEmpty['entries'] = [
            'key' => 'entries',
            'name' => 'Ticket Format',
            'file' => 'ticket_format',
            'columns' => booking_export_columns('entries'),
            'bookings' => [],
        ];
    }

    if (!empty($_GET['list_groups'])) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['groups' => array_keys($nonEmpty)]);
        exit;
    }

    $fmt = strtolower(trim((string) $format)) === 'csv' ? 'csv' : 'xlsx';
    $dateSuffix = date('Y-m-d');
    $dynamicBase = count($nonEmpty) === 1
        ? reset($nonEmpty)['file'] . '_' . $dateSuffix
        : implode('_', array_map(fn($g) => $g['file'], $nonEmpty)) . '_' . $dateSuffix;

    $reqGroup = trim((string) ($_GET['group'] ?? ''));
    if ($reqGroup !== '' && isset($nonEmpty[$reqGroup])) {
        $only = $nonEmpty[$reqGroup];
        $filename = $only['file'] . '_' . $dateSuffix . '.' . $fmt;
        if ($fmt === 'csv') {
            $payload = booking_export_csv($only['columns'], $only['bookings']);
            $contentType = 'text/csv; charset=utf-8';
        } else {
            $payload = booking_export_xlsx_sheets([$only]);
            $contentType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        }
    } elseif ($fmt === 'csv') {
        if (count($nonEmpty) === 1) {
            $only = reset($nonEmpty);
            $filename = $only['file'] . '_' . $dateSuffix . '.csv';
            $payload = booking_export_csv($only['columns'], $only['bookings']);
            $contentType = 'text/csv; charset=utf-8';
        } else {
            $parts = [];
            foreach ($nonEmpty as $g) {
                $csvChunk = booking_export_csv($g['columns'], $g['bookings']);
                if (!empty($parts)) {
                    $csvChunk = preg_replace('/^\xEF\xBB\xBF/', '', $csvChunk);
                }
                $parts[] = rtrim($csvChunk, "\r\n");
            }
            $filename = $dynamicBase . '.csv';
            $payload = implode("\r\n\r\n", $parts) . "\r\n";
            $contentType = 'text/csv; charset=utf-8';
        }
    } else {
        $filename = $dynamicBase . '.xlsx';
        $payload = booking_export_xlsx_sheets(array_values($nonEmpty));
        $contentType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }

    header('Content-Type: ' . $contentType);
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($payload));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    echo $payload;
    exit;
}

function booking_export_send_response(array $columns, array $bookings, $baseFilename, $format = 'xlsx')
{
    $fmt = strtolower(trim((string) $format)) === 'csv' ? 'csv' : 'xlsx';
    if ($fmt === 'csv') {
        $filename = $baseFilename . '.csv';
        $payload = booking_export_csv($columns, $bookings);
        $contentType = 'text/csv; charset=utf-8';
    } else {
        $filename = $baseFilename . '.xlsx';
        $payload = booking_export_xlsx($columns, $bookings);
        $contentType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }

    header('Content-Type: ' . $contentType);
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($payload));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    echo $payload;
    exit;
}
