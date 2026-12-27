<?php

namespace App\Modules\Accounting\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Accounting\Livewire\Concerns\ReportFilters;
use App\Modules\Accounting\Services\FinancialReports;
use Carbon\Carbon;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Income statement')]
class IncomeStatement extends Component
{
    use ExportsTable;

    use ReportFilters;

    /** period | monthly | annual */
    #[Url]
    public string $mode = 'period';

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
        $reports = app(FinancialReports::class);
        $ids = $this->branchIds();
        $year = (int) Carbon::parse($this->toDate())->format('Y');
        $labels = ['total_revenue' => __('Revenue'), 'total_cogs' => __('Cost of goods sold'), 'gross_profit' => __('Gross profit'), 'total_expenses' => __('Expenses'), 'net_profit' => __('Net profit')];

        if ($this->mode === 'monthly') {
            $months = $reports->monthlyComparison($ids, $year);
            $rows = [];
            foreach ($labels as $k => $label) {
                $rows[] = [$label, ...array_map(fn ($v) => $v[$k], array_values($months))];
            }

            return [
                'title' => 'Income statement',
                'meta' => [...$this->exportMeta(false), __('Monthly comparison').' '.$year],
                'columns' => [['Item'], ...array_map(fn ($m) => [(string) $m, 'money'], array_keys($months))],
                'rows' => $rows,
            ];
        }
        if ($this->mode === 'annual') {
            $years = [
                $year - 1 => $reports->incomeStatement($ids, ($year - 1).'-01-01', ($year - 1).'-12-31'),
                $year => $reports->incomeStatement($ids, $year.'-01-01', $year.'-12-31'),
            ];
            $ys = array_keys($years);
            $rows = [];
            foreach ($labels as $k => $label) {
                $rows[] = [$label, $years[$ys[0]][$k], $years[$ys[1]][$k], $years[$ys[1]][$k] - $years[$ys[0]][$k]];
            }

            return [
                'title' => 'Income statement',
                'meta' => [...$this->exportMeta(false), __('Annual comparison')],
                'columns' => [['Item'], [(string) $ys[0], 'money'], [(string) $ys[1], 'money'], ['Change', 'money']],
                'rows' => $rows,
            ];
        }

        $pl = $reports->incomeStatement($ids, $this->fromDate(), $this->toDate());
        $acct = fn ($r) => $r->code.' — '.(app()->getLocale() === 'en' && $r->name_en ? $r->name_en : $r->name);
        $rows = [[__('Revenue'), null]];
        foreach ($pl['revenue'] as $r) {
            $rows[] = [$acct($r), $r->balance];
        }
        $rows[] = [__('Total revenue'), $pl['total_revenue']];
        $rows[] = [__('Cost of goods sold'), null];
        foreach ($pl['cogs'] as $r) {
            $rows[] = [$acct($r), $r->balance];
        }
        $rows[] = [__('Gross profit'), $pl['gross_profit']];
        $rows[] = [__('Operating expenses'), null];
        foreach ($pl['expenses'] as $r) {
            $rows[] = [$acct($r), $r->balance];
        }
        $rows[] = [__('Total expenses'), $pl['total_expenses']];

        return [
            'title' => 'Income statement',
            'meta' => $this->exportMeta(),
            'columns' => [['Item'], ['Amount', 'money']],
            'rows' => $rows,
            'totals' => [__('Net profit'), $pl['net_profit']],
        ];
    }

    public function render(FinancialReports $reports)
    {
        $ids = $this->branchIds();
        $data = ['mode' => $this->mode];
        $year = (int) Carbon::parse($this->toDate())->format('Y');

        if ($this->mode === 'monthly') {
            $data['months'] = $reports->monthlyComparison($ids, $year);
            $data['year'] = $year;
        } elseif ($this->mode === 'annual') {
            $data['years'] = [
                $year - 1 => $reports->incomeStatement($ids, ($year - 1).'-01-01', ($year - 1).'-12-31'),
                $year => $reports->incomeStatement($ids, $year.'-01-01', $year.'-12-31'),
            ];
        } else {
            $data['pl'] = $reports->incomeStatement($ids, $this->fromDate(), $this->toDate());
        }

        return view('livewire.accounting.income-statement', $data + $this->filterData());
    }
}
