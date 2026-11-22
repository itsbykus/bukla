<?php

namespace App\Filament\Esnaf\Resources\Offers\Schemas;

use App\Enums\LocationMode;
use App\Models\StaffMember;
use App\Support\DecimalInput;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OfferForm
{
    public static function configure(Schema $schema): Schema
    {
        // Typed as TL ("350" / "350,50"), stored as kuruş.
        $money = fn (string $name, string $label) => TextInput::make($name)
            ->label($label)
            ->suffix('₺')
            ->regex(DecimalInput::PATTERN)
            ->validationMessages(['regex' => __('offers.validation.price')])
            ->formatStateUsing(fn ($state) => $state === null ? null : DecimalInput::money((int) $state))
            ->dehydrateStateUsing(fn ($state) => blank($state) ? null : DecimalInput::toHundredths((string) $state));

        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->label(__('offers.fields.name'))->required()->maxLength(120),
                TextInput::make('category')->label(__('offers.fields.category'))->maxLength(60),
                Textarea::make('description')->label(__('offers.fields.description'))->rows(3)->maxLength(2000)->columnSpanFull(),
                FileUpload::make('image_path')->label(__('offers.fields.image'))->image()->disk('public')
                    ->directory('offers')->maxSize(2048)->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->columnSpanFull(),
            ]),
            Section::make(__('offers.sections.price_time'))->columns(2)->schema([
                $money('price_minor', __('offers.fields.price'))->required(),
                $money('compare_at_price_minor', __('offers.fields.compare_at_price')),
                TextInput::make('duration_minutes')->label(__('offers.fields.duration'))->suffix(__('offers.minutes'))
                    ->required()->integer()->minValue(5)->maxValue(600),
                TextInput::make('buffer_minutes')->label(__('offers.fields.buffer'))->suffix(__('offers.minutes'))
                    ->integer()->minValue(0)->maxValue(240)->default(0),
                Select::make('location_mode')->label(__('offers.fields.location'))->required()->default(LocationMode::InPerson->value)
                    ->options(collect(LocationMode::cases())->mapWithKeys(fn (LocationMode $m) => [$m->value => __("offers.locations.{$m->value}")])),
                Select::make('staffMembers')->label(__('offers.fields.staff'))->multiple()->preload()
                    ->relationship('staffMembers', 'name')
                    // A new service is bookable right away: every active staff member offers it unless changed.
                    ->default(fn () => StaffMember::query()->where('is_active', true)->pluck('id')->all()),
            ]),
            Section::make()->columns(2)->schema([
                Toggle::make('is_active')->label(__('offers.fields.is_active'))->default(true),
                TextInput::make('sort')->label(__('offers.fields.sort'))->integer()->minValue(0)->maxValue(999)->default(0),
            ]),
        ]);
    }
}
