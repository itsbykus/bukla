<?php

namespace App\Filament\Admin\Resources\Tenants\Tables;

use App\Audit\AuditLogger;
use App\Auth\Impersonation;
use App\Enums\Profession;
use App\Enums\TenantStatus;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\WhatsAppConnection;
use App\Tenancy\TenantScope;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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
                TextColumn::make('whatsapp_status')->label(__('whatsapp.admin.column'))->badge()->default('none')
                    ->state(fn (Tenant $record) => self::whatsappStatus($record))
                    ->formatStateUsing(fn (string $state) => __("whatsapp.admin.{$state}"))
                    ->color(fn (string $state) => match ($state) {
                        'connected' => 'success',
                        'disconnected' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('created_at')->label(__('admin.tenants.registered_at'))->dateTime('d.m.Y H:i', 'Europe/Istanbul')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('admin.tenants.status'))->options(
                    collect(TenantStatus::cases())->mapWithKeys(fn (TenantStatus $s) => [$s->value => __("admin.tenants.statuses.{$s->value}")])
                ),
                SelectFilter::make('plan_code')->label(__('admin.tenants.plan'))
                    ->options(fn () => Plan::orderBy('sort')->get()->mapWithKeys(fn (Plan $p) => [$p->code => $p->localizedName()])),
                // A broken number (not one the owner removed): spec §12 "kopan bağlantılar".
                Filter::make('whatsapp_broken')->label(__('whatsapp.admin.broken_filter'))
                    ->query(fn (Builder $query) => $query->whereIn('id', self::connections()
                        ->where('status', 'disconnected')->where('last_error', '!=', 'tenant')->select('tenant_id'))),
            ])
            ->recordActions([
                // Spec §12: support sees the esnaf panel as its owner; logged (Impersonation).
                Action::make('impersonate')->label(__('admin.tenants.actions.impersonate'))->icon('heroicon-o-eye')->color('gray')
                    ->requiresConfirmation()->modalDescription(__('admin.tenants.impersonate_confirm'))
                    ->visible(fn (Tenant $record) => $record->status === TenantStatus::Active)
                    ->action(function (Tenant $record, Action $action) {
                        Impersonation::start(auth('admin')->user(), $record);
                        $action->redirect(Filament::getPanel('esnaf')->getUrl($record));
                    }),
                self::statusAction('suspend', TenantStatus::Suspended, 'danger', 'tenant.suspended'),
                self::statusAction('activate', TenantStatus::Active, 'success', 'tenant.activated'),
            ]);
    }

    /** The admin panel runs with RLS bypassed; the tenant scope is lifted explicitly here. */
    private static function connections(): Builder
    {
        return WhatsAppConnection::query()->withoutGlobalScope(TenantScope::class);
    }

    private static function whatsappStatus(Tenant $tenant): string
    {
        return self::connections()->where('tenant_id', $tenant->id)->value('status') ?? 'none';
    }

    private static function statusAction(string $name, TenantStatus $target, string $color, string $auditAction): Action
    {
        return Action::make($name)
            ->label(__("admin.tenants.actions.{$name}"))
            ->color($color)
            ->requiresConfirmation()
            ->visible(fn (Tenant $record) => $record->status !== $target)
            ->action(function (Tenant $record) use ($target, $auditAction) {
                $record->changeStatus($target);
                app(AuditLogger::class)->log($auditAction, $record);
            });
    }
}
