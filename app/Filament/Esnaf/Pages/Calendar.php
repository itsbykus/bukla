<?php

namespace App\Filament\Esnaf\Pages;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\StaffMember;
use App\Models\Tenant;
use App\Models\TimeOff;
use App\Models\WorkingHour;
use App\Panel\Visibility;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * "Takvim" (spec §12): one day, one column per staff member, 15-minute rows. A staff user sees
 * only their own column (Visibility). Times are stored in UTC and shown in the tenant's zone.
 */
class Calendar extends Page
{
    public const SLOT_MINUTES = 15;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'takvim';

    public string $date = '';

    public static function getNavigationLabel(): string
    {
        return __('panel.calendar.title');
    }

    public function getTitle(): string
    {
        return __('panel.calendar.title');
    }

    public function mount(): void
    {
        $this->today();
    }

    public function today(): void
    {
        $this->date = CarbonImmutable::now($this->tenant()->timezone)->format('Y-m-d');
    }

    public function previousDay(): void
    {
        $this->date = $this->day()->subDay()->format('Y-m-d');
    }

    public function nextDay(): void
    {
        $this->date = $this->day()->addDay()->format('Y-m-d');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Html::make(fn () => view('filament.esnaf.calendar', $this->viewData())->render())]);
    }

    /** @return array<string, mixed> */
    private function viewData(): array
    {
        $tenant = $this->tenant();
        $day = $this->day();
        $staffIds = Visibility::isOwner() ? null : Visibility::staffIds();
        $staff = StaffMember::query()->where('is_active', true)
            ->when($staffIds !== null, fn ($q) => $q->whereIn('id', $staffIds))
            ->orderBy('sort')->orderBy('id')->get();

        $appointments = Visibility::appointments(Appointment::query())->with('offer', 'customer')
            ->where('status', '!=', AppointmentStatus::Cancelled)
            ->where('starts_at', '>=', $day->utc())->where('starts_at', '<', $day->addDay()->utc())
            ->get();
        $timeOffs = TimeOff::query()->whereIn('staff_member_id', $staff->pluck('id'))
            ->where('starts_at', '<', $day->addDay()->utc())->where('ends_at', '>', $day->utc())->get();
        [$from, $to] = $this->hours($staff->pluck('id')->all(), $day, $appointments);

        $place = function (CarbonImmutable $start, CarbonImmutable $end) use ($tenant, $from, $day) {
            $local = $start->setTimezone($tenant->timezone);
            $startMinutes = max(0, (int) $day->diffInMinutes($local, false) - $from);

            return [
                'start' => $local->format('H:i'),
                'row' => intdiv($startMinutes, self::SLOT_MINUTES) + 1,
                'rows' => max(1, (int) ceil($start->diffInMinutes($end) / self::SLOT_MINUTES)),
            ];
        };

        return [
            'tenant' => $tenant,
            'day' => $day,
            'from' => $from,
            'to' => $to,
            'rowCount' => intdiv($to - $from, self::SLOT_MINUTES),
            'staff' => $staff,
            'blocks' => $appointments->groupBy('staff_member_id')->map->map(fn (Appointment $a) => $place($a->starts_at, $a->ends_at) + ['appointment' => $a]),
            'offs' => $timeOffs->groupBy('staff_member_id')->map->map(fn (TimeOff $t) => $place($t->starts_at->max($day->utc()), $t->ends_at->min($day->addDay()->utc())) + ['reason' => $t->reason]),
        ];
    }

    /**
     * The visible hours: the earliest opening and latest closing of the shown staff that day
     * (09.00–18.00 when nobody works), widened to fit any appointment outside them.
     *
     * @return array{0: int, 1: int} minutes from midnight
     */
    private function hours(array $staffIds, CarbonImmutable $day, $appointments): array
    {
        $hours = WorkingHour::query()->whereIn('staff_member_id', $staffIds)->where('weekday', $day->dayOfWeekIso)->get();
        $minutes = fn (string $time) => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
        $from = $hours->isEmpty() ? 9 * 60 : $hours->min(fn ($h) => $minutes($h->starts_at));
        $to = $hours->isEmpty() ? 18 * 60 : $hours->max(fn ($h) => $minutes($h->ends_at));

        foreach ($appointments as $a) {
            $from = min($from, (int) $day->diffInMinutes($a->starts_at->setTimezone($day->timezone), false));
            $to = max($to, (int) $day->diffInMinutes($a->ends_at->setTimezone($day->timezone), false));
        }
        $from = intdiv(max(0, $from), 60) * 60; // start on a full hour

        return [$from, min(24 * 60, (int) ceil($to / 60) * 60)];
    }

    private function day(): CarbonImmutable
    {
        $tz = $this->tenant()->timezone;

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) === 1
            ? (CarbonImmutable::createFromFormat('Y-m-d', $this->date, $tz) ?: CarbonImmutable::now($tz))->startOfDay()
            : CarbonImmutable::now($tz)->startOfDay();
    }

    private function tenant(): Tenant
    {
        return Filament::getTenant();
    }
}
