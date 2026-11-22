<?php

namespace App\Filament\Admin\Resources\Plans\Pages;

use App\Audit\AuditLogger;
use App\Billing\SyncPlanPricesJob;
use App\Filament\Admin\Resources\Plans\PlanResource;
use App\Support\DecimalInput;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Plans are edited, never created or deleted from the panel.
 * The form shows TL and %; the database keeps kuruş and basis points.
 */
class EditPlan extends EditRecord
{
    protected static string $resource = PlanResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['monthly_price'] = DecimalInput::money($data['monthly_price_minor']);
        $data['yearly_price'] = DecimalInput::money($data['yearly_price_minor']);
        $data['commission_percent'] = DecimalInput::percent($data['commission_bps']);
        $data['own_provider_commission_percent'] = $data['own_provider_commission_bps'] === null
            ? null : DecimalInput::percent($data['own_provider_commission_bps']);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['monthly_price_minor'] = DecimalInput::toHundredths($data['monthly_price']);
        $data['yearly_price_minor'] = DecimalInput::toHundredths($data['yearly_price']);
        $data['commission_bps'] = DecimalInput::toHundredths($data['commission_percent']);
        $data['own_provider_commission_bps'] = filled($data['own_provider_commission_percent'] ?? null)
            ? DecimalInput::toHundredths($data['own_provider_commission_percent']) : null;

        unset($data['monthly_price'], $data['yearly_price'], $data['commission_percent'], $data['own_provider_commission_percent']);

        return $data;
    }

    /** Price and rate changes affect every tenant on the plan, so they are audited. */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $before = collect(array_keys($data))->mapWithKeys(fn (string $key) => [$key => $record->getAttribute($key)]);
        $record = parent::handleRecordUpdate($record, $data);

        $changes = collect(array_keys($record->getChanges()))
            ->reject(fn (string $key) => $key === 'updated_at')
            ->mapWithKeys(fn (string $key) => [$key => ['from' => $before[$key] ?? null, 'to' => $record->getAttribute($key)]])
            ->all();

        if ($changes !== []) {
            app(AuditLogger::class)->log('plan.updated', $record, ['changes' => $changes]);
        }

        // The provider needs a pricing plan for the new price (Faz 3 billing).
        if (array_intersect(array_keys($changes), ['monthly_price_minor', 'yearly_price_minor', 'currency']) !== []) {
            SyncPlanPricesJob::dispatch();
        }

        return $record;
    }
}
