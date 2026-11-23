<?php

namespace App\Notifications\Channels;

use App\Models\PushSubscription;
use App\Notifications\PanelNotification;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Sends a panel notification to every browser the user turned notifications on in.
 * A subscription the push service no longer knows (404/410) is deleted; any other failure
 * is logged and the remaining browsers still get theirs.
 */
final class WebPushChannel
{
    public function send(object $notifiable, PanelNotification $notification): void
    {
        $subscriptions = PushSubscription::query()->where('user_id', $notifiable->getKey())->orderBy('id')->get();
        if ($subscriptions->isEmpty()) {
            return;
        }

        $payload = json_encode($notification->toWebPush($notifiable), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $push = app(WebPush::class);

        foreach ($subscriptions as $subscription) {
            $report = $push->sendOneNotification(
                new Subscription($subscription->endpoint, $subscription->public_key, $subscription->auth_token, 'aes128gcm'),
                $payload,
            );

            if ($report->isSubscriptionExpired()) {
                $subscription->delete();
            } elseif (! $report->isSuccess()) {
                Log::warning('web push failed', ['subscription' => $subscription->id, 'reason' => $report->getReason()]);
            }
        }
    }
}
