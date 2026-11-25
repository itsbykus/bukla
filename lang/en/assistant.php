<?php

// WhatsApp booking assistant (Faz 10). Voice: "you", short.
return [
    'title' => 'AI booking',
    'fields' => [
        'enabled' => 'Let AI answer customers who write to my WhatsApp number',
    ],
    'help' => [
        'toggle' => 'When a customer writes "are you free tomorrow at 3?" to your number, the AI tells them the free times and, once they confirm, books pay-at-venue services by itself. For paid services it sends your page link. Whatever it can\'t do, it hands over to you with a panel notice.',
    ],
    'fallback' => 'I passed this on to the business; they will get back to you soon.',
    'text_only' => 'I can only read written messages for now. Could you type what you need?',
    'reasons' => [
        'daily_limit' => "Today's AI reply limit was reached.",
        'assistant_stopped' => "The AI couldn't help with this.",
    ],
];
