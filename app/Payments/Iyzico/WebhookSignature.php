<?php

namespace App\Payments\Iyzico;

/**
 * X-IYZ-SIGNATURE-V3 (docs.iyzico.com, webhook): hex HMAC-SHA256 keyed with the secret key.
 * iyzico sends it only when signatures are enabled for the merchant.
 */
final class WebhookSignature
{
    /** Hosted payment page (checkout form) notifications. */
    public static function verifyHpp(array $p, string $secret, string $header): bool
    {
        $data = $secret.($p['iyziEventType'] ?? '').($p['iyziPaymentId'] ?? '').($p['token'] ?? '')
            .($p['paymentConversationId'] ?? '').($p['status'] ?? '');

        return hash_equals(hash_hmac('sha256', $data, $secret), strtolower($header));
    }

    /** Subscription order notifications. */
    public static function verifySubscription(array $p, string $merchantId, string $secret, string $header): bool
    {
        $data = $merchantId.$secret.($p['iyziEventType'] ?? '').($p['subscriptionReferenceCode'] ?? '')
            .($p['orderReferenceCode'] ?? '').($p['customerReferenceCode'] ?? '');

        return hash_equals(hash_hmac('sha256', $data, $secret), strtolower($header));
    }
}
