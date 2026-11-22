<?php

namespace App\Filament\Admin\Resources\Tenants\Tables;

use App\Audit\AuditLogger;
use App\Enums\Profession;
use App\Enums\TenantStatus;
use App\Models\Plan;
use App\Models\Tenant;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class TenantsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('tenants.fields.name'))->searchable()->sortable(),
                TextColumn::make('slug')->label(__('tenants.fields.slug'))->searchable(),
                TextColumn::make('profession')->label(__('tenants.fields.profession'))
                    ->formatStateUsing(fn (Profession $state) => __("tenants.professions.{$state->value}")),
                TextColumn::make('plan_code')->label(__('admin.tenants.plan'))->badge(),
                TextColumn::make('status')->label(__('admin.tenants.status'))->badge()
                    ->formatStateUsing(fn (TenantStatus $state) => __("admin.tenants.statuses.{$state->value}"))
                    ->color(fn (TenantStatus $state) => $state === TenantStatus::Active ? 'success' : 'danger'),
                TextColumn::make('created_at')->label(__('admin.tenants.registered_at'))->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('admin.tenants.status'))->options(
                    collect(TenantStatus::cases())->mapWithKeys(fn (TenantStatus $s) => [$s->value => __("admin.tenants.statuses.{$s->value}")])
                ),
                SelectFilter::make('plan_code')->label(__('admin.tenants.plan'))
                    ->options(fn () => Plan::orderBy('sort')->get()->mapWithKeys(fn (Plan $p) => [$p->code => $p->localizedName()])),
            ])
            ->recordActions([
                self::statusAction('suspend', TenantStatus::Suspended, 'danger', 'tenant.suspended'),
                self::statusAction('activate', TenantStatus::Active, 'success', 'tenant.activated'),
            ]);
    }

    private static function statusAction(string $name, TenantStatus $target, string $color, string $auditAction): Action
    {
        return Action::make($name)
            ->label(__("admin.tenants.actions.{$name}"))
            ->color($color)
            ->requiresConfirmation()
            ->visible(fn (Tenant $record) => $record->status !== $target)
            ->action(function (Tenant $record) use ($target, $auditAction) {
                $record->update(['status' => $target]);
                app(AuditLogger::class)->log($auditAction, $record);
            });
    }
}
