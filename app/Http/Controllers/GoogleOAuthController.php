<?php

namespace App\Http\Controllers;

use App\Filament\Esnaf\Pages\GoogleCalendarSettings;
use App\Google\GoogleCalendar;
use App\Google\GoogleError;
use App\Models\GoogleConnection;
use App\Models\StaffMember;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Connects the signed-in user's own Google account to the staff member linked to them (spec §8).
 * The state is a one-time random value kept in the session with the tenant and staff member.
 */
final class GoogleOAuthController
{
    public function __construct(
        private readonly GoogleCalendar $calendar,
        private readonly CurrentTenant $current,
    ) {}

    public function connect(Request $request): RedirectResponse
    {
        $tenant = Tenant::query()->where('slug', (string) $request->query('tenant'))->first();
        abort_unless($tenant !== null && $request->user()->canAccessTenant($tenant), 403);

        $staffId = $this->staffIdFor($tenant, $request->user()->id);
        abort_if($staffId === null, 403);

        $state = Str::random(40);
        $request->session()->put('google_oauth', ['state' => $state, 'tenant_id' => $tenant->id, 'staff_member_id' => $staffId]);

        return redirect()->away($this->calendar->authUrl($state));
    }

    public function callback(Request $request): RedirectResponse
    {
        $saved = $request->session()->pull('google_oauth');
        $state = $request->query('state');
        abort_unless(is_array($saved) && is_string($state) && hash_equals($saved['state'], $state), 403);

        $tenant = Tenant::query()->findOrFail($saved['tenant_id']);
        abort_unless($request->user()->canAccessTenant($tenant) && $this->staffIdFor($tenant, $request->user()->id) === $saved['staff_member_id'], 403);
        $back = GoogleCalendarSettings::getUrl(panel: 'esnaf', tenant: $tenant);

        if (! is_string($request->query('code'))) {
            return redirect($back); // the user said no on Google's page
        }

        try {
            $tokens = $this->calendar->exchangeCode($request->query('code'));
        } catch (GoogleError $e) {
            report($e);
            Notification::make()->danger()->title(__('google.errors.connect'))->send();

            return redirect($back);
        }

        $this->current->run($tenant, fn () => GoogleConnection::query()->updateOrCreate(
            ['staff_member_id' => $saved['staff_member_id']],
            ['google_email' => $tokens['email'], 'refresh_token' => $tokens['refresh_token'], 'status' => 'connected', 'last_error' => null],
        ));
        Notification::make()->success()->title(__('google.connected'))->send();

        return redirect($back);
    }

    private function staffIdFor(Tenant $tenant, int $userId): ?int
    {
        return $this->current->run($tenant, fn () => StaffMember::query()->where('user_id', $userId)->value('id'));
    }
}
