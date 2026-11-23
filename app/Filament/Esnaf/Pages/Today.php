<?php

namespace App\Filament\Esnaf\Pages;

use App\Models\Tenant;
use App\Models\WhatsAppConnection;
use App\Panel\Earnings;
use App\Panel\TodayOverview;
use App\Support\Money;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * "Bugün" (spec §12): the panel's home. Page link with copy + QR, four figures, today's flow,
 * recent sales and the WhatsApp state. Money and sales are for the owner only.
 */
class Today extends Dashboard
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSun;

    public static function getNavigationLabel(): string
    {
        return __('panel.today.title');
    }

    public function getTitle(): string|Htmlable
    {
        return __('panel.today.title');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Html::make(fn () => view('filament.esnaf.today', $this->viewData())->render())]);
    }

    /** @return array<string, mixed> */
    private function viewData(): array
    {
        /** @var Tenant $tenant */
        $tenant = Filament::getTenant();
        $owner = (bool) auth()->user()?->isOwnerOf($tenant);
        $earnings = app(Earnings::class);
        $overview = app(TodayOverview::class)->for($tenant);
        $money = fn (int $minor) => Money::of($minor, $tenant->currency)->format(app()->getLocale());
        $link = route('public.bio', ['slug' => $tenant->slug]);
        $rate = $earnings->noShowRate($tenant);

        return [
            'tenant' => $tenant,
            'owner' => $owner,
            'link' => $link,
            'qr' => TodayOverview::qrSvg($link),
            'figures' => array_filter([
                'today' => (string) $overview['appointments']->count(),
                'month' => $owner ? $money($earnings->thisMonth($tenant)) : null,
                'awaiting' => $owner ? $money($earnings->awaitingPayout($tenant)) : null,
                'no_show' => $rate === null ? '—' : "%{$rate}",
            ], fn ($v) => $v !== null),
            'appointments' => $overview['appointments'],
            'sales' => $owner ? $overview['recentSales'] : collect(),
            'money' => $money,
            'whatsapp' => $owner ? WhatsAppConnection::query()->first() : null,
        ];
    }
}
