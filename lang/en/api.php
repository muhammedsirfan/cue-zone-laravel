<?php

declare(strict_types=1);

/*
 * Default messages of the `api/*` error codes, keyed by code. A client shows
 * `message` as is and keys its own logic on `code`. A project adds the keys of
 * its `ProjectApiError` cases here.
 */
return [
    'validation_failed' => 'The given data was invalid.',
    'unauthenticated' => 'Unauthenticated.',
    'forbidden' => 'This action is unauthorized.',
    'not_found' => 'Not found.',
    'method_not_allowed' => 'This method is not allowed.',
    'conflict' => 'The request conflicts with the current state.',
    'too_many_requests' => 'Too many requests. Please try again later.',
    'server_error' => 'Server error.',
    'http_error' => 'The request could not be completed.',
    'idempotency_conflict' => 'Idempotency key reused with a different request.',
    'idempotency_in_progress' => 'A request with this Idempotency-Key is still being processed.',
    'idempotency_key_required' => 'This request needs an Idempotency-Key header.',
    'method_override_not_allowed' => 'Method override is not allowed.',
    'otp_invalid' => 'The verification code is invalid.',
    'otp_expired' => 'The verification code has expired. Request a new one.',
    'otp_locked' => 'Too many wrong codes. Request a new code.',
    'otp_resend_too_soon' => 'Please wait before requesting another code.',
    'otp_send_limit' => 'Too many codes requested. Please try again later.',
    'otp_destination_not_allowed' => 'Codes cannot be sent to this destination.',
    'captcha_required' => 'Complete the verification to continue.',
    'maintenance' => 'The app is down for maintenance. Please try again soon.',
    'deletion_blocked' => 'Your account cannot be deleted right now.',
    'sms_opt_out' => 'To stop these messages, turn off marketing texts in the app settings.',
    'sms_daily_cap_exceeded' => 'This campaign would use more SMS segments than the daily cap allows.',
    'sms_daily_cap_reached' => 'The daily SMS cap was reached, so sending stopped. The remaining recipients were not texted.',
];
