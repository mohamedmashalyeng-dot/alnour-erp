<?php

namespace App\Modules\HR\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Branches\Services\BranchAccess;
use App\Modules\Payroll\Models\Employee;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Employee directory (non-sensitive fields only), scoped to the user's branches. */
#[Title('Employees')]
class EmployeeDirectory extends Component
{
    use ExportsTable, WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = 'active';

    #[Url]
    public ?int $branch = null;

    public function mount(): void
    {
        $this->authorize('hr.view');
    }

    public function updating($name): void
    {
        $this->resetPage();
    }

    protected function exportPermission(): string
    {
        return 'hr.view';
    }

    private function query(BranchAccess $access)
    {
        $ids = $access->allowedIds();
        $branch = $this->branch && in_array($this->branch, $ids, true) ? $this->branch : null;
        $term = trim($this->search);

        return Employee::query()->whereIn('branch_id', $branch ? [$branch] : $ids)
            ->when($this->status !== '', fn ($q) => $q->where('employment_status', $this->status))
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('employee_code', 'like', $like)->orWhere('phone', 'like', $like)
                    ->orWhere('job_title', 'like', $like)->orWhere('department', 'like', $like));
            })
            ->orderBy('name');
    }

    /** Directory columns only: salary and national ID are never part of this export. */
    protected function exportSpec(): array
    {
        return [
            'title' => 'Employees',
            'columns' => [['Code'], ['Name'], ['Job title'], ['Department'], ['Branch'], ['Phone'], ['Hire date'], ['Status']],
            'rows' => $this->exportRows($this->query(app(BranchAccess::class))->with('branch:id,code'), fn (Employee $e) => [
                $e->employee_code, $e->name, $e->job_title, $e->department, $e->branch?->code, $e->phone, $e->hired_on?->toDateString(),
                __('employment.'.$e->employment_status),
            ]),
        ];
    }

    public function render(BranchAccess $access)
    {
        $ids = $access->allowedIds();
        if ($this->branch && ! in_array($this->branch, $ids, true)) {
            $this->branch = null;
        }
        $employees = $this->query($access)->with(['branch:id,code', 'user:id,name'])->paginate(25);

        return view('livewire.hr.directory', ['employees' => $employees, 'branches' => $access->allowedBranches()]);
    }
}
