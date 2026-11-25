<?php

namespace App\Http\Controllers;

use App\Filament\Esnaf\Pages\InvoiceSettings;
use App\Invoicing\InvoiceError;
use App\Invoicing\InvoiceProvider;
use App\Models\InvoiceConnection;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Connects the owner's Paraşüt company for e-arşiv invoices (Faz 10). State and the PKCE verifier stay
 * in the session with the tenant and user that started it; the callback must match both.
 */
final class ParasutOAuthController
{
    public function __construct(
        private readonly InvoiceProvider $provider,
        private readonly CurrentTenant $current,
    ) {}

    public function connect(Request $request): RedirectResponse
    {
        $tenant = Tenant::query()->where('slug', (string) $request->query('tenant'))->first();
        abort_unless($tenant !== null && $this->isOwner($request, $tenant), 403);

        $state = Str::random(40);
        $verifier = Str::random(64);
        $request->session()->put('parasut_oauth', ['state' => $state, 'verifier' => $verifier, 'tenant_id' => $tenant->id, 'user_id' => $request->user()->id]);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return redirect()->away($this->provider->authUrl($state, $challenge));
    }

    public function callback(Request $request): RedirectResponse
    {
        $saved = $request->session()->pull('parasut_oauth');
        $state = $request->query('state');
        abort_unless(is_array($saved) && is_string($state) && hash_equals($saved['state'], $state) && $saved['user_id'] === $request->user()->id, 403);

        $tenant = Tenant::query()->findOrFail($saved['tenant_id']);
        abort_unless($this->isOwner($request, $tenant), 403);
        $back = InvoiceSettings::getUrl(panel: 'esnaf', tenant: $tenant);

        if (! is_string($request->query('code'))) {
            return redirect($back); // the user said no on Paraşüt's page
        }

        try {
            $tokens = $this->provider->exchangeCode($request->query('code'), $saved['verifier']);
            $company = $this->provider->companies($tokens->accessToken)[0] ?? null;
        } catch (InvoiceError $e) {
            report($e);
            $company = null;
        }
        if ($company === null) {
            Notification::make()->danger()->title(__('invoicing.errors.connect'))->send();

            return redirect($back);
        }

        $this->current->run($tenant, fn () => InvoiceConnection::query()->updateOrCreate([], [
            'provider' => 'parasut', 'company_id' => $company['id'], 'company_name' => $company['name'],
            'access_token' => $tokens->accessToken, 'refresh_token' => $tokens->refreshToken, 'token_expires_at' => $tokens->expiresAt,
            'status' => 'connected', 'last_error' => null, 'connected_at' => now(),
        ]));
        Notification::make()->success()->title(__('invoicing.connected'))->send();

        return redirect($back);
    }

    /** The same gate as the panel (an active business) plus ownership. */
    private function isOwner(Request $request, Tenant $tenant): bool
    {
        return $request->user()->canAccessTenant($tenant) && $request->user()->isOwnerOf($tenant);
    }
}
