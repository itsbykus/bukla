<?php

namespace App\Http\Controllers;

use App\Auth\Impersonation;
use App\Models\PushSubscription;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Panel → "Bildirimleri aç / kapat": the signed-in user's browser push subscription. */
final class PushSubscriptionController
{
    /**
     * The browsers' push services. We POST to whatever endpoint is stored, so any other host
     * (an internal address, say) is refused.
     */
    private const PUSH_HOSTS = ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com'];

    private const PUSH_HOST_SUFFIXES = ['.push.apple.com', '.notify.windows.com'];

    public function store(Request $request): Response
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1000', 'url:https', function (string $attribute, string $value, \Closure $fail) {
                if (! self::isPushService($value)) {
                    $fail(__('panel.notifications.push.unknown_service'));
                }
            }],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);

        // A superadmin viewing the panel as the owner must not get the owner's notifications.
        if (Impersonation::active()) {
            return response()->noContent();
        }

        // One row per browser: signing in as someone else on it moves the subscription to them.
        PushSubscription::query()->updateOrCreate(['endpoint' => $data['endpoint']], [
            'user_id' => $request->user()->id, 'public_key' => $data['keys']['p256dh'], 'auth_token' => $data['keys']['auth'],
        ]);

        return response()->noContent();
    }

    public static function isPushService(string $endpoint): bool
    {
        $host = strtolower((string) parse_url($endpoint, PHP_URL_HOST));

        return in_array($host, self::PUSH_HOSTS, true)
            || collect(self::PUSH_HOST_SUFFIXES)->contains(fn (string $suffix) => str_ends_with($host, $suffix));
    }

    public function destroy(Request $request): Response
    {
        $endpoint = $request->validate(['endpoint' => ['required', 'string', 'max:1000']])['endpoint'];
        PushSubscription::query()->where('user_id', $request->user()->id)->where('endpoint', $endpoint)->delete();

        return response()->noContent();
    }
}
