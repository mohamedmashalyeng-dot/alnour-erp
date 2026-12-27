<?php

namespace App\Modules\Core\Livewire;

use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Branches\Services\BranchAccess;
use App\Modules\Core\Models\AuditLog;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Audit log')]
class AuditLogIndex extends Component
{
    use ExportsTable, WithPagination;

    #[Url]
    public string $event = '';

    public ?int $expanded = null;

    public function mount(): void
    {
        $this->authorize('audit.view');
    }

    public function updatingEvent(): void
    {
        $this->resetPage();
    }

    protected function exportPermission(): string
    {
        return 'audit.view';
    }

    private function query(BranchAccess $access)
    {
        return AuditLog::query()
            // Entries without a branch (e.g. product changes) are company-wide; branch entries are isolated.
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $access->allowedIds()))
            ->when($this->event !== '', fn ($q) => $q->where('event', 'like', $this->event.'%'))
            ->latest('id');
    }

    /** Who / what / when only; the recorded old and new values are not part of the export. */
    protected function exportSpec(): array
    {
        return [
            'title' => 'Audit log',
            'columns' => [['Date'], ['User'], ['Event'], ['Record'], ['IP']],
            'rows' => $this->exportRows($this->query(app(BranchAccess::class))->with('user:id,name'), fn (AuditLog $log) => [
                $log->created_at?->format('Y-m-d H:i:s'), $log->user?->name, $log->event,
                $log->auditable_type ? $log->auditable_type.'#'.$log->auditable_id : null, $log->ip_address,
            ]),
        ];
    }

    public function render(BranchAccess $access)
    {
        $logs = $this->query($access)->with('user:id,name')->paginate(50);

        return view('livewire.core.audit-log', ['logs' => $logs]);
    }
}
