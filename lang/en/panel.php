<?php

// Esnaf panel screens (Faz 6). Voice: "you", short.
return [
    'profile' => [
        'locale' => 'Panel language',
    ],
    'mfa' => [
        'payout_note' => 'To protect your payout details, set up two-factor authentication first.',
    ],
    'register' => [
        'terms' => 'I have read and accept the :terms and the :dpa. I have read the :notice.',
        'terms_required' => 'Accept the terms of use and the data processing agreement to continue.',
    ],
    'calendar' => [
        'title' => 'Calendar',
        'previous' => 'Previous day',
        'next' => 'Next day',
        'today' => 'Today',
        'pick_day' => 'Pick a day',
        'time_off' => 'Time off',
        'no_staff' => 'There\'s no staff calendar you can see.',
    ],
    'today' => [
        'title' => 'Today',
        'your_page' => 'Your page',
        'copy' => 'Copy the link',
        'copied' => 'Copied',
        'download_qr' => 'Download the QR code',
        'flow' => 'Today\'s schedule',
        'recent_sales' => 'Recent sales',
        'no_appointments' => 'No bookings today.',
        'no_sales' => 'No sales yet.',
        'manage' => 'Manage',
        'figures' => [
            'today' => 'Bookings today',
            'month' => 'Earned this month',
            'awaiting' => 'On its way to your account',
            'no_show' => 'No-show rate',
        ],
    ],
    'setup' => [
        'title' => 'Welcome, let\'s set up your page',
        'steps' => ['service' => 'Your first service', 'hours' => 'Your working hours'],
        'help' => [
            'service' => 'Enter the first service customers can book. You can add as many as you like later.',
            'hours' => 'On which days and at what times do you take bookings?',
            'live' => 'Your page is live. Share your link and put the QR code up in your shop.',
        ],
        'fields' => ['weekdays' => 'Days', 'opens' => 'Opens', 'closes' => 'Closes'],
        'next' => 'Continue',
        'back' => 'Back',
        'finish' => 'Go to the panel',
    ],
    'notifications' => [
        'new_appointment' => 'New booking',
        'new_sale' => 'New sale',
        'customer_wrote' => 'A customer wrote on WhatsApp',
        'view' => 'View',
        // Filament's bell already opens the notifications; these are about push on this device.
        'enable' => 'Turn on notifications on this device',
        'disable' => 'Turn off notifications on this device',
        'push' => [
            'enabled' => 'Notifications are on. New bookings and sales will come to this device.',
            'disabled' => 'Notifications are off on this device.',
            'denied' => 'Notification permission wasn\'t given. You can allow it in your browser settings.',
            'unsupported' => 'This browser doesn\'t support notifications. On an iPhone, first install the panel with "Add to Home Screen".',
            'failed' => 'Notifications couldn\'t be turned on. Try again in a moment.',
            'unknown_service' => 'This browser\'s notification service wasn\'t recognised.',
        ],
    ],
];
