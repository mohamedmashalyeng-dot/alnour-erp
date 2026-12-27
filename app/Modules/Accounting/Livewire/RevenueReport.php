<?php

namespace App\Modules\Accounting\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Accounting\Livewire\Concerns\ReportFilters;
use App\Modules\Accounting\Services\FinancialReports;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Daily / monthly / annual revenue from posted revenue accounts (not from raw sales totals). */
#[Title('Revenue report')]
class RevenueReport extends Component
{
    use ExportsTable;

    use ReportFilters;

    #[Url]
    public string $group = 'day';

    public function mount(): void
    {
        $this->authorize('reports.statements');
        $this->initFilters('year');
    }

    protected function exportPermission(): string
    {
        return 'reports.statements';
    }

    protected function exportSpec(): array
    {
        $group = in_array($this->group, ['day', 'month', 'year'], true) ? $this->group : 'day';
        $rows = app(FinancialReports::class)->revenue($this->branchIds(), $this->fromDate(), $this->toDate(), $group);

        return [
            'title' => 'Revenue report',
            'meta' => $this->exportMeta(),
            'columns' => [['Period'], ['Sales revenue', 'money'], ['Other income', 'money'], ['Total', 'money']],
            'rows' => $rows->map(fn ($r) => [$r->period, $r->sales, $r->other, $r->total])->all(),
            'totals' => [__('Total'), $rows->sum('sales'), $rows->sum('other'), $rows->sum('total')],
        ];
    }

    public function render(FinancialReports $reports)
    {
        $group = in_array($this->group, ['day', 'month', 'year'], true) ? $this->group : 'day';

        return view('livewire.accounting.revenue', [
            'rows' => $reports->revenue($this->branchIds(), $this->fromDate(), $this->toDate(), $group),
        ] + $this->filterData());
    }
}
