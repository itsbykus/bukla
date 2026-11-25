<?php

/*
 * WhatsApp booking assistant (Faz 10, Profesyonel). Drivers: fake (local, tests), claude (production).
 * ANTHROPIC_API_KEY comes from .env.
 */
return [
    'driver' => env('ASSISTANT_DRIVER', 'fake'),
    'model' => 'claude-opus-5-5',
    'effort' => 'low', // a chat: low effort holds quality here
    'max_tokens' => 4096,
    'max_tool_rounds' => 6,
    'daily_replies' => 40, // per customer phone; then the business takes over
    'tenant_daily_replies' => 300, // per business, across phones (spam or a busy day): the platform's cost ceiling
    'history' => 20, // messages of the last 24 hours sent back to the model
    'pause_hours' => 24, // after a hand-off the assistant stays quiet in that conversation
    'max_times' => 64, // free times listed per day (a long day in 15-minute steps)
];
