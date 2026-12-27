<?php

namespace App\Modules\Core\Concerns;

use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\TableExporter;
use Closure;
use Illuminate\Contracts\Database\Eloquent\Builder as EloquentContract;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Adds Excel / CSV / PDF export to a Livewire list screen.
 *
 * The screen implements:
 *   exportPermission()  the permission that opens the screen (checked again here: mount() runs only once)
 *   exportSpec()        a TableExporter spec built from the SAME filtered query the screen renders,
 *                       so the file always matches what the user sees, across all pages
 *
 * and shows <x-export-menu /> in its header. Branch scoping must live inside the screen's own query method
 * (not only in render()), because export() runs as a separate request.
 */
trait ExportsTable
{
    /** Safety cap so one click cannot exhaust memory on shared hosting. */
    protected int $exportMaxRows = 50000;

    abstract protected function exportPermission(): string;

    /** @return array{title:string, columns:list<array{0:string,1?:string}>, rows:iterable|Closure, totals?:array, meta?:list<string>} */
    abstract protected function exportSpec(): array;

    public function export(string $format, TableExporter $exporter, AuditLogger $audit)
    {
        abort_unless(in_array($format, TableExporter::FORMATS, true), 404);
        Gate::authorize($this->exportPermission());

        $user = auth()->user();
        if (! RateLimiter::attempt('export:'.$user->getKey(), 20, fn () => true, 60)) {
            $this->dispatch('toast', message: __('Too many exports. Please wait a minute.'), type: 'error');

            return null;
        }

        $spec = $this->exportSpec();
        $audit->log('export.downloaded', null, [], ['screen' => $spec['title'], 'format' => $format], app(\App\Modules\Branches\Services\BranchAccess::class)->current() ?: null);

        return $exporter->download($format, $spec);
    }

    /**
     * Rows from an Eloquent query without loading it all: chunked (eager loads included), capped, each model mapped
     * by $map to a list aligned with the columns.
     */
    protected function exportRows(EloquentContract $query, Closure $map): Closure
    {
        $max = $this->exportMaxRows;

        return function () use ($query, $map, $max) {
            $n = 0;
            foreach ($query->lazy(500) as $model) {
                yield $map($model);
                if (++$n >= $max) {
                    return;
                }
            }
        };
    }
}
