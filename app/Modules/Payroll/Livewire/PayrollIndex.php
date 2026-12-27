<?php

namespace App\Modules\Payroll\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Branches\Services\BranchAccess;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Services\PayrollService;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Payroll')]
class PayrollIndex extends Component
{
    use ExportsTable;

    public ?int $branchId = null;

    public string $period = '';

    public function mount(BranchAccess $access): void
    {
        $this->authorize('payroll.view');
        $this->branchId = $access->currentOperational();
        $this->period = today()->format('Y-m');
    }

    public function create(PayrollService $payroll)
    {
        $this->validate(['branchId' => ['required', 'integer'], 'period' => ['required', 'regex:/^\d{4}-\d{2}$/']]);
        [$y, $m] = array_map('intval', explode('-', $this->period));
        $run = $payroll->createRun((int) $this->branchId, $y, $m);

        return $this->redirectRoute('payroll.show', $run);
    }

    protected function exportPermission(): string
    {
        return 'payroll.view';
    }

    protected function exportSpec(): array
    {
        $runs = PayrollRun::with('branch:id,code')->withCount('items')->whereIn('branch_id', app(BranchAccess::class)->allowedIds())->orderByDesc('year')->orderByDesc('month')->get();

        return [
            'title' => 'Payroll',
            'columns' => [['Number'], ['Period'], ['Branch'], ['Employees', 'int'], ['Gross', 'money'], ['Net pay', 'money'], ['Status']],
            'rows' => $runs->map(fn (PayrollRun $r) => [
                $r->number, sprintf('%04d-%02d', $r->year, $r->month), $r->branch?->code, $r->items_count, $r->total_gross, $r->total_net, __('payroll.'.$r->status),
            ])->all(),
        ];
    }

    public function render(BranchAccess $access)
    {
        return view('livewire.payroll.index', [
            'runs' => PayrollRun::with('branch:id,code')->withCount('items')->whereIn('branch_id', $access->allowedIds())->orderByDesc('year')->orderByDesc('month')->get(),
            'branches' => $access->allowedBranches(),
        ]);
    }
}
