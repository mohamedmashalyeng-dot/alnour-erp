<?php

namespace App\Modules\Accounting\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Accounting\Livewire\Concerns\ReportFilters;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Services\FinancialReports;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** General ledger / account statement for one account. */
#[Title('General ledger')]
class GeneralLedger extends Component
{
    use ExportsTable;

    use ReportFilters;

    #[Url]
    public ?int $account = null;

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
        $ids = $this->branchIds();
        $gl = $this->account && Account::whereKey($this->account)->exists()
            ? app(FinancialReports::class)->generalLedger((int) $this->account, $ids, $this->fromDate(), $this->toDate())
            : null;
        abort_if($gl === null, 404);

        $rows = [[null, __('Opening balance'), null, null, null, null, $gl['opening']]];
        foreach ($gl['rows'] as $r) {
            $rows[] = [
                \Illuminate\Support\Str::limit((string) $r->entry_date, 10, ''), $r->number, $r->branch_code, $r->description ?: $r->memo,
                $r->debit ? (int) $r->debit : null, $r->credit ? (int) $r->credit : null, $r->balance,
            ];
        }

        return [
            'title' => 'General ledger',
            'meta' => [$gl['account']->code.' — '.$gl['account']->displayName(), ...$this->exportMeta()],
            'columns' => [['Date'], ['Entry'], ['Branch'], ['Description'], ['Debit', 'money'], ['Credit', 'money'], ['Balance', 'money']],
            'rows' => $rows,
            'totals' => [null, __('Closing balance'), null, null, null, null, $gl['closing']],
        ];
    }

    public function render(FinancialReports $reports)
    {
        $ids = $this->branchIds();
        $accounts = Account::where('is_postable', true)->orderBy('code')->get(['id', 'code', 'name', 'name_en']);
        $gl = $this->account && Account::whereKey($this->account)->exists()
            ? $reports->generalLedger((int) $this->account, $ids, $this->fromDate(), $this->toDate())
            : null;

        return view('livewire.accounting.general-ledger', ['accounts' => $accounts, 'gl' => $gl] + $this->filterData());
    }
}
