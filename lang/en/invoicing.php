<?php

// E-arşiv invoices in the tenant's name (Faz 10). Voice: "you", short.
return [
    'title' => 'e-Archive invoices',
    'connect' => 'Connect your Paraşüt account',
    'reconnect' => 'Connect again',
    'disconnect' => 'Remove the connection',
    'disconnect_help' => 'New orders get no invoice. Invoices already issued stay in Paraşüt.',
    'connected' => 'Your Paraşüt account is connected.',
    'saved' => 'Your invoice settings were saved.',
    'status' => [
        'none' => 'Connect your Paraşüt account and every order paid through Bukla gets an e-archive invoice in your name. Your Paraşüt subscription and e-archive registration must be active.',
        'connected' => 'Paraşüt connected: :company. Paid orders get an e-archive invoice.',
        'disconnected' => 'Your Paraşüt connection broke. No invoices are issued; connect again.',
    ],
    'fields' => [
        'vat_rate' => 'VAT rate',
        'auto_issue' => 'Invoice paid orders automatically',
    ],
    'help' => [
        'vat_rate' => 'Your prices are treated as VAT included. The invoice splits them into the amount before VAT and the VAT at this rate.',
        'auto_issue' => 'Turn it off to issue invoices one by one from Earnings.',
    ],
    'column' => 'Invoice',
    'queued' => 'The invoice is being issued. It shows up here within a few minutes.',
    'refund_note' => 'The order was refunded: cancel its e-archive in Paraşüt or issue a refund invoice.',
    'states' => [
        'none' => 'Not issued',
        'issuing' => 'Issuing',
        'issued' => 'Issued',
        'failed' => 'Failed',
    ],
    'actions' => [
        'issue' => 'Issue invoice',
        'retry' => 'Try again',
        'open' => 'Open invoice',
    ],
    'errors' => [
        'pdf' => "The invoice PDF isn't ready yet. Try again in a moment.",
        'connect' => 'Paraşüt couldn\'t connect. Make sure your account has an active company, then try again.',
    ],
];
