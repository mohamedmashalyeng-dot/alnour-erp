<?php

namespace App\Modules\Accounting\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Accounting\Livewire\Concerns\ReportFilters;
use App\Modules\Accounting\Services\FinancialReports;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('VAT report')]
class VatReport extends Component
{
    use ExportsTable;

    use ReportFilters;

    public function mount(): void
    {
        $this->authorize('reports.statements');
        $this->initFilters();
    }

    protected function exportPermission(): string
    {
        return 'reports.statements';
    }

    protected function exportSpec(): array
    {
        $vat = app(FinancialReports::class)->vatReport($this->branchIds(), $this->fromDate(), $this->toDate());
        $money = fn (int $v) => \App\Modules\Core\Support\Money::format($v, false);

        return [
            'title' => 'VAT report',
            'meta' => [...$this->exportMeta(),
                __('Output VAT (sales)').': '.$money($vat['output']),
                __('Input VAT (purchases & expenses)').': '.$money($vat['input']),
                __('Net VAT payable').': '.$money($vat['net'])],
            'columns' => [['Invoice'], ['Date'], ['Total', 'money'], ['Tax', 'money'], ['Returned', 'money']],
            'rows' => collect($vat['invoices'])->map(fn ($s) => [$s->invoice_number, $s->sold_at?->format('Y-m-d'), $s->total, $s->tax_total, $s->returned_amount ?: null])->all(),
            'totals' => [__('Total'), '', collect($vat['invoices'])->sum('total'), collect($vat['invoices'])->sum('tax_total'), collect($vat['invoices'])->sum('returned_amount')],
        ];
    }

    public function render(FinancialReports $reports)
    {
        return view('livewire.accounting.vat', [
            'vat' => $reports->vatReport($this->branchIds(), $this->fromDate(), $this->toDate()),
        ] + $this->filterData());
    }
}
