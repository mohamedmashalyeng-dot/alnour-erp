<?php

namespace App\Modules\Accounting\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Accounting\Livewire\Concerns\ReportFilters;
use App\Modules\Accounting\Services\FinancialReports;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Trial balance')]
class TrialBalance extends Component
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
        $tb = app(FinancialReports::class)->trialBalance($this->branchIds(), $this->toDate());

        return [
            'title' => 'Trial balance',
            'meta' => $this->exportMeta(false),
            'columns' => [['Code'], ['Account'], ['Type'], ['Debit', 'money'], ['Credit', 'money']],
            'rows' => $tb['rows']->map(fn ($r) => [
                $r->code, app()->getLocale() === 'en' && $r->name_en ? $r->name_en : $r->name, \App\Modules\Accounting\Enums\AccountType::from($r->type)->label(),
                $r->dr ?: null, $r->cr ?: null,
            ])->all(),
            'totals' => [__('Total'), '', '', $tb['debit'], $tb['credit']],
        ];
    }

    public function render(FinancialReports $reports)
    {
        return view('livewire.accounting.trial-balance', [
            'tb' => $reports->trialBalance($this->branchIds(), $this->toDate()),
            'showFrom' => false,
        ] + $this->filterData());
    }
}
