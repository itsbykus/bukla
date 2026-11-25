<?php

namespace App\Panel;

use App\Enums\MembershipRole;
use App\Models\AiConversation;
use App\Models\Appointment;
use App\Models\DataRequest;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\CustomerWrote;
use App\Notifications\NewAppointment;
use App\Notifications\NewDataRequest;
use App\Notifications\NewSale;
use App\Notifications\PanelNotification;
use Closure;
use Illuminate\Support\Facades\Notification;

/**
 * Who hears about what in the panel (spec §12): a new booking goes to the owners and the
 * booked staff member's user, a sale to the owners. The signed-in user who did it hears nothing.
 */
final class PanelNotifier
{
    public static function appointmentConfirmed(Appointment $appointment): void
    {
        $staffUserId = $appointment->staffMember?->user_id;

        self::send($appointment->tenant_id, fn (User $user) => self::isOwner($user) || $user->id === $staffUserId,
            new NewAppointment($appointment->id, $appointment->tenant_id));
    }

    public static function sale(Order $order): void
    {
        self::send($order->tenant_id, self::isOwner(...), new NewSale($order->id, $order->tenant_id));
    }

    /** A KVKK erasure request: the owners decide, as data controller. */
    public static function dataRequested(DataRequest $request): void
    {
        self::send($request->tenant_id, self::isOwner(...), new NewDataRequest($request->id, $request->tenant_id));
    }

    /** A customer the booking assistant handed over (Faz 10): the owners answer on their own number. */
    public static function customerWrote(AiConversation $conversation, string $summary): void
    {
        self::send($conversation->tenant_id, self::isOwner(...), new CustomerWrote($conversation->id, $summary, $conversation->tenant_id));
    }

    private static function isOwner(User $user): bool
    {
        return $user->pivot->role === MembershipRole::Owner;
    }

    /** @param  Closure(User): bool  $recipient */
    private static function send(string $tenantId, Closure $recipient, PanelNotification $notification): void
    {
        $users = Tenant::query()->findOrFail($tenantId)->users()->get()
            ->filter($recipient)->reject(fn (User $user) => $user->id === auth()->id());

        Notification::send($users, $notification);
    }
}
