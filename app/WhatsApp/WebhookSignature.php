<?php

namespace App\WhatsApp;

/** Meta signs webhook bodies: X-Hub-Signature-256 = "sha256=" + HMAC-SHA256(raw body, app secret). */
final class WebhookSignature
{
    public static function valid(string $rawBody, ?string $header, string $appSecret): bool
    {
        if ($header === null || $appSecret === '') {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $rawBody, $appSecret), $header);
    }
}
