<?php

namespace App\Filament\Esnaf\Resources\DataRequests;

use App\Customers\Privacy\AnonymizeCustomer;
use App\Customers\Privacy\CustomerHasOpenItems;
use App\Filament\Esnaf\Resources\DataRequests\Pages\ListDataRequests;
use App\Models\Customer;
use App\Models\DataRequest;
use App\Panel\Visibility;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * "KVKK talepleri" (spec §14): a customer's erasure request from Randevularım. The owner, as data
 * controller, erases (anonymizes) or rejects it with a reason within config('legal.request_days'). Owner only.
 */
class DataRequestResource extends Resource
{
    protected static ?string $model = DataRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('kvkk.panel.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('kvkk.panel.plural_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('kvkk.panel.plural_label');
    }

    public static function canAccess(): bool
    {
        return Visibility::isOwner();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $open = DataRequest::query()->where('status', 'open')->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('customer'))
            ->defaultSort('requested_at', 'desc')
            ->columns([
                TextColumn::make('customer.name')->label(__('kvkk.panel.customer')),
                TextColumn::make('requested_at')->label(__('kvkk.panel.requested_at'))->date('d.m.Y', fn () => Filament::getTenant()->timezone),
                TextColumn::make('due')->label(__('kvkk.panel.due'))
                    ->state(fn (DataRequest $record) => $record->dueAt()->setTimezone(Filament::getTenant()->timezone)->format('d.m.Y'))
                    ->color(fn (DataRequest $record) => $record->isOverdue() ? 'danger' : null),
                TextColumn::make('status')->label(__('kvkk.panel.status'))->badge()
                    ->formatStateUsing(fn (string $state) => __("kvkk.statuses.{$state}"))
                    ->color(fn (string $state) => match ($state) {
                        'open' => 'warning',
                        'done' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('reject_reason')->label(__('kvkk.panel.reason'))->placeholder('-')->wrap(),
            ])
            ->recordActions([
                Action::make('erase')->label(__('kvkk.panel.erase'))->color('danger')
                    ->requiresConfirmation()->modalDescription(__('kvkk.panel.erase_confirm'))
                    ->visible(fn (DataRequest $record) => $record->status === 'open')
                    ->action(fn (DataRequest $record) => self::erase($record)),
                Action::make('reject')->label(__('kvkk.panel.reject'))->color('gray')
                    ->visible(fn (DataRequest $record) => $record->status === 'open')
                    ->schema([Textarea::make('reason')->label(__('kvkk.panel.reason'))->required()->maxLength(500)])
                    ->action(fn (DataRequest $record, array $data) => $record->update([
                        'status' => 'rejected', 'reject_reason' => $data['reason'], 'resolved_at' => now(), 'resolved_by' => auth()->id(),
                    ])),
            ]);
    }

    /** Also used from the customer page ("Müşteriyi sil"). @return bool false when refused (the reasons are shown) */
    public static function erase(DataRequest|Customer $subject): bool
    {
        $customer = $subject instanceof DataRequest ? $subject->customer : $subject;
        try {
            app(AnonymizeCustomer::class)->handle($customer, auth()->user());
        } catch (CustomerHasOpenItems $e) {
            foreach ($e->reasons() as $reason) {
                Notification::make()->danger()->title(__("kvkk.open_items.{$reason}"))->send();
            }

            return false;
        }
        Notification::make()->success()->title(__('kvkk.panel.erased'))->send();

        return true;
    }

    public static function getPages(): array
    {
        return ['index' => ListDataRequests::route('/')];
    }
}
