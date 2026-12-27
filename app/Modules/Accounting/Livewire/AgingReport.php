<?php

namespace App\Modules\Accounting\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Accounting\Livewire\Concerns\ReportFilters;
use App\Modules\Accounting\Services\FinancialReports;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Receivables / payables aging with overdue highlighting. */
#[Title('Aging report')]
class AgingReport extends Component
{
    use ExportsTable;

    use ReportFilters;

    #[Url]
    public string $type = 'receivables';

    #[Url]
    public bool $overdueOnly = false;

    public function mount(): void
    {
        abort_unless(auth()->user()->canany(['reports.statements', 'reports.financial']), 403);
        $this->initFilters();
        $this->type = $this->type === 'payables' ? 'payables' : 'receivables';
    }

    protected function exportPermission(): string
    {
        return auth()->user()->can('reports.statements') ? 'reports.statements' : 'reports.financial';
    }

    protected function exportSpec(): array
    {
        $payables = $this->type === 'payables';
        $aging = app(FinancialReports::class)->aging($payables ? 'payables' : 'receivables', $this->branchIds(), $this->toDate());
        if ($this->overdueOnly) {
            $aging['rows'] = $aging['rows']->where('overdue', true)->values();
        }
        $money = fn (int $v) => \App\Modules\Core\Support\Money::format($v, false);

        return [
            'title' => $payables ? 'Payables aging' : 'Receivables aging',
            'meta' => [...$this->exportMeta(false), ...collect($aging['buckets'])->map(fn ($amount, $bucket) => __(':bucket days', ['bucket' => $bucket]).': '.$money((int) $amount))->values()->all()],
            'columns' => [['Document'], [$payables ? 'Supplier' : 'Customer'], ['Date'], ['Age (days)', 'int'], ['Total', 'money'], ['Outstanding', 'money'], ['Status']],
            'rows' => $aging['rows']->map(fn ($r) => [$r->number, $r->party, $r->date->format('Y-m-d'), $r->age, $r->total, $r->due, $r->overdue ? __('Overdue') : ''])->all(),
            'totals' => [__('Total'), '', '', null, null, $aging['total'], ''],
        ];
    }

    public function render(FinancialReports $reports)
    {
        $aging = $reports->aging($this->type === 'payables' ? 'payables' : 'receivables', $this->branchIds(), $this->toDate());
        if ($this->overdueOnly) {
            $aging['rows'] = $aging['rows']->where('overdue', true)->values();
        }

        return view('livewire.accounting.aging', ['aging' => $aging, 'showFrom' => false] + $this->filterData());
    }
}
