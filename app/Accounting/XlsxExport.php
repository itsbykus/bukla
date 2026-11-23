<?php

namespace App\Accounting;

use App\Models\Tenant;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/** The month's books as .xlsx for the mali müşavir (spec §12). Amounts in TL with two decimals. */
final class XlsxExport
{
    public function __construct(private readonly MonthlySummary $summary) {}

    public function write(Tenant $tenant, int $year, int $month, string $path): void
    {
        $data = $this->summary->for($tenant, $year, $month);
        $tl = fn (int $minor) => round($minor / 100, 2);

        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues([
            __('accounting.export.date'), __('accounting.export.type'), __('accounting.export.category'),
            __('accounting.export.description'), __('accounting.export.amount'),
        ]));
        foreach ($data['entries'] as $entry) {
            $writer->addRow(Row::fromValues([
                $entry->occurred_on->format('d.m.Y'),
                __("accounting.types.{$entry->type}"),
                __("accounting.categories.{$entry->category}"),
                (string) $entry->description,
                $tl($entry->type === 'expense' ? -$entry->amount_minor : $entry->amount_minor),
            ]));
        }
        $writer->addRow(Row::fromValues([__('accounting.export.net'), '', '', '', $tl($data['net'])]));
        $writer->close();
    }

    public static function filename(Tenant $tenant, int $year, int $month): string
    {
        return sprintf('bukla-%s-%04d-%02d.xlsx', $tenant->slug, $year, $month);
    }
}
