<?php

declare(strict_types=1);

/*
 * The shared mail layout and the mails the foundation sends itself. The brand
 * name is `config('mail.brand.name')`, passed in as :app where a sentence
 * names it.
 */
return [
    'greeting' => 'Hello,',
    'sign_off' => 'Regards,',
    'button_fallback' => 'If the button does not work, copy this link into your browser:',
    'support' => 'Need help? Email :email.',
    'unsubscribe' => 'Unsubscribe from these emails',
    'sent_at' => 'Sent :date',
    'copyright' => '© :year :app. All rights reserved.',

    // The reason line in the footer: why this person got this mail.
    'reason' => [
        'account' => 'You received this email because of a request on your :app account.',
        'code' => 'You received this email because someone asked for a verification code to be sent to this address.',
        'campaign' => 'You received this email because you have an account with :app.',
    ],

    'code' => [
        'subject' => 'Your verification code',
        'preheader' => 'Your one-time verification code is inside.',
        'label' => 'Verification code',
        'intro' => 'Use this code to continue. It expires in :minutes minutes.',
        'warning' => 'Never share this code. Nobody from :app will ask you for it.',
        'not_you' => 'If you did not request this code, you can ignore this email.',
    ],

    'password_reset' => [
        'subject' => 'Reset your password',
        'intro' => 'We received a request to reset the password for your account.',
        'action' => 'Reset password',
        'expires' => 'This link expires in :count minutes.',
        'not_you' => 'If you did not request a password reset, you can ignore this email.',
    ],

    'export' => [
        'subject' => 'Your export is ready',
        'intro' => 'The export you asked for has been built and is ready to download.',
        'action' => 'View my exports',
        'expires' => 'The file is deleted after :days days.',
        'not_you' => 'If you did not ask for this export, tell an administrator.',
        'in_app' => 'Your export is ready to download for :days days.',
    ],

    'unsubscribe_page' => [
        'title' => 'Unsubscribe',
        'confirm' => 'Stop receiving :what?',
        'button' => 'Unsubscribe',
        'done' => 'You have been unsubscribed from :what.',
    ],

    'preview' => [
        'campaign_title' => 'Sample campaign',
        'campaign_body' => 'Sample campaign body, written in the editor.',
    ],
];
