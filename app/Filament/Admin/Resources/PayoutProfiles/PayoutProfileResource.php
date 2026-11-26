<?php

namespace App\Filament\Admin\Resources\PayoutProfiles;

use App\Enums\PayoutProfileStatus;
use App\Enums\SubMerchantType;
use App\Filament\Admin\Resources\PayoutProfiles\Pages\ListPayoutProfiles;
use App\Models\PayoutProfile;
use App\Tenancy\TenantScope;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Satıcı onayları" (spec §12): every tenant's sub-merchant status, read only.
 * Encrypted identity and bank fields are never listed. The admin panel bypasses RLS.
 */
class PayoutProfileResource extends Resource
{
    protected static ?string $model = PayoutProfile::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('payouts.admin.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('payouts.admin.plural_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope(TenantScope::class)->with('tenant:id,name,slug');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('tenant.name')->label(__('payouts.admin.tenant'))->searchable(),
                TextColumn::make('type')->label(__('payouts.admin.type'))
                    ->formatStateUsing(fn (SubMerchantType $state) => __("payouts.types.{$state->value}")),
                TextColumn::make('status')->label(__('payouts.admin.status'))->badge()
                    ->formatStateUsing(fn (PayoutProfileStatus $state) => __("payouts.admin.statuses.{$state->value}"))
                    ->color(fn (PayoutProfileStatus $state) => match ($state) {
                        PayoutProfileStatus::Active => 'success',
                        PayoutProfileStatus::Rejected => 'danger',
                        PayoutProfileStatus::Draft => 'gray',
                    }),
                TextColumn::make('rejection_reason')->label(__('payouts.admin.reason'))->wrap()->placeholder('—'),
                TextColumn::make('registered_at')->label(__('payouts.admin.registered_at'))->dateTime('d.m.Y H:i', 'Europe/Istanbul')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('payouts.admin.status'))->options(
                    collect(PayoutProfileStatus::cases())->mapWithKeys(fn (PayoutProfileStatus $s) => [$s->value => __("payouts.admin.statuses.{$s->value}")])
                ),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListPayoutProfiles::route('/')];
    }
}
