<?php

namespace App\Notifications;

use App\Models\Tenant;
use App\Notifications\Channels\WebPushChannel;
use App\Tenancy\CurrentTenant;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Arr;

/**
 * An esnaf panel notification: the bell (database) and, when VAPID keys are set, Web Push.
 * Carries ids only and reads its text inside the tenant (spec §12).
 */
abstract class PanelNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly string $tenantId) {}

    /**
     * customer_id: set when the text names a customer, so erasing that customer also removes it (spec §14).
     *
     * @return array{title: string, body: string, url: string, customer_id?: int}
     */
    abstract protected function content(Tenant $tenant): array;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return filled(config('services.webpush.public_key')) ? ['database', WebPushChannel::class] : ['database'];
    }

    /** @return array{title: string, body: string, url: string} */
    public function toWebPush(object $notifiable): array
    {
        return Arr::only($this->tenantContent(), ['title', 'body', 'url']);
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $content = $this->tenantContent();

        return FilamentNotification::make()->title($content['title'])->body($content['body'])
            ->actions([Action::make('view')->label(__('panel.notifications.view'))->url($content['url'])->markAsRead()])
            ->getDatabaseMessage()
            + ['tenant_id' => $this->tenantId] // the bell shows one business at a time
            + Arr::only($content, ['customer_id']);
    }

    /** @return array{title: string, body: string, url: string, customer_id?: int} */
    private function tenantContent(): array
    {
        $tenant = Tenant::query()->findOrFail($this->tenantId);

        return app(CurrentTenant::class)->run($tenant, fn () => $this->content($tenant));
    }
}
