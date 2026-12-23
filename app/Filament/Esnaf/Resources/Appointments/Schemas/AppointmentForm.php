<?php

namespace App\Filament\Esnaf\Resources\Appointments\Schemas;

use App\Booking\AvailabilityService;
use App\Enums\LocationMode;
use App\Models\Offer;
use App\Models\StaffMember;
use App\Panel\Visibility;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/** Phone/walk-in booking by the esnaf: the same availability rules, minus the minimum notice. */
class AppointmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('offer_id')->label(__('appointments.fields.offer'))->required()->live()
                    ->options(fn () => Offer::query()->active()->where('type', 'service')->orderBy('sort')->pluck('name', 'id')),
                // Staff book only for themselves (spec §5); "anyone" would let the engine pick a colleague.
                Select::make('staff_member_id')->label(__('appointments.fields.staff'))->live()
                    ->placeholder(__('appointments.fields.anyone'))->required(fn () => ! Visibility::isOwner())
                    ->options(fn (Get $get) => $get('offer_id')
                        ? Offer::find($get('offer_id'))?->staffMembers()->where('staff_members.is_active', true)
                            ->when(! Visibility::isOwner(), fn ($q) => $q->whereIn('staff_members.id', Visibility::staffIds()))
                            ->pluck('staff_members.name', 'staff_members.id')
                        : []),
                DatePicker::make('date')->label(__('appointments.fields.date'))->required()->live()
                    ->native(false)->displayFormat('d.m.Y')->default(fn () => self::today())
                    ->minDate(fn () => self::today()),
                Select::make('time')->label(__('appointments.fields.time'))->required()
                    ->options(fn (Get $get) => self::times($get))
                    ->validationMessages(['in' => __('appointments.validation.time_taken')]),
                Select::make('location')->label(__('appointments.fields.location'))->required()
                    ->default(LocationMode::InPerson->value)
                    ->options([
                        LocationMode::InPerson->value => __('offers.locations.in_person'),
                        LocationMode::Online->value => __('offers.locations.online'),
                    ]),
            ]),
            Section::make(__('appointments.sections.customer'))->columns(2)->schema([
                TextInput::make('customer_name')->label(__('appointments.fields.customer_name'))->required()->minLength(2)->maxLength(80),
                TextInput::make('customer_phone')->label(__('appointments.fields.customer_phone'))->required()->tel()
                    ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                        if (PhoneNumber::normalize((string) $value) === null) {
                            $fail(__('appointments.validation.phone'));
                        }
                    }),
            ]),
        ]);
    }

    private static function today(): string
    {
        return CarbonImmutable::now(Filament::getTenant()->timezone)->format('Y-m-d');
    }

    /** @return array<string, string> "HH:MM" => "HH.MM", free times for the chosen service/staff/day */
    private static function times(Get $get): array
    {
        $offer = $get('offer_id') ? Offer::find($get('offer_id')) : null;
        if ($offer === null || blank($get('date'))) {
            return [];
        }

        $tz = Filament::getTenant()->timezone;
        $staff = $get('staff_member_id') ? StaffMember::find($get('staff_member_id')) : null;
        $slots = app(AvailabilityService::class)->slots($offer, CarbonImmutable::parse($get('date'), $tz), $staff, minNoticeMinutes: 0);

        return collect($slots)->mapWithKeys(function ($slot) use ($tz) {
            $local = $slot->start->setTimezone($tz);

            return [$local->format('H:i') => $local->localFormat('time')];
        })->all();
    }
}
