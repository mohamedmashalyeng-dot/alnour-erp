<?php

namespace App\Modules\Accounting\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Accounting\Livewire\Concerns\ReportFilters;
use App\Modules\Accounting\Services\FinancialReports;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Balance sheet')]
class BalanceSheet extends Component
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
        $bs = app(FinancialReports::class)->balanceSheet($this->branchIds(), $this->toDate());
        $acct = fn ($r) => $r->code.' — '.(app()->getLocale() === 'en' && $r->name_en ? $r->name_en : $r->name);
        $rows = [[__('Assets'), null]];
        foreach ($bs['assets'] as $r) {
            $rows[] = [$acct($r), $r->balance];
        }
        $rows[] = [__('Total assets'), $bs['total_assets']];
        $rows[] = [__('Liabilities'), null];
        foreach ($bs['liabilities'] as $r) {
            $rows[] = [$acct($r), $r->balance];
        }
        $rows[] = [__('Total liabilities'), $bs['total_liabilities']];
        $rows[] = [__('Equity'), null];
        foreach ($bs['equity'] as $r) {
            $rows[] = [$acct($r), $r->balance];
        }
        $rows[] = [__('Current period earnings (not yet closed)'), $bs['current_earnings']];
        $rows[] = [__('Total equity'), $bs['total_equity']];

        return [
            'title' => 'Balance sheet',
            'meta' => $this->exportMeta(false),
            'columns' => [['Account'], ['Amount', 'money']],
            'rows' => $rows,
            'totals' => [__('Total liabilities and equity'), $bs['total_liabilities'] + $bs['total_equity']],
        ];
    }

    public function render(FinancialReports $reports)
    {
        return view('livewire.accounting.balance-sheet', [
            'bs' => $reports->balanceSheet($this->branchIds(), $this->toDate()),
            'showFrom' => false,
        ] + $this->filterData());
    }
}
