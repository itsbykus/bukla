<?php

namespace App\Filament\Esnaf\Pages;

use App\Accounting\MonthlySummary;
use App\Accounting\XlsxExport;
use App\Models\Tenant;
use App\Panel\Visibility;
use App\Support\Money;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Aylık rapor" (spec §12): the month's books, for the mali müşavir as Excel, or printed / saved
 * as PDF from the browser (the print stylesheet keeps only the report). Owner only.
 */
class MonthlyReport extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'aylik-rapor';

    /** Y-m in the tenant's calendar */
    public string $month = '';

    public static function getNavigationLabel(): string
    {
        return __('accounting.report.title');
    }

    public static function canAccess(): bool
    {
        return Visibility::isOwner();
    }

    public function getTitle(): string
    {
        return __('accounting.report.title');
    }

    public function mount(): void
    {
        $this->month = CarbonImmutable::now($this->tenant()->timezone)->format('Y-m');
    }

    public function downloadXlsx(XlsxExport $export): StreamedResponse
    {
        [$year, $month] = $this->period();
        $tenant = $this->tenant();

        return response()->streamDownload(function () use ($export, $tenant, $year, $month) {
            $path = tempnam(sys_get_temp_dir(), 'bukla-xlsx');
            $export->write($tenant, $year, $month, $path);
            readfile($path);
            @unlink($path);
        }, XlsxExport::filename($tenant, $year, $month), ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Html::make(fn () => view('filament.esnaf.monthly-report', $this->viewData())->render())]);
    }

    /** @return array<string, mixed> */
    private function viewData(): array
    {
        $tenant = $this->tenant();
        [$year, $month] = $this->period();
        $now = CarbonImmutable::now($tenant->timezone)->startOfMonth();

        return [
            'tenant' => $tenant,
            'summary' => app(MonthlySummary::class)->for($tenant, $year, $month),
            'label' => CarbonImmutable::create($year, $month, 1)->locale(app()->getLocale())->translatedFormat('F Y'),
            'months' => collect(range(0, 23))->mapWithKeys(fn (int $i) => [
                $now->subMonthsNoOverflow($i)->format('Y-m') => $now->subMonthsNoOverflow($i)->locale(app()->getLocale())->translatedFormat('F Y'),
            ])->all(),
            'money' => fn (int $minor) => Money::of($minor, $tenant->currency)->format(app()->getLocale()),
        ];
    }

    /** @return array{0: int, 1: int} */
    private function period(): array
    {
        if (preg_match('/^(\d{4})-(\d{2})$/', $this->month, $m) === 1 && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return [(int) $m[1], (int) $m[2]];
        }
        $now = CarbonImmutable::now($this->tenant()->timezone);

        return [$now->year, $now->month];
    }

    private function tenant(): Tenant
    {
        return Filament::getTenant();
    }
}
