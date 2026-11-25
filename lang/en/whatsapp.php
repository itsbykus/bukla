<?php

// WhatsApp templates (Meta approves these texts) and the e-mail fallback. Voice: "you", short.
// Same shape as the Turkish ones: no variable at the very start or end, never two side by side.
return [
    'templates' => [
        'confirmation' => "Hi {{1}}, your booking with {{2}} is confirmed.\n{{3}} · {{4}}\nManage your booking here: {{5}}",
        'reminder' => "Hi {{1}}, a reminder of your booking with {{2}}.\n{{3}} · {{4}}\nCan't make it? Cancel or reschedule here: {{5}}",
        'rescheduled' => "Hi {{1}}, the time of your booking with {{2}} has changed.\n{{3}} · new time: {{4}}\nYour booking: {{5}}",
        'cancelled' => "Hi {{1}}, your booking with {{2}} was cancelled.\n{{3}} · {{4}}",
        'digital' => 'Hi {{1}}, {{2}} has your {{3}} ready. Your download link: {{4}}',
        'payment_link' => 'Hi {{1}}, {{2}} sent you a payment link for {{3}}: {{4}}',
        'membership_renewal' => 'Hi {{1}}, your {{2}} membership ends on {{3}}. To renew: {{4}}',
        'package_balance' => 'Hi {{1}}, your {{2}} package has {{3}} sessions left. Last day: {{4}}.',
        'otp' => '{{1}} is your verification code.',
    ],
    'subjects' => [
        'confirmation' => 'Your booking is confirmed',
        'reminder' => 'Booking reminder',
        'rescheduled' => 'Your booking time has changed',
        'cancelled' => 'Your booking was cancelled',
        'digital' => 'Your file is ready',
        'payment_link' => 'Your payment link',
        'membership_renewal' => 'Renew your membership',
        'package_balance' => 'Your package balance',
    ],
    // Example values for the panel preview, in template parameter order.
    'samples' => [
        'confirmation' => ['Emma', 'Kadir Barber', 'Haircut', 'Wednesday 25 November 14:00', 'bukla.app/…'],
        'reminder' => ['Emma', 'Kadir Barber', 'Haircut', 'Wednesday 25 November 14:00', 'bukla.app/…'],
        'rescheduled' => ['Emma', 'Kadir Barber', 'Haircut', 'Thursday 26 November 15:00', 'bukla.app/…'],
        'cancelled' => ['Emma', 'Kadir Barber', 'Haircut', 'Wednesday 25 November 14:00'],
        'digital' => ['Emma', 'Kadir Barber', 'Nutrition Guide', 'bukla.app/indir/…'],
        'payment_link' => ['Emma', 'Kadir Barber', '4-Session Package', 'bukla.app/kadirberber/ode/…'],
        'membership_renewal' => ['Emma', 'Unlimited monthly haircuts', '10 February', 'bukla.app/kadirberber/ode/…'],
        'package_balance' => ['Emma', '4-Session Package', '3', '4 April 2027'],
    ],
    'title' => 'WhatsApp',
    'connected' => 'Your WhatsApp number is connected. Your message templates were sent to Meta for approval.',
    'saved' => 'Your reminder times were saved.',
    'disconnect_confirm' => 'Notifications stop going out from your number. You can connect it again any time.',
    'status' => [
        'connected' => 'Connected: :phone. Notifications go out from your number.',
        'not_connected' => 'Your WhatsApp number isn\'t connected.',
        'broken' => 'Your WhatsApp connection broke (:reason).',
    ],
    'rule' => [
        'platform' => 'Until you connect, notifications go out from Bukla\'s number (this month :count/:limit).',
        'email' => 'Until you connect, notifications go to customers by e-mail.',
    ],
    'sections' => [
        'templates' => 'Messages',
        'reminders' => 'Reminders',
    ],
    'fields' => [
        'reminder_first' => 'First reminder',
        'reminder_second' => 'Second reminder',
    ],
    'help' => [
        'reminders' => 'How many hours before the booking? Leave it empty and that reminder isn\'t sent.',
        'connect' => 'Pick your business number in the Facebook window. If you use the WhatsApp Business app, it keeps working.',
    ],
    'actions' => [
        'connect' => 'Connect WhatsApp',
        'connect_fake' => 'Set up a test connection',
        'disconnect' => 'Remove the connection',
    ],
    'template_status' => [
        'APPROVED' => 'Approved',
        'PENDING' => 'Meta is reviewing',
        'REJECTED' => 'Rejected',
        'PAUSED' => 'Paused',
        'DISABLED' => 'Disabled',
        'none' => 'Created once you connect',
    ],
    'banner' => 'Your WhatsApp connection broke.',
    'banner_link' => 'Reconnect →',
    'admin' => [
        'column' => 'WhatsApp',
        'connected' => 'Connected',
        'disconnected' => 'Broken',
        'none' => 'None',
        'broken_filter' => 'Broken connections',
    ],
    'errors' => [
        'connect' => 'WhatsApp couldn\'t connect. Make sure you picked the right business account and number in the Facebook window, then try again.',
    ],
];
