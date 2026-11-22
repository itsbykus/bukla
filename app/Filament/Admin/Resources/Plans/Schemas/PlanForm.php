<?php

namespace App\Filament\Admin\Resources\Plans\Schemas;

use App\Enums\Feature;
use App\Support\DecimalInput;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PlanForm
{
    public static function configure(Schema $schema): Schema
    {
        $decimal = fn (string $name, string $label) => TextInput::make($name)
            ->label($label)
            ->regex(DecimalInput::PATTERN)
            ->validationMessages(['regex' => __('plans.validation.decimal')]);

        $percent = fn (string $name, string $label) => $decimal($name, $label)
            ->suffix('%')
            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                if (filled($value) && preg_match(DecimalInput::PATTERN, (string) $value)
                    && DecimalInput::toHundredths((string) $value) > 10000) {
                    $fail(__('plans.validation.max_percent'));
                }
            });

        return $schema->components([
            Section::make(__('plans.sections.general'))->columns(2)->schema([
                TextInput::make('name.tr')->label(__('plans.fields.name_tr'))->required(),
                TextInput::make('name.en')->label(__('plans.fields.name_en')),
            ]),
            Section::make(__('plans.sections.pricing'))->columns(2)->schema([
                $decimal('monthly_price', __('plans.fields.monthly_price'))->required()->suffix('₺'),
                $decimal('yearly_price', __('plans.fields.yearly_price'))->required()->suffix('₺'),
                $percent('commission_percent', __('plans.fields.commission_percent'))->required(),
                $percent('own_provider_commission_percent', __('plans.fields.own_provider_commission_percent')),
            ]),
            Section::make(__('plans.sections.limits'))->columns(2)->schema([
                TextInput::make('staff_limit')->label(__('plans.fields.staff_limit'))
                    ->integer()->minValue(1)->maxValue(10000)->helperText(__('plans.fields.unlimited_help')),
                TextInput::make('platform_whatsapp_monthly_limit')->label(__('plans.fields.platform_whatsapp_monthly_limit'))
                    ->integer()->minValue(0)->maxValue(1000000)->helperText(__('plans.fields.unlimited_help')),
            ]),
            Section::make(__('plans.sections.features'))->schema([
                CheckboxList::make('features')->hiddenLabel()->columns(2)->options(
                    collect(Feature::cases())->mapWithKeys(fn (Feature $f) => [$f->value => __("features.{$f->value}", ['brand' => mb_strtolower(config('bukla.name'))])])
                ),
            ]),
        ]);
    }
}
