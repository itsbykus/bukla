<?php

namespace App\Filament\Admin\Resources\Plans\Pages;

use App\Filament\Admin\Resources\Plans\PlanResource;
use App\Support\DecimalInput;
use Filament\Resources\Pages\EditRecord;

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
}
