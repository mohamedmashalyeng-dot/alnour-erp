<?php

namespace App\Modules\Accounting\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Accounting\Livewire\Concerns\ReportFilters;
use App\Modules\Accounting\Services\FinancialReports;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Cash flow statement')]
class CashFlow extends Component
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
        $cf = app(FinancialReports::class)->cashFlow($this->branchIds(), $this->fromDate(), $this->toDate());
        $rows = [[__('Opening cash and bank'), $cf['opening']]];
        foreach (['operating' => __('Operating activities'), 'investing' => __('Investing activities'), 'financing' => __('Financing activities')] as $key => $title) {
            $rows[] = [$title, null];
            foreach ($cf['sections'][$key] as $label => $amount) {
                $rows[] = [__($label), $amount];
            }
            $rows[] = [__('Net cash from :section', ['section' => $title]), $cf['totals'][$key]];
        }
        $rows[] = [__('Net change in cash'), $cf['net_change']];

        return [
            'title' => 'Cash flow statement',
            'meta' => $this->exportMeta(),
            'columns' => [['Item'], ['Amount', 'money']],
            'rows' => $rows,
            'totals' => [__('Closing cash and bank'), $cf['closing']],
        ];
    }

    public function render(FinancialReports $reports)
    {
        return view('livewire.accounting.cash-flow', [
            'cf' => $reports->cashFlow($this->branchIds(), $this->fromDate(), $this->toDate()),
        ] + $this->filterData());
    }
}
