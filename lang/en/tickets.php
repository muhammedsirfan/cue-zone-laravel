<?php

declare(strict_types=1);

/*
 * What a shop's customer reads: the QR status page and the status messages.
 * Customers have no login, so these follow the customer's or shop's language.
 */
return [
    'status' => [
        'received' => 'Received',
        'diagnosed' => 'Diagnosed',
        'in_repair' => 'In repair',
        'ready' => 'Ready for pickup',
        'delivered' => 'Delivered',
        'on_hold' => 'On hold',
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
