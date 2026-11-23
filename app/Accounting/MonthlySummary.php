<?php

namespace App\Accounting;

use App\Models\LedgerEntry;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** One month of the books, by the tenant's calendar days. */
final class MonthlySummary
{
    public function __construct(private readonly CurrentTenant $current) {}

    /** @return array{income: int, expense: int, net: int, byCategory: array<string, int>, entries: Collection<int, LedgerEntry>} */
    public function for(Tenant $tenant, int $year, int $month): array
    {
        $first = CarbonImmutable::create($year, $month, 1);

        return $this->current->run($tenant, function () use ($first) {
            $entries = LedgerEntry::query()
                ->whereBetween('occurred_on', [$first->format('Y-m-d'), $first->endOfMonth()->format('Y-m-d')])
                ->orderBy('occurred_on')->orderBy('id')->get();
            $income = (int) $entries->where('type', 'income')->sum('amount_minor');
            $expense = (int) $entries->where('type', 'expense')->sum('amount_minor');

            return [
                'income' => $income,
                'expense' => $expense,
                'net' => $income - $expense,
                'byCategory' => $entries->groupBy('category')->map(fn ($g) => (int) $g->sum('amount_minor'))->all(),
                'entries' => $entries,
            ];
        });
    }
}
