<?php

namespace App\Panel;

use App\Enums\AppointmentStatus;
use App\Enums\OrderStatus;
use App\Models\Appointment;
use App\Models\Order;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Collection;

/** What the "Bugün" screen lists (spec §12). Runs inside the tenant (the panel request). */
final class TodayOverview
{
    /** @return array{appointments: Collection<int, Appointment>, recentSales: Collection<int, Order>} */
    public function for(Tenant $tenant, ?CarbonImmutable $now = null): array
    {
        $day = ($now ?? CarbonImmutable::now())->setTimezone($tenant->timezone)->startOfDay();

        return [
            'appointments' => Visibility::appointments(Appointment::query())->with('offer', 'customer', 'staffMember', 'order', 'customerPackage')
                ->whereIn('status', [AppointmentStatus::Confirmed, AppointmentStatus::PendingPayment, AppointmentStatus::Completed, AppointmentStatus::NoShow])
                ->where('starts_at', '>=', $day->utc())->where('starts_at', '<', $day->addDay()->utc())
                ->orderBy('starts_at')->get(),
            'recentSales' => Order::query()->with('offer', 'customer')
                ->whereIn('status', [OrderStatus::Paid, OrderStatus::PartiallyRefunded])
                ->latest('paid_at')->limit(5)->get(),
        ];
    }

    /** The page link as an inline SVG QR code (printed on the counter, shared on social media). */
    public static function qrSvg(string $url): string
    {
        return (new QRCode(new QROptions(['outputBase64' => false, 'svgAddXmlHeader' => false])))->render($url);
    }
}
