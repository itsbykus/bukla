<?php

namespace App\Http\Controllers;

use App\WhatsApp\HandleWebhook;
use App\WhatsApp\WebhookSignature;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Meta's webhook (Faz 5): GET is the subscription check, POST carries signed events. */
final class WhatsAppWebhookController
{
    public function verify(Request $request): Response
    {
        // PHP turns "hub.mode" into "hub_mode" in the query array.
        $token = (string) config('whatsapp.webhook_verify_token');
        abort_unless($request->query('hub_mode') === 'subscribe' && $token !== ''
            && hash_equals($token, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    public function receive(Request $request, HandleWebhook $handle): Response
    {
        abort_unless(WebhookSignature::valid($request->getContent(), $request->header('X-Hub-Signature-256'), (string) config('whatsapp.app_secret')), 401);

        $handle->handle((array) json_decode($request->getContent(), true));

        return response('', 200);
    }
}
