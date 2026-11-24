<?php

namespace App\Filament\Esnaf\Resources\Customers\Pages;

use App\Enums\OfferType;
use App\Filament\Esnaf\Resources\Customers\CustomerResource;
use App\Filament\Esnaf\Resources\DataRequests\DataRequestResource;
use App\Messaging\CustomerMessenger;
use App\Messaging\MessageKind;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\Tenant;
use App\Panel\Visibility;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditCustomer extends EditRecord
{
    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->sendPaymentLinkAction(),
            // KVKK (spec §14): the customer asked the esnaf directly. Same rules as a Randevularım request.
            Action::make('erase')->label(__('kvkk.panel.erase_customer'))->icon('heroicon-o-user-minus')->color('danger')
                ->visible(fn () => Visibility::isOwner())
                ->requiresConfirmation()->modalDescription(__('kvkk.panel.erase_confirm'))
                ->action(function (Customer $record) {
                    if (DataRequestResource::erase($record)) {
                        // The form still holds the old name and e-mail; a later "Kaydet" must not write them back.
                        $record->refresh();
                        $this->refreshFormData(['name', 'email', 'phone']);
                    }
                }),
            // Appointments keep their history: a record they reference cannot be deleted.
            DeleteAction::make()->hidden(fn (Customer $record): bool => $record->appointments()->exists()),
        ];
    }

    /** Spec §9 "ödeme linki (esnafın elle gönderdiği)": a package, membership or file the customer can pay by link. Owner only. */
    private function sendPaymentLinkAction(): Action
    {
        $options = fn () => Offer::query()->active()->where('type', '!=', OfferType::Service->value)->orderBy('name')->get()
            ->filter->isPurchasable()->pluck('name', 'id')->all();

        return Action::make('sendPaymentLink')->label(__('payment_link.send'))->icon('heroicon-o-link')
            ->visible(fn () => Visibility::isOwner())
            ->schema([
                Select::make('offer_id')->label(__('payment_link.offer'))->required()->options($options)->in(fn () => array_keys($options()))
                    ->helperText(__('payment_link.help', ['days' => config('payments.link_ttl_days')])),
            ])
            ->action(function (array $data, Customer $record) {
                /** @var Tenant $tenant */
                $tenant = Filament::getTenant();
                $offer = Offer::query()->findOrFail($data['offer_id']);
                CustomerMessenger::dispatch(MessageKind::PaymentLink, $record,
                    [(string) $record->name, $tenant->name, $offer->name, $record->paymentLinkUrl($tenant, $offer)]);
                Notification::make()->success()->title(__('payment_link.sent'))->send();
            });
    }
}
