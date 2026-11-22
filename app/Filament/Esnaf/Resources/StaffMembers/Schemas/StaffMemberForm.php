<?php

namespace App\Filament\Esnaf\Resources\StaffMembers\Schemas;

use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class StaffMemberForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->schema([
                TextInput::make('name')->label(__('staff.fields.name'))->required()->maxLength(80),
                Toggle::make('is_active')->label(__('staff.fields.is_active'))->default(true)->inline(false),
                TextInput::make('sort')->label(__('staff.fields.sort'))->integer()->minValue(0)->maxValue(999)->default(0),
            ]),
            Section::make(__('staff.sections.working_hours'))->schema([
                Repeater::make('workingHours')
                    ->hiddenLabel()
                    ->relationship()
                    ->columns(3)
                    ->defaultItems(0)
                    ->addActionLabel(__('staff.actions.add_range'))
                    ->schema([
                        Select::make('weekday')->label(__('staff.fields.weekday'))->required()
                            ->options(collect(range(1, 7))->mapWithKeys(fn (int $d) => [$d => __("staff.weekdays.{$d}")])),
                        TimePicker::make('starts_at')->label(__('staff.fields.starts_at'))->required()->seconds(false),
                        TimePicker::make('ends_at')->label(__('staff.fields.ends_at'))->required()->seconds(false)
                            ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                                if (filled($value) && filled($get('starts_at')) && $value <= $get('starts_at')) {
                                    $fail(__('staff.validation.end_after_start'));
                                }
                            }),
                    ]),
            ]),
        ]);
    }
}
