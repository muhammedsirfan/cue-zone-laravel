<?php

declare(strict_types=1);

/*
 * What a shop's customer reads: the QR status page and the status messages.
 * Customers have no login, so these follow the customer's or shop's language.
 */
return [
    'status' => [
        'intake' => 'Received',
        'inspection' => 'Being inspected',
        'estimate' => 'Preparing estimate',
        'approval' => 'Waiting for your approval',
        'repair' => 'In repair',
        'testing' => 'Being tested',
        'handover' => 'Ready for pickup',
        'cancelled' => 'Cancelled',
    ],
    'status_page' => [
        'title' => 'Service status',
        'verify_title' => 'Confirm it is you',
        'verify_help' => 'Enter the phone number you gave the shop when you dropped off this device.',
        'phone' => 'Phone number',
        'submit' => 'Show status',
        'mismatch' => 'That number does not match our records for this device.',
        'too_many' => 'Too many attempts. Try again in :minutes minutes.',
        'no_visits' => 'There are no service visits for this device yet.',
        'ticket' => 'Ticket',
        'received_on' => 'Received on',
        'expected' => 'Expected ready',
        'estimate' => 'Estimated cost',
        'amount_due' => 'Amount',
        'problem' => 'Reported problem',
        'history' => 'Updates',
        'contact' => 'Questions? Call the shop',
        'notes' => 'Messages from the shop',
        'decision_title' => 'Do you want us to go ahead with the repair?',
        'approve' => 'Approve estimate',
        'decline' => 'Decline',
        'decline_reason' => 'Reason (optional)',
        'approved' => 'You approved this estimate. The shop will start the work.',
        'rejected' => 'You declined this estimate. The shop will contact you.',
        'decision_closed' => 'This estimate can no longer be answered here. Please call the shop.',
        'callback_title' => 'Want the shop to call you?',
        'callback_note' => 'Message (optional)',
        'callback_submit' => 'Ask for a call back',
        'callback_pending' => 'We have your call-back request. The shop will ring you soon.',
        'language' => 'العربية',
    ],
    'message' => [
        'diagnosed' => ':shop: your :device (ticket :number) has been checked. Estimated cost: :amount. Track it: :link',
        'ready' => ':shop: your :device (ticket :number) is ready for pickup. Amount: :amount. Track it: :link',
        'delivered' => ':shop: your :device (ticket :number) has been delivered. Thank you!',
        'cancelled' => ':shop: ticket :number for your :device was cancelled. Please contact us for details.',
        'subject' => ':shop: ticket :number is :status',
        'track' => 'Track your service',
    ],
];
