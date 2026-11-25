<?php

// Platform billing ("My plan").
return [
    'title' => 'My plan',
    'choose' => 'Choose your plan',
    'invoice' => 'Billing details',
    'subscribe' => 'Go to payment',
    'changed' => 'Your plan changed.',
    'two_months_free' => '2 months free',
    'price_line' => ':monthly / month · :yearly / year',
    'cancel_note' => 'Your plan stays active until :date, then you move to the Starter plan. Your data isn\'t deleted.',
    'intervals' => [
        'monthly' => 'monthly',
        'yearly' => 'yearly',
    ],
    'interval_options' => [
        'monthly' => 'Pay monthly',
        'yearly' => 'Pay yearly',
    ],
    'fields' => [
        'plan' => 'Plan',
        'interval' => 'Billing period',
        'city' => 'City',
        'identity_number' => 'Turkish ID or tax number',
    ],
    'help' => [
        'identity_number' => 'For your invoice. You can leave it empty.',
    ],
    'validation' => [
        'identity_number' => 'Check the Turkish ID or tax number.',
    ],
    'status' => [
        'free' => 'You\'re on the :plan plan.',
        'active' => ':plan · :interval · renews on :date.',
        'past_due' => 'We couldn\'t collect your plan fee. If it isn\'t fixed within :days days, you move to the Starter plan. You can change your card.',
        'cancelled' => 'Your subscription was cancelled. Your plan stays active until :date.',
    ],
    'actions' => [
        'change_plan' => 'Change plan',
        'update_card' => 'Change card',
        'cancel' => 'Cancel subscription',
    ],
    'errors' => [
        'already_subscribed' => 'You already have a subscription. Use "Change plan" to switch plans.',
        'provider' => 'The payment system isn\'t responding right now: :message',
    ],
];
