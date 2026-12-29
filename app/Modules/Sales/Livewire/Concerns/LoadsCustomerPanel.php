<?php

namespace App\Modules\Sales\Livewire\Concerns;

use App\Modules\Branches\Services\BranchAccess;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerLedger;
use App\Modules\Imports\Models\LegacyRecord;
use App\Modules\Optical\Models\Prescription;
use App\Modules\Sales\Enums\SaleStatus;
use App\Modules\Sales\Models\Sale;

/** Read-only customer file for the sale screens (each block is skipped when the user lacks its permission). */
trait LoadsCustomerPanel
{
    /**
     * Everything the panel shows for one customer. Each block is skipped when the user lacks its permission.
     *
     * @return array<string, mixed>
     */
    protected function customerPanel(?Customer $customer): array
    {
        $empty = ['panelCustomer' => null, 'panelTotals' => null, 'panelSales' => collect(), 'panelRx' => collect(), 'panelLegacy' => collect()];
        if (! $customer || $customer->is_walk_in) {
            return $empty;
        }
        $user = auth()->user();
        $access = app(BranchAccess::class);

        return [
            'panelCustomer' => $customer,
            'panelTotals' => $user->can('sales.view') ? app(CustomerLedger::class)->totals($customer) : null,
            'panelSales' => $user->can('sales.view')
                ? Sale::where('customer_id', $customer->id)->whereIn('branch_id', $access->allowedIds())
                    ->where('status', '!=', SaleStatus::Draft->value)->latest('sold_at')->limit(5)->get(['id', 'invoice_number', 'sold_at', 'total', 'status'])
                : collect(),
            'panelRx' => $user->can('prescriptions.view')
                ? Prescription::where('customer_id', $customer->id)->whereIn('branch_id', $access->allowedIds())->latest('examined_on')->latest('id')->limit(5)->get()
                : collect(),
            'panelLegacy' => $user->can('archive.view')
                ? LegacyRecord::where('customer_id', $customer->id)->orderByDesc('occurred_on')->limit(5)->get()
                : collect(),
        ];
    }
}
